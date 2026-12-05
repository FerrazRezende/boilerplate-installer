<?php

namespace Boilerplate\Installer\Tests;

use Boilerplate\Installer\InvalidProjectNameException;
use Boilerplate\Installer\ProjectName;
use PHPUnit\Framework\TestCase;

class ProjectNameTest extends TestCase
{
    public function test_the_name_is_the_last_path_segment(): void
    {
        $this->assertSame('meu-app', ProjectName::fromPath('/home/x/projetos/meu-app/')->value);
    }

    public function test_a_dot_is_named_after_the_current_directory(): void
    {
        $this->assertSame(basename(getcwd()), ProjectName::fromPath('.')->value);
    }

    public function test_it_derives_a_compose_safe_slug_and_a_readable_app_name(): void
    {
        $name = ProjectName::fromPath('Meu App_novo');

        $this->assertSame('meu-app-novo', $name->slug());
        $this->assertSame('Meu App Novo', $name->appName());
    }

    public function test_it_rejects_names_that_would_break_shell_or_compose(): void
    {
        foreach (['-rf', '.hidden', 'a;b', 'a$(b)', "a\nb", 'a"b', '..'] as $bad) {
            try {
                ProjectName::fromPath('/tmp/'.$bad);
                $this->fail("Expected {$bad} to be rejected.");
            } catch (InvalidProjectNameException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
