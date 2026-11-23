<?php

namespace App\Form;

use App\Entity\PacRule;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class PacRuleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('pattern', TextType::class, [
                'label' => 'Домен / шаблон',
                'attr' => ['placeholder' => 'например, *.example.com'],
                'empty_data' => '',                       // пустой ввод превращается в '' вместо null
                'constraints' => [new Assert\NotBlank()], // и отклоняется с ошибкой валидации
            ])
            ->add('priority', IntegerType::class, [
                'label' => 'Приоритет',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PacRule::class]);
    }
}
