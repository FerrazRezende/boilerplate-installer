<?php

namespace Boilerplate\Installer\Tests;

use Boilerplate\Installer\Installer;
use Boilerplate\Installer\ProcessFailedException;
use Boilerplate\Installer\SymfonyProcessRunner;
use Boilerplate\Installer\Tests\Support\GitArchiveDownloader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Installs the real boilerplate with the real composer and npm, so a change in
 * the boilerplate's scripts that the fakes cannot see still breaks a test.
 *
 * Needs a local checkout of the boilerplate (BOILERPLATE_SOURCE) and the
 * network, and takes minutes, so it only runs when asked for. BOILERPLATE_REF
 * picks the tag or commit of that checkout; it defaults to HEAD.
 */
class RealBoilerplateTest extends TestCase
{
    private string $workDir;

    protected function setUp(): void
    {
        if (! getenv('BOILERPLATE_SOURCE')) {
            $this->markTestSkipped('Set BOILERPLATE_SOURCE to a local checkout of laravel-boilerplate to run this test.');
        }

        $this->workDir = sys_get_temp_dir().'/boilerplate-real-test-'.uniqid();
        mkdir($this->workDir, recursive: true);
    }

    protected function tearDown(): void
    {
        if (isset($this->workDir)) {
            (new Filesystem())->remove($this->workDir);
        }
    }

    private function installer(): Installer
    {
        return new Installer(
            new GitArchiveDownloader((string) getenv('BOILERPLATE_SOURCE')),
            new SymfonyProcessRunner(),
            workingDirectory: $this->workDir,
            homeDirectory: '/home/someone',
        );
    }

    public function test_it_generates_a_working_project_without_the_optional_modules(): void
    {
        $this->installer()->install('loja-online', ref: getenv('BOILERPLATE_REF') ?: 'HEAD');

        $project = $this->workDir.'/loja-online';

        $this->assertFileExists($project.'/vendor/autoload.php');
        $this->assertDirectoryDoesNotExist($project.'/Modules/Ai');
        $this->assertDirectoryDoesNotExist($project.'/Modules/Observability');
        $this->assertDirectoryDoesNotExist($project.'/mobile');
        $this->assertStringNotContainsString('laravel/sanctum', file_get_contents($project.'/composer.json'));
        $this->assertDirectoryDoesNotExist($project.'/scripts');
        $this->assertStringContainsString('COMPOSE_PROJECT_NAME=loja-online', file_get_contents($project.'/.env'));
        $this->assertMatchesRegularExpression('/^APP_KEY=base64:.+$/m', file_get_contents($project.'/.env'));

        $routes = new Process(['php', 'artisan', 'route:list', '--json'], $project, timeout: 120);
        $routes->mustRun();
        $this->assertNotEmpty(json_decode($routes->getOutput(), true));
    }

    public function test_it_generates_a_working_project_with_mobile_in_both_layouts(): void
    {
        foreach (['modular' => false, 'mvc' => true] as $layout => $withMvc) {
            $name = "app-mobile-{$layout}";

            $this->installer()->install($name, ref: getenv('BOILERPLATE_REF') ?: 'HEAD', withMvc: $withMvc, withMobile: true);

            $project = $this->workDir.'/'.$name;
            $slice = $withMvc ? 'mobile/src/features/identity/routes.ts' : 'Modules/Identity/mobile/routes.ts';

            $this->assertFileExists($project.'/'.$slice);
            $this->assertStringContainsString('laravel/sanctum', file_get_contents($project.'/composer.json'));

            $routes = new Process(['php', 'artisan', 'route:list', '--json'], $project, timeout: 120);
            $routes->mustRun();
            $this->assertContains('api/v1/me', array_column(json_decode($routes->getOutput(), true), 'uri'));
        }
    }

    public function test_a_failure_with_force_leaves_the_existing_project_exactly_as_it_was(): void
    {
        $existing = $this->workDir.'/loja-online';
        mkdir($existing, recursive: true);
        file_put_contents($existing.'/precious.txt', 'keep me');

        $broken = new class($this->workDir) extends GitArchiveDownloader
        {
            public function __construct(string $workDir)
            {
                parent::__construct((string) getenv('BOILERPLATE_SOURCE'));
            }

            public function download(string $repo, string $ref, string $destinationDir): void
            {
                parent::download($repo, $ref, $destinationDir);
                file_put_contents($destinationDir.'/composer.json', '{ not json');
            }
        };

        try {
            (new Installer($broken, new SymfonyProcessRunner(), workingDirectory: $this->workDir, homeDirectory: '/home/someone'))
                ->install('loja-online', ref: getenv('BOILERPLATE_REF') ?: 'HEAD', force: true);
            $this->fail('Expected composer to fail on the broken composer.json.');
        } catch (ProcessFailedException) {
            $this->assertSame('keep me', file_get_contents($existing.'/precious.txt'));
            $this->assertSame(['loja-online'], array_values(array_diff(scandir($this->workDir), ['.', '..'])));
        }
    }
}
