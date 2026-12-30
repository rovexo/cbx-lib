<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * How many levels below the store say something of their own: for the settings screen, which tells the staff
 * that a change of the store's mode does not reach those.
 */
class OverrideCounts
{
    /** The tables of the levels and the column that holds what the level says */
    protected const LEVELS = ['#__cbx_groups' => 'agent_access', '#__cbx_company' => 'agent_access', '#__cbx_users' => 'agent_use'];

    public function __construct(protected Database $database, protected SchemaReader $schema, protected StoreAgentSettings $settings, protected CustomerKinds $kinds)
    {
    }

    /**
     * @return bool Whether requests can come in: the store, a group, a company or an account says "on request"
     */
    #[LegacyName('ConfigboxAgentAccess::anyOnRequest')]
    public function anyOnRequest(): bool
    {
        foreach (\array_keys($this->kinds->getLabels()) as $kind) {
            if ($this->settings->getModeFor($kind) === AccessModes::ON_REQUEST) {
                return true;
            }
        }

        foreach (self::LEVELS as $table => $column) {
            if ($this->schema->hasColumn($table, $column)) {
                if ((int) $this->database->getValue('SELECT COUNT(*) FROM ' . $this->database->quoteName($table) . ' WHERE ' . $this->database->quoteName($column) . " = 'on_request'") > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param string $kind A kind of CustomerKinds: the companies counted are those of the kind (none for
     *                     personal accounts)
     * @return array{group: int, company: int, person: int} Groups, companies and accounts that say something
     *                                                      of their own
     */
    #[LegacyName('ConfigboxAgentAccess::countOverrides')]
    public function count(string $kind): array
    {
        $counts = ['group' => 0, 'company' => 0, 'person' => 0];

        if ($this->schema->hasColumn('#__cbx_groups', 'agent_access')) {
            $counts['group'] = (int) $this->database->getValue("SELECT COUNT(*) FROM `#__cbx_groups` WHERE `agent_access` IN ('everyone', 'on_request', 'none')");
        }

        if ($kind !== CustomerKinds::PERSONAL && $this->schema->hasColumn('#__cbx_company', 'agent_access')) {
            $counts['company'] = (int) $this->database->getValue(
                "SELECT COUNT(*) FROM `#__cbx_company` WHERE `company_type` = :type AND `status` = 'approved' AND `agent_access` IN ('everyone', 'on_request', 'none')",
                ['type' => ($kind === CustomerKinds::PARTNER) ? CompanyTypes::SALES_PARTNER : CompanyTypes::DIRECT_CUSTOMER]
            );
        }

        $counts['person'] = (int) $this->database->getValue("SELECT COUNT(*) FROM `#__cbx_users` WHERE `agent_use` IN ('everyone', 'on_request', 'none', 'enabled', 'blocked')");

        return $counts;
    }
}
