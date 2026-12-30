<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Briefing;

use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The LIVE half of what the model knows about a configuration, re-read for every message: what is selected right
 * now, which required questions are still open, which questions do not apply and which answers cannot be
 * selected, each with the reason.
 *
 * The visitor clicks in the page between messages, so this block is never cached and overrides whatever was said
 * earlier in the conversation. The lines are fixed English: they are read by the model.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Briefing\LiveState` in
 * `<customization>/src/Assistant/Advisor/Briefing/`.
 */
class LiveState
{
    public function __construct(protected RuleExplanations $explanations)
    {
    }

    /**
     * @param array<array-key, mixed> $structure         What ProductStructure::read() answered for the position
     * @param array<array-key, mixed> $currentSelections The selections of the position, one line each
     * @return string The lines of the block, without its heading
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::buildLiveStateBlock')]
    public function build(array $structure, array $currentSelections, int $cartPositionId = 0): string
    {
        $lines = [];

        $lines[] = 'Selections right now:';
        $lines[] = \count($currentSelections) ? '  ' . \implode("\n  ", \array_map(LooseValue::text(...), $currentSelections)) : '  (nothing selected)';

        $notApplying = [];
        $notSelectable = [];
        $defaultsUnavailable = [];
        $open = [];
        $blockers = [];

        foreach (LooseValue::items($structure['pages'] ?? null) as $page) {
            $page = LooseValue::items($page);

            foreach (LooseValue::items($page['questions'] ?? null) as $question) {
                $question = LooseValue::items($question);
                $questionId = LooseValue::text($question['id'] ?? null);
                $questionTitle = LooseValue::text($question['title'] ?? null);

                $label = $questionTitle . ' [#' . $questionId . ', page ' . LooseValue::text($page['id'] ?? null) . ']';

                if (isset($question['applies']) && !$question['applies']) {
                    $blockers[$questionId] = $this->explanations->get($cartPositionId, LooseValue::number($question['id'] ?? null));
                    $notApplying[] = $label . $this->explanations->describeRule($blockers[$questionId], 0);

                    continue;
                }

                if (!empty($question['required']) && empty($question['answered'])) {
                    $open[] = $label;
                }

                foreach (LooseValue::items($question['answers'] ?? null) as $answer) {
                    $answer = LooseValue::items($answer);

                    if (isset($answer['selectable']) && !$answer['selectable']) {
                        if (!isset($blockers[$questionId])) {
                            $blockers[$questionId] = $this->explanations->get($cartPositionId, LooseValue::number($question['id'] ?? null));
                        }

                        $answerTitle = LooseValue::text($answer['title'] ?? null);
                        $answerId = LooseValue::text($answer['id'] ?? null);

                        $notSelectable[] = $answerTitle . ' [#' . $answerId . '] of ' . $questionTitle
                            . $this->explanations->describeRule($blockers[$questionId], LooseValue::number($answer['id'] ?? null));

                        if (!empty($answer['isDefault'])) {
                            $defaultsUnavailable[] = $answerTitle . ' [#' . $answerId . '] of ' . $questionTitle . ' [#' . $questionId . ']';
                        }
                    }
                }
            }
        }

        $lines[] = 'Still open (required, unanswered): ' . (\count($open) ? \implode('; ', $open) : 'none - the configuration is complete');

        if (\count($notApplying)) {
            $lines[] = 'Questions that do NOT apply right now: ' . \implode('; ', $notApplying);
        }

        if (\count($notSelectable)) {
            $lines[] = 'Answers that CANNOT be selected right now and are NOT selected (a rule disables them; what it needs is named - where it says OR, any ONE of them is enough): ' . \implode('; ', $notSelectable);
        }

        if (\count($defaultsUnavailable)) {
            $lines[] = 'The catalog flags these as the preset default, but they are NOT available in this'
                . ' configuration and NOT selected - do NOT call them the default, selected or included, or offer them: ' . \implode('; ', $defaultsUnavailable);
        }

        return \implode("\n", $lines);
    }
}
