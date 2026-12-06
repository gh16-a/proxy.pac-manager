<?php

namespace App\Tests\Unit\Contracts;


use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;


/**
 * Для создания объектов с помощью фабрик PersistentProxyObjectFactory<T>
 * (без хранения объектов в EntityManager)
 */
trait FactoryTrait
{
    use Factories;

    /**
     * Новый объект с помощью указанной фабрики и атрибутов
     * @template T of object
     * @param class-string<PersistentProxyObjectFactory<T>> $factoryClass
     * @return T
     */
    final protected function newObject(string $factoryClass, array $attributes = []): object
    {
        return $this
            ->newFactory($factoryClass)
            ->create($attributes);
    }

    /**
     * Экземпляр фабрики для применения
     * @template T of object
     * @param class-string<PersistentProxyObjectFactory<T>> $factoryClass
     * @return PersistentProxyObjectFactory<T>
     */
    final protected function newFactory(string $factoryClass): object
    {
        return $factoryClass::new()
            ->withoutPersisting();
    }
}
