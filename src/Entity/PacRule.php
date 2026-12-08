<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PatternType;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class PacRule
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /**
     * Домен или маска: example.com, *.example.org, 10.*.0.1
     * Без звёздочки — совпадает сам домен и его поддомены.
     */
    #[ORM\Column(length: 255)]
    private string $pattern = '';

    /** Чем меньше число, тем раньше проверяется правило */
    #[ORM\Column]
    private int $priority = 100;

    #[ORM\ManyToOne(targetEntity: ProxyServer::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?ProxyServer $proxy = null;

    #[ORM\Column(type: 'datetime_immutable', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private DateTimeImmutable $updatedAt;

    private ?PatternType $cachedType = null;

    public function __construct()
    {
        $this->touchUpdatedAt();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPattern(): string
    {
        return $this->pattern;
    }

    public function setPattern(string $pattern): static
    {
        $this->pattern = mb_strtolower(trim($pattern), 'UTF-8');
        $this->cachedType = null; // сбрасываем кэш при изменении паттерна

        return $this;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function setPriority(int $priority): static
    {
        $this->priority = $priority;

        return $this;
    }

    public function getProxy(): ?ProxyServer
    {
        return $this->proxy;
    }

    public function setProxy(?ProxyServer $proxy): static
    {
        if ($this->proxy === $proxy) {
            return $this;
        }

        $oldProxy = $this->proxy;
        $this->proxy = $proxy;

        if ($oldProxy?->hasRules($this)) {
            $oldProxy->removeRule($this);
        }

        if ($proxy !== null && !$proxy->hasRules($this)) {
            $proxy->addRule($this);
        }

        return $this;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getType(): PatternType
    {
        if ($this->cachedType !== null) {
            return $this->cachedType;
        }

        return $this->cachedType = match (true) {
            (bool) preg_match(
                '/^(\d{1,3}(?:\.\d{1,3}){3})\/(\d{1,3}(?:\.\d{1,3}){3}|\d{1,2})$/',
                $this->pattern,
                $matches,
            ) => strpos($matches[2], '.') === false ? PatternType::NetCidr : PatternType::NetMask,
            (bool) preg_match('/[*?]/', $this->pattern) => PatternType::Wildcards,
            ($this->pattern[0] ?? '') === '.' => PatternType::DottedDomain,
            (bool) preg_match('/^[\w-]/', $this->pattern) => PatternType::Domain,
            default => PatternType::Unknown,
        };
    }
}
