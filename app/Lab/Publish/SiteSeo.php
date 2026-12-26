<?php

namespace App\Lab\Publish;

/**
 * Titles, descriptions and share pictures for a published Builder site.
 *
 * The compiled site carries public/seo.json (made by fromBlueprint). When the
 * site is served, page() writes the matching tags into the page shell so search
 * engines and LINE or Facebook previews see each page's own title and text.
 */
final class SiteSeo
{
    public const DESCRIPTION_MAX = 160;

    private const IMAGE_TAG = '~\[(?:Hero|Section)\s+Image:\s*((?:https://images\.unsplash\.com/|/build/assets/|/assets/|/storage/)[^\s\]]+)\]~i';

    /** @return array{name: string, pages: array<string, array{title: string, description: string, image: ?string}>} */
    public static function fromBlueprint(array $blueprint): array
    {
        $brand = (string) $blueprint['shared']['brand'];
        $homeImage = null;
        $pages = [];
        foreach ($blueprint['pages'] as $index => $page) {
            $image = null;
            $text = '';
            foreach ($page['sections'] as $section) {
                $body = (string) $section['body'];
                if ($image === null && preg_match(self::IMAGE_TAG, $body, $m) === 1) {
                    $image = self::absoluteImage($m[1]);
                }
                if ($text === '') {
                    $text = self::plain($body);
                }
            }
            if ($index === 0) {
                $homeImage = $image;
            }
            $description = isset($page['description']) && trim((string) $page['description']) !== ''
                ? trim((string) $page['description'])
                : self::shorten($text !== '' ? $text : (string) $blueprint['title']);
            $pages[$page['route']] = [
                'title' => $index === 0 ? $brand : $page['title'].' | '.$brand,
                'description' => $description,
                'image' => $image ?? $homeImage,
            ];
        }

        return ['name' => $brand, 'pages' => $pages];
    }

    /**
     * @return array{0: string, 1: int} the page shell with this page's tags, and the HTTP status
     */
    public static function page(string $html, ?array $seo, string $path, string $origin): array
    {
        if (! is_array($seo) || ! is_array($seo['pages'] ?? null)) {
            return [$html, 200];
        }
        $route = rawurldecode($path);
        $route = $route === '/' ? '/' : (rtrim($route, '/') ?: '/');
        $page = $seo['pages'][$route] ?? null;
        if (! is_array($page)) {
            return [self::withHead($html, '<meta name="robots" content="noindex">', null), 404];
        }

        $e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = (string) ($page['title'] ?? $seo['name'] ?? '');
        $description = (string) ($page['description'] ?? '');
        $url = rtrim($origin, '/').($route === '/' ? '/' : implode('/', array_map('rawurlencode', explode('/', $route))));
        $tags = [
            '<meta name="description" content="'.$e($description).'">',
            '<link rel="canonical" href="'.$e($url).'">',
            '<meta property="og:type" content="website">',
            '<meta property="og:site_name" content="'.$e($seo['name'] ?? '').'">',
            '<meta property="og:title" content="'.$e($title).'">',
            '<meta property="og:description" content="'.$e($description).'">',
            '<meta property="og:url" content="'.$e($url).'">',
        ];
        $image = $page['image'] ?? null;
        if (is_string($image) && str_starts_with($image, '/assets/')) {
            $image = rtrim($origin, '/').$image;
        }
        if (is_string($image) && preg_match('~^https?://~', $image) === 1) {
            $tags[] = '<meta property="og:image" content="'.$e($image).'">';
            $tags[] = '<meta name="twitter:card" content="summary_large_image">';
        }

        return [self::withHead($html, implode('', $tags), '<title>'.$e($title).'</title>'), 200];
    }

    public static function sitemap(array $seo, string $origin): string
    {
        $origin = rtrim($origin, '/');
        $urls = '';
        foreach (array_keys($seo['pages'] ?? []) as $route) {
            $path = $route === '/' ? '/' : implode('/', array_map('rawurlencode', explode('/', $route)));
            $urls .= '<url><loc>'.htmlspecialchars($origin.$path, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls.'</urlset>'."\n";
    }

    public static function robots(string $origin): string
    {
        return "User-agent: *\nAllow: /\nSitemap: ".rtrim($origin, '/')."/sitemap.xml\n";
    }

    private static function withHead(string $html, string $tags, ?string $title): string
    {
        if ($title !== null) {
            $replaced = preg_replace('~<title>.*?</title>~is', str_replace(['\\', '$'], ['\\\\', '\\$'], $title), $html, 1, $count);
            $html = $count > 0 ? $replaced : $html;
            if ($count === 0) {
                $tags = $title.$tags;
            }
        }

        return preg_replace('~</head>~i', str_replace(['\\', '$'], ['\\\\', '\\$'], $tags).'</head>', $html, 1) ?? $html;
    }

    private static function plain(string $body): string
    {
        $text = preg_replace(['~\[(?:Hero|Section)\s+Image:[^\]]*\]~i', '~\[(?:widget|type):[^\]]*\]~i'], '', $body) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private static function shorten(string $text): string
    {
        return mb_strlen($text) <= 155 ? $text : rtrim(mb_substr($text, 0, 154)).'…';
    }

    private static function absoluteImage(string $url): string
    {
        // /assets/ files are copied into the site itself; /storage/ and /build/ stay on the app.
        return str_starts_with($url, '/storage/') || str_starts_with($url, '/build/') ? rtrim((string) config('app.url'), '/').$url : $url;
    }
}
