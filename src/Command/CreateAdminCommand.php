<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Enum\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Создаёт пользователя с ROLE_ADMIN или обновляет пароль существующего',
)]
class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly TranslatorInterface $translator,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Admin email')
            ->addArgument('password', InputArgument::REQUIRED, 'Password')
            ->addOption('locale', null, InputOption::VALUE_REQUIRED, 'ru|en', $this->translator->getLocale())
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Force update if email already exists');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->localeSwitcher->setLocale($input->getOption('locale'));

        $email = (string) $input->getArgument('email');
        $password = (string) $input->getArgument('password');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $output->writeln('<error>' . $this->translator->trans('command.create_admin.invalid_email', ['email' => $email]) . '</error>');

            return Command::FAILURE;
        }

        if (mb_strlen($password) < 6) {
            $output->writeln('<error>' . $this->translator->trans('command.create_admin.short_password') . '</error>');

            return Command::FAILURE;
        }

        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);

        if ($user) {
            if (!$input->getOption('force')) {
                $output->writeln('<error>' . $this->translator->trans('command.create_admin.use_force_option') . '</error>');

                return Command::FAILURE;
            }

            $user->setPassword($this->hasher->hashPassword($user, $password));
            $user
                ->setPassword($this->hasher->hashPassword($user, $password))
                ->addRole(UserRole::ADMIN);
            $this->em->flush();
            $output->writeln($this->translator->trans('command.create_admin.password_updated', ['email' => $email]));

            return Command::SUCCESS;
        }

        $user = new User();
        $user->setEmail($email)
            ->addRole(UserRole::ADMIN)
            ->setPassword($this->hasher->hashPassword($user, $password));

        $this->em->persist($user);
        $this->em->flush();

        $output->writeln($this->translator->trans('command.create_admin.created', ['email' => $email]));

        return Command::SUCCESS;
    }
}
