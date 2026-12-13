<?php

declare(strict_types=1);

namespace App\Dto;

use App\ValueObject\TypedPattern;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final readonly class PacRuleImportDto
{
    public TypedPattern $pattern;
    public bool $isDirect;

    private function __construct(
        string $rawPattern,
        #[Assert\Valid]
        public ?ProxyServerImportDto $proxy = null,
        public string $field = '',
    ) {
        $this->pattern = new TypedPattern($rawPattern);
        $this->isDirect = $proxy === null;
    }

    public function getPattern(): string
    {
        return $this->pattern->value;
    }

    public static function createDirect(
        string $rawPattern,
        string $field,
    ): self {
        return new self(rawPattern: $rawPattern, field: $field);
    }

    public static function create(
        string $rawPattern,
        ProxyServerImportDto $proxy,
        string $field,
    ): self {
        return new self(
            rawPattern: $rawPattern,
            proxy: $proxy,
            field: $field,
        );
    }

    public function getHash(): string
    {
        return sha1(json_encode([$this->getPattern(), $this->proxy?->getHash()]));
    }

    public function getPatternError(): ?TranslatableMessage
    {
        return $this->pattern->getPatternTypeError();
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        $error = $this->getPatternError();

        if ($error !== null) {
            $context->buildViolation($error->getMessage())
                ->setTranslationDomain($error->getDomain() ?? 'validators')
                ->atPath('pattern')
                ->addViolation();
        }
    }
}
