<?php

namespace App\Lab\Booking;

use App\Models\Booking;

/** A calendar file (.ics) for a booking, so the customer can add it to their phone's calendar in one tap. */
final class BookingIcs
{
    public static function for(Booking $booking): string
    {
        $site = $booking->project?->title ?: 'Website';
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Krikkit//Bookings//TH',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:booking-'.$booking->getKey().'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'krikkit'),
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$booking->starts_at->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$booking->ends_at->utc()->format('Ymd\THis\Z'),
            'SUMMARY:'.self::text($booking->service_name.' - '.$site),
            'DESCRIPTION:'.self::text('นัดของคุณ '.$booking->customer_name.' กับ '.$site),
            'STATUS:CONFIRMED',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /** A link that opens Google Calendar with the booking filled in. */
    public static function googleLink(Booking $booking): string
    {
        $site = $booking->project?->title ?: 'Website';

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $booking->service_name.' - '.$site,
            'dates' => $booking->starts_at->utc()->format('Ymd\THis\Z').'/'.$booking->ends_at->utc()->format('Ymd\THis\Z'),
            'details' => 'นัดของคุณ '.$booking->customer_name.' กับ '.$site,
        ]);
    }

    private static function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $value);
    }

    /** RFC 5545 lines may be at most 75 bytes; longer ones continue on lines that start with a space. */
    private static function fold(string $line): string
    {
        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current.$char) > 75) {
                $out .= $current."\r\n ";
                $current = '';
            }
            $current .= $char;
        }

        return $out.$current;
    }
}
