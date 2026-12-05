<?php

namespace Boilerplate\Installer;

use Symfony\Component\Filesystem\Path;

final class ProjectName
{
    private function __construct(public readonly string $value) {}

    /**
     * @throws InvalidProjectNameException
     */
    public static function fromPath(string $path): self
    {
        // Resolves "." and ".." so that installing into the current directory is named after it.
        $name = basename(Path::makeAbsolute($path, getcwd() ?: '/'));

        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._ -]*$/', $name)) {
            throw new InvalidProjectNameException(
                "Nome de projeto inválido: \"{$name}\". Use letras, números, espaço, ponto, hífen ou sublinhado, começando por letra ou número.",
            );
        }

        return new self($name);
    }

    /** What Compose accepts as a project name: lowercase letters, digits, hyphen. */
    public function slug(): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($this->value)), '-');
    }

    public function appName(): string
    {
        return ucwords(str_replace(['-', '_'], ' ', $this->value));
    }
}
