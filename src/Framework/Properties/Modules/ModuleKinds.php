<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Modules;

use ConfigboxBomRowKindRegistry;
use ConfigboxConfigurationCodeGeneratorRegistry;
use ConfigboxGeolocationProviderRegistry;
use ConfigboxPartSourceRegistry;
use ConfigboxPaymentRegistry;
use ConfigboxVisualizationRendererRegistry;
use KText;
use Rovexo\CbxCore\Framework\Data\Storage;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModules;

/**
 * The kinds of modules whose settings a form shows: the setting `settingsRegistry` of a field names one.
 *
 * For a kind of its own a store replaces this class and adds it in createKinds().
 */
class ModuleKinds
{
    /**
     * @var array<string, ModuleKind>|null
     */
    protected ?array $kinds = null;

    public function __construct(protected CarrierModules $carriers, protected ModuleSettings $settings)
    {
    }

    /**
     * @return ModuleKind The payment providers for a name nobody declared
     */
    public function get(string $name): ModuleKind
    {
        $kinds = $this->getAll();

        return $kinds[$name] ?? $kinds['payments'];
    }

    /**
     * @return array<string, ModuleKind>
     */
    public function getAll(): array
    {
        return $this->kinds ??= $this->createKinds();
    }

    /**
     * @return array<string, ModuleKind>
     */
    protected function createKinds(): array
    {
        return [
            'payments' => $this->createPaymentProviders(),
            'parts' => $this->createPartSources(),
            'bomkinds' => $this->createRowKinds(),
            'codegenerators' => $this->createCodeGenerators(),
            'carriers' => $this->createCarriers(),
            'visualization' => $this->createRenderers(),
            'geolocation' => $this->createGeolocationServices(),
        ];
    }

    protected function createPaymentProviders(): ModuleKind
    {
        return new ModuleKind(
            'params',
            'psetting_',
            'provider',
            static fn (string $key): bool => ConfigboxPaymentRegistry::hasProvider($key),
            static fn (string $key): array => ConfigboxPaymentRegistry::getProvider($key)->getConfigFields(),
            static fn (string $key): string => ConfigboxPaymentRegistry::getProvider($key)->getTitle(),
            static fn (string $key, Storage $settings): string => ConfigboxPaymentRegistry::getProvider($key)->getConfigurationProblem($settings),
            static fn (string $key): string => KText::sprintf('PAYMENTS_PROVIDER_READY', ConfigboxPaymentRegistry::getProvider($key)->getTitle()),
        );
    }

    protected function createPartSources(): ModuleKind
    {
        return new ModuleKind(
            'settings',
            'ssetting_',
            'source_key',
            static fn (string $key): bool => ConfigboxPartSourceRegistry::hasSource($key),
            static fn (string $key): array => ConfigboxPartSourceRegistry::getSource($key)->getConfigFields(),
            static fn (string $key): string => ConfigboxPartSourceRegistry::getSource($key)->getTitle(),
            static fn (string $key, Storage $settings): string => ConfigboxPartSourceRegistry::getSource($key)->getConfigurationProblem($settings),
            static fn (string $key, Storage $settings, int $recordId): string => ConfigboxPartSourceRegistry::getSource($key)->getReadyText($settings, $recordId),
            getPresets: static fn (string $key): array => \array_map(static fn (array $preset): array => (array) $preset['settings'], ConfigboxPartSourceRegistry::getSource($key)::getPresets()),
        );
    }

    /**
     * A store's own kinds of rows in a materials list.
     */
    protected function createRowKinds(): ModuleKind
    {
        return new ModuleKind(
            'kind_settings',
            'ksetting_',
            'kind',
            static fn (string $key): bool => ConfigboxBomRowKindRegistry::hasKind($key),
            static fn (string $key): array => ConfigboxBomRowKindRegistry::getKind($key)->getConfigFields(),
            static fn (string $key): string => ConfigboxBomRowKindRegistry::getKind($key)->getLabel(),
            static fn (string $key, Storage $settings): string => ConfigboxBomRowKindRegistry::getKind($key)->getConfigurationProblem($settings),
            static fn (string $key): string => KText::sprintf('%s is set up.', ConfigboxBomRowKindRegistry::getKind($key)->getLabel()),
        );
    }

    /**
     * No state: the product form shows an example of a code instead, which says what is missing.
     */
    protected function createCodeGenerators(): ModuleKind
    {
        return new ModuleKind(
            'configuration_code_settings',
            'csetting_',
            'configuration_code_generator',
            static fn (string $key): bool => ConfigboxConfigurationCodeGeneratorRegistry::hasGenerator($key),
            static fn (string $key): array => ConfigboxConfigurationCodeGeneratorRegistry::getGenerator($key)?->getConfigFields() ?? [],
            static fn (string $key): string => ConfigboxConfigurationCodeGeneratorRegistry::getGenerator($key)?->getLabel() ?? $key,
        );
    }

    /**
     * A store's account with a carrier.
     */
    protected function createCarriers(): ModuleKind
    {
        $carriers = $this->carriers;

        return new ModuleKind(
            'settings',
            'carriersetting_',
            'module_key',
            static fn (string $key): bool => $carriers->find($key) !== null,
            static fn (string $key): array => $carriers->find($key)?->getConfigFields() ?? [],
            static fn (string $key): string => $carriers->find($key)?->getTitle() ?? $key,
            static function (string $key, Storage $settings) use ($carriers): string {
                $missing = $carriers->getMissing($key, static fn (string $name): string => (string) $settings->get($name, ''));

                return $missing ? \sprintf(KText::_('CBX_CARRIER_MISSING', 'Still missing: %s'), \implode(', ', $missing)) : '';
            },
            static fn (string $key): string => \sprintf(KText::_('CBX_CARRIER_READY', '%s is set up.'), $carriers->find($key)?->getTitle() ?? $key),
        );
    }

    /**
     * A product's own renderer, and the store's in the Settings: both records have the same two columns. No state: the
     * row "Try it" says what is missing (field type visualizationtest).
     */
    protected function createRenderers(): ModuleKind
    {
        return new ModuleKind(
            'visualization_settings',
            'vsetting_',
            'visualization_renderer',
            static fn (string $key): bool => ConfigboxVisualizationRendererRegistry::hasRenderer($key),
            static fn (string $key): array => ConfigboxVisualizationRendererRegistry::getRenderer($key)?->getConfigFields() ?? [],
            static fn (string $key): string => ConfigboxVisualizationRendererRegistry::getRenderer($key)?->getLabel() ?? $key,
        );
    }

    /**
     * The settings of all services stay in the record, each under its name. No state: the row "Try it" says what is
     * missing (field type geolocationtest).
     */
    protected function createGeolocationServices(): ModuleKind
    {
        return new ModuleKind(
            'geolocation_settings',
            'gsetting_',
            'geolocation_type',
            static fn (string $key): bool => ConfigboxGeolocationProviderRegistry::hasProvider($key),
            static fn (string $key): array => ConfigboxGeolocationProviderRegistry::getProvider($key)?->getConfigFields() ?? [],
            static fn (string $key): string => ConfigboxGeolocationProviderRegistry::getProvider($key)?->getLabel() ?? $key,
            getOwnSettings: $this->settings->takeOut(...),
        );
    }
}
