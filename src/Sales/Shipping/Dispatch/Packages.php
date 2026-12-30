<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Size;

/**
 * The orders' parcels (tables cbx_packages and cbx_package_items).
 */
class Packages
{
    /** Seconds after which a label nobody heard of again may be tried once more */
    protected const LABEL_TRY_ENDS_AFTER = 600;

    public function __construct(protected Database $database)
    {
    }

    /**
     * @param list<int> $orderIds
     * @return array<int, list<Package>> By order id, the oldest first; an order without parcels is left out
     */
    public function getOfOrders(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $packages = [];
        foreach ($this->read('`order_id` IN (:orders)', ['orders' => $orderIds]) as $package) {
            $packages[$package->orderId][] = $package;
        }

        return $packages;
    }

    /**
     * @return list<Package>
     */
    public function getOfOrder(int $orderId): array
    {
        return $this->getOfOrders([$orderId])[$orderId] ?? [];
    }

    /**
     * @param list<int> $ids
     * @return list<Package>
     */
    public function getByIds(array $ids): array
    {
        return ($ids !== []) ? $this->read('`id` IN (:ids)', ['ids' => $ids]) : [];
    }

    /**
     * @return list<Package> Packed and not handed over yet
     */
    public function getPacked(): array
    {
        return $this->read('`state` = :state', ['state' => Package::PACKED]);
    }

    public function countPacked(): int
    {
        return (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_packages` WHERE `state` = :state', ['state' => Package::PACKED]);
    }

    /**
     * Keeps what was packed: a package without an id is added, one with an id changed, with its contents.
     *
     * @return int The package's id
     */
    public function save(Package $package): int
    {
        $values = [
            'state' => $package->state,
            'length' => \round($package->size->length, 2),
            'width' => \round($package->size->width, 2),
            'height' => \round($package->size->height, 2),
            'weight' => \round($package->weight, 3),
            'carrier' => \mb_substr(\trim($package->carrier), 0, 64),
            'tracking_number' => \mb_substr(\trim($package->trackingNumber), 0, 128),
            'account_id' => ($package->accountId > 0) ? $package->accountId : null,
            'service' => \mb_substr($package->service, 0, 191),
            'service_title' => \mb_substr($package->serviceTitle, 0, 191),
            'packed_at' => ($package->packedAt !== '') ? $package->packedAt : null,
        ];

        return $this->database->transaction(function () use ($package, $values): int {
            if ($package->id > 0) {
                $this->update($package->id, $values);
                $id = $package->id;
            } else {
                $values += ['order_id' => $package->orderId, 'created_at' => \gmdate('Y-m-d H:i:s')];
                $id = $this->database->insert(
                    'INSERT INTO `#__cbx_packages` (`' . \implode('`, `', \array_keys($values)) . '`) VALUES (:' . \implode(', :', \array_keys($values)) . ')',
                    $values
                );
            }
            $this->database->run('DELETE FROM `#__cbx_package_items` WHERE `package_id` = :id', ['id' => $id]);
            foreach ($package->items as $lineId => $pieces) {
                if ($pieces > 0) {
                    $this->database->run(
                        'INSERT INTO `#__cbx_package_items` (`package_id`, `order_line_id`, `quantity`) VALUES (:id, :line, :pieces)',
                        ['id' => $id, 'line' => $lineId, 'pieces' => $pieces]
                    );
                }
            }

