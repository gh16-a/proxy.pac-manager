<?php

namespace App\Command;

use App\Service\PacGenerator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:pac:generate', description: 'Записывает сгенерированный proxy.pac в файл')]
class GeneratePacCommand extends Command
{
    public function __construct(private PacGenerator $generator) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addArgument('path', InputArgument::REQUIRED, 'Куда записать, например /var/www/var/proxy.pac');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = (string) $input->getArgument('path');
        file_put_contents($path, $this->generator->generate());
        $output->writeln('Записано: ' . $path);

        return Command::SUCCESS;
    }
}
