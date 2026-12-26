<?php

namespace App\Mail;

use App\Lab\Booking\BookingCalendar;
use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the site owner that a visitor booked a time. */
class BookingReceivedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Booking $booking) {}

    public function envelope(): Envelope
    {
        $when = app(BookingCalendar::class)->describe($this->booking);

        return new Envelope(subject: 'มีการจองใหม่: '.$this->booking->service_name.' '.$when);
    }

    public function content(): Content
    {
        $b = $this->booking;
        $rows = [
            'บริการ' => $b->service_name,
            'ผู้ให้บริการ' => $b->staff_name,
            'เวลา' => app(BookingCalendar::class)->describe($b),
            'ชื่อ' => $b->customer_name,
            'เบอร์โทร' => $b->phone,
            'อีเมล' => $b->email,
            'หมายเหตุ' => $b->note,
        ];
        $html = collect($rows)->filter(fn ($value) => filled($value))
            ->map(fn ($value, $label) => '<p><strong>'.e($label).'</strong><br>'.nl2br(e((string) $value)).'</p>')->implode('');
        $page = route('projects.bookings', $b->project);
        $ask = $b->status === 'pending' ? '<p>การจองนี้รอคุณยืนยัน</p>' : '';

        return new Content(htmlString: '<p>มีผู้จองผ่านเว็บไซต์ของคุณ</p>'.$ask.$html.'<p><a href="'.e($page).'">เปิดตารางการจอง</a></p>');
    }
}
