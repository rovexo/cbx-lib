<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Throwable;

/**
 * The host's accounts as the approvals read them: who an id is, and whose an address is.
 *
 * An account is read once per request (the answer "no such account" too); forget() drops what was read.
 */
class RecipientAccounts
{
    /** @var array<string, object|null> The host's account id => the account, null for none */
    protected array $accounts = [];

    public function __construct(protected HostAccounts $host, protected Database $database)
    {
    }

    /**
     * @param int|string $accountId The host's account id
     * @return object|null id, name, email, username, language ('' = not set), blocked (bool); null for an
     *                     account that is not there, one without an address, and where the host cannot say
     */
    #[LegacyName('ConfigboxApprovalRecipients::getAccount')]
    public function get(int|string $accountId): ?object
    {
        $key = (string) $accountId;

        if (\array_key_exists($key, $this->accounts)) {
            return $this->accounts[$key];
        }

        $account = null;

        try {
            $contact = $this->host->getContact($accountId);

            if ($contact !== null && !empty($contact['email'])) {
                $id = $contact['id'] ?? null;
                $account = (object) [
                    'id' => \is_numeric($id) ? (int) $id : $id,
                    'name' => self::text($contact['name'] ?? null),
                    'email' => self::text($contact['email']),
                    'username' => self::text($contact['username'] ?? null),
                    'language' => self::text($contact['language'] ?? null),
                    'blocked' => !empty($contact['blocked']),
                ];
            }
        } catch (Throwable) {
            $account = null;
        }

        // The customer record's language where the account names none
        if ($account !== null && $account->language === '') {
            $account->language = (string) $this->database->getValue(
                "SELECT `language_tag` FROM `#__cbx_users` WHERE `platform_user_id` = :account AND `language_tag` <> '' ORDER BY `id` LIMIT 1",
                ['account' => \is_scalar($account->id) ? (int) $account->id : 0]
            );
        }

        return $this->accounts[$key] = $account;
    }

    /**
     * @return int|string The account with that address, 0 for none (also where the host cannot look one up,
     *                    and when it fails)
     */
    #[LegacyName('ConfigboxApprovalRecipients::findAccountIdByEmail')]
    public function findIdByEmail(string $email): int|string
    {
        $email = \trim($email);

        if ($email === '') {
            return 0;
        }

        try {
            return $this->host->findIdByEmail($email);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Makes the next question ask the host again.
     */
    public function forget(): void
    {
        $this->accounts = [];
    }

    protected static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
