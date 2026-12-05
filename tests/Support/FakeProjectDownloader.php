<?php

namespace Boilerplate\Installer\Tests\Support;

use Boilerplate\Installer\ProjectDownloader;

class FakeProjectDownloader implements ProjectDownloader
{
    public ?string $requestedRepo = null;

    public ?string $requestedRef = null;

    public function download(string $repo, string $ref, string $destinationDir): void
    {
        $this->requestedRepo = $repo;
        $this->requestedRef = $ref;

        mkdir($destinationDir, recursive: true);
        file_put_contents($destinationDir.'/composer.json', '{"name": "boilerplate/boilerplate"}');
        file_put_contents($destinationDir.'/.env.example', "APP_NAME=Boilerplate\nAPP_KEY=\n");
        file_put_contents($destinationDir.'/README.md', '# Boilerplate');
        file_put_contents($destinationDir.'/.gitignore', "/vendor\n/node_modules");

        mkdir($destinationDir.'/scripts/mvc-docs', recursive: true);
        mkdir($destinationDir.'/tests/Feature', recursive: true);
        foreach (['strip-repo-docs.php', 'remove-feature.php', 'to-mvc.php', 'mvc-docs/readme.md'] as $file) {
            file_put_contents($destinationDir.'/scripts/'.$file, 'x');
        }
        foreach (['ToMvcTest', 'RemoveFeatureTest', 'StripRepoDocsTest', 'KeepMeTest'] as $test) {
            file_put_contents($destinationDir."/tests/Feature/{$test}.php", '<?php');
        }
        file_put_contents($destinationDir.'/Makefile', "test: ## Run\n\tdocker compose exec app php artisan test\n\nmvc-verify: ## Flatten\n\t@rm -rf /tmp/x\n\t@docker run y\n\ndev: ## Start\n\tdocker compose up -d\n");
    }
}
