<?php

namespace App\Lab\Builder;

/**
 * Reads the forms of a Builder site the same way resources/js/builder/SitePage.jsx draws them,
 * so the server accepts exactly the fields a visitor can see.
 */
final class SiteForms
{
    private const FORM_PATTERN = '/\[widget:form\]|แบบฟอร์ม|ติดต่อเรา|ลงทะเบียน|จองคิว|แจ้งชำระเงิน/iu';

    /** @return array{id: string, title: string, fields: list<array{id: string, label: string, type: string, options: list<string>}>}|null */
    public function find(array $site, string $sectionId): ?array
    {
        foreach ($site['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                if (($section['id'] ?? null) === $sectionId) {
                    return $this->isForm($section) ? $this->describe($section) : null;
                }
            }
        }

        return null;
    }

    public function isForm(array $section): bool
    {
        $items = $section['items'] ?? [];

        return is_array($items) && $items !== []
            && preg_match(self::FORM_PATTERN, ($section['heading'] ?? '').' '.($section['body'] ?? '')) === 1;
    }

    private function describe(array $section): array
    {
        $title = trim((string) preg_replace('/\s*\[widget:[a-z_-]+\]\s*/i', ' ', (string) ($section['heading'] ?? '')));

        return [
            'id' => (string) $section['id'],
            'title' => mb_substr($title !== '' ? $title : 'แบบฟอร์ม', 0, 160),
            'fields' => array_map(fn (array $item) => ['id' => (string) $item['id'], 'label' => (string) ($item['title'] ?? ''), ...$this->fieldSpec($item)], $section['items']),
        ];
    }

    /** Mirrors parseFieldSpec() in SitePage.jsx. */
    private function fieldSpec(array $item): array
    {
        $body = trim((string) ($item['body'] ?? ''));
        $title = (string) ($item['title'] ?? '');
        $titleOrBody = $title !== '' ? $title : $body;

        if (preg_match('/\[type:([a-z]+)\]/i', $body, $match)) {
            $type = strtolower($match[1]);
        } elseif (preg_match('/textarea|ข้อความหลายบรรทัด|รายละเอียด/iu', $body)) {
            $type = 'textarea';
        } elseif (preg_match('/select|ตัวเลือก:/iu', $body)) {
            $type = 'select';
        } elseif (preg_match('/email|อีเมล/iu', $titleOrBody)) {
            $type = 'email';
        } elseif (preg_match('/tel|phone|เบอร์โทร/iu', $titleOrBody)) {
            $type = 'tel';
        } elseif (preg_match('/date|วันที่/iu', $titleOrBody)) {
            $type = 'date';
        } elseif (preg_match('/file|แนบสลิป|อัปโหลด/iu', $titleOrBody)) {
            $type = 'file';
        } else {
            $type = 'text';
        }

        $options = [];
        if ($type === 'select') {
            $parts = preg_split('/ตัวเลือก:|options:/iu', $body, 2);
            $options = isset($parts[1]) ? array_values(array_filter(array_map('trim', explode(',', $parts[1])), 'strlen')) : [];
            if ($options === []) $options = ['ตัวเลือกที่ 1', 'ตัวเลือกที่ 2'];
        }

        return ['type' => $type, 'options' => $options];
    }
}
