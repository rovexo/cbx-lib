<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Briefing;

use ConfigboxConfiguratorApiHelper;
use KText;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * A product's rules in words, in the page's language: what `availableWhen` says on a question or an answer of
 * the catalog half of the briefing, what get_product_details says, and what the reply checks put in place of a
 * half-said restriction. The model quotes these sentences, so they are written to be read by a visitor: "IP66
 * is only available with Stainless steel 1.4301 or Stainless steel 1.4404 (Material) or with Solid door (Door)."
 * Never the operator form ("if: Material is ... OR ..."), which a live take read out to the visitor.
 *
 * Every word comes from KText (CHATADVISOR_RULE_*), so a store words it in overrides.ini. Rules are catalog
 * data, without state: the sentences stand in the cached catalog block.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Briefing\RuleSentences` in
 * `<customization>/src/Assistant/Advisor/Briefing/`.
 */
class RuleSentences
{
    public function __construct(
        protected Database $database,
        protected RuleExplanations $explanations
    ) {
    }

    /**
     * Every rule of the product in words, as `availableWhen` on its question or answer: all the ways to make it
     * available. A take said IP66 works "only with stainless steel 1.4404 or a special door", leaving 1.4301
     * out: the model is told to quote this list whole or not at all.
     *
     * @param array<array-key, mixed> $structure What ProductStructure::read() answered
     * @return array<array-key, mixed> The structure with availableWhen where a rule can be put in words
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::addRuleAlternatives')]
    public function addAlternatives(array $structure, int $cartPositionId): array
    {
        if (!$cartPositionId || empty($structure['pages'])) {
            return $structure;
        }

        $pages = LooseValue::items($structure['pages']);
        $questionIds = [];

        foreach ($pages as $page) {
            foreach (LooseValue::items(LooseValue::items($page)['questions'] ?? null) as $question) {
                $questionIds[] = LooseValue::number(LooseValue::items($question)['id'] ?? null);
            }
        }

        if (!$questionIds) {
            return $structure;
        }

        $ruled = \array_map('intval', $this->database->getColumn('
			SELECT `id` FROM `#__cbx_questions` WHERE `id` IN (' . \implode(',', $questionIds) . ") AND `rules` NOT IN ('', '[]')
			UNION
			SELECT DISTINCT `question_id` FROM `#__cbx_answers` WHERE `question_id` IN (" . \implode(',', $questionIds) . ") AND `rules` NOT IN ('', '[]')"));

        foreach ($pages as $p => $page) {
            $page = LooseValue::items($page);
            $questions = LooseValue::items($page['questions'] ?? null);
            $changed = false;

            foreach ($questions as $q => $question) {
                $question = LooseValue::items($question);
                $questionId = LooseValue::number($question['id'] ?? null);

                if (!\in_array($questionId, $ruled, true)) {
                    continue;
                }

                $explanation = $this->explanations->get($cartPositionId, $questionId);

                if (!$explanation) {
                    continue;
                }

                $questionChanged = false;

                $text = $this->inWords(LooseValue::items($explanation['rule'] ?? null), LooseValue::text($question['title'] ?? null));

                if ($text !== '') {
                    $question['availableWhen'] = $text;
                    $questionChanged = true;
                }

                $byAnswer = [];

                foreach (LooseValue::items($explanation['answers'] ?? null) as $answer) {
                    $answer = LooseValue::items($answer);
                    $answerText = $this->inWords(LooseValue::items($answer['rule'] ?? null), isset($answer['title']) ? LooseValue::text($answer['title']) : '');

                    if ($answerText !== '') {
                        $byAnswer[LooseValue::number($answer['id'] ?? null)] = $answerText;
                    }
                }

                $answers = LooseValue::items($question['answers'] ?? null);

                foreach ($answers as $a => $answer) {
                    $answer = LooseValue::items($answer);
                    $answerId = LooseValue::number($answer['id'] ?? null);

                    if (isset($byAnswer[$answerId])) {
                        $answer['availableWhen'] = $byAnswer[$answerId];
                        $answers[$a] = $answer;
                        $question['answers'] = $answers;
                        $questionChanged = true;
                    }
                }

                if ($questionChanged) {
                    $questions[$q] = $question;
                    $changed = true;
                }
            }

            if ($changed) {
                $page['questions'] = $questions;
                $pages[$p] = $page;
            }
        }

        $structure['pages'] = $pages;

        return $structure;
    }

    /**
     * A rule as one sentence in the page's language, without the current state.
     *
     * Alternatives of one question stand together, the question named once after them. A rule of "is not"
     * conditions that must all hold (or a negated rule of alternatives) says what the subject is NOT available
     * with.
     *
     * @param array<array-key, mixed> $rule    A projected rule: hasRule, negated, conditions
     * @param string                  $subject What the rule is of: the answer's or question's title
     * @return string '' for no rule, or one that cannot be put in words
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::ruleInWords')]
    public function inWords(array $rule, string $subject): string
    {
        if (empty($rule['hasRule'])) {
            return '';
        }

        $conditions = LooseValue::items($rule['conditions'] ?? null);
        $negated = !empty($rule['negated']);
        $subject = $this->subject($subject);

        // The shape at the top level: alternatives (or), requirements (and) or one condition
        $combinators = [];
        $operators = [];
        $hasGroup = false;

        foreach ($conditions as $item) {
            $item = LooseValue::items($item);
            $kind = $item['kind'] ?? '';

            if ($kind === 'combinator') {
                $combinators[] = (isset($item['operator']) && $item['operator'] === 'or') ? 'or' : 'and';
            } elseif ($kind === 'group') {
                $hasGroup = true;
            } else {
                $operators[] = isset($item['operator']) ? LooseValue::text($item['operator']) : '';
            }
        }

        $combinators = \array_unique($combinators);
        $allNot = $operators && \count(\array_unique($operators)) === 1 && $operators[0] === '!=';
        $allIs = $operators && \count(\array_unique($operators)) === 1 && $operators[0] === '==';

        // "is not A and is not B" - and a negated "A or B" - is "not with A or with B"
        if (!$hasGroup && (($allNot && !$negated && $combinators !== ['or']) || ($allIs && $negated && $combinators !== ['and']))) {
            $phrases = $this->phrases($conditions, true);

            return ($phrases === '') ? '' : \sprintf($this->word('CHATADVISOR_RULE_NOT_WITH', '%1$s is not available with %2$s.'), $subject, $phrases);
        }

        $phrases = $this->phrases($conditions, false);

        if ($phrases === '') {
            return '';
        }

        return $negated
            ? \sprintf($this->word('CHATADVISOR_RULE_NOT_WITH', '%1$s is not available with %2$s.'), $subject, $phrases)
            : \sprintf($this->word('CHATADVISOR_RULE_ONLY_WITH', '%1$s is only available with %2$s.'), $subject, $phrases);
    }

    /**
     * What a rule is of, as a sentence names it: an answer's title up to " - " ("IP66" of "IP66 - dust-tight,
     * strong water jets"), and a long one up to its first comma.
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::ruleSubject')]
    public function subject(string $title): string
    {
        $name = \trim(\explode(' - ', $title)[0]);

        if (\mb_strlen($name) > 30) {
            $name = \trim(\explode(',', $name)[0]);
        }

        return $name;
    }

    /**
     * The conditions as the part after "only available with". Alternatives of one question are joined
     * ("Stainless steel 1.4301 or Stainless steel 1.4404 (Material)"), the next question follows with "or with"
     * / "and with"; a group stands in brackets. With $asAnswers, "is not" reads as the answer itself (the caller
     * says "not available with").
     *
     * @param array<array-key, mixed> $conditions A projected rule's conditions
     * @return string '' when a condition cannot be put in words
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::rulePhrases')]
    public function phrases(array $conditions, bool $asAnswers): string
    {
        $or = $this->word('CHATADVISOR_RULE_WORD_OR', 'or');

        // Runs of "question is answer" alternatives of one question, and everything else on its own
        /** @var list<array{question: string|null, text?: string, answers?: list<string>}> $parts */
        $parts = [];
        /** @var list<string|null> $joins */
        $joins = [];
        $pendingJoin = null;

        foreach ($conditions as $item) {
            $item = LooseValue::items($item);
            $kind = $item['kind'] ?? '';

            if ($kind === 'combinator') {
                $pendingJoin = (isset($item['operator']) && $item['operator'] === 'or') ? 'or' : 'and';

                // "Not with A and not with B" is said "not with A or with B" (the caller checked the joins are alike)
                if ($asAnswers) {
                    $pendingJoin = 'or';
                }

                continue;
            }

            if ($kind === 'group') {
                $inner = $this->phrases(LooseValue::items($item['conditions'] ?? null), $asAnswers);

                if ($inner === '') {
                    return '';
                }

                $parts[] = ['question' => null, 'text' => '(' . $inner . ')'];
                $joins[] = $pendingJoin;
                $pendingJoin = null;

                continue;
            }

            $of = LooseValue::items($item['question'] ?? null);

            if (empty($of['title']) || !isset($item['valueLabel'])) {
                return '';
            }

            $question = LooseValue::text($of['title']);
            $value = ($item['valueLabel'] !== '') ? LooseValue::text($item['valueLabel']) : LooseValue::text($item['value'] ?? null);
            $operator = isset($item['operator']) ? LooseValue::text($item['operator']) : '';

            if ($operator === '==' || ($asAnswers && $operator === '!=')) {
                $last = \count($parts) - 1;

                // Another answer of the question just named, as an alternative: one list, the question once
                if ($last >= 0 && $pendingJoin === 'or' && $parts[$last]['question'] === $question && isset($parts[$last]['answers'])) {
                    $parts[$last]['answers'][] = $value;
                    $pendingJoin = null;

                    continue;
                }

                $parts[] = ['question' => $question, 'answers' => [$value]];
                $joins[] = $pendingJoin;
                $pendingJoin = null;

                continue;
            }

            switch ($operator) {
                case '!=':
                    $text = \sprintf($this->word('CHATADVISOR_RULE_OTHER_THAN', '%1$s other than %2$s'), $question, $value);
                    break;
                case '<':
                    $text = \sprintf($this->word('CHATADVISOR_RULE_BELOW', '%1$s below %2$s'), $question, $value);
                    break;
                case '<=':
                    $text = \sprintf($this->word('CHATADVISOR_RULE_UP_TO', '%1$s up to %2$s'), $question, $value);
                    break;
                case '>=':
                    $text = \sprintf($this->word('CHATADVISOR_RULE_FROM', '%1$s from %2$s'), $question, $value);
                    break;
                case '>':
                    $text = \sprintf($this->word('CHATADVISOR_RULE_ABOVE', '%1$s above %2$s'), $question, $value);
                    break;
                default:
                    return '';
            }

            $parts[] = ['question' => $question, 'text' => $text];
            $joins[] = $pendingJoin;
            $pendingJoin = null;
        }

        $out = '';

        foreach ($parts as $i => $part) {
            $text = isset($part['answers'])
                ? \sprintf($this->word('CHATADVISOR_RULE_ANSWER_OF', '%1$s (%2$s)'), \implode(' ' . $or . ' ', $part['answers']), $part['question'])
                : ($part['text'] ?? '');

            if ($i === 0) {
                $out = $text;

                continue;
            }

            $out .= ' ' . (($joins[$i] === 'or') ? $this->word('CHATADVISOR_RULE_OR_WITH', 'or with') : $this->word('CHATADVISOR_RULE_AND_WITH', 'and with')) . ' ' . $text;
        }

        return $out;
    }

    /**
     * The rules of a product's questions and answers, projected without a configuration (rules are catalog
     * data), with the labels in the current language.
     *
     * @return array<int, array{rule: mixed, answers: array<int, mixed>}> Question id => its rule and its answers'
     *         rules by answer id, only where something has a rule; a rule is hasRule, negated, conditions
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getProductRules')]
    public function ofProduct(int $productId): array
    {
        $rows = $this->database->getRows('
			SELECT q.`id` AS `question_id`, 0 AS `answer_id`, q.`rules`
			FROM `#__cbx_questions` AS q JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`
			WHERE p.`product_id` = ' . $productId . " AND q.`rules` NOT IN ('', '[]')
			UNION ALL
			SELECT q.`id`, a.`id`, a.`rules`
			FROM `#__cbx_answers` AS a JOIN `#__cbx_questions` AS q ON q.`id` = a.`question_id`
			JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`
			WHERE p.`product_id` = " . $productId . " AND a.`rules` NOT IN ('', '[]')");

        $out = [];

        foreach ($rows as $row) {
            $projected = $this->projectRule((string) ($row['rules'] ?? ''));

            if (empty(LooseValue::items($projected)['hasRule'])) {
                continue;
            }

            $questionId = (int) ($row['question_id'] ?? 0);

            if (!isset($out[$questionId])) {
                $out[$questionId] = ['rule' => ['hasRule' => false], 'answers' => []];
            }

            if ((int) ($row['answer_id'] ?? 0)) {
                $out[$questionId]['answers'][(int) $row['answer_id']] = $projected;
            } else {
                $out[$questionId]['rule'] = $projected;
            }
        }

        return $out;
    }

    /**
     * @param string $rules A question's or an answer's stored rules
     * @return mixed The rule as the runtime API projects it without a configuration: hasRule, negated, conditions
     */
    protected function projectRule(string $rules): mixed
    {
        return ConfigboxConfiguratorApiHelper::projectRule($rules, [], true);
    }

    /**
     * @return string A word or pattern of the sentences in the page's language
     */
    protected function word(string $key, string $default): string
    {
        return LooseValue::text(KText::_($key, $default));
    }
}
