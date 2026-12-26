<?php

namespace App\Http\Middleware;

use App\Lab\Publish\PublishedOrigin;
use App\Lab\Runtime\RuntimeOrigin;
use App\Models\LabProject;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lets a Builder site's own pages (published site, Lab preview) send its forms, bookings and orders to the platform. */
final class SiteFormCors
{
    public const MAX_BYTES = 20 * 1024;

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/site-forms/*', 'api/site-bookings/*', 'api/site-shop/*')) return $next($request);

        $origin = $request->header('Origin');
        $project = LabProject::query()->where('uuid', (string) $request->segment(3))->first();
        if (! $project) return response()->json(['message' => 'This website was not found.'], 404, ['Cache-Control' => 'no-store']);
        if (! is_string($origin) || ! $this->allowsOrigin($origin, $project)) {
            return response()->json(['message' => 'This website is not allowed to use this address.'], 403, ['Cache-Control' => 'no-store']);
        }

        try {
            $response = match (true) {
                strlen($request->getContent()) > self::MAX_BYTES => response()->json(['message' => 'The form is too large.'], 413),
                $request->isMethod('OPTIONS') => response('', 204),
                default => $next($request),
            };
        } catch (\Throwable $error) {
            $response = app(\Illuminate\Contracts\Debug\ExceptionHandler::class)->render($request, $error);
        }

        $response->headers->set('Access-Control-Allow-Origin', $origin);
        $response->headers->set('Vary', 'Origin', false);
        $response->headers->set('Access-Control-Allow-Methods', $request->is('api/site-bookings/*', 'api/site-shop/*') ? 'GET, POST, OPTIONS' : 'POST, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Accept');
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->remove('Access-Control-Allow-Credentials');

        return $response;
    }

    private function allowsOrigin(string $origin, LabProject $project): bool
    {
        $published = app(PublishedOrigin::class);
        if ($origin === $published->appOrigin() || $published->allows($origin, $project)) return true;

        $parts = parse_url($origin);
        $host = $parts['host'] ?? null;
        $scheme = $parts['scheme'] ?? null;

        return is_string($host) && in_array($scheme, ['http', 'https'], true)
            && ($scheme === 'https' || app()->environment('local'))
            && app(RuntimeOrigin::class)->isRuntimeHost($host);
    }
}
