<?php

namespace App\Mail;

use App\Models\SiteFormEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells a site owner that a visitor sent one of their site's forms. */
class SiteFormEntryMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public SiteFormEntry $entry) {}

    public function envelope(): Envelope
    {
        $site = $this->entry->project?->title ?: 'เว็บไซต์ของคุณ';

        return new Envelope(subject: 'มีข้อความใหม่จากฟอร์ม "'.$this->entry->form_title.'" บน '.$site);
    }

    public function content(): Content
    {
        $rows = collect($this->entry->data)
            ->map(fn (array $field): string => '<p><strong>'.e($field['label']).'</strong><br>'.nl2br(e($field['value'])).'</p>')
            ->implode('');
        $inbox = route('projects.inbox', $this->entry->project);

        return new Content(htmlString: '<p>มีผู้เข้าชมส่งฟอร์ม <strong>'.e($this->entry->form_title).'</strong></p>'.$rows
            .'<p><a href="'.e($inbox).'">เปิดกล่องข้อความของเว็บนี้</a></p>');
    }
}
