<?php

namespace Tests\Feature;

use App\Lab\Publish\PublishedOrigin;
use App\Lab\Shop\ShopOrders;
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

/** A shop can count each size or colour on its own, so selling the last M black shirt leaves the other sizes on sale. */
final class StockPerChoiceTest extends TestCase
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
        $this->project->shopSettings()->create(['shipping_fee_satang' => 0, 'order_hold_hours' => 24, 'accept_orders' => true, 'low_stock_at' => 1]);
        $this->shirt = new Product([
            'name' => 'เสื้อลายช้าง', 'price_satang' => 35000, 'active' => true,
            'options' => [['name' => 'ไซซ์', 'values' => ['S', 'M']], ['name' => 'สี', 'values' => ['ขาว', 'ดำ']]],
        ]);
        $this->shirt->setChoiceStock(['S / ขาว' => 3, 'S / ดำ' => 0, 'M / ขาว' => 5, 'M / ดำ' => 2]);
        $this->project->products()->save($this->shirt);
    }

    public function test_the_product_total_is_the_sum_of_its_choices(): void
    {
        $shirt = $this->shirt->fresh();

        $this->assertTrue($shirt->tracksChoices());
        $this->assertSame(10, $shirt->stock);
        $this->assertSame(2, $shirt->leftFor('M / ดำ'));
        $this->assertSame(0, $shirt->leftFor('S / ดำ'));
        $this->assertSame(0, $shirt->leftFor(null));
    }

    public function test_the_site_sees_how_many_are_left_of_each_choice(): void
    {
        $this->getJson('/api/site-shop/'.$this->project->uuid.'/products', ['Origin' => $this->origin()])->assertOk()
            ->assertJsonPath('products.0.stock_left', 10)
            ->assertJsonPath('products.0.choice_stock', ['S / ขาว' => 3, 'S / ดำ' => 0, 'M / ขาว' => 5, 'M / ดำ' => 2]);
    }

    public function test_an_order_takes_stock_from_the_choice_it_names_only(): void
    {
        $this->order([['product' => $this->shirt->id, 'qty' => 2, 'choice' => 'M / ดำ']])->assertCreated();

        $shirt = $this->shirt->fresh();
        $this->assertSame(['S / ขาว' => 3, 'S / ดำ' => 0, 'M / ขาว' => 5, 'M / ดำ' => 0], $shirt->choiceStockView());
        $this->assertSame(8, $shirt->stock);
    }

    public function test_a_sold_out_choice_is_refused_while_others_still_sell(): void
    {
        $this->order([['product' => $this->shirt->id, 'qty' => 1, 'choice' => 'S / ดำ']])->assertStatus(409)
            ->assertJsonPath('message', 'เสื้อลายช้าง (S / ดำ) หมดแล้ว');
        $this->order([['product' => $this->shirt->id, 'qty' => 3, 'choice' => 'M / ดำ']])->assertStatus(409)
            ->assertJsonPath('message', 'เสื้อลายช้าง (M / ดำ) เหลือ 2 ชิ้น กรุณาลดจำนวนแล้วสั่งใหม่');
        // Two lines of the same choice count together.
        $this->order([
            ['product' => $this->shirt->id, 'qty' => 2, 'choice' => 'M / ดำ'],
            ['product' => $this->shirt->id, 'qty' => 1, 'choice' => 'M / ดำ'],
        ])->assertStatus(409);

        $this->order([['product' => $this->shirt->id, 'qty' => 5, 'choice' => 'M / ขาว']])->assertCreated();
        $this->assertSame(10 - 5, $this->shirt->fresh()->stock);
    }

    public function test_a_cancelled_order_gives_the_stock_back_to_its_choice(): void
    {
        $this->order([
            ['product' => $this->shirt->id, 'qty' => 2, 'choice' => 'S / ขาว'],
            ['product' => $this->shirt->id, 'qty' => 1, 'choice' => 'M / ดำ'],
        ])->assertCreated();

        app(ShopOrders::class)->cancel(Order::sole());

        $shirt = $this->shirt->fresh();
        $this->assertSame(['S / ขาว' => 3, 'S / ดำ' => 0, 'M / ขาว' => 5, 'M / ดำ' => 2], $shirt->choiceStockView());
        $this->assertSame(10, $shirt->stock);
    }

    public function test_the_owner_hears_which_choice_is_running_low(): void
    {
        $this->order([['product' => $this->shirt->id, 'qty' => 1, 'choice' => 'M / ดำ']])->assertCreated(); // 2 -> 1

        Mail::assertQueued(LowStockMail::class, fn (LowStockMail $mail) => $mail->products === [['name' => 'เสื้อลายช้าง (M / ดำ)', 'left' => 1]]);
    }

    public function test_a_product_whose_choices_share_one_stock_works_as_before(): void
    {
        $cap = $this->project->products()->create(['name' => 'หมวก', 'price_satang' => 9000, 'stock' => 2, 'active' => true, 'options' => [['name' => 'สี', 'values' => ['แดง', 'ดำ']]]]);

        $this->assertFalse($cap->tracksChoices());
        $this->order([['product' => $cap->id, 'qty' => 2, 'choice' => 'แดง']])->assertCreated();
        $this->order([['product' => $cap->id, 'qty' => 1, 'choice' => 'ดำ']])->assertStatus(409);
        $this->assertSame(0, $cap->fresh()->stock);
        $this->getJson('/api/site-shop/'.$this->project->uuid.'/products', ['Origin' => $this->origin()])
            ->assertJsonPath('products.1.choice_stock', null);
    }

    public function test_the_owner_counts_each_choice_on_the_product_form(): void
    {
        $component = Livewire::actingAs($this->owner)->test(ProjectShopComponent::class, ['project' => $this->project])
            ->set('productForm.name', 'กางเกงเล')
            ->set('productForm.price', '290')
            ->set('productForm.options', 'ไซซ์: M, L')
            ->set('productForm.per_choice', true)
            ->set('productForm.choice_stock.'.ProjectShopComponent::choiceKey('M'), '4')
            ->set('productForm.choice_stock.'.ProjectShopComponent::choiceKey('L'), '')
            ->call('saveProduct')
            ->assertHasNoErrors();

        $pants = Product::where('name', 'กางเกงเล')->sole();
        $this->assertSame(['M' => 4, 'L' => 0], $pants->choiceStockView());
        $this->assertSame(4, $pants->stock);

        // Editing shows the counts again; adding a size keeps the counts of the sizes already there.
        $component->call('editProduct', $pants->id)
            ->assertSet('productForm.per_choice', true)
            ->assertSet('productForm.choice_stock.'.ProjectShopComponent::choiceKey('M'), '4')
            ->set('productForm.options', 'ไซซ์: M, L, XL')
            ->set('productForm.choice_stock.'.ProjectShopComponent::choiceKey('XL'), '7')
            ->call('saveProduct')
            ->assertHasNoErrors();
        $this->assertSame(['M' => 4, 'L' => 0, 'XL' => 7], $pants->fresh()->choiceStockView());
        $this->assertSame(11, $pants->fresh()->stock);

        // Turning it off goes back to one stock for the whole product.
        $component->call('editProduct', $pants->id)
            ->set('productForm.per_choice', false)
            ->set('productForm.stock', '20')
            ->call('saveProduct')
            ->assertHasNoErrors();
        $this->assertNull($pants->fresh()->choice_stock);
        $this->assertSame(20, $pants->fresh()->stock);
    }

    public function test_a_negative_count_is_refused(): void
    {
        Livewire::actingAs($this->owner)->test(ProjectShopComponent::class, ['project' => $this->project])
            ->set('productForm.name', 'กางเกงเล')
            ->set('productForm.price', '290')
            ->set('productForm.options', 'ไซซ์: M, L')
            ->set('productForm.per_choice', true)
            ->set('productForm.choice_stock.'.ProjectShopComponent::choiceKey('M'), '-1')
            ->call('saveProduct')
            ->assertHasErrors(['productForm.choice_stock.'.ProjectShopComponent::choiceKey('M')]);
    }

    public function test_the_storefront_checks_the_count_of_the_picked_choice(): void
    {
        $page = (string) file_get_contents(resource_path('js/builder/SitePage.jsx'));

        $this->assertStringContainsString('product.choice_stock[choice]', $page);
        $this->assertStringContainsString('(หมด)', $page);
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
