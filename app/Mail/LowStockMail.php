<?php

namespace App\Mail;

use App\Models\LabProject;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the shop owner that an order took some products down to their low-stock line. */
class LowStockMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param  list<array{name: string, left: int}>  $products */
    public function __construct(public LabProject $project, public array $products) {}

    public function envelope(): Envelope
    {
        $first = $this->products[0];

        return new Envelope(subject: count($this->products) === 1
            ? $first['name'].' เหลือ '.$first['left'].' ชิ้น'
            : 'สินค้า '.count($this->products).' รายการใกล้หมด');
    }

    public function content(): Content
    {
        $rows = collect($this->products)->map(fn (array $p) => '<li>'.e($p['name']).': เหลือ '.$p['left'].' ชิ้น</li>')->implode('');

        return new Content(htmlString: '<p>สินค้าในร้านของคุณใกล้หมดแล้ว</p><ul>'.$rows.'</ul>'
            .'<p><a href="'.e(route('projects.shop', $this->project).'?tab=products').'">เปิดหน้าสินค้าเพื่อเติมสต็อก</a></p>');
    }
}
