<?php

declare(strict_types=1);

namespace Arcano\Schema\Generator;

use Arcano\Schema\Definition\Entity;
use Arcano\Schema\GeneratorInterface;
use Arcano\Schema\Registry;
use Arcano\Database\Schema\AbstractColumn;

/**
 * Must be run after RenderTable.
 */
final class GenerateTypecast implements GeneratorInterface
{
    public function run(Registry $registry): Registry
    {
        foreach ($registry as $entity) {
            $this->compute($registry, $entity);
        }

        return $registry;
    }

    /**
     * Automatically clarify column types based on table column types.
     *
     */
    protected function compute(Registry $registry, Entity $entity): void
    {
        if (!$registry->hasTable($entity)) {
            return;
        }

        $table = $registry->getTableSchema($entity);

        foreach ($entity->getFields() as $field) {
            if ($field->hasTypecast() || !$table->hasColumn($field->getColumn())) {
                continue;
            }

            $column = $table->column($field->getColumn());

            $field->setTypecast($this->typecast($column));
        }
    }

    /**
     *
     * @return callable-array|string|null
     */
    private function typecast(AbstractColumn $column)
    {
        switch ($column->getType()) {
            case AbstractColumn::BOOL:
                return 'bool';
            case AbstractColumn::INT:
                return 'int';
            case AbstractColumn::FLOAT:
                return 'float';
        }

        // Calendar values keep their own rules: Typecast writes them as the day or the
        // time of day they show, while instants (datetime, timestamp) are converted.
        $abstract = $column->getAbstractType();
        if ($abstract === 'date' || $abstract === 'time') {
            return $abstract;
        }
        if ($abstract === 'datetime' || $abstract === 'timestamp') {
            return 'datetime';
        }

        if ($column->getType() === AbstractColumn::STRING) {
            return 'string';
        }

        return null;
    }
}
