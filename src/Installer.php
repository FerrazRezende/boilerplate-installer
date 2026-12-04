<?php

namespace Boilerplate\Installer;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

class Installer
{
    private Filesystem $filesystem;

    /** @var array<int, string> */
    private array $warnings = [];

    public function __construct(
        private ProjectDownloader $downloader,
        private ProcessRunner $runner,
        private string $repo = 'FerrazRezende/laravel-boilerplate',
        ?Filesystem $filesystem = null,
        private ?string $workingDirectory = null,
        private ?string $homeDirectory = null,
        private ?Requirements $requirements = null,
    ) {
        $this->requirements ??= new Requirements();
        $this->filesystem = $filesystem ?? new Filesystem();
        $this->workingDirectory ??= getcwd() ?: '/';
        $this->homeDirectory ??= getenv('HOME') ?: null;
    }

    /**
     * Optional features ship enabled in the boilerplate and are stripped here
     * when they were not asked for, which keeps them developed and tested like
     * any other code instead of living as templates in this package.
     *
     * Order matters: strip first, flatten last. That way --mvc never needs to
     * know which optional features exist, and they never need to know about it.
     *
     * @return array<int, string> things the user should know that did not stop the install
     */
    public function install(
        string $targetPath,
        string $ref = 'main',
        bool $force = false,
        bool $withMvc = false,
        bool $withObs = false,
        bool $withAi = false,
        bool $withMobile = false,
    ): array {
        $this->warnings = [];

        $this->requirements->assertMet();
        $this->assertDestinationIsSafe($targetPath);

        $targetPath = Path::makeAbsolute($targetPath, $this->workingDirectory);

        $this->assertDestinationIsUsable($targetPath, $force);

        // Next to the destination, so the final rename stays on one filesystem.
        $tmpDir = dirname($targetPath).'/.boilerplate-new-'.uniqid();
        $this->filesystem->mkdir(dirname($targetPath));

        $restoreSignals = $this->removeOnInterrupt($tmpDir);

        try {
            $this->downloader->download($this->repo, $ref, $tmpDir);
            $this->filesystem->copy($tmpDir.'/.env.example', $tmpDir.'/.env');
            ProjectEnvironment::apply($tmpDir.'/.env', ProjectEnvironment::valuesFor(ProjectName::fromPath($targetPath)));
            $this->runner->run(['composer', 'install'], $tmpDir);

            // MODULES.md, AI.md and QUEUES.md explain the boilerplate on its
            // GitHub page; a project generated from it has no use for them.
            $this->runner->run(['php', 'scripts/strip-repo-docs.php'], $tmpDir);

            if (! $withAi) {
                $this->runner->run(['php', 'scripts/remove-feature.php', 'Ai'], $tmpDir);
                // Dropping the package also regenerates the autoloader.
                $this->runner->run(['composer', 'remove', 'laravel/ai', '--no-interaction'], $tmpDir);
            }

            if (! $withObs) {
                $this->runner->run(['php', 'scripts/remove-feature.php', 'Observability'], $tmpDir);
                $this->runner->run(['composer', 'dump-autoload'], $tmpDir);
            }

            if (! $withMobile) {
                $this->runner->run(['php', 'scripts/remove-feature.php', 'mobile'], $tmpDir);
                // The token API was the only user of Sanctum, so the package goes with it.
                $this->runner->run(['composer', 'remove', 'laravel/sanctum', '--no-interaction'], $tmpDir);
            }

            if ($withMvc) {
                // The flattener lives in the boilerplate, next to the structure
                // it rewrites, and deletes itself once done. It runs after
                // composer install because it finishes with a Pint pass.
                $this->runner->run(['php', 'scripts/to-mvc.php'], $tmpDir);
                $this->runner->run(['composer', 'remove', 'nwidart/laravel-modules', '--no-interaction'], $tmpDir);
            }

            $this->runner->run(['php', 'artisan', 'key:generate'], $tmpDir);
            $this->removeGenerationTooling($tmpDir);
            $this->installNodeDependencies($tmpDir);
            $this->moveIntoPlace($tmpDir, $targetPath, $force);
        } finally {
            $this->filesystem->remove($tmpDir);
            $restoreSignals();
        }

        return $this->warnings;
    }

    private function assertDestinationIsUsable(string $targetPath, bool $force): void
    {
        if (! $this->filesystem->exists($targetPath) || $this->isWorkingDirectory($targetPath)) {
            return;
        }

        $isEmpty = $this->isEmptyDirectory($targetPath);

        if ($isEmpty || $force) {
            return;
        }

        throw new DestinationExistsException(
            "O diretório {$targetPath} já existe e não está vazio. Use --force para sobrescrever.",
        );
    }

    /**
     * The scripts that strip and flatten the tree, and the meta-tests that
     * guard them, only make sense inside the boilerplate. A generated project
     * would carry tests that skip themselves and a Makefile target that cannot work.
     */
    private function removeGenerationTooling(string $projectDir): void
    {
        $this->filesystem->remove([
            $projectDir.'/scripts/strip-repo-docs.php',
            $projectDir.'/scripts/remove-feature.php',
            $projectDir.'/scripts/to-mvc.php',
            $projectDir.'/scripts/mvc-docs',
            $projectDir.'/tests/Feature/ToMvcTest.php',
            $projectDir.'/tests/Feature/RemoveFeatureTest.php',
            $projectDir.'/tests/Feature/StripRepoDocsTest.php',
        ]);

        if (is_dir($projectDir.'/scripts') && count(scandir($projectDir.'/scripts')) === 2) {
            $this->filesystem->remove($projectDir.'/scripts');
        }

        $makefile = $projectDir.'/Makefile';

        if (is_file($makefile)) {
            file_put_contents($makefile, preg_replace(
                '/^mvc-verify:[^\n]*\n(?:\t[^\n]*\n)+\n?/m',
                '',
                (string) file_get_contents($makefile),
            ));
        }
    }

