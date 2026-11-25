<?php
// src/Command/PacGenerateCommand.php

declare(strict_types=1);

namespace App\Command;

use App\Service\PacGenerator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:pac:generate',
    description: 'Генерирует proxy.pac из текущих правил: вывод в stdout или запись в файл'
)]
final class PacGenerateCommand extends Command
{
    public function __construct(private PacGenerator $generator)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            // путь теперь необязателен: без него — вывод в stdout
            ->addArgument('path', InputArgument::OPTIONAL, 'Путь для записи файла')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Путь к файлу вывода (альтернатива аргументу)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Только показать в stdout, ничего не записывать')
            ->addOption('about', null, InputOption::VALUE_NONE, 'Показать версию продукта и выйти');;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('about')) {
            $output->writeln('PAC Manager v' . $this->generator->getVersion() ?? 'unknown');
            return Command::SUCCESS;
        }
    
        $content = $this->generator->generate();

        // dry-run или путь не указан — просто печатаем
        if ($input->getOption('dry-run') || (!$input->getArgument('path') && !$input->getOption('output'))) {
            $output->write($content);

            return Command::SUCCESS;
        }

        $target = $input->getOption('output') ?: (string) $input->getArgument('path');

        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            $output->writeln('<error>Не удалось создать каталог: ' . $dir . '</error>');

            return Command::FAILURE;
        }

        if (file_put_contents($target, $content) === false) {
            $output->writeln('<error>Не удалось записать файл: ' . $target . '</error>');

            return Command::FAILURE;
        }

        $output->writeln('<info>proxy.pac сгенерирован: ' . $target . ' (' . strlen($content) . ' байт)</info>');

        return Command::SUCCESS;
    }
}
