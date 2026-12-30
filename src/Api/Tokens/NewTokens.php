<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use KenedoSystemException;
use KenedoValidationException;
use Rovexo\CbxCore\Api\Keys\KeyHolder;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * Makes tokens. A token is given out in the clear once, when it is made: only the hash of its secret is kept
 * (TokenSecrets).
 */
class NewTokens
{
    /** How a key came about (`created_via`); '' is "not recorded": older keys, and the access tokens of the OAuth flow */
    public const VIA_BACKOFFICE = 'backoffice';

    public const VIA_CLI = 'cli';

    public const VIA_CUSTOMER = 'customer';

    public const VIA_SYSTEM = 'system';

    /** Made by an AI agent through the MCP tool cbx_create_api_key */
    public const VIA_AGENT = 'agent';

    /** The day migration 3.8.255 began to record who made a key: older back-office keys say "not recorded" */
    public const MAKER_RECORDED_SINCE = '2026-12-14';

    /** What a token may do when nobody said: read the catalog */
    public const DEFAULT_SCOPES = [TokenScopes::AREA_CATALOG . TokenScopes::SEPARATOR . TokenScopes::LEVEL_VIEW];

    public function __construct(
        protected Database $database,
        protected SchemaReader $schema,
        protected TokenScopes $scopes,
        protected ScopeLists $scopeLists,
        protected ScopeLicence $licence,
        protected TokenSecrets $secrets
    ) {
    }

