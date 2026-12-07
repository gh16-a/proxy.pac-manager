<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contracts;

use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;
use Zenstruck\Foundry\Test\Factories;

/**
 * Для создания объектов с помощью фабрик PersistentProxyObjectFactory<T>
 * (без хранения объектов в EntityManager).
 */
trait FactoryTrait
{
    use Factories;

    /**
     * Новый объект с помощью указанной фабрики и атрибутов.
     *
     * @template T of object
     *
     * @param class-string<PersistentProxyObjectFactory<T>> $factoryClass
     * @param array<string, mixed> $attributes
     *
     * @return T
     */
    final protected function newObject(string $factoryClass, array $attributes = []): object
    {
        return $this
            ->newFactory($factoryClass)
            ->create($attributes)
            ->_real();
    }

    /**
     * Экземпляр фабрики для применения.
     *
     * @template T of PersistentProxyObjectFactory<covariant object>
     *
     * @param class-string<T> $factoryClass
     *
     * @return T
     */
    final protected function newFactory(string $factoryClass): PersistentProxyObjectFactory
    {
        /* @var T */
        return $factoryClass::new()
            ->withoutPersisting();
    }
}
