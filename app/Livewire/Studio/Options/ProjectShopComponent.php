<?php

namespace App\Livewire\Studio\Options;

use App\Lab\LabProjectAccess;
use App\Lab\Shop\OrderStateError;
use App\Lab\Shop\ShopOrders;
use App\Livewire\Studio\Traits\HasStudioChrome;
use App\Models\LabProject;
use App\Models\Order;
use App\Models\Product;
use App\Support\Seo\PageSeo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/** The site owner's shop desk for one Builder site: orders, products and shipping. */
#[Layout('components.layouts.app')]
class ProjectShopComponent extends Component
{
    use HasStudioChrome;
    use WithFileUploads;
    use WithPagination;

    public LabProject $project;

    #[Url]
    public string $tab = 'orders';

    #[Url(as: 'status')]
    public string $statusFilter = 'open';

    /** @var array<int, string> order id => tracking number being typed */
    public array $tracking = [];
    public array $productForm = [];
    public ?int $editingProductId = null;
    public $productImage = null;
    public array $settingsForm = [];

    public function mount(LabProject $project, PageSeo $seo): void
    {
        $this->authorizeOwner($project);
        $this->project = $project;
        $seo->page(['title' => __('studio.Shop'), 'index' => false, 'follow' => false]);
        $this->resetProductForm();
        $settings = $project->shopSettingsOrDefault();
        $this->settingsForm = [
            'shipping_fee' => $this->baht($settings->shipping_fee_satang),
            'free_shipping_over' => $settings->free_shipping_over_satang === null ? '' : $this->baht($settings->free_shipping_over_satang),
            'order_hold_hours' => $settings->order_hold_hours,
            'accept_orders' => $settings->accept_orders,
        ];
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function markPaid(int $orderId): void
    {
        $this->change($orderId, fn (Order $order, ShopOrders $orders) => $orders->markPaid($order));
    }

    public function markShipped(int $orderId): void
    {
        $this->validate(["tracking.$orderId" => ['nullable', 'string', 'max:80']]);
        $this->change($orderId, fn (Order $order, ShopOrders $orders) => $orders->markShipped($order, $this->tracking[$orderId] ?? null));
    }

    public function cancelOrder(int $orderId): void
    {
        $this->change($orderId, fn (Order $order, ShopOrders $orders) => $orders->cancel($order));
    }

    public function saveProduct(): void
    {
        $this->authorizeOwner($this->project);
        $data = $this->validate([
            'productForm.name' => ['required', 'string', 'max:160'],
            'productForm.description' => ['nullable', 'string', 'max:2000'],
            'productForm.price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'productForm.stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'productForm.options' => ['nullable', 'string', 'max:1000'],
            'productImage' => ['nullable', 'image', 'max:3072'],
        ], attributes: [
            'productForm.name' => __('studio.Product name'), 'productForm.price' => __('studio.Price (baht)'),
            'productForm.stock' => __('studio.Stock'), 'productImage' => __('studio.Picture'),
        ]);
        $form = $data['productForm'];
        $values = [
            'name' => trim($form['name']),
            'description' => filled($form['description'] ?? null) ? trim($form['description']) : null,
            'price_satang' => (int) round(((float) $form['price']) * 100),
            'stock' => ($form['stock'] ?? '') === '' || $form['stock'] === null ? null : (int) $form['stock'],
            'options' => $this->parseOptions((string) ($form['options'] ?? '')),
        ];
        if ($this->productImage) {
            $values['image_path'] = $this->productImage->store('shop/'.$this->project->uuid, 'public');
        }

        if ($this->editingProductId) {
            $product = $this->project->products()->findOrFail($this->editingProductId);
            if (isset($values['image_path']) && $product->image_path) Storage::disk('public')->delete($product->image_path);
            $product->update($values);
        } else {
            $this->project->products()->create([...$values, 'active' => true, 'sort' => (int) $this->project->products()->max('sort') + 1]);
        }
        $this->resetProductForm();
    }

    public function editProduct(int $productId): void
    {
        $product = $this->project->products()->findOrFail($productId);
        $this->editingProductId = $product->id;
        $this->productImage = null;
        $this->productForm = [
            'name' => $product->name, 'description' => $product->description ?? '',
            'price' => $this->baht($product->price_satang), 'stock' => $product->stock === null ? '' : (string) $product->stock,
            'options' => collect($product->options ?? [])->map(fn (array $o) => $o['name'].': '.implode(', ', $o['values']))->implode("\n"),
        ];
    }

    public function cancelEditProduct(): void
    {
        $this->resetProductForm();
    }

    public function toggleProduct(int $productId): void
    {
        $this->authorizeOwner($this->project);
        $product = $this->project->products()->findOrFail($productId);
        $product->update(['active' => ! $product->active]);
    }

    public function deleteProduct(int $productId): void
    {
        $this->authorizeOwner($this->project);
        $product = $this->project->products()->findOrFail($productId);
        if ($product->image_path) Storage::disk('public')->delete($product->image_path);
        $product->delete();
        if ($this->editingProductId === $productId) $this->resetProductForm();
    }

    public function saveSettings(): void
    {
        $this->authorizeOwner($this->project);
        $data = $this->validate([
            'settingsForm.shipping_fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'settingsForm.free_shipping_over' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'settingsForm.order_hold_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'settingsForm.accept_orders' => ['boolean'],
        ], attributes: [
            'settingsForm.shipping_fee' => __('studio.Shipping fee (baht)'),
            'settingsForm.free_shipping_over' => __('studio.Free shipping from (baht)'),
            'settingsForm.order_hold_hours' => __('studio.Hold stock for unpaid orders (hours)'),
        ])['settingsForm'];

        $this->project->shopSettings()->updateOrCreate([], [
            'shipping_fee_satang' => (int) round(((float) $data['shipping_fee']) * 100),
            'free_shipping_over_satang' => ($data['free_shipping_over'] ?? '') === '' || $data['free_shipping_over'] === null ? null : (int) round(((float) $data['free_shipping_over']) * 100),
            'order_hold_hours' => (int) $data['order_hold_hours'],
            'accept_orders' => (bool) ($data['accept_orders'] ?? false),
        ]);
        $this->project->unsetRelation('shopSettings');
        $this->dispatch('shop-settings-saved');
    }

    public function render(): View
    {
        $orders = $this->project->orders()->with('items')
            ->when($this->statusFilter === 'open', fn ($q) => $q->whereIn('status', ['awaiting_payment', 'paid']))
            ->when(in_array($this->statusFilter, Order::STATUSES, true), fn ($q) => $q->where('status', $this->statusFilter))
            ->latest()->latest('id')->paginate(20);

        return view('livewire.studio.options.project-shop', [
            ...$this->chromeData(),
            'orders' => $orders,
            'counts' => $this->project->orders()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'products' => $this->project->products()->get(),
        ]);
    }

    /** "ไซซ์: S, M, L" on each line becomes [{name: ไซซ์, values: [S, M, L]}]. */
    private function parseOptions(string $text): ?array
    {
        $options = [];
        foreach (preg_split('/\R/u', trim($text)) ?: [] as $line) {
            if (trim($line) === '') continue;
            [$name, $values] = array_pad(explode(':', $line, 2), 2, null);
            $values = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $values)), fn ($v) => $v !== '')));
            if (trim((string) $name) === '' || $values === [] || count($values) > 30) {
                throw ValidationException::withMessages(['productForm.options' => __('studio.Write each choice as "Size: S, M, L", one per line.')]);
            }
            $options[] = ['name' => mb_substr(trim($name), 0, 40), 'values' => array_map(fn ($v) => mb_substr($v, 0, 40), $values)];
        }
        if (count($options) > 1) {
            throw ValidationException::withMessages(['productForm.options' => __('studio.One kind of choice per product for now (for example size).')]);
        }

        return $options === [] ? null : $options;
    }

    private function change(int $orderId, \Closure $action): void
    {
        $this->authorizeOwner($this->project);
        $order = $this->project->orders()->findOrFail($orderId);
        try {
            $action($order, app(ShopOrders::class));
        } catch (OrderStateError) {
            $this->addError('order.'.$orderId, __('studio.This order has changed. Reload the page.'));
        }
    }

    private function baht(int $satang): string
    {
        return rtrim(rtrim(number_format($satang / 100, 2, '.', ''), '0'), '.');
    }

    private function resetProductForm(): void
    {
        $this->editingProductId = null;
        $this->productImage = null;
        $this->productForm = ['name' => '', 'description' => '', 'price' => '', 'stock' => '', 'options' => ''];
        $this->resetValidation(['productForm.*', 'productImage']);
    }

    private function authorizeOwner(LabProject $project): void
    {
        try {
            LabProjectAccess::assertOwner($project, auth()->user());
        } catch (AuthorizationException) {
            abort(403);
        }
    }
}