    /**
     * Makes a token and gives it in the clear - the only time that is possible.
     *
     * WHO IT ACTS AS. A token bound to a customer exists to act as that one customer, so it may hold only
     * scopes that act as one person: a back-office token is never handed a customer. The other way round, a
     * token that writes on the storefront, orders, or reads a person's documents has to name its customer:
     * without one it would be the anonymous public tier, which shares one record and one cart.
     *
     * @param string $name Names the holder, for people: "staging importer"
     * @param array<array-key, mixed> $scopes Scopes as ScopeLists::normalise() takes them
     * @param string|null $expires Anything strtotime() reads ("2027-01-31", "+90 days"); null for a token
     *                             that never runs out
     * @param int $customerId The customer record the token acts as; 0 for nobody
     * @param float|null $orderLimitNet What the token may order by itself, net per order: above it an order
     *                                  waits for a person. Null is no limit. Any number is a limit, to the
     *                                  cent: zero (and less) lets the token order nothing by itself. An
     *                                  amount above zero that rounds to 0.00 is refused: nobody who writes
     *                                  0.004 means "may order nothing"
     * @param KeyHolder|null $holder Whom the key works for; null for a key of a customer, or of the store
     * @return array{id: int, token: string, name: string, scopes: list<string>, cb_user_id: int, expires: string|null, order_limit_net: float|null}
     * @throws KenedoValidationException For an order limit below a cent, no name, scopes that are refused, an
     *                                   area the licence lacks, a customer that is not there or does not go
     *                                   with the scopes, and an expiry that is no date
     * @throws KenedoSystemException When the database gives the row no id
     */
    #[LegacyName('ConfigboxApiTokenHelper::mint')]
    public function mint(string $name, array $scopes = self::DEFAULT_SCOPES, ?string $expires = null, int $customerId = 0, ?float $orderLimitNet = null, ?KeyHolder $holder = null): array
    {
        if ($orderLimitNet !== null && $orderLimitNet > 0.0 && \round($orderLimitNet, 2) <= 0.0) {
            throw new KenedoValidationException(
                'An order limit of ' . $orderLimitNet . ' is less than one cent and would be stored as 0.00, which lets the token order nothing by itself. Give an amount of 0.01 or more, or no limit.',
                [['field' => 'order_limit_net', 'label' => 'Order limit', 'message' => 'Less than one cent.']]
            );
        }

        $orderLimitNet = ($orderLimitNet === null) ? null : \round(\max($orderLimitNet, 0.0), 2);
        $name = \trim($name);

        if ($name === '') {
            throw new KenedoValidationException('A key needs a name, so it can be told apart from the others when it is time to revoke one.');
        }

        $holder ??= new KeyHolder(($customerId > 0) ? '' : KeyHolder::STORE);

        // "Everything" needs no list; what is ticked beside it (PHP code) is checked like any other
        $scopes = ($holder->holdsEverything && $scopes === []) ? [] : $this->scopeLists->normalise($scopes);

        $missingAddon = $this->licence->getMissingAddon($scopes);
        if ($missingAddon !== '') {
            throw new KenedoValidationException($this->licence->getAddonName($missingAddon) . ' is not part of this CBX licence, so a key for its area cannot be made. (addon_required: ' . $missingAddon . ')');
        }

        if ($customerId > 0) {
            $this->assertGoesWithCustomer($scopes, $customerId);
        }

        $writeScope = $this->scopes->of(TokenScopes::AREA_SHOP, TokenScopes::LEVEL_MANAGE);
        $orderScope = $this->scopes->of(TokenScopes::AREA_SHOP, TokenScopes::LEVEL_ORDER);

        if (\in_array($orderScope, $scopes, true) && $customerId <= 0) {
            throw new KenedoValidationException('A key with "' . $orderScope . '" buys in a customer\'s name, so it must be bound to that customer with --for-customer.');
        }

        if (\in_array($writeScope, $scopes, true) && $customerId <= 0) {
            throw new KenedoValidationException('A key with "' . $writeScope . '" configures and works a cart, so it must be bound to a customer with --for-customer. Without one it is the anonymous public tier, which is read-only.');
        }

        // The areas that read one person's documents: without a person there is nothing to read and nobody to read as
        foreach ($scopes as $scope) {
            $parsed = $this->scopes->parse($scope);
            if ($parsed !== null && $customerId <= 0 && \in_array($parsed[0], [TokenScopes::AREA_ACCOUNT, TokenScopes::AREA_COMPANY, TokenScopes::AREA_PARTNER], true)) {
                throw new KenedoValidationException('A key with "' . $scope . '" reads as one person, so it must be bound to a customer with --for-customer.');
            }
        }

        if ($expires !== null) {
            $expires = $this->toExpiry($expires);
        }

        $secret = $this->secrets->random();

        // One INSERT with the hash in it. The id is in the token and not in what is hashed, so there is
        // nothing to wait for: no row is ever left that shows as active and that no token can match
        $id = $this->database->insert(
            'INSERT INTO `#__cbx_api_tokens` (`name`, `token_hash`, `scopes`, `cb_user_id`, `created`, `expires`, `revoked`, `order_limit_net`, `kind`, `owner_account_id`, `holds_everything`, `contact_account_id`)
            VALUES (:name, :hash, :scopes, :customer, :created, :expires, 0, :limit, :kind, :owner, :everything, :contact)',
            [
                'name' => $name,
                'hash' => $this->secrets->hash($secret),
                'scopes' => \implode(',', $scopes),
                'customer' => $customerId,
                'created' => \gmdate('Y-m-d H:i:s'),
                'expires' => $expires,
                'limit' => $orderLimitNet,
                'kind' => $holder->kind,
                'owner' => $holder->ownerId,
                'everything' => $holder->holdsEverything ? 1 : 0,
                'contact' => $holder->contactId,
            ]
        );

        if ($id <= 0) {
            throw new KenedoSystemException('The API token row could not be created.');
        }

        return [
            'id' => $id,
            'token' => $this->secrets->toToken($id, $secret),
            'name' => $name,
            'scopes' => $scopes,
            'cb_user_id' => $customerId,
            'expires' => $expires,
            'order_limit_net' => $orderLimitNet,
        ];
    }

