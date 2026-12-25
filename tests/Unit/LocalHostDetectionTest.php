<?php

namespace Tests\Unit;

use App\Installer\Steps\EnvironmentStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LocalHostDetectionTest extends TestCase
{
    public static function hosts(): array
    {
        return [
            'localhost' => ['localhost', true],
            'loopback' => ['127.0.0.1', true],
            'ipv6 loopback' => ['[::1]', true],
            'mamp vhost' => ['krikkit.test', true],
            'runtime subdomain' => ['r-abc.runtime.localhost', true],
            'public domain' => ['krikkit.example.com', false],
            'lookalike' => ['localhost.example.com', false],
        ];
    }

    #[DataProvider('hosts')]
    public function test_local_hosts_are_detected(string $host, bool $expected): void
    {
        $this->assertSame($expected, EnvironmentStep::isLocalHost($host));
    }
}
