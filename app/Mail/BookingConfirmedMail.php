<?php

namespace App\Mail;

use App\Lab\Booking\BookingCalendar;
use App\Lab\Booking\BookingIcs;
use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the visitor their booking was received, with a link to cancel it. */
class BookingConfirmedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Booking $booking, public string $cancelToken) {}

    public function envelope(): Envelope
    {
        $site = $this->booking->project?->title ?: 'เว็บไซต์';
        $what = $this->booking->status === 'pending' ? 'ได้รับคำขอจอง' : 'ยืนยันการจอง';

        return new Envelope(subject: $what.' '.$this->booking->service_name.' กับ '.$site);
    }

    public function content(): Content
    {
        $when = app(BookingCalendar::class)->describe($this->booking);
        $site = e($this->booking->project?->title ?: 'เว็บไซต์');
        $status = $this->booking->status === 'pending'
            ? '<p>'.$site.' จะยืนยันเวลานี้กับคุณอีกครั้ง</p>'
            : '<p>การจองของคุณได้รับการยืนยันแล้ว</p>';
        $cancel = url('/bookings/cancel/'.$this->cancelToken);

        return new Content(htmlString: '<p>สวัสดีคุณ '.e($this->booking->customer_name).'</p>'.$status
            .'<p><strong>'.e($this->booking->service_name).($this->booking->staff_name ? ' กับ '.e($this->booking->staff_name) : '').'</strong><br>'.e($when).'</p>'
            .($this->booking->status === 'confirmed' ? '<p><a href="'.e(BookingIcs::googleLink($this->booking)).'">เพิ่มลงปฏิทิน Google</a> หรือเปิดไฟล์ปฏิทินที่แนบมา</p>' : '')
            .'<p>ถ้าไปไม่ได้ <a href="'.e($cancel).'">ยกเลิกการจองที่นี่</a></p>');
    }

    /** A pending booking gets its calendar file when the owner confirms it. */
    public function attachments(): array
    {
        if ($this->booking->status !== 'confirmed') {
            return [];
        }

        return [Attachment::fromData(fn () => BookingIcs::for($this->booking), 'booking.ics')->withMime('text/calendar; charset=UTF-8')];
    }
}
