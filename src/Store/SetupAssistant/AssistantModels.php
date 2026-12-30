<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KenedoSystemException;
use KenedoValidationException;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The AI assistant step's provider keys, and which model evaluates the conversations.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\AssistantModels`.
 */
class AssistantModels
{
    public function __construct(
        protected AiModelCatalogue $catalogue,
        protected ChatAssistantSettings $chatAssistant,
        protected StepFieldStore $fieldStore
    ) {
    }

    /**
     * The key fields of the AI assistant step, each with the model choices that need it: the step shows the key of
     * the chosen model's provider only. Providers without a model for the chat are left out.
     *
     * @param string $storedChoice The stored ai_model - a Claude model the list no longer names still needs the
     *                             Anthropic key
     * @return array<string, list<string>> key setting => model choices
     */
    #[LegacyName('ConfigboxSetupAssistant::getAiKeyChoices')]
    public function getKeyChoices(string $storedChoice = ''): array
    {
        $choices = $this->catalogue->getChoices(AiModelCatalogue::USE_CHAT);

        if ($storedChoice !== '' && !\in_array($storedChoice, $choices, true)) {
            $choices[] = $storedChoice;
        }

        $keys = [];
        foreach ($this->catalogue->getKeySettings(AiModelCatalogue::USE_CHAT) as $keySetting) {
            $keys[$keySetting] = [];
        }

        foreach ($choices as $choice) {
            $keySetting = $this->catalogue->getKeySettingOf($choice);
            if ($keySetting !== null && isset($keys[$keySetting])) {
                $keys[$keySetting][] = $choice;
            }
        }

        return $keys;
    }

    /**
     * Which model evaluates the conversations (ai_analysis_model), as the AI assistant step treats it.
     *
     * IT IS A SETTING OF ITS OWN, and left alone it goes wrong without a word: with the key of another provider
     * only, the chat would answer while the evaluations - and the recommendations the next step hands out - never
     * came; and after a change of provider, whole conversations would still go to the one the owner just left. So
     * it moves with the chat's model while it has no key, or while the two are the same. One chosen apart from the
     * chat's, with its key, stays - and the step names it.
     *
     * @return string '' when it moves with the chat's model, otherwise its model choice
     */
    #[LegacyName('ConfigboxSetupAssistant::getSeparateAnalysisModel')]
    public function getSeparateAnalysisModel(): string
    {
        // The stored choices, not the settings: a chatadvisor.json override must not end up in the database.
        $chat = $this->chatAssistant->getStoredChoice('ai_model');
        $analysis = $this->chatAssistant->getStoredChoice('ai_analysis_model');

        // PHP's empty(): '0' is no choice either
        $chat = ($chat !== '' && $chat !== '0') ? $chat : $this->catalogue->getDefaultChoice();
        $analysis = ($analysis !== '' && $analysis !== '0') ? $analysis : $this->catalogue->getDefaultChoice();

        return ($analysis === $chat || !$this->catalogue->isUsable($analysis)) ? '' : $analysis;
    }

    /**
     * Gives the evaluation of the conversations to the chat's stored model. Not while that one has no key: the step
     * then still asks for it.
     *
     * @throws KenedoValidationException|KenedoSystemException
     */
    #[LegacyName('ConfigboxSetupAssistant::moveAnalysisToChatModel')]
    public function moveAnalysisToChatModel(): void
    {
        $choice = $this->chatAssistant->getStoredChoice('ai_model');

        if (!\in_array($choice, $this->catalogue->getChoices(AiModelCatalogue::USE_ANALYSIS), true) || !$this->catalogue->isUsable($choice)) {
            return;
        }

        $this->fieldStore->setPosted('ai_analysis_model', $choice);
        $this->fieldStore->store('ConfigboxModelConfig', 1, ['ai_analysis_model']);
    }
}
