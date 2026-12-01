<?php

namespace Boilerplate\Installer\Tests;

use Boilerplate\Installer\Installer;
use Boilerplate\Installer\ProjectEnvironment;
use Boilerplate\Installer\ProjectName;
use Boilerplate\Installer\Requirements;
use Boilerplate\Installer\Tests\Support\FakeProcessRunner;
use Boilerplate\Installer\Tests\Support\FakeProjectDownloader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class ProjectEnvironmentTest extends TestCase
{
    private const PORT_KEYS = ['APP_PORT', 'DB_HOST_PORT', 'PGADMIN_PORT', 'REDIS_HOST_PORT', 'RUSTFS_PORT', 'RUSTFS_CONSOLE_PORT', 'REVERB_HOST_PORT', 'VITE_HOST_PORT'];

    public function test_the_name_reaches_the_app_name_and_the_compose_project(): void
    {
        $values = ProjectEnvironment::valuesFor(ProjectName::fromPath('/x/Meu-App'));

        $this->assertSame('"Meu App"', $values['APP_NAME']);
        $this->assertSame('meu-app', $values['COMPOSE_PROJECT_NAME']);
    }

    public function test_every_host_port_of_one_project_is_different_and_unprivileged(): void
    {
        $values = ProjectEnvironment::valuesFor(ProjectName::fromPath('/x/meu-app'));
        $ports = array_map(fn (string $key) => (int) $values[$key], self::PORT_KEYS);

        $this->assertCount(count(self::PORT_KEYS), array_unique($ports));

        foreach ($ports as $port) {
            $this->assertGreaterThan(1024, $port);
            $this->assertLessThan(32768, $port);
        }
    }

    public function test_two_projects_do_not_share_a_port(): void
    {
        $first = ProjectEnvironment::valuesFor(ProjectName::fromPath('/x/loja'));
        $second = ProjectEnvironment::valuesFor(ProjectName::fromPath('/x/blog'));

        foreach (self::PORT_KEYS as $key) {
            $this->assertNotSame($first[$key], $second[$key], $key);
        }
    }

    public function test_the_public_urls_follow_the_published_ports(): void
    {
        $values = ProjectEnvironment::valuesFor(ProjectName::fromPath('/x/meu-app'));

        $this->assertSame('http://localhost:'.$values['APP_PORT'], $values['APP_URL']);
        $this->assertSame('http://localhost:'.$values['RUSTFS_PORT'], $values['RUSTFS_PUBLIC_URL']);
    }

    public function test_apply_replaces_a_line_with_a_trailing_comment_and_adds_a_missing_key(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "APP_NAME=\"Boilerplate\"\nRUSTFS_PUBLIC_URL=http://localhost:9000   # Browser-accessible URL\nOTHER=keep\n");

        ProjectEnvironment::apply($file, ['APP_NAME' => '"Loja"', 'RUSTFS_PUBLIC_URL' => 'http://localhost:21234', 'NEW_KEY' => '1']);

        $this->assertSame(
            "APP_NAME=\"Loja\"\nRUSTFS_PUBLIC_URL=http://localhost:21234\nOTHER=keep\nNEW_KEY=1\n",
            file_get_contents($file),
        );
        unlink($file);
    }

    public function test_the_installer_writes_the_generated_values_into_the_project_env(): void
    {
        $workDir = sys_get_temp_dir().'/boilerplate-env-test-'.uniqid();

        try {
            (new Installer(
                new FakeProjectDownloader(),
                new FakeProcessRunner(),
                workingDirectory: $workDir,
                homeDirectory: '/home/someone',
                requirements: new Requirements('8.5.0', fn () => true),
            ))->install('loja-online');

            $env = (string) file_get_contents($workDir.'/loja-online/.env');
            $this->assertStringContainsString('COMPOSE_PROJECT_NAME=loja-online', $env);
            $this->assertStringContainsString('APP_NAME="Loja Online"', $env);
            $this->assertMatchesRegularExpression('/^APP_PORT=2\d{4}$/m', $env);
        } finally {
            (new Filesystem())->remove($workDir);
        }
    }
}
