<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Links;

use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * The table that says which records are assigned to which: zones to countries, lists to products.
 */
class AssignmentTable
{
    /**
     * @param string $ownColumn   The column with the id of the record that has the field; '' for a table that is a
     *                            plain list of values and belongs to no record (the active languages)
     * @param string $otherColumn The column with the id (or the key) of what is assigned
     * @param bool   $isOrdered   Whether its column `ordering` keeps the place of each record in what it is assigned to
     */
    public function __construct(
        public readonly string $name,
        public readonly string $ownColumn,
        public readonly string $otherColumn,
        public readonly bool $isOrdered = false,
    ) {
    }

    public static function ofProperty(Property $property): self
    {
        $settings = Settings::of($property);

        return new self($settings->getText('xrefTable'), $settings->getText('fkOwn'), $settings->getText('fkOther'), (bool) $property->getPropertyDefinition('usesOrdering', false));
    }

    public function belongsToRecords(): bool
    {
        return $this->ownColumn !== '';
    }

    /**
     * Whether a row has a number of its own next to the two ids
     */
    public function mayHaveRowId(): bool
    {
        return $this->ownColumn !== 'id' && $this->otherColumn !== 'id';
    }
}
