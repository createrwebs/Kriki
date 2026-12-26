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

/** Tells the customer that the owner confirmed, moved or cancelled their booking, or reminds them the day before. */
class BookingNoticeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const KINDS = ['confirmed', 'moved', 'cancelled', 'reminder'];

    public function __construct(public Booking $booking, public string $kind) {}

    public function envelope(): Envelope
    {
        $site = $this->booking->project?->title ?: 'เว็บไซต์';
        $subject = match ($this->kind) {
            'confirmed' => 'ยืนยันการจอง '.$this->booking->service_name.' กับ '.$site,
            'moved' => 'เปลี่ยนเวลานัด '.$this->booking->service_name.' กับ '.$site,
            'cancelled' => 'ยกเลิกการจอง '.$this->booking->service_name.' กับ '.$site,
            default => 'เตือนนัดพรุ่งนี้: '.$this->booking->service_name.' กับ '.$site,
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $calendar = app(BookingCalendar::class);
        $when = e($calendar->describe($this->booking));
        $site = e($this->booking->project?->title ?: 'เว็บไซต์');
        $what = '<p><strong>'.e($this->booking->service_name).($this->booking->staff_name ? ' กับ '.e($this->booking->staff_name) : '').'</strong><br>'.$when.'</p>';
        $lead = match ($this->kind) {
            'confirmed' => '<p>'.$site.' ยืนยันการจองของคุณแล้ว</p>',
            'moved' => '<p>'.$site.' เปลี่ยนเวลานัดของคุณเป็นเวลาใหม่ตามนี้</p>',
            'cancelled' => '<p>'.$site.' ยกเลิกการจองนี้แล้ว ถ้าต้องการนัดใหม่ จองเวลาอื่นได้ที่เว็บไซต์ หรือติดต่อร้านโดยตรง</p>',
            default => '<p>เตือนว่าคุณมีนัดกับ '.$site.' ตามนี้</p>',
        };
        $more = '';
        if ($this->kind !== 'cancelled') {
            $cancel = url('/bookings/cancel/'.$calendar->manageToken($this->booking));
            $more = '<p><a href="'.e(BookingIcs::googleLink($this->booking)).'">เพิ่มลงปฏิทิน Google</a> หรือเปิดไฟล์ปฏิทินที่แนบมา</p>'
                .'<p>ถ้าไปไม่ได้ <a href="'.e($cancel).'">ยกเลิกการจองที่นี่</a></p>';
        }

        return new Content(htmlString: '<p>สวัสดีคุณ '.e($this->booking->customer_name).'</p>'.$lead.$what.$more);
    }

    public function attachments(): array
    {
        if ($this->kind === 'cancelled') {
            return [];
        }

        return [Attachment::fromData(fn () => BookingIcs::for($this->booking), 'booking.ics')->withMime('text/calendar; charset=UTF-8')];
    }
}
