<?php

namespace Tests\Feature;

use App\Lab\Publish\PublishedOrigin;
use App\Lab\Shop\ShopOrders;
use App\Livewire\Studio\Options\ProjectShopComponent;
use App\Mail\OrderPlacedMail;
use App\Mail\OrderReceivedMail;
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

final class SiteShopTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private LabProject $project;
    private Product $shirt;
    private Product $bag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        $this->travelTo(now()->parse('2026-12-28 03:00:00'));

        $this->owner = User::forceCreate(['name' => 'Shop', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'ร้านเสื้อยืดลายไทย', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->project->shopSettings()->create(['shipping_fee_satang' => 5000, 'free_shipping_over_satang' => 100000, 'order_hold_hours' => 24, 'accept_orders' => true]);
        $this->shirt = $this->project->products()->create(['name' => 'เสื้อลายช้าง', 'price_satang' => 35000, 'stock' => 5, 'options' => [['name' => 'ไซซ์', 'values' => ['S', 'M', 'L']]], 'active' => true]);
        $this->bag = $this->project->products()->create(['name' => 'ถุงผ้า', 'price_satang' => 15000, 'stock' => null, 'active' => true]);
    }

    public function test_the_site_lists_products_that_are_on_sale(): void
    {
        $this->project->products()->create(['name' => 'เลิกขายแล้ว', 'price_satang' => 100, 'active' => false]);

        $this->getJson($this->url('/products'), ['Origin' => $this->appOrigin()])
            ->assertOk()
            ->assertJsonCount(2, 'products')
            ->assertJsonPath('products.0.name', 'เสื้อลายช้าง')
            ->assertJsonPath('products.0.price', 350)
            ->assertJsonPath('products.0.stock_left', 5)
            ->assertJsonPath('products.0.options', [['name' => 'ไซซ์', 'values' => ['S', 'M', 'L']]])
            ->assertJsonPath('products.1.stock_left', null)
            ->assertJsonPath('shipping', ['fee' => 50, 'free_over' => 1000])
            ->assertJsonPath('accepting', true);
    }

    public function test_a_buyer_places_an_order_and_stock_is_held_for_it(): void
    {
        Mail::fake();

        $response = $this->order([
            'items' => [['product' => $this->shirt->id, 'qty' => 2, 'choice' => 'M'], ['product' => $this->bag->id, 'qty' => 1]],
            'email' => 'buyer@example.test',
        ])->assertCreated()
            ->assertJsonPath('order.status', 'awaiting_payment')
            ->assertJsonPath('order.subtotal', 850)
            ->assertJsonPath('order.shipping', 50)
            ->assertJsonPath('order.total', 900);

        $order = Order::sole();
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $order->number);
        $this->assertSame(90000, $order->total_satang);
        $this->assertSame('2026-12-29 03:00:00', $order->expires_at->format('Y-m-d H:i:s'));
        $this->assertSame([['เสื้อลายช้าง', 'M', 35000, 2], ['ถุงผ้า', null, 15000, 1]], $order->items->map(fn ($i) => [$i->name, $i->choice, $i->unit_price_satang, $i->qty])->all());
        $this->assertSame('สมใจ ใจดี', $order->customer['name']);
        $this->assertSame("99/1 ถ.สุขุมวิท\nกรุงเทพฯ 10110", $order->shipping_address);
        $this->assertSame(3, $this->shirt->fresh()->stock);
        $this->assertNull($this->bag->fresh()->stock);

        $token = $response->json('token');
        $this->assertSame(40, strlen($token));
        Mail::assertQueued(OrderPlacedMail::class, fn (OrderPlacedMail $mail) => $mail->hasTo('buyer@example.test') && $mail->order->is($order));
        Mail::assertQueued(OrderReceivedMail::class, fn (OrderReceivedMail $mail) => $mail->hasTo('owner@example.test') && $mail->order->is($order));
        $this->assertStringContainsString($order->number, Mail::queued(OrderPlacedMail::class)->first()->render());
    }

    public function test_shipping_is_free_above_the_threshold(): void
    {
        Mail::fake();
        $this->order(['items' => [['product' => $this->shirt->id, 'qty' => 3, 'choice' => 'L']]])->assertCreated()
            ->assertJsonPath('order.shipping', 0)->assertJsonPath('order.total', 1050);
    }

    public function test_sending_the_same_order_twice_makes_one_order(): void
    {
        Mail::fake();
        $key = (string) Str::uuid();
        $first = $this->order(['idempotency_key' => $key])->assertCreated();
        $second = $this->order(['idempotency_key' => $key])->assertOk();

        $this->assertSame(1, Order::count());
        $this->assertSame($first->json('order.number'), $second->json('order.number'));
        $this->assertSame($first->json('token'), $second->json('token'));
        $this->assertSame(4, $this->shirt->fresh()->stock);
    }

    public function test_an_order_for_more_than_is_in_stock_is_refused(): void
    {
        $this->order(['items' => [['product' => $this->shirt->id, 'qty' => 6, 'choice' => 'S']]])
            ->assertStatus(409)->assertJson(['message' => 'เสื้อลายช้าง เหลือ 5 ชิ้น กรุณาลดจำนวนแล้วสั่งใหม่']);
        $this->assertSame(0, Order::count());
        $this->assertSame(5, $this->shirt->fresh()->stock);
    }

    public function test_bad_items_are_refused(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->order(['items' => [['product' => $this->shirt->id, 'qty' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('items.0.choice');
        $this->order(['items' => [['product' => $this->shirt->id, 'qty' => 1, 'choice' => 'XXL']]])->assertUnprocessable()->assertJsonValidationErrors('items.0.choice');
        $this->order(['items' => [['product' => $this->bag->id, 'qty' => 0]]])->assertUnprocessable()->assertJsonValidationErrors('items.0.qty');
        $this->order(['items' => []])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->bag->update(['active' => false]);
        $this->order(['items' => [['product' => $this->bag->id, 'qty' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('items.0.product');

        $other = LabProject::create(['user_id' => $this->owner->id, 'title' => 'อีกร้าน', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $foreign = $other->products()->create(['name' => 'ของร้านอื่น', 'price_satang' => 100, 'active' => true]);
        $this->order(['items' => [['product' => $foreign->id, 'qty' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('items.0.product');

        $this->order(['name' => '', 'phone' => 'x', 'address' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone', 'address']);
        $this->assertSame(0, Order::count());
    }

    public function test_repeated_orders_from_one_buyer_are_slowed_down(): void
    {
        Mail::fake();
        foreach (range(1, 5) as $i) $this->order(['items' => [['product' => $this->bag->id, 'qty' => 1]]])->assertCreated();
        $this->order(['items' => [['product' => $this->bag->id, 'qty' => 1]]])->assertTooManyRequests();
    }

    public function test_changing_a_price_later_does_not_change_an_order(): void
    {
        Mail::fake();
        $this->order()->assertCreated();
        $this->shirt->update(['price_satang' => 99900]);

        $this->assertSame(35000, Order::sole()->items->first()->unit_price_satang);
    }

    public function test_unpaid_orders_expire_and_give_their_stock_back(): void
    {
        Mail::fake();
        $this->order(['items' => [['product' => $this->shirt->id, 'qty' => 2, 'choice' => 'S']]])->assertCreated();
        $this->assertSame(3, $this->shirt->fresh()->stock);

        $this->travel(23)->hours();
        $this->artisan('shop:expire-orders')->assertSuccessful();
        $this->assertSame('awaiting_payment', Order::sole()->status);

        $this->travel(2)->hours();
        $this->artisan('shop:expire-orders')->assertSuccessful();
        $this->assertSame('cancelled', Order::sole()->status);
        $this->assertSame('expired', Order::sole()->cancel_reason);
        $this->assertSame(5, $this->shirt->fresh()->stock);
    }

    public function test_the_buyer_can_check_their_order_with_its_token(): void
    {
        Mail::fake();
        $placed = $this->order()->assertCreated();
        $number = $placed->json('order.number');

        $this->getJson($this->url('/orders/'.$number.'?token='.$placed->json('token')), ['Origin' => $this->appOrigin()])
            ->assertOk()->assertJsonPath('order.number', $number)->assertJsonPath('order.items.0.name', 'เสื้อลายช้าง');
        $this->getJson($this->url('/orders/'.$number.'?token='.str_repeat('x', 40)), ['Origin' => $this->appOrigin()])->assertNotFound();
    }

    public function test_a_closed_shop_takes_no_orders(): void
    {
        $this->project->shopSettings->update(['accept_orders' => false]);
        $this->getJson($this->url('/products'), ['Origin' => $this->appOrigin()])->assertJsonPath('accepting', false);
        $this->order()->assertStatus(409)->assertJson(['message' => 'ร้านปิดรับคำสั่งซื้อชั่วคราว']);
    }

    public function test_an_unknown_origin_and_a_filled_honeypot_place_no_order(): void
    {
        $this->order([], 'https://evil.example')->assertForbidden();
        $this->order(['website' => 'spam'])->assertCreated();
        $this->assertSame(0, Order::count());
    }

    public function test_the_owner_runs_products_orders_and_settings(): void
    {
        Mail::fake();
        $placed = $this->order(['items' => [['product' => $this->shirt->id, 'qty' => 2, 'choice' => 'M']]])->assertCreated();
        $order = Order::sole();
        $this->actingAs($this->owner);

        Livewire::test(ProjectShopComponent::class, ['project' => $this->project])
            ->assertSee($order->number)
            ->assertSee('สมใจ ใจดี')
            ->call('markPaid', $order->id)
            ->set('tracking.'.$order->id, 'TH123456789')
            ->call('markShipped', $order->id)
            ->assertHasNoErrors()
            ->set('tab', 'products')
            ->set('productForm', ['name' => 'หมวกปีก', 'description' => '', 'price' => '199.50', 'stock' => '10', 'options' => 'สี: ดำ, ขาว'])
            ->call('saveProduct')
            ->assertHasNoErrors()
            ->set('tab', 'settings')
            ->set('settingsForm.shipping_fee', '40')
            ->set('settingsForm.free_shipping_over', '')
            ->call('saveSettings')
            ->assertHasNoErrors();

        $order->refresh();
        $this->assertSame(['shipped', 'TH123456789'], [$order->status, $order->tracking_number]);
        $this->assertNotNull($order->paid_at);
        $hat = $this->project->products()->where('name', 'หมวกปีก')->sole();
        $this->assertSame([19950, 10, [['name' => 'สี', 'values' => ['ดำ', 'ขาว']]]], [$hat->price_satang, $hat->stock, $hat->options]);
        $this->assertSame([4000, null], [$this->project->fresh()->shopSettings->shipping_fee_satang, $this->project->fresh()->shopSettings->free_shipping_over_satang]);
        $this->assertSame(3, $this->shirt->fresh()->stock);
    }

    public function test_the_owner_cancelling_an_order_gives_its_stock_back(): void
    {
        Mail::fake();
        $this->order(['items' => [['product' => $this->shirt->id, 'qty' => 2, 'choice' => 'M']]])->assertCreated();
        $this->actingAs($this->owner);

        Livewire::test(ProjectShopComponent::class, ['project' => $this->project])->call('cancelOrder', Order::sole()->id);

        $this->assertSame('cancelled', Order::sole()->status);
        $this->assertSame(5, $this->shirt->fresh()->stock);
        $this->expectException(\App\Lab\Shop\OrderStateError::class);
        app(ShopOrders::class)->markShipped(Order::sole(), 'X');
    }

    public function test_someone_else_cannot_open_the_shop_page(): void
    {
        $other = User::forceCreate(['name' => 'Other', 'email' => 'other@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->actingAs($other)->get('/projects/'.$this->project->uuid.'/shop')->assertForbidden();
        $this->actingAs($this->owner)->get('/projects/'.$this->project->uuid.'/shop')->assertOk()->assertSee(__('studio.Shop'));
    }

    private function order(array $overrides = [], ?string $origin = null)
    {
        return $this->postJson($this->url('/orders'), [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['product' => $this->shirt->id, 'qty' => 1, 'choice' => 'M']],
            'name' => 'สมใจ ใจดี', 'phone' => '0812345678', 'address' => "99/1 ถ.สุขุมวิท\nกรุงเทพฯ 10110",
            ...$overrides,
        ], ['Origin' => $origin ?? $this->appOrigin()]);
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
