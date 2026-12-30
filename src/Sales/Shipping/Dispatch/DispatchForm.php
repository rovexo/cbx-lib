<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Size;

/**
 * Reads what the dispatch screens send.
 */
class DispatchForm
{
    public function __construct(protected DispatchTexts $texts)
    {
    }

    /**
     * @param array<array-key, mixed> $values Ids ticked in a form, or those of an address: "1,2" comes as a list of one text
     * @return list<int>
     */
    public function readIds(array $values): array
    {
        $ids = \array_map('intval', \explode(',', \implode(',', \array_filter($values, 'is_scalar'))));

        return \array_values(\array_unique(\array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    /**
     * @param array<array-key, mixed> $sent   key => id, length, width, height, weight, carrier, number, items (line id => pieces)
     * @param array<array-key, mixed> $moves  key => line id => key of the other parcel, or "new"
     * @param string                  $remove Key of a parcel that goes away; its pieces are in none then
     * @return list<Package>
     */
    public function readPackages(DispatchOrder $order, array $sent, array $moves = [], string $remove = ''): array
    {
        $packages = [];
        foreach ($sent as $key => $values) {
            if (!\is_array($values) || (string) $key === $remove) {
                continue;
            }
            $row = new Row($values);
            $packages[(string) $key] = new Package(
                $row->int('id'),
                $order->getId(),
                $this->readItems($row->raw('items')),
                size: new Size(
                    $this->texts->toCentimetres($this->readNumber($row->raw('length'))),
                    $this->texts->toCentimetres($this->readNumber($row->raw('width'))),
                    $this->texts->toCentimetres($this->readNumber($row->raw('height')))
                ),
                weight: $this->texts->toKilograms($this->readNumber($row->raw('weight'))),
                carrier: \mb_substr(\trim($row->string('carrier')), 0, 100),
                trackingNumber: \mb_substr(\trim($row->string('number')), 0, 100)
            );
        }

        foreach ($moves as $from => $lines) {
            foreach (\is_array($lines) ? $lines : [] as $lineId => $to) {
                $pieces = isset($packages[(string) $from]) ? ($packages[(string) $from]->items[(int) $lineId] ?? 0) : 0;
                $to = \is_scalar($to) ? (string) $to : '';
                if ($to === '' || $pieces === 0 || $to === (string) $from || ($to !== 'new' && !isset($packages[$to]))) {
                    continue;
                }
                $packages[$to] ??= new Package(0, $order->getId(), []);
                $packages[(string) $from] = $packages[(string) $from]->withItems([(int) $lineId => 0] + $packages[(string) $from]->items);
                $packages[$to] = $packages[$to]->withItems([(int) $lineId => ($packages[$to]->items[(int) $lineId] ?? 0) + $pieces] + $packages[$to]->items);
            }
        }

        return \array_values($packages);
    }

    /**
     * @param array<array-key, mixed> $sent Line id => tariff, origin
     */
    public function readCustoms(DispatchOrder $order, array $sent, string $contents, string $nonDelivery): CustomsDetails
    {
        $items = [];
        foreach ($order->lines as $line) {
            $row = new Row(\is_array($sent[$line->id] ?? null) ? $sent[$line->id] : []);
            // Written with dots or blanks, as in the tariff
            $items[$line->id] = ['tariff' => (string) \preg_replace('/\D/', '', $row->string('tariff')), 'origin' => \strtoupper(\substr(\trim($row->string('origin')), 0, 2))];
        }

        return new CustomsDetails(
            \in_array($contents, CustomsDetails::CONTENTS, true) ? $contents : CustomsDetails::CONTENTS[0],
            \in_array($nonDelivery, CustomsDetails::NON_DELIVERY, true) ? $nonDelivery : CustomsDetails::NON_DELIVERY[0],
            $items
        );
    }

    /**
     * @return array<int, int>
     */
    protected function readItems(mixed $sent): array
    {
        $items = [];
        foreach (\is_array($sent) ? $sent : [] as $lineId => $pieces) {
            $items[(int) $lineId] = \max(0, \is_scalar($pieces) ? (int) $pieces : 0);
        }

        return $items;
    }

    /** A number as people write it: with a comma or a point */
    protected function readNumber(mixed $value): float
    {
        return \is_scalar($value) ? \max(0.0, (float) \str_replace(',', '.', \trim((string) $value))) : 0.0;
    }
}
