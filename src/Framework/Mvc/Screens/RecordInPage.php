<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use Rovexo\CbxCore\Framework\Properties\Property;
use stdClass;

/**
 * The copy of a record that a form writes into its page (`data-record`) for its scripts.
 */
class RecordInPage
{
    /**
     * Each field takes out of the copy what must not be in a page (`KenedoProperty::redactRecordForClient()`), and has
     * an entry in it, also one without a value: the script goes through the copy's names to show and hide fields.
     *
     * @param mixed           $record     Nothing where the form has none yet
     * @param array<Property> $properties The form's fields
     */
    public function make(mixed $record, array $properties): object
    {
        $copy = \is_object($record) ? clone $record : new stdClass();

        foreach ($properties as $property) {
            $property->redactRecordForClient($copy);
            $copy->{$property->propertyName} ??= '';
        }

        return $copy;
    }
}
