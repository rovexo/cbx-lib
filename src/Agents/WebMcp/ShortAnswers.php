<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\WebMcp;

use ConfigboxPrices;
use ConfigboxStorefrontMcpHelper;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Loose;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * What the runtime API says, cut down to what an assistant in a browser needs. Such an assistant reads little, and a
 * product can have hundreds of answers.
 *
 * Prices are passed on where the runtime gave one: whether the visitor may see them is decided there.
 */
class ShortAnswers
{
    public const QUESTIONS_AT_ONCE = 40;

    public const ANSWERS_AT_ONCE = 40;

    protected const TEXT_LENGTH = 200;

    /**
     * @param array<array-key, mixed> $structure     getStructure
     * @param array<array-key, mixed> $configuration getConfiguration
     * @return array<string, mixed>
     */
    public function configuration(array $structure, array $configuration, int $offset = 0): array
    {
        $questions = [];

        foreach ($this->getQuestions($structure) as $question) {
            if (Loose::at($question, 'applies') === false || Loose::at($question, 'takesSelection') === false) {
                continue;
            }

            $entry = ['id' => Loose::int(Loose::at($question, 'id')), 'question' => $this->text(Loose::at($question, 'title'))];
            $entry['answer'] = empty(Loose::at($question, 'answered')) ? null : $this->text(Loose::at($question, 'outputValue'));

            if (!empty(Loose::at($question, 'required'))) {
                $entry['required'] = true;
            }

            $questions[] = $entry;
        }

        return ['product' => $this->text(Loose::at($structure, 'product', 'title'))]
            + $this->state($configuration)
            + $this->part('questions', $questions, $offset, self::QUESTIONS_AT_ONCE);
    }

    /**
     * Where the configuration stands: open required questions and the price.
     *
     * @param array<array-key, mixed> $configuration getConfiguration, or setSelection's answer
     * @return array<string, mixed>
     */
    public function state(array $configuration): array
    {
        $out = ['complete' => !empty($configuration['complete'])];
        $open = [];

        foreach (Loose::rows($configuration['openQuestions'] ?? null) as $question) {
            $id = Loose::at($question, 'id') ?? Loose::at($question, 'questionId');
            $open[] = ['id' => Loose::int($id), 'question' => $this->text(Loose::at($question, 'title'))];
        }

        if ($open) {
            $out['open'] = \array_slice($open, 0, self::QUESTIONS_AT_ONCE);
        }

        $price = $this->price($configuration['price'] ?? null);

        return $out + (($price !== '') ? ['price' => $price] : []);
    }

    /**
     * @param array<array-key, mixed> $question One question of getStructure
     * @return array<string, mixed>
     */
    public function answers(array $question, int $offset = 0): array
    {
        $out = [
            'question_id' => Loose::int($question['id'] ?? null),
            'question' => $this->text($question['title'] ?? null),
            'answer' => empty($question['answered']) ? null : $this->text($question['outputValue'] ?? null),
        ];

        if (($question['applies'] ?? true) === false) {
            return $out + ['note' => 'This question is not asked with the current answers. ' . WebMcpTools::EXPLAIN_UNAVAILABLE . ' says why.'];
        }

        if (Loose::text($question['type'] ?? null) === 'upload') {
            return $out + ['note' => 'This question takes a file. Only the visitor can add it, on the page.'];
        }

        $answers = [];

        foreach (Loose::rows($question['answers'] ?? null) as $answer) {
            $price = Loose::at($answer, 'price');
            $entry = ['id' => Loose::int(Loose::at($answer, 'id')), 'answer' => $this->text(Loose::at($answer, 'title'))];

            if (Loose::at($price, 'formatted') !== null && (float) Loose::text(Loose::at($price, 'net')) !== 0.0) {
                $entry['surcharge'] = $this->money($price);
            }

            if (!empty(Loose::at($answer, 'isSelected'))) {
                $entry['chosen'] = true;
            }

            if (Loose::at($answer, 'selectable') === false) {
                $entry['unavailable'] = true;
            }

            $answers[] = $entry;
        }

        $format = Loose::text($question['selectionFormat'] ?? null) ?: $this->getFormat($question);

        if (!$answers) {
            $choices = Loose::rows($question['choices'] ?? null);

            return $out + ($choices ? ['choices' => \array_slice($choices, 0, self::ANSWERS_AT_ONCE)] : []) + ['format' => $format ?: 'Free text.'];
        }

        return $out + $this->part('answers', $answers, $offset, self::ANSWERS_AT_ONCE);
    }

