<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Connectors;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * The store's connectors (#__cbx_connectors): files in the customization folder's `custom_observers`
 * that the store switched on, each a class that is told of the component's events. KenedoObserver registers
 * them before the first event of a request.
 *
 * The published ones are one cache entry (`connectors`).
 */
class CustomConnectors
{
    public function __construct(protected CacheEntries $entries, protected SchemaReader $schema)
    {
    }

    /**
     * @return array<array-key, object>|null The published connectors in their order (name, file, after_system
     *                                      ...); null as long as the table is not there (an installation
     *                                      that is being updated), which is asked for again by the next call
     */
    #[LegacyName('ConfigboxCacheHelper::getCustomConnectors')]
    public function getPublished(): ?array
    {
        return $this->entries->remember('connectors', function (): ?array {
            // Null is not kept: asked again by the next request
            if (!$this->schema->hasTable('#__cbx_connectors')) {
                return null;
            }

            $db = KenedoPlatform::getDb();
            $db->setQuery("SELECT * FROM `#__cbx_connectors` WHERE `published` = '1' ORDER BY `ordering`");

            return $db->loadObjectList();
        });
    }
}
