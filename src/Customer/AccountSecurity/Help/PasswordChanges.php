<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity\Help;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * When an account's password was last changed. A request for help a few hours after that may come from somebody who took
 * over the mailbox; whoever answers it is told.
 */
class PasswordChanges
{
    public const RECENT_HOURS = 24;

    public function __construct(protected Database $database)
    {
    }

    /**
     * The host says so whenever a password is set (Joomla: the system plugin).
     */
    public function note(int|string $accountId): void
    {
        $this->database->run(
            'INSERT INTO `#__cbx_password_change` (`account_id`, `changed_at`) VALUES (:account, :now) ON DUPLICATE KEY UPDATE `changed_at` = VALUES(`changed_at`)',
            ['account' => (string) $accountId, 'now' => \gmdate('Y-m-d H:i:s')]
        );
    }

    /**
     * The first password of a new account is no change.
     */
    public function forget(int|string $accountId): void
    {
        $this->database->run('DELETE FROM `#__cbx_password_change` WHERE `account_id` = :account', ['account' => (string) $accountId]);
    }

    public function isRecent(int|string $accountId): bool
    {
        $changedAt = $this->database->getValue('SELECT `changed_at` FROM `#__cbx_password_change` WHERE `account_id` = :account', ['account' => (string) $accountId]);

        return $changedAt !== null && $changedAt >= \gmdate('Y-m-d H:i:s', \time() - self::RECENT_HOURS * 3600);
    }
}
