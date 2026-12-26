<?php

namespace App\Lab\Builder;

/** The platform addresses a Builder site's live parts talk to: its forms and its booking section. */
final class SiteEndpoints
{
    public const EMPTY = ['forms' => null, 'bookings' => null];

    /** @return array{forms: string, bookings: string} */
    public static function for(string $projectUuid): array
    {
        return [
            'forms' => url('/api/site-forms/'.$projectUuid),
            'bookings' => url('/api/site-bookings/'.$projectUuid),
        ];
    }
}
