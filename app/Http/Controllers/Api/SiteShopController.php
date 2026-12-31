<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Lab\Shop\OrderStateError;
use App\Lab\Shop\OutOfStock;
use App\Lab\Shop\ShopClosed;
use App\Lab\Shop\ShopOrders;
use App\Lab\Shop\ShopStripe;
use App\Mail\OrderPlacedMail;
use App\Mail\OrderReceivedMail;
use App\Models\LabProject;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** What a Builder site's products section reads and sends: the products on sale, a new order, and the buyer's order. */
final class SiteShopController extends Controller
{
    public function __construct(private readonly ShopOrders $orders) {}

    public function products(LabProject $project): JsonResponse
    {
        $settings = $project->shopSettingsOrDefault();

        $products = $project->products()->where('active', true)->get();

        return response()->json([
            'categories' => $products->pluck('category')->filter()->unique()->sort(fn ($a, $b) => strcmp($a, $b))->values(),
            'products' => $products->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'category' => $product->category,
                'price' => $product->price_satang / 100,
                'image' => $product->imageUrl(),
                'stock_left' => $product->stock,
                // When each choice has its own count: {"M / ดำ": 4, "L / ดำ": 0}.
                'choice_stock' => $product->tracksChoices() ? (object) $product->choiceStockView() : null,
                'options' => $product->options ?? [],
            ])->values(),
            'shipping' => [
                'fee' => $settings->shipping_fee_satang / 100,
                'free_over' => $settings->free_shipping_over_satang === null ? null : $settings->free_shipping_over_satang / 100,
            ],
            'accepting' => $settings->accept_orders,
        ]);
    }

    public function store(Request $request, LabProject $project): JsonResponse
    {
        $input = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.product' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.choice' => ['nullable', 'string', 'max:160'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\-.\s]{6,}$/'],
            'email' => ['nullable', 'string', 'email', 'max:254'],
            'address' => ['required', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'string', 'max:200'],
            'code' => ['nullable', 'string', 'max:40'],
        ], [
            'items.required' => 'ตะกร้ายังว่างอยู่',
            'items.min' => 'ตะกร้ายังว่างอยู่',
            'items.*.qty.min' => 'จำนวนต้องอย่างน้อย 1 ชิ้น',
            'name.required' => 'กรุณากรอกชื่อผู้รับ',
            'phone.required' => 'กรุณากรอกเบอร์โทร',
            'phone.regex' => 'กรุณากรอกเบอร์โทรให้ถูกต้อง',
            'email.email' => 'กรุณากรอกอีเมลให้ถูกต้อง',
            'address.required' => 'กรุณากรอกที่อยู่จัดส่ง',
        ]);

        // A filled hidden field means a bot: answer as if it worked, keep nothing.
        if (filled($input['website'] ?? null)) return response()->json(['ok' => true], 201);

        try {
            [$order, $token, $isNew] = $this->orders->place(
                $project,
                $input['items'],
                ['name' => trim($input['name']), 'phone' => trim($input['phone']), 'email' => $input['email'] ?? null],
                trim($input['address']),
                isset($input['note']) ? trim($input['note']) : null,
                strtolower($input['idempotency_key']),
                hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
                $input['code'] ?? null,
            );
        } catch (ShopClosed) {
            return response()->json(['message' => 'ร้านปิดรับคำสั่งซื้อชั่วคราว'], 409);
        } catch (OutOfStock $error) {
            return response()->json(['message' => $error->getMessage()], 409);
        }

        if ($isNew) {
            if (filled($order->customer['email'] ?? null)) Mail::to($order->customer['email'])->queue(new OrderPlacedMail($order));
            if (filled($project->user?->email)) Mail::to($project->user)->queue(new OrderReceivedMail($order));
        }

        return response()->json(['ok' => true, 'order' => $order->load('items', 'payments')->publicView($project->shopSettingsOrDefault()), 'token' => $token], $isNew ? 201 : 200);
    }

    /** What the cart costs with a discount code, so the buyer sees the money off before ordering. */
    public function quote(Request $request, LabProject $project): JsonResponse
    {
        $input = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.product' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'code' => ['nullable', 'string', 'max:40'],
        ], ['items.required' => 'ตะกร้ายังว่างอยู่', 'items.min' => 'ตะกร้ายังว่างอยู่']);

        $quote = $this->orders->quote($project, $input['items'], $input['code'] ?? null);

        return response()->json([
            'subtotal' => $quote['subtotal'] / 100, 'discount' => $quote['discount'] / 100, 'shipping' => $quote['shipping'] / 100,
            'total' => $quote['total'] / 100, 'code' => $quote['code'], 'label' => $quote['label'],
        ]);
    }

    public function show(Request $request, LabProject $project, string $number): JsonResponse
    {
        $order = $this->orders->findForBuyer($project, $number, (string) $request->query('token', ''));
        abort_if($order === null, 404, 'ไม่พบคำสั่งซื้อนี้');

        return response()->json(['order' => $order->load('items', 'payments')->publicView($project->shopSettingsOrDefault())]);
    }

    /** Sends the buyer to Stripe to pay by card or PromptPay. They come back to the site page they paid from. */
    public function stripe(Request $request, LabProject $project, string $number, ShopStripe $stripe): JsonResponse
    {
        $order = $this->orders->findForBuyer($project, $number, (string) $request->query('token', ''));
        abort_if($order === null, 404, 'ไม่พบคำสั่งซื้อนี้');
        $origin = rtrim((string) $request->header('Origin', ''), '/');
        $input = $request->validate(['return_url' => ['required', 'string', 'max:500', 'url:https,http']]);
        // The buyer may only come back to the site they are paying on.
        if ($origin === '' || ! (str_starts_with($input['return_url'], $origin.'/') || $input['return_url'] === $origin)) {
            return response()->json(['message' => 'The return address is not on this site.', 'errors' => ['return_url' => ['The return address is not on this site.']]], 422);
        }

        try {
            return response()->json(['url' => $stripe->startCheckout($order, $input['return_url'])]);
        } catch (OrderStateError) {
            return response()->json(['message' => $order->status === 'awaiting_payment' ? 'ร้านยังไม่เปิดรับบัตร' : 'คำสั่งซื้อนี้ไม่ต้องชำระเงินแล้ว'], 409);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'เปิดหน้าชำระเงินไม่สำเร็จ ลองอีกครั้ง หรือโอนผ่านพร้อมเพย์แทน'], 502);
        }
    }

    public function slip(Request $request, LabProject $project, string $number): JsonResponse
    {
        $order = $this->orders->findForBuyer($project, $number, (string) $request->query('token', ''));
        abort_if($order === null, 404, 'ไม่พบคำสั่งซื้อนี้');
        $request->validate(['slip' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']], [
            'slip.required' => 'กรุณาเลือกรูปสลิป',
            'slip.image' => 'สลิปต้องเป็นรูปภาพ',
            'slip.mimes' => 'สลิปต้องเป็นรูป JPG, PNG หรือ WebP',
            'slip.max' => 'รูปสลิปต้องไม่เกิน 5 MB',
        ]);

        try {
            $this->orders->submitSlip($order, $request->file('slip'));
        } catch (OrderStateError $error) {
            return response()->json(['message' => $order->status === 'awaiting_payment' ? 'ร้านกำลังตรวจสลิปที่ส่งมาแล้ว' : 'คำสั่งซื้อนี้ไม่ต้องชำระเงินแล้ว'], 409);
        }

        return response()->json(['ok' => true, 'order' => $order->fresh()->load('items', 'payments')->publicView($project->shopSettingsOrDefault())], 201);
    }
}
