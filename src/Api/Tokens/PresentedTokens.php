<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use KenedoObject;
use KLog;
use Rovexo\CbxCore\Api\Keys\KeyHolder;
use Rovexo\CbxCore\Api\Keys\KeyRights;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\OpenResets;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Throwable;

/**
 * A token that somebody presents: is it one of ours, and may it still be used.
 */
class PresentedTokens
{
    public function __construct(protected Database $database, protected TokenSecrets $secrets, protected TokenRows $rows, protected BoundCustomers $boundCustomers, protected KeyRights $keyRights, protected OpenResets $resets)
    {
    }

    /**
     * Checks a presented token and gives the row it belongs to.
     *
     * EVERY FAILURE IS THE SAME ANSWER: null, and nothing about which check failed. Whoever learns "that id
     * exists but the secret is wrong" has learned that the id exists, the first half of a credential. No
     * token of ours, an unknown one, a wrong secret, a revoked and an expired token and the token of a
     * customer who may not act in the shop (BoundCustomers) are one answer. So are the server key, which works on
     * the command line only, and a key whose owner may do nothing any more.
     *
     * The scopes of a personal or store key are what it may do NOW (KeyRights): a right taken from its owner is gone
     * with the next request.
     *
     * @param string $token The bearer token as it was presented
     * @return KenedoObject|null The row of #__cbx_api_tokens (every value a text), with the columns
     *                           the API reads on every request; null when the token cannot be used
     */
    #[LegacyName('ConfigboxApiTokenHelper::verify')]
    public function verify(string $token): ?KenedoObject
    {
        $row = $this->find($token);

        if ($row === null || $row->string('kind') === KeyHolder::SERVER) {
            return null;
        }

        $values = $row->all();

        if ($row->string('kind') === KeyHolder::PERSONAL || $row->string('kind') === KeyHolder::STORE) {
            $permissions = $this->keyRights->getPermissions($row);

            if ($permissions === []) {
                return null;
            }

            $values['scopes'] = \implode(',', $permissions);
        }

        return new KenedoObject($values);
    }

    /**
     * The row of a key somebody gave to a command on this server: any key of the store or its staff that works.
     */
    public function findOnServer(string $token): ?Row
    {
        $row = $this->find($token);

        return ($row !== null && \in_array($row->string('kind'), [KeyHolder::SERVER, KeyHolder::PERSONAL, KeyHolder::STORE], true)) ? $row : null;
    }

    /**
     * The row of a token that is ours, not revoked, not run out, and whose customer may act.
     */
    protected function find(string $token): ?Row
    {
        $parts = $this->secrets->split($token);

        if ($parts === null) {
            return null;
        }

        // `kind`, `level` and `allowed_ips` say whether this is a customer's own key and what it may do
        $values = $this->database->getRow(
            'SELECT `id`, `name`, `token_hash`, `scopes`, `cb_user_id`, `audience`, `client_id`, `created`, `expires`, `last_used`, `revoked`, `order_limit_net`,
                `kind`, `level`, `allowed_ips`, `issued_by_user_id`, `owner_account_id`, `holds_everything`, `contact_account_id`
            FROM `#__cbx_api_tokens`
            WHERE `id` = :id',
            ['id' => $parts['id']]
        );

        if ($values === null) {
            return null;
        }

        // hash_equals() and not ===: a comparison that stops at the first byte that differs tells by its time
        // how much of a guess was right
        if (!\hash_equals((string) $values['token_hash'], $this->secrets->hash($parts['secret']))) {
            return null;
        }

        if ((int) $values['revoked'] === 1) {
            return null;
        }

        if ($this->rows->hasExpired(new KenedoObject($values))) {
            return null;
        }

        // The customer it acts for is gone, blocked or suspended: their keys and agents stop with them
        $customerId = (int) $values['cb_user_id'];

        if ($customerId > 0 && !$this->boundCustomers->mayAct($customerId)) {
            return null;
        }

        // The owner's device was stolen: their keys and apps rest until the sign-in is set up again
        $token = new Row($values);

        if ($token->int('owner_account_id') > 0 && $this->resets->isStaffPaused($token->int('owner_account_id'))) {
            return null;
        }

        return $token;
    }

    /**
     * Notes that a token was used. Never fails: a time that cannot be written must not fail the request the
     * caller made. It is the only statement that writes on the way of a request that reads.
     */
    #[LegacyName('ConfigboxApiTokenHelper::touch')]
    public function touch(int $id): void
    {
        try {
            $this->database->run(
                'UPDATE `#__cbx_api_tokens` SET `last_used` = :now WHERE `id` = :id',
                ['now' => \gmdate('Y-m-d H:i:s'), 'id' => $id]
            );
        } catch (Throwable $failure) {
            KLog::log('Could not record API token usage for token ' . $id . ': ' . $failure->getMessage(), 'error');
        }
    }
}
