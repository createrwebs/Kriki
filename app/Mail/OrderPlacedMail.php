<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the buyer their order was received, with what they ordered and what to pay. */
class OrderPlacedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'ได้รับคำสั่งซื้อ '.$this->order->number.' จาก '.($this->order->project?->title ?: 'ร้านค้า'));
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>สวัสดีคุณ '.e($this->order->customer['name'] ?? '').'</p>'
            .'<p>เราได้รับคำสั่งซื้อเลขที่ <strong>'.e($this->order->number).'</strong> แล้ว</p>'
            .OrderMailParts::items($this->order)
            .'<p>'.e($this->order->project?->title ?: 'ร้านค้า').' จะติดต่อเรื่องการชำระเงินและการจัดส่งกับคุณ</p>');
    }
}
