<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Store\SetupAssistant\SetupMemory;

/**
 * What the store has done with its legal and tax features so far: the figures the setup assistant and the
 * switches' dialogs show. A table an install does not have yet counts as empty.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\StoreUsage`.
 */
class StoreUsage
{
    public function __construct(protected Database $database, protected SchemaReader $schema, protected SetupMemory $setupMemory)
    {
    }

    /**
     * Whether the store has run with its switches already - then the setup assistant shows the switches as they
     * are (marking where they differ from the recommendation) instead of applying the presets: the country step
     * was saved before, a switch was changed, or the store was there before the setup assistant
     * (SetupMemory::isNewStore()).
     */
    #[LegacyName('ConfigboxComplianceRules::isRunningStore')]
    public function isRunning(): bool
    {
        if ($this->setupMemory->isDone('country') || !$this->setupMemory->isNewStore()) {
            return true;
        }

        if (!$this->schema->hasTable('#__cbx_compliance_log')) {
            return false;
        }

        $changes = (int) $this->database->getValue(
            'SELECT COUNT(*) FROM `#__cbx_compliance_log` WHERE `action` IN (:switch, :profile)',
            ['switch' => ComplianceLog::ACTION_SWITCH, 'profile' => ComplianceLog::ACTION_PROFILE]
        );

        return $changes > 0;
    }

    /**
     * @return int How many customers and customer groups hold an exemption that is valid today (the dialog of
     *             "Tax-exempt customers" off)
     */
    #[LegacyName('ConfigboxComplianceRules::countValidExemptions')]
    public function countValidExemptions(): int
    {
        if (!$this->schema->hasTable('#__cbx_tax_exemption')) {
            return 0;
        }

        $today = $this->today();

        return (int) $this->database->getValue(
            'SELECT COUNT(*) FROM `#__cbx_tax_exemption` WHERE `published` = 1
				AND (`valid_from` IS NULL OR `valid_from` <= :fromDate) AND (`expires_on` IS NULL OR `expires_on` >= :untilDate)',
            ['fromDate' => $today, 'untilDate' => $today]
        );
    }

    /**
     * @return int How many invoices exist (the dialog of "Invoices for checkout orders" off says they stay)
     */
    #[LegacyName('ConfigboxComplianceRules::countInvoices')]
    public function countInvoices(): int
    {
        if (!$this->schema->hasTable('#__cbx_invoice')) {
            return 0;
        }

        return (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_invoice`');
    }

    /**
     * @return string Today, in UTC (Y-m-d)
     */
    protected function today(): string
    {
        return \gmdate('Y-m-d');
    }
}
