<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Transfer;

use Rovexo\CbxCore\Framework\Compat\NewNames;
use Rovexo\CbxCore\Framework\Compat\OldNames;

/**
 * The class names in one product's part of a transfer package, in one form.
 *
 * A package names models: each node of the record tree (`modelName`), each reference of a node and of the
 * list of outward references (`model`), and the keys of `ownedIds`. Since format version 2 these are the
 * classes under the namespace (`Rovexo\CbxCore\Catalog\Models\ProductsModel`). Packages of format version 1,
 * and the sample data that ships with the component, have the names from before the namespaces
 * (`ConfigboxModelProducts`).
 *
 * - inNewNames(): what every reader of a package works on. Whatever the package was written with, the names
 *   are today's afterwards, so the import, the validation, the working copy of the builder and the sample
 *   data compare one form. Doing it twice changes nothing.
 * - inOldNames(): the same content with the names as format version 1 had them. For the one thing that is
 *   compared with what an older version kept: the fingerprint of a product and the record hashes of a
 *   builder working copy are hashes over a package's content, kept in the database. Made over today's names
 *   they would differ for every working copy that was open during the update, and each would say "the
 *   product was changed meanwhile". No file is written in this form.
 *
 * Nothing else of a package is touched, and the order of everything stays (the hashes depend on it).
 */
class PackageClassNames
{
    /** The package format from which a package names models by their classes under the namespace */
    public const FORMAT_WITH_NEW_NAMES = 2;

    /**
     * @param array<array-key, mixed> $package One product's part of a package (`products/<id>.json`)
     * @return array<array-key, mixed>
     */
    public function inNewNames(array $package): array
    {
        return $this->convert($package, true);
    }

    /**
     * @param array<array-key, mixed> $package One product's part of a package
     * @return array<array-key, mixed>
     */
    public function inOldNames(array $package): array
    {
        return $this->convert($package, false);
    }

    /**
     * @param array<array-key, mixed> $node A node of the record tree: `modelName`, `record`, `references`,
     *                                      `childRecords`, `propertyChildEntries`
     * @return array<array-key, mixed>
     */
    public function nodeInNewNames(array $node): array
    {
        return $this->convertNode($node, true);
    }

    /**
     * @param array<array-key, mixed> $package
     * @return array<array-key, mixed>
     */
    protected function convert(array $package, bool $toNew): array
    {
        if (isset($package['tree']) && \is_array($package['tree'])) {
            $package['tree'] = $this->convertNode($package['tree'], $toNew);
        }

        if (isset($package['ownedIds']) && \is_array($package['ownedIds'])) {
            $package['ownedIds'] = $this->convertKeys($package['ownedIds'], $toNew);
        }

        if (isset($package['externalReferences']) && \is_array($package['externalReferences'])) {
            $package['externalReferences'] = $this->convertReferences($package['externalReferences'], $toNew);
        }

        return $package;
    }

    /**
     * @param array<array-key, mixed> $node
     * @return array<array-key, mixed>
     */
    protected function convertNode(array $node, bool $toNew): array
    {
        if (isset($node['modelName']) && \is_string($node['modelName'])) {
            $node['modelName'] = $this->convertName($node['modelName'], $toNew);
        }

        if (isset($node['references']) && \is_array($node['references'])) {
            $node['references'] = $this->convertReferences($node['references'], $toNew);
        }

        if (isset($node['childRecords']) && \is_array($node['childRecords'])) {
            foreach ($node['childRecords'] as $index => $child) {
                if (\is_array($child)) {
                    $node['childRecords'][$index] = $this->convertNode($child, $toNew);
                }
            }
        }

        if (isset($node['propertyChildEntries']) && \is_array($node['propertyChildEntries'])) {
            foreach ($node['propertyChildEntries'] as $property => $entries) {
                if (!\is_array($entries)) {
                    continue;
                }
                foreach ($entries as $index => $entry) {
                    if (\is_array($entry)) {
                        $entries[$index] = $this->convertNode($entry, $toNew);
                    }
                }
                $node['propertyChildEntries'][$property] = $entries;
            }
        }

        return $node;
    }

    /**
     * @param array<array-key, mixed> $references Each with the referenced model under `model`
     * @return array<array-key, mixed>
     */
    protected function convertReferences(array $references, bool $toNew): array
    {
        foreach ($references as $key => $reference) {
            if (\is_array($reference) && isset($reference['model']) && \is_string($reference['model'])) {
                $reference['model'] = $this->convertName($reference['model'], $toNew);
                $references[$key] = $reference;
            }
        }

        return $references;
    }

    /**
     * @param array<array-key, mixed> $byClass
     * @return array<array-key, mixed>
     */
    protected function convertKeys(array $byClass, bool $toNew): array
    {
        if ($toNew) {
            return NewNames::inKeys($byClass);
        }

        $out = [];

        foreach ($byClass as $class => $value) {
            $out[\is_string($class) ? $this->convertName($class, false) : $class] = $value;
        }

        return $out;
    }

    protected function convertName(string $name, bool $toNew): string
    {
        return $toNew ? NewNames::ofCore($name) : OldNames::ofCore($name);
    }
}
