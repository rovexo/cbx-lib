<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use KenedoModel;
use KenedoProperty;
use Rovexo\CbxCore\Framework\Autoloader;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Store\Models\ConfigModel;

/**
 * Which settings this platform has. A property of the settings exists everywhere; its 'platforms' says where it
 * shows (invoices and e-invoices are not on Magento, where the host shop makes them).
 *
 * The one place of the legal and tax switches that asks the settings model, a class from before the namespaces.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\SettingsFields`.
 */
class SettingsFields
{
    /** @var list<string>|null getNotOnThisPlatform(), once it was asked */
    protected ?array $notOnThisPlatform = null;

    public function __construct(protected Cache $cache, protected Paths $paths, protected OnlyWhere $onlyWhere)
    {
    }

    /**
     * @return list<string> The settings that show on this platform
     */
    #[LegacyName('ConfigboxComplianceRules::getAvailableSettings')]
    public function getOnThisPlatform(): array
    {
        $out = [];

        foreach ($this->getProperties() as $name => $property) {
            if ($property->appliesToThisPlatform()) {
                $out[] = (string) $name;
            }
        }

        return $out;
    }

    /**
     * The settings whose property says it is not for this platform. A setting the settings do not know at all - a
     * store's own feature keeping its switch elsewhere - is not among them.
     *
     * Whether a feature is on is asked on every page with a price, and the definitions of all settings are a fifth of
     * the work of such a page. So the cache keeps where each setting is for - as the definition writes it, not the
     * answer: what the website is like (an address setting of the host switched on) is asked in every request.
     *
     * @return list<string>
     */
    public function getNotOnThisPlatform(): array
    {
        if ($this->notOnThisPlatform === null) {
            $this->notOnThisPlatform = [];

            foreach ($this->getPlatformsOfSettings() as $name => $platforms) {
                if (!$this->onlyWhere->fits($platforms)) {
                    $this->notOnThisPlatform[] = (string) $name;
                }
            }
        }

        return $this->notOnThisPlatform;
    }

    /**
     * Until a save of any record, a purge or a change of one of the files: a store's definitions may ask the database.
     *
     * @return array<array-key, mixed> Name => what `platforms` of its definition says, of the settings that have one
     */
    protected function getPlatformsOfSettings(): array
    {
        return $this->cache->rememberUntilPurge(
            'compliance.platforms-of-settings',
            $this->getTimesOfDefinitions(),
            fn (): array => $this->readPlatformsOfSettings(),
            [Cache::TAG_UNKNOWN]
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function readPlatformsOfSettings(): array
    {
        $platforms = [];

        foreach ($this->getProperties() as $name => $property) {
            $where = $property->getPropertyDefinition('platforms', null);

            if ($where !== null) {
                $platforms[$name] = $where;
            }
        }

        return $platforms;
    }

    /**
     * @return string When the files that define the settings were last changed: the component's, the store's own
     *                fields, the store's class in the place of the component's
     */
    protected function getTimesOfDefinitions(): string
    {
        $custom = Autoloader::getCustomClassFor(ConfigModel::class);
        $files = [
            \dirname(__DIR__) . '/Models/ConfigModel.php',
            $this->paths->getDirCustomization() . '/model_property_customization/config.php',
            ($custom !== null) ? (string) Autoloader::getCustomClassFile($custom) : '',
        ];

        return \implode('.', \array_map(static fn (string $file): string => ($file !== '' && \is_file($file)) ? (string) \filemtime($file) : '0', $files));
    }

    public function forget(): void
    {
        $this->notOnThisPlatform = null;
    }

    /**
     * @return array<array-key, KenedoProperty> The settings' properties, a store's own among them
     */
    protected function getProperties(): array
    {
        return KenedoModel::getModel('ConfigboxModelConfig')->getProperties();
    }
}
