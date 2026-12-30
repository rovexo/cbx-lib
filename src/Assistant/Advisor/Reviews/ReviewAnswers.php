<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Reviews;

use KLog;
use KText;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Reads the answer of a review: the record_review call, checked - or, when the model answered in text after all,
 * that text as a review without categories. Also the stored form of a review, its plain text, and the visitor's
 * tone in words.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Reviews\ReviewAnswers`.
 *
 * @phpstan-type Finding array{headline: string, detail: string, quote?: string}
 * @phpstan-type Structured array{version: int, summary: string, findings: array<string, list<Finding>>}
 */
class ReviewAnswers
{
    /** The tones a review may give */
    protected const TONES = ['positive', 'negative', 'mixed', 'neutral', 'no-indication'];

    public function __construct(protected ReviewPrompt $prompt)
    {
    }

    /**
     * @param array<array-key, mixed> $response The model's answer
     * @return array{lessons: string, structured: Structured|null, satisfaction: string, satisfactionNote: string}
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::parseAnalysisResponse')]
    public function parse(array $response): array
    {
        $text = '';
        $input = null;

        foreach (TraceValues::items($response['content'] ?? null) as $block) {
            $type = TraceValues::at($block, 'type');

            if ($type === 'text') {
                $text .= TraceValues::text(TraceValues::at($block, 'text'));
            }

            if ($type === 'tool_use' && TraceValues::at($block, 'name') === 'record_review' && $input === null) {
                $given = TraceValues::at($block, 'input');
                $input = \is_array($given) ? $given : [];
            }
        }

        $input = ($input !== null) ? $this->unwrapInput($input) : null;
        $structured = ($input !== null) ? $this->normalize($input) : null;

        if ($structured !== null) {
            $tone = \strtolower(\trim(TraceValues::text($input['satisfaction'] ?? null)));

            return [
                'lessons' => $this->renderAsText($structured),
                'structured' => $structured,
                'satisfaction' => (isset($input['satisfaction']) && \in_array($tone, static::TONES, true)) ? $tone : 'no-indication',
                'satisfactionNote' => isset($input['satisfaction_note']) ? \trim(TraceValues::text($input['satisfaction_note'])) : '',
            ];
        }

        if ($input !== null) {
            KLog::log('The analysis called record_review with nothing usable in it; falling back to its text, if any.', 'warning');
        }

        // The answer in prose. The tone verdict may lead it, as it did before the tool.
        $lessons = \trim($text);
        $satisfaction = 'no-indication';
        $satisfactionNote = '';

        if (\preg_match('/^\s*SATISFACTION:\s*([a-z-]+)\s*(?:\|\s*(.*))?$/mi', $lessons, $match)) {
            $candidate = \strtolower(\trim($match[1]));

            if (\in_array($candidate, static::TONES, true)) {
                $satisfaction = $candidate;
            }

            $satisfactionNote = isset($match[2]) ? \trim($match[2]) : '';
            $lessons = \trim(\str_replace($match[0], '', $lessons));
        }

        return ['lessons' => $lessons, 'structured' => null, 'satisfaction' => $satisfaction, 'satisfactionNote' => $satisfactionNote];
    }

    /**
     * Models now and then send the list of findings, or the whole review, as JSON TEXT in `findings` (seen with
     * Sonnet 5, December 2026). The review is complete and paid for, so it is read from there. What is filled in
     * beside `findings` counts before what is inside it.
     *
     * @param array<array-key, mixed> $input The record_review call's input
     * @return array<array-key, mixed> The input with `findings` as a list, where the text could be read
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::unwrapReviewInput')]
    public function unwrapInput(array $input): array
    {
        if (!isset($input['findings']) || !\is_string($input['findings'])) {
            return $input;
        }

        $inner = \json_decode(\trim($input['findings']), true);

        if (!\is_array($inner)) {
            return $input;
        }

        if (!\array_key_exists('findings', $inner) && !\array_key_exists('summary', $inner)) {
            $inner = ['findings' => $inner];
        }

        unset($input['findings']);

        // An empty field beside the text hides nothing that is in it
        return \array_filter($input, static fn (mixed $value): bool => $value !== null && $value !== '') + $inner;
    }

    /**
     * A review's structure, checked: what is stored in `lessons_structured` and what the screens render. Takes the
     * tool's input (a flat list of findings, each naming its category) or the stored form (findings keyed by
     * category) and returns the stored form:
     *
     *   {"version": 1, "summary": "...", "findings": {"catalog": [{"headline": "...", "detail": "...", "quote": "..."}], ...}}
     *
     * Categories with nothing in them are absent; a finding without a headline or with a category nobody owns is
     * dropped; `quote` is absent when there is none.
     *
     * @param mixed $input Decoded JSON
     * @return Structured|null null when there is neither a summary nor a finding
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::normalizeStructuredLessons')]
    public function normalize(mixed $input): ?array
    {
        if (!\is_array($input)) {
            return null;
        }

        $summary = (isset($input['summary']) && \is_scalar($input['summary'])) ? \trim((string) $input['summary']) : '';
        $flat = [];

        foreach (TraceValues::items($input['findings'] ?? null) as $key => $entry) {
            if (!\is_array($entry)) {
                continue;
            }

            if (isset($entry['headline']) || isset($entry['category'])) {
                // The tool's form: one finding, naming its category
                $flat[] = $entry;

                continue;
            }

            // The stored form: a category's list
            foreach ($entry as $finding) {
                if (\is_array($finding)) {
                    $finding['category'] = (string) $key;
                    $flat[] = $finding;
                }
            }
        }

        $findings = [];

        foreach ($this->prompt->getCategories() as $category) {
            foreach ($flat as $finding) {
                if (!isset($finding['category']) || TraceValues::text($finding['category']) !== $category) {
                    continue;
                }

                $headline = (isset($finding['headline']) && \is_scalar($finding['headline'])) ? \trim((string) $finding['headline']) : '';

                if ($headline === '') {
                    continue;
                }

                $clean = [
                    'headline' => \mb_substr($headline, 0, 200),
                    'detail' => (isset($finding['detail']) && \is_scalar($finding['detail'])) ? \mb_substr(\trim((string) $finding['detail']), 0, 1000) : '',
                ];

                $quote = (isset($finding['quote']) && \is_scalar($finding['quote'])) ? \trim((string) $finding['quote'], " \t\n\r\"") : '';

                if ($quote !== '') {
                    $clean['quote'] = \mb_substr($quote, 0, 1000);
                }

                $findings[$category][] = $clean;
            }
        }

        if ($summary === '' && !\count($findings)) {
            return null;
        }

        return ['version' => 1, 'summary' => \mb_substr($summary, 0, 1000), 'findings' => $findings];
    }

    /**
     * A structured review as plain text - what goes into `lessons_learned` beside the structure.
     *
     * Everything that read the prose keeps reading this: the journal's search, the reconciler that folds reviews
     * into the recommendation backlog, the Markdown export, the lessons log and the API's chat-conversation
     * entity.
     *
     * @param array<array-key, mixed> $structured As normalize() returns it
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::renderStructuredLessonsAsText')]
    public function renderAsText(array $structured): string
    {
        $lines = [];
        $summary = TraceValues::text($structured['summary'] ?? null);
        $byCategory = TraceValues::items($structured['findings'] ?? null);

        if ($summary !== '') {
            $lines[] = $summary;
        }

        if (!\count($byCategory)) {
            $lines[] = '';
            $lines[] = 'No findings: nothing in this conversation needs anyone to act.';
        }

        foreach ($byCategory as $category => $findings) {
            $lines[] = '';
            $lines[] = '[' . $category . ']';

            foreach (TraceValues::items($findings) as $finding) {
                $detail = TraceValues::text(TraceValues::at($finding, 'detail'));
                $quote = TraceValues::at($finding, 'quote');

                $lines[] = '- ' . TraceValues::text(TraceValues::at($finding, 'headline')) . ($detail !== '' ? ' - ' . $detail : '')
                    . ($quote !== null ? ' (visitor: "' . TraceValues::text($quote) . '")' : '');
            }
        }

        return \trim(\implode("\n", $lines));
    }

    /**
     * The visitor's tone a review gave, in words - the stored value is the review tool's enum.
     *
     * @param string $satisfaction positive, negative, mixed, neutral or no-indication
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getSatisfactionLabel')]
    public function getSatisfactionLabel(string $satisfaction): string
    {
        $labels = [
            'positive' => KText::_('CHAT_TONE_POSITIVE', 'positive'),
            'negative' => KText::_('CHAT_TONE_NEGATIVE', 'negative'),
            'mixed' => KText::_('CHAT_TONE_MIXED', 'mixed'),
            'neutral' => KText::_('CHAT_TONE_NEUTRAL', 'neutral'),
            'no-indication' => KText::_('no indication'),
        ];

        return isset($labels[$satisfaction]) ? TraceValues::text($labels[$satisfaction]) : $satisfaction;
    }
}
