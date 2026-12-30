<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use ConfigboxVatIdProvider;
use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The services that confirm VAT IDs - a kind a store can add to.
 *
 * The shipped one is the EU's VIES (vatid/providers/vies/provider.php). A store adds another - the UK's HMRC
 * service, the Swiss UID register - as one folder in its customization directory:
 *
 *   <customization>/vat_id_providers/<key>/provider.php   class ConfigboxVatIdProvider<Key> extends ConfigboxVatIdProvider
 *
 * The store's come first, so one that claims a prefix VIES also serves (supportsPrefix()) is asked instead.
 *
 * @see docs/customization/com_configbox_vat_id_check.md
 */
class VatIdProviders
{
    /** @var array<string, ConfigboxVatIdProvider>|null By provider key; null until they were looked for */
    protected ?array $providers = null;

    /**
     * The store's providers (<customization>/vat_id_providers/<key>/provider.php) first, then the shipped ones
     * (vatid/providers/<key>/provider.php). Class ConfigboxVatIdProvider<Key>.
     *
     * @return array<string, ConfigboxVatIdProvider> keyed by provider key
     */
    #[LegacyName('ConfigboxVatIdValidation::getProviders')]
    public function getAll(): array
    {
        if ($this->providers !== null) {
            return $this->providers;
        }

        $this->providers = [];

        $dirs = [
            KenedoPlatform::p()->getDirCustomization() . '/vat_id_providers',
            KenedoPlatform::p()->getComponentDir('com_configbox') . '/vatid/providers',
        ];

        foreach ($dirs as $base) {
            if (!is_dir($base)) {
                continue;
            }

            foreach (scandir($base) ?: [] as $key) {
                if ($key[0] === '.' || isset($this->providers[$key]) || !is_file($base . '/' . $key . '/provider.php')) {
                    continue;
                }

                $className = 'ConfigboxVatIdProvider' . ucfirst($key);

                if (!class_exists($className)) {
                    require_once $base . '/' . $key . '/provider.php';
                }

                if (class_exists($className) && is_subclass_of($className, ConfigboxVatIdProvider::class)) {
                    $this->providers[$key] = new $className();
                } else {
                    KLog::log('VAT ID check: provider folder "' . $key . '" has no class ' . $className . ' extending ConfigboxVatIdProvider.', 'error');
                }
            }
        }

        return $this->providers;
    }

    /**
     * @param string $prefix The ID's two-letter prefix, as normalised: EL for Greece, XI for Northern Ireland
     * @return ConfigboxVatIdProvider|null The first provider that serves the prefix
     */
    #[LegacyName('ConfigboxVatIdValidation::getProviderFor')]
    public function getFor(string $prefix): ?ConfigboxVatIdProvider
    {
        foreach ($this->getAll() as $provider) {
            if ($provider->supportsPrefix($prefix)) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * Forgets the providers found: the folders are read again (tests, the CLI after a change).
     */
    public function forget(): void
    {
        $this->providers = null;
    }
}
