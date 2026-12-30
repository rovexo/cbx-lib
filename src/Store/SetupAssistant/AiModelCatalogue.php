<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use ConfigboxAiGateway;
use ConfigboxAiModels;

/**
 * The AI models and providers as the setup assistant reads them. It asks the classes from before the namespaces
 * (ConfigboxAiModels, ConfigboxAiGateway); when they have moved, this one asks their services.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\AiModelCatalogue`.
 */
class AiModelCatalogue
{
    /** What a model is used for (ConfigboxAiModels::USE_CHAT, USE_ANALYSIS) */
    public const USE_CHAT = 'chat';
    public const USE_ANALYSIS = 'analysis';

    /**
     * @return string The model choice of a store that has chosen none
     */
    public function getDefaultChoice(): string
    {
        return ConfigboxAiModels::DEFAULT_CHOICE;
    }

    /**
     * @param string $use USE_*
     * @return list<string> The model choices offered for that use
     */
    public function getChoices(string $use): array
    {
        return \array_map('strval', \array_keys(StepValues::map(ConfigboxAiModels::getChoices($use))));
    }

    /**
     * @param string $use USE_*
     * @return list<string> The key settings of the providers that have a model for that use, in their order
     */
    public function getKeySettings(string $use): array
    {
        $out = [];

        foreach (StepValues::map(ConfigboxAiModels::getProvidersFor($use)) as $provider) {
            $out[] = $this->keySettingOf($provider);
        }

        return $out;
    }

    /**
     * @return string|null The key setting of the provider a model choice runs on; null for a choice this version
     *                     does not offer
     */
    public function getKeySettingOf(string $choice): ?string
    {
        $route = ConfigboxAiModels::resolve($choice);

        return (\is_array($route) && isset($route['provider'])) ? $this->keySettingOf($route['provider']) : null;
    }

    /**
     * @return string What people call the model of a choice; the choice itself for one the list does not name
     */
    public function getLabel(string $choice): string
    {
        $models = StepValues::map(ConfigboxAiModels::getModels());
        $model = $models[$choice] ?? null;

        return (\is_array($model) && isset($model['label'])) ? StepValues::text($model['label']) : $choice;
    }

    /**
     * @return bool Whether the choice's provider has its key
     */
    public function isUsable(string $choice): bool
    {
        return (bool) ConfigboxAiGateway::isUsable($choice);
    }

    protected function keySettingOf(mixed $provider): string
    {
        return \is_array($provider) ? StepValues::text($provider['keySetting'] ?? '') : '';
    }
}
