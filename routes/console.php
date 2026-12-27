<?php

use App\Support\Readiness\ProductionReadiness;
use Illuminate\Support\Facades\Artisan;

Artisan::command('krikkit:readiness {--json : Render a machine-readable report} {--strict : Treat warnings as failures}', function (ProductionReadiness $readiness): int {
    $report = $readiness->inspect();

    if ($this->option('json')) {
        $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    } else {
        foreach ($report['checks'] as $check) {
            $this->line(sprintf('%-7s %-30s %s', strtoupper($check['status']), $check['key'], $check['message']));
        }

        $this->newLine();
        $this->line(sprintf(
            'Summary: %d pass, %d warning, %d fail.',
            $report['summary']['pass'],
            $report['summary']['warning'],
            $report['summary']['fail'],
        ));
    }

    return ($report['summary']['fail'] > 0 || ($this->option('strict') && $report['summary']['warning'] > 0))
        ? 1
        : 0;
})->purpose('Check local configuration and production readiness gates without mutating data');

// Host Vite reap schedule removed — Lab preview is browser-only (no Node on server).

Artisan::command('shop:expire-orders', function (\App\Lab\Shop\ShopOrders $orders): int {
    $count = $orders->expireDue();
    $this->info("Expired $count unpaid order(s) and gave their stock back.");

    return 0;
})->purpose('Cancel unpaid Builder shop orders whose hold time has passed and give their stock back');

\Illuminate\Support\Facades\Schedule::command('shop:expire-orders')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('builder:check-briefs {email : The account whose AI credits the run uses} {--only= : Run one brief by id}', function (\App\Lab\Builder\BriefCheck $check): int {
    $user = \App\Models\User::where('email', $this->argument('email'))->first();
    if (! $user) {
        $this->error('No account with that email.');

        return 1;
    }
    \Illuminate\Support\Facades\Auth::login($user);
    $briefs = collect($check->briefs())->when($this->option('only'), fn ($all) => $all->where('id', $this->option('only')));
    $failed = 0;
    $answers = [];
    foreach ($briefs as $brief) {
        $request = \Illuminate\Http\Request::create('/lab/builder/ai-plan', 'POST', ['kind' => $brief['kind'], 'title' => $brief['title'], 'prompt' => $brief['prompt']]);
        $request->setUserResolver(fn () => $user);
        $response = app()->call([app(\App\Http\Controllers\Lab\WebsiteBuilderAiController::class), 'plan'], ['request' => $request]);
        $payload = $response->getData(true);
        $problems = $response->getStatusCode() === 200 && is_array($payload['blueprint'] ?? null)
            ? $check->problems($brief, $payload['blueprint'])
            : ['the AI did not answer ('.$response->getStatusCode().': '.($payload['message'] ?? '').')'];
        $answers[$brief['id']] = ['problems' => $problems, 'blueprint' => $payload['blueprint'] ?? null];
        if ($problems === []) {
            $this->line("PASS  {$brief['id']}");
        } else {
            $failed++;
            $this->line("FAIL  {$brief['id']}: ".implode('; ', $problems));
        }
    }
    $file = 'ai-brief-runs/'.now()->format('Ymd-His').'-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(4)).'.json';
    \Illuminate\Support\Facades\Storage::disk('local')->put($file, json_encode($answers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $this->newLine();
    $this->line(($briefs->count() - $failed).' of '.$briefs->count().' briefs passed. Answers saved to storage/app/private/'.$file);

    return $failed === 0 ? 0 : 1;
})->purpose('Run the Builder AI on a fixed set of briefs and check each answer (uses AI credits)');

Artisan::command('bookings:send-reminders', function (\App\Lab\Booking\BookingCalendar $calendar): int {
    $sent = $calendar->sendReminders();
    $this->info($sent === 1 ? '1 reminder sent.' : $sent.' reminders sent.');

    return 0;
})->purpose('Email customers a reminder the day before their confirmed booking');

\Illuminate\Support\Facades\Schedule::command('bookings:send-reminders')->hourly()->withoutOverlapping();

Artisan::command('bookings:release-unpaid', function (\App\Lab\Booking\BookingDeposits $deposits): int {
    $this->info($deposits->releaseUnpaid().' unpaid booking(s) let go.');

    return 0;
})->purpose('Let go of bookings whose deposit was not paid in time');
\Illuminate\Support\Facades\Schedule::command('bookings:release-unpaid')->everyFiveMinutes()->withoutOverlapping();
