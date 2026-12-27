<?php

namespace App\Lab\Builder;

/**
 * Where a button on a customer site may send a visitor.
 *
 * Kept in step with resources/js/builder/links.js, which the Builder and the
 * compiled site use. Only plain page paths, phone numbers, email addresses and
 * https pages are allowed, so a button can never run script or leave the
 * visitor on a page of the site that does not exist.
 */
final class SiteLinks
{
    public const LABEL_MAX = 40;

    public const HREF_MAX = 300;

    private const ANCHOR = '/^s-[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    /** @param list<string> $routes */
    public static function problem(mixed $href, array $routes): ?string
    {
        if (! is_string($href) || $href === '' || mb_strlen($href) > self::HREF_MAX) {
            return 'Enter a link of up to '.self::HREF_MAX.' characters.';
        }
        if (preg_match('/[\s"\'<>\\\\`]/u', $href) === 1) {
            return 'A link may not contain spaces or quote marks.';
        }

        if (str_starts_with($href, '/') && ! str_starts_with($href, '//')) {
            [$path, $anchor] = array_pad(explode('#', $href, 2), 2, null);
            if (! in_array($path, $routes, true)) {
                return 'Link to a page of this website.';
            }
            if ($anchor !== null && preg_match(self::ANCHOR, $anchor) !== 1) {
                return 'Link to a section of this website.';
            }

            return null;
        }
        if (str_starts_with($href, 'tel:')) {
            return preg_match('/^tel:\+?[0-9][0-9-]{5,19}$/D', $href) === 1 ? null : 'Enter a phone number with digits only.';
        }
        if (str_starts_with($href, 'mailto:')) {
            return filter_var(substr($href, 7), FILTER_VALIDATE_EMAIL) !== false ? null : 'Enter one email address.';
        }
        if (str_starts_with($href, 'https://')) {
            $host = parse_url($href, PHP_URL_HOST);

            return is_string($host) && preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/iD', $host) === 1
                ? null
                : 'Enter a web address that starts with https://.';
        }

        return 'Link to a page of this website, a phone number, an email address or an https address.';
    }

    public static function labelProblem(mixed $label): ?string
    {
        if (! is_string($label) || preg_match('/^[\s\p{Z}\x{FEFF}]*$/uD', $label) === 1 || mb_strlen($label) > self::LABEL_MAX) {
            return 'Give the button 1 to '.self::LABEL_MAX.' characters.';
        }

        return null;
    }

    /**
     * Keep an action only when it is safe to show; an AI answer or an old draft
     * with a bad button loses the button, never the section.
     *
     * @param list<string> $routes
     * @return array{label: string, href: string}|null
     */
    public static function clean(mixed $action, array $routes): ?array
    {
        if (! is_array($action)) {
            return null;
        }
        $label = is_string($action['label'] ?? null) ? trim(mb_substr($action['label'], 0, self::LABEL_MAX)) : null;
        $href = is_string($action['href'] ?? null) ? trim($action['href']) : null;
        if (self::labelProblem($label) !== null || self::problem($href, $routes) !== null) {
            return null;
        }

        return ['label' => $label, 'href' => $href];
    }
}
