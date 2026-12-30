<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * What the fields of a form or the columns of a list bring along: scripts to start and stylesheets, each once.
 */
class PropertyAssets
{
    /**
     * @param iterable<Property> $properties
     * @return list<string> `module::function`, for the first time the view is on the page
     */
    public function getInitCallsOnce(iterable $properties): array
    {
        return $this->collect($properties, static fn (Property $property): array => $property->getJsInitCallsOnce());
    }

    /**
     * @param iterable<Property> $properties
     * @return list<string> `module::function`, for each time the view is put on the page
     */
    public function getInitCallsEach(iterable $properties): array
    {
        return $this->collect($properties, static fn (Property $property): array => $property->getJsInitCallsEach());
    }

    /**
     * @param iterable<Property> $properties
     * @return list<string> Addresses
     */
    public function getStylesheets(iterable $properties): array
    {
        return $this->collect($properties, static fn (Property $property): array => $property->getStyleSheetUrls());
    }

    /**
     * @param iterable<Property>                  $properties
     * @param callable(Property): array<mixed> $ask
     * @return list<string>
     */
    protected function collect(iterable $properties, callable $ask): array
    {
        $all = [];

        foreach ($properties as $property) {
            foreach ($ask($property) as $one) {
                if (\is_string($one) && !\in_array($one, $all, true)) {
                    $all[] = $one;
                }
            }
        }

        return $all;
    }
}
