<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PatternType;
use App\Repository\PacRuleRepository;
use App\ValueObject\TypedPattern;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: PacRuleRepository::class)]
#[ORM\HasLifecycleCallbacks]
class PacRule
{
    #[ORM\Id, ORM\GeneratedValue(strategy: 'SEQUENCE'), ORM\Column]
    private ?int $id = null;

    /**
     * Домен или маска: example.com, *.example.org, 10.*.0.1
     * Без звёздочки — совпадает сам домен и его поддомены.
     */
    #[ORM\Embedded(class: TypedPattern::class, columnPrefix: false)]
    private TypedPattern $pattern;

    /** Чем меньше число, тем раньше проверяется правило */
    #[ORM\Column]
    private int $priority = 100;

    #[ORM\ManyToOne(targetEntity: ProxyServer::class, inversedBy: 'rules')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?ProxyServer $proxy = null;

    #[ORM\Column(type: 'datetime_immutable', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->pattern = new TypedPattern('');
        $this->touchUpdatedAt();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPattern(): string
    {
        return $this->pattern->getValue();
    }

    public function setPattern(string $pattern): static
    {
        $normalized = mb_strtolower(trim($pattern), 'UTF-8');

        if ($this->pattern->getValue() !== $normalized) {
            $this->touchUpdatedAt();
            $this->pattern = new TypedPattern($normalized);
        }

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

    public function getTarget(): ?string
    {
        return $this->proxy?->getProxyString() ?? 'DIRECT';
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

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getPatternType(): PatternType
    {
        return $this->pattern->getType();
    }

    #[Assert\Callback]
    public function validatePattern(ExecutionContextInterface $context): void
    {
        if ($this->getPattern() === '') {
            $context->buildViolation('This value should not be blank.')
                ->atPath('pattern')
                ->addViolation();

            return;
        }

        if ($this->getPatternType() === PatternType::Unknown) {
            $context->buildViolation('form.rule.pattern.invalid')
                ->atPath('pattern')
                ->addViolation();
        }
    }
}
