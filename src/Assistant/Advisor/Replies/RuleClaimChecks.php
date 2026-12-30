<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Replies;

use Rovexo\CbxCore\Assistant\Advisor\Briefing\ProductStructure;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\RuleSentences;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Reply check: a sentence that restricts an answer ("only with", "nur mit", "requires", "no longer offered
 * with") and names some of the alternatives its rule allows, but not all, is replaced by the rule's sentence:
 * "IP66 is only available with Stainless steel 1.4301, brushed or Stainless steel 1.4404 (Material) or with
 * Solid door, double-lip gasket and 4-point lock (Door)."
 *
 * "Must" counts too, and "for that" / "dafür" before a list joined by or; so do "needs" / "braucht" /
 * "erforderlich", unless negated just before ("nicht nötig"), and a choice offered "between" alternatives, the
 * subject named in that sentence or the one before. "Required for IP66" names the subject after the restricting
 * words.
 *
 * Last, a reply that names two or more of a rule's alternatives but not all of them anywhere gets the rule's
 * sentence added as a paragraph of its own, once.
 *
 * Only rules that are a plain choice (alternatives joined by OR, each "question is answer") are checked - the
 * claim the model shortens. Rules are catalog data, so this needs no configuration: it runs on the configurator
 * and in the finder.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Replies\RuleClaimChecks`.
 *
 * @phpstan-type Claim array{name: string, words: list<string>, alternatives: list<list<string>>, contextWords: list<string>, altQuestions: list<int>, valueWords: list<list<string>>, rule: string}
 */
class RuleClaimChecks
{
    public function __construct(protected ReplyWords $words, protected ProductStructure $structure, protected RuleSentences $rules)
    {
    }

    /**
     * @param string $text The reply
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::completeRuleClaims')]
    public function complete(string $text, int $productId): string
    {
        $cue = '/(?<!\p{L})(?:only(?: (?:possible|available|offered|works|comes))? (?:with|if|when|in combination with|together with)|requires?|no longer (?:available|offered|possible)|not (?:available|offered|possible) with|nur (?:mit|bei|in Verbindung mit|zusammen mit|wenn|möglich|erhältlich|wählbar)|setzt|erfordert|muss|müssen|must|has to|have to|nicht mehr (?:angeboten|möglich|verfügbar|erhältlich|wählbar)|nicht (?:möglich|verfügbar|erhältlich|wählbar) (?:mit|bei))(?!\p{L})/iu';

        // Needing words: they restrict unless negated just before ("ist nicht nötig", "is not needed")
        $need = '/(?<!\p{L})(?:needs?|needed|required|necessary|braucht|brauchen|benötigt|benötigen|erforderlich|nötig|notwendig|vorgeschrieben|Pflicht)(?!\p{L})/iu';
        $negation = '/(?<!\p{L})(?:nicht|kein|keine|keinen|not|no|never|nie|unbedingt|strictly)(?:\s+\p{L}+)?\s*$|n\'t\s*$/iu';

        // "Required for IP66": the subject after the restricting words
        $forCue = '/(?<!\p{L})(?:needed|required|necessary|erforderlich|nötig|notwendig|vorgeschrieben|Pflicht)\s+(?:for|für)(?!\p{L})/iu';

        // "For that" counts only before a list joined by or: "IP66 ... und dafür Edelstahl 1.4301 oder 1.4404"
        $weakCue = '/(?<!\p{L})(?:dafür|hierfür|for that|for this|for it)(?!\p{L})/iu';
        // A choice between alternatives, the subject in this sentence or the one before
        $betweenCue = '/(?<!\p{L})(?:zwischen|between|entweder|either)(?!\p{L})/iu';
        $or = '/(?<!\p{L})(?:oder|or)(?!\p{L})/iu';

        $claims = $this->getIndex($productId);

        if (!$claims) {
            return $text;
        }

        if (\preg_match($cue, $text) || \preg_match($need, $text) || \preg_match($weakCue, $text) || \preg_match($betweenCue, $text)) {
            $text = $this->completeSentences($text, $claims, $cue, $need, $negation, $forCue, $weakCue, $betweenCue, $or);
        }

        // The whole reply: two or more alternatives of a rule named, but not all
        $added = [];

        foreach ($claims as $claim) {
            if (\count($claim['alternatives']) < 3 || $claim['rule'] === '' || isset($added[$claim['rule']]) || \strpos($text, $claim['rule']) !== false) {
                continue;
            }

            $named = 0;

            foreach ($claim['alternatives'] as $alternative) {
                if ($this->words->findWords($text, $alternative) !== false) {
                    $named++;
                }
            }

            if ($named >= 2 && $named < \count($claim['alternatives'])) {
                $added[$claim['rule']] = true;
            }
        }

        return $added ? \rtrim($text) . "\n\n" . \implode("\n\n", \array_keys($added)) : $text;
    }

    /**
     * The sentence pass of complete(): each pattern is one of its own.
     *
     * @param array<array-key, Claim> $claims getIndex()
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::completeRuleSentences')]
    public function completeSentences(string $text, array $claims, string $cue, string $need, string $negation, string $forCue, string $weakCue, string $betweenCue, string $or): string
    {
        $lines = \explode("\n", $text);

        foreach ($lines as $l => $line) {
            $sentences = $this->words->splitSentences($line);
            $previous = '';

            foreach ($sentences as $s => $sentence) {
                // Every restricting word, every needing word not negated just before it, and every weak one that
                // a list joined by or follows
                $cues = [];
                \preg_match_all($cue, $sentence, $found, PREG_OFFSET_CAPTURE);

                foreach ($found[0] as $match) {
                    $cues[] = $match[1];
                }

                $needAt = [];
                \preg_match_all($need, $sentence, $found, PREG_OFFSET_CAPTURE);

                foreach ($found[0] as $match) {
                    if (!\preg_match($negation, \substr($sentence, 0, $match[1]))) {
                        $cues[] = $match[1];
                        $needAt[$match[1]] = true;
                    }
                }

                \preg_match_all($weakCue, $sentence, $found, PREG_OFFSET_CAPTURE);

                foreach ($found[0] as $match) {
                    if (\preg_match($or, \substr($sentence, $match[1]))) {
                        $cues[] = $match[1];
                    }
                }

                $between = false;
                \preg_match_all($betweenCue, $sentence, $found, PREG_OFFSET_CAPTURE);

                foreach ($found[0] as $match) {
                    if (\preg_match($or, \substr($sentence, $match[1])) || \preg_match('/(?<!\p{L})(?:und|and)(?!\p{L})/iu', \substr($sentence, $match[1]))) {
                        $cues[] = $match[1];
                        $between = true;
                    }
                }

                $forAt = false;

                if (\preg_match($forCue, $sentence, $forFound, PREG_OFFSET_CAPTURE) && !\preg_match($negation, \substr($sentence, 0, $forFound[0][1]))) {
                    $forAt = $forFound[0][1];
                }

                if (!$cues && $forAt === false) {
                    $previous = $sentence;

                    continue;
                }

                foreach ($claims as $claim) {
                    $mentionAt = $this->words->findWords($sentence, $claim['words']);
                    $byPronoun = ($mentionAt === false && \preg_match('/^\W*(?:Die|Das|Diese|Dieses|Dies|Sie|Er|Es|Dafür|Hierfür|It|This|That|They|These|For that|For this)(?!\p{L})/u', $sentence)
                        && $this->words->findWords($previous, $claim['words']) !== false);
                    // A choice "between" alternatives just after the subject was named
                    $byBetween = ($mentionAt === false && $between && $this->words->findWords($previous, $claim['words']) !== false);
                    // "Required for IP66": the subject after the words
                    $byFor = ($forAt !== false && $mentionAt !== false && $mentionAt > $forAt);

                    // The subject comes before a restricting word
                    if (!$byPronoun && !$byBetween && !$byFor && ($mentionAt === false || !$cues || \max($cues) < $mentionAt)) {
                        continue;
                    }

                    $after = ($byPronoun || $byBetween || $byFor) ? $sentence : \substr($sentence, (int) $mentionAt);

                    if ($this->words->findWords($after, $claim['contextWords']) === false) {
                        continue;
                    }

                    // Only a sentence that states this rule is replaced. One naming a value of the ruled question
                    // is about that value; one where an alternative is what needs something ("Anschlussspannung:
                    // das Kühlgerät braucht eine eigene Zuleitung") is about the alternative - both stay as
                    // written. Only a needing word makes the alternative before it the one in need: "UL-508A für
                    // Nordamerika wird mit dem Kühlgerät nicht mehr angeboten" restricts UL-508A.
                    if ($this->words->namesAnyOf($sentence, $claim['valueWords'])) {
                        continue;
                    }

                    if (!$byPronoun && !$byBetween && !$byFor) {
                        $cueAfter = null;

                        foreach ($cues as $cueAt) {
                            if ($cueAt > $mentionAt && ($cueAfter === null || $cueAt < $cueAfter)) {
                                $cueAfter = $cueAt;
                            }
                        }

                        if ($cueAfter !== null && isset($needAt[$cueAfter]) && $this->words->namesAnyOf(\substr($sentence, (int) $mentionAt, $cueAfter - (int) $mentionAt), $claim['alternatives'])) {
                            continue;
                        }
                    }

                    $named = 0;

                    foreach ($claim['alternatives'] as $alternative) {
                        if ($this->words->findWords($after, $alternative) !== false) {
                            $named++;
                        }
                    }

                    if ($named === \count($claim['alternatives'])) {
                        continue;
                    }

                    // The new kinds of cue speak of the alternatives by name
                    if (($byBetween || $byFor) && !$named) {
                        continue;
                    }

                    // The list marker stays, the bold of a label goes with the label ("- **Door:** ...")
                    \preg_match('/^[ \t>]*(?:[-*][ \t]+|\d+\.[ \t]+)?/u', $sentence, $lead);
                    $sentences[$s] = ($lead[0] ?? '') . $claim['rule'];

                    break;
                }

                $previous = $sentence;
            }

            $lines[$l] = \implode(' ', $sentences);
        }

        return \implode("\n", $lines);
    }

    /**
     * The product's plain-choice rules: per answer or question whose rule is alternatives joined by OR, each
     * "question is answer" - its name, the words that name it, the words that name each alternative and the
     * words of the alternatives' questions, and the rule in words.
     *
     * Words that name an answer are those of its title its sibling answers do not share ("1.4301", "gebürstet",
     * but not "Edelstahl"), and a code with a digit ("UL-508A" of "UL-508A-Listung").
     *
     * @return list<Claim>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getRuleClaimIndex')]
    public function getIndex(int $productId): array
    {
        $structure = $this->structure->read($productId, 0);
        $rules = $this->rules->ofProduct($productId);
        $questions = StructureReading::questions($structure);
        $titlesOfQuestion = [];

        foreach ($questions as $question) {
            $titlesOfQuestion[TraceValues::int($question['id'] ?? null)] = StructureReading::answerTitles($question);
        }

        $claims = [];

        foreach ($questions as $question) {
            $questionId = TraceValues::int($question['id'] ?? null);
            $questionTitle = TraceValues::text($question['title'] ?? null);
            $ruled = $rules[$questionId] ?? null;
            $subjects = [];

            if (!$ruled) {
                continue;
            }

            if (!empty(TraceValues::at($ruled, 'rule', 'hasRule'))) {
                $subjects[] = ['rule' => 'question', 'title' => $questionTitle, 'siblings' => []];
            }

            foreach (StructureReading::answerTitles($question) as $answerId => $answerTitle) {
                if (!empty(TraceValues::at($ruled, 'answers', $answerId, 'hasRule'))) {
                    $siblings = $titlesOfQuestion[$questionId] ?? [];
                    unset($siblings[$answerId]);
                    $subjects[] = ['rule' => $answerId, 'title' => $answerTitle, 'siblings' => $siblings];
                }
            }

            foreach ($subjects as $subject) {
                $rule = ($subject['rule'] === 'question') ? TraceValues::at($ruled, 'rule') : TraceValues::at($ruled, 'answers', $subject['rule']);

                if (!\is_array($rule) || empty($rule['hasRule']) || !empty($rule['negated'])) {
                    continue;
                }

                // A plain choice: condition OR condition OR ..., each "question is answer"
                $alternatives = [];
                $contextWords = [];
                $altQuestions = [];
                $plain = true;

                foreach (TraceValues::items($rule['conditions'] ?? null) as $item) {
                    $kind = TraceValues::at($item, 'kind') ?? '';
                    $operator = TraceValues::at($item, 'operator');

                    if ($kind === 'combinator') {
                        if ($operator !== 'or') {
                            $plain = false;
                        }

                        continue;
                    }

                    if ($kind !== 'condition' || $operator !== '==' || empty(TraceValues::at($item, 'question', 'id'))) {
                        $plain = false;

                        continue;
                    }

                    $conditionQuestion = TraceValues::int(TraceValues::at($item, 'question', 'id'));
                    $conditionQuestionTitle = TraceValues::text(TraceValues::at($item, 'question', 'title'));
                    $altQuestions[] = $conditionQuestion;
                    $answerTitles = $titlesOfQuestion[$conditionQuestion] ?? [];
                    $valueId = TraceValues::int(TraceValues::at($item, 'value'));
                    $title = $answerTitles[$valueId] ?? TraceValues::text(TraceValues::at($item, 'valueLabel'));
                    unset($answerTitles[$valueId]);
                    $alternatives[] = $this->words->namingWords($title, $answerTitles);
                    $contextWords = \array_merge($contextWords, $this->words->namingWords($conditionQuestionTitle, []), $this->words->namingWords($title, []));

                    // The question's own name, short words too: "Das erfordert die richtige Tür dafür."
                    foreach (\preg_split('/[\s,;:()\/]+/u', \mb_strtolower($conditionQuestionTitle)) ?: [] as $titleWord) {
                        if (\mb_strlen($titleWord) >= 3) {
                            $contextWords[] = $titleWord;
                        }
                    }

                    foreach ($answerTitles as $sibling) {
                        $contextWords = \array_merge($contextWords, $this->words->namingWords($sibling, []));
                    }
                }

                $words = $this->words->namingWords($subject['title'], $subject['siblings']);

                // A question's rule: its answers' names. A sentence naming one speaks of which value to take
                // ("Das Kühlgerät läuft mit 230 V oder 400 V"), not of whether the question is there at all.
                $valueWords = [];

                if ($subject['rule'] === 'question') {
                    $values = $titlesOfQuestion[$questionId] ?? [];

                    foreach ($values as $valueId => $valueTitle) {
                        $others = $values;
                        unset($others[$valueId]);
                        $valueWords[] = $this->words->namingWords($valueTitle, $others);
                    }
                }

                if (!$plain || !$alternatives || !$words) {
                    continue;
                }

                $claims[] = [
                    'name' => $this->rules->subject($subject['title']),
                    'words' => $words,
                    'alternatives' => $alternatives,
                    'contextWords' => \array_values(\array_unique($contextWords)),
                    'altQuestions' => \array_values(\array_unique($altQuestions)),
                    'valueWords' => $valueWords,
                    'rule' => $this->rules->inWords($rule, $subject['title']),
                ];
            }
        }

        return $claims;
    }
}