            return $id;
        });
    }

    /** Takes a parcel that is still being packed away; packed ones stay */
    public function deleteDraft(int $id): void
    {
        $this->database->run('DELETE FROM `#__cbx_packages` WHERE `id` = :id AND `state` = :state AND `label_state` = \'\'', ['id' => $id, 'state' => Package::DRAFT]);
    }

    /**
     * Whoever gets true may buy this parcel's label; a second click, a second tab and a second person get false.
     */
    public function claimLabel(int $id): bool
    {
        return $this->database->run(
            'UPDATE `#__cbx_packages` SET `label_state` = :buying, `label_tried_at` = :now
            WHERE `id` = :id AND `state` <> :gone AND (`label_state` = \'\' OR (`label_state` = :buying2 AND `label_tried_at` < :before))',
            [
                'buying' => Package::LABEL_BUYING, 'buying2' => Package::LABEL_BUYING, 'now' => \time(), 'id' => $id,
                'gone' => Package::HANDED_OVER, 'before' => \time() - self::LABEL_TRY_ENDS_AFTER,
            ]
        ) === 1;
    }

    public function releaseLabel(int $id): void
    {
        $this->update($id, ['label_state' => '']);
    }

    /** The parcel has its label and with it everything it needs: it is packed */
    public function keepLabel(int $id, Label $label, string $labelFile, string $customsFile): void
    {
        $this->update($id, [
            'state' => Package::PACKED,
            'packed_at' => \gmdate('Y-m-d H:i:s'),
            'carrier' => \mb_substr($label->carrier, 0, 64),
            'tracking_number' => \mb_substr($label->trackingNumber, 0, 128),
            'label_state' => Package::LABEL_READY,
            'label_reference' => $label->reference,
            'label_price' => $label->price,
            'label_currency' => $label->currency,
            'label_file' => $labelFile,
            'customs_file' => $customsFile,
        ]);
    }

    /** The label is no longer good: the parcel is open again */
    public function dropLabel(int $id): void
    {
        $this->update($id, [
            'state' => Package::DRAFT, 'packed_at' => null, 'carrier' => '', 'tracking_number' => '', 'label_state' => '', 'label_reference' => '',
            'label_price' => null, 'label_currency' => '', 'label_file' => '', 'customs_file' => '', 'pickup_id' => null,
        ]);
    }

    public function handOver(int $id, string $carrier, string $trackingNumber, int $shipmentId): void
    {
        $this->update($id, [
            'state' => Package::HANDED_OVER,
            'carrier' => \mb_substr(\trim($carrier), 0, 64),
            'tracking_number' => \mb_substr(\trim($trackingNumber), 0, 128),
            'shipment_id' => ($shipmentId > 0) ? $shipmentId : null,
            'handed_over_at' => \gmdate('Y-m-d H:i:s'),
        ]);
    }

    public function takeBack(int $id): void
    {
        $this->update($id, ['state' => Package::PACKED, 'shipment_id' => null, 'handed_over_at' => null]);
    }

    /** From packed to being packed; a parcel with a label keeps its state until the label is cancelled */
    public function unpack(int $id): void
    {
        $this->database->run(
            'UPDATE `#__cbx_packages` SET `state` = :draft, `packed_at` = NULL WHERE `id` = :id AND `state` = :packed AND `label_state` = \'\'',
            ['draft' => Package::DRAFT, 'packed' => Package::PACKED, 'id' => $id]
        );
    }

    /**
     * @param list<int> $ids
     */
    public function setPickup(array $ids, int $pickupId): void
    {
        foreach ($ids as $id) {
            $this->update($id, ['pickup_id' => $pickupId]);
        }
    }

    /**
     * @param array<string, scalar|null> $values
     */
    protected function update(int $id, array $values): void
    {
        $sets = \array_map(static fn (string $column): string => '`' . $column . '` = :' . $column, \array_keys($values));
        $this->database->run('UPDATE `#__cbx_packages` SET ' . \implode(', ', $sets) . ' WHERE `id` = :package', $values + ['package' => $id]);
    }

    /**
     * @param array<string, scalar|list<int>|null> $values
     * @return list<Package>
     */
    protected function read(string $where, array $values): array
    {
        $rows = $this->database->getRows('SELECT * FROM `#__cbx_packages` WHERE ' . $where . ' ORDER BY `id`', $values);
        if ($rows === []) {
            return [];
        }
        $items = [];
        $ids = \array_map(static fn (array $row): int => (new Row($row))->int('id'), \array_values($rows));
        foreach ($this->database->getRows('SELECT * FROM `#__cbx_package_items` WHERE `package_id` IN (:ids) ORDER BY `order_line_id`', ['ids' => $ids]) as $row) {
            $item = new Row($row);
            $items[$item->int('package_id')][$item->int('order_line_id')] = $item->int('quantity');
        }

        return \array_map(fn (array $row): Package => $this->toPackage(new Row($row), $items), \array_values($rows));
    }

    /**
     * @param array<int, array<int, int>> $items
     */
    protected function toPackage(Row $row, array $items): Package
    {
        return new Package(
            $row->int('id'),
            $row->int('order_id'),
            $items[$row->int('id')] ?? [],
            $row->string('state'),
            new Size($row->float('length'), $row->float('width'), $row->float('height')),
            $row->float('weight'),
            $row->string('carrier'),
            $row->string('tracking_number'),
            $row->int('account_id'),
            $row->string('service'),
            $row->string('service_title'),
            $row->string('label_state'),
            $row->string('label_reference'),
            $row->floatOrNull('label_price'),
            $row->string('label_currency'),
            $row->string('label_file'),
            $row->string('customs_file'),
            $row->int('pickup_id'),
            $row->int('shipment_id'),
            $row->string('packed_at'),
            $row->string('handed_over_at')
        );
    }
}
