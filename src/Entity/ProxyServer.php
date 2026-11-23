<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class ProxyServer
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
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

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = $name; return $this; }
    public function getHost(): string { return $this->host; }
    public function setHost(string $host): static { $this->host = trim($host); return $this; }
    public function getPort(): int { return $this->port; }
    public function setPort(int $port): static { $this->port = $port; return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): static { $this->active = $active; return $this; }
    public function getComment(): ?string { return $this->comment; }
    public function setComment(?string $comment): static { $this->comment = $comment; return $this; }

    public function getProxyString(): string
    {
        return sprintf('PROXY %s:%d', $this->host, $this->port);
    }
}
