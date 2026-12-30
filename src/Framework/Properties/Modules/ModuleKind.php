<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Modules;

use Closure;
use ConfigboxProviderSettings;
use Rovexo\CbxCore\Framework\Data\Storage;

/**
 * A kind of module that declares its settings as fields (payment providers, part sources, carriers ...), and where a
 * record keeps them: one column for the settings, one for the key of the chosen module.
 *
 * `Fields` below: a setting's name => its declaration (name, type, default, choices ...).
 *
 * @phpstan-type Fields array<string, array<array-key, mixed>>
 */
class ModuleKind
{
    /**
     * @param string                                         $settingsField  The record's field with the settings
     * @param string                                         $inputPrefix    Of the form's inputs: two kinds never post over each other
     * @param string                                         $keyField       The record's field with the chosen module's key
     * @param Closure(string): bool                          $has
     * @param Closure(string): array<array-key, mixed>       $getFields
     * @param Closure(string): string                        $getTitle
     * @param (Closure(string, Storage): string)|null        $getProblem     What is missing, '' where nothing is
     * @param (Closure(string, Storage, int): string)|null   $getReady       What the form says when nothing is missing
     * @param (Closure(string, string): string)|null         $getOwnSettings For a record that keeps the settings of several modules: takes one's own out
     * @param (Closure(string): array<string, array<string, mixed>>)|null $getPresets Preset => setting => value
     */
    public function __construct(
        public readonly string $settingsField,
        public readonly string $inputPrefix,
        public readonly string $keyField,
        protected Closure $has,
        protected Closure $getFields,
        protected Closure $getTitle,
        protected ?Closure $getProblem = null,
        protected ?Closure $getReady = null,
        protected ?Closure $getOwnSettings = null,
        protected ?Closure $getPresets = null,
    ) {
    }

    public function has(string $key): bool
    {
        return $key !== '' && ($this->has)($key);
    }

    /**
     * @return Fields What the module declares; an entry without a name is no setting
     */
    public function getFields(string $key): array
    {
        $fields = [];

        foreach (($this->getFields)($key) as $field) {
            if (\is_array($field) && \is_string($field['name'] ?? null)) {
                $fields[$field['name']] = $field;
            }
        }

        return $fields;
    }

    /**
     * What a module says about the settings of a record.
     *
     * @param int $recordId 0 for a new record
     *
     * @return array{title: string, problem: string, ready: string}
     */
    public function getState(string $key, string $settings, int $recordId): array
    {
        $values = ConfigboxProviderSettings::readBlob($settings);

        return [
            'title' => ($this->getTitle)($key),
            'problem' => ($this->getProblem === null) ? '' : ($this->getProblem)($key, $values),
            'ready' => ($this->getReady === null) ? '' : ($this->getReady)($key, $values, $recordId),
        ];
    }

    public function keepsSeveral(): bool
    {
        return $this->getOwnSettings !== null;
    }

    /**
     * One module's settings out of a record's: a secret entered for one module is never shown for another one, nor
     * sent to its service.
     *
     * @param string $chosenKey The module the settings were entered for
     */
    public function getOwnSettings(string $key, string $chosenKey, string $settings): string
    {
        if ($this->getOwnSettings !== null) {
            return ($this->getOwnSettings)($key, $settings);
        }

        return ($key === $chosenKey) ? $settings : '';
    }

    /**
     * @return array<string, mixed> The settings that come with a preset of the module
     */
    public function getPreset(string $key, string $preset): array
    {
        return ($this->getPresets === null || $preset === '') ? [] : (($this->getPresets)($key)[$preset] ?? []);
    }

    /**
     * @deprecated As `KenedoPropertyProvidersetting::getRegistryDefinition()` gave it
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $entry = [
            'blobProperty' => $this->settingsField,
            'inputPrefix' => $this->inputPrefix,
            'keyProperty' => $this->keyField,
            'hasKey' => $this->has,
            'getFields' => $this->getFields,
            'getTitle' => $this->getTitle,
            'getProblem' => $this->getProblem ?? static fn (): string => '',
            'getReady' => $this->getReady ?? static fn (): string => '',
        ];

        return ($this->getOwnSettings === null) ? $entry : $entry + ['getOwnBlob' => $this->getOwnSettings];
    }
}
