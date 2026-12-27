<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Path of the installer lock file used while a test runs. */
    protected string $installedFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installedFile = storage_path('framework/testing/installed-'.getmypid());
        @mkdir(dirname($this->installedFile), 0775, true);
        @unlink($this->installedFile);
        config(['installer.installed_file' => $this->installedFile]);
    }

    protected function tearDown(): void
    {
        @unlink($this->installedFile);

        parent::tearDown();
    }

    /** Behave as an installed app: the web installer no longer intercepts routes. */
    protected function markInstalled(): void
    {
        file_put_contents($this->installedFile, now()->toIso8601String());
    }
}
