<?php

namespace Boilerplate\Installer\Console;

use Boilerplate\Installer\DestinationExistsException;
use Boilerplate\Installer\GitHubTarball;
use Boilerplate\Installer\GuzzleHttpDownloader;
use Boilerplate\Installer\InvalidProjectNameException;
use Boilerplate\Installer\Installer;
use Boilerplate\Installer\MissingRequirementsException;
use Boilerplate\Installer\ProcessFailedException;
use Boilerplate\Installer\ProjectName;
use Boilerplate\Installer\RepositoryAccessException;
use Boilerplate\Installer\SymfonyProcessRunner;
use Boilerplate\Installer\Version;
use Boilerplate\Installer\UnsafeDestinationException;
use GuzzleHttp\Client;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Path;

use function Laravel\Prompts\multiselect;

class NewCommand extends Command
{
    public function __construct(private ?Installer $installer = null)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('new')
            ->setDescription('Cria um novo projeto a partir do laravel-boilerplate')
            ->addArgument('path', InputArgument::REQUIRED, 'Diretório do novo projeto')
            ->addOption('mvc', null, InputOption::VALUE_NONE, 'Gera o projeto no layout MVC plano do Laravel, sem módulos')
            ->addOption('obs', null, InputOption::VALUE_NONE, 'Inclui o módulo de observabilidade: progresso de jobs ao vivo e a tela /system/jobs')
            ->addOption('ai', null, InputOption::VALUE_NONE, 'Inclui o assistente: Laravel AI SDK com chat na landing page e no app')
            ->addOption('mobile', null, InputOption::VALUE_NONE, 'Inclui o app mobile em Vue (mobile/) e a API de tokens em /api/v1')
            ->addOption('ref', null, InputOption::VALUE_REQUIRED, 'Branch, tag ou commit do boilerplate (padrão: a tag desta versão do instalador)')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Sobrescreve o diretório de destino se já existir');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $targetPath = rtrim((string) $input->getArgument('path'), '/');

        try {
            ProjectName::fromPath($targetPath);
        } catch (InvalidProjectNameException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }


        $features = $this->chooseFeatures($input);

        $installer = $this->installer ?? new Installer(
            downloader: new GitHubTarball(new GuzzleHttpDownloader(new Client())),
            runner: new SymfonyProcessRunner($output),
        );

        $io->title('Criando projeto Laravel Boilerplate');

        try {
            $warnings = $installer->install(
                targetPath: $targetPath,
                ref: (string) ($input->getOption('ref') ?? $this->defaultRef()),
                force: (bool) $input->getOption('force'),
                withMvc: in_array('mvc', $features, true),
                withObs: in_array('obs', $features, true),
                withAi: in_array('ai', $features, true),
                withMobile: in_array('mobile', $features, true),
            );
        } catch (InvalidProjectNameException|MissingRequirementsException|DestinationExistsException|UnsafeDestinationException|RepositoryAccessException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        } catch (ProcessFailedException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        foreach ($warnings as $warning) {
            $io->warning($warning);
        }

        $io->success("Projeto criado em {$targetPath}.");
        $this->printNextSteps($io, $targetPath);

        return Command::SUCCESS;
    }

    /**
     * Which options this run should apply.
     *
     * A flag passed explicitly always wins and skips the prompt, so scripted
     * and CI runs behave exactly as written. The picker only appears when the
     * command was given no options at all and there is a terminal to draw in.
     *
     * @return array<int, string>
     */
    private function chooseFeatures(InputInterface $input): array
    {
        $chosen = array_keys(array_filter([
            'mvc' => (bool) $input->getOption('mvc'),
            'obs' => (bool) $input->getOption('obs'),
            'ai' => (bool) $input->getOption('ai'),
            'mobile' => (bool) $input->getOption('mobile'),
        ]));

        if ($chosen !== [] || ! $input->isInteractive() || ! stream_isatty(STDIN)) {
            return $chosen;
        }

        return multiselect(
            label: 'O que incluir neste projeto?',
            options: [
                'obs' => 'Observabilidade — progresso de jobs ao vivo e a tela /system/jobs',
                'ai' => 'Assistente — Laravel AI SDK, com chat na landing page e no app',
                'mobile' => 'Mobile — app Vue em mobile/ e API de tokens (Sanctum) em /api/v1',
                'mvc' => 'Layout MVC plano — tudo em app/, sem módulos',
            ],
            hint: 'Espaço seleciona, Enter confirma. Nenhuma opção também é válido.',
        );
    }

    /**
     * Each installer release builds the boilerplate of its own time, so an old
     * installer keeps generating the project it was released with. A checkout
     * of the installer has no release to point at and follows main.
     */
    private function defaultRef(): string
    {
        $version = Version::current();

        return Version::isRelease($version) ? $version : 'main';
    }

    private function printNextSteps(SymfonyStyle $io, string $targetPath): void
    {
        $port = $this->readEnv($targetPath.'/.env', 'APP_PORT') ?? '80';
        $url = $port === '80' ? 'http://localhost' : "http://localhost:{$port}";

        $installedHere = Path::makeAbsolute($targetPath, getcwd() ?: '/') === Path::canonicalize(getcwd() ?: '/');

        $io->writeln([
            '',
            'Próximos passos:',
            ...($installedHere ? [] : ['  cd '.escapeshellarg($targetPath)]),
            '  make setup',
            '',
            "Depois do setup o app responde em {$url}.",
            'Entre como admin com admin@boilerplate.com / password (conta de demonstração do seeder, só em desenvolvimento).',
            '',
            'Bom saber:',
            '  - `make test` roda a suíte dentro do container; `php artisan test` no host não tem os serviços.',
            '  - Os testes precisam de public/build: rode `make npm-build` antes da primeira vez.',
            '  - O `npm install` do host pode mostrar avisos de versão; eles não afetam o projeto.',
        ]);
    }

    private function readEnv(string $file, string $key): ?string
    {
        if (! is_file($file)) {
            return null;
        }

        preg_match('/^'.preg_quote($key, '/').'=(\S*)/m', (string) file_get_contents($file), $matches);

        return $matches[1] ?? null;
    }
}
