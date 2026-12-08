<?php

declare(strict_types=1);

namespace App\Tests\Contracts;

use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait as SymfonyTranslatorTrait;

trait TranslatorTrait
{
    final protected function getTranslator(): TranslatorInterface
    {
        return new class implements TranslatorInterface {
            use SymfonyTranslatorTrait;
        };
    }
}
