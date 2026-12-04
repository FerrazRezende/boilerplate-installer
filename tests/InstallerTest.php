<?php

namespace Boilerplate\Installer\Tests;

use Boilerplate\Installer\DestinationExistsException;
use Boilerplate\Installer\Installer;
use Boilerplate\Installer\MissingRequirementsException;
use Boilerplate\Installer\ProcessFailedException;
use Boilerplate\Installer\Requirements;
use Boilerplate\Installer\UnsafeDestinationException;
use Boilerplate\Installer\Tests\Support\FakeProcessRunner;
use Boilerplate\Installer\Tests\Support\FakeProjectDownloader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class InstallerTest extends TestCase
{
    private string $workDir;

    private string $targetPath;

    protected function setUp(): void
    {
        $this->workDir = sys_get_temp_dir().'/boilerplate-installer-test-'.uniqid();
        $this->targetPath = $this->workDir.'/meu-app';
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->workDir);
    }

    private function makeInstaller(FakeProcessRunner $runner, FakeProjectDownloader $downloader): Installer
    {
        return new Installer($downloader, $runner, requirements: new Requirements('8.5.0', fn () => true));
    }

    public function test_it_downloads_installs_dependencies_and_moves_the_project_to_the_target_path(): void
    {
        $runner = new FakeProcessRunner();
        $downloader = new FakeProjectDownloader();

        $this->makeInstaller($runner, $downloader)->install($this->targetPath);

        $this->assertFileExists($this->targetPath.'/composer.json');
        $this->assertFileExists($this->targetPath.'/.env');
        $this->assertSame('FerrazRezende/laravel-boilerplate', $downloader->requestedRepo);

        $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);
        $this->assertContains('composer install', $commands);
        $this->assertContains('php artisan key:generate', $commands);
        $this->assertContains('npm install', $commands);
    }

    public function test_it_always_strips_the_repo_only_documentation(): void
    {
        $runner = new FakeProcessRunner();

        $this->makeInstaller($runner, new FakeProjectDownloader())
            ->install($this->targetPath, withMvc: true, withObs: true, withAi: true);

        $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);
        $this->assertContains('php scripts/strip-repo-docs.php', $commands);
    }

    public function test_it_keeps_the_modular_layout_by_default(): void
    {
        $runner = new FakeProcessRunner();

        $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath);

        $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);
        $this->assertNotContains('php scripts/to-mvc.php', $commands);
    }

    public function test_it_flattens_to_mvc_when_requested(): void
    {
        $runner = new FakeProcessRunner();

        $this->makeInstaller($runner, new FakeProjectDownloader())
            ->install($this->targetPath, withMvc: true, withObs: true, withAi: true, withMobile: true);

        $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);

        // The flattener needs vendor/ in place (it ends with a Pint pass), and
        // nwidart can only be dropped once nothing references it any more.
        $this->assertSame(
            [
                'composer install',
                'php scripts/strip-repo-docs.php',
                'php scripts/to-mvc.php',
                'composer remove nwidart/laravel-modules --no-interaction',
            ],
            array_slice($commands, 0, 4),
        );
    }

    public function test_it_strips_the_assistant_unless_asked_for(): void
    {
        $runner = new FakeProcessRunner();

        $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath);

        $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);
        $this->assertContains('php scripts/remove-feature.php Ai', $commands);
        $this->assertContains('composer remove laravel/ai --no-interaction', $commands);
    }

    public function test_it_keeps_the_assistant_when_asked_for(): void
    {
        $runner = new FakeProcessRunner();

        $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath, withAi: true);

        $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);
        $this->assertNotContains('php scripts/remove-feature.php Ai', $commands);
        $this->assertNotContains('composer remove laravel/ai --no-interaction', $commands);
    }

    public function test_it_strips_observability_unless_asked_for(): void
    {
        $runner = new FakeProcessRunner();

        $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath);

        $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);
        $this->assertContains('php scripts/remove-feature.php Observability', $commands);
    }

    public function test_it_keeps_observability_when_asked_for(): void
    {
        $runner = new FakeProcessRunner();

        $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath, withObs: true);

        $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);
        $this->assertNotContains('php scripts/remove-feature.php Observability', $commands);
    }

    public function test_it_strips_mobile_and_sanctum_unless_asked_for(): void
    {
        $runner = new FakeProcessRunner();

        $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath);

        $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);
        $this->assertContains('php scripts/remove-feature.php mobile', $commands);
        $this->assertContains('composer remove laravel/sanctum --no-interaction', $commands);
    }

    public function test_it_keeps_mobile_when_asked_for(): void
    {
        $runner = new FakeProcessRunner();

        $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath, withMobile: true);

        $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);
        $this->assertNotContains('php scripts/remove-feature.php mobile', $commands);
        $this->assertNotContains('composer remove laravel/sanctum --no-interaction', $commands);
    }

    public function test_optional_features_are_stripped_before_the_tree_is_flattened(): void
    {
        $runner = new FakeProcessRunner();

        $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath, withMvc: true);

        $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);
        $flatten = array_search('php scripts/to-mvc.php', $commands, true);

        // The flattener walks whatever modules survive, so it has to run last.
        foreach (['Ai', 'Observability', 'mobile'] as $module) {
            $this->assertLessThan($flatten, array_search("php scripts/remove-feature.php {$module}", $commands, true));
        }
    }

    public function test_it_refuses_to_overwrite_a_non_empty_existing_directory_without_force(): void
    {
        mkdir($this->targetPath, recursive: true);
        file_put_contents($this->targetPath.'/existing-file.txt', 'keep me');

        $downloader = new FakeProjectDownloader();

        $this->expectException(DestinationExistsException::class);
        $this->expectExceptionMessageMatches('/--force/');

        try {
            $this->makeInstaller(new FakeProcessRunner(), $downloader)->install($this->targetPath);
        } finally {
            $this->assertNull($downloader->requestedRepo, 'download should not start when the destination is rejected');
        }
    }

    public function test_it_overwrites_an_existing_directory_when_forced(): void
    {
        mkdir($this->targetPath, recursive: true);
        file_put_contents($this->targetPath.'/old-file.txt', 'discard me');

        $this->makeInstaller(new FakeProcessRunner(), new FakeProjectDownloader())
            ->install($this->targetPath, force: true);

        $this->assertFileDoesNotExist($this->targetPath.'/old-file.txt');
        $this->assertFileExists($this->targetPath.'/composer.json');
    }

    public function test_a_failing_step_leaves_no_project_behind(): void
    {
        $runner = new FakeProcessRunner();
        $runner->failing = ['composer install'];

        try {
            $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath);
            $this->fail('Expected the failing step to abort the install.');
        } catch (ProcessFailedException) {
        }

        $this->assertDirectoryDoesNotExist($this->targetPath);
    }

    public function test_a_failing_step_with_force_keeps_the_existing_project_untouched(): void
    {
        mkdir($this->targetPath, recursive: true);
        file_put_contents($this->targetPath.'/precious.txt', 'keep me');
        $runner = new FakeProcessRunner();
        $runner->failing = ['php artisan key:generate'];

        try {
            $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath, force: true);
            $this->fail('Expected the failing step to abort the install.');
        } catch (ProcessFailedException) {
        }

        $this->assertSame('keep me', file_get_contents($this->targetPath.'/precious.txt'));
    }

    public function test_force_does_not_touch_the_existing_project_until_the_install_is_done(): void
    {
        mkdir($this->targetPath, recursive: true);
        file_put_contents($this->targetPath.'/precious.txt', 'keep me');
        $runner = new FakeProcessRunner();
        $survived = [];
        $runner->beforeRun = function () use (&$survived): void {
            $survived[] = is_file($this->targetPath.'/precious.txt');
        };

        $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath, force: true);

        $this->assertNotEmpty($survived);
        $this->assertNotContains(false, $survived);
        $this->assertFileDoesNotExist($this->targetPath.'/precious.txt');
    }

    public function test_a_failing_npm_install_still_delivers_the_project_with_a_warning(): void
    {
        $runner = new FakeProcessRunner();
        $runner->failing = ['npm install'];

        $warnings = $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath);

        $this->assertFileExists($this->targetPath.'/composer.json');
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('make setup', $warnings[0]);
    }

    private function installIntoCurrentDirectory(string $workDir): array
    {
        $installer = new Installer(new FakeProjectDownloader(), new FakeProcessRunner(), workingDirectory: $workDir, homeDirectory: '/home/someone', requirements: new Requirements('8.5.0', fn () => true));

        return $installer->install('.');
    }

    public function test_it_installs_into_an_empty_current_directory(): void
    {
        $workDir = $this->workDir.'/meu-app';
        mkdir($workDir, recursive: true);
        $inodeBefore = fileinode($workDir);

        $this->installIntoCurrentDirectory($workDir);

        $this->assertFileExists($workDir.'/composer.json');
        $this->assertFileExists($workDir.'/.env');
        $this->assertSame($inodeBefore, fileinode($workDir), 'the directory the user stands in must be kept, not replaced');
        $this->assertSame([], glob($this->workDir.'/.boilerplate-new-*', GLOB_NOSORT));
    }

    public function test_it_merges_into_a_current_directory_that_already_has_files(): void
    {
        $workDir = $this->workDir.'/meu-app';
        mkdir($workDir.'/.git', recursive: true);
        file_put_contents($workDir.'/.git/HEAD', 'ref: refs/heads/main');
        mkdir($workDir.'/graft', recursive: true);
        file_put_contents($workDir.'/graft/config.json', '{}');
        file_put_contents($workDir.'/README.md', '# pbs-eco');

        $warnings = $this->installIntoCurrentDirectory($workDir);

        $this->assertSame('ref: refs/heads/main', file_get_contents($workDir.'/.git/HEAD'), 'the existing git history must be kept');
        $this->assertFileExists($workDir.'/graft/config.json');
        $this->assertSame('# Boilerplate', file_get_contents($workDir.'/README.md'), 'the boilerplate wins on conflict');
        $this->assertFileExists($workDir.'/composer.json');
        $this->assertContains('Substituí README.md, que já existia na pasta, pela versão do boilerplate.', $warnings);
    }

    public function test_what_was_already_there_goes_into_the_gitignore_but_the_git_directory_does_not(): void
    {
        $workDir = $this->workDir.'/meu-app';
        mkdir($workDir.'/.git', recursive: true);
        mkdir($workDir.'/graft', recursive: true);

        $this->installIntoCurrentDirectory($workDir);

        $this->assertSame("/vendor\n/node_modules\n/graft\n", file_get_contents($workDir.'/.gitignore'));
    }

    public function test_the_gitignore_is_left_alone_when_nothing_foreign_was_there(): void
    {
        $workDir = $this->workDir.'/meu-app';
        mkdir($workDir.'/.git', recursive: true);

        $this->installIntoCurrentDirectory($workDir);

        $this->assertSame("/vendor\n/node_modules", file_get_contents($workDir.'/.gitignore'));
    }

    public function test_it_still_refuses_the_current_directory_when_it_is_the_home(): void
    {
        mkdir($this->workDir.'/home', recursive: true);

        $this->assertRefused('.', $this->workDir.'/home', home: $this->workDir.'/home');
    }

    public function test_it_refuses_a_parent_of_the_current_directory(): void
    {
        mkdir($this->workDir.'/nested', recursive: true);

        $this->assertRefused('..', $this->workDir.'/nested', home: '/home/someone');
        $this->assertRefused($this->workDir, $this->workDir.'/nested', home: '/home/someone');
    }

    public function test_it_refuses_the_home_directory_and_the_filesystem_root(): void
    {
        mkdir($this->workDir.'/home', recursive: true);

        $this->assertRefused($this->workDir.'/home', $this->workDir, home: $this->workDir.'/home');
        $this->assertRefused('/', $this->workDir, home: '/home/someone');
    }

    public function test_a_subdirectory_of_the_current_directory_is_accepted(): void
    {
        mkdir($this->workDir, recursive: true);
        $installer = new Installer(new FakeProjectDownloader(), new FakeProcessRunner(), workingDirectory: $this->workDir, homeDirectory: '/home/someone', requirements: new Requirements('8.5.0', fn () => true));

        $installer->install('meu-app');

        $this->assertFileExists($this->workDir.'/meu-app/composer.json');
    }

    private function assertRefused(string $path, string $workingDirectory, string $home): void
    {
        $downloader = new FakeProjectDownloader();
        $installer = new Installer($downloader, new FakeProcessRunner(), workingDirectory: $workingDirectory, homeDirectory: $home, requirements: new Requirements('8.5.0', fn () => true));

        try {
            $installer->install($path, force: true);
            $this->fail("Expected {$path} to be refused.");
        } catch (UnsafeDestinationException) {
            $this->assertNull($downloader->requestedRepo, 'nothing should be downloaded for a refused destination');
        }
    }

    public function test_the_build_directory_sits_next_to_the_destination_and_is_gone_afterwards(): void
    {
        $runner = new FakeProcessRunner();
        $cwds = [];
        $runner->beforeRun = function () use (&$cwds, $runner): void {
            $cwds[] = end($runner->calls)['cwd'] ?? null;
        };

        $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath);

        foreach ($runner->calls as $call) {
            $this->assertSame($this->workDir, dirname($call['cwd']), 'the build must happen beside the destination, not in /tmp');
        }

        $this->assertSame(['meu-app'], array_values(array_diff(scandir($this->workDir), ['.', '..'])));
    }

    public function test_a_failing_step_removes_the_build_directory(): void
    {
        $runner = new FakeProcessRunner();
        $runner->failing = ['composer install'];

        try {
            $this->makeInstaller($runner, new FakeProjectDownloader())->install($this->targetPath);
        } catch (ProcessFailedException) {
        }

        $this->assertSame([], array_values(array_diff(scandir($this->workDir), ['.', '..'])));
    }

    public function test_a_failing_download_removes_the_build_directory(): void
    {
        $downloader = new class implements \Boilerplate\Installer\ProjectDownloader
        {
            public function download(string $repo, string $ref, string $destinationDir): void
            {
                mkdir($destinationDir, recursive: true);

                throw new \Boilerplate\Installer\RepositoryAccessException('sem rede');
            }
        };

        try {
            (new Installer($downloader, new FakeProcessRunner(), requirements: new Requirements('8.5.0', fn () => true)))->install($this->targetPath);
        } catch (\Boilerplate\Installer\RepositoryAccessException) {
        }

        $this->assertSame([], array_values(array_diff(scandir($this->workDir), ['.', '..'])));
    }

    public function test_php_8_3_stops_before_anything_is_downloaded(): void
    {
        $downloader = new FakeProjectDownloader();
        $installer = new Installer($downloader, new FakeProcessRunner(), requirements: new Requirements('8.3.12', fn () => true));

        try {
            $installer->install($this->targetPath);
            $this->fail('Expected PHP 8.3 to be refused.');
        } catch (MissingRequirementsException $exception) {
            $this->assertStringContainsString('PHP 8.5', $exception->getMessage());
            $this->assertStringContainsString('8.3.12', $exception->getMessage());
        }

        $this->assertNull($downloader->requestedRepo);
        $this->assertDirectoryDoesNotExist($this->workDir);
    }

    public function test_every_missing_tool_is_listed_at_once(): void
    {
        $installer = new Installer(
            new FakeProjectDownloader(),
            new FakeProcessRunner(),
            requirements: new Requirements('8.5.0', fn (string $name) => false),
        );

        try {
            $installer->install($this->targetPath);
            $this->fail('Expected the missing tools to be reported.');
        } catch (MissingRequirementsException $exception) {
            $this->assertStringContainsString('composer', $exception->getMessage());
            $this->assertStringContainsString('npm', $exception->getMessage());
        }
    }

    public function test_the_generated_project_does_not_carry_the_generation_tooling(): void
    {
        $this->makeInstaller(new FakeProcessRunner(), new FakeProjectDownloader())->install($this->targetPath);

        foreach (['strip-repo-docs.php', 'remove-feature.php', 'to-mvc.php', 'mvc-docs'] as $file) {
            $this->assertFileDoesNotExist($this->targetPath.'/scripts/'.$file);
        }
        $this->assertDirectoryDoesNotExist($this->targetPath.'/scripts');

        foreach (['ToMvcTest', 'RemoveFeatureTest', 'StripRepoDocsTest'] as $test) {
            $this->assertFileDoesNotExist($this->targetPath."/tests/Feature/{$test}.php");
        }
        $this->assertFileExists($this->targetPath.'/tests/Feature/KeepMeTest.php');
    }

    public function test_the_makefile_loses_only_the_mvc_verify_target(): void
    {
        $this->makeInstaller(new FakeProcessRunner(), new FakeProjectDownloader())->install($this->targetPath);

        $makefile = file_get_contents($this->targetPath.'/Makefile');

        $this->assertStringNotContainsString('mvc-verify', $makefile);
        $this->assertStringContainsString("test: ## Run\n\tdocker compose exec app php artisan test\n\ndev: ## Start", $makefile);
    }
}
