<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use Exception;
use KenedoTimeHelper;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * When a sign-in factor was added and last used, for the factors the host keeps no date for
 * (`#__cbx_signin_factor_use`). A factor is kept by a hash of its id, never by the id itself.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\FactorUses`.
 */
class FactorUses
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * Notes that a factor was used to sign in, or was just added. Never fatal: a note that cannot be written is
     * logged.
     *
     * @param string $factorId The host's id of the factor; nothing is noted for ''
     * @param bool $added Whether it was just added (sets the creation date, not the use)
     */
    #[LegacyName('ConfigboxAccountSecurity::recordFactorUse')]
    public function record(int|string $hostAccountId, string $factorId, bool $added = false): void
    {
        if ($factorId === '') {
            return;
        }

        $now = (string) KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d H:i:s');

        try {
            $this->database->run(
                'INSERT INTO `#__cbx_signin_factor_use` (`platform_user_id`, `factor_hash`, `last_used_at`, `created_at`)
                VALUES (:user, :hash, :used, :created)
                ON DUPLICATE KEY UPDATE `last_used_at` = IF(:added = 1, `last_used_at`, VALUES(`last_used_at`))',
                ['user' => (string) $hostAccountId, 'hash' => $this->hash($factorId), 'used' => $added ? null : $now, 'created' => $now, 'added' => $added ? 1 : 0]
            );
        } catch (Exception $e) {
            KLog::log('Could not record the use of a sign-in factor: ' . $e->getMessage(), 'warning');
        }
    }

    /**
     * @return array<string, Row> The notes of an account's factors, by the hash of the factor's id: last_used_at,
     *                            created_at. Empty when they cannot be read
     */
    public function getOf(int|string $hostAccountId): array
    {
        try {
            $rows = $this->database->getRows('SELECT * FROM `#__cbx_signin_factor_use` WHERE `platform_user_id` = :user', ['user' => (string) $hostAccountId]);
        } catch (Exception) {
            return [];
        }

        $uses = [];

        foreach ($rows as $row) {
            $uses[(string) $row['factor_hash']] = new Row($row);
        }

        return $uses;
    }

    /**
     * Forgets the notes of an account: its factors were removed.
     */
    public function removeOf(int|string $hostAccountId): void
    {
        $this->database->run('DELETE FROM `#__cbx_signin_factor_use` WHERE `platform_user_id` = :user', ['user' => (string) $hostAccountId]);
    }

    /**
     * @return string What a factor's id is kept as
     */
    public function hash(string $factorId): string
    {
        return \hash('sha256', $factorId);
    }
}
