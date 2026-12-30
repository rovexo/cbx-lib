<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Rules;

use ConfigboxCondition;
use KText;
use Throwable;

/**
 * What is wrong with a rule, in the form it is stored in.
 *
 * The rule editor is a surface to drag conditions around on, and its JSON is stored as it is. The engine makes a PHP
 * expression of it: a rule whose conditions do not alternate with AND/OR cannot be read by it, an unknown condition stops
 * every list that shows the rule, and one that names a question, answer or calculation that is gone quietly hides
 * whatever it governs.
 */
class RuleProblems
{
    protected const GROUP = 'group';
    protected const CONDITION = 'condition';
    protected const COMBINATOR = 'combinator';
    protected const NEGATION = 'negation';
    protected const UNKNOWN = 'unknown';

    /**
     * Never throws: it asks the classes of the conditions, a store's own among them, and a fault in one of those must not
     * be worse than the rule it was asked about.
     *
     * @param mixed $rule The JSON list as it is stored; null or an empty one applies in any case
     *
     * @return list<string> In the reader's language; none when the rule is fine
     */
    public function find(mixed $rule): array
    {
        if ($rule === null || $rule === []) {
            return [];
        }

        if (!\is_string($rule)) {
            return [KText::sprintf('A rule is stored as a JSON string, but this one is of type "%s".', \gettype($rule))];
        }

        if (\in_array(\trim($rule), ['', '[]'], true)) {
            return [];
        }

        $items = \json_decode($rule, true);

        return \is_array($items)
            ? $this->checkLevel($items)
            : [KText::sprintf('The rule is not valid JSON (%s), so it cannot be evaluated at all.', \json_last_error_msg())];
    }

    /**
     * One level of a rule: the rule itself, or what is in a group.
     *
     * @param array<array-key, mixed> $items
     * @param string                  $group Where the group is; '' for the rule itself
     *
     * @return list<string>
     */
    protected function checkLevel(array $items, string $group = ''): array
    {
        $problems = [];
        $position = 0;
        $before = '';
        $beforeWhere = '';

        foreach ($items as $index => $item) {
            $kind = $this->getKind($item);

            // The engine looks for the "not" at the start of the whole rule only
            if ($kind === self::NEGATION) {
                if ($group !== '' || $index !== 0) {
                    $problems[] = KText::_('The rule has a "not" marker somewhere other than at its very start, where it does nothing.');
                }
                continue;
            }

            $where = $this->describePlace(++$position, $group);

            \array_push($problems, ...$this->checkItem($kind, (array) $item, $where), ...$this->checkOrder($kind, $where, $before, $beforeWhere, $group));

            $before = $kind;
            $beforeWhere = $where;
        }

        if ($before === self::COMBINATOR) {
            $problems[] = KText::sprintf('%s ends with the AND/OR at %s.', $this->describeSubject($group), $beforeWhere);
        }

        // Nothing in it, or nothing but a "not"
        if ($before === '') {
            $problems[] = KText::sprintf('%s has no conditions.', $this->describeSubject($group));
        }

        return $problems;
    }

    /**
     * @param array<array-key, mixed> $item
     *
     * @return list<string>
     */
    protected function checkItem(string $kind, array $item, string $where): array
    {
        return match ($kind) {
            self::GROUP => ($item === []) ? [KText::sprintf('The group at %s is empty.', $where)] : $this->checkLevel($item, $where),
            self::CONDITION => $this->checkCondition($item, $where),
            self::COMBINATOR => $this->checkCombinator($item['kind'] ?? '', $where),
            default => [KText::sprintf('The item at %s is neither a condition, a group nor an AND/OR.', $where)],
        };
    }

    /**
     * Conditions and groups alternate with AND/OR. What is neither stands where a condition would, so that the items
     * around it are not blamed as well.
     *
     * @return list<string>
     */
    protected function checkOrder(string $kind, string $where, string $before, string $beforeWhere, string $group): array
    {
        if ($kind !== self::COMBINATOR) {
            return ($before === '' || $before === self::COMBINATOR) ? [] : [KText::sprintf('There is no AND or OR between the conditions at %s and %s.', $beforeWhere, $where)];
        }

        return match ($before) {
            '' => [KText::sprintf('%s starts with the AND/OR at %s.', $this->describeSubject($group), $where)],
            self::COMBINATOR => [KText::sprintf('There are two AND/OR in a row, at %s and %s.', $beforeWhere, $where)],
            default => [],
        };
    }

    /**
     * @param array<array-key, mixed> $item
     *
     * @return list<string>
     */
    protected function checkCondition(array $item, string $where): array
    {
        $type = \is_string($item['type'] ?? null) ? \trim($item['type']) : '';

        try {
            $condition = ConfigboxCondition::getCondition($type);
        } catch (Throwable) {
            return [KText::sprintf('There is no condition type called "%s" (at %s).', $type, $where)];
        }

        $name = $type;

        try {
            $name = $this->toText($condition->getTypeTitle());
            $problems = $condition->getValidationErrors($item);
        } catch (Throwable $fault) {
            return [KText::sprintf('The condition "%s" at %s could not be checked (%s).', $name, $where, $fault->getMessage())];
        }

        return \array_map(
            fn (mixed $problem): string => KText::sprintf('%s at %s: %s', $name, $where, $this->toText($problem)),
            \is_array($problems) ? \array_values($problems) : []
        );
    }

    /**
     * The engine takes the word as it is into the expression, so nothing but the two may get there.
     *
     * @return list<string>
     */
    protected function checkCombinator(mixed $word, string $where): array
    {
        if (\is_string($word) && \in_array(\strtolower(\trim($word)), ['and', 'or'], true)) {
            return [];
        }

        return [KText::sprintf('The AND/OR at %s says "%s", which is neither.', $where, \is_scalar($word) ? (string) $word : \gettype($word))];
    }

    /**
     * The engine takes a plain list for a group. It knows a 'bracket' as well, but one of those has nothing in it.
     */
    protected function getKind(mixed $item): string
    {
        if (\is_array($item) && \array_is_list($item)) {
            return self::GROUP;
        }

        $type = \is_array($item) ? ($item['type'] ?? '') : '';

        return match (\is_string($type) ? \strtolower(\trim($type)) : '') {
            'negation' => self::NEGATION,
            'combinator' => self::COMBINATOR,
            '', 'bracket' => self::UNKNOWN,
            default => self::CONDITION,
        };
    }

    protected function describeSubject(string $group): string
    {
        return ($group === '') ? KText::_('The rule') : KText::_('A group in the rule');
    }

    /**
     * @param int $position From 1, in its own level
     */
    protected function describePlace(int $position, string $group): string
    {
        return ($group === '') ? KText::sprintf('position %s', $position) : KText::sprintf('position %s of the group at %s', $position, $group);
    }

    protected function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
