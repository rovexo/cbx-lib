<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use ConfigboxMachineAccess;
use ConfigboxOauthHelper;
use KenedoNotFoundException;
use KenedoValidationException;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * Revokes tokens. A revoked token stays as a row with a flag, so that "which token was that, and when did we
 * turn it off" can be answered after an incident. It is made usable again only by making a new one.
 *
 * WHO REVOKED IT is kept with the flag, the first time only - revoking a revoked token again changes nothing:
 * `revoked_at`, `revoked_by` (one of the BY_ constants), `revoked_by_user_id` (for the store the back-office
 * user's account, otherwise the customer record) and the store's reason, which the key's owner reads.
 */
class TokenRevocation
{
    public const BY_STORE = 'store';

    public const BY_OWNER = 'owner';

    public const BY_COMPANY_ADMIN = 'company_admin';

    public function __construct(protected Database $database, protected SchemaReader $schema, protected TokenRows $rows)
    {
    }

    /**
     * Revokes a token, and for a token of the OAuth flow the whole connection it belongs to
     * (TokenRows::getConnectionKey()): revoking the row alone would leave the refresh token that renews it,
     * or the machine client that asks again. Whoever revokes an assistant's token means the assistant, not
     * the hour that token had left.
     *
     * @param string $by One of the BY_ constants
     * @param int $byUserId 0 when nobody is known (the console)
     * @param string $reason From the store, optional
     * @throws KenedoNotFoundException For a token that is not there
     */
    #[LegacyName('ConfigboxApiTokenHelper::revoke')]
    public function revoke(int $id, string $by = self::BY_STORE, int $byUserId = 0, string $reason = ''): void
    {
        $row = Row::of($this->database->getRow('SELECT `id`, `client_id`, `cb_user_id` FROM `#__cbx_api_tokens` WHERE `id` = :id', ['id' => $id]));

        if ($row === null) {
            throw KenedoNotFoundException::forRecord('API token', $id);
        }

        $this->markRevoked($id, $by, $byUserId, $reason);

        if ($row->string('client_id') !== '') {
            $this->endConnection($row->string('client_id'), $row->int('cb_user_id'));
        }
    }

    /**
     * Sets the flag and notes who did it - on a token that is not revoked yet, so that the facts of the first
     * time stay. The flag is set either way.
     *
     * For what sets the flag without ending a connection (the "Revoked" box of the key's form, whose key has
     * no client). Everything else calls revoke().
     *
     * @param string $reason Kept without spaces around it, up to 500 characters
     */
    #[LegacyName('ConfigboxApiTokenHelper::markRevoked')]
    public function markRevoked(int $id, string $by = self::BY_STORE, int $byUserId = 0, string $reason = ''): void
    {
        // Not every installation has the columns yet while its migrations still run
        if (!$this->schema->hasColumn('#__cbx_api_tokens', 'revoked_by')) {
            $this->database->run('UPDATE `#__cbx_api_tokens` SET `revoked` = 1 WHERE `id` = :id', ['id' => $id]);
            return;
        }

        // MySQL assigns from left to right: the columns of who and why read `revoked` before it is set
        $this->database->run(
            'UPDATE `#__cbx_api_tokens` SET
                `revoked_at` = IF(`revoked` = 1, `revoked_at`, :now),
                `revoked_by` = IF(`revoked` = 1, `revoked_by`, :by),
                `revoked_by_user_id` = IF(`revoked` = 1, `revoked_by_user_id`, :user),
                `revoke_reason` = IF(`revoked` = 1, `revoke_reason`, :reason),
                `revoked` = 1
            WHERE `id` = :id',
            [
                'now' => \gmdate('Y-m-d H:i:s'),
                'by' => $by,
                'user' => \max(0, $byUserId),
                'reason' => \mb_substr(\trim($reason), 0, 500),
                'id' => $id,
            ]
        );
    }

    /**
     * The store revokes a key: the back office's Revoke, the console's `cbx:key:revoke` and the MCP
     * tool cbx_revoke_api_key.
     *
     * The key of a system access is one credential of the access's OAuth client; revoking it alone would
     * leave an access that says "active" and cannot sign in. For such a key the ACCESS is ended, as the
     * System accesses screen does it (the client, the PunchOut account and the system's place in the company
     * go, the customer is told by e-mail). Who and why is noted on the key first: ending the access revokes
     * the token too, and the first facts stay.
     *
     * @param int $byUserId The back-office user's account; 0 when nobody is known (the console, an agent's token)
     * @param string $reason The key's owner reads it
     * @return array{id: int, name: string, revoked: bool, endedSystemAccess: bool} revoked is false for a key
     *                                                                              that did not work any more anyway
     * @throws KenedoNotFoundException For a token that is not there
     */
    #[LegacyName('ConfigboxApiTokenHelper::revokeAsStore')]
    public function revokeAsStore(int $id, int $byUserId = 0, string $reason = ''): array
    {
        $values = $this->database->getRow(
            'SELECT t.`id`, t.`name`, t.`revoked`, t.`expires`, m.`id` AS `access_id`
            FROM `#__cbx_api_tokens` AS t
            LEFT JOIN `#__cbx_machine_access` AS m ON m.`api_key_token_id` = t.`id`
            WHERE t.`id` = :id',
            ['id' => $id]
        );

        if ($values === null) {
            throw KenedoNotFoundException::forRecord('API token', $id);
        }

        $row = new Row($values);
        $name = $row->string('name');

        if ($row->int('revoked') === 1 || $this->rows->hasExpired((object) $values)) {
            return ['id' => $id, 'name' => $name, 'revoked' => false, 'endedSystemAccess' => false];
        }

        if ($row->int('access_id') !== 0) {
            $this->markRevoked($id, self::BY_STORE, $byUserId, $reason);
            $this->endSystemAccess($row->int('access_id'));

            return ['id' => $id, 'name' => $name, 'revoked' => true, 'endedSystemAccess' => true];
        }

        $this->revoke($id, self::BY_STORE, $byUserId, $reason);

        return ['id' => $id, 'name' => $name, 'revoked' => true, 'endedSystemAccess' => false];
    }

    /**
     * Ends every credential an OAuth client holds for a customer. The OAuth helper is not moved yet.
     */
    protected function endConnection(string $clientId, int $customerId): void
    {
        ConfigboxOauthHelper::endConnection($clientId, $customerId);
    }

    /**
     * Ends a system access as the store. One that has ended already is left as it is: the key is revoked,
     * nothing else is left to end. The class of the system accesses is not moved yet.
     */
    protected function endSystemAccess(int $accessId): void
    {
        try {
            ConfigboxMachineAccess::revoke($accessId, 'store');
        } catch (KenedoValidationException) {
            // The access had ended already
        }
    }
}
