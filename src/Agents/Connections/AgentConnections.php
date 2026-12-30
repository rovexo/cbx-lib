<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Connections;

use ConfigboxOauthHelper;
use KenedoObject;
use KenedoTimeHelper;
use KText;
use Rovexo\CbxCore\Api\Tokens\TokenRows;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * The connections of customers' AI agents (`#__cbx_agent_connection`): one row per agent acting for a
 * customer, with the name the customer calls it.
 *
 * An access token is no connection - an agent renews its token every hour. The connection is what stays
 * (TokenRows::getConnectionKey()), and what the customer names, limits and turns off.
 *
 * Every token that is bound to a customer has a connection: it is made, with a default name, the first time
 * it is asked for. The default name is the application's own name (or the name the store gave a key it made);
 * where the account has an agent of that name already, a number follows ("Claude 2"). It is written once, so
 * the numbers never shift when a connection is turned off.
 *
 * A connection read in this request is kept for it; forgetOne() lets go of one after it changed.
 */
class AgentConnections
{
    /** How long a connection's name can be */
    public const NAME_MAX_LENGTH = 100;

    /** The columns of a connection that are numbers */
    protected const NUMBERS = ['id', 'cb_user_id'];

    /** @var array<string, KenedoObject> By connection key */
    protected array $connections = [];

    public function __construct(protected Database $database, protected SchemaReader $schema, protected TokenRows $tokens)
    {
    }

    /**
     * The connection a token belongs to, made when it is not there yet.
     *
     * @param object|null $token A token's row: its id, name, client_id and cb_user_id are read
     * @return KenedoObject|null id, connection_key, cb_user_id, name, order_limit_net, order_limit_month_net;
     *                           null for a token that is bound to nobody, and before the table is there
     */
    #[LegacyName('ConfigboxAgentAccess::ensureConnection')]
    public function ensure(?object $token): ?KenedoObject
    {
        $customerId = ($token !== null) ? (new Row(\get_object_vars($token)))->int('cb_user_id') : 0;

        if ($token === null || $customerId <= 0 || !$this->schema->hasColumn('#__cbx_agent_connection', 'name')) {
            return null;
        }

        $key = $this->tokens->getConnectionKey($token);

        if (isset($this->connections[$key]) && Row::of($this->connections[$key])?->raw('name') !== null) {
            return $this->connections[$key];
        }

        $connection = $this->read($key);
        $name = Row::of($connection)?->stringOrNull('name');

        if ($name === null || \trim($name) === '') {
            $this->database->run(
                "INSERT INTO `#__cbx_agent_connection` (`connection_key`, `cb_user_id`, `name`, `updated_at`) VALUES (:key, :user, :name, :now)
                ON DUPLICATE KEY UPDATE `name` = IF(`name` IS NULL OR `name` = '', VALUES(`name`), `name`)",
                ['key' => $key, 'user' => $customerId, 'name' => $this->makeDefaultName($token, $customerId), 'now' => $this->getNow()]
            );

            $connection = $this->read($key);
        }

        if ($connection !== null) {
            $this->connections[$key] = $connection;
        }

        return $connection;
    }

    /**
     * @return string What the customer calls the connection of the token; '' for a token bound to nobody
     */
    #[LegacyName('ConfigboxAgentAccess::getConnectionName')]
    public function getName(?object $token): string
    {
        return (string) Row::of($this->ensure($token))?->string('name');
    }

    /**
     * The names of connections by their key: for lists that carry the key (the agent activity).
     *
     * @param array<array-key, mixed> $keys Connection keys; what is no text is left out
     * @return array<string, string> Key => name, for those that have one
     */
    #[LegacyName('ConfigboxAgentAccess::getConnectionNames')]
    public function getNames(array $keys): array
    {
        $wanted = [];

        foreach ($keys as $key) {
            if ((\is_scalar($key) || $key instanceof \Stringable) && (string) $key !== '' && (string) $key !== '0') {
                $wanted[(string) $key] = (string) $key;
            }
        }

        if (!$wanted || !$this->schema->hasColumn('#__cbx_agent_connection', 'name')) {
            return [];
        }

        $rows = $this->database->getRows(
            "SELECT `connection_key`, `name` FROM `#__cbx_agent_connection` WHERE `connection_key` IN (:keys) AND `name` IS NOT NULL AND `name` != ''",
            ['keys' => \array_values($wanted)]
        );

        $names = [];

        foreach ($rows as $row) {
            $names[(string) $row['connection_key']] = (string) $row['name'];
        }

        return $names;
    }

