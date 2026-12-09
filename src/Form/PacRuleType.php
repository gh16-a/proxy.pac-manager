<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<PacRule>
 */
class PacRuleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('pattern', TextType::class, [
                'label' => 'form.rule.pattern',
                'attr' => ['placeholder' => 'form.rule.placeholder.pattern'],
                'empty_data' => '',                       // пустой ввод превращается в '' вместо null
                'constraints' => [new Assert\NotBlank()], // и отклоняется с ошибкой валидации
            ])
            ->add('priority', IntegerType::class, [
                'label' => 'form.rule.priority',
            ]);

        if ($options['add_proxy']) {
            $builder->add('proxy', EntityType::class, [
                'class' => ProxyServer::class,
                'choice_label' => fn(ProxyServer $p) => sprintf('%s (%s)', $p->getName(), $p->getProxyString()),
                'label' => 'dictionary.proxy',
                'placeholder' => 'form.rule.placeholder.select_proxy',
                'constraints' => [new Assert\NotBlank()],
            ]);
        }

        $builder->get('pattern')->addModelTransformer(new CallbackTransformer(
            // Из сущности в форму (string|TypedPattern -> string)
            fn(?string $pattern): string => (string) $pattern,
            // Из формы в сущность (string -> string, но с проверкой)
            fn(?string $value): string => (string) $value,
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PacRule::class,
            'add_proxy' => false,
        ]);
    }
}
