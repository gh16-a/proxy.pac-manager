<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ProxyServer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<ProxyServer>
 */
class ProxyServerType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'form.proxy.name',
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank(message: 'form.proxy.name.required')],
            ])
            ->add('host', TextType::class, [
                'label' => 'form.proxy.host',
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank(message: 'form.proxy.host.required')],
            ])
            ->add('port', IntegerType::class, [
                'label' => 'form.proxy.port',
                'empty_data' => '',
                'constraints' => [
                    new Assert\Range(min: 1, max: 65535, notInRangeMessage: 'form.proxy.port.invalid'),
                ],
            ])
            ->add('comment', TextType::class, [
                'label' => 'form.proxy.comment',
                'required' => false,
                'constraints' => [
                    new Assert\Length(max: 255, maxMessage: 'form.proxy.comment.too_long'),
                ],
            ])
            ->add('rules', CollectionType::class, [
                'entry_type' => PacRuleType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,   // чтобы вызывались addRule/removeRule
                'prototype' => true,
                'label' => false,
                'entry_options' => [
                    'label' => false,
                ],
            ])
            ->add('scheme', ChoiceType::class, [
                'label' => 'form.proxy.scheme',
                'choice_translation_domain' => false,
                'choices' => [
                    'HTTP (PROXY)' => 'PROXY',
                    'HTTPS' => 'HTTPS',
                    'SOCKS4' => 'SOCKS',
                    'SOCKS5' => 'SOCKS5',
                ],
                'attr' => ['class' => 'form-select'],
                'empty_data' => 'PROXY',
                'constraints' => [new Assert\Choice(choices : ['PROXY', 'HTTPS', 'SOCKS', 'SOCKS5'])],
            ]);

        if ($options['add_active']) {
            $builder->add('active', CheckboxType::class, ['label' => 'form.proxy.active', 'required' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProxyServer::class,
            'add_active' => false,
        ]);
    }
}
