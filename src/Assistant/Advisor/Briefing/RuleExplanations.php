<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Briefing;

use Exception;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Assistant\Advisor\Tools\RuntimeApi;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Why a question or an answer is not available in a configuration right now, as the live half of the briefing
 * prints it: " - needs Material is Stainless steel 1.4301 (now: Powder-coated steel) OR Door is Solid door".
 *
 * The lines are fixed English: they are read by the model, not by a person. They change with every selection,
 * so they stand in the live block and never in the cached catalog block.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Briefing\RuleExplanations` in
 * `<customization>/src/Assistant/Advisor/Briefing/`.
 */
class RuleExplanations
{
    public function __construct(protected RuntimeApi $runtimeApi)
    {
    }

    /**
     * Why a question and its answers are or are not available in this configuration: explainQuestion's answer,
     * each rule with its conditions, and `blockedBy`.
     *
     * @return array<array-key, mixed> Empty without a configuration and when the runtime API refuses
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getExplanation')]
    public function get(int $cartPositionId, int $questionId): array
    {
        if (!$cartPositionId) {
            return [];
        }

        try {
            $response = $this->runtimeApi->run('explainQuestion', [
                'cartPositionId' => $cartPositionId,
                'questionId' => $questionId,
            ]);
        } catch (Exception $e) {
            return [];
        }

        return (isset($response['data']) && \is_array($response['data'])) ? $response['data'] : [];
    }

    /**
     * The reason as the live block prints it, from the whole rule of a question ($answerId 0) or of one of its
     * answers. A rule of one condition reads as describeBlockers() prints it.
     *
     * The and/or is the point. The failing conditions alone, listed, read as a recipe: an advisor told that IP66
     * "needs" stainless steel and the double-lip door chose the stainless steel and bought the door as well,
     * though the store's rule asks for either.
     *
     * @param array<array-key, mixed> $explanation What get() answered
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::describeRule')]
    public function describeRule(array $explanation, int $answerId): string
    {
        $blockers = (isset($explanation['blockedBy']) && \is_array($explanation['blockedBy'])) ? $explanation['blockedBy'] : [];
        $rule = LooseValue::items($explanation['rule'] ?? null);

        if ($answerId) {
            $rule = [];

            foreach (LooseValue::items($explanation['answers'] ?? null) as $answer) {
                $answer = LooseValue::items($answer);

                if (LooseValue::number($answer['id'] ?? null) === $answerId) {
                    $rule = LooseValue::items($answer['rule'] ?? null);
                }
            }
        }

        $conditions = LooseValue::items($rule['conditions'] ?? null);
        $text = (\count($conditions) > 1) ? $this->describeConditions($conditions) : '';

        if ($text === '') {
            return $this->describeBlockers($blockers, $answerId);
        }

        return ' - needs ' . (!empty($rule['negated']) ? 'NOT (' . $text . ')' : $text);
    }

    /**
     * Conditions, AND/OR and brackets in words.
     *
     * @param array<array-key, mixed> $conditions A projected rule's `conditions`
     * @return string '' when a condition cannot be put in words (a calculation, a customer group): the caller
     *                falls back to the failing conditions
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::describeConditions')]
    public function describeConditions(array $conditions): string
    {
        $parts = [];

        foreach ($conditions as $item) {
            $item = LooseValue::items($item);
            $kind = $item['kind'] ?? '';

            if ($kind === 'combinator') {
                $parts[] = (isset($item['operator']) && $item['operator'] === 'or') ? 'OR' : 'AND';

                continue;
            }

            if ($kind === 'group') {
                $inner = $this->describeConditions(LooseValue::items($item['conditions'] ?? null));

                if ($inner === '') {
                    return '';
                }

                $parts[] = '(' . $inner . ')';

                continue;
            }

            $question = LooseValue::items($item['question'] ?? null);

            if (empty($question['title']) || !isset($item['valueLabel'])) {
                return '';
            }

            $value = ($item['valueLabel'] !== '') ? $item['valueLabel'] : LooseValue::text($item['value'] ?? null);
            $now = (isset($item['currentValueLabel']) && $item['currentValueLabel'] !== '') ? $item['currentValueLabel'] : 'nothing chosen';

            $parts[] = LooseValue::text($question['title']) . ' ' . LooseValue::text($item['operatorText'] ?? null) . ' ' . LooseValue::text($value)
                . (!empty($item['satisfied']) ? ' (met)' : ' (now: ' . LooseValue::text($now) . ')');
        }

        return \implode(' ', $parts);
    }

    /**
     * What blocks a question or its answers in this configuration: explainQuestion's `blockedBy`.
     *
     * @return array<array-key, mixed> The blockers; an answer's carry forAnswerId
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getBlockers')]
    public function getBlockers(int $cartPositionId, int $questionId): array
    {
        if (!$cartPositionId) {
            return [];
        }

        try {
            $response = $this->runtimeApi->run('explainQuestion', [
                'cartPositionId' => $cartPositionId,
                'questionId' => $questionId,
            ]);
        } catch (Exception $e) {
            return [];
        }

        $data = LooseValue::items($response['data'] ?? null);

        return (isset($data['blockedBy']) && \is_array($data['blockedBy'])) ? $data['blockedBy'] : [];
    }

    /**
     * The failing conditions as the live block prints them: " - needs Drive is Motor with remote control (now:
     * Crank handle)". For a question ($answerId 0) its own rule's blockers, for an answer that answer's.
     *
     * @param array<array-key, mixed> $blockers explainQuestion's `blockedBy`
     * @return string '' when the rule names nothing a visitor could change (a calculation, say)
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::describeBlockers')]
    public function describeBlockers(array $blockers, int $answerId): string
    {
        $parts = [];

        foreach ($blockers as $blocker) {
            $blocker = LooseValue::items($blocker);
            $forAnswer = isset($blocker['forAnswerId']) ? LooseValue::number($blocker['forAnswerId']) : 0;

            if ($forAnswer !== $answerId) {
                continue;
            }

            $needs = LooseValue::items($blocker['needs'] ?? null);
            $value = (isset($needs['valueLabel']) && $needs['valueLabel'] !== '') ? $needs['valueLabel'] : ($needs['value'] ?? '');
            $operator = $needs['operatorText'] ?? ($needs['operator'] ?? '');
            $now = (isset($blocker['currently']) && $blocker['currently'] !== '') ? $blocker['currently'] : 'nothing chosen';

            $parts[] = LooseValue::text($blocker['title'] ?? '') . ' ' . LooseValue::text($operator) . ' ' . LooseValue::text($value) . ' (now: ' . LooseValue::text($now) . ')';
        }

        // '; ' rather than 'and': the rule may be an OR, and the list is what fails, not a recipe.
        return \count($parts) ? ' - needs ' . \implode('; ', \array_unique($parts)) : '';
    }
}
