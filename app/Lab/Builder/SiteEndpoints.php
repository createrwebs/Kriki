<?php

namespace App\Lab\Builder;

/** The platform addresses a Builder site's live parts talk to: its forms, its booking section and its shop. */
final class SiteEndpoints
{
    public const EMPTY = ['forms' => null, 'bookings' => null, 'shop' => null];

    /** @return array{forms: string, bookings: string, shop: string} */
    public static function for(string $projectUuid): array
    {
        return [
            'forms' => url('/api/site-forms/'.$projectUuid),
            'bookings' => url('/api/site-bookings/'.$projectUuid),
            'shop' => url('/api/site-shop/'.$projectUuid),
        ];
    }
}
