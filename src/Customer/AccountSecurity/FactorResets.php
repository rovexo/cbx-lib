<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use ConfigboxAccountSecurityMail;
use ConfigboxRateLimitHelper;
use Exception;
use KenedoObject;
use KenedoTimeHelper;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * The reset from the back office: staff remove every factor of a customer who lost access (authenticator
 * apps, backup codes, passkeys).
 *
 * A reset is logged with who, when and why (`#__cbx_signin_security_resets`, and the log
 * `custom_account_security`); the customer gets an e-mail at once, so that somebody who did not ask for it
 * knows, and is asked to set up again at their next sign-in (required where the store requires it). What the
 * account had counted against the limits of wrong codes starts over.
 *
 * No secret is stored, logged or sent.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\FactorResets`.
 */
class FactorResets
{
    public function __construct(
        protected CustomerHostAccounts $accounts,
        protected FactorNames $names,
        protected HostFactors $host,
        protected FactorUses $uses,
        protected SecurityStates $states,
        protected BackOfficeUsers $backOffice,
        protected BackOfficeAccounts $backOfficeAccounts,
        protected HostUsers $hostUsers,
        protected Runtime $runtime,
        protected Database $database
    ) {
    }

    /**
     * Removes every factor of a customer's.
     *
     * @param string $reason Why - required
     * @return array{ok: bool, message: string, removed: list<string>} message: why not; removed: what was
     *         removed, by name
     */
    #[LegacyName('ConfigboxAccountSecurity::resetFactors')]
    public function reset(int $customerId, string $reason): array
    {
        $reason = \trim($reason);
        $hostAccountId = $this->accounts->getIdOf($customerId);

        if (empty($hostAccountId)) {
            return ['ok' => false, 'message' => (string) KText::_('ACCOUNT_SECURITY_RESET_NO_ACCOUNT', 'This person has no shop account to reset.'), 'removed' => []];
        }

        if ($reason === '') {
            return ['ok' => false, 'message' => (string) KText::_('ACCOUNT_SECURITY_RESET_REASON_MISSING', 'Please say why the sign-in security is reset.'), 'removed' => []];
        }

        $result = $this->removeAll($hostAccountId, $customerId, $reason);

        if ($result['ok']) {
            $this->tellCustomer($customerId);
        }

        return $result;
    }

    /**
     * Removes every factor of an account of the host, with a customer record or without, and records it. Nobody is told:
     * SignInResets sends the link to set up again.
     *
     * @param int $customerId 0 for an account without a customer record
     * @return array{ok: bool, message: string, removed: list<string>}
     */
    public function removeAll(int|string $hostAccountId, int $customerId, string $reason): array
    {
        $removed = [];

        foreach ($this->host->getOf($hostAccountId) as $factor) {
            $kind = $factor['kind'] ?? null;
            $title = $factor['title'] ?? null;
            $removed[] = $this->names->getKindLabel(\is_scalar($kind) ? (string) $kind : '') . (($kind !== 'backup_codes' && $title !== '') ? ' (' . (\is_scalar($title) ? (string) $title : '') . ')' : '');
        }

        if (!$this->host->removeAll($hostAccountId)) {
            return ['ok' => false, 'message' => (string) KText::_('ACCOUNT_SECURITY_RESET_FAILED', 'The sign-in security could not be reset. Please try again.'), 'removed' => []];
        }

        [$actorId, $actorName] = $this->getActor();

        $now = (string) KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d H:i:s');

        $this->database->run(
            'INSERT INTO `#__cbx_signin_security_resets` (`user_id`, `platform_user_id`, `reset_by_user_id`, `reset_by_name`, `reason`, `removed`, `created_at`)
            VALUES (:user, :platformUser, :actor, :actorName, :reason, :removed, :created)',
            ['user' => $customerId, 'platformUser' => (string) $hostAccountId, 'actor' => $actorId, 'actorName' => \mb_substr($actorName, 0, 250), 'reason' => $reason, 'removed' => \implode("\n", $removed), 'created' => $now]
        );

        $this->uses->removeOf($hostAccountId);

        if ($customerId !== 0) {
            $this->states->noteSetupRequested($customerId, $now);
        }

        // A customer locked out by wrong codes starts again too
        $this->forgetWrongCodes((string) $hostAccountId);

        KLog::log('Sign-in security of account ' . $hostAccountId . ' (customer ' . $customerId . ') reset by ' . $actorName . ' (' . $actorId . '). Removed: ' . (($removed !== []) ? \implode(', ', $removed) : 'nothing') . '.', 'custom_account_security');

        return ['ok' => true, 'message' => '', 'removed' => $removed];
    }

    /**
     * @return list<KenedoObject> The resets of a customer, newest first (created_at, reset_by_name, reason,
     *                            removed ...); none when the log cannot be read
     */
    #[LegacyName('ConfigboxAccountSecurity::getResets')]
    public function getOf(int $customerId): array
    {
        try {
            $rows = $this->database->getRows('SELECT * FROM `#__cbx_signin_security_resets` WHERE `user_id` = :id ORDER BY `created_at` DESC, `id` DESC', ['id' => $customerId]);
        } catch (Exception) {
            return [];
        }

        $resets = [];

        foreach ($rows as $row) {
            $resets[] = new KenedoObject($row);
        }

        return $resets;
    }

    /**
     * Who resets: the back-office user of the request, else the website's signed-in account, else the command
     * line or "Store staff".
     *
     * @return array{0: string, 1: string} The id (as text, '0' for nobody) and the name
     */
    public function getActor(): array
    {
        $actorId = $this->backOffice->getBackOfficeUserId();
        $actorName = ($actorId !== 0) ? $this->backOfficeAccounts->getFullName((string) $actorId) : '';

        if ($actorId === 0) {
            // No back-office user in this request: the website's account
            $actorId = $this->hostUsers->getUserId();
            $actorName = ($actorId !== 0) ? \trim($this->hostUsers->getUserFullName($actorId)) : '';
        }

        if ($actorName === '') {
            $actorName = $this->runtime->isConsole() ? 'Command line' : 'Store staff';
        }

        return [(string) $actorId, $actorName];
    }

    /**
     * The account's counts of wrong second steps start over: at sign-in and while setting up.
     */
    protected function forgetWrongCodes(string $hostAccountId): void
    {
        ConfigboxRateLimitHelper::reset('signin_second_step', 'account:' . $hostAccountId);
        ConfigboxRateLimitHelper::reset('signin_second_step', 'setup:' . $hostAccountId);
    }

    /**
     * Tells the customer by e-mail that staff reset their sign-in security.
     */
    protected function tellCustomer(int $customerId): void
    {
        ConfigboxAccountSecurityMail::sendResetNotice($customerId);
    }
}
