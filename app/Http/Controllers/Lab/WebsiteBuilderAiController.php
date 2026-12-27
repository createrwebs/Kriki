<?php

namespace App\Http\Controllers\Lab;

use App\Ai\Data\ChatMessage;
use App\Ai\Data\ChatRequest;
use App\Ai\Lab\ThoughtBlockParser;
use App\Ai\ModelCatalog;
use App\Ai\ProviderFactory;
use App\Ai\Settings\AiSettingsRepository;
use App\Entitlement\EntitlementCatalog;
use App\Entitlement\EntitlementGate;
use App\Entitlement\Exceptions\EntitlementDeniedException;
use App\Entitlement\LabCreditMeter;
use App\Http\Controllers\Controller;
use App\Lab\Builder\BlueprintSchema;
use App\Lab\Builder\TemplateCatalog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Normalizer;
use RuntimeException;
use Throwable;

final class WebsiteBuilderAiController extends Controller
{
    /** Platform routes a site page cannot take, with a readable page name to use instead. */
    private const RESERVED_ROUTE_NAMES = [
        'projects' => '/portfolio', 'dashboard' => '/overview', 'settings' => '/preferences',
        'register' => '/signup', 'login' => '/signin', 'build' => '/construction', 'storage' => '/warehouse',
    ];

