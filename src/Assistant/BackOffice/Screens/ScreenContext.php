<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The screen in front of the administrator, as their browser read it: its title, its parts and its fields with
 * their labels, values and choices.
 *
 * THE SCREEN COMES FROM THE BROWSER. The panel reads the page it sits on when a message goes out
 * (configbox/adminassistant::readScreen()) and posts it as `context`. Nothing here trusts it: it is cut to size and
 * the names are checked. Any screen is read this way, a store's own too: a screen needs no entry anywhere.
 *
 * Kept for the request (set() by the turn that got the message); forget() lets go of it.
 *
 * A store replaces this class with `CbxCustom\Assistant\BackOffice\Screens\ScreenContext`.
 *
 * @phpstan-type Field array{name: string, label: string, type: string, value: string, options: array<array-key, string>, part: string}
 * @phpstan-type Screen array{screen: string, label: list<string>, parts: array<array-key, string>, fields: array<array-key, Field>}
 */
class ScreenContext
{
    public const MAX_FIELDS = 120;
    public const MAX_PARTS = 40;
    public const MAX_VALUE = 300;
    public const MAX_OPTIONS = 40;

    /** What a part's id looks like: "p2" */
    protected const PART_ID = '/^p[0-9]{1,3}$/';

    /** @var Screen|null The screen of this request, checked and cut to size; null until the browser's was set */
    protected ?array $context = null;

    /**
     * @param array<array-key, mixed> $raw What the panel posted as `context`
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::setContext')]
    public function set(array $raw): void
    {
        $context = [
            'screen' => (string) \preg_replace('/[^a-z0-9:_\/.-]/i', '', LooseInput::line($raw['screen'] ?? '', 120)),
            'label' => [],
            'parts' => [],
            'fields' => [],
        ];

        foreach (\array_slice(LooseInput::items($raw['label'] ?? []), 0, 4) as $piece) {
            $piece = LooseInput::line($piece, 80);
            if ($piece !== '') {
                $context['label'][] = $piece;
            }
        }

        foreach (\array_slice(LooseInput::items($raw['parts'] ?? []), 0, self::MAX_PARTS) as $part) {
            $id = (\is_array($part) && isset($part['id'])) ? LooseInput::text($part['id']) : '';
            if (!\is_array($part) || !\preg_match(self::PART_ID, $id)) {
                continue;
            }
            $context['parts'][$id] = LooseInput::line($part['label'] ?? '', 120);
        }

        foreach (\array_slice(LooseInput::items($raw['fields'] ?? []), 0, self::MAX_FIELDS) as $field) {
            $name = (\is_array($field) && isset($field['name'])) ? LooseInput::text($field['name']) : '';

            if (!\is_array($field) || !\preg_match('/^[A-Za-z0-9_\[\].-]{1,120}$/', $name) || isset($context['fields'][$name])) {
                continue;
            }

            $options = [];

            foreach (\array_slice(LooseInput::items($field['options'] ?? []), 0, self::MAX_OPTIONS) as $option) {
                if (\is_array($option) && isset($option['value'])) {
                    $options[LooseInput::line($option['value'], 80)] = LooseInput::line($option['label'] ?? '', 80);
                }
            }

            $part = isset($field['part']) ? LooseInput::text($field['part']) : '';

            $context['fields'][$name] = [
                'name' => $name,
                'label' => LooseInput::line($field['label'] ?? '', 120),
                'type' => (string) \preg_replace('/[^a-z-]/', '', LooseInput::line($field['type'] ?? 'text', 20)),
                'value' => LooseInput::line($field['value'] ?? '', self::MAX_VALUE),
                'options' => $options,
                'part' => \preg_match(self::PART_ID, $part) ? $part : '',
            ];
        }

        $this->context = $context;
    }

    /**
     * @return Screen|null Null until a screen was set
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::getContext')]
    public function get(): ?array
    {
        return $this->context;
    }

    /**
     * @return array<array-key, string> The parts of the screen: id => label
     */
    public function getParts(): array
    {
        return $this->context['parts'] ?? [];
    }

    /**
     * @return array<array-key, Field> The fields of the screen, by their name
     */
    public function getFields(): array
    {
        return $this->context['fields'] ?? [];
    }

    /**
     * @return string The screen, its parts and its fields as the model is told them; '' when the browser named none
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::describeContext')]
    public function describe(): string
    {
        $lines = [];
        $context = $this->context;

        if ($context && ($context['label'] || $context['parts'] || $context['fields'])) {
            $lines[] = 'THE SCREEN IN FRONT OF THE ADMIN, read from their browser: ' . ($context['label'] ? \implode(' > ', $context['label']) : $context['screen']) . ($context['screen'] !== '' ? ' (screen id "' . $context['screen'] . '")' : '') . '.';

            if ($context['parts']) {
                $parts = [];
                foreach ($context['parts'] as $id => $label) {
                    $parts[] = $id . ' "' . $label . '"';
                }
                $lines[] = 'Its parts, top to bottom: ' . \implode(', ', $parts) . '.';
            }

            if ($context['fields']) {
                $lines[] = 'Its fields (name, label, current value, choices):';
                foreach ($context['fields'] as $field) {
                    $line = '- ' . $field['name'] . ' "' . $field['label'] . '" = ' . ($field['value'] === '' ? '(empty)' : '"' . $field['value'] . '"');
                    if ($field['options']) {
                        $choices = [];
                        foreach ($field['options'] as $value => $label) {
                            // A choice whose value is a whole number is never "the same as its label": PHP keeps such a key as a number
                            $choices[] = $value . ($label !== '' && $label !== $value ? ' (' . $label . ')' : '');
                        }
                        $line .= ' - choices: ' . \implode(', ', $choices);
                    }
                    $lines[] = $line;
                }
            }
        }

        return \implode("\n", $lines);
    }

    /**
     * Lets go of the screen: as before the browser's was set.
     */
    public function forget(): void
    {
        $this->context = null;
    }
}
