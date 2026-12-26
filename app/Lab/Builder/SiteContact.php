<?php

namespace App\Lab\Builder;

/**
 * The ways a visitor can reach the business, shown in the site's header, footer
 * and floating buttons. Kept in step with contactProblems() in links.js.
 */
final class SiteContact
{
    public const KEYS = ['phone', 'line', 'facebook', 'instagram', 'email', 'hours', 'float'];

    private const LINE_ID = '/^@[A-Za-z0-9._-]{2,30}$/D';

    /** @return array<string, string> problems keyed by field */
    public static function problems(mixed $contact): array
    {
        if (! is_array($contact)) {
            return ['contact' => 'Contact details must be a list of fields.'];
        }
        $problems = [];
        foreach ($contact as $key => $value) {
            $problem = match ($key) {
                'phone' => is_string($value) && preg_match('/^\+?[0-9][0-9 -]{5,19}$/D', $value) === 1 ? null : 'Enter a phone number with digits only.',
                'line' => is_string($value) && self::lineUrl($value) !== null ? null : 'Enter a LINE ID such as @yourshop, or a line.me or lin.ee link.',
                'facebook' => self::hostIn($value, ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'fb.com', 'www.fb.com']) ? null : 'Enter a facebook.com link.',
                'instagram' => self::hostIn($value, ['instagram.com', 'www.instagram.com']) ? null : 'Enter an instagram.com link.',
                'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? null : 'Enter one email address.',
                'hours' => is_string($value) && preg_match('/^[\s\p{Z}\x{FEFF}]*$/uD', $value) !== 1 && mb_strlen($value) <= 120 ? null : 'Write the opening hours in up to 120 characters.',
                'float' => is_bool($value) ? null : 'Expected true or false.',
                default => 'Unsupported contact field.',
            };
            if ($problem !== null) {
                $problems[(string) $key] = $problem;
            }
        }

        return $problems;
    }

    /** Keep the good fields of an AI answer and drop the rest; null when nothing is left. */
    public static function clean(mixed $contact): ?array
    {
        if (! is_array($contact)) {
            return null;
        }
        $kept = [];
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $contact)) {
                $value = is_string($contact[$key]) ? trim($contact[$key]) : $contact[$key];
                if (self::problems([$key => $value]) === []) {
                    $kept[$key] = $value;
                }
            }
        }

        return array_diff_key($kept, ['float' => true]) === [] ? null : $kept;
    }

    /** @return array<string, string> */
    public static function links(array $contact): array
    {
        $links = [];
        if (isset($contact['phone'])) $links['phone'] = 'tel:'.preg_replace('/[ -]/', '', $contact['phone']);
        if (isset($contact['line'])) $links['line'] = self::lineUrl($contact['line']);
        if (isset($contact['facebook'])) $links['facebook'] = $contact['facebook'];
        if (isset($contact['instagram'])) $links['instagram'] = $contact['instagram'];
        if (isset($contact['email'])) $links['email'] = 'mailto:'.$contact['email'];

        return $links;
    }

    private static function lineUrl(string $value): ?string
    {
        if (preg_match(self::LINE_ID, $value) === 1) {
            return 'https://line.me/R/ti/p/'.$value;
        }

        return self::hostIn($value, ['line.me', 'lin.ee']) ? $value : null;
    }

    /** @param list<string> $hosts */
    private static function hostIn(mixed $value, array $hosts): bool
    {
        if (! is_string($value) || ! str_starts_with($value, 'https://') || mb_strlen($value) > 300 || preg_match('/[\s"\'<>\\\\`]/u', $value) === 1) {
            return false;
        }

        return in_array(strtolower((string) parse_url($value, PHP_URL_HOST)), $hosts, true);
    }
}
