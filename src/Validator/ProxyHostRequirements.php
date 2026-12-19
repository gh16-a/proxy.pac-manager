<?php

declare(strict_types=1);

namespace App\Validator;

use Attribute;
use Symfony\Component\Validator\Constraints as Assert;

#[Attribute]
class ProxyHostRequirements extends Assert\Compound
{
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\NotBlank(message: 'form.proxy.host.required'),
            new Assert\Length(max: 255),
            new Assert\AtLeastOneOf([
                new Assert\Ip(version: 'all'),
                new Assert\Sequentially([
                    new Assert\Hostname(requireTld: false),
                    new Assert\Regex(
                        pattern: '/^\d+(\.\d+)*$/',
                        match: false,
                        message: 'form.proxy.host.invalid',
                    ),
                ]),
            ], message: 'form.proxy.host.invalid'),
        ];
    }
}
