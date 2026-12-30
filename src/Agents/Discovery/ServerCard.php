<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Discovery;

use ConfigboxMcpHelper;
use KText;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * The MCP server card at /cbx-api/mcp/server-card: which server this is and where it answers, in the format of the MCP
 * extension "Server Card" (github.com/modelcontextprotocol/ext-server-card, still experimental).
 *
 * It names no tools and says nothing about signing in: the format leaves that to the server itself. The card at
 * /.well-known/mcp.json is CBX's own, older one (ConfigboxStorefrontCatalogHelper::getServerCard()).
 *
 * A store changes it with the event `onCbxServerCardBuilt(&$card)`, or replaces this class with
 * `CbxCustom\Agents\Discovery\ServerCard` in `<customization>/src/Agents/Discovery/`.
 */
class ServerCard
{
    public const MEDIA_TYPE = 'application/mcp-server-card+json';

    public const EVENT = 'onCbxServerCardBuilt';

    protected const SCHEMA = 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json';

    /** The format's limit for the title and the description. */
    protected const MAX_LENGTH = 100;

    public function __construct(protected DiscoveryAddresses $addresses, protected StoreRecords $stores, protected StoreChanges $changes)
    {
    }

    /**
     * @return array<array-key, mixed>
     */
    public function build(): array
    {
        $card = [
            '$schema' => static::SCHEMA,
            'name' => $this->addresses->getServerName(),
            'version' => $this->getVersion(),
            'title' => \mb_substr($this->getStoreName(), 0, static::MAX_LENGTH),
            'description' => \mb_substr($this->getDescription(), 0, static::MAX_LENGTH),
            'websiteUrl' => $this->addresses->getBase(),
            'remotes' => [
                [
                    'type' => 'streamable-http',
                    'url' => $this->addresses->getMcpUrl(),
                    'supportedProtocolVersions' => $this->getProtocolVersions(),
                ],
            ],
        ];

        return $this->changes->apply(static::EVENT, $card);
    }

    public function getStoreName(): string
    {
        $name = \trim(Row::of($this->stores->get())?->string('shopname') ?? '');

        return ($name !== '') ? $name : $this->addresses->getDomain();
    }

    public function getDescription(): string
    {
        return KText::_('CBX_AGENT_CARD_DESCRIPTION', 'Find and configure the products of this store.');
    }

    protected function getVersion(): string
    {
        return ConfigboxMcpHelper::getServerVersion();
    }

    /**
     * @return list<string> The newest first
     */
    protected function getProtocolVersions(): array
    {
        return \array_values(\array_filter(ConfigboxMcpHelper::getSupportedVersions(), 'is_string'));
    }
}
