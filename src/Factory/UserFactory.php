<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use App\Enum\UserRole;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<User>
 *
 * @method static self new(array<string, mixed> $attributes = [])
 */
final class UserFactory extends PersistentObjectFactory
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {}

    public static function class(): string
    {
        return User::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'password' => '12345',
            'roles' => [],
        ];
    }

    protected function initialize(): static
    {
        return $this->afterInstantiate(function (User $user): void {
            if ($user->getPassword() !== '') {
                $user->setPassword(
                    $this->passwordHasher->hashPassword($user, $user->getPassword()),
                );
            }
        });
    }

    public function asUser(): static
    {
        return $this->with(['roles' => [UserRole::USER]]);
    }

    public function asAdmin(): static
    {
        return $this->with(['roles' => [UserRole::ADMIN]]);
    }
}
