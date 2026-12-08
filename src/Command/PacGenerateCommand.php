<?php

// src/Command/PacGenerateCommand.php

declare(strict_types=1);

namespace App\Command;

use App\Contracts\PacGeneratorInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(
    name: 'app:pac:generate',
    description: 'Генерирует proxy.pac из текущих правил: вывод в stdout или запись в файл',
)]
final class PacGenerateCommand extends Command
{
    public function __construct(
        private readonly PacGeneratorInterface $generator,
        private readonly TranslatorInterface $translator,
        private readonly LocaleSwitcher $localeSwitcher,
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
        #[Autowire(param: 'app.pac.filename')]
        private readonly string $pacFilename,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('path', InputArgument::OPTIONAL, 'Output file path; same as --output (lower priority)')
            ->addOption(
                'output',
                null,
                InputOption::VALUE_REQUIRED,
                'Output file path (defaults to var/pac/<PAC_FILENAME>)',
                $this->projectDir . '/var/pac/' . $this->pacFilename,
            )
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print output to stdout only without writing to a file')
            ->addOption('locale', null, InputOption::VALUE_REQUIRED, 'Locale (ru|en)', $this->translator->getLocale())
            ->addOption('about', null, InputOption::VALUE_NONE, 'Display product version and exit');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->localeSwitcher->setLocale($input->getOption('locale'));

        if ($input->getOption('about')) {
            $output->writeln('PAC Manager v' . ($this->generator->getVersion() ?: 'unknown'));

            return Command::SUCCESS;
        }

        $content = $this->generator->generate();

        if ($input->getOption('dry-run')) {
            $output->write($content);

            return Command::SUCCESS;
        }

        $target = $input->getArgument('path') ?: $input->getOption('output');

        $dir = dirname($target);

        if (!is_dir($dir) && !@mkdir($dir, 0o775, true)) {
            $output->writeln('<error>' . $this->translator->trans('command.pac_generate.mkdir_failed', ['dir' => $dir]) . '</error>');

            return Command::FAILURE;
        }

        if (file_put_contents($target, $content) === false) {
            $output->writeln('<error>' . $this->translator->trans('command.pac_generate.write_failed', ['path' => $target]) . '</error>');

            return Command::FAILURE;
        }

        $output->writeln('<info>' . $this->translator->trans('command.pac_generate.generated', [
            'file' => basename($target),
            'path' => $target,
            'size' => strlen($content),
        ]) . '</info>');

        return Command::SUCCESS;
    }
}
