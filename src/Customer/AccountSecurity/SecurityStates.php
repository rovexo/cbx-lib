<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use Exception;
use KenedoObject;
use KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What ConfigBox remembers about a customer's account security (`#__cbx_signin_security`): when they
 * said "Not now" to the prompt, and when staff asked them to set their protection up again.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\SecurityStates`.
 */
class SecurityStates
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return KenedoObject|null The customer's row (user_id, prompt_dismissed_at, setup_requested_at, updated_at);
     *                           null for none, and when the table cannot be read
     */
    #[LegacyName('ConfigboxAccountSecurity::getState')]
    public function get(int $customerId): ?KenedoObject
    {
        try {
            $row = $this->database->getRow('SELECT * FROM `#__cbx_signin_security` WHERE `user_id` = :id', ['id' => $customerId]);
        } catch (Exception) {
            return null;
        }

        return ($row !== null) ? new KenedoObject($row) : null;
    }

    /**
     * The customer said "Not now" to the prompt.
     *
     * @param string $at 'Y-m-d H:i:s' UTC
     */
    public function noteDismissed(int $customerId, string $at): void
    {
        $this->write($customerId, 'prompt_dismissed_at', $at);
    }

    /**
     * Staff removed the customer's factors: they are asked to set up again, also after an earlier "Not now".
     *
     * @param string $at 'Y-m-d H:i:s' UTC
     */
    public function noteSetupRequested(int $customerId, string $at): void
    {
        $this->write($customerId, 'setup_requested_at', $at);
    }

    /**
     * @param string $column A column of the table, named by this class
     */
    protected function write(int $customerId, string $column, string $value): void
    {
        $name = $this->database->quoteName($column);

        $this->database->run(
            'INSERT INTO `#__cbx_signin_security` (`user_id`, ' . $name . ', `updated_at`)
            VALUES (:user_id, :value, :updated_at)
            ON DUPLICATE KEY UPDATE ' . $name . ' = VALUES(' . $name . '), `updated_at` = VALUES(`updated_at`)',
            ['user_id' => $customerId, 'value' => $value, 'updated_at' => (string) KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d H:i:s')]
        );
    }
}
