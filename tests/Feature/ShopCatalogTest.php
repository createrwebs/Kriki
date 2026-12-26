<?php

namespace Tests\Feature;

use App\Lab\Publish\PublishedOrigin;
use App\Livewire\Studio\Options\ProjectShopComponent;
use App\Mail\LowStockMail;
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

final class ShopCatalogTest extends TestCase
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

        $this->owner = User::forceCreate(['name' => 'Shop', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'ร้านเสื้อ', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->project->shopSettings()->create(['shipping_fee_satang' => 0, 'order_hold_hours' => 24, 'accept_orders' => true, 'low_stock_at' => 3]);
        $this->shirt = $this->project->products()->create([
            'name' => 'เสื้อลายช้าง', 'category' => 'เสื้อ', 'price_satang' => 35000, 'stock' => 5, 'active' => true,
            'options' => [['name' => 'ไซซ์', 'values' => ['S', 'M']], ['name' => 'สี', 'values' => ['ขาว', 'ดำ']]],
        ]);
    }

    public function test_a_product_with_two_kinds_of_choice_takes_one_of_each(): void
    {
        $this->assertSame(['S / ขาว', 'S / ดำ', 'M / ขาว', 'M / ดำ'], $this->shirt->choices());

        $this->order([['product' => $this->shirt->id, 'qty' => 1, 'choice' => 'M / ดำ']])->assertCreated()
            ->assertJsonPath('order.items.0.choice', 'M / ดำ');
        $this->order([['product' => $this->shirt->id, 'qty' => 1, 'choice' => 'M']])->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.choice' => 'กรุณาเลือก ไซซ์ และ สี ของ เสื้อลายช้าง']);
    }

    public function test_the_site_gets_each_products_category_and_the_list_of_categories(): void
    {
        $this->project->products()->create(['name' => 'ถุงผ้า', 'category' => 'กระเป๋า', 'price_satang' => 15000, 'active' => true]);
        $this->project->products()->create(['name' => 'สติกเกอร์', 'price_satang' => 3000, 'active' => true]);
        $this->project->products()->create(['name' => 'หมวกเลิกขาย', 'category' => 'หมวก', 'price_satang' => 3000, 'active' => false]);

        $this->getJson('/api/site-shop/'.$this->project->uuid.'/products', ['Origin' => $this->origin()])->assertOk()
            ->assertJsonPath('products.0.category', 'เสื้อ')
            ->assertJsonPath('products.2.category', null)
            ->assertJsonPath('categories', ['กระเป๋า', 'เสื้อ']);
    }

    public function test_the_owner_is_emailed_once_when_an_order_takes_stock_down_to_the_alert_line(): void
    {
        $this->order([['product' => $this->shirt->id, 'qty' => 1, 'choice' => 'S / ขาว']])->assertCreated(); // 5 -> 4
        Mail::assertNotQueued(LowStockMail::class);

        $this->order([['product' => $this->shirt->id, 'qty' => 2, 'choice' => 'S / ขาว']])->assertCreated(); // 4 -> 2
        Mail::assertQueued(LowStockMail::class, fn (LowStockMail $mail) => $mail->hasTo('owner@example.test') && $mail->products[0]['name'] === 'เสื้อลายช้าง' && $mail->products[0]['left'] === 2);

        $this->order([['product' => $this->shirt->id, 'qty' => 1, 'choice' => 'S / ขาว']])->assertCreated(); // 2 -> 1, already under the line
        Mail::assertQueued(LowStockMail::class, 1);
    }

    public function test_no_alert_when_the_owner_turns_it_off_or_stock_has_no_limit(): void
    {
        $this->project->shopSettings()->update(['low_stock_at' => null]);
        $this->order([['product' => $this->shirt->id, 'qty' => 4, 'choice' => 'S / ขาว']])->assertCreated();
        Mail::assertNotQueued(LowStockMail::class);
    }

    public function test_the_owner_sets_a_category_two_kinds_of_choice_and_the_alert_line(): void
    {
        $component = Livewire::actingAs($this->owner)->test(ProjectShopComponent::class, ['project' => $this->project])
            ->set('productForm.name', 'กางเกงเล')
            ->set('productForm.category', ' กางเกง ')
            ->set('productForm.price', '290')
            ->set('productForm.stock', '12')
            ->set('productForm.options', "ไซซ์: M, L\nสี: คราม, แดง, เขียว")
            ->call('saveProduct')
            ->assertHasNoErrors();

        $pants = Product::where('name', 'กางเกงเล')->sole();
        $this->assertSame('กางเกง', $pants->category);
        $this->assertCount(6, $pants->choices());

        $component->call('editProduct', $pants->id)->assertSet('productForm.category', 'กางเกง');

        $component->set('settingsForm.low_stock_at', '5')->call('saveSettings')->assertHasNoErrors();
        $this->assertSame(5, $this->project->shopSettingsOrDefault()->fresh()->low_stock_at);
        $component->set('settingsForm.low_stock_at', '')->call('saveSettings')->assertHasNoErrors();
        $this->assertNull($this->project->shopSettingsOrDefault()->fresh()->low_stock_at);
    }

    public function test_too_many_combinations_are_refused(): void
    {
        Livewire::actingAs($this->owner)->test(ProjectShopComponent::class, ['project' => $this->project])
            ->set('productForm.name', 'เยอะเกิน')
            ->set('productForm.price', '10')
            ->set('productForm.options', "ก: ".implode(', ', range(1, 20))."\nข: ".implode(', ', range(1, 20)))
            ->call('saveProduct')
            ->assertHasErrors(['productForm.options']);
    }

    private function order(array $items)
    {
        return $this->postJson('/api/site-shop/'.$this->project->uuid.'/orders', [
            'idempotency_key' => (string) Str::uuid(), 'items' => $items,
            'name' => 'สมใจ', 'phone' => '0812345678', 'address' => 'กรุงเทพฯ',
        ], ['Origin' => $this->origin()]);
    }

    private function origin(): string
    {
        return app(PublishedOrigin::class)->appOrigin();
    }
}
