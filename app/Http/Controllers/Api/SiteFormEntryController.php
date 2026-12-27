<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Lab\Builder\SiteForms;
use App\Lab\SiteWorkspace;
use App\Mail\SiteFormEntryMail;
use App\Models\LabProject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Takes a visitor's answers to a form on a Builder site and keeps them for the site owner. */
final class SiteFormEntryController extends Controller
{
    public const SITE_FILE = 'src/krikkit-site/site.json';

    public function store(Request $request, LabProject $project, string $section, SiteWorkspace $workspace, SiteForms $forms): JsonResponse
    {
        $form = $forms->find($this->site($project, $workspace), strtolower($section));
        abort_if($form === null, 404, 'This form was not found.');

        $fields = collect($form['fields'])->keyBy('id');
        $rules = ['fields' => ['required', 'array', 'max:'.count($form['fields'])], 'website' => ['nullable', 'string', 'max:200']];
        foreach ($fields as $id => $field) {
            $rules['fields.'.$id] = match ($field['type']) {
                'file' => ['prohibited'],
                'email' => ['nullable', 'string', 'email', 'max:254'],
                'date' => ['nullable', 'string', 'date'],
                'tel' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\-.\s]*$/'],
                'select' => ['nullable', 'string', Rule::in($field['options'])],
                'textarea' => ['nullable', 'string', 'max:5000'],
                default => ['nullable', 'string', 'max:500'],
            };
        }

        $input = $request->validate($rules, [
            'fields.*.prohibited' => 'ยังแนบไฟล์ผ่านฟอร์มนี้ไม่ได้',
            'fields.*.email' => 'กรุณากรอกอีเมลให้ถูกต้อง',
            'fields.*.in' => 'กรุณาเลือกจากตัวเลือกที่มี',
        ]);

        $unknown = array_diff(array_map('strval', array_keys((array) $request->input('fields'))), $fields->keys()->all());
        if ($unknown !== []) throw ValidationException::withMessages(['fields' => 'ฟอร์มนี้ไม่มีช่องที่ส่งมา']);

        $answers = $fields
            ->map(fn (array $field) => ['id' => $field['id'], 'label' => $field['label'], 'value' => trim((string) ($input['fields'][$field['id']] ?? ''))])
            ->filter(fn (array $answer) => $answer['value'] !== '')
            ->values()->all();
        if ($answers === []) throw ValidationException::withMessages(['fields' => 'กรุณากรอกข้อมูลอย่างน้อยหนึ่งช่อง']);

        // A filled hidden field means a bot: answer as if it worked, keep nothing.
        if (filled($input['website'] ?? null)) return response()->json(['ok' => true], 201);

        $entry = $project->formEntries()->create([
            'section_id' => $form['id'], 'form_title' => $form['title'], 'data' => $answers, 'status' => 'new',
            'ip_hash' => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
        ]);

        if (filled($project->user?->email)) Mail::to($project->user)->queue(new SiteFormEntryMail($entry));

        return response()->json(['ok' => true], 201);
    }

    /** Reads the site as the project holds it now, without creating a workspace for a public request. */
    private function site(LabProject $project, SiteWorkspace $workspace): array
    {
        $root = realpath($workspace->root($project));
        $file = $root ? realpath($root.'/'.self::SITE_FILE) : false;
        if (! $file || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file) || filesize($file) > 512 * 1024) {
            abort(404, 'This form was not found.');
        }

        try {
            $site = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            abort(404, 'This form was not found.');
        }

        return is_array($site) ? $site : abort(404, 'This form was not found.');
    }
}
