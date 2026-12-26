<?php

require __DIR__.'/managed-module-bootstrap.php';

use App\Ai\ModelCatalog;
use App\Ai\ProviderFactory;
use App\Ai\Settings\AiSettingsRepository;
use App\Http\Controllers\Lab\WebsiteBuilderAiController;
use App\Lab\Builder\BlueprintSchema;
use App\Lab\Builder\TemplateCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

Auth::login($owner);
config(['ai.default_model' => 'offline-fixture', 'ai.providers' => []]);
$settings = new AiSettingsRepository;
$models = new ModelCatalog([
    'offline-fixture' => ['provider' => 'missing', 'api_model' => 'offline'],
], $settings);
$providers = new ProviderFactory([], [], $settings);
$controller = new WebsiteBuilderAiController;
$request = Request::create('/lab/builder/ai-plan', 'POST', [
    'kind' => 'business',
    'template_id' => 'business-studio',
    'title' => 'คลินิกตัวอย่าง',
    'prompt' => 'คลินิกสุขภาพสีเขียว เพิ่มฟอร์มจองคิว ข่าวสาร และหน้าใหม่ บริการ',
]);
$request->setUserResolver(fn () => $owner);
$response = app()->call([$controller, 'plan'], [
    'request' => $request,
    'schema' => new BlueprintSchema,
    'catalogService' => new TemplateCatalog,
    'models' => $models,
    'providers' => $providers,
    'settings' => $settings,
]);
$payload = $response->getData(true);

// Without an AI provider the planner says so instead of inventing a site from keywords.
formCheck($response->getStatusCode() === 503, 'Offline planner answers that AI is unavailable');
formCheck(! array_key_exists('blueprint', $payload), 'Offline planner returns no made-up blueprint');
formCheck(str_contains($payload['message'], 'AI'), 'Offline planner explains that AI is not switched on');
formCheck(str_contains($payload['message'], 'แบบร่าง'), 'Offline planner tells the owner the draft is unchanged');
formCheck(App\Models\LabChangeProposal::count() === 0 && App\Models\LabModuleInstallation::count() === 0, 'Planner does not apply schemas or create modules');

formResult('Guided AI planner offline contract');
