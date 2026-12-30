<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

use PhpToken;

/**
 * Finds the field groups a store adds to a form of the component that begin inside a closed group of the component.
 *
 * A form sorts its properties by `positionForm`, and a `groupstart` ... `groupend` pair takes in all that lies between
 * the two. A store picks a free place for its group; a later version of the component opens a group of its own
 * there, and the store's group is then inside it: closed, so nobody finds its fields. Nothing says so.
 *
 * Read from the tokens alone, from `src/<Area>/Models/<Name>Model.php` and `model_property_customization/<name>.php`:
 * property definitions written as a list with `name`, `type` and `positionForm` as plain values. A position that is
 * put together in code is not seen. A single field inside a group of the component is not reported: that is how a
 * store adds a field to a group.
 *
 * @phpstan-type FormEntry array{name: string, type: string, position: int, isClosed: bool, line: int}
 */
class FormGroups
{
    /** From this position up (in every form) the component puts nothing: it is the stores' */
    public const STORE_POSITIONS_FROM = 5000000;

    /**
     * @param array<string, string> $models The component's model files by lower-case short name (readModelFiles())
     */
    public function __construct(protected array $models)
    {
    }

    /**
     * @return array<string, string> The component's model files by lower-case short name: products => .../ProductsModel.php
     */
    public static function readModelFiles(string $componentDir): array
    {
        $files = [];

        foreach (\glob(\rtrim($componentDir, '/') . '/src/*/Models/*Model.php') ?: [] as $file) {
            $files[\strtolower(\basename($file, 'Model.php'))] = $file;
        }

        return $files;
    }

    /**
     * @param string $file A file of the store's model_property_customization/
     * @return list<array{line: int, group: string, position: int, around: string, from: int, to: int}>
     */
    public function find(string $file): array
    {
        $name = \strtolower(\basename($file, '.php'));
        $model = $this->models[$name] ?? (\str_starts_with($name, 'admin') ? ($this->models[\substr($name, 5)] ?? null) : null);
        $source = ($model !== null) ? @\file_get_contents($file) : false;
        $core = ($model !== null) ? @\file_get_contents($model) : false;

        if ($source === false || $core === false || !\str_contains($source, 'groupstart')) {
            return [];
        }

        $coreEntries = $this->readEntries($core);
        $coreNames = \array_column($coreEntries, 'name');
        $ranges = $this->getClosedRanges($coreEntries);
        $found = [];

        foreach ($this->readEntries($source) as $entry) {
            // A group under the component's own name is the component's group, changed
            if ($entry['type'] !== 'groupstart' || \in_array($entry['name'], $coreNames, true)) {
                continue;
            }

            foreach ($ranges as $range) {
                if ($entry['position'] >= $range['from'] && $entry['position'] < $range['to']) {
                    $found[] = ['line' => $entry['line'], 'group' => $entry['name'], 'position' => $entry['position'],
                        'around' => $range['name'], 'from' => $range['from'], 'to' => $range['to']];
                    break;
                }
            }
        }

        return $found;
    }

    /**
     * The groups that are closed when the form opens, the outer one first.
     *
     * @param list<FormEntry> $entries
     * @return list<array{name: string, from: int, to: int}>
     */
    protected function getClosedRanges(array $entries): array
    {
        \usort($entries, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);
        $open = [];
        $ranges = [];

        foreach ($entries as $entry) {
            if ($entry['type'] === 'groupstart') {
                $open[] = $entry;
            } elseif ($entry['type'] === 'groupend' && $open !== []) {
                $start = \array_pop($open);

                if ($start['isClosed']) {
                    $ranges[] = ['name' => $start['name'], 'from' => $start['position'], 'to' => $entry['position']];
                }
            }
        }

        \usort($ranges, static fn (array $a, array $b): int => $a['from'] <=> $b['from']);

        return $ranges;
    }

    /**
     * The property definitions of a source: each list, `array(...)` or `[...]`, with a name, a type and a position
     * written as plain values.
     *
     * @return list<FormEntry>
     */
    public function readEntries(string $source): array
    {
        $tokens = \array_values(\array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->isIgnorable()));
        $entries = [];

        /** @var list<array{line: int, values: array<string, string>}> $lists The lists that are open here */
        $lists = [];

        foreach ($tokens as $index => $token) {
            if ($token->text === '[' || $token->text === '(') {
                $lists[] = ['line' => $token->line, 'values' => []];
            } elseif ($token->text === ']' || $token->text === ')') {
                $list = \array_pop($lists);
                $values = $list['values'] ?? [];

                if ($list !== null && isset($values['name'], $values['type'], $values['positionForm']) && \ctype_digit($values['positionForm'])) {
                    $entries[] = ['name' => $values['name'], 'type' => $values['type'], 'position' => (int) $values['positionForm'],
                        'isClosed' => ($values['defaultState'] ?? '') === 'closed', 'line' => $list['line']];
                }
            } elseif ($token->id === T_DOUBLE_ARROW && $lists !== []) {
                $key = $tokens[$index - 1] ?? null;
                $value = $tokens[$index + 1] ?? null;
                $after = $tokens[$index + 2] ?? null;

                if ($key?->id === T_CONSTANT_ENCAPSED_STRING && $value !== null && $value->is([T_CONSTANT_ENCAPSED_STRING, T_LNUMBER])
                    && $after !== null && $after->is([',', ')', ']'])
                ) {
                    $list = \array_pop($lists);
                    $list['values'][\trim($key->text, '\'"')] = \str_replace('_', $value->id === T_LNUMBER ? '' : '_', \trim($value->text, '\'"'));
                    $lists[] = $list;
                }
            }
        }

        return $entries;
    }
}