    public function plan(
        Request $request,
        BlueprintSchema $schema,
        TemplateCatalog $catalogService,
        ModelCatalog $models,
        ProviderFactory $providers,
        AiSettingsRepository $settings,
        EntitlementGate $entitlements,
        LabCreditMeter $credits,
    ): JsonResponse {
        abort_unless($request->user() instanceof User, 401);
        $request->validate([
            'prompt' => ['required', 'string', 'max:2000'],
            'kind' => ['required', 'string'],
            'template_id' => ['nullable', 'string'],
            'title' => ['nullable', 'string', 'max:120'],
        ]);

        $catalog = $catalogService->all();
        $kind = (string) $request->input('kind');
        $kindDefinition = collect($catalog['kinds'])->firstWhere('id', $kind);
        if (! is_array($kindDefinition)) {
            throw ValidationException::withMessages(['kind' => 'Choose a supported website kind.']);
        }
        $templateId = (string) $request->input('template_id');
        if ($templateId === '') {
            [$kind, $templateId] = $catalogService->suggestPlan($kind, (string) $request->input('prompt'));
        }
        $title = trim((string) $request->input('title', ''));
        $title = $title !== '' ? $title : 'เว็บไซต์จากแผน AI';
        $prompt = trim((string) $request->input('prompt'));
        $base = $catalogService->blueprint($kind, $templateId, $title, $prompt);

        $model = $this->availableModel($models, $settings);
        if ($model === null) {
            return $this->aiUnavailable();
        }

        try {
            $result = $this->callLlm($prompt, 'all', null, null, $base, $model, $providers, $entitlements, $credits, $request->user());
            $candidate = $schema->validate($this->sanitizeBlueprint($result['blueprint'], $base, $catalog));
        } catch (EntitlementDeniedException|QueryException $error) {
            throw $error;
        } catch (Throwable $error) {
            return $this->aiFailed($error);
        }
        $entitlements->settle($request->user(), EntitlementCatalog::LAB_CREDITS, $result['cost']);

        $widgets = [];
        foreach ($candidate['pages'] as $page) {
            foreach ($page['sections'] as $section) {
                $text = ($section['heading'] ?? '').' '.($section['body'] ?? '');
                foreach (['form' => '[widget:form]', 'news' => '[widget:news]', 'cart' => '[widget:cart]'] as $widget => $marker) {
                    if (str_contains($text, $marker)) $widgets[$widget] = true;
                }
                if (($section['type'] ?? null) === 'booking') $widgets['booking'] = true;
                if (($section['type'] ?? null) === 'products') $widgets['products'] = true;
                if (($section['type'] ?? null) === 'news') $widgets['news'] = true;
            }
        }

        return response()->json([
            'blueprint' => $candidate,
            'source' => 'ai',
            'plan' => [
                'summary' => 'ตรวจแผนและแก้โครงสร้างได้ก่อนบันทึก แบบร่างยังไม่สร้างโปรเจกต์หรือแก้ฐานข้อมูลธุรกิจ',
                'pages' => array_map(fn (array $page) => [
                    'title' => $page['title'],
                    'route' => $page['route'],
                    'sections' => count($page['sections']),
                ], $candidate['pages']),
                'widgets' => array_keys($widgets),
            ],
            'message' => 'AI สร้างแผนเว็บไซต์แล้ว ตรวจโครงสร้างและแก้ไขต่อก่อนบันทึกได้เลย',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function edit(
        Request $request,
        BlueprintSchema $schema,
        TemplateCatalog $catalogService,
        ModelCatalog $models,
        ProviderFactory $providers,
        AiSettingsRepository $settings,
        EntitlementGate $entitlements,
        LabCreditMeter $credits,
    ): JsonResponse {
        abort_unless($request->user() instanceof User, 401);
        $request->validate([
            'prompt' => ['nullable', 'string', 'max:2000'],
            'scope' => ['sometimes', 'string', 'in:all,page,section'],
            'page_id' => ['nullable', 'uuid'],
            'section_id' => ['nullable', 'uuid'],
        ]);
        $catalog = $catalogService->all();
        $rawBlueprint = $request->input('blueprint');
        if (! is_array($rawBlueprint)) {
            throw ValidationException::withMessages(['blueprint' => 'Blueprint must be a valid JSON object.']);
        }

        $prompt = trim((string) $request->input('prompt', ''));
        if ($prompt === '') {
            $prompt = trim((string) ($rawBlueprint['summary'] ?? ''));
        }
        if ($prompt === '') {
            throw ValidationException::withMessages(['prompt' => 'กรุณาระบุคำสั่ง Prompt หรือรายละเอียดที่ต้องการให้ AI แก้ไข']);
        }
        $prompt = mb_substr($prompt, 0, 2000);

        $scope = (string) $request->input('scope', 'all');
        $pageId = $request->input('page_id') ? (string) $request->input('page_id') : null;
        $sectionId = $request->input('section_id') ? (string) $request->input('section_id') : null;

        $baseBlueprint = $schema->validate($rawBlueprint);
        // Validate actual selected identities before sending any content to a provider.
        $this->scopeBlueprint($baseBlueprint, $baseBlueprint, $scope, $pageId, $sectionId);

        $model = $this->availableModel($models, $settings);
        if ($model === null) {
            return $this->aiUnavailable();
        }

        try {
            $result = $this->callLlm($prompt, $scope, $pageId, $sectionId, $baseBlueprint, $model, $providers, $entitlements, $credits, $request->user());
            $candidate = $this->sanitizeBlueprint($result['blueprint'], $baseBlueprint, $catalog);
            $candidate = $schema->validate($this->scopeBlueprint($baseBlueprint, $candidate, $scope, $pageId, $sectionId));
        } catch (EntitlementDeniedException|QueryException $error) {
            throw $error;
        } catch (Throwable $error) {
            return $this->aiFailed($error);
        }
        $entitlements->settle($request->user(), EntitlementCatalog::LAB_CREDITS, $result['cost']);

        return response()->json([
            'blueprint' => $candidate,
            'source' => 'ai',
            'message' => 'AI ปรับปรุงโครงสร้างและเนื้อหาหน้าเว็บตามคำสั่งเรียบร้อยแล้ว',
        ])->header('Cache-Control', 'private, no-store');
    }

    private function scopeBlueprint(array $base, array $candidate, string $scope, ?string $pageId, ?string $sectionId): array
    {
        if ($scope === 'all') return $candidate;
        $pageIndex = array_search($pageId, array_column($base['pages'], 'id'), true);
        if ($pageIndex === false) throw ValidationException::withMessages(['page_id' => 'Choose an existing page for this edit.']);
        $candidatePage = collect($candidate['pages'])->first(fn(array $page) => strtolower($page['id']) === strtolower($pageId));
        if ($candidatePage === null) throw ValidationException::withMessages(['blueprint' => 'The edited result omitted the selected page.']);
        if ($scope === 'page') {
            $candidatePage['id'] = $base['pages'][$pageIndex]['id'];
            $base['pages'][$pageIndex] = $candidatePage;
            return $base;
        }
        $sectionIndex = array_search($sectionId, array_column($base['pages'][$pageIndex]['sections'], 'id'), true);
        if ($sectionIndex === false) throw ValidationException::withMessages(['section_id' => 'Choose an existing section on the selected page.']);
        $candidateSection = collect($candidatePage['sections'])->first(fn(array $section) => strtolower($section['id']) === strtolower($sectionId));
        if ($candidateSection === null) throw ValidationException::withMessages(['blueprint' => 'The edited result omitted the selected section.']);
        $candidateSection['id'] = $base['pages'][$pageIndex]['sections'][$sectionIndex]['id'];
        $base['pages'][$pageIndex]['sections'][$sectionIndex] = $candidateSection;
        return $base;
    }

    public function uploadImage(Request $request): JsonResponse
    {
        $bytes = null;
        $ext = 'jpg';

        if ($request->hasFile('image')) {
            $file = $request->file('image');
            if (! $file || ! $file->isValid()) {
                throw ValidationException::withMessages(['image' => 'ไฟล์รูปภาพไม่ถูกต้อง']);
            }
            if ($file->getSize() > 8 * 1024 * 1024) {
                throw ValidationException::withMessages(['image' => 'ขนาดรูปภาพต้องไม่เกิน 8 MB']);
            }
            $bytes = file_get_contents($file->getRealPath());
        } else {
            $dataUrl = (string) $request->input('data_url', '');
            if (! preg_match('/^data:image\/(jpeg|jpg|png|webp|gif|avif);base64,(.+)$/is', $dataUrl, $matches)) {
                throw ValidationException::withMessages(['image' => 'รองรับเฉพาะไฟล์รูปภาพ JPG, PNG, WEBP, GIF หรือ AVIF']);
            }
            $decoded = base64_decode($matches[2], true);
            if ($decoded === false || strlen($decoded) > 8 * 1024 * 1024) {
                throw ValidationException::withMessages(['image' => 'ขนาดรูปภาพต้องไม่เกิน 8 MB']);
            }
            $bytes = $decoded;
        }

        if (! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages(['image' => 'ไม่สามารถอ่านข้อมูลรูปภาพได้']);
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! isset($info['mime'])) {
            throw ValidationException::withMessages(['image' => 'ไฟล์ที่อัปโหลดไม่ใช่รูปภาพที่ถูกต้อง']);
        }

        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'image/avif' => 'avif',
        ];
        if (! isset($mimeMap[$info['mime']])) {
            throw ValidationException::withMessages(['image' => 'รองรับเฉพาะไฟล์รูปภาพ JPG, PNG, WEBP, GIF หรือ AVIF']);
        }
        $ext = $mimeMap[$info['mime']];

        $dir = public_path('assets/builder-uploads');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $filename = Str::uuid()->toString().'.'.$ext;
        file_put_contents($dir.DIRECTORY_SEPARATOR.$filename, $bytes);

        return response()->json([
            'url' => '/assets/builder-uploads/'.$filename,
            'filename' => $filename,
            'width' => $info[0] ?? null,
            'height' => $info[1] ?? null,
        ], 201)->header('Cache-Control', 'private, no-store');
    }

    public function destroyDraft(Request $request, string $uuid): JsonResponse
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('website_drafts')) {
            return response()->json(['message' => 'Draft storage is not available yet.'], 503)->header('Cache-Control', 'private, no-store');
        }
        $draft = \App\Models\WebsiteDraft::where('user_id', $request->user()->id)
            ->where('uuid', strtolower($uuid))
            ->firstOrFail();

        if (\Illuminate\Support\Facades\Schema::hasTable('website_draft_projects')) {
            \Illuminate\Support\Facades\DB::table('website_draft_projects')
                ->where('website_draft_id', $draft->id)
                ->delete();
        }
        $draft->delete();

        return response()->json([
            'deleted' => true,
            'uuid' => $draft->uuid,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function listProjects(Request $request): JsonResponse
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('lab_projects')) {
            return response()->json(['projects' => []])->header('Cache-Control', 'private, no-store');
        }
        $projects = \App\Models\LabProject::where('user_id', $request->user()->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (\App\Models\LabProject $p) => [
                'uuid' => $p->uuid,
                'title' => (string) ($p->title ?: 'Untitled'),
                'project_type' => (string) ($p->project_type ?: 'react'),
                'workspace_url' => '/lab/'.$p->uuid.'/workspace',
                'chat_url' => '/lab/'.$p->uuid,
                'updated_at' => $p->updated_at?->toISOString(),
            ])
            ->values();

        return response()->json(['projects' => $projects])->header('Cache-Control', 'private, no-store');
    }

    public function destroyProject(Request $request, string $uuid, \App\Lab\StudioProjectDesk $desk): JsonResponse
    {
        $desk->delete($request->user(), strtolower($uuid));

        return response()->json([
            'deleted' => true,
            'uuid' => strtolower($uuid),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function findDraftForProject(Request $request, string $uuid): JsonResponse
    {
        $project = \App\Models\LabProject::where('user_id', $request->user()->id)
            ->where('uuid', strtolower($uuid))
            ->firstOrFail();

        $binding = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('website_draft_projects') && \Illuminate\Support\Facades\Schema::hasTable('website_drafts')) {
            $binding = \Illuminate\Support\Facades\DB::table('website_draft_projects')
                ->join('website_drafts', 'website_drafts.id', '=', 'website_draft_projects.website_draft_id')
                ->where('website_draft_projects.lab_project_id', $project->id)
                ->select('website_drafts.uuid', 'website_drafts.revision')
                ->first();
        }

        return response()->json([
            'found' => (bool) $binding,
            'draft_uuid' => $binding?->uuid,
            'draft_revision' => $binding?->revision,
            'project_uuid' => $project->uuid,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** The model the Builder should use, or null when no AI provider is switched on. */
    private function availableModel(ModelCatalog $models, AiSettingsRepository $settings): ?object
    {
        $model = $models->get($models->defaultId());
        if ($model->available && $settings->isEnabled($model->provider)) {
            return $model;
        }
        foreach ($models->all(true) as $candidateModel) {
            if ($candidateModel->available && $settings->isEnabled($candidateModel->provider)) {
                return $candidateModel;
            }
        }

        return null;
    }

    private function aiUnavailable(): JsonResponse
    {
        return response()->json([
            'message' => 'ยังไม่ได้เปิดใช้ AI ในระบบนี้ ผู้ดูแลต้องใส่ key ของผู้ให้บริการ AI ก่อน แบบร่างของคุณยังอยู่ครบ และไม่มีการหักเครดิต',
        ], 503)->header('Cache-Control', 'private, no-store');
    }

    private function aiFailed(Throwable $error): JsonResponse
    {
        // Record what went wrong without the customer's brief or blueprint.
        Log::warning('Builder AI request failed', ['exception' => $error::class, 'message' => mb_substr($error->getMessage(), 0, 300)]);

        return response()->json([
            'message' => 'AI ตอบกลับไม่สำเร็จในครั้งนี้ ลองกดอีกครั้งได้เลย แบบร่างของคุณยังอยู่ครบ และไม่มีการหักเครดิต',
        ], 502)->header('Cache-Control', 'private, no-store');
    }

    /**
     * Ask the AI for a blueprint. Credits are not charged here: the caller charges `cost`
     * only after the answer passes the blueprint rules.
     *
     * @return array{blueprint: array, cost: int}
     */
    private function callLlm(
        string $prompt,
        string $scope,
        ?string $pageId,
        ?string $sectionId,
        array $baseBlueprint,
        object $model,
        ProviderFactory $providers,
        EntitlementGate $entitlements,
        LabCreditMeter $credits,
        User $actor,
    ): array {
        $entitlements->assertQuota($actor, EntitlementCatalog::LAB_CREDITS);

        $system = <<<'SYS'
You are an expert Thai & English Website Blueprint Architect for CreateAI Builder.
Your job is to modify the provided website `blueprint` JSON according to the user's instruction (`prompt`) and return ONLY the updated `blueprint` JSON object (no markdown fences, no commentary).

STRICT SCHEMA RULES:
1. Top-level keys MUST be: `schema_version` (integer 1), `kind`, `start_mode` ("template"), `template_id`, `title` (<=120 chars), `summary` (<=2000 chars), `shared` ({`brand`, `footer`} and optionally `contact`), `theme` ({`palette`, `font`, `radius`} and optionally `custom` and `style`), `pages` (1 to 5 pages).
2. Allowed `theme.palette`: {PALETTES}. When the brief names brand colours (e.g. "สีแดงเลือดหมู", "navy and gold"), ALSO set `theme.custom` to {"accent": "#rrggbb", "background": "#rrggbb", "text": "#rrggbb"}. Text must have at least 4.5:1 contrast with the background, and white or near-white button text must have at least 4.5:1 contrast with the accent. Keep an existing `theme.custom` unless asked to change the colours.
3. Allowed `theme.font`: {FONTS}. Prefer "noto-sans-thai", "sarabun" or "prompt" for Thai sites.
4. Allowed `theme.radius`: "soft", "square". Allowed `theme.style`: "classic", "fresh" (clinics, beauty), "luxe" (villas, hotels), "bold" (home services, trades), "corporate" (companies, agencies). Keep the style the draft already has unless asked to change the look.
5. `pages[0].route` MUST be "/". Other pages must have unique lowercase routes like "/services", "/products", "/about", "/contact", "/news". These routes are reserved and MUST NOT be used: /lab, /api, /login, /logout, /register, /dashboard, /settings, /projects, /assets, /build, /storage, /oauth. Use "/portfolio" or "/works" for a projects or portfolio page.
6. Each page has `sections` (1 to 12 sections). Allowed `section.type` and `section.variant`:
   - type "hero": variant "split", "centered", "image" (a full-width picture behind the heading; on a styled site use it for the first section of the home page) or "banner" (a short page header with the page's name; use it as the first section of the other pages)
   - type "feature-grid": variant "default" or "icons" (each item gets an icon picked from its words)
   - type "cards": variant "default" or "photo" (each item `body` is its text followed by "[Section Image: https://images.unsplash.com/...]")
   - type "text": variant "default"
   - type "cta": variant "default" or "image" (a banner beside a picture)
   - type "stats": variant "default" (each item `title` is a short number like "1,500+" and `body` what it counts)
   - type "steps": variant "default" (each item is one step: `title` its name, `body` one sentence)
   - type "logos": variant "default" (each item `title` is a partner, client or brand name; keep `body` empty and never invent real company names)
   - type "booking": variant "default" (a live booking widget; keep `items` empty)
   - type "products": variant "default" (a live product list with cart and checkout; keep `items` empty)
   - type "gallery": variant "default" (pictures; each item `title` is a caption and `body` is "[Section Image: https://images.unsplash.com/...]")
   - type "testimonials": variant "default" (each item `title` is who said it and `body` is what they said)
   - type "faq": variant "default" (each item `title` is a question and `body` its answer)
   - type "map": variant "default" (`body` is the full address; keep `items` empty)
   - type "news": variant "default" (the owner's real news and articles, written in the backend; keep `items` empty and never invent posts)
   - type "team": variant "default" (each item `title` is a person's name and `body` their role, optionally followed by "[Section Image: https://images.unsplash.com/...]")
   - type "pricing": variant "default" (each item is a plan or package: `title` is its name, adding " [แนะนำ]" to the one to recommend; `body` starts with the price on its own line, then one feature per line)
7. Each section has `id` (UUID), `type`, `variant`, `heading` (<=120 chars), `body` (<=2000 chars), and `items` (0 to 6 items, each `{id, title, body}`).
   A page may also have `description` (<=160 chars): one or two plain sentences that Google and LINE or Facebook link previews show for that page. Write it for people searching, in the site's language, and name what the page offers and where.
   `shared.contact` holds how visitors reach the business: `phone`, `line` (a LINE ID such as "@shop" or a line.me link), `facebook` and `instagram` (https links), `email`, `hours` (opening hours, <=120 chars). Fill in only details the brief or the current draft gives; never invent a phone number, LINE ID, link or address, and keep the draft's details unless the user asks to change them. The site shows them in the footer and as floating LINE and call buttons.
   A section may also have `action`: a button `{"label": "...", "href": "..."}` (label <=40 chars). Give the Home page's first section a button that does the main thing the business wants, such as booking, shopping or asking for a quote. `href` is the `route` of one of the pages in your answer (for example "/booking"), or that route followed by "#s-" and a section `id` to land on that section. Use "tel:" or "mailto:" only with a phone number or email address the brief gives; never invent one. Buttons that point anywhere else are removed.
8. PRESERVE existing image tags inside `section.body` such as `[Hero Image: ...]` or `[Section Image: ...]` unless the user explicitly asks to remove or replace them.
9. WIDGET CONVENTIONS:
   - Booking Widget: when the brief mentions appointments, reservations, queues or booking (จอง, นัด, คิว), add a section with `type` "booking", a short `heading` and `body`, and empty `items`. Visitors pick a service, a day and a free time there; the owner sets services and opening hours in the backend, so never list times or prices in it.
   - Custom Form Widget: set section `type` to "cta", include `[widget:form]` in `heading`, and make each item in `items` a form field where `title` is the field label and `body` starts with `[type:text]`, `[type:tel]`, `[type:email]`, `[type:select] ตัวเลือก: A, B, C`, `[type:date]`, `[type:file]`, or `[type:textarea]`.
   - News/Articles: add a section with `type` "news", a short `heading` and `body`, and empty `items`. It lists the posts the owner writes; never write made-up news into it or into "cards".
   - Shop Widget: when the site sells products, add a section with `type` "products", a short `heading` and `body`, and empty `items`. It shows the owner's real products with a cart and checkout; the owner adds products and prices in the backend, so never write product names or prices into it, and never build a cart with "cards" or `[widget:cart]`.
   - Use "faq", "testimonials", "gallery" and "map" for those kinds of content instead of "cards". Mark sample reviews and sample answers as examples, because the owner must replace them with real ones.
   - Prices for services or packages that are not sold online go in a "pricing" section. Mark sample prices as examples, because the owner must replace them with real ones.
SYS;
        $catalogNow = (new TemplateCatalog)->all();
        $system = strtr($system, [
            '{PALETTES}' => implode(', ', array_map(fn (string $id, array $p) => '"'.$id.'" ('.$p['label'].')', array_keys($catalogNow['palettes']), $catalogNow['palettes'])),
            '{FONTS}' => implode(', ', array_map(fn (string $id) => '"'.$id.'"', array_keys($catalogNow['fonts']))),
        ]);

        $scopeInstruction = match ($scope) {
            'section' => "Focus your edits primarily on section ID `{$sectionId}` on page ID `{$pageId}`, while keeping other pages and sections intact.",
            'page' => "Focus your edits primarily on page ID `{$pageId}`, while keeping other pages intact unless the user explicitly asks to add/rename pages or change global theme.",
            default => "Apply edits across the website blueprint (theme, brand, pages, sections, and widgets) as requested.",
        };

        $userContent = "USER INSTRUCTION:\n{$prompt}\n\nSCOPE:\n{$scopeInstruction}\n\nCURRENT BLUEPRINT JSON:\n".json_encode($baseBlueprint, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $driver = $providers->make($model->provider);
        $response = $driver->complete(new ChatRequest(
            apiModel: $model->apiModel,
            system: $system,
            messages: [
                ChatMessage::user($userContent),
            ],
            options: [
                'temperature' => 0.4,
                'max_tokens' => 8192,
                'timeout' => 28,
                'prompt_cache_floor' => false,
            ],
        ));
        $usage = is_array($response->meta['usage'] ?? null) ? $response->meta['usage'] : [];
        $cost = $credits->quote($usage, $model->id, $response->toolCalls);

        $parsedThought = (new ThoughtBlockParser)->parse($response->content);
        $rawText = trim((string) ($parsedThought['content'] ?? $response->content));
        $rawText = preg_replace('/^```(?:json)?\s*|\s*```$/isu', '', $rawText) ?? $rawText;

        $firstBrace = strpos($rawText, '{');
        $lastBrace = strrpos($rawText, '}');
        if ($firstBrace === false || $lastBrace === false || $lastBrace <= $firstBrace) {
            throw new RuntimeException('The AI answer held no JSON object.');
        }
        $decoded = json_decode(substr($rawText, $firstBrace, $lastBrace - $firstBrace + 1), true);
        if (! is_array($decoded)) {
            throw new RuntimeException('The AI answer was not valid JSON.');
        }
        if (isset($decoded['blueprint']) && is_array($decoded['blueprint'])) {
            $decoded = $decoded['blueprint'];
        }
        if (! is_array($decoded['pages'] ?? null) || $decoded['pages'] === []) {
            throw new RuntimeException('The AI answer had no pages.');
        }

        // The answer is used as the AI gave it: no keyword-based sections are added afterwards.
        return ['blueprint' => $decoded, 'cost' => $cost];
    }

    private function extractImageTag(string $body): string
    {
        if (preg_match('/\[(?:Hero|Section)\s+Image:\s*[^\]]+\]/i', $body, $m)) {
            return $m[0];
        }

        return '';
    }

    private function sanitizeBlueprint(array $candidate, array $fallback, array $catalog): array
    {
        $validKinds = array_column($catalog['kinds'], 'id');
        $validTemplates = array_column($catalog['templates'], null, 'id');
        $validPalettes = array_keys($catalog['palettes']);
        $validFonts = array_keys($catalog['fonts']);
        $validRadii = array_keys($catalog['radii']);
        $sectionTypes = array_column($catalog['section_types'], null, 'id');
        $reservedRoutes = ['lab', 'api', 'login', 'logout', 'register', 'dashboard', 'settings', 'projects', 'assets', 'build', 'storage', 'oauth'];

        $kind = isset($candidate['kind']) && in_array($candidate['kind'], $validKinds, true)
            ? $candidate['kind']
            : ($fallback['kind'] ?? 'business');

        $templateId = isset($candidate['template_id'], $validTemplates[$candidate['template_id']])
            && in_array($kind, $validTemplates[$candidate['template_id']]['kinds'], true)
            ? $candidate['template_id']
            : ($fallback['template_id'] ?? 'business-studio');

        if (! isset($validTemplates[$templateId]) || ! in_array($kind, $validTemplates[$templateId]['kinds'], true)) {
            foreach ($catalog['templates'] as $tpl) {
                if (in_array($kind, $tpl['kinds'], true)) {
                    $templateId = $tpl['id'];
                    break;
                }
            }
        }

        $usedIds = [];
        $claimUuid = static function (mixed $rawId) use (&$usedIds): string {
            $str = is_string($rawId) ? strtolower(trim($rawId)) : '';
            if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $str) || isset($usedIds[$str])) {
                do {
                    $str = strtolower((string) Str::uuid());
                } while (isset($usedIds[$str]));
            }
            $usedIds[$str] = true;

            return $str;
        };

        $nonBlank = static function (mixed $val, string $default, int $max): string {
            $str = is_string($val) ? trim($val) : '';
            if ($str === '' || preg_match('/^[\s\p{Z}\x{FEFF}\x{0000}]*$/uD', $str) === 1) {
                $str = $default;
            }

            return mb_substr($str, 0, $max);
        };

        $rawPages = isset($candidate['pages']) && is_array($candidate['pages']) && count($candidate['pages']) > 0
            ? array_values($candidate['pages'])
            : (isset($fallback['pages']) && is_array($fallback['pages']) ? array_values($fallback['pages']) : []);

        $rawPages = array_slice($rawPages, 0, 5);
        $pages = [];
        $usedRoutes = ['/' => true];

        foreach ($rawPages as $pIdx => $rawPage) {
            if (! is_array($rawPage)) {
                continue;
            }
            $pageId = $claimUuid($rawPage['id'] ?? null);
            $pageTitle = $nonBlank($rawPage['title'] ?? null, $pIdx === 0 ? 'หน้าแรก' : 'หน้า '.($pIdx + 1), 80);

            if ($pIdx === 0) {
                $route = '/';
            } else {
                $rawRoute = is_string($rawPage['route'] ?? null) ? trim($rawPage['route']) : '';
                $rawRoute = mb_strtolower($rawRoute, 'UTF-8');
                if (class_exists(Normalizer::class)) {
                    $normalized = Normalizer::normalize($rawRoute, Normalizer::FORM_C);
                    if (is_string($normalized)) {
                        $rawRoute = $normalized;
                    }
                }
                $segment = '[\p{L}\p{N}][\p{L}\p{N}\p{M}]*(?:-[\p{L}\p{N}][\p{L}\p{N}\p{M}]*)*';
                $firstSeg = explode('/', ltrim($rawRoute, '/'))[0] ?? '';
                if (
                    $rawRoute === ''
                    || $rawRoute === '/'
                    || isset($usedRoutes[$rawRoute])
                    || in_array($firstSeg, $reservedRoutes, true)
                    || preg_match('~^/'.$segment.'(?:/'.$segment.')*$~uD', $rawRoute) !== 1
                ) {
                    $readable = self::RESERVED_ROUTE_NAMES[$firstSeg] ?? null;
                    $fallbackRoute = $readable !== null && ! isset($usedRoutes[$readable]) && $rawRoute === '/'.$firstSeg
                        ? $readable
                        : '/page-'.($pIdx + 1);
                    while (isset($usedRoutes[$fallbackRoute])) {
                        $fallbackRoute .= '-x';
                    }
                    $route = $fallbackRoute;
                } else {
                    $route = mb_substr($rawRoute, 0, 160);
                }
                $usedRoutes[$route] = true;
            }

            $rawSections = isset($rawPage['sections']) && is_array($rawPage['sections']) && count($rawPage['sections']) > 0
                ? array_slice(array_values($rawPage['sections']), 0, 12)
                : [
                    [
                        'type' => 'hero',
                        'variant' => 'split',
                        'heading' => $pageTitle,
                        'body' => '',
                        'items' => [],
                    ],
                ];

            $sections = [];
            foreach ($rawSections as $sIdx => $rawSec) {
                if (! is_array($rawSec)) {
                    continue;
                }
                $secId = $claimUuid($rawSec['id'] ?? null);
                $secType = isset($rawSec['type'], $sectionTypes[$rawSec['type']]) ? $rawSec['type'] : 'text';
                $allowedVariants = $sectionTypes[$secType]['variants'];
                $secVariant = isset($rawSec['variant']) && in_array($rawSec['variant'], $allowedVariants, true)
                    ? $rawSec['variant']
                    : $allowedVariants[0];

                $secBody = is_string($rawSec['body'] ?? null) ? mb_substr($rawSec['body'], 0, 2000) : '';
                // Preserve image tag from fallback section if AI accidentally dropped it
                $fallbackSecBody = $fallback['pages'][$pIdx]['sections'][$sIdx]['body'] ?? '';
                $fallbackImageTag = $this->extractImageTag((string) $fallbackSecBody);
                if ($fallbackImageTag !== '' && $this->extractImageTag($secBody) === '') {
                    $secBody = mb_substr(trim($secBody."\n".$fallbackImageTag), 0, 2000);
                }

                $rawItems = isset($rawSec['items']) && is_array($rawSec['items'])
                    ? array_slice(array_values($rawSec['items']), 0, 6)
                    : [];
                $items = [];
                foreach ($rawItems as $iIdx => $rawItem) {
                    if (! is_array($rawItem)) {
                        continue;
                    }
                    $items[] = [
                        'id' => $claimUuid($rawItem['id'] ?? null),
                        'title' => $nonBlank($rawItem['title'] ?? null, 'รายการที่ '.($iIdx + 1), 120),
                        'body' => is_string($rawItem['body'] ?? null) ? mb_substr($rawItem['body'], 0, 500) : '',
                    ];
                }

                $sections[] = [
                    'id' => $secId,
                    'type' => $secType,
                    'variant' => $secVariant,
                    'heading' => $nonBlank($rawSec['heading'] ?? null, $pageTitle, 120),
                    'body' => $secBody,
                    'items' => $items,
                    'action' => $rawSec['action'] ?? null,
                ];
            }

            $pages[] = [
                'id' => $pageId,
                'title' => $pageTitle,
                'route' => $route,
                'navigation' => is_bool($rawPage['navigation'] ?? null) ? $rawPage['navigation'] : true,
                'sections' => $sections,
            ] + (is_string($rawPage['description'] ?? null) && trim($rawPage['description']) !== ''
                ? ['description' => mb_substr(trim($rawPage['description']), 0, \App\Lab\Publish\SiteSeo::DESCRIPTION_MAX)]
                : []);
        }

        // Buttons can only be checked once every page has its final path.
        $finalRoutes = array_column($pages, 'route');
        foreach ($pages as &$finalPage) {
            foreach ($finalPage['sections'] as &$finalSection) {
                $action = \App\Lab\Builder\SiteLinks::clean($finalSection['action'], $finalRoutes);
                unset($finalSection['action']);
                if ($action !== null) {
                    $finalSection['action'] = $action;
                }
            }
            unset($finalSection);
        }
        unset($finalPage);

        if (! collect($pages)->contains(fn (array $p) => $p['navigation'] === true)) {
            $pages[0]['navigation'] = true;
        }

        $palette = isset($candidate['theme']['palette']) && in_array($candidate['theme']['palette'], $validPalettes, true)
            ? $candidate['theme']['palette']
            : ($fallback['theme']['palette'] ?? 'sand');
        $font = isset($candidate['theme']['font']) && in_array($candidate['theme']['font'], $validFonts, true)
            ? $candidate['theme']['font']
            : ($fallback['theme']['font'] ?? 'sans');
        $radius = isset($candidate['theme']['radius']) && in_array($candidate['theme']['radius'], $validRadii, true)
            ? $candidate['theme']['radius']
            : ($fallback['theme']['radius'] ?? 'soft');

        return [
            'schema_version' => 1,
            'kind' => $kind,
            'start_mode' => 'template',
            'template_id' => $templateId,
            'title' => $nonBlank($candidate['title'] ?? null, $fallback['title'] ?? 'My Website', 120),
            'summary' => is_string($candidate['summary'] ?? null) ? mb_substr($candidate['summary'], 0, 2000) : ($fallback['summary'] ?? ''),
            'shared' => [
                'brand' => $nonBlank($candidate['shared']['brand'] ?? null, $fallback['shared']['brand'] ?? 'Brand', 80),
                'footer' => is_string($candidate['shared']['footer'] ?? null) ? mb_substr($candidate['shared']['footer'], 0, 240) : ($fallback['shared']['footer'] ?? ''),
            ] + array_filter(['contact' => $this->contactDetails($candidate['shared'] ?? [], $fallback['shared'] ?? [])]),
            'theme' => array_filter([
                'palette' => $palette,
                'font' => $font,
                'radius' => $radius,
                'custom' => $this->customColours($candidate['theme'] ?? [], $fallback['theme'] ?? []),
                // The look of the template the plan started from stays unless the AI picks another real one.
                'style' => isset($candidate['theme']['style']) && is_string($candidate['theme']['style']) && isset($catalog['styles'][$candidate['theme']['style']])
                    ? $candidate['theme']['style']
                    : (isset($fallback['theme']['style']) && isset($catalog['styles'][$fallback['theme']['style']]) ? $fallback['theme']['style'] : null),
            ], fn (mixed $value) => $value !== null),
            'pages' => $pages,
        ];
    }

    /**
     * The owner's phone, LINE and other details. When the AI leaves them out, the
     * draft's own details stay, so an AI edit never wipes them; bad fields are dropped.
     */
    private function contactDetails(mixed $shared, array $fallback): ?array
    {
        $shared = is_array($shared) ? $shared : [];

        return \App\Lab\Builder\SiteContact::clean(array_key_exists('contact', $shared) ? $shared['contact'] : ($fallback['contact'] ?? null));
    }

    /**
     * Brand colours from the AI when they are readable. When the AI leaves them out,
     * the draft's own brand colours stay; unreadable ones are dropped for the palette.
     */
    private function customColours(mixed $theme, array $fallback): ?array
    {
        $theme = is_array($theme) ? $theme : [];
        $custom = array_key_exists('custom', $theme) ? $theme['custom'] : ($fallback['custom'] ?? null);
        if (! is_array($custom)) {
            return null;
        }
        $custom = array_map(fn (mixed $value) => is_string($value) ? strtolower(trim($value)) : $value, array_intersect_key($custom, array_flip(['accent', 'background', 'text'])));

        return \App\Lab\Builder\ThemeColors::problems($custom) === [] ? $custom : null;
    }
}
