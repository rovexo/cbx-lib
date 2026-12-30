<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Modules;

use ConfigboxProviderSettings;
use KRequest;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The settings of a module between the form and the record: what was sent, what is kept, what is stored.
 *
 * Absent is not empty. The admin form sends every setting; a program sends the ones it means. A setting that was not
 * sent keeps its value, one that was sent empty is emptied (a secret excepted: its field is empty while it is stored).
 *
 * @phpstan-import-type Fields from ModuleKind
 */
class ModuleSettings
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @param Fields $fields
     * @param string                  $prefix Of the inputs' names
     *
     * @return array<string, string> The settings that were sent; none for a request that means something else
     */
    public function readSent(array $fields, string $prefix): array
    {
        $sent = [];

        foreach ($this->getStorable($fields) as $name => $field) {
            if (KRequest::getVar($prefix . $name, null) !== null) {
                $sent[$name] = (string) KRequest::getString($prefix . $name, '');
            }
        }

        return $sent;
    }

    /**
     * @param Fields $fields
     * @param array<string, string> $sent
     * @param string                  $stored The record's settings
     *
     * @return array<string, string> Every setting: as sent, else as stored, else as declared
     */
    public function complete(array $fields, array $sent, string $stored): array
    {
        $kept = ConfigboxProviderSettings::parseBlob($stored);
        $settings = [];

        foreach ($this->getStorable($fields) as $name => $field) {
            $default = $field['default'] ?? '';
            $settings[$name] = $sent[$name] ?? (string) ($kept[$name] ?? (\is_scalar($default) ? $default : ''));
        }

        return $settings;
    }

    /**
     * A preset is a starting point: it fills what the admin left empty and never replaces what was typed.
     *
     * @param array<string, string> $settings
     * @param array<string, mixed>  $preset
     *
     * @return array<string, string>
     */
    public function fillFrom(array $settings, array $preset): array
    {
        foreach ($preset as $name => $value) {
            if (\is_scalar($value) && \trim($settings[$name] ?? 'not a setting') === '') {
                $settings[$name] = (string) $value;
            }
        }

        return $settings;
    }

    /**
     * @param Fields $fields
     * @param array<string, string>   $settings
     * @param string                  $stored   The record's settings: a secret that was sent empty is taken from there
     *
     * @return string As the record stores them, with the secrets encrypted
     */
    public function write(array $fields, array $settings, string $stored): string
    {
        return ConfigboxProviderSettings::buildBlobFromFields($fields, $settings, $stored);
    }

    /**
     * What the record holds, read from the table and never from the request.
     *
     * @param string|null $chosenKey The module the settings are for: those entered for another one do not count.
     *                               null for a record that keeps the settings of several modules
     */
    public function findStored(string $table, string $settingsField, string $keyField, ?string $chosenKey, int $recordId): string
    {
        $row = ($recordId === 0) ? null : $this->database->getRow(
            'SELECT ' . $this->database->quoteName($settingsField) . ' AS `settings`, ' . $this->database->quoteName($keyField) . ' AS `module`'
            . ' FROM ' . $this->database->quoteName($table) . ' WHERE `id` = :id',
            ['id' => $recordId]
        );

        return ($row !== null && ($chosenKey === null || (string) $row['module'] === $chosenKey)) ? (string) $row['settings'] : '';
    }

    /**
     * For a record that keeps the settings of several modules, each line under its module's name (`maxmind.key="…"`):
     * one module's own.
     */
    public function takeOut(string $key, string $all): string
    {
        $own = [];

        foreach (ConfigboxProviderSettings::parseBlob($all) as $name => $value) {
            if (\str_starts_with((string) $name, $key . '.')) {
                $own[\substr((string) $name, \strlen($key) + 1)] = (string) $value;
            }
        }

        return $this->join($own);
    }

    /**
     * @return string All settings with one module's replaced, the others' as they were
     */
    public function putBack(string $key, string $own, string $all): string
    {
        $settings = \array_filter(
            ConfigboxProviderSettings::parseBlob($all),
            static fn (int|string $name): bool => !\str_starts_with((string) $name, $key . '.'),
            \ARRAY_FILTER_USE_KEY
        );

        foreach (ConfigboxProviderSettings::parseBlob($own) as $name => $value) {
            $settings[$key . '.' . $name] = $value;
        }

        return $this->join($settings);
    }

    /**
     * @param array<array-key, string> $settings As stored: an encrypted secret stays as it is
     */
    protected function join(array $settings): string
    {
        $fields = \array_map(static fn (int|string $name): array => ['name' => (string) $name, 'type' => 'text'], \array_keys($settings));

        return ConfigboxProviderSettings::buildBlobFromFields($fields, $settings);
    }

    /**
     * @param Fields $fields
     *
     * @return Fields Without the notes, which are no settings
     */
    protected function getStorable(array $fields): array
    {
        return \array_filter($fields, static fn (array $field): bool => ($field['type'] ?? '') !== 'info');
    }
}
