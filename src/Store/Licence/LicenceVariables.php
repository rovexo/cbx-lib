<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What the licence keeps from one request to the next: the `licence_*` system variables, read together at the
 * first question of a request and remembered until forget().
 *
 * The stored token (ENTITLEMENT) is kept as the licence server sent it. Nothing here checks it.
 */
class LicenceVariables
{
    public const ENTITLEMENT = 'licence_entitlement';
    public const ENTITLEMENT_IAT = 'licence_entitlement_iat';
    public const CHECKED_ON = 'licence_checked_on';
    public const LAST_ATTEMPT = 'licence_last_attempt';
    public const LAST_SUCCESS = 'licence_last_success';
    public const LAST_ERROR = 'licence_last_error';
    public const REFRESH_HINT = 'licence_refresh_hint';
    public const LOCK = 'licence_refresh_lock';
    public const SERVER_URL = 'licence_server_url';
    public const DEV_MODE = 'licence_dev_mode';
    public const SITE_URL = 'licence_site_url';
    public const ENDED = 'licence_addons_ended';
    public const FIRST_FAILURE = 'licence_first_failure';
    public const BOM_BACKFILL = 'licence_bom_backfill';
    public const DISMISSED = 'licence_notices_dismissed';

    /** What each identity of this installation had by its last strictly verified token (the grace) */
    public const VERIFIED = 'licence_addons_verified';

    /** Which add-ons were ever licensed at a successful check, with their source */
    public const SEEN = 'licence_addons_seen';

    /** @var array<string, string|null>|null Null: not read in this request */
    protected ?array $values = null;

    public function __construct(protected Database $database, protected SystemVariables $systemVariables)
    {
    }

    /**
     * @return string|null Null for a variable that is not stored
     */
    #[LegacyName('ConfigboxLicense::getVar')]
    public function get(string $key): ?string
    {
        if ($this->values === null) {
            $this->values = [];

            foreach ($this->database->getRows("SELECT `key`, `value` FROM `#__cbx_system_vars` WHERE `key` LIKE 'licence\\_%'") as $row) {
                $this->values[(string) $row['key']] = $row['value'];
            }
        }

        return $this->values[$key] ?? null;
    }

    #[LegacyName('ConfigboxLicense::setVar')]
    public function set(string $key, string $value): void
    {
        $this->systemVariables->set($key, $value);

        if ($this->values !== null) {
            $this->values[$key] = $value;
        }
    }

    /**
     * @return string|null The variable as the database has it at this moment, whatever the request remembers
     */
    public function read(string $key): ?string
    {
        return $this->database->getValue('SELECT `value` FROM `#__cbx_system_vars` WHERE `key` = :key', ['key' => $key]);
    }

    /**
     * Forgets what the request read: the next question reads the variables again.
     */
    public function forget(): void
    {
        $this->values = null;
    }
}
