<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Discovery;

use ConfigboxStorefrontMcpHelper;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\HeadLinks;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * Names the catalogue for assistants in the head of the storefront's pages (<link rel="ai-catalog">), once per page.
 * For an installation in a folder it is the only way to the catalogue: a program looks for the file itself at the root
 * of the domain.
 *
 * A store replaces this class with `CbxCustom\Agents\Discovery\CatalogLink` in
 * `<customization>/src/Agents/Discovery/`.
 */
class CatalogLink
{
    protected const RELATION = 'ai-catalog';

    protected bool $isAdded = false;

    public function __construct(protected Document $document, protected Urls $urls, protected DiscoveryAddresses $addresses)
    {
    }

    public function add(): void
    {
        if ($this->isAdded || !$this->document instanceof HeadLinks || $this->urls->isAdminArea() || !$this->isOffered()) {
            return;
        }

        $this->isAdded = true;
        $this->document->addHeadLink(static::RELATION, $this->addresses->getCatalogUrl(), AiCatalog::MEDIA_TYPE);
    }

    protected function isOffered(): bool
    {
        return ConfigboxStorefrontMcpHelper::isEnabled();
    }
}
