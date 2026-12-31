<?php

namespace App\Livewire\Studio\Options;

use App\Lab\LabProjectAccess;
use App\Lab\Shop\OrderStateError;
use App\Lab\Shop\ShopOrders;
use App\Lab\Shop\ShopStripe;
use App\Models\ShopSetting;
use App\Livewire\Studio\Traits\HasStudioChrome;
use App\Models\DiscountCode;
use App\Models\LabProject;
use App\Lab\Modules\PromptPayQr;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Support\Seo\PageSeo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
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
    public array $codeForm = [];
    /** Keys are typed here and never read back into the page. */
    public array $stripeForm = ['secret_key' => '', 'webhook_secret' => '', 'enabled' => false];
    public ?string $stripeAccount = null;

    public function mount(LabProject $project, PageSeo $seo): void
    {
        $this->authorizeOwner($project);
        $this->project = $project;
        $seo->page(['title' => __('studio.Shop'), 'index' => false, 'follow' => false]);
        $this->resetProductForm();
        $this->resetCodeForm();
        $settings = $project->shopSettingsOrDefault();
        $this->stripeForm['enabled'] = (bool) $settings->stripe_enabled;
        $this->settingsForm = [
            'shipping_fee' => $this->baht($settings->shipping_fee_satang),
            'free_shipping_over' => $settings->free_shipping_over_satang === null ? '' : $this->baht($settings->free_shipping_over_satang),
            'order_hold_hours' => $settings->order_hold_hours,
            'low_stock_at' => $settings->low_stock_at === null ? '' : (string) $settings->low_stock_at,
            'accept_orders' => $settings->accept_orders,
            'promptpay_type' => $settings->promptpay_type ?? 'phone',
            'promptpay_id' => $settings->promptpay_id ?? '',
            'promptpay_name' => $settings->promptpay_name ?? '',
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

    public function acceptSlip(int $paymentId): void
    {
        $payment = $this->payment($paymentId);
        $this->change($payment->order_id, fn (Order $order, ShopOrders $orders) => $orders->acceptSlip($payment, auth()->user()));
    }

    public function rejectSlip(int $paymentId): void
    {
        $payment = $this->payment($paymentId);
        $this->change($payment->order_id, fn (Order $order, ShopOrders $orders) => $orders->rejectSlip($payment, auth()->user()));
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
            'productForm.category' => ['nullable', 'string', 'max:60'],
            'productForm.price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'productForm.stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'productForm.options' => ['nullable', 'string', 'max:1000'],
            'productForm.per_choice' => ['boolean'],
            'productForm.choice_stock' => ['array'],
            'productForm.choice_stock.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'productImage' => ['nullable', 'image', 'max:3072'],
        ], attributes: [
            'productForm.name' => __('studio.Product name'), 'productForm.price' => __('studio.Price (baht)'),
            'productForm.stock' => __('studio.Stock'), 'productForm.choice_stock.*' => __('studio.Stock'), 'productImage' => __('studio.Picture'),
        ]);
        $form = $data['productForm'];
        $values = [
            'name' => trim($form['name']),
            'description' => filled($form['description'] ?? null) ? trim($form['description']) : null,
            'category' => filled($form['category'] ?? null) ? trim($form['category']) : null,
            'price_satang' => (int) round(((float) $form['price']) * 100),
            'stock' => ($form['stock'] ?? '') === '' || $form['stock'] === null ? null : (int) $form['stock'],
            'options' => $this->parseOptions((string) ($form['options'] ?? '')),
        ];
        // Stock per choice: each size or colour counts on its own, and the product's stock is their total.
        $choices = (new Product(['options' => $values['options']]))->choices();
        if (($form['per_choice'] ?? false) && $choices !== []) {
            $counter = new Product;
            $counter->setChoiceStock(collect($choices)->mapWithKeys(fn (string $choice) => [$choice => (int) ($form['choice_stock'][self::choiceKey($choice)] ?? 0)])->all());
            $values['choice_stock'] = $counter->choice_stock;
            $values['stock'] = $counter->stock;
        } else {
            $values['choice_stock'] = null;
        }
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
            'name' => $product->name, 'description' => $product->description ?? '', 'category' => $product->category ?? '',
            'price' => $this->baht($product->price_satang), 'stock' => $product->stock === null ? '' : (string) $product->stock,
            'options' => collect($product->options ?? [])->map(fn (array $o) => $o['name'].': '.implode(', ', $o['values']))->implode("\n"),
            'per_choice' => $product->tracksChoices(),
            'choice_stock' => collect($product->choiceStockView())->mapWithKeys(fn (int $left, string|int $choice) => [self::choiceKey((string) $choice) => (string) $left])->all(),
        ];
    }

    /** A form field name for one choice: choices hold spaces, slashes and Thai, which a field path cannot. */
    public static function choiceKey(string $choice): string
    {
        return 'c'.substr(hash('sha256', $choice), 0, 16);
    }

    /** @return list<array{key: string, label: string}> the choices the options box gives right now, for counting each one */
    private function formChoices(): array
    {
        try {
            $options = $this->parseOptions((string) ($this->productForm['options'] ?? ''));
        } catch (ValidationException) {
            return [];
        }

        return array_map(fn (string $choice) => ['key' => self::choiceKey($choice), 'label' => $choice], (new Product(['options' => $options]))->choices());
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

    public function saveStripe(ShopStripe $stripe): void
    {
        $this->authorizeOwner($this->project);
        $settings = $this->project->shopSettings()->firstOrCreate([], ShopSetting::DEFAULTS);
        $data = $this->validate([
            'stripeForm.secret_key' => [$settings->stripe_secret_key ? 'nullable' : 'required', 'string', 'max:255', 'regex:/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,}$/'],
            'stripeForm.webhook_secret' => [$settings->stripe_webhook_secret ? 'nullable' : 'required_with:stripeForm.secret_key', 'nullable', 'string', 'max:255', 'regex:/^whsec_[A-Za-z0-9]{10,}$/'],
            'stripeForm.enabled' => ['boolean'],
        ], [
            'stripeForm.secret_key.regex' => __('studio.Paste the secret key that starts with sk_test_ or sk_live_ (or a restricted key, rk_). Not the publishable key (pk_).'),
            'stripeForm.webhook_secret.regex' => __('studio.Paste the signing secret that starts with whsec_.'),
        ], [
            'stripeForm.secret_key' => __('studio.Stripe secret key'), 'stripeForm.webhook_secret' => __('studio.Webhook signing secret'),
        ])['stripeForm'];

        $key = filled($data['secret_key'] ?? null) ? trim($data['secret_key']) : $settings->stripe_secret_key;
        try {
            $this->stripeAccount = $stripe->accountName((string) $key);
        } catch (\RuntimeException $error) {
            throw ValidationException::withMessages(['stripeForm.secret_key' => __('studio.Stripe did not accept this key: :reason', ['reason' => $error->getMessage()])]);
        }

        $settings->update(array_filter([
            'stripe_secret_key' => filled($data['secret_key'] ?? null) ? trim($data['secret_key']) : null,
            'stripe_webhook_secret' => filled($data['webhook_secret'] ?? null) ? trim($data['webhook_secret']) : null,
        ]) + ['stripe_enabled' => (bool) ($data['enabled'] ?? false)]);
        $this->stripeForm = ['secret_key' => '', 'webhook_secret' => '', 'enabled' => (bool) ($data['enabled'] ?? false)];
    }

    public function removeStripe(): void
    {
        $this->authorizeOwner($this->project);
        $this->project->shopSettings()->update(['stripe_enabled' => false, 'stripe_secret_key' => null, 'stripe_webhook_secret' => null]);
        $this->stripeForm = ['secret_key' => '', 'webhook_secret' => '', 'enabled' => false];
        $this->stripeAccount = null;
    }

    public function saveCode(): void
    {
        $this->authorizeOwner($this->project);
        $this->codeForm['code'] = DiscountCode::normalize((string) ($this->codeForm['code'] ?? ''));
        $kind = (string) ($this->codeForm['kind'] ?? 'percent');
        $data = $this->validate([
            'codeForm.code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('discount_codes', 'code')->where('lab_project_id', $this->project->id)],
            'codeForm.kind' => ['required', Rule::in(DiscountCode::KINDS)],
            'codeForm.value' => $kind === 'percent' ? ['required', 'integer', 'min:1', 'max:100'] : ['required', 'numeric', 'min:1', 'max:1000000'],
            'codeForm.min_subtotal' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'codeForm.max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'codeForm.starts_on' => ['nullable', 'date_format:Y-m-d'],
            'codeForm.ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:codeForm.starts_on'],
        ], [
            'codeForm.code.regex' => __('studio.Use letters A to Z, numbers, - or _ only.'),
            'codeForm.code.unique' => __('studio.This shop already has that code.'),
        ], [
            'codeForm.code' => __('studio.Code'), 'codeForm.value' => __('studio.Discount'),
            'codeForm.min_subtotal' => __('studio.Minimum spend (baht)'), 'codeForm.max_uses' => __('studio.Use limit'),
            'codeForm.starts_on' => __('studio.Starts'), 'codeForm.ends_on' => __('studio.Ends'),
        ])['codeForm'];

        // Dates are the shop's local days: a code runs from the start of its first day to the end of its last.
        $tz = $this->project->bookingSettingsOrDefault()->timezone;
        $blank = fn ($v) => $v === null || $v === '';
        $this->project->discountCodes()->create([
            'code' => $data['code'],
            'kind' => $data['kind'],
            'value' => $data['kind'] === 'percent' ? (int) $data['value'] : (int) round(((float) $data['value']) * 100),
            'min_subtotal_satang' => $blank($data['min_subtotal'] ?? null) ? null : (int) round(((float) $data['min_subtotal']) * 100),
            'max_uses' => $blank($data['max_uses'] ?? null) ? null : (int) $data['max_uses'],
            'starts_at' => $blank($data['starts_on'] ?? null) ? null : \Carbon\CarbonImmutable::parse($data['starts_on'], $tz)->startOfDay()->utc(),
            'ends_at' => $blank($data['ends_on'] ?? null) ? null : \Carbon\CarbonImmutable::parse($data['ends_on'], $tz)->endOfDay()->utc(),
            'active' => true,
        ]);
        $this->resetCodeForm();
    }

    public function toggleCode(int $codeId): void
    {
        $this->authorizeOwner($this->project);
        $code = $this->project->discountCodes()->findOrFail($codeId);
        $code->update(['active' => ! $code->active]);
    }

    public function deleteCode(int $codeId): void
    {
        $this->authorizeOwner($this->project);
        $this->project->discountCodes()->findOrFail($codeId)->delete();
    }

    private function resetCodeForm(): void
    {
        $this->codeForm = ['code' => '', 'kind' => 'percent', 'value' => '', 'min_subtotal' => '', 'max_uses' => '', 'starts_on' => '', 'ends_on' => ''];
        $this->resetValidation('codeForm.*');
    }

    public function saveSettings(): void
    {
        $this->authorizeOwner($this->project);
        $data = $this->validate([
            'settingsForm.shipping_fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'settingsForm.free_shipping_over' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'settingsForm.order_hold_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'settingsForm.low_stock_at' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'settingsForm.accept_orders' => ['boolean'],
            'settingsForm.promptpay_type' => ['required', Rule::in(['phone', 'national_id', 'ewallet'])],
            'settingsForm.promptpay_id' => ['nullable', 'string', 'max:30'],
            'settingsForm.promptpay_name' => ['nullable', 'string', 'max:120'],
        ], attributes: [
            'settingsForm.shipping_fee' => __('studio.Shipping fee (baht)'),
            'settingsForm.free_shipping_over' => __('studio.Free shipping from (baht)'),
            'settingsForm.order_hold_hours' => __('studio.Hold stock for unpaid orders (hours)'),
        ])['settingsForm'];

        $promptpayId = null;
        if (filled($data['promptpay_id'] ?? null)) {
            try {
                $promptpayId = PromptPayQr::sanitizeRecipient($data['promptpay_type'], $data['promptpay_id']);
            } catch (HttpException) {
                throw ValidationException::withMessages(['settingsForm.promptpay_id' => __('studio.Check the PromptPay number: a phone number has 10 digits, an ID card 13, an e-wallet 15.')]);
            }
        }

        $this->project->shopSettings()->updateOrCreate([], [
            'shipping_fee_satang' => (int) round(((float) $data['shipping_fee']) * 100),
            'free_shipping_over_satang' => ($data['free_shipping_over'] ?? '') === '' || $data['free_shipping_over'] === null ? null : (int) round(((float) $data['free_shipping_over']) * 100),
            'order_hold_hours' => (int) $data['order_hold_hours'],
            'low_stock_at' => ($data['low_stock_at'] ?? '') === '' || $data['low_stock_at'] === null ? null : (int) $data['low_stock_at'],
            'accept_orders' => (bool) ($data['accept_orders'] ?? false),
            'promptpay_type' => $promptpayId ? $data['promptpay_type'] : null,
            'promptpay_id' => $promptpayId,
            'promptpay_name' => filled($data['promptpay_name'] ?? null) ? trim($data['promptpay_name']) : null,
        ]);
        $this->settingsForm['promptpay_id'] = $promptpayId ?? '';
        $this->project->unsetRelation('shopSettings');
        $this->dispatch('shop-settings-saved');
    }

    public function render(): View
    {
        $orders = $this->project->orders()->with('items', 'payments')
            ->when($this->statusFilter === 'open', fn ($q) => $q->whereIn('status', ['awaiting_payment', 'paid']))
            ->when(in_array($this->statusFilter, Order::STATUSES, true), fn ($q) => $q->where('status', $this->statusFilter))
            ->latest()->latest('id')->paginate(20);

        return view('livewire.studio.options.project-shop', [
            ...$this->chromeData(),
            'orders' => $orders,
            'counts' => $this->project->orders()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'products' => $this->project->products()->get(),
            'codes' => $this->project->discountCodes()->get(),
            'formChoices' => $this->formChoices(),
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
        if (count($options) > 3) {
            throw ValidationException::withMessages(['productForm.options' => __('studio.Up to 3 kinds of choice per product, such as size, colour and pattern.')]);
        }
        if (array_product(array_map(fn (array $o) => count($o['values']), $options ?: [['values' => [1]]])) > Product::MAX_CHOICES) {
            throw ValidationException::withMessages(['productForm.options' => __('studio.Too many combinations. Keep it to :max or fewer, such as 10 sizes and 10 colours.', ['max' => Product::MAX_CHOICES])]);
        }

        return $options === [] ? null : $options;
    }

    private function payment(int $paymentId): OrderPayment
    {
        $this->authorizeOwner($this->project);

        return OrderPayment::query()->whereKey($paymentId)
            ->whereHas('order', fn ($query) => $query->where('lab_project_id', $this->project->id))->firstOrFail();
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
        $this->productForm = ['name' => '', 'description' => '', 'category' => '', 'price' => '', 'stock' => '', 'options' => '', 'per_choice' => false, 'choice_stock' => []];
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
