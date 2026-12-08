<?php

namespace Tests\Unit;

use App\Support\AppVersion;
use Tests\TestCase;

class AppVersionTest extends TestCase
{
    public function test_version_control_file_is_semver_and_matches_the_app(): void
    {
        $version = AppVersion::current();

        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version);
        $this->assertSame($version, config('app.version'));
        $this->assertStringStartsWith($version, (string) file_get_contents(base_path('version-control')));
    }
}
