<?php

namespace App\Lab\Builder;

final class BlueprintSource
{
    public const RENDERER_VERSION = 2;

    /**
     * Generate only code-owned React source; customer text is data, never executable source.
     * $endpoints are the platform addresses the site's forms and booking section use (see SiteEndpoints; none before there is a project).
     */
    public function compile(array $blueprint, string $draftUuid, int $revision, ?array $endpoints = null): array
    {
        $blueprint = (new BlueprintSchema)->validate($blueprint);
        $hash = hash('sha256', $this->json($blueprint, false));
        $public = array_intersect_key($blueprint, array_flip(['kind', 'title', 'shared', 'theme', 'pages']));
        $catalog = array_intersect_key((new TemplateCatalog)->all(), array_flip(['palettes', 'fonts', 'radii', 'styles']));
        $integrationPlan = (new TemplateCatalog)->integrationPlan($blueprint['template_id']);
        $manifest = ['draft_uuid' => $draftUuid, 'draft_revision' => $revision, 'blueprint_hash' => $hash, 'renderer_version' => self::RENDERER_VERSION];
        $files = [
            'package.json' => $this->json([
                'name' => 'krikkit-generated-site', 'private' => true, 'version' => '1.0.0', 'type' => 'module',
                'scripts' => ['dev' => 'vite', 'build' => 'vite build', 'preview' => 'vite preview'],
                'dependencies' => ['react' => '19.1.1', 'react-dom' => '19.1.1'],
                'devDependencies' => ['vite' => '^7.0.0'],
            ]),
            'index.html' => '<!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($blueprint['title']).'</title>'.$this->fontLink($blueprint['theme']['font'], $blueprint['theme']['style'] ?? null).'</head><body><div id="root"></div><script type="module" src="/src/main.jsx"></script></body></html>'."\n",
            'vite.config.js' => "export default { build: { target: 'es2022' } }\n",
            'src/main.jsx' => "import React from 'react'\nimport { createRoot } from 'react-dom/client'\nimport App from './App.jsx'\nimport './krikkit-site/site.css'\nimport './index.css'\ncreateRoot(document.getElementById('root')).render(<App />)\n",
            'src/App.jsx' => file_get_contents(resource_path('builder/generated-app.jsx')),
            'src/index.css' => "*{box-sizing:border-box}body{margin:0}button,input,textarea,select{font:inherit}h1,h2,h3,p{margin:0}a{color:inherit}#root>.bp-site{min-height:100vh;border:0;border-radius:0;font-size:16px}#root>.bp-site .bp-header,#root>.bp-site .bp-section,#root>.bp-site .bp-footer{padding-inline:max(24px,calc((100vw - 1100px)/2))}#root>.bp-site .bp-header nav a{font-size:14px}#root>.bp-site .bp-demo-action{font-size:15px;padding:12px 20px}#root>.bp-site .bp-contact{font-size:15px}#root>.bp-site .bp-header-call{font-size:15px}\n",
            'src/krikkit-site/SitePage.jsx' => file_get_contents(resource_path('js/builder/SitePage.jsx')),
            'src/krikkit-site/colors.js' => file_get_contents(resource_path('js/builder/colors.js')),
            'src/krikkit-site/links.js' => file_get_contents(resource_path('js/builder/links.js')),
            'src/krikkit-site/styled.jsx' => file_get_contents(resource_path('js/builder/styled.jsx')),
            'src/krikkit-site/site.css' => file_get_contents(resource_path('js/builder/site.css')),
            'src/krikkit-site/site.json' => $this->json($public),
            'src/krikkit-site/catalog.json' => $this->json($catalog),
            'src/krikkit-site/integration-plan.json' => $this->json($integrationPlan),
            'src/krikkit-site/source-manifest.json' => $this->json($manifest),
            'public/seo.json' => $this->json(\App\Lab\Publish\SiteSeo::fromBlueprint($blueprint)),
            'src/krikkit-site/endpoints.json' => $this->json(array_replace(SiteEndpoints::EMPTY, array_intersect_key($endpoints ?? [], SiteEndpoints::EMPTY))),
        ];

        // Pictures that come with the templates travel with the site, like the owner's own uploads.
        if (preg_match_all('~/assets/templates/([a-z0-9\-]{1,40}\.svg)~', $files['src/krikkit-site/site.json'], $matches)) {
            foreach (array_unique($matches[1]) as $artFile) {
                $diskPath = public_path('assets/templates/'.$artFile);
                if (is_file($diskPath)) {
                    $files['public/assets/templates/'.$artFile] = (string) file_get_contents($diskPath);
                }
            }
        }

        if (preg_match_all('~/assets/builder-uploads/([a-f0-9\-]{36}\.(?:jpg|png|webp|gif|avif))~i', $files['src/krikkit-site/site.json'], $matches)) {
            foreach (array_unique($matches[1]) as $uploadFile) {
                $diskPath = public_path('assets/builder-uploads/'.$uploadFile);
                if (is_file($diskPath)) {
                    $files['public/assets/builder-uploads/'.$uploadFile] = (string) file_get_contents($diskPath);
                }
            }
        }

        return ['manifest' => $manifest, 'files' => $files];
    }

    /** The web fonts the chosen typography and the style's headings need; system fonts need none. */
    private function fontLink(string $font, ?string $style = null): string
    {
        $catalog = (new TemplateCatalog)->all();
        $headingFont = $style !== null ? ($catalog['styles'][$style]['heading_font'] ?? null) : null;
        $families = [];
        foreach (array_unique(array_filter([$font, $headingFont], 'is_string')) as $name) {
            $family = $catalog['font_files'][$name] ?? null;
            if (is_string($family) && preg_match('/^[a-z0-9-]+:[0-9,]+$/D', $family) === 1) {
                $families[] = $family;
            }
        }
        if ($families === []) {
            return '';
        }

        return '<link rel="preconnect" href="https://fonts.bunny.net"><link href="https://fonts.bunny.net/css?family='.implode('|', $families).'&amp;display=swap" rel="stylesheet">';
    }

    private function json(array $value, bool $pretty = true): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | ($pretty ? JSON_PRETTY_PRINT : 0)).($pretty ? "\n" : '');
    }
}
