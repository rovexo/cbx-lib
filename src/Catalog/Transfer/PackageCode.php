<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Transfer;

/**
 * The PHP a product package carries. What counts is what the import would write - the code of a calculation - and not
 * what the package says about it: neither its type nor its product.
 */
class PackageCode
{
    /**
     * Whether PHP is anywhere in a product's data. Looser than collect() on purpose: a layout this does not know is
     * taken as code.
     *
     * @param array<array-key, mixed> $node Any part of the decoded product
     */
    public function isIn(array $node): bool
    {
        $payload = $node['payload'] ?? null;

        if (\is_array($payload) && !empty($payload['code'])) {
            return true;
        }

        if (($node['type'] ?? null) === 'code' && \array_key_exists('product_id', $node)) {
            return true;
        }

        foreach ($node as $child) {
            if (\is_array($child) && $this->isIn($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Each piece of code with the calculation it is for. Without a number or a readable text the pair says so (0, null):
     * nobody can compare it with what is stored.
     *
     * @param array<array-key, mixed> $graph A decoded product
     * @return list<array{id: int, code: string|null}>
     */
    public function collect(array $graph): array
    {
        $found = [];

        foreach (\is_array($graph['calculations'] ?? null) ? $graph['calculations'] : [] as $calculation) {
            $payload = \is_array($calculation) ? ($calculation['payload'] ?? null) : null;

            if (!\is_array($calculation) || !\is_array($payload) || empty($payload['code'])) {
                continue;
            }

            $record = \is_array($calculation['record'] ?? null) ? $calculation['record'] : [];
            $id = $record['id'] ?? null;
            $code = \is_array($payload['code']) ? ($payload['code']['code'] ?? null) : null;

            $found[] = ['id' => \is_numeric($id) ? (int) $id : 0, 'code' => \is_string($code) ? $code : null];
        }

        return $found;
    }
}
