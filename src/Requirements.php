<?php

namespace Boilerplate\Installer;

use Symfony\Component\Process\ExecutableFinder;

class Requirements
{
    public const MINIMUM_PHP = '8.5.0';

    /**
     * @param  (callable(string): bool)|null  $hasExecutable
     */
    public function __construct(
        private string $phpVersion = PHP_VERSION,
        private $hasExecutable = null,
    ) {
        $this->hasExecutable ??= static fn (string $name): bool => (new ExecutableFinder())->find($name) !== null;
    }

    /**
     * Checked before anything is downloaded, so a missing tool costs nothing.
     *
     * @throws MissingRequirementsException
     */
    public function assertMet(): void
    {
        $missing = [];

        if (version_compare($this->phpVersion, self::MINIMUM_PHP, '<')) {
            $missing[] = 'PHP '.self::MINIMUM_PHP." ou superior (esta máquina tem {$this->phpVersion})";
        }

        foreach (['composer', 'npm'] as $executable) {
            if (! ($this->hasExecutable)($executable)) {
                $missing[] = "{$executable} no PATH";
            }
        }

        if ($missing === []) {
            return;
        }

        throw new MissingRequirementsException(
            "Faltam requisitos para criar o projeto:\n - ".implode("\n - ", $missing),
        );
    }
}
