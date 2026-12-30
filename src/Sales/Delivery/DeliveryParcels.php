<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use CbSettings;
use KLog;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Parcel;
use Rovexo\CbxCore\Sales\Shipping\Parcels\ParcelItem;
use Rovexo\CbxCore\Sales\Shipping\Parcels\ParcelPacker;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Size;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Units;
use Rovexo\CbxCore\Sales\Shipping\Parcels\UnknownUnit;

/**
 * The parcels of a cart or a document: what each line's pieces weigh and measure, packed by the products' settings.
 */
class DeliveryParcels
{
    public function __construct(protected ParcelPacker $packer)
    {
    }

    /**
     * @param object|null $cart ConfigboxModelCart::getCartDetails()
     * @return list<Parcel>
     */
    public function getOfCart(?object $cart): array
    {
        $positions = ($cart !== null) ? (\get_object_vars($cart)['positions'] ?? []) : [];
        $items = [];

        foreach (\is_iterable($positions) ? $positions : [] as $position) {
            if (!\is_object($position)) {
                continue;
            }
            $row = new Row(\get_object_vars($position));
            $product = $row->raw('productData');
            $product = new Row(\is_object($product) ? \get_object_vars($product) : []);
            $size = $row->raw('size');
            $items[] = $this->toItem($row->int('quantity', 1), $row->float('weight'), ($size instanceof Size) ? $size : new Size(), $product, $this->getUnit('dimensionunits'), $row->int('id'));
        }

        return $this->pack($items);
    }

    /**
     * @param list<array<array-key, mixed>> $lines Of a quote or an order: product_snapshot, quantity, line_kind, id
     * @return list<Parcel>
     */
    public function getOfLines(array $lines): array
    {
        $items = [];
        foreach ($lines as $line) {
            $row = new Row($line);
            $data = \json_decode($row->string('product_snapshot'), true);
            if ($row->string('line_kind') === DeliveryOption::LINE_KIND || !\is_array($data)) {
                continue;
            }
            $snapshot = new Row($data);
            $sides = $snapshot->raw('size');
            $sides = new Row(\is_array($sides) ? $sides : []);
            $size = new Size($sides->float('0'), $sides->float('1'), $sides->float('2'));
            $items[] = $this->toItem($row->int('quantity', 1), $snapshot->float('weight'), $size, $snapshot, $snapshot->string('size_unit', $this->getUnit('dimensionunits')), $row->int('id'));
        }

        return $this->pack($items);
    }

    /**
     * @param Row $packing parcel_pieces, parcel_padding, parcel_weight
     * @return callable(): ParcelItem
     */
    protected function toItem(int $quantity, float $weight, Size $size, Row $packing, string $lengthUnit, int $lineId): callable
    {
        $weightUnit = $this->getUnit('weightunits');
        $length = static fn (float $value): float => Units::toCentimetres($value, $lengthUnit);

        return static fn (): ParcelItem => new ParcelItem(
            \max(1, $quantity),
            Units::toKilograms($weight, $weightUnit),
            new Size($length($size->length), $length($size->width), $length($size->height)),
            \max(1, $packing->int('parcel_pieces', 1)),
            $length($packing->float('parcel_padding')),
            Units::toKilograms($packing->float('parcel_weight'), $weightUnit),
            0.0,
            $lineId
        );
    }

    /**
     * @param list<callable(): ParcelItem> $items
     * @return list<Parcel> None where a unit of the store is not known: a guess would give a wrong price
     */
    protected function pack(array $items): array
    {
        try {
            return $this->packer->pack(\array_map(static fn (callable $item): ParcelItem => $item(), $items));
        } catch (UnknownUnit $problem) {
            KLog::log('No parcels for the carriers: ' . $problem->getMessage(), 'warning');

            return [];
        }
    }

    protected function getUnit(string $setting): string
    {
        $value = CbSettings::getInstance()->get($setting);

        return \is_scalar($value) ? (string) $value : '';
    }
}
