<?php

declare(strict_types=1);

namespace MyParcelNL\PrestaShop\Tests\Mock;

use ObjectModel;

/**
 * Minimal stand-in for PrestaShop's PrestaShopCollection. Supports only the subset the plugin uses:
 * optional filters on integer fields, plus getResults() and getFirst(). Backed by the same in-memory model
 * registry as new Order($id), so collection results stay consistent with single-model lookups in tests.
 */
abstract class MockPsPrestaShopCollection
{
    /**
     * @var class-string<ObjectModel>
     */
    private $className;

    /**
     * @var null|int[]
     */
    private $ids;

    /**
     * @param  class-string<ObjectModel> $className
     * @param  null|int                  $idLang
     */
    public function __construct(string $className, ?int $idLang = null)
    {
        $this->className = $className;
        $this->ids       = null;
    }

    /**
     * Returns the first result, or false when there is none, as PrestaShop does.
     *
     * @return false|\ObjectModel
     */
    public function getFirst()
    {
        return $this->getResults()[0] ?? false;
    }

    /**
     * Record a filter on an integer field. A second filter narrows the first one. The operator is accepted for
     * signature compatibility: each filter matches the models whose field holds one of the values.
     *
     * @param  string $field
     * @param  string $operator
     * @param  mixed  $value
     *
     * @return $this
     */
    public function where(string $field, string $operator, $value): self
    {
        $values = array_map('intval', (array) $value);

        $matchingIds = MockPsObjectModels::getByClass($this->className)
            ->filter(static function (ObjectModel $model) use ($field, $values) {
                return in_array((int) $model->getAttribute($field), $values, true);
            })
            ->map(static function (ObjectModel $model) {
                return (int) $model->id;
            })
            ->values()
            ->all();

        $this->ids = null === $this->ids ? $matchingIds : array_values(array_intersect($this->ids, $matchingIds));

        return $this;
    }

    /**
     * Return the matching models. With a filter, hydrates each matching id through the same path as
     * new Order($id); without a filter, returns every stored model.
     *
     * @return \ObjectModel[]
     */
    public function getResults(): array
    {
        if (null === $this->ids) {
            return MockPsObjectModels::getByClass($this->className)
                ->values()
                ->all();
        }

        $results = [];

        foreach ($this->ids as $id) {
            $model = new $this->className($id);

            if ($model->id) {
                $results[] = $model;
            }
        }

        return $results;
    }
}
