<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Connections;

use ConfigboxAgentLogHelper;
use ConfigboxOauthHelper;
use KenedoObject;
use KenedoTimeHelper;
use Rovexo\CbxCore\Agents\Access\AgentActivity;
use Rovexo\CbxCore\Api\Tokens\TokenRows;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;

/**
 * What an agent may order by itself: the limits a customer set for one of their connections (per order and
 * per calendar month, net, in the base currency), and the limit that rides on the connection's tokens.
 *
 * The figure given on the consent card rides on the tokens. For a connection the customer made themselves it
 * is theirs to change: saving their limits takes it off the tokens and keeps it with the connection. A limit
 * the STORE put on a machine client, or on a token it made, stays where it is - the customer's limits apply
 * beside it, and the lower one counts.
 */
class ConnectionLimits
{
    public function __construct(
        protected Database $database,
        protected SchemaReader $schema,
        protected TokenRows $tokens,
        protected CurrencyRepository $currencies,
        protected AgentActivity $activity
    ) {
    }

    /**
     * @param string $connectionKey TokenRows::getConnectionKey()
     * @return array{perOrder: float|null, perMonth: float|null, exists: bool} What the customer set; exists
     *                                                                         says whether the connection
     *                                                                         has a row
     */
    #[LegacyName('ConfigboxAgentAccess::getConnectionLimits')]
    public function getOf(string $connectionKey): array
    {
        $limits = ['perOrder' => null, 'perMonth' => null, 'exists' => false];

        if ($connectionKey === '' || !$this->schema->hasTable('#__cbx_agent_connection')) {
            return $limits;
        }

        $row = $this->database->getRow('SELECT `order_limit_net`, `order_limit_month_net` FROM `#__cbx_agent_connection` WHERE `connection_key` = :key', ['key' => $connectionKey]);

        if ($row !== null) {
            $limits['exists'] = true;
            $limits['perOrder'] = ($row['order_limit_net'] !== null) ? (float) $row['order_limit_net'] : null;
            $limits['perMonth'] = ($row['order_limit_month_net'] !== null) ? (float) $row['order_limit_month_net'] : null;
        }

        return $limits;
    }

    /**
     * What a connection may order by itself, all told: the lower of what rides on the token and what the
     * customer set.
     *
     * @param object $token The token's row as PresentedTokens::verify() gave it
     * @return array{perOrder: float|null, perMonth: float|null} null is no limit
     */
    #[LegacyName('ConfigboxAgentAccess::getEffectiveLimits')]
    public function getEffective(object $token): array
    {
        $own = $this->getOf($this->tokens->getConnectionKey($token));
        $onToken = (new Row(\get_object_vars($token)))->raw('order_limit_net');

        // What is on the token and is no number is a limit all the same, never none: 1 when it holds something, else 0
        $tokenLimit = ($onToken === null) ? null : (\is_scalar($onToken) ? (float) $onToken : (($onToken === []) ? 0.0 : 1.0));

        $perOrder = $own['perOrder'];

        if ($tokenLimit !== null && ($perOrder === null || $tokenLimit < $perOrder)) {
            $perOrder = $tokenLimit;
        }

        return ['perOrder' => $perOrder, 'perMonth' => $own['perMonth']];
    }

    /**
     * The customer sets the limits of one of THEIR connections.
     *
     * @param int $tokenId The connection's handle on the page: its newest token
     * @param int $customerId The customer who sets them
     * @param float|null $perOrder Null is no limit; a number is one, never below 0
     * @param float|null $perMonth As $perOrder
     * @return bool Whether a connection of theirs was changed; false for a token that is not theirs
     */
    #[LegacyName('ConfigboxAgentAccess::saveConnectionLimits')]
    public function save(int $tokenId, int $customerId, ?float $perOrder, ?float $perMonth): bool
    {
        $row = $this->database->getRow(
            'SELECT `id`, `client_id`, `cb_user_id` FROM `#__cbx_api_tokens` WHERE `id` = :id AND `cb_user_id` = :user',
            ['id' => $tokenId, 'user' => $customerId]
        );

        if ($row === null || $customerId <= 0) {
            return false;
        }

        $perOrder = ($perOrder === null) ? null : \round(\max($perOrder, 0.0), 2);
        $perMonth = ($perMonth === null) ? null : \round(\max($perMonth, 0.0), 2);

        $clientId = (string) $row['client_id'];
        $token = new KenedoObject(['id' => (int) $row['id'], 'client_id' => $clientId, 'cb_user_id' => (int) $row['cb_user_id']]);

        $this->database->run(
            'INSERT INTO `#__cbx_agent_connection` (`connection_key`, `cb_user_id`, `order_limit_net`, `order_limit_month_net`, `updated_at`)
            VALUES (:key, :user, :order, :month, :now)
            ON DUPLICATE KEY UPDATE `order_limit_net` = VALUES(`order_limit_net`), `order_limit_month_net` = VALUES(`order_limit_month_net`), `updated_at` = VALUES(`updated_at`)',
            ['key' => $this->tokens->getConnectionKey($token), 'user' => $customerId, 'order' => $perOrder, 'month' => $perMonth, 'now' => $this->getNow()]
        );

        // The consent card's figure, of a connection the customer made: kept with the connection from now on
        if ($clientId !== '' && $this->isSelfRegistered($clientId)) {
            foreach (['#__cbx_api_tokens', '#__cbx_oauth_refresh_tokens'] as $table) {
                $this->database->run('UPDATE `' . $table . '` SET `order_limit_net` = NULL WHERE `client_id` = :client AND `cb_user_id` = :user', ['client' => $clientId, 'user' => $customerId]);
            }
        }

        $currency = (string) $this->currencies->getBase()?->code;

        $this->activity->logEvent('connection_limits_changed', (int) $row['id'], $customerId, [
            'order' => ($perOrder !== null) ? $this->formatAmount($perOrder, $currency) : '',
            'month' => ($perMonth !== null) ? $this->formatAmount($perMonth, $currency) : '',
        ]);

        return true;
    }

    /**
     * @return bool Whether the application registered itself: then the customer made the connection, not the
     *              store
     */
    public function isSelfRegistered(string $clientId): bool
    {
        return (bool) ConfigboxOauthHelper::isSelfRegisteredClientId($clientId);
    }

    /**
     * @return string The amount as the agent activity prints it
     */
    protected function formatAmount(float $amount, string $currencyCode): string
    {
        return (string) ConfigboxAgentLogHelper::formatAmount($amount, $currencyCode);
    }

    /**
     * @return string The time of the request, as the tables store it
     */
    protected function getNow(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }
}
