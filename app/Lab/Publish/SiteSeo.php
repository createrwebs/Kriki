<?php

namespace App\Lab\Publish;

/**
 * Titles, descriptions and share pictures for a published Builder site.
 *
 * The compiled site carries public/seo.json (made by fromBlueprint). When the
 * site is served, page() writes the matching tags into the page shell so search
 * engines and LINE or Facebook previews see each page's own title and text.
 * A site with a news section also gets one page per published post at /news/{key}
 * (see article()), and those pages are listed in its sitemap.
 */
final class SiteSeo
{
    public const DESCRIPTION_MAX = 160;

    /** The address of one post's own page on a site with a news section. */
    public const ARTICLE_PATH = '~^/news/([a-z0-9]{8})/?$~';

    private const IMAGE_TAG = '~\[(?:Hero|Section)\s+Image:\s*((?:https://images\.unsplash\.com/|/build/assets/|/assets/|/storage/)[^\s\]]+)\]~i';

    /** @return array{name: string, news: bool, pages: array<string, array{title: string, description: string, image: ?string}>} */
    public static function fromBlueprint(array $blueprint): array
    {
        $brand = (string) $blueprint['shared']['brand'];
        $homeImage = null;
        $news = false;
        $pages = [];
        foreach ($blueprint['pages'] as $index => $page) {
            $image = null;
            $text = '';
            foreach ($page['sections'] as $section) {
                $news = $news || ($section['type'] ?? null) === 'news';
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

        return ['name' => $brand, 'news' => $news, 'pages' => $pages];
    }

    /** The key in a path such as /news/ab12cd34, when the site has a news section and no page of its own at that path. */
    public static function articleKey(?array $seo, string $path): ?string
    {
        if (! is_array($seo) || ($seo['news'] ?? false) !== true) {
            return null;
        }
        $route = rawurldecode($path);
        if (isset($seo['pages'][rtrim($route, '/') ?: '/'])) {
            return null;
        }

        return preg_match(self::ARTICLE_PATH, $route, $m) === 1 ? $m[1] : null;
    }

    /**
     * The page shell for one published post: its own title, description, share picture and
     * article markup for search engines, and the post itself as plain HTML for crawlers that
     * do not run the site's script (the script draws the styled page over it).
     *
     * @param  array{key: string, title: string, summary: ?string, body: string, image: ?string, published_at: ?string, updated_at?: ?string, date: ?string}  $post
     */
    public static function article(string $html, array $seo, array $post, string $origin): string
    {
        $e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $brand = (string) ($seo['name'] ?? '');
        $title = trim((string) $post['title']).($brand !== '' ? ' | '.$brand : '');
        $summary = trim((string) ($post['summary'] ?? ''));
        $description = $summary !== '' ? self::shorten(self::plain($summary)) : self::shorten(self::plain((string) $post['body']));
        $url = rtrim($origin, '/').'/news/'.$post['key'];
        $image = is_string($post['image'] ?? null) && preg_match('~^https?://~', $post['image']) === 1 ? $post['image'] : null;

        $tags = [
            '<meta name="description" content="'.$e($description).'">',
            '<link rel="canonical" href="'.$e($url).'">',
            '<meta property="og:type" content="article">',
            '<meta property="og:site_name" content="'.$e($brand).'">',
            '<meta property="og:title" content="'.$e($post['title']).'">',
            '<meta property="og:description" content="'.$e($description).'">',
            '<meta property="og:url" content="'.$e($url).'">',
        ];
        if (filled($post['published_at'] ?? null)) {
            $tags[] = '<meta property="article:published_time" content="'.$e($post['published_at']).'">';
        }
        if ($image !== null) {
            $tags[] = '<meta property="og:image" content="'.$e($image).'">';
            $tags[] = '<meta name="twitter:card" content="summary_large_image">';
        }
        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => mb_substr(trim((string) $post['title']), 0, 110),
            'description' => $description,
            'datePublished' => $post['published_at'] ?? null,
            'dateModified' => $post['updated_at'] ?? $post['published_at'] ?? null,
            'image' => $image !== null ? [$image] : null,
            'mainEntityOfPage' => $url,
            'publisher' => $brand !== '' ? ['@type' => 'Organization', 'name' => $brand] : null,
        ], fn ($value) => $value !== null && $value !== '');
        // JSON_HEX_TAG keeps a "</script>" in the text from closing the tag.
        $tags[] = '<script type="application/ld+json">'.json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR).'</script>';

        $paragraphs = array_filter(array_map('trim', preg_split('/\n\s*\n/u', (string) $post['body']) ?: []), fn ($p) => $p !== '');
        $body = '<article class="bp-prerender"><p><a href="/">'.$e($brand).'</a></p><h1>'.$e($post['title']).'</h1>'
            .(filled($post['date'] ?? null) ? '<p><time datetime="'.$e($post['published_at'] ?? '').'">'.$e($post['date']).'</time></p>' : '')
            .implode('', array_map(fn ($p) => '<p>'.nl2br($e($p), false).'</p>', $paragraphs))
            .'</article>';

        $html = self::withHead($html, implode('', $tags), '<title>'.$e($title).'</title>');

        $root = '<div id="root"></div>';
        $at = strpos($html, $root);

        return $at === false ? $html : substr_replace($html, '<div id="root">'.$body.'</div>', $at, strlen($root));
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

    /** @param  list<array{key: string, lastmod: ?string}>  $posts  the site's published posts, for a site with a news section */
    public static function sitemap(array $seo, string $origin, array $posts = []): string
    {
        $origin = rtrim($origin, '/');
        $urls = '';
        foreach (array_keys($seo['pages'] ?? []) as $route) {
            $path = $route === '/' ? '/' : implode('/', array_map('rawurlencode', explode('/', $route)));
            $urls .= '<url><loc>'.htmlspecialchars($origin.$path, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>';
        }
        foreach ($posts as $post) {
            if (preg_match('/^[a-z0-9]{8}$/', (string) $post['key']) !== 1) continue;
            $urls .= '<url><loc>'.htmlspecialchars($origin.'/news/'.$post['key'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>'
                .(filled($post['lastmod'] ?? null) ? '<lastmod>'.htmlspecialchars((string) $post['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</lastmod>' : '')
                .'</url>';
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