    /**
     * The keys of connections named by the ids of their rows - of one customer when one is given. What
     * `agents[]=<id>` in the address of an activity list stands for.
     *
     * @param array<array-key, mixed> $ids Row ids; what is no number is left out
     * @param int $customerId The customer whose connections they have to be; 0 for anybody's (the back office)
     * @return array<int, string> Id => connection key
     */
    #[LegacyName('ConfigboxAgentAccess::getConnectionKeysForIds')]
    public function getKeysOfIds(array $ids, int $customerId = 0): array
    {
        $wanted = [];

        foreach ($ids as $id) {
            if (\is_scalar($id) && (int) $id !== 0) {
                $wanted[(int) $id] = (int) $id;
            }
        }

        if (!$wanted || !$this->schema->hasTable('#__cbx_agent_connection')) {
            return [];
        }

        $values = ['ids' => \array_values($wanted)];
        $scope = '';

        if ($customerId > 0) {
            $scope = ' AND `cb_user_id` = :user';
            $values['user'] = $customerId;
        }

        $keys = [];

        foreach ($this->database->getRows('SELECT `id`, `connection_key` FROM `#__cbx_agent_connection` WHERE `id` IN (:ids)' . $scope, $values) as $row) {
            $keys[(int) $row['id']] = (string) $row['connection_key'];
        }

        return $keys;
    }

    /**
     * Lets go of a connection as it was read in this request, after it changed.
     */
    #[LegacyName('ConfigboxAgentAccess::forgetConnection')]
    public function forgetOne(string $connectionKey): void
    {
        unset($this->connections[$connectionKey]);
    }

    protected function read(string $key): ?KenedoObject
    {
        $row = $this->database->getRow(
            'SELECT `id`, `connection_key`, `cb_user_id`, `name`, `order_limit_net`, `order_limit_month_net` FROM `#__cbx_agent_connection` WHERE `connection_key` = :key',
            ['key' => $key]
        );

        if ($row === null) {
            return null;
        }

        $connection = new KenedoObject();

        foreach ($row as $column => $value) {
            $connection->{$column} = ($value !== null && \in_array($column, static::NUMBERS, true)) ? (int) $value : $value;
        }

        return $connection;
    }

    /**
     * @return string The application's name, or the name of the store's key, with a number where the account
     *                has a connection of that name already
     */
    protected function makeDefaultName(object $token, int $customerId): string
    {
        $values = new Row(\get_object_vars($token));
        $clientId = \trim($values->string('client_id'));

        if ($clientId !== '') {
            $base = $this->getApplicationName($clientId, $values->string('name'));
        } else {
            // A key the store made: the name the store gave it
            $base = \trim((string) \preg_replace('/\s+/u', ' ', \strip_tags($values->string('name'))));

            if ($base === '') {
                $base = \sprintf(KText::_('AGENT_NAME_KEY', 'Access key %s'), '#' . $values->int('id'));
            }
        }

        $base = \mb_substr($base, 0, self::NAME_MAX_LENGTH - 4);

        $taken = \array_map('\strval', $this->database->getColumn('SELECT LOWER(`name`) FROM `#__cbx_agent_connection` WHERE `cb_user_id` = :user AND `name` IS NOT NULL', ['user' => $customerId]));

        $name = $base;
        $number = 1;

        while (\in_array(\mb_strtolower($name), $taken, true)) {
            $number++;
            $name = $base . ' ' . $number;
        }

        return $name;
    }

    /**
     * @param string $tokenName What the token is called, for a client that is not registered any more
     * @return string What the application calls itself, made safe to show; never empty
     */
    protected function getApplicationName(string $clientId, string $tokenName): string
    {
        $client = Row::of(ConfigboxOauthHelper::getClient($clientId) ?: null);

        return (string) ConfigboxOauthHelper::sanitiseClientName(($client !== null) ? $client->string('client_name') : $tokenName);
    }

    /**
     * @return string The time of the request, as the tables store it
     */
    protected function getNow(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }
}
