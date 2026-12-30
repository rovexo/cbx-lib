<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Definitions;

use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * Reads what a field's definition says, as the kind of value the reader needs. A definition is written by hand, in the
 * component or by a store: a setting that is missing or of another kind counts as not set.
 */
class Settings
{
    protected function __construct(protected Property $property)
    {
    }

    public static function of(Property $property): self
    {
        return new self($property);
    }

    public function getText(string $name): string
    {
        $value = $this->property->getPropertyDefinition($name);

        return (is_scalar($value) || $value instanceof \Stringable) ? (string) $value : '';
    }

    /**
     * @return array<array-key, string> The texts of a list; a single text is a list of one
     */
    public function getTexts(string $name): array
    {
        $texts = [];
        foreach ((array) $this->property->getPropertyDefinition($name) as $key => $value) {
            if (is_scalar($value) || $value instanceof \Stringable) {
                $texts[$key] = (string) $value;
            }
        }

        return $texts;
    }

    /**
     * @param string $oldName The name this type's choices had before they were called `choices`
     *
     * @return array<array-key, string> Value => label
     */
    public function getChoices(string $oldName = ''): array
    {
        $choices = $this->getTexts('choices');

        return ($choices === [] && $oldName !== '') ? $this->getTexts($oldName) : $choices;
    }
}
