<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Parcel;

/**
 * The parcels a carrier priced, kept with the order's delivery line: whoever packs sees what the price was for.
 */
class FrozenParcels
{
    public const FIELD = 'carrierParcels';

    /**
     * @param list<Parcel> $parcels
     *
     * @return list<array{length: float, width: float, height: float, weight: float, count: int}> Equal ones counted together
     */
    public function freeze(array $parcels): array
    {
        $frozen = [];
        foreach ($parcels as $parcel) {
            $entry = [
                'length' => \round($parcel->size->length, 1),
                'width' => \round($parcel->size->width, 1),
                'height' => \round($parcel->size->height, 1),
                'weight' => \round($parcel->weight, 2),
            ];
            $key = \implode('/', $entry);
            $frozen[$key] = $entry + ['count' => ($frozen[$key]['count'] ?? 0) + 1];
        }

        return \array_values($frozen);
    }

    /**
     * @param mixed $frozen What freeze() gave, as the order kept it
     *
     * @return string "2 × 40 × 30 × 20 cm, 2.5 kg", '' for an order without
     */
    public function describe(mixed $frozen): string
    {
        $lines = [];
        foreach (\is_array($frozen) ? $frozen : [] as $entry) {
            if (!\is_array($entry)) {
                continue;
            }
            $row = new Row($entry);
            $lines[] = \sprintf(
                '%d × (%s × %s × %s cm, %s kg)',
                \max(1, $row->int('count')),
                $this->format($row->float('length')),
                $this->format($row->float('width')),
                $this->format($row->float('height')),
                $this->format($row->float('weight'))
            );
        }

        return \implode(' · ', $lines);
    }

    protected function format(float $number): string
    {
        return \rtrim(\rtrim(\number_format($number, 2, '.', ''), '0'), '.');
    }
}