    /**
     * Makes an ACCESS TOKEN of the OAuth flow: what the OAuth helper hands back at the end of the
     * authorization-code flow. Unlike a token somebody makes to last, it
     *
     *   - is short-lived (the flow uses an hour), so that a leaked one runs out;
     *   - carries the resource it is for (`audience`) and the client it was issued to, so that the resource
     *     server can tell a token that was issued for it from one for another service of the same issuer;
     *   - always names its customer.
     *
     * The flow has checked the scopes and the customer, and they are checked here once more, as for every
     * other token of a customer (mint()): the scopes are made the list that is stored (the mix of the two sides
     * is refused as everywhere), every one of them has to act as one person (storefront, account, partner), and
     * the customer has to be there.
     *
     * @param string $name A label for people (the flow uses the client's name)
     * @param array<array-key, mixed> $scopes
     * @param int $customerId The customer record the token acts as
     * @param string $audience The address of the resource the token is for
     * @param string $clientId The OAuth client it is issued to
     * @param int $ttlSeconds How long it lives
     * @return array{token: string, expires: string}
     * @throws KenedoSystemException For no customer: without one an agent would see the public prices in
     *                               the place of the customer's, and nothing would say so
     * @throws KenedoValidationException For scopes that are refused, scopes of the back office, and a customer
     *                                   that is not there
     */
    #[LegacyName('ConfigboxApiTokenHelper::mintForOauth')]
    public function mintForOauth(string $name, array $scopes, int $customerId, string $audience, string $clientId, int $ttlSeconds): array
    {
        if ($customerId <= 0) {
            throw new KenedoSystemException('An OAuth access token must be bound to a customer.');
        }

        $scopes = $this->scopeLists->normalise($scopes);
        $this->assertGoesWithCustomer($scopes, $customerId);

        $expires = \gmdate('Y-m-d H:i:s', \time() + $ttlSeconds);
        $secret = $this->secrets->random();

        $id = $this->database->insert(
            'INSERT INTO `#__cbx_api_tokens` (`name`, `token_hash`, `scopes`, `cb_user_id`, `audience`, `client_id`, `created`, `expires`, `revoked`)
            VALUES (:name, :hash, :scopes, :customer, :audience, :client, :created, :expires, 0)',
            [
                'name' => $name,
                'hash' => $this->secrets->hash($secret),
                'scopes' => \implode(',', $scopes),
                'customer' => $customerId,
                'audience' => $audience,
                'client' => $clientId,
                'created' => \gmdate('Y-m-d H:i:s'),
                'expires' => $expires,
            ]
        );

        if ($id <= 0) {
            throw new KenedoSystemException('The access token could not be created.');
        }

        return ['token' => $this->secrets->toToken($id, $secret), 'expires' => $expires];
    }

    /**
     * Notes how a key came about and, for the back office, who made it. Called right after the key is made
     * by everything that makes a KEY: the back office, the console, the customer area, a system access. Not
     * for the hourly access tokens of the OAuth flow, which are sign-ins of a connection and no keys.
     *
     * @param string $via One of the VIA_ constants
     * @param int $userId The back-office user's account, for VIA_BACKOFFICE
     */
    #[LegacyName('ConfigboxApiTokenHelper::recordMaker')]
    public function recordMaker(int $id, string $via, int $userId = 0): void
    {
        // Not every installation has the columns yet while its migrations still run
        if (!$this->schema->hasColumn('#__cbx_api_tokens', 'created_via')) {
            return;
        }

        $this->database->run(
            'UPDATE `#__cbx_api_tokens` SET `created_via` = :via, `created_by_user_id` = :user WHERE `id` = :id',
            ['via' => $via, 'user' => \max(0, $userId), 'id' => $id]
        );
    }

    /**
     * A token bound to a customer acts as that one customer: every scope has to act as one person, and the
     * customer has to be there.
     *
     * @param list<string> $scopes The list as it is stored
     * @throws KenedoValidationException
     */
    protected function assertGoesWithCustomer(array $scopes, int $customerId): void
    {
        foreach ($scopes as $scope) {
            if (!$this->scopes->actsAsOnePerson($scope)) {
                throw new KenedoValidationException(
                    'A key bound to a customer (cb_user_id ' . $customerId . ') may hold only permissions of a customer - it exists to shop as that one customer. Got "' . $scope . '".'
                );
            }
        }

        if (!$this->database->getValue('SELECT `id` FROM `#__cbx_users` WHERE `id` = :id', ['id' => $customerId])) {
            throw new KenedoValidationException('No ConfigBox customer has id ' . $customerId . '.');
        }
    }

    /**
     * An expiry as somebody wrote it, as the UTC date and time the column holds.
     *
     * @throws KenedoValidationException For what strtotime() cannot read
     */
    protected function toExpiry(string $expires): string
    {
        $timestamp = \strtotime($expires);

        if ($timestamp === false) {
            throw new KenedoValidationException(
                'Could not read "' . $expires . '" as a date. Try an ISO date (2027-01-31) or a relative one (+90 days).',
                [['field' => 'expires', 'label' => 'Expires', 'message' => 'Not a readable date.']]
            );
        }

        if ($timestamp <= $this->getNow()) {
            throw new KenedoValidationException(
                '"' . $expires . '" is in the past: the token would never work. Give a date to come, or none for a token that lasts.',
                [['field' => 'expires', 'label' => 'Expires', 'message' => 'In the past.']]
            );
        }

        return \gmdate('Y-m-d H:i:s', $timestamp);
    }

    protected function getNow(): int
    {
        return \time();
    }
}
