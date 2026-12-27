<?php

namespace Tests\Feature;

use App\Lab\Publish\PublishedOrigin;
use App\Livewire\Studio\Options\ProjectShopComponent;
use App\Mail\OrderPaidMail;
use App\Mail\OrderShippedMail;
use App\Mail\PaymentSlipReceivedMail;
use App\Models\LabProject;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

final class SitePaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private LabProject $project;
    private Product $bag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        Storage::fake('local');
        Mail::fake();
        $this->travelTo(now()->parse('2026-12-28 03:00:00'));

        $this->owner = User::forceCreate(['name' => 'Shop', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'ร้านถุงผ้า', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->project->shopSettings()->create([
            'shipping_fee_satang' => 5000, 'order_hold_hours' => 24, 'accept_orders' => true,
            'promptpay_type' => 'phone', 'promptpay_id' => '0812345678', 'promptpay_name' => 'ร้านถุงผ้า โดย สมใจ',
        ]);
        $this->bag = $this->project->products()->create(['name' => 'ถุงผ้า', 'price_satang' => 15000, 'stock' => 3, 'active' => true]);
    }

    public function test_an_order_comes_back_with_a_promptpay_qr_for_its_total(): void
    {
        $response = $this->placeOrder()->assertCreated()
            ->assertJsonPath('order.payment.method', 'promptpay')
            ->assertJsonPath('order.payment.amount', 200)
            ->assertJsonPath('order.payment.account_name', 'ร้านถุงผ้า โดย สมใจ')
            ->assertJsonPath('order.payment.account', '081-XXX-5678')
            ->assertJsonPath('order.payment.slip', null);

        $qr = $response->json('order.payment.qr');
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $qr);
        $this->assertStringContainsString('<svg', base64_decode(substr($qr, strlen('data:image/svg+xml;base64,'))));
    }

    public function test_a_shop_without_promptpay_says_the_shop_will_get_in_touch(): void
    {
        $this->project->shopSettings->update(['promptpay_type' => null, 'promptpay_id' => null]);
        $this->placeOrder()->assertCreated()->assertJsonPath('order.payment', null);
    }

    public function test_the_buyer_sends_a_slip_and_the_owner_is_told(): void
    {
        [$number, $token] = $this->placed();

        $this->sendSlip($number, $token)->assertCreated()->assertJsonPath('order.payment.slip', 'pending_review');

        $payment = OrderPayment::sole();
        $this->assertSame(['promptpay_slip', 'pending_review', 20000], [$payment->method, $payment->status, $payment->amount_satang]);
        Storage::disk('local')->assertExists($payment->slip_path);
        $this->assertStringStartsWith('shop-slips/'.$this->project->uuid.'/', $payment->slip_path);
        Mail::assertQueued(PaymentSlipReceivedMail::class, fn ($mail) => $mail->hasTo('owner@example.test'));

        $this->getJson($this->url('/orders/'.$number.'?token='.$token), ['Origin' => $this->appOrigin()])->assertJsonPath('order.payment.slip', 'pending_review');
    }

    public function test_slips_need_the_token_an_image_and_one_at_a_time(): void
    {
        [$number, $token] = $this->placed();

        $this->sendSlip($number, str_repeat('x', 40))->assertNotFound();
        $this->sendSlip($number, $token, UploadedFile::fake()->create('slip.pdf', 100, 'application/pdf'))->assertUnprocessable()->assertJsonValidationErrors('slip');
        $this->sendSlip($number, $token)->assertCreated();
        $this->sendSlip($number, $token)->assertStatus(409)->assertJson(['message' => 'ร้านกำลังตรวจสลิปที่ส่งมาแล้ว']);
        $this->assertSame(1, OrderPayment::count());
    }

    public function test_the_owner_accepts_a_slip_and_the_order_is_paid(): void
    {
        [$number, $token] = $this->placed(['email' => 'buyer@example.test']);
        $this->sendSlip($number, $token)->assertCreated();
        $payment = OrderPayment::sole();

        $this->actingAs($this->owner);
        Livewire::test(ProjectShopComponent::class, ['project' => $this->project])
            ->assertSee(__('studio.Check slip'))
            ->call('acceptSlip', $payment->id);

        $this->assertSame('accepted', $payment->fresh()->status);
        $this->assertSame('paid', Order::sole()->status);
        Mail::assertQueued(OrderPaidMail::class, fn ($mail) => $mail->hasTo('buyer@example.test'));
    }

    public function test_a_rejected_slip_lets_the_buyer_send_another(): void
    {
        [$number, $token] = $this->placed();
        $this->sendSlip($number, $token)->assertCreated();

        $this->actingAs($this->owner);
        Livewire::test(ProjectShopComponent::class, ['project' => $this->project])->call('rejectSlip', OrderPayment::sole()->id);

        $this->assertSame('awaiting_payment', Order::sole()->status);
        $this->getJson($this->url('/orders/'.$number.'?token='.$token), ['Origin' => $this->appOrigin()])->assertJsonPath('order.payment.slip', 'rejected');
        $this->sendSlip($number, $token)->assertCreated()->assertJsonPath('order.payment.slip', 'pending_review');
    }

    public function test_an_order_with_a_slip_waiting_for_review_does_not_expire(): void
    {
        [$number, $token] = $this->placed();
        $this->sendSlip($number, $token)->assertCreated();

        $this->travel(30)->hours();
        $this->artisan('shop:expire-orders')->assertSuccessful();

        $this->assertSame('awaiting_payment', Order::sole()->status);
        $this->assertSame(2, $this->bag->fresh()->stock);
    }

    public function test_only_the_owner_can_see_a_slip(): void
    {
        [$number, $token] = $this->placed();
        $this->sendSlip($number, $token)->assertCreated();
        $url = '/projects/'.$this->project->uuid.'/shop/slips/'.OrderPayment::sole()->id;

        $this->actingAs($this->owner)->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $other = User::forceCreate(['name' => 'Other', 'email' => 'other@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->actingAs($other)->get($url)->assertForbidden();
    }

    public function test_the_buyer_is_told_when_the_order_ships(): void
    {
        [$number] = $this->placed(['email' => 'buyer@example.test']);
        $order = Order::sole();
        $this->actingAs($this->owner);

        Livewire::test(ProjectShopComponent::class, ['project' => $this->project])
            ->call('markPaid', $order->id)
            ->set('tracking.'.$order->id, 'TH999')
            ->call('markShipped', $order->id);

        Mail::assertQueued(OrderShippedMail::class, fn ($mail) => $mail->hasTo('buyer@example.test') && str_contains($mail->render(), 'TH999'));
    }

    public function test_the_owner_sets_up_promptpay(): void
    {
        $this->actingAs($this->owner);

        Livewire::test(ProjectShopComponent::class, ['project' => $this->project])
            ->set('settingsForm.promptpay_type', 'phone')
            ->set('settingsForm.promptpay_id', '12345')
            ->call('saveSettings')
            ->assertHasErrors('settingsForm.promptpay_id')
            ->set('settingsForm.promptpay_id', '089-765-4321')
            ->set('settingsForm.promptpay_name', 'สมใจ ใจดี')
            ->call('saveSettings')
            ->assertHasNoErrors();

        $settings = $this->project->fresh()->shopSettings;
        $this->assertSame(['phone', '0897654321', 'สมใจ ใจดี'], [$settings->promptpay_type, $settings->promptpay_id, $settings->promptpay_name]);
    }

    private function placed(array $overrides = []): array
    {
        $response = $this->placeOrder($overrides)->assertCreated();

        return [$response->json('order.number'), $response->json('token')];
    }

    private function placeOrder(array $overrides = [])
    {
        return $this->postJson($this->url('/orders'), [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['product' => $this->bag->id, 'qty' => 1]],
            'name' => 'สมใจ', 'phone' => '0812345678', 'address' => 'กรุงเทพฯ',
            ...$overrides,
        ], ['Origin' => $this->appOrigin()]);
    }

    private function sendSlip(string $number, string $token, ?UploadedFile $file = null)
    {
        return $this->post($this->url('/orders/'.$number.'/slip?token='.$token), [
            'slip' => $file ?? UploadedFile::fake()->image('slip.png', 600, 900),
        ], ['Origin' => $this->appOrigin(), 'Accept' => 'application/json']);
    }

    private function url(string $path): string
    {
        return '/api/site-shop/'.$this->project->uuid.$path;
    }

    private function appOrigin(): string
    {
        return app(PublishedOrigin::class)->appOrigin();
    }
}