    /**
     * Ctrl+C would otherwise leave the half-built tree next to the destination.
     *
     * @return callable(): void puts the previous signal handling back
     */
    private function removeOnInterrupt(string $tmpDir): callable
    {
        if (! function_exists('pcntl_signal')) {
            return static fn () => null;
        }

        pcntl_async_signals(true);

        $handler = function () use ($tmpDir): never {
            $this->filesystem->remove($tmpDir);

            exit(130);
        };

        pcntl_signal(SIGINT, $handler);
        pcntl_signal(SIGTERM, $handler);

        return static function (): void {
            pcntl_signal(SIGINT, SIG_DFL);
            pcntl_signal(SIGTERM, SIG_DFL);
        };
    }

    /**
     * `make setup` installs them again inside the container, so a failure here
     * leaves a project that is still complete.
     */
    private function installNodeDependencies(string $projectDir): void
    {
        try {
            $this->runner->run(['npm', 'install'], $projectDir);
        } catch (ProcessFailedException $exception) {
            $this->warnings[] = 'O npm install no host falhou; o `make setup` repete essa etapa dentro do container.';
        }
    }

    /**
     * The destination is later replaced as a whole, so it must not be the
     * directory the user is standing in, one of its parents, or their home.
     * The one exception is the current directory itself, which is installed
     * into by merging (see moveContents) and never replaced.
     */
    private function assertDestinationIsSafe(string $targetPath): void
    {
        $target = Path::makeAbsolute($targetPath, $this->workingDirectory);

        $protected = array_filter([
            $this->isWorkingDirectory($target) ? null : $this->workingDirectory,
            $this->homeDirectory,
            '/',
        ]);

        foreach ($protected as $directory) {
            if (Path::isBasePath($target, Path::canonicalize($directory))) {
                throw new UnsafeDestinationException(
                    "Recusei usar {$targetPath}: ele é (ou contém) o diretório atual, sua home ou a raiz. Escolha uma pasta nova.",
                );
            }
        }
    }

    private function isWorkingDirectory(string $path): bool
    {
        return Path::canonicalize($path) === Path::canonicalize($this->workingDirectory);
    }

    private function isEmptyDirectory(string $path): bool
    {
        return is_dir($path) && count(scandir($path)) === 2;
    }

    /**
     * Renaming the build directory over the current directory would swap its
     * inode and leave the user's shell standing in a deleted folder, and would
     * lose the .git that lives there. So the project is merged in: its files win
     * on conflict, and everything already there that it does not provide stays.
     */
    private function moveContents(string $fromDir, string $toDir): void
    {
        $this->ignoreExistingEntries($fromDir, $toDir);

        foreach (array_diff(scandir($fromDir), ['.', '..']) as $entry) {
            if ($this->filesystem->exists($toDir.'/'.$entry)) {
                $this->warnings[] = "Substituí {$entry}, que já existia na pasta, pela versão do boilerplate.";
                $this->filesystem->remove($toDir.'/'.$entry);
            }

            $this->filesystem->rename($fromDir.'/'.$entry, $toDir.'/'.$entry);
        }
    }

    /**
     * What was already in the folder and is not part of the boilerplate (a
     * tool's directory, say) would otherwise show up as untracked in the new
     * project's git status. The .git itself is never listed.
     */
    private function ignoreExistingEntries(string $projectDir, string $existingDir): void
    {
        $foreign = array_diff(scandir($existingDir), ['.', '..', '.git'], scandir($projectDir));

        if ($foreign === []) {
            return;
        }

        $gitignore = $projectDir.'/.gitignore';
        $current = is_file($gitignore) ? (string) file_get_contents($gitignore) : '';
        $separator = $current === '' || str_ends_with($current, "\n") ? '' : "\n";

        $this->filesystem->dumpFile(
            $gitignore,
            $current.$separator.implode("\n", array_map(fn (string $entry) => '/'.$entry, $foreign))."\n",
        );
    }

    /**
     * The old project is moved aside, not deleted, until the new one is in
     * place. A failure leaves the old one where it was, and files the old one
     * owns that this user cannot delete (a Docker run as root leaves some)
     * cannot break the install after the fact.
     */
    private function moveIntoPlace(string $tmpDir, string $targetPath, bool $force): void
    {
        if ($this->isWorkingDirectory($targetPath)) {
            $this->moveContents($tmpDir, $targetPath);

            return;
        }

        $this->filesystem->mkdir(dirname($targetPath));

        $previous = null;

        if ($force && $this->filesystem->exists($targetPath)) {
            $previous = dirname($targetPath).'/.'.basename($targetPath).'-old-'.uniqid();
            $this->filesystem->rename($targetPath, $previous);
        }

        try {
            $this->filesystem->rename($tmpDir, $targetPath, overwrite: true);
        } catch (\Throwable $exception) {
            if ($previous !== null) {
                $this->filesystem->rename($previous, $targetPath);
            }

            throw $exception;
        }

        if ($previous !== null) {
            $this->discardPrevious($previous);
        }
    }

    private function discardPrevious(string $previous): void
    {
        try {
            $this->filesystem->remove($previous);
        } catch (\Throwable) {
            $this->warnings[] = "Não consegui apagar o projeto antigo, que ficou em {$previous} (provavelmente arquivos de root criados pelo Docker). O novo projeto está pronto; apague essa pasta com sudo.";
        }
    }
}
