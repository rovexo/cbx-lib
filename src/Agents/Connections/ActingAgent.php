<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Connections;

use Rovexo\CbxCore\Api\Tokens\TokenRows;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The AI agent that acts in this request: the transport (MCP, the storefront API) hands over the token it
 * verified, and everything after it - the stamp on a quote or an order, the limits, the mails - reads who
 * that is here.
 *
 * Nobody's agent: a person in the shop, the back office, the catalogue without an account, and a token that
 * is bound to no customer.
 */
class ActingAgent
{
    /** @var array{tokenId: int, clientId: string, label: string, connectionKey: string, cbUserId: int}|null */
    protected ?array $agent = null;

    public function __construct(protected TokenRows $tokens, protected AgentConnections $connections)
    {
    }

    /**
     * @param object|null $token The token's row as PresentedTokens::verify() gave it; null for nobody's agent
     */
    #[LegacyName('ConfigboxAgentAccess::setActingAgent')]
    public function set(?object $token): void
    {
        if ($token === null || $this->tokens->getBoundCustomerId($token) <= 0) {
            $this->agent = null;

            return;
        }

        $values = new Row(\get_object_vars($token));

        // What the customer calls the agent ("Claude 2", "Purchasing bot"): it goes on the quotes and orders
        // the agent raises, and into the mails about them
        $label = $this->connections->getName($token);

        $this->agent = [
            'tokenId' => $values->int('id'),
            'clientId' => $values->string('client_id'),
            'label' => ($label !== '') ? $label : $values->string('name'),
            'connectionKey' => $this->tokens->getConnectionKey($token),
            'cbUserId' => $this->tokens->getBoundCustomerId($token),
        ];
    }

    /**
     * @return array{tokenId: int, clientId: string, label: string, connectionKey: string, cbUserId: int}|null
     *               null while nobody's agent acts
     */
    #[LegacyName('ConfigboxAgentAccess::getActingAgent')]
    public function get(): ?array
    {
        return $this->agent;
    }
}
