<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Replies;

use KText;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\RuleSentences;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Reply check: a sentence that lists the answers of a question something else works with ("the cooling unit
 * runs on 230 V or 400 V") and leaves out one that no rule of its own restricts gets the whole list.
 *
 * A list of a rule's alternatives, with the rule's subject named, is RuleClaimChecks' and left alone here.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Replies\ChoiceListChecks`.
 */
class ChoiceListChecks
{
    public function __construct(
        protected AnswerMatchers $matchers,
        protected RuleClaimChecks $ruleClaims,
        protected ReplyWords $words,
        protected RuleSentences $rules
    ) {
    }

    /**
     * @param string $text The reply
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::completeChoiceLists')]
    public function complete(string $text, int $productId): string
    {
        $cue = '/(?<!\p{L})(?:braucht|brauchen|benötigt|benötigen|möglich|erhältlich|verfügbar|wählbar|gibt es|läuft|funktioniert|needs?|requires?|possible|available|works|runs)(?!\p{L})/iu';
        $or = '/(?<!\p{L})(?:oder|or)(?!\p{L})/iu';

        if (!\preg_match($cue, $text) || !\preg_match($or, $text)) {
            return $text;
        }

        $matchers = $this->matchers->get($productId);
        $rules = $this->rules->ofProduct($productId);
        $claims = $this->ruleClaims->getIndex($productId);

        // Per question: its answers in the catalog's order, each with its words and whether a rule of its own
        // restricts it
        $questions = [];

        foreach ($matchers as $matcher) {
            $questionId = $matcher['questionId'];
            $matcher['ruled'] = !empty(TraceValues::at($rules, $questionId, 'answers', $matcher['answerId'], 'hasRule'));
            $questions[$questionId][] = $matcher;
        }

        $lines = \explode("\n", $text);

        foreach ($lines as $l => $line) {
            $sentences = $this->words->splitSentences($line);

            foreach ($sentences as $s => $sentence) {
                if (!\preg_match($cue, $sentence) || !\preg_match($or, $sentence)) {
                    continue;
                }

                $lower = \mb_strtolower($sentence);

                foreach ($questions as $questionId => $answers) {
                    if (\count($answers) < 3) {
                        continue;
                    }

                    // Where each answer is named: [start, end] in the lower-case sentence
                    $named = [];

                    foreach ($answers as $index => $answer) {
                        foreach ($answer['words'] as $word) {
                            if (\preg_match('/(?<![\p{L}\d])' . \preg_quote($word, '/') . '(?!\d|[.,]\d)/u', $lower, $found, PREG_OFFSET_CAPTURE)) {
                                $named[$index] = [$found[0][1], $found[0][1] + \strlen($found[0][0])];

                                break;
                            }
                        }
                    }

                    if (\count($named) < 2) {
                        continue;
                    }

                    // What the list is for: an answer of another question ("für das Kühlgerät")
                    $forAnother = false;

                    foreach ($matchers as $other) {
                        if ($other['questionId'] !== $questionId && $this->words->namesWord($this->words->withPlainNumbers($sentence), $other['words'])) {
                            $forAnother = true;

                            break;
                        }
                    }

                    if (!$forAnother) {
                        continue;
                    }

                    $missing = [];

                    foreach ($answers as $index => $answer) {
                        if (!isset($named[$index]) && !$answer['ruled']) {
                            $missing[] = $index;
                        }
                    }

                    if (!$missing) {
                        continue;
                    }

                    // A rule's alternatives of this question, the rule's subject named: RuleClaimChecks has it
                    $aboutRule = false;

                    foreach ($claims as $claim) {
                        if (\in_array($questionId, $claim['altQuestions'], true) && $this->words->findWords($sentence, $claim['words']) !== false) {
                            $aboutRule = true;
                        }
                    }

                    if ($aboutRule) {
                        continue;
                    }

                    // The list from the first named answer to the end of the last one, with "or" in it
                    $start = \min(\array_column($named, 0));
                    $end = \max(\array_column($named, 1));

                    // The word the last name ends in ("400 V" of "400")
                    if (\preg_match('/^[^\s,.;:!?()]*(?:\s[A-Za-z]{1,3}(?![\p{L}]))?/u', \substr($lower, $end), $rest)) {
                        $end += \strlen($rest[0]);
                    }

                    if (!\preg_match($or, \substr($sentence, $start, $end - $start))) {
                        continue;
                    }

                    $indexes = \array_unique(\array_merge(\array_keys($named), $missing));
                    \sort($indexes);
                    $titles = [];

                    foreach ($indexes as $index) {
                        $titles[] = $this->words->shortAnswerTitle($answers[$index]['title'], \array_column($answers, 'title'));
                    }

                    $last = \array_pop($titles);
                    $list = ($titles ? \implode(', ', $titles) . ' ' . TraceValues::text(KText::_('CHATADVISOR_RULE_WORD_OR', 'or')) . ' ' : '') . $last;

                    $sentences[$s] = \substr($sentence, 0, $start) . $list . \substr($sentence, $end);
                    $sentence = $sentences[$s];
                    $lower = \mb_strtolower($sentence);
                }
            }

            $lines[$l] = \implode(' ', $sentences);
        }

        return \implode("\n", $lines);
    }
}
