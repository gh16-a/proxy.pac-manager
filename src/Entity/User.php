<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\UserRole;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id, ORM\GeneratedValue(strategy: 'SEQUENCE'), ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private string $email = '';

    #[ORM\Column]
    private string $password = '';

    /**
     * @var list<string>
     */
    #[ORM\Column(type: 'json')]
    private array $roles = [UserRole::USER->value];

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = UserRole::USER->value;

        return array_values(array_unique($roles));
    }

    /**
     * @param list<UserRole|string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = array_values(array_unique(array_map(
            static fn(UserRole|string $r) => $r instanceof UserRole ? $r->value : UserRole::from($r)->value,
            $roles,
        )));

        return $this;
    }

    public function addRole(UserRole|string $role): static
    {
        $enumRole = $role instanceof UserRole ? $role : UserRole::from($role);

        if (!$this->hasRole($enumRole)) {
            $this->roles[] = $enumRole->value;
        }

        return $this;
    }

    public function removeRole(UserRole|string $role): static
    {
        $strRole = $role instanceof UserRole ? $role->value : UserRole::from($role)->value;
        $this->roles = array_values(array_filter(
            $this->getRoles(),
            static fn(string $r): bool => $r !== $strRole,
        ));

        return $this;
    }

    public function hasRole(UserRole $role): bool
    {
        return in_array($role->value, $this->getRoles(), true);
    }

    public function eraseCredentials(): void {}

    public function getUserIdentifier(): string
    {
        return $this->email;
    }
}
