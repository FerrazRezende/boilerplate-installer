<?php

namespace Boilerplate\Installer;

use Composer\InstalledVersions;

final class Version
{
    private const PACKAGE = 'ferrazrezende/boilerplate-installer';

    /** The release tag when installed from one, "dev" from a checkout. */
    public static function current(): string
    {
        if (! class_exists(InstalledVersions::class) || ! InstalledVersions::isInstalled(self::PACKAGE)) {
            return 'dev';
        }

        return InstalledVersions::getPrettyVersion(self::PACKAGE) ?? 'dev';
    }

    public static function isRelease(string $version): bool
    {
        return (bool) preg_match('/^v?\d+\.\d+\.\d+$/', $version);
    }
}
