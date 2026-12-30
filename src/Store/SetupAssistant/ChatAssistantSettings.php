<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;

/**
 * The AI assistant's settings as the setup assistant reads them: what the advisor's own settings service says.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\ChatAssistantSettings`.
 */
class ChatAssistantSettings
{
    public function __construct(protected AdvisorSettings $advisorSettings)
    {
    }

    /**
     * @return array<array-key, mixed> enabled, catalogEnabled, model ... - with what a chatadvisor.json file says
     */
    public function get(): array
    {
        return StepValues::map($this->advisorSettings->get());
    }

    /**
     * @return bool Whether the chat is on anywhere: in the configurator or as the product finder
     */
    public function isOnAnywhere(): bool
    {
        $settings = $this->get();

        return !empty($settings['enabled']) || !empty($settings['catalogEnabled']);
    }

    /**
     * @return string The stored choice of a model setting (ai_model, ai_analysis_model), '' for none. The stored
     *                choices, not get(): a chatadvisor.json override must not end up in the database
     */
    public function getStoredChoice(string $setting): string
    {
        return StepValues::text($this->advisorSettings->getRow()->{$setting} ?? '');
    }

    /**
     * Makes the next read see what was stored since.
     */
    public function forget(): void
    {
        $this->advisorSettings->forget();
    }
}
