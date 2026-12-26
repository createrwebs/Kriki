<?php

namespace App\Mail;

use App\Models\Order;

/** The list of items and totals that both order emails show. */
final class OrderMailParts
{
    public static function items(Order $order): string
    {
        $baht = fn (int $satang) => '฿'.number_format($satang / 100, 2);
        $rows = $order->items->map(fn ($item) => '<tr><td>'.e($item->name).($item->choice ? ' ('.e($item->choice).')' : '').' × '.$item->qty.'</td>'
            .'<td style="text-align:right">'.$baht($item->unit_price_satang * $item->qty).'</td></tr>')->implode('');

        $discount = $order->discount_satang > 0
            ? '<tr><td>ส่วนลด'.($order->discount_code ? ' ('.e($order->discount_code).')' : '').'</td><td style="text-align:right">−'.$baht($order->discount_satang).'</td></tr>'
            : '';

        return '<table cellpadding="4" style="border-collapse:collapse">'.$rows.$discount
            .'<tr><td>ค่าจัดส่ง</td><td style="text-align:right">'.$baht($order->shipping_satang).'</td></tr>'
            .'<tr><td><strong>รวม</strong></td><td style="text-align:right"><strong>'.$baht($order->total_satang).'</strong></td></tr></table>';
    }
}
