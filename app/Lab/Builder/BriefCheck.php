<?php

namespace App\Lab\Builder;

use Illuminate\Validation\ValidationException;

/**
 * Checks one AI answer against what its brief asked for, so a person can see at a glance
 * whether the Builder AI still makes the site the customer wanted.
 */
final class BriefCheck
{
    public function briefs(): array
    {
        return json_decode(file_get_contents(resource_path('builder/ai-briefs.json')), true, 64, JSON_THROW_ON_ERROR)['briefs'];
    }

    /** @return list<string> what is wrong; empty when the answer passes */
    public function problems(array $brief, array $blueprint): array
    {
        $problems = [];
        try {
            (new BlueprintSchema)->validate($blueprint);
        } catch (ValidationException $error) {
            return ['does not pass the schema: '.collect($error->errors())->flatten()->first()];
        }

        $sections = collect($blueprint['pages'])->flatMap(fn (array $page) => $page['sections']);
        $has = fn (string $kind) => $kind === 'form'
            ? $sections->contains(fn (array $s) => str_contains($s['heading'], '[widget:form]') && $s['items'] !== [])
            : $sections->contains(fn (array $s) => $s['type'] === $kind);

        foreach ($brief['expect']['sections'] ?? [] as $kind) {
            if (! $has($kind)) $problems[] = "missing a $kind section";
        }
        foreach ($brief['expect']['avoid'] ?? [] as $kind) {
            if ($has($kind)) $problems[] = "has a $kind section the brief did not ask for";
        }
        if (count($blueprint['pages']) < ($brief['expect']['pages_min'] ?? 1)) {
            $problems[] = 'has '.count($blueprint['pages']).' pages, expected at least '.$brief['expect']['pages_min'];
        }
        if ($sections->contains(fn (array $s) => str_contains($s['heading'].' '.$s['body'], '[widget:cart]'))) {
            $problems[] = 'builds a fake cart from cards';
        }
        if ($sections->contains(fn (array $s) => in_array($s['type'], ['booking', 'products', 'map'], true) && $s['items'] !== [])) {
            $problems[] = 'puts items in a booking, products or map section';
        }
        $hero = $blueprint['pages'][0]['sections'][0]['heading'] ?? '';
        if (trim($hero) === trim($brief['prompt'])) {
            $problems[] = 'pastes the brief as the main heading';
        }

        return $problems;
    }
}
