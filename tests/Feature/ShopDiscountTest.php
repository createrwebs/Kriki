<?php

namespace Tests\Feature;

use App\Lab\Publish\PublishedOrigin;
use App\Lab\Shop\ShopOrders;
use App\Livewire\Studio\Options\ProjectShopComponent;
use App\Models\DiscountCode;
use App\Models\LabProject;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

final class ShopDiscountTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private LabProject $project;
    private Product $shirt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        Mail::fake();
        $this->travelTo(now()->parse('2026-12-28 03:00:00'));

        $this->owner = User::forceCreate(['name' => 'Shop', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'ร้านเสื้อ', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->project->shopSettings()->create(['shipping_fee_satang' => 5000, 'free_shipping_over_satang' => 100000, 'order_hold_hours' => 24, 'accept_orders' => true]);
        $this->shirt = $this->project->products()->create(['name' => 'เสื้อลายช้าง', 'price_satang' => 35000, 'stock' => 10, 'active' => true]);
    }

    public function test_a_percent_code_takes_money_off_the_goods_not_the_shipping(): void
    {
        $this->code(['code' => 'NEWYEAR10', 'kind' => 'percent', 'value' => 10]);

        $this->order(['code' => 'newyear10', 'items' => [['product' => $this->shirt->id, 'qty' => 2]]])
            ->assertCreated()
            ->assertJsonPath('order.subtotal', 700)
            ->assertJsonPath('order.discount', 70)
            ->assertJsonPath('order.discount_code', 'NEWYEAR10')
            ->assertJsonPath('order.shipping', 50)
            ->assertJsonPath('order.total', 680);

        $this->assertSame(1, DiscountCode::sole()->used_count);
        $this->assertStringContainsString('ส่วนลด (NEWYEAR10)</td><td style="text-align:right">−฿70.00', \App\Mail\OrderMailParts::items(Order::sole()));
    }

    public function test_a_baht_code_never_takes_the_goods_below_zero(): void
    {
        $this->code(['code' => 'BIG', 'kind' => 'amount', 'value' => 100000]);

        $this->order(['code' => 'BIG'])->assertCreated()
            ->assertJsonPath('order.discount', 350)
            ->assertJsonPath('order.total', 50);
    }

    public function test_free_shipping_is_judged_after_the_discount(): void
    {
        $this->code(['code' => 'LESS', 'kind' => 'amount', 'value' => 20000]);

        // 3 shirts = 1,050 baht, over the 1,000 baht free shipping line; less 200 = 850, under it.
        $this->order(['code' => 'LESS', 'items' => [['product' => $this->shirt->id, 'qty' => 3]]])->assertCreated()
            ->assertJsonPath('order.discount', 200)
            ->assertJsonPath('order.shipping', 50)
            ->assertJsonPath('order.total', 900);
    }

    public function test_the_cart_checks_a_code_before_ordering(): void
    {
        $this->code(['code' => 'TEN', 'kind' => 'percent', 'value' => 10, 'min_subtotal_satang' => 50000]);

        $this->quote('TEN', 1)->assertStatus(422)->assertJsonPath('errors.code.0', 'ใช้โค้ดนี้ได้เมื่อซื้อครบ ฿500');
        $this->quote('TEN', 2)->assertOk()
            ->assertJsonPath('subtotal', 700)->assertJsonPath('discount', 70)->assertJsonPath('shipping', 50)->assertJsonPath('total', 680)
            ->assertJsonPath('code', 'TEN');
        $this->quote('NOPE', 2)->assertStatus(422)->assertJsonPath('errors.code.0', 'ไม่พบโค้ดส่วนลดนี้');
        $this->assertSame(0, DiscountCode::sole()->used_count);
    }

    public function test_codes_that_are_off_early_late_or_used_up_are_refused(): void
    {
        $this->code(['code' => 'OFF', 'kind' => 'percent', 'value' => 5, 'active' => false]);
        $this->code(['code' => 'SOON', 'kind' => 'percent', 'value' => 5, 'starts_at' => '2027-01-01 00:00:00']);
        $this->code(['code' => 'OLD', 'kind' => 'percent', 'value' => 5, 'ends_at' => '2026-12-27 00:00:00']);
        $this->code(['code' => 'ONCE', 'kind' => 'percent', 'value' => 5, 'max_uses' => 1]);

        $this->order(['code' => 'OFF'])->assertStatus(422)->assertJsonPath('errors.code.0', 'ไม่พบโค้ดส่วนลดนี้');
        $this->order(['code' => 'SOON'])->assertStatus(422)->assertJsonPath('errors.code.0', 'โค้ดนี้ยังไม่เริ่มใช้');
        $this->order(['code' => 'OLD'])->assertStatus(422)->assertJsonPath('errors.code.0', 'โค้ดนี้หมดอายุแล้ว');
        $this->order(['code' => 'ONCE'])->assertCreated();
        $this->order(['code' => 'ONCE'])->assertStatus(422)->assertJsonPath('errors.code.0', 'โค้ดนี้ถูกใช้ครบแล้ว');
        $this->assertSame(1, Order::count());
        $this->assertSame(9, $this->shirt->fresh()->stock);
    }

    public function test_a_code_from_another_shop_does_not_work_here(): void
    {
        $other = LabProject::create(['user_id' => $this->owner->id, 'title' => 'ร้านอื่น', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $other->discountCodes()->create(['code' => 'THEIRS', 'kind' => 'percent', 'value' => 50]);

        $this->order(['code' => 'THEIRS'])->assertStatus(422);
    }

    public function test_a_cancelled_or_expired_order_gives_its_use_back(): void
    {
        $code = $this->code(['code' => 'ONCE', 'kind' => 'percent', 'value' => 5, 'max_uses' => 1]);
        $this->order(['code' => 'ONCE'])->assertCreated();
        $this->assertSame(1, $code->fresh()->used_count);

        $this->travel(25)->hours();
        $this->assertSame(1, app(ShopOrders::class)->expireDue());
        $this->assertSame(0, $code->fresh()->used_count);

        $this->order(['code' => 'ONCE'])->assertCreated();
        $this->assertSame(1, $code->fresh()->used_count);
    }

    public function test_sending_the_same_order_twice_uses_the_code_once(): void
    {
        $code = $this->code(['code' => 'ONCE', 'kind' => 'percent', 'value' => 5, 'max_uses' => 1]);
        $key = (string) Str::uuid();

        $this->order(['code' => 'ONCE', 'idempotency_key' => $key])->assertCreated();
        $this->order(['code' => 'ONCE', 'idempotency_key' => $key])->assertOk();
        $this->assertSame(1, $code->fresh()->used_count);
    }

    public function test_the_owner_makes_turns_off_and_removes_codes(): void
    {
        $component = Livewire::actingAs($this->owner)->test(ProjectShopComponent::class, ['project' => $this->project])
            ->set('codeForm.code', ' summer 15 ')
            ->set('codeForm.kind', 'percent')
            ->set('codeForm.value', '15')
            ->set('codeForm.min_subtotal', '300')
            ->set('codeForm.max_uses', '50')
            ->set('codeForm.ends_on', '2027-02-28')
            ->call('saveCode')
            ->assertHasNoErrors();

        $code = DiscountCode::sole();
        $this->assertSame(['SUMMER15', 'percent', 15, 30000, 50], [$code->code, $code->kind, $code->value, $code->min_subtotal_satang, $code->max_uses]);
        $this->assertSame('2027-02-28 23:59:59', $code->ends_at->timezone('Asia/Bangkok')->format('Y-m-d H:i:s'));

        $component->set('codeForm.code', 'SUMMER15')->set('codeForm.kind', 'percent')->set('codeForm.value', '5')->call('saveCode')
            ->assertHasErrors(['codeForm.code']);
        $component->set('codeForm.code', 'HALF')->set('codeForm.kind', 'percent')->set('codeForm.value', '150')->call('saveCode')
            ->assertHasErrors(['codeForm.value']);

        $component->call('toggleCode', $code->id);
        $this->assertFalse($code->fresh()->active);
        $component->call('deleteCode', $code->id);
        $this->assertSame(0, DiscountCode::count());
    }

    public function test_an_order_keeps_its_discount_after_the_code_is_removed(): void
    {
        $code = $this->code(['code' => 'TEN', 'kind' => 'percent', 'value' => 10]);
        $this->order(['code' => 'TEN'])->assertCreated();
        $code->delete();

        $order = Order::sole();
        $this->assertSame([3500, 'TEN'], [$order->discount_satang, $order->discount_code]);
        $this->assertSame(35000 - 3500 + 5000, $order->total_satang);
    }

    private function code(array $attributes): DiscountCode
    {
        return $this->project->discountCodes()->create($attributes);
    }

    private function order(array $overrides = [])
    {
        return $this->postJson('/api/site-shop/'.$this->project->uuid.'/orders', [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['product' => $this->shirt->id, 'qty' => 1]],
            'name' => 'สมใจ ใจดี', 'phone' => '0812345678', 'address' => 'กรุงเทพฯ 10110',
            ...$overrides,
        ], ['Origin' => app(PublishedOrigin::class)->appOrigin()]);
    }

    private function quote(string $code, int $qty)
    {
        return $this->postJson('/api/site-shop/'.$this->project->uuid.'/quote', [
            'code' => $code, 'items' => [['product' => $this->shirt->id, 'qty' => $qty]],
        ], ['Origin' => app(PublishedOrigin::class)->appOrigin()]);
    }
}
