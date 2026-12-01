<?php

namespace Boilerplate\Installer\Tests\Support;

use Boilerplate\Installer\ProjectDownloader;
use Symfony\Component\Process\Process;

/** Extracts a ref of a local checkout, so the real boilerplate can be installed without the network. */
class GitArchiveDownloader implements ProjectDownloader
{
    public function __construct(private string $checkout) {}

    public function download(string $repo, string $ref, string $destinationDir): void
    {
        mkdir($destinationDir, recursive: true);

        $process = Process::fromShellCommandline(
            'git -c safe.directory=* -C "$SOURCE" archive --format=tar "$REF" | tar -x -C "$TARGET"',
            env: ['SOURCE' => $this->checkout, 'REF' => $ref, 'TARGET' => $destinationDir],
            timeout: 120,
        );
        $process->mustRun();
    }
}
