<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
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
                'constraints' => [new Assert\Range(min: 0, max: 100000)],
            ]);

        if ($options['add_proxy']) {
            $builder->add('proxy', EntityType::class, [
                'class' => ProxyServer::class,
                'choice_label' => fn(ProxyServer $p) => sprintf('%s (%s)', $p->getName(), $p->getProxyString()),
                'label' => 'dictionary.proxy',
                'placeholder' => 'form.rule.placeholder.proxy_direct',
                'required' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PacRule::class,
            'add_proxy' => false,
        ]);
    }
}
