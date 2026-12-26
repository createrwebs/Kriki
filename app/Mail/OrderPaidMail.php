<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the buyer that the shop received their payment. */
class OrderPaidMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'ได้รับชำระเงินแล้ว คำสั่งซื้อ '.$this->order->number);
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>'.e($this->order->project?->title ?: 'ร้านค้า').' ได้รับชำระเงินสำหรับคำสั่งซื้อ <strong>'.e($this->order->number).'</strong> แล้ว และจะจัดส่งให้เร็วที่สุด</p>'
            .OrderMailParts::items($this->order));
    }
}
