<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * What a token's row says: the customer it acts as, the connection it belongs to, its scopes, whether it has
 * run out. For a row as PresentedTokens::verify() or TokenList::getAll() gives it.
 */
class TokenRows
{
    public function __construct(protected ScopeGrants $grants)
    {
    }

    /**
     * @return int The customer record a token acts as; 0 for a token bound to nobody
     */
    #[LegacyName('ConfigboxApiTokenHelper::getBoundUserId')]
    public function getBoundCustomerId(object $row): int
    {
        return (new Row(\get_object_vars($row)))->int('cb_user_id');
    }

    /**
     * The CONNECTION a token belongs to, as a text that stays the same.
     *
     * An access token is no connection: an assistant renews its token every hour, a machine client fetches a
     * new one when it likes. What is meant to hold for "this assistant acting for this customer" (the
     * customer's limits, the request limit, an idempotency key) is therefore kept by the pair client and
     * customer: every access and refresh token one OAuth client holds for one customer. A token the store made
     * by hand has no client: it is a connection by itself.
     *
     * @return string "client:<client id>|user:<customer id>", or "token:<id>"
     */
    #[LegacyName('ConfigboxApiTokenHelper::getConnectionKey')]
    public function getConnectionKey(object $row): string
    {
        $values = new Row(\get_object_vars($row));
        $clientId = $values->string('client_id');

        if ($clientId !== '') {
            return 'client:' . $clientId . '|user:' . $values->int('cb_user_id');
        }

        return 'token:' . $values->int('id');
    }

    /**
     * @return string The resource a token was issued for; '' for a token that the OAuth flow did not issue
     */
    #[LegacyName('ConfigboxApiTokenHelper::getAudience')]
    public function getAudience(object $row): string
    {
        return (new Row(\get_object_vars($row)))->string('audience');
    }

    /**
     * The scopes a row carries, as a list (the column holds them with commas between).
     *
     * @return list<string>
     */
    #[LegacyName('ConfigboxApiTokenHelper::getScopes')]
    public function getScopes(object $row): array
    {
        return \array_values(\array_filter(\array_map('trim', \explode(',', (new Row(\get_object_vars($row)))->string('scopes')))));
    }

    /**
     * Whether a row's scopes cover a scope.
     */
    #[LegacyName('ConfigboxApiTokenHelper::hasScope')]
    public function hasScope(object $row, string $scope): bool
    {
        return $this->grants->includes($this->getScopes($row), $scope);
    }

    /**
     * Whether a row is past its expiry. Both sides are UTC: the column is written in UTC, and a comparison in
     * local time would move every expiry by the server's offset.
     *
     * @return bool False for a row without an expiry; true also for an expiry that is no time
     */
    #[LegacyName('ConfigboxApiTokenHelper::hasExpired')]
    public function hasExpired(object $row): bool
    {
        $expires = (new Row(\get_object_vars($row)))->raw('expires');

        // Nothing, '', 0 and '0' are no expiry, and so is the date the database writes for none
        if (!$expires || $expires === '0000-00-00 00:00:00') {
            return false;
        }

        // What is no text cannot be a time: it has run out
        if (!\is_scalar($expires)) {
            return true;
        }

        $at = \strtotime($expires . ' UTC');

        return $at === false || $at < $this->getTime();
    }

    /**
     * @return int Now, in seconds since 1970
     */
    protected function getTime(): int
    {
        return \time();
    }
}
