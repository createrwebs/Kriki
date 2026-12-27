<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the shop owner that a buyer placed an order. */
class OrderReceivedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'คำสั่งซื้อใหม่ '.$this->order->number.' ยอด ฿'.number_format($this->order->total_satang / 100, 2));
    }

    public function content(): Content
    {
        $c = $this->order->customer;
        $who = '<p><strong>ผู้รับ</strong><br>'.e($c['name'] ?? '').' · '.e($c['phone'] ?? '').(filled($c['email'] ?? null) ? ' · '.e($c['email']) : '')
            .'<br>'.nl2br(e($this->order->shipping_address)).'</p>';
        $note = filled($this->order->note) ? '<p><strong>หมายเหตุ</strong><br>'.nl2br(e($this->order->note)).'</p>' : '';

        return new Content(htmlString: '<p>มีคำสั่งซื้อใหม่บนเว็บของคุณ</p>'.OrderMailParts::items($this->order).$who.$note
            .'<p><a href="'.e(route('projects.shop', $this->order->project)).'">เปิดหน้าคำสั่งซื้อ</a></p>');
    }
}
