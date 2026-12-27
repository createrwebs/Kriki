<?php

namespace App\Lab\Publish;

use App\Models\LabProject;

/** Decides whether a browser origin is the live published site of a Lab project. */
final class PublishedOrigin
{
    public function __construct(private readonly LabPublishConfig $config) {}

    public function allows(string $origin, ?LabProject $project): bool
    {
        if (app()->environment('local') && $origin === $this->appOrigin()) return true;
        $publication = $project?->publication;
        if (! $publication?->isLive()) return false;
        if ($publication->kind === 'custom') return $publication->customHostVerified() && $origin === 'https://'.$publication->custom_host;
        if (app()->environment('local') && $this->config->appHost() === 'localhost') return $origin === $this->config->subdomainUrl($publication->subdomain);

        return $origin === 'https://'.$publication->subdomain.'.'.$this->config->parentDomain();
    }

    public function appOrigin(): string
    {
        $app = parse_url((string) config('app.url'));

        return ($app['scheme'] ?? '').'://'.($app['host'] ?? '').(isset($app['port']) ? ':'.$app['port'] : '');
    }
}