    /**
     * @param array<array-key, mixed> $explanation explainQuestion
     * @return array<string, mixed>
     */
    public function explanation(array $explanation, int $answerId = 0): array
    {
        $out = ['question_id' => Loose::int($explanation['questionId'] ?? null), 'question' => $this->text($explanation['title'] ?? null)];
        $asked = !empty($explanation['applies']);
        $out['asked'] = $asked;

        if (!$asked) {
            return $out + ['needs' => $this->needs(Loose::at($explanation, 'rule', 'blockers') ?? ($explanation['blockedBy'] ?? null))];
        }

        $answers = [];

        foreach (Loose::rows($explanation['answers'] ?? null) as $answer) {
            $id = Loose::int(Loose::at($answer, 'id'));
            $selectable = !empty(Loose::at($answer, 'selectable'));

            // One answer when it was asked for, else those that cannot be chosen
            if (($answerId > 0) ? $id !== $answerId : $selectable) {
                continue;
            }

            $entry = ['id' => $id, 'answer' => $this->text(Loose::at($answer, 'title')), 'available' => $selectable];

            if (!$selectable) {
                $needs = $this->needs(Loose::at($answer, 'rule', 'blockers'));
                $entry += $needs ? ['needs' => $needs] : ['note' => 'The store does not offer it at the moment.'];
            }

            $answers[] = $entry;
        }

        return $out + ($answers
            ? ['answers' => \array_slice($answers, 0, self::ANSWERS_AT_ONCE)]
            : ['note' => ($answerId > 0) ? 'This question has no answer with that id.' : 'Nothing is unavailable here.']);
    }

    /**
     * @param array<array-key, mixed> $preview previewSelections
     * @return array<string, mixed>
     */
    public function preview(array $preview): array
    {
        $out = ['possible' => true, 'changes_nothing_yet' => true];
        $changes = Loose::rows($preview['changes'] ?? null) ?: [$preview];

        foreach ($changes as $change) {
            if (Loose::at($change, 'wouldBeAccepted') === false) {
                $out['possible'] = false;
                $out['refused'][] = [
                    'question_id' => Loose::int(Loose::at($change, 'questionId')),
                    'reason' => $this->text(Loose::at($change, 'rejection', 'message') ?? 'This answer cannot be chosen now.'),
                ];
            }
        }

        $effects = Loose::rows($preview['effects'] ?? null);

        foreach (['would_clear' => 'wouldClear', 'would_replace' => 'wouldReplace', 'would_ask' => 'appear', 'would_not_ask' => 'disappear'] as $key => $from) {
            $entries = [];

            foreach (Loose::rows($effects[$from] ?? null) as $effect) {
                $entry = ['question_id' => Loose::int(Loose::at($effect, 'questionId')), 'question' => $this->text(Loose::at($effect, 'questionTitle') ?? Loose::at($effect, 'title'))];

                if (Loose::at($effect, 'currentValue') !== null) {
                    $entry['answer'] = $this->text(Loose::at($effect, 'currentValue'));
                }

                if (Loose::at($effect, 'newValue') !== null) {
                    $entry['becomes'] = $this->text(Loose::at($effect, 'newValue'));
                }

                $entries[] = $entry;
            }

            if ($entries) {
                $out[$key] = \array_slice($entries, 0, self::QUESTIONS_AT_ONCE);
            }
        }

        foreach (['price_now' => 'before', 'price_then' => 'after'] as $key => $from) {
            $price = $this->price(Loose::at($preview, 'price', $from));

            if ($price !== '') {
                $out[$key] = $price;
            }
        }

        return $out;
    }

