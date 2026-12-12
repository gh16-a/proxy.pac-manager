<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\SchemeType;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class ProxyServer
{
    #[ORM\Id, ORM\GeneratedValue(strategy: 'SEQUENCE'), ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $name = '';

    /** IP или DNS-имя прокси */
    #[ORM\Column(length: 255)]
    private string $host = '';

    #[ORM\Column]
    private int $port = 3128;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $comment = null;

    #[ORM\Column(length: 16, enumType: SchemeType::class)]
    private SchemeType $scheme = SchemeType::Proxy;

    /**
     * @var Collection<int, PacRule>
     */
    #[ORM\OneToMany(targetEntity: PacRule::class, mappedBy: 'proxy', cascade: ['persist'])]
    #[ORM\OrderBy(['priority' => SortDirection::Ascending])]
    private Collection $rules;

    #[ORM\Column(type: 'datetime_immutable', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->rules = new ArrayCollection();
        $this->touchUpdatedAt();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function setHost(string $host): static
    {
        $this->host = trim($host);

        return $this;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    public function setPort(int $port): static
    {
        $this->port = $port;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;

        return $this;
    }

    public function getProxyString(): string
    {
        return sprintf('%s %s:%d', $this->scheme->value, $this->host, $this->port);
    }

    public function getScheme(): SchemeType
    {
        return $this->scheme;
    }

    public function setScheme(SchemeType $scheme): self
    {
        $this->scheme = $scheme;

        return $this;
    }

    /** @return Collection<int, PacRule> */
    public function getRules(): Collection
    {
        return $this->rules;
    }

    public function addRule(PacRule $rule): static
    {
        if (!$this->hasRules($rule)) {
            $this->rules->add($rule);
            $rule->setProxy($this);
        }

        return $this;
    }

    public function hasRules(PacRule $rule): bool
    {
        return $this->rules->contains($rule);
    }

    public function removeRule(PacRule $rule): static
    {
        if ($this->rules->removeElement($rule)) {
            if ($rule->getProxy() === $this) {
                $rule->setProxy(null);
            }
        }

        return $this;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
