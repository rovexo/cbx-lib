<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Connections;

use ConfigboxAgentPermission;
use ConfigboxApiActivityHelper;
use KenedoObject;
use KText;
use Rovexo\CbxCore\Api\Tokens\TokenRows;
use Rovexo\CbxCore\Api\Tokens\TokenScopes;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use stdClass;

/**
 * A customer's AI agents as their account page and the partner area list them: each connection with its
 * name, its limits and what it may do.
 */
class CustomerConnections
{
    /** ConfigboxAgentPermission's level "quotes": the highest a connection has whose token cannot order */
    protected const LEVEL_QUOTES = 'quotes';

    /** ConfigboxAgentPermission's level "orders" */
    protected const LEVEL_ORDERS = 'orders';

    public function __construct(
        protected Database $database,
        protected SchemaReader $schema,
        protected TokenRows $tokens,
        protected TokenScopes $scopes,
        protected AgentConnections $connections,
        protected ConnectionLimits $limits
    ) {
    }

    /**
     * @return list<stdClass> The connections as the token list has them (id, name, scopes, client_id, created,
     *                      expires, last_used, revoked, self_named), each with:
     *                      name - what the customer calls it; app_name - the application's (or the key's)
     *                      own name; connection_id and connection_key - its row and its key;
     *                      limit_order, limit_month - the customer's limits (float|null);
     *                      store_limit - a limit of the store that the customer cannot lift (float|null);
     *                      may_order - whether its token carries the right to order;
     *                      permission - level (in force), chosen, max, why;
     *                      named - whether the customer gave it its name
     */
    #[LegacyName('ConfigboxAgentAccess::getConnections')]
    public function getOf(int $customerId): array
    {
        $connections = $this->getTokenConnections($customerId);
        $orderScope = $this->scopes->of(TokenScopes::AREA_SHOP, TokenScopes::LEVEL_ORDER);
        $hasNamedAt = $connections && $this->schema->hasColumn('#__cbx_agent_connection', 'named_at');

        foreach ($connections as $connection) {
            $listed = new Row(\get_object_vars($connection));
            $row = $this->database->getRow('SELECT `id`, `client_id`, `cb_user_id`, `order_limit_net` FROM `#__cbx_api_tokens` WHERE `id` = :id', ['id' => $listed->int('id')]);

            if ($row === null) {
                continue;
            }

            $clientId = (string) $row['client_id'];
            $token = new KenedoObject(['id' => (int) $row['id'], 'client_id' => $clientId, 'cb_user_id' => (int) $row['cb_user_id'], 'name' => $listed->string('name')]);

            // Its row and its name: what the customer calls it, the application's own name beside it
            $own = Row::of($this->connections->ensure($token));
            $connection->app_name = $listed->string('name');
            $connection->connection_id = ($own !== null) ? $own->int('id') : 0;
            $connection->name = ($own !== null && \trim($own->string('name')) !== '') ? $own->string('name') : $listed->string('name');

            $key = $this->tokens->getConnectionKey($token);
            $limits = $this->limits->getOf($key);
            $tokenLimit = ($row['order_limit_net'] !== null) ? (float) $row['order_limit_net'] : null;
            $ownedByCustomer = ($clientId !== '' && $this->limits->isSelfRegistered($clientId));

            // A figure from the consent card shows as the customer's own until they change it
            $connection->limit_order = $limits['perOrder'] ?? ($ownedByCustomer ? $tokenLimit : null);
            $connection->limit_month = $limits['perMonth'];
            $connection->store_limit = $ownedByCustomer ? null : $tokenLimit;
            $connection->may_order = \str_contains($listed->string('scopes'), $orderScope);

            // What it may do: the level in force, the customer's choice, the ceiling and why the levels above
            // it are not there. Ordering also needs the token to carry it: a key the store made without it
            // cannot order, whatever is chosen
            $connection->connection_key = $key;
            $permission = $this->getPermission($key, $customerId);

            if (!$connection->may_order && $this->getRank($permission['max'] ?? null) > $this->getRank(self::LEVEL_QUOTES)) {
                $permission['max'] = self::LEVEL_QUOTES;
                $why = \is_array($permission['why'] ?? null) ? $permission['why'] : [];
                $why[self::LEVEL_ORDERS] = KText::_('AGENT_LEVEL_WHY_KEY_NO_ORDERS', 'This access was set up without the right to order. Connect the agent again to give it that right.');
                $permission['why'] = $why;
                $permission['level'] = $this->getLower($permission['level'] ?? null, self::LEVEL_QUOTES);
            }

            $connection->permission = $permission;

            // Whether the customer named it (on the consent card or on the page): the page asks for a name
            // until then
            $connection->named = false;

            if ($own !== null && $hasNamedAt) {
                $connection->named = ($this->database->getValue('SELECT `named_at` FROM `#__cbx_agent_connection` WHERE `id` = :id', ['id' => $own->int('id')]) !== null);
            }
        }

        return $connections;
    }

    /**
     * @return list<stdClass> The customer's connections as the token list has them, the newest first
     */
    protected function getTokenConnections(int $customerId): array
    {
        $connections = [];

        foreach ((array) ConfigboxApiActivityHelper::getConnectionsForCustomer($customerId) as $connection) {
            if ($connection instanceof stdClass) {
                $connections[] = $connection;
            }
        }

        return $connections;
    }

    /**
     * @return array<array-key, mixed> level (in force), chosen, max, why
     */
    protected function getPermission(string $connectionKey, int $customerId): array
    {
        return (array) ConfigboxAgentPermission::getForConnection($connectionKey, $customerId);
    }

    /**
     * @return int How far a level of ConfigboxAgentPermission reaches
     */
    protected function getRank(mixed $level): int
    {
        return \is_scalar($level) ? (int) ConfigboxAgentPermission::getRank((string) $level) : 0;
    }

    /**
     * @return mixed The lower of two levels of ConfigboxAgentPermission
     */
    protected function getLower(mixed $level, string $other): mixed
    {
        return ($this->getRank($level) <= $this->getRank($other)) ? $level : $other;
    }
}
