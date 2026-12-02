<?php

namespace Boilerplate\Installer\Tests;

use Boilerplate\Installer\Console\NewCommand;
use Boilerplate\Installer\Installer;
use Boilerplate\Installer\Requirements;
use Boilerplate\Installer\Tests\Support\FakeProcessRunner;
use Boilerplate\Installer\Tests\Support\FakeProjectDownloader;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use PHPUnit\Framework\TestCase;

class NewCommandTest extends TestCase
{
    private function application(?Installer $installer = null): Application
    {
        $app = new Application('boilerplate', '1.2.3');
        $app->setAutoExit(false);
        $app->addCommand(new NewCommand($installer));

        return $app;
    }

    public function test_running_with_no_arguments_shows_the_help_instead_of_failing(): void
    {
        $tester = new ApplicationTester($this->application());

        $tester->run([]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('new', $tester->getDisplay());
        $this->assertStringNotContainsString('Cannot add a required argument', $tester->getDisplay());
    }

    public function test_version_shows_the_application_version(): void
    {
        $tester = new ApplicationTester($this->application());

        $tester->run(['--version' => true]);

        $this->assertStringContainsString('1.2.3', $tester->getDisplay());
    }

    public function test_an_invalid_project_name_is_refused_before_anything_happens(): void
    {
        $tester = new ApplicationTester($this->application());

        $tester->run(['command' => 'new', 'path' => '/tmp/a;b']);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('Nome de projeto inválido', $tester->getDisplay());
    }

    public function test_a_name_with_a_space_produces_a_quoted_cd_and_the_login_hint(): void
    {
        $workDir = sys_get_temp_dir().'/boilerplate-command-test-'.uniqid();
        $installer = new Installer(
            new FakeProjectDownloader(),
            new FakeProcessRunner(),
            workingDirectory: $workDir,
            homeDirectory: '/home/someone',
            requirements: new Requirements('8.5.0', fn () => true),
        );

        try {
            $tester = new ApplicationTester($this->application($installer));
            $tester->run(['command' => 'new', 'path' => $workDir.'/meu app']);

            $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
            $this->assertStringContainsString("cd '{$workDir}/meu app'", $tester->getDisplay());
            $this->assertStringContainsString('admin@boilerplate.com', $tester->getDisplay());
            $this->assertStringContainsString('http://localhost', $tester->getDisplay());
            $this->assertStringContainsString('public/build', $tester->getDisplay());
        } finally {
            (new Filesystem())->remove($workDir);
        }
    }

    public function test_an_explicit_ref_is_passed_through_and_a_checkout_defaults_to_main(): void
    {
        $workDir = sys_get_temp_dir().'/boilerplate-ref-test-'.uniqid();

        try {
            foreach ([['--ref' => 'v0.9.0', 'expected' => 'v0.9.0'], ['expected' => 'main']] as $case) {
                $downloader = new FakeProjectDownloader();
                $installer = new Installer($downloader, new FakeProcessRunner(), workingDirectory: $workDir, homeDirectory: '/home/someone', requirements: new Requirements('8.5.0', fn () => true));
                $input = ['command' => 'new', 'path' => $workDir.'/app-'.$case['expected']] + array_diff_key($case, ['expected' => 1]);

                (new ApplicationTester($this->application($installer)))->run($input);

                $this->assertSame($case['expected'], $downloader->requestedRef);
            }
        } finally {
            (new Filesystem())->remove($workDir);
        }
    }

    public function test_the_mobile_flag_keeps_mobile_and_its_absence_strips_it(): void
    {
        $workDir = sys_get_temp_dir().'/boilerplate-mobile-test-'.uniqid();

        try {
            foreach ([['--mobile' => true, 'kept' => true], ['kept' => false]] as $case) {
                $runner = new FakeProcessRunner();
                $installer = new Installer(new FakeProjectDownloader(), $runner, workingDirectory: $workDir, homeDirectory: '/home/someone', requirements: new Requirements('8.5.0', fn () => true));
                $input = ['command' => 'new', 'path' => $workDir.'/app-'.($case['kept'] ? 'with' : 'without')] + array_diff_key($case, ['kept' => 1]);

                (new ApplicationTester($this->application($installer)))->run($input);

                $commands = array_map(fn ($call) => implode(' ', $call['command']), $runner->calls);
                $this->assertSame(! $case['kept'], in_array('php scripts/remove-feature.php mobile', $commands, true));
            }
        } finally {
            (new Filesystem())->remove($workDir);
        }
    }
}
