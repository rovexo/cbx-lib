<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use ConfigboxCommerce2Territory;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\DatabaseException;

/**
 * The sales territories of the partners as codes: AT for a whole country, AT-7 or US-CA for a part of one.
 */
class TerritoryCodes implements Forgettable
{
    /** @var array<int, list<string>>|null Partner id => codes. All at once: the list of partners asks for each */
    protected ?array $codes = null;

    public function __construct(protected Database $database, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * @return list<string>
     */
    public function getOf(int $partnerId): array
    {
        return ($this->codes ??= $this->readAll())[$partnerId] ?? [];
    }

    /**
     * Gives a partner these territories. What is not in the list goes, what is new is added, what stays keeps its row.
     *
     * @param list<string> $codes
     */
    public function setOf(int $partnerId, array $codes): void
    {
        ConfigboxCommerce2Territory::setTerritories($partnerId, $codes);
        $this->forget();
    }

    /**
     * @param mixed $codes A list, or a text with commas between the codes
     * @return list<string> In capitals, each once, without blanks
     */
    public function clean(mixed $codes): array
    {
        $codes = \is_string($codes) ? \explode(',', $codes) : $codes;
        $clean = \array_map(
            static fn (mixed $code): string => \is_scalar($code) ? \strtoupper(\trim((string) $code)) : '',
            \is_array($codes) ? $codes : []
        );

        return \array_values(\array_unique(\array_filter($clean, static fn (string $code): bool => $code !== '')));
    }

    public function forget(): void
    {
        $this->codes = null;
    }

    /**
     * @return array<int, list<string>>
     */
    protected function readAll(): array
    {
        try {
            $rows = $this->database->getRows('SELECT `sales_partner_id`, `country_code`, `region_code` FROM `#__cbx_sales_partner_territory` ORDER BY `country_code`, `region_code`');
        } catch (DatabaseException) {
            // A site in the middle of an upgrade has no territory table yet
            return [];
        }

        $codes = [];

        foreach ($rows as $row) {
            $codes[(int) $row['sales_partner_id']][] = (string) ($row['region_code'] ?? '') ?: (string) $row['country_code'];
        }

        return $codes;
    }
}
