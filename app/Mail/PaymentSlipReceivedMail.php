<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the shop owner that a buyer sent a transfer slip to check. */
class PaymentSlipReceivedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'มีสลิปโอนเงินรอตรวจ คำสั่งซื้อ '.$this->order->number);
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>ผู้ซื้อส่งสลิปโอนเงินสำหรับคำสั่งซื้อ <strong>'.e($this->order->number).'</strong> ยอด ฿'.number_format($this->order->total_satang / 100, 2).'</p>'
            .'<p>กรุณาเช็กยอดเงินเข้าบัญชีของคุณก่อนกดรับสลิป</p>'
            .'<p><a href="'.e(route('projects.shop', $this->order->project)).'">เปิดหน้าคำสั่งซื้อ</a></p>');
    }
}
