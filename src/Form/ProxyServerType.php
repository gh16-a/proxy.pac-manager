<?php

namespace App\Form;

use App\Entity\ProxyServer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ProxyServerType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Название'])
            ->add('host', TextType::class, ['label' => 'Хост'])
            ->add('port', IntegerType::class, ['label' => 'Порт'])
            ->add('comment', TextType::class, ['label' => 'Комментарий', 'required' => false])
            ->add('rules', CollectionType::class, [
                'entry_type' => PacRuleType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,   // чтобы вызывались addRule/removeRule
                'prototype' => true,
                'label' => 'Домены',
            ])
            ->add('scheme', ChoiceType::class, [
                'label' => 'Тип прокси',
                'choices' => [
                    'HTTP (PROXY)' => 'PROXY',
                    'HTTPS' => 'HTTPS',
                    'SOCKS4' => 'SOCKS',
                    'SOCKS5' => 'SOCKS5',
                ],
                'attr' => ['class' => 'form-select'],
                'empty_data' => 'PROXY',
                'constraints' => [new Assert\Choice(['PROXY', 'HTTPS', 'SOCKS', 'SOCKS5'])],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ProxyServer::class]);
    }
}