    /**
     * A refusal of the runtime: a problem document, or an older answer with `feedback`.
     *
     * @param array<array-key, mixed> $problem
     * @return array<string, mixed>
     */
    public function refusal(array $problem): array
    {
        $text = $this->text($problem['detail'] ?? $problem['title'] ?? 'That was refused.');

        return ['error' => \str_replace('Use explainQuestion to see', WebMcpTools::EXPLAIN_UNAVAILABLE . ' says', $text)];
    }

    /**
     * @param array<array-key, mixed> $structure
     * @return array<array-key, mixed>|null The question, NULL when the product has none with that id
     */
    public function findQuestion(array $structure, int $questionId): ?array
    {
        foreach ($this->getQuestions($structure) as $question) {
            if (Loose::int(Loose::at($question, 'id')) === $questionId) {
                return $question;
            }
        }

        return null;
    }

    public function price(mixed $price): string
    {
        $total = $this->money(Loose::at($price, 'total'));
        $recurring = $this->money(Loose::at($price, 'recurring'));

        return $total . (($recurring !== '') ? (($total !== '') ? ', ' : '') . 'recurring ' . $recurring : '');
    }

    /**
     * The amount as the page shows it to this visitor, with the page's own word for tax: "€ 100.00 net".
     *
     * @param mixed $money The runtime API's {net, gross, formatted}: `formatted` is one of the two, by showsNet()
     */
    protected function money(mixed $money): string
    {
        $formatted = Loose::text(Loose::at($money, 'formatted'));
        $net = $this->showsNet();

        // Without the amount that is shown to this visitor, `formatted` is the other one
        if ($formatted === '' || Loose::at($money, $net ? 'net' : 'gross') === null) {
            return $formatted;
        }

        return $formatted . ' ' . Loose::text($net ? KText::_('PRICEBAR_NET', 'net') : KText::_('PRICEBAR_INCL_TAX', 'incl. tax'));
    }

    protected function showsNet(): bool
    {
        return (bool) ConfigboxPrices::showNetPrices();
    }

    /**
     * A text of the store or the visitor on one line, without markup, no longer than an assistant needs it.
     */
    public function text(mixed $text): string
    {
        $plain = \html_entity_decode(\strip_tags(Loose::text($text)), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $plain = \trim((string) \preg_replace('/\s+/u', ' ', $plain));

        return (\mb_strlen($plain) > self::TEXT_LENGTH) ? \mb_substr($plain, 0, self::TEXT_LENGTH - 1) . '…' : $plain;
    }

    /**
     * @param array<array-key, mixed> $structure
     * @return list<array<array-key, mixed>>
     */
    protected function getQuestions(array $structure): array
    {
        $questions = [];

        foreach (Loose::rows($structure['pages'] ?? null) as $page) {
            foreach (Loose::rows(Loose::at($page, 'questions')) as $question) {
                $questions[] = Loose::rows($question);
            }
        }

        return $questions;
    }

    /**
     * @return list<array<string, mixed>> Which question would need which answer
     */
    protected function needs(mixed $blockers): array
    {
        $needs = [];

        foreach (Loose::rows($blockers) as $blocker) {
            $wanted = Loose::at($blocker, 'needs', 'valueLabel') ?? Loose::at($blocker, 'needs', 'value');
            $needs[] = [
                'question_id' => Loose::int(Loose::at($blocker, 'questionId')),
                'question' => $this->text(Loose::at($blocker, 'title')),
                'must_be' => $this->text(\trim(Loose::text(Loose::at($blocker, 'needs', 'operatorText')) . ' ' . Loose::text($wanted))),
                'is_now' => $this->text(Loose::at($blocker, 'currently')),
            ];
        }

        return \array_slice($needs, 0, 10);
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return array<string, mixed>
     */
    protected function part(string $key, array $entries, int $offset, int $size): array
    {
        $offset = \max(0, $offset);
        $out = [$key => \array_slice($entries, $offset, $size)];
        $left = \count($entries) - $offset - $size;

        return $out + (($left > 0) ? ['more' => $left . ' more: call again with offset ' . ($offset + $size)] : []);
    }

    /**
     * @param array<array-key, mixed> $question
     */
    protected function getFormat(array $question): string
    {
        return Loose::text(ConfigboxStorefrontMcpHelper::getSelectionFormat($question));
    }
}
