<?php

namespace Boilerplate\Installer;

/**
 * The .env values that must differ between two generated projects for them to
 * run side by side: the Compose project name and every port published on the
 * host.
 */
final class ProjectEnvironment
{
    /** Host ports in the order they are spread over the range, one thousand apart. */
    private const PORTS = [
        'APP_PORT',
        'DB_HOST_PORT',
        'PGADMIN_PORT',
        'REDIS_HOST_PORT',
        'RUSTFS_PORT',
        'RUSTFS_CONSOLE_PORT',
        'REVERB_HOST_PORT',
        'VITE_HOST_PORT',
    ];

    /**
     * @return array<string, string>
     */
    public static function valuesFor(ProjectName $name): array
    {
        $offset = crc32($name->slug()) % 1000;
        $ports = [];

        foreach (self::PORTS as $index => $key) {
            $ports[$key] = 20000 + $index * 1000 + $offset;
        }

        return [
            'APP_NAME' => '"'.$name->appName().'"',
            'COMPOSE_PROJECT_NAME' => $name->slug(),
            'APP_URL' => 'http://localhost:'.$ports['APP_PORT'],
            // The same port as RUSTFS_PORT, which is how the browser reaches avatars.
            'RUSTFS_PUBLIC_URL' => 'http://localhost:'.$ports['RUSTFS_PORT'],
            ...array_map('strval', $ports),
        ];
    }

    /**
     * @param  array<string, string>  $values
     */
    public static function apply(string $envFile, array $values): void
    {
        $contents = (string) file_get_contents($envFile);

        foreach ($values as $key => $value) {
            $line = "{$key}={$value}";
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

            $contents = preg_match($pattern, $contents)
                ? (string) preg_replace($pattern, str_replace('\\', '\\\\', $line), $contents, 1)
                : rtrim($contents)."\n{$line}\n";
        }

        file_put_contents($envFile, $contents);
    }
}
