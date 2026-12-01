<?php

namespace Boilerplate\Installer\Tests;

use Boilerplate\Installer\Version;
use PHPUnit\Framework\TestCase;

class VersionTest extends TestCase
{
    public function test_only_semver_tags_count_as_a_release(): void
    {
        $this->assertTrue(Version::isRelease('1.4.0'));
        $this->assertTrue(Version::isRelease('v1.4.0'));
        $this->assertFalse(Version::isRelease('dev-main'));
        $this->assertFalse(Version::isRelease('dev'));
        $this->assertFalse(Version::isRelease('1.x-dev'));
    }
}
