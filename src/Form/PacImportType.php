<?php

declare(strict_types=1);

// src/Form/PacImportType.php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<mixed>
 */
class PacImportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('file', FileType::class, [
            'label' => 'page.import_file.file',
            'constraints' => [
                new Assert\File(maxSize: '512k'),
                new Assert\NotBlank(message: 'page.import_file.select_file'),
            ],
        ]);
    }
}
