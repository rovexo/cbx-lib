<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Settings;

use CbSettings;
use ConfigboxSecretStore;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Transport\ModelTransport;
use Rovexo\CbxCore\Assistant\Advisor\Transport\ProviderKeyOverrides;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;
use stdClass;

/**
 * The settings of the AI assistant for visitors: the store settings' group "AI" (the `ai_*` values, kept in a table
 * of their own), the greeting from the texts of the store's languages, and what a settings file overrides.
 *
 * THE SETTINGS FILE. `<customization>/settings/chatadvisor.json` (`apiKey`, `keys` per provider, `model`,
 * `maxTokens`, `persona`) wins over the stored values and switches the assistant on when it holds a key - handy
 * for a development machine that must not carry the key in its database dump. Reading the settings hands the
 * file's keys to the gateway (ProviderKeyOverrides), whoever asks first.
 *
 * Both answers are kept for the request; forget() makes the next read see what was stored since.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Settings\AdvisorSettings`.
 */
class AdvisorSettings
{
    /** @var array<string, mixed>|null */
    protected ?array $settings = null;

    protected ?object $row = null;

    public function __construct(
        protected RecordTexts $recordTexts,
        protected ProviderKeyOverrides $keyOverrides,
        protected Paths $paths,
        protected ModelTransport $transport
    ) {
    }

