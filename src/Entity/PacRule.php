<?php

namespace App\Entity;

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
    private \DateTimeImmutable $updatedAt;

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
        $this->pattern = trim($pattern);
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
    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
