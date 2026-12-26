<?php

namespace App\Lab\Builder;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TemplateCatalog
{
    public function all(): array
    {
        return json_decode(file_get_contents(resource_path('builder/catalog.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Words in a brief that point to a starting template, checked in this order. */
    private const BRIEF_HINTS = [
        'smile-dental' => '/ทันต|หมอฟัน|จัดฟัน|dental|dentist|orthodont/iu',
        'glow-beauty' => '/ความงาม|ผิว|สปา|นวด|เสริมสวย|ทรีตเมนต์|เลเซอร์|beauty|skin|spa|aesthetic|massage/iu',
        'serene-villa' => '/วิลล่า|รีสอร์ท|โรงแรม|ที่พัก|โฮมสเตย์|ห้องพัก|villa|resort|hotel|homestay/iu',
        'pro-agency' => '/เอเจนซี|เอเจนซี่|การตลาด|ที่ปรึกษา|แบรนด์|agency|marketing|consult|branding/iu',
        'cool-home-service' => '/แอร์|ช่าง|ซ่อม|ไฟฟ้า|ประปา|ทำความสะอาด|ติดตั้ง|hvac|air ?con|plumb|electric|repair|cleaning/iu',
        'booking-clinic' => '/จอง|นัด|คิว|คลินิก|ทันต|ร้านทำผม|ซาลอน|สปา|นวด|booking|appointment|clinic|salon|spa|dentist/iu',
        'company-profile' => '/บริษัท|รับเหมา|ก่อสร้าง|โรงงาน|องค์กร|company|corporate|construction|contractor/iu',
        'storefront-demo' => '/ร้านค้า|ขายของ|ขายสินค้า|สินค้า|ตะกร้า|shop|store|e-?commerce/iu',
    ];

    /**
     * The template an AI plan starts from when the member picked none: the first of the kind's
     * templates whose words appear in the brief, or the kind's general template.
     */
    public function suggest(string $kind, string $brief): string
    {
        $definition = collect($this->all()['kinds'])->firstWhere('id', $kind) ?? [];
        $ids = $definition['template_ids'] ?? [];
        foreach (self::BRIEF_HINTS as $templateId => $pattern) {
            if (in_array($templateId, $ids, true) && preg_match($pattern, $brief) === 1) return $templateId;
        }

        return self::fallback($definition);
    }

    /** The template for a brief that names nothing specific: a general one, not the first in the picker. */
    private static function fallback(array $kind): string
    {
        $ids = $kind['template_ids'] ?? [];
        $fallback = $kind['fallback_template_id'] ?? null;

        return (string) (is_string($fallback) && in_array($fallback, $ids, true) ? $fallback : ($ids[0] ?? ''));
    }

    /** Kinds a member gets without choosing one, where a brief that plainly asks for a shop moves the plan to the shop kind. */
    private const GENERIC_KINDS = ['business', 'other'];

    /**
     * The kind and template an AI plan starts from when the member picked no template. A brief that
     * fits a template of the chosen kind keeps that kind. Under a generic kind, a brief that fits only
     * the shop template moves to the online-shop kind, so a shop brief is not left without a shop.
     *
     * @return array{0: string, 1: string}
     */
    public function suggestPlan(string $kind, string $brief): array
    {
        $kinds = collect($this->all()['kinds']);
        $ids = $kinds->firstWhere('id', $kind)['template_ids'] ?? [];
        foreach (self::BRIEF_HINTS as $templateId => $pattern) {
            if (in_array($templateId, $ids, true) && preg_match($pattern, $brief) === 1) return [$kind, $templateId];
        }

        if (in_array($kind, self::GENERIC_KINDS, true) && preg_match(self::BRIEF_HINTS['storefront-demo'], $brief) === 1) {
            $shop = $kinds->first(fn (array $k) => in_array('storefront-demo', $k['template_ids'] ?? [], true));
            if ($shop !== null) return [(string) $shop['id'], 'storefront-demo'];
        }

        return [$kind, self::fallback($kinds->firstWhere('id', $kind) ?? [])];
    }

    public function blueprint(string $kind, string $templateId, string $title, string $summary = ''): array
    {
        $catalog = $this->all();
        if (! in_array($kind, array_column($catalog['kinds'], 'id'), true)) {
            throw ValidationException::withMessages(['kind' => 'Choose a supported website kind.']);
        }
        $template = collect($catalog['templates'])->firstWhere('id', $templateId);
        if ($template === null || ! in_array($kind, $template['kinds'], true)) {
            throw ValidationException::withMessages(['template_id' => 'Choose a template compatible with this website kind.']);
        }

        $pages = [];
        foreach ($template['pages'] as $page) {
            $sections = [];
            foreach ($page['sections'] as $section) {
                $items = [];
                foreach ($section['items'] as $item) {
                    $items[] = ['id' => (string) Str::uuid(), ...$item];
                }
                $sections[] = ['id' => (string) Str::uuid(), ...$section, 'items' => $items];
            }
            $pages[] = ['id' => (string) Str::uuid(), 'title' => $page['title'], 'route' => $page['route'], 'navigation' => true, 'sections' => $sections];
        }

        return (new BlueprintSchema)->validate([
            'schema_version' => 1,
            'kind' => $kind,
            'start_mode' => 'template',
            'template_id' => $templateId,
            'title' => $title,
            'summary' => $summary,
            'shared' => ['brand' => mb_substr($title, 0, 80), 'footer' => 'ข้อมูลและเนื้อหาตัวอย่างสมมติ'],
            // A template brings its own look; the older templates keep the classic one.
            'theme' => $template['theme'] ?? ['palette' => 'forest', 'font' => 'sans', 'radius' => 'soft'],
            'pages' => $pages,
        ]);
    }

    /** Code-owned mapping from a visual template to owner-reviewed modules. */
    public function integrationPlan(string $templateId): array
    {
        $templates = array_column($this->all()['templates'], null, 'id');
        abort_unless(isset($templates[$templateId]), 422, 'Unknown website template.');
        $plans = [
            'business-studio' => [['module' => 'contact', 'route' => '/contact', 'label' => 'ฟอร์มติดต่อ']],
            'portfolio-editorial' => [['module' => 'contact', 'route' => '/contact', 'label' => 'ฟอร์มติดต่อ']],
            'blog-journal' => [
                ['module' => 'news', 'route' => '/articles', 'label' => 'ข่าวสารและบทความ'],
                ['module' => 'contact', 'route' => '/contact', 'label' => 'ฟอร์มติดต่อ'],
            ],
            'storefront-demo' => [
                ['module' => 'catalog', 'route' => '/products', 'label' => 'สินค้า'],
                ['module' => 'orders', 'route' => '/products', 'label' => 'ตะกร้าและคำสั่งซื้อ'],
                ['module' => 'manual_payments', 'route' => '/products', 'label' => 'PromptPay และตรวจสลิป'],
            ],
        ];
        return [
            'version' => 1,
            'template_id' => $templateId,
            'setup_mode' => 'owner_reviewed_modules',
            'modules' => $plans[$templateId] ?? [],
            'notes' => ['เตรียมโมดูลและตรวจ schema ก่อนฝังวิดเจ็ต', 'การเปิดรับข้อมูลจริงต้องผ่าน readiness gate ของโปรเจกต์'],
        ];
    }
}
