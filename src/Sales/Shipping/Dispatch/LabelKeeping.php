<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * How long labels and customs papers stay: they carry names and addresses.
 *
 * A label is good for nothing once its parcel has long arrived. Customs papers are business records and stay as long as
 * the order keeps its address.
 */
class LabelKeeping
{
    /** Days a label stays after its parcel left */
    protected const KEEP_DAYS = 90;

    /** Seconds a file nobody names is left alone: its parcel may be being written down right now */
    protected const NEW_FOR = 86400;

    public function __construct(protected Database $database, protected LabelFiles $files)
    {
    }

    /**
     * The daily tidying-up.
     *
     * @return int Files deleted
     */
    public function prune(): int
    {
        $this->database->run(
            'UPDATE `#__cbx_packages` SET `label_file` = \'\' WHERE `label_file` <> \'\' AND `handed_over_at` < :before',
            ['before' => \gmdate('Y-m-d H:i:s', \time() - self::KEEP_DAYS * 86400)]
        );

        return $this->deleteUnnamed(\time() - self::NEW_FOR);
    }

    /**
     * The orders lose their addresses: labels and customs papers go with them.
     *
     * @param list<int> $orderIds
     */
    public function forget(array $orderIds): void
    {
        if ($orderIds === []) {
            return;
        }
        foreach ($this->database->getRows('SELECT `label_file`, `customs_file` FROM `#__cbx_packages` WHERE `order_id` IN (:orders)', ['orders' => $orderIds]) as $values) {
            $row = new Row($values);
            $this->files->deleteFile($row->string('label_file'));
            $this->files->deleteFile($row->string('customs_file'));
        }
        $this->database->run('UPDATE `#__cbx_packages` SET `label_file` = \'\', `customs_file` = \'\' WHERE `order_id` IN (:orders)', ['orders' => $orderIds]);
    }

    protected function deleteUnnamed(int $before): int
    {
        $names = $this->files->getNames($before);
        if ($names === []) {
            return 0;
        }
        $named = [];
        foreach ($this->database->getRows('SELECT `label_file`, `customs_file` FROM `#__cbx_packages` WHERE `label_file` <> \'\' OR `customs_file` <> \'\'') as $values) {
            $row = new Row($values);
            $named[$row->string('label_file')] = true;
            $named[$row->string('customs_file')] = true;
        }
        $gone = \array_filter($names, static fn (string $name): bool => !isset($named[$name]));
        \array_map(fn (string $name) => $this->files->deleteFile($name), $gone);

        return \count($gone);
    }
}
