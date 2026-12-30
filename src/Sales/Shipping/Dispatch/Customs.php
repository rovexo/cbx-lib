<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use CbSettings;
use KenedoObserver;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\Tax\TaxTreatmentRules;
use Rovexo\CbxCore\Sales\Shipping\Carriers\ShipFrom;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Units;
use Rovexo\CbxCore\Sales\Shipping\Parcels\UnknownUnit;
use Rovexo\CbxCore\Store\Places\Countries;

/**
 * Orders that cross a customs border, and what customs wants to know about them.
 *
 * Event: `onCbxDispatchCustomsNeeded` (bool &$needed, DispatchOrder $order) - for places inside a country that customs
 * treats as abroad (the Canary Islands), or the other way round.
 */
class Customs
{
    /** Countries that share one customs area with another */
    protected const SAME_AREA = ['LI' => 'CH', 'MC' => 'EU'];

    public function __construct(
        protected Database $database,
        protected ShipFrom $shipFrom,
        protected TaxTreatmentRules $taxRules,
        protected Countries $countries
    ) {
    }

    public function isNeeded(DispatchOrder $order): bool
    {
        $from = $this->shipFrom->getAddress()?->countryCode;
        $to = $order->shipTo->countryCode;
        $needed = $from !== null && $to !== '' && !$order->isPickup() && $this->getArea($from) !== $this->getArea($to);

        KenedoObserver::triggerEvent('onCbxDispatchCustomsNeeded', [&$needed, $order]);

        return $needed;
    }

    /**
     * @return CustomsDetails What was entered for the order; for the rest what the products say
     */
    public function getDetails(DispatchOrder $order): CustomsDetails
    {
        $data = \json_decode($order->row->string('customs_details'), true);
        $kept = new Row(\is_array($data) ? $data : []);
        $entered = \is_array($kept->raw('items')) ? $kept->raw('items') : [];
        $products = $this->getOfProducts($order);

        $items = [];
        foreach ($order->lines as $line) {
            $item = new Row(\is_array($entered[$line->id] ?? null) ? $entered[$line->id] : []);
            $product = $products[$line->productId] ?? ['tariff' => '', 'origin' => ''];
            $items[$line->id] = [
                'tariff' => $item->string('tariff', $product['tariff']),
                'origin' => $item->string('origin', $product['origin']),
            ];
        }

        return new CustomsDetails(
            \in_array($kept->string('contents'), CustomsDetails::CONTENTS, true) ? $kept->string('contents') : CustomsDetails::CONTENTS[0],
            \in_array($kept->string('nonDelivery'), CustomsDetails::NON_DELIVERY, true) ? $kept->string('nonDelivery') : CustomsDetails::NON_DELIVERY[0],
            $items
        );
    }

    /** @return bool Whether the order needs details that nobody has entered */
    public function isMissing(DispatchOrder $order): bool
    {
        return $this->isNeeded($order) && !$this->getDetails($order)->isCompleteFor(\array_keys($order->getPiecesToSend()));
    }

    /**
     * @param bool $forProducts Whether the products remember their numbers for the next order
     */
    public function keep(DispatchOrder $order, CustomsDetails $details, bool $forProducts): void
    {
        $this->database->run(
            'UPDATE `#__cbx_order` SET `customs_details` = :details WHERE `id` = :id',
            ['details' => \json_encode(['contents' => $details->contents, 'nonDelivery' => $details->nonDelivery, 'items' => $details->items], \JSON_THROW_ON_ERROR), 'id' => $order->getId()]
        );
        if (!$forProducts) {
            return;
        }
        foreach ($order->lines as $line) {
            $item = $details->items[$line->id] ?? null;
            if ($item !== null && $line->productId > 0 && $item['tariff'] !== '') {
                $this->database->run(
                    'UPDATE `#__cbx_products` SET `customs_tariff_number` = :tariff, `customs_origin_country` = :origin WHERE `id` = :id',
                    ['tariff' => \mb_substr($item['tariff'], 0, 20), 'origin' => $this->countries->getIdByCode($item['origin']), 'id' => $line->productId]
                );
            }
        }
    }

    /**
     * What goes with the label of one parcel.
     */
    public function getDeclaration(DispatchOrder $order, Package $package): ?CustomsDeclaration
    {
        if (!$this->isNeeded($order)) {
            return null;
        }
        $details = $this->getDetails($order);
        $items = [];
        foreach ($package->items as $lineId => $pieces) {
            $line = $order->lines[$lineId] ?? null;
            if ($line !== null) {
                $items[] = new CustomsItem(
                    $line->title,
                    $line->sku,
                    $pieces,
                    $line->value,
                    $this->getWeight($line, $package),
                    (string) \preg_replace('/[^0-9A-Za-z]/', '', $details->items[$lineId]['tariff'] ?? ''),
                    $details->items[$lineId]['origin'] ?? ''
                );
            }
        }
        $from = $this->shipFrom->getAddress();

        return new CustomsDeclaration($details->contents, $details->nonDelivery, $items, $order->row->string('currency'), $from->name ?? '', $order->getNumber());
    }

    /** The items of a parcel must not weigh more than the parcel, or the carrier refuses it */
    protected function getWeight(DispatchLine $line, Package $package): float
    {
        $share = $package->weight / \max(1, $package->countPieces());
        $unit = CbSettings::getInstance()->get('weightunits');
        try {
            $weight = Units::toKilograms($line->weight, \is_scalar($unit) ? (string) $unit : '');
        } catch (UnknownUnit) {
            $weight = 0.0;
        }

        return ($weight > 0 && $weight <= $share) ? $weight : $share;
    }

    protected function getArea(string $country): string
    {
        return $this->taxRules->isEuCountry($country) ? 'EU' : (self::SAME_AREA[$country] ?? $country);
    }

    /**
     * @return array<int, array{tariff: string, origin: string}> By product id
     */
    protected function getOfProducts(DispatchOrder $order): array
    {
        $ids = \array_values(\array_filter(\array_map(static fn (DispatchLine $line): int => $line->productId, $order->lines)));
        if ($ids === []) {
            return [];
        }
        $products = [];
        foreach ($this->database->getRows('SELECT `id`, `customs_tariff_number`, `customs_origin_country` FROM `#__cbx_products` WHERE `id` IN (:ids)', ['ids' => $ids]) as $values) {
            $row = new Row($values);
            $products[$row->int('id')] = ['tariff' => $row->string('customs_tariff_number'), 'origin' => (string) $this->countries->getCode($row->int('customs_origin_country'))];
        }

        return $products;
    }
}
