<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the buyer that their order is on its way, with the tracking number. */
class OrderShippedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'จัดส่งแล้ว คำสั่งซื้อ '.$this->order->number);
    }

    public function content(): Content
    {
        $tracking = filled($this->order->tracking_number) ? '<p>เลขพัสดุ: <strong>'.e($this->order->tracking_number).'</strong></p>' : '';

        return new Content(htmlString: '<p>'.e($this->order->project?->title ?: 'ร้านค้า').' จัดส่งคำสั่งซื้อ <strong>'.e($this->order->number).'</strong> แล้ว</p>'.$tracking);
    }
}