    /**
     * @return array<string, mixed> enabled, catalogEnabled, corner, apiKey, model, analysisModel, maxTokens, persona,
     *                              greeting, houseRules, mayAddToCart, mayDrivePage, mayEditCart, mayAssistCheckout,
     *                              rateLimit, journal, journalToFile, retentionDays, autoAnalyze, askConsent
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getSettings')]
    public function get(): array
    {
        if ($this->settings !== null) {
            return $this->settings;
        }

        $row = $this->getRow();

        // The booleans keep their original polarity: the ones that default ON are read as "anything but '0'",
        // so a missing column still means on.
        $settings = [
            'enabled' => ($this->readSetting($row, 'ai_advisor_enabled') == '1'),
            // The product finder on list pages: its own switch, off on installs from before it
            'catalogEnabled' => ($this->readSetting($row, 'ai_catalog_advisor_enabled') == '1'),
            'corner' => $this->readSetting($row, 'ai_advisor_corner'),
            // Stored encrypted (the secret property type); a value from before is read as it is
            'apiKey' => $this->decrypt($this->readSetting($row, 'ai_api_key')),
            'model' => $this->readSetting($row, 'ai_model'),
            'analysisModel' => $this->readSetting($row, 'ai_analysis_model'),
            'maxTokens' => (int) $this->readSetting($row, 'ai_max_tokens'),
            'persona' => $this->readSetting($row, 'ai_persona'),
            // Out of the texts, not the row: a visitor reads the greeting, so it is per language (type 131).
            // The column `ai_greeting` still exists and is no longer read.
            'greeting' => $this->recordTexts->get(131, 1),
            'houseRules' => $this->readSetting($row, 'ai_house_rules'),
            'mayAddToCart' => ($this->readSetting($row, 'ai_may_add_to_cart') != '0'),
            'mayDrivePage' => ($this->readSetting($row, 'ai_may_drive_page') != '0'),
            'mayEditCart' => ($this->readSetting($row, 'ai_may_edit_cart') != '0'),
            'mayAssistCheckout' => ($this->readSetting($row, 'ai_may_assist_checkout') != '0'),
            'rateLimit' => (int) $this->readSetting($row, 'ai_rate_limit_per_hour'),
            'journal' => ($this->readSetting($row, 'ai_journal_enabled') != '0'),
            'journalToFile' => ($this->readSetting($row, 'ai_journal_to_file') == '1'),
            'retentionDays' => (int) $this->readSetting($row, 'ai_journal_retention_days'),
            'autoAnalyze' => ($this->readSetting($row, 'ai_auto_analyze') != '0'),
            // The visitor agrees before the first message
            'askConsent' => ($this->readSetting($row, 'ai_ask_consent') == '1'),
        ];

        $settings = $this->applySettingsFile($settings);

        // Sonnet by default, deliberately: measured on the "visitor clicked something else" case, Haiku answered
        // from the chat history and re-applied the old instruction where Sonnet reported the difference and asked.
        $settings['model'] = ($settings['model'] !== '') ? $settings['model'] : 'claude-sonnet-5';
        $settings['analysisModel'] = ($settings['analysisModel'] !== '') ? $settings['analysisModel'] : 'claude-sonnet-5';
        $settings['persona'] = ($settings['persona'] !== '') ? $settings['persona'] : 'advisor';
        $settings['maxTokens'] = \max(100, $settings['maxTokens'] ? $settings['maxTokens'] : 700);
        $settings['rateLimit'] = \max(1, $settings['rateLimit'] ? $settings['rateLimit'] : 60);

        $this->settings = $settings;

        return $this->settings;
    }

    /**
     * The AI settings as an object whose properties are the `ai_*` values of the store settings.
     *
     * @return object Never null: an install whose update has not run gives an empty object, and the defaults of
     *                each reader apply
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getConfigRow')]
    public function getRow(): object
    {
        if ($this->row === null) {
            $row = new stdClass();

            foreach ($this->readStoreSettings() as $key => $value) {
                $key = (string) $key;

                if (\strpos($key, 'ai_') === 0) {
                    $row->{$key} = $value;
                }
            }

            $this->row = $row;
        }

        return $this->row;
    }

    /**
     * @return string One value of the row as text, '' when the row has none (or NULL)
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::readSetting')]
    public function readSetting(object $row, string $key): string
    {
        if (!isset($row->{$key})) {
            return '';
        }

        $value = $row->{$key};

        if (\is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        // What a setting never is. A list read as the word "Array" (with PHP's warning), and still does
        return \is_array($value) ? 'Array' : throw new \Error('Object of class ' . \get_debug_type($value) . ' could not be converted to string');
    }

    /**
     * Forgets the settings and the row: after they were stored (with CbSettings::reload()).
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::resetSettings')]
    public function forget(): void
    {
        $this->settings = null;
        $this->row = null;
    }

    /**
     * Every provider's stored key, decrypted, by its setting name (`keySetting`); '' for a provider without one.
     * The gateway reads them, and applies the overrides of the settings file on top.
     *
     * @return array<array-key, string>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getProviderKeys')]
    public function getProviderKeys(): array
    {
        // Reading the settings hands the settings file's keys to the gateway, whoever asks first
        $this->get();

        $row = $this->getRow();
        $keys = [];

        foreach ($this->transport->getProviders() as $provider) {
            $setting = $provider['keySetting'] ?? null;

            if (!\is_string($setting) && !\is_int($setting)) {
                continue;
            }

            $keys[$setting] = $this->decrypt($this->readSetting($row, (string) $setting));
        }

        return $keys;
    }

    /**
     * What the settings file says, on top of the stored settings.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    protected function applySettingsFile(array $settings): array
    {
        $file = $this->paths->getDirCustomizationSettings() . '/chatadvisor.json';

        if (!\is_file($file)) {
            return $settings;
        }

        $decoded = \json_decode((string) \file_get_contents($file), true);

        if (!\is_array($decoded)) {
            KLog::log('chatadvisor.json exists but is not valid JSON - ignoring it and using the store settings.', 'warning');

            return $settings;
        }

        if (!empty($decoded['apiKey'])) {
            $fileKey = $this->asText($decoded['apiKey']);
            $settings['apiKey'] = $fileKey;
            $settings['enabled'] = true;
            $this->keyOverrides->set('anthropic', $fileKey);
        }

        // Other providers' keys, by provider id: {"keys": {"openai": "sk-..."}}
        if (!empty($decoded['keys']) && \is_array($decoded['keys'])) {
            foreach ($decoded['keys'] as $providerId => $providerKey) {
                $this->keyOverrides->set((string) $providerId, $this->asText($providerKey));
            }
        }

        foreach (['model' => 'model', 'maxTokens' => 'maxTokens', 'persona' => 'persona'] as $fileKey => $settingKey) {
            if (!empty($decoded[$fileKey])) {
                $settings[$settingKey] = $decoded[$fileKey];
            }
        }

        return $settings;
    }

    /**
     * @return array<array-key, mixed> Every store setting by its name
     */
    protected function readStoreSettings(): array
    {
        return (array) CbSettings::getInstance()->getAll();
    }

    /**
     * @return string The key as stored, readable again; a value from before the encryption as it is
     */
    protected function decrypt(string $stored): string
    {
        return (string) ConfigboxSecretStore::decrypt($stored);
    }

    /**
     * A value of the settings file as the text PHP makes of it (a list reads as the word "Array").
     */
    protected function asText(mixed $value): string
    {
        if ($value === null || \is_scalar($value)) {
            return (string) $value;
        }

        return \is_array($value) ? 'Array' : '';
    }
}
