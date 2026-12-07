<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\User;
use App\Factory\UserFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Zenstruck\Foundry\Story;

final class UsersStory extends Story
{
    public const ADMIN = 'admin';
    public const USERS_POOL = 'users';

    public function __construct(
        #[Autowire(env: 'ADMIN_EMAIL')]
        private readonly string $adminEmail = 'admin@example.com',
        #[Autowire(env: 'ADMIN_PASSWORD')]
        private readonly string $adminPassword = 'admin123',
    ) {}

    public function build(): void
    {
        // 1. Создаём администратора с учётными данными из .env.local (или значениями по умолчанию)
        $this->addState(
            self::ADMIN,
            UserFactory::new([
                'email' => $this->adminEmail,
                'password' => $this->adminPassword,
            ])->asAdmin()->create(),
        );

        // 2. Создаём 5 обычных тестовых пользователей со случайными email через Faker
        $this->addToPool(self::USERS_POOL, UserFactory::createMany(5));
    }

    public static function getAdmin(): User
    {
        /** @var User $user */
        $user = self::get(self::ADMIN);

        return $user;
    }

    public static function getRandomUser(): User
    {
        /** @var User $user */
        $user = self::getRandom(self::USERS_POOL);

        return $user;
    }
}
