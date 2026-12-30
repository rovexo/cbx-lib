<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Discovery;

use KLog;

/**
 * /.well-known/ai-catalog.json: what this website offers to assistants, in the format of Agentic Resource Discovery
 * (ARD 1.0, github.com/ards-project/ard-spec). One entry: the storefront's MCP server, by its server card.
 *
 * It says only what everybody may see. The back office's MCP server is not in it.
 *
 * A store changes the entry, adds others or takes it out with the event `onCbxAiCatalogBuilt(&$catalog)`, or replaces
 * this class with `CbxCustom\Agents\Discovery\AiCatalog` in `<customization>/src/Agents/Discovery/`.
 */
class AiCatalog
{
    public const MEDIA_TYPE = 'application/ai-catalog+json';

    public const EVENT = 'onCbxAiCatalogBuilt';

    protected const SPEC_VERSION = '1.0';

    public function __construct(protected DiscoveryAddresses $addresses, protected ServerCard $card, protected SampleQuestions $questions, protected StoreChanges $changes)
    {
    }

    /**
     * @return array<array-key, mixed>
     */
    public function build(): array
    {
        $storeName = $this->card->getStoreName();
        $catalog = [
            'specVersion' => static::SPEC_VERSION,
            'host' => ['displayName' => $storeName],
            'entries' => [
                [
                    'identifier' => $this->addresses->getIdentifier(),
                    'type' => ServerCard::MEDIA_TYPE,
                    'url' => $this->addresses->getCardUrl(),
                    'displayName' => $storeName,
                    'description' => $this->card->getDescription(),
                    'representativeQueries' => $this->questions->get($storeName),
                ],
            ],
        ];

        return $this->withUsableEntries($this->changes->apply(static::EVENT, $catalog));
    }

    /**
     * One wrong entry can make a reader refuse the whole file, so it goes, with a line in the log.
     *
     * @param array<array-key, mixed> $catalog
     * @return array<array-key, mixed>
     */
    protected function withUsableEntries(array $catalog): array
    {
        $entries = $catalog['entries'] ?? [];
        $usable = [];

        foreach (\is_array($entries) ? $entries : [] as $entry) {
            if (\is_array($entry) && $this->isUsable($entry)) {
                $usable[] = $entry;
            } else {
                KLog::log('AI catalogue: an entry was left out. It needs an identifier, a type and either url or data.', 'warning');
            }
        }

        $catalog['entries'] = $usable;

        return $catalog;
    }

    /**
     * @param array<array-key, mixed> $entry
     */
    protected function isUsable(array $entry): bool
    {
        $isText = static fn (string $name): bool => \is_string($entry[$name] ?? null) && $entry[$name] !== '';

        return $isText('identifier') && $isText('type') && (\array_key_exists('url', $entry) ? ($isText('url') && !\array_key_exists('data', $entry)) : isset($entry['data']));
    }
}
