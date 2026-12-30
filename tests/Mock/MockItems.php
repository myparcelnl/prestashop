<?php

declare(strict_types=1);

namespace MyParcelNL\PrestaShop\Tests\Mock;

use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\PrestaShop\Tests\Bootstrap\Contract\StaticMockInterface;
use MyParcelNL\Sdk\Support\Str;
use WeakMap;

abstract class MockItems implements StaticMockInterface
{
    /**
     * @var Collection<Collection>
     */
    private static $items;

    /**
     * Ids of the objects that cannot hold an id themselves, because their class does not declare the property.
     *
     * @var null|\WeakMap<object, int>
     */
    private static ?WeakMap $ids = null;

    /**
     * @param  object $object
     *
     * @return bool
     */
    public static function add(object $object): bool
    {
        $byClass = self::getByClass(get_class($object));

        $id      = self::getId($object);

        if (null !== $id && $byClass->has($id)) {
            return false;
        }

        self::setId($object, self::getOrCreateId($object));

        static::update($object);

        return true;
    }

    /**
     * @param  object $entity
     *
     * @return void
     */
    public static function addOrUpdate(object $entity): void
    {
        static::add($entity) || static::update($entity);
    }

    /**
     * @return Collection<Collection>
     */
    public static function all(): Collection
    {
        if (! isset(static::$items)) {
            static::reset();
        }

        return static::$items;
    }

    /**
     * @param  int $id
     *
     * @return void
     */
    public static function delete(int $id): void
    {
        static::all()
            ->forget($id);
    }

    /**
     * @param  string $class
     * @param  int    $id
     *
     * @return null|object
     */
    public static function get(string $class, int $id): ?object
    {
        return static::getByClass($class)
            ->first(function (object $item) use ($id) {
                return self::getId($item) === $id;
            });
    }

    /**
     * @param  class-string $class
     *
     * @return \MyParcelNL\Pdk\Base\Support\Collection
     */
    public static function getByClass(string $class): Collection
    {
        return static::all()
            ->get(Str::lower($class), new Collection());
    }

    /**
     * Get the id of a stored object, also when its class does not declare an id.
     */
    public static function getId(object $object): ?int
    {
        return $object->id ?? self::$ids[$object] ?? null;
    }

    public static function reset(): void
    {
        static::$items = new Collection();
        self::$ids     = null;
    }

    /**
     * @param  object $entity
     *
     * @return bool
     */
    public static function update(object $entity): bool
    {
        $class = Str::lower(get_class($entity));
        $all   = static::all();

        if (! $all->has($class)) {
            $all->put($class, new Collection());
        }

        $all->get($class)
            ->put(self::getOrCreateId($entity), $entity);

        return true;
    }

    /**
     * @param  object $object
     *
     * @return int
     */
    protected static function getOrCreateId(object $object): int
    {
        return self::getId($object) ?? self::getByClass(get_class($object))->count() + 1;
    }

    private static function setId(object $object, int $id): void
    {
        if (property_exists($object, 'id') || method_exists($object, '__set')) {
            $object->id = $id;

            return;
        }

        self::$ids          ??= new WeakMap();
        self::$ids[$object] = $id;
    }
}
