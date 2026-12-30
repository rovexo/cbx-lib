<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxConfiguration;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\RuleExplanations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use stdClass;

/**
 * The hold on a paid extra that a rule, which is met already, does not need.
 *
 * Where a question comes in its product is remembered for the life of this service.
 */
class UnneededExtras
{
    /** @var array<int, int> Question id => its place in the product */
    protected array $ranks = [];

    public function __construct(protected Database $database, protected RuntimeApi $runtimeApi, protected RuleExplanations $explanations)
    {
    }

    /**
     * For set_selection: the rules a paid answer would help meet that the configuration meets already. An answer
     * is "one way" to meet a rule when a condition `<its question> is <it>` stands in the rule of another answer
     * or question of the product; the rule is met without it when that rule holds now while the answer is not
     * selected. Empty when the answer is free, selected already, or needed by no met rule - then nothing is
     * held back. The model lifts the hold with `wanted_for_itself` when the answer serves the visitor's own need
     * (stainless steel for a food plant is one way to IP66 too, and wanted for itself).
     *
     * @param string                  $selection       the answer id
     * @param bool                    $selectedAlready the answer is selected (this turn's undo pass): would the rule hold without it?
     * @param array<array-key, mixed> $turnExtras      this turn's other paid extras ({questionId, selection}). When only they meet the
     *        rule, two extras of this turn do the same job and one goes: the one asked LATER IN THE CATALOG
     *        (the door after the material). Catalog order and not the model's order, so the outcome is the same
     *        whichever the model chose first.
     * @return list<array{rule: string, needs: string, metBy: string}> each: whose rule, the rule in words, what meets it now
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getUnneededForMetRules')]
    public function getUnneeded(int $cartPositionId, int $questionId, string $selection, bool $selectedAlready = false, array $turnExtras = []): array
    {
        $answerId = \ctype_digit($selection) ? (int) $selection : 0;

        if (!$answerId || !$cartPositionId || !$this->isPaidAnswer($questionId, (string) $answerId)) {
            return [];
        }

        $current = $this->getStoredSelection($cartPositionId, $questionId);

        if ((string) $current === (string) $answerId && !$selectedAlready) {
            return [];
        }

        // Rules naming the answer: of answers and of questions of the same product
        $like = '{c} LIKE :{p}question AND ({c} LIKE :{p}text OR {c} LIKE :{p}last OR {c} LIKE :{p}more)';
        $values = [];
        foreach (['a', 'q'] as $prefix) {
            $values[$prefix . 'question'] = '%"questionId":' . $questionId . '%';
            $values[$prefix . 'text'] = '%"value":"' . $answerId . '"%';
            $values[$prefix . 'last'] = '%"value":' . $answerId . '}%';
            $values[$prefix . 'more'] = '%"value":' . $answerId . ',%';
        }
        $values['own'] = $questionId;
        $values['ownAgain'] = $questionId;

        $referencing = $this->database->getRows(
            '
            SELECT a.`id` AS answerId, a.`question_id` AS questionId FROM `#__cbx_answers` a
            JOIN `#__cbx_questions` q ON q.`id` = a.`question_id`
            JOIN `#__cbx_questions` own ON own.`id` = :own
            WHERE q.`page_id` IN (SELECT p2.`id` FROM `#__cbx_pages` p2 JOIN `#__cbx_pages` p1 ON p1.`product_id` = p2.`product_id` WHERE p1.`id` = own.`page_id`)
            AND ' . \str_replace(['{c}', '{p}'], ['a.`rules`', 'a'], $like) . '
            UNION
            SELECT 0 AS answerId, q.`id` AS questionId FROM `#__cbx_questions` q
            JOIN `#__cbx_questions` own ON own.`id` = :ownAgain
            WHERE q.`page_id` IN (SELECT p2.`id` FROM `#__cbx_pages` p2 JOIN `#__cbx_pages` p1 ON p1.`product_id` = p2.`product_id` WHERE p1.`id` = own.`page_id`)
            AND ' . \str_replace(['{c}', '{p}'], ['q.`rules`', 'q'], $like),
            $values
        );

        $found = [];

        foreach ($referencing as $ref) {
            $explanation = $this->explanations->get($cartPositionId, (int) $ref['questionId']);

            if (!$explanation) {
                continue;
            }

            $rule = Loose::rows($explanation['rule'] ?? []);
            $title = Loose::text($explanation['title'] ?? '');

            if ((int) $ref['answerId']) {
                $rule = [];
                foreach (Loose::rows($explanation['answers'] ?? []) as $other) {
                    if (Loose::int(Loose::at($other, 'id')) === (int) $ref['answerId']) {
                        $rule = Loose::rows(Loose::at($other, 'rule'));
                        $title = Loose::text(Loose::at($other, 'title')) . ' (' . $title . ')';
                    }
                }
            }

            // Only a rule that holds now, in which the answer stands as "is <answer>" (not "is not"), and that
            // holds without the answer too
            $conditions = Loose::rows($rule['conditions'] ?? []);
            $without = [[$questionId, $answerId]];

            if (empty($rule['hasRule']) || empty($rule['satisfied']) || !empty($rule['negated'])
                || !$this->ruleNamesAnswer($conditions, $questionId, $answerId)
                || !$this->conditionsHoldWithout($conditions, $without)) {
                continue;
            }

            // Met only by this turn's other extras: the one later in the catalog goes
            if ($turnExtras) {
                $extraPairs = [];
                foreach ($turnExtras as $extra) {
                    $extraPairs[] = [Loose::int(Loose::at($extra, 'questionId')), Loose::int(Loose::at($extra, 'selection'))];
                }

                if (!$this->conditionsHoldWithout($conditions, \array_merge($without, $extraPairs))) {
                    $meetingExtras = [];
                    $this->collectMetPairs($conditions, $meetingExtras, $extraPairs);
                    $earlierExists = false;
                    foreach ($meetingExtras as $pair) {
                        if ($this->getCatalogRank(Loose::int(Loose::at($pair, 0))) < $this->getCatalogRank($questionId)) {
                            $earlierExists = true;
                        }
                    }
                    if (!$earlierExists) {
                        continue;
                    }
                }
            }

            $met = [];
            $this->collectMetConditions($conditions, $met, $without);

            $found[] = [
                'rule' => $title,
                'needs' => $this->explanations->describeConditions($conditions),
                'metBy' => \implode('; ', \array_unique(\array_map(static fn (mixed $text): string => Loose::text($text), $met))),
            ];
        }

        return $found;
    }

    /**
     * Whether conditions (a projected rule's, groups included) hold `<question> is <answer>` with "==".
     *
     * @param array<array-key, mixed> $conditions
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::ruleNamesAnswer')]
    public function ruleNamesAnswer(array $conditions, int $questionId, int $answerId): bool
    {
        foreach ($conditions as $item) {
            $item = Loose::rows($item);
            $kind = $item['kind'] ?? '';

            if ($kind === 'group' && $this->ruleNamesAnswer(Loose::rows($item['conditions'] ?? []), $questionId, $answerId)) {
                return true;
            }

            $conditionQuestion = Loose::at($item, 'question', 'id');

            if ($kind === 'condition' && $conditionQuestion !== null && Loose::int($conditionQuestion) === $questionId
                && Loose::text($item['value'] ?? '') === (string) $answerId && ($item['operator'] ?? '') === '==') {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a condition is `<question> is <answer>` for one of the pairs.
     *
     * @param array<array-key, mixed> $item  A projected rule's condition
     * @param array<array-key, mixed> $pairs [[questionId, answerId], ...]
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::isConditionOn')]
    public function isConditionOn(array $item, array $pairs): bool
    {
        $conditionQuestion = Loose::at($item, 'question', 'id');

        if ($conditionQuestion === null || ($item['operator'] ?? '') !== '==') {
            return false;
        }

        foreach ($pairs as $pair) {
            if (Loose::int($conditionQuestion) === Loose::int(Loose::at($pair, 0)) && Loose::text($item['value'] ?? '') === Loose::text(Loose::at($pair, 1))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether conditions hold with `<question> is <answer>` counted as not met, for each of the pairs: does the
     * rule need those answers?
     * Read both with AND before OR and strictly left to right; only when both readings hold is the answer
     * called not needed - a rule mixing AND and OR without brackets is not guessed at.
     *
     * @param array<array-key, mixed> $conditions A projected rule's conditions
     * @param array<array-key, mixed> $pairs      [[questionId, answerId], ...]
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::conditionsHoldWithout')]
    public function conditionsHoldWithout(array $conditions, array $pairs): bool
    {
        $values = [];
        $operators = [];

        foreach ($conditions as $item) {
            $item = Loose::rows($item);
            $kind = $item['kind'] ?? '';

            if ($kind === 'combinator') {
                $operators[] = (isset($item['operator']) && $item['operator'] === 'or') ? 'or' : 'and';
            } elseif ($kind === 'group') {
                $values[] = $this->conditionsHoldWithout(Loose::rows($item['conditions'] ?? []), $pairs);
            } elseif ($kind === 'condition') {
                $values[] = !empty($item['satisfied']) && !$this->isConditionOn($item, $pairs);
            }
        }

        if (!$values) {
            return false;
        }

        $count = \count($values);

        // Left to right
        $leftToRight = $values[0];
        for ($i = 1; $i < $count; $i++) {
            $operator = $operators[$i - 1] ?? 'and';
            $leftToRight = ($operator === 'or') ? ($leftToRight || $values[$i]) : ($leftToRight && $values[$i]);
        }

        // AND before OR: any AND-run fully true
        $precedence = false;
        $run = $values[0];
        for ($i = 1; $i < $count; $i++) {
            $operator = $operators[$i - 1] ?? 'and';
            if ($operator === 'or') {
                $precedence = $precedence || $run;
                $run = $values[$i];
            } else {
                $run = $run && $values[$i];
            }
        }
        $precedence = $precedence || $run;

        return $leftToRight && $precedence;
    }

    /**
     * The satisfied `<question> is <answer>` conditions among the pairs.
     *
     * @param array<array-key, mixed> $conditions A projected rule's conditions
     * @param array<array-key, mixed> $found      Written to: [[questionId, answerId], ...]
     * @param array<array-key, mixed> $pairs      The pairs to look for
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::collectMetPairs')]
    public function collectMetPairs(array $conditions, array &$found, array $pairs): void
    {
        foreach ($conditions as $item) {
            $item = Loose::rows($item);
            $kind = $item['kind'] ?? '';

            if ($kind === 'group') {
                $this->collectMetPairs(Loose::rows($item['conditions'] ?? []), $found, $pairs);
            } elseif ($kind === 'condition' && !empty($item['satisfied']) && $this->isConditionOn($item, $pairs)) {
                $found[] = [Loose::int(Loose::at($item, 'question', 'id')), Loose::int($item['value'] ?? null)];
            }
        }
    }

    /**
     * Where a question comes in the product: page order, then question order.
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getCatalogRank')]
    public function getCatalogRank(int $questionId): int
    {
        if (!isset($this->ranks[$questionId])) {
            $this->ranks[$questionId] = (int) $this->database->getValue(
                'SELECT p.`ordering` * 100000 + q.`ordering` FROM `#__cbx_questions` q JOIN `#__cbx_pages` p ON p.`id` = q.`page_id` WHERE q.`id` = :question',
                ['question' => $questionId]
            );
        }

        return $this->ranks[$questionId];
    }

    /**
     * Whether an answer costs extra: a price, or a calculation for its price.
     *
     * @param string $answerId The answer's id as it was sent; what is no whole number is no paid answer
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::isPaidAnswer')]
    public function isPaidAnswer(int $questionId, string $answerId): bool
    {
        if (!\ctype_digit($answerId)) {
            return false;
        }

        $answer = $this->database->getRow(
            'SELECT `price`, `calcmodel` FROM `#__cbx_answers` WHERE `id` = :answer AND `question_id` = :question',
            ['answer' => (int) $answerId, 'question' => $questionId]
        );

        return $answer !== null && ((float) $answer['price'] > 0 || !empty($answer['calcmodel']));
    }

    /**
     * After a selection in a turn: this turn's earlier paid extras (chosen without wanted_for_itself) that a
     * met rule no longer needs go back to their previous answer.
     *
     * @param stdClass|null $turn                  The turn's collector
     * @param int           $justChangedQuestionId the selection just made (never undone here)
     * @return list<array<string, mixed>> what was put back: {questionId, putBackFrom, heldNow, notNeeded}
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::undoUnneededExtras')]
    public function undo(?stdClass $turn, int $cartPositionId, int $justChangedQuestionId): array
    {
        $undone = [];

        if ($turn === null || empty($turn->paidExtras) || !\is_array($turn->paidExtras)) {
            return $undone;
        }

        foreach ($turn->paidExtras as $index => $extra) {
            $extra = Loose::rows($extra);
            $extraQuestionId = Loose::int($extra['questionId'] ?? null);
            $extraSelection = $extra['selection'] ?? null;
            $extraPrevious = $extra['previous'] ?? null;

            if ($extraQuestionId === $justChangedQuestionId || $extraPrevious === '') {
                continue;
            }

            $current = $this->getStoredSelection($cartPositionId, $extraQuestionId);

            if ((string) $current !== Loose::text($extraSelection)) {
                $this->forget($turn, $index);
                continue;
            }

            $others = [];
            foreach (Loose::rows($turn->paidExtras) as $otherIndex => $other) {
                if ($otherIndex !== $index) {
                    $others[] = $other;
                }
            }

            // The selection just made counts as one of this turn's extras too, when it is one
            $others[] = ['questionId' => $justChangedQuestionId, 'selection' => (string) $this->getStoredSelection($cartPositionId, $justChangedQuestionId)];

            $unneeded = $this->getUnneeded($cartPositionId, $extraQuestionId, Loose::text($extraSelection), true, $others);

            if (!$unneeded) {
                continue;
            }

            $response = $this->runtimeApi->run('setSelection', [
                'cartPositionId' => $cartPositionId,
                'questionId' => $extraQuestionId,
                'selection' => $extraPrevious,
            ]);

            $data = Loose::rows($response['data'] ?? $response);

            if (empty($data['accepted'])) {
                continue;
            }

            $this->forget($turn, $index);

            Collector::add($turn, 'actions', [
                'action' => 'set_selection', 'questionId' => $extraQuestionId, 'selection' => $extraPrevious,
                'previous' => $extraSelection, 'accepted' => true, 'outcome' => 'not-needed-undone',
            ]);

            $heldNow = Loose::at($data, 'question', 'outputValue');

            $undone[] = [
                'questionId' => $extraQuestionId,
                'putBackFrom' => $extraSelection,
                'heldNow' => ($heldNow !== null) ? Loose::text($heldNow) : $extraPrevious,
                'notNeeded' => $unneeded,
            ];
        }

        return $undone;
    }

    /**
     * The conditions of a rule that hold now, in words ("Material is Stainless steel 1.4404").
     *
     * @param array<array-key, mixed> $conditions
     * @param array<array-key, mixed> $met        Written to: the sentences
     * @param array<array-key, mixed> $leaveOut   [[questionId, answerId], ...] that are not named
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::collectMetConditions')]
    public function collectMetConditions(array $conditions, array &$met, array $leaveOut = []): void
    {
        foreach ($conditions as $item) {
            $item = Loose::rows($item);
            $kind = $item['kind'] ?? '';

            if ($kind === 'group') {
                $this->collectMetConditions(Loose::rows($item['conditions'] ?? []), $met, $leaveOut);
            } elseif ($kind === 'condition' && !empty($item['satisfied']) && !empty(Loose::at($item, 'question', 'title'))
                && !$this->isConditionOn($item, $leaveOut)) {
                $met[] = Loose::text(Loose::at($item, 'question', 'title')) . ' ' . Loose::text($item['operatorText'] ?? '') . ' '
                    . ((isset($item['valueLabel']) && $item['valueLabel'] !== '') ? Loose::text($item['valueLabel']) : Loose::text($item['value'] ?? null));
            }
        }
    }

    /**
     * Takes one of this turn's paid extras off the collector's list.
     */
    protected function forget(stdClass $turn, int|string $index): void
    {
        $extras = Loose::rows($turn->paidExtras ?? null);
        unset($extras[$index]);
        $turn->paidExtras = $extras;
    }

    /**
     * @return string|null What the configuration holds for a question, as a text (the configuration gives an
     *                     answer's id as a number)
     */
    protected function getStoredSelection(int $cartPositionId, int $questionId): ?string
    {
        $selection = ConfigboxConfiguration::getInstance($cartPositionId)->getSelection($questionId);

        return ($selection !== null) ? Loose::text($selection) : null;
    }
}
