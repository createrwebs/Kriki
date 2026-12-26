<?php

namespace App\Http\Controllers\Booking;

use App\Http\Controllers\Controller;
use App\Lab\Booking\BookingCalendar;
use App\Lab\Booking\SlotTaken;
use App\Models\Booking;
use Illuminate\Http\Response;

/** The page the link in a booking email opens, where the visitor can cancel their booking. */
final class BookingCancelController extends Controller
{
    public function __construct(private readonly BookingCalendar $calendar) {}

    public function show(string $token): Response
    {
        return $this->page($this->booking($token), $token);
    }

    public function destroy(string $token): Response
    {
        $booking = $this->booking($token);
        try {
            $this->calendar->cancel($booking);
        } catch (SlotTaken) {
            return $this->page($booking, $token, 409);
        }

        return $this->page($booking->fresh(), $token);
    }

    private function booking(string $token): Booking
    {
        return $this->calendar->findByToken($token) ?? abort(404);
    }

    private function page(Booking $booking, string $token, int $status = 200): Response
    {
        return response()->view('booking.cancel', [
            'booking' => $booking,
            'token' => $token,
            'when' => $this->calendar->describe($booking),
            'site' => $booking->project?->title ?: 'เว็บไซต์',
        ], $status)->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
