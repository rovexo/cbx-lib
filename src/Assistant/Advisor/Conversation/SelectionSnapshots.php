<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Conversation;

use Exception;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Loose;
use Rovexo\CbxCore\Assistant\Advisor\Tools\RuntimeApi;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What is selected in a configuration right now: as lines for the journal and as ids for the reply checks.
 */
class SelectionSnapshots
{
    public function __construct(protected Database $database, protected RuntimeApi $runtimeApi)
    {
    }

    /**
     * The current selections of a position, compact and human-friendly - one line per answered
     * question, plus completeness and the total. The journal's views read this format.
     *
     * @return list<string> Lines
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getSelectionsSummary')]
    public function getSummary(int $cartPositionId): array
    {
        try {
            $response = $this->runtimeApi->run('getConfiguration', ['cartPositionId' => $cartPositionId]);
        } catch (Exception $e) {
            return ['(could not read the configuration: ' . $e->getMessage() . ')'];
        }

        $data = Loose::rows($response['data'] ?? $response);

        $selections = Loose::rows($data['selections'] ?? []);

        // The selection store keeps no provenance - a preset default the engine applied on the
        // first render is stored exactly like a click. The best available truth is equality with
        // the product's declared defaults, and the marker phrases it that way: "matches the
        // preset default" claims nothing about who put it there. The system prompt tells the
        // assistant what to make of it (state, not the visitor's choice).
        $defaults = $this->getQuestionDefaults(\array_map(static fn (mixed $selection): int => Loose::int(Loose::at($selection, 'questionId')), $selections));

        $lines = [];

        foreach ($selections as $selection) {
            $formatted = Loose::at($selection, 'price', 'formatted');
            $price = ($formatted !== null) ? '  (' . Loose::text($formatted) . ')' : '';
            $questionId = Loose::int(Loose::at($selection, 'questionId'));
            $stored = Loose::at($selection, 'selection');
            // Matched through the question type, not with === on raw strings:
            // the declared default is a CANDIDATE form (admin-typed default_value) while the
            // stored selection may be its normalized serialization - for a normalizing type the
            // byte comparison could never be true and the marker would silently stop working.
            $isDefault = isset($defaults[$questionId])
                && $this->runtimeApi->selectionsMatch($questionId, $defaults[$questionId], \is_scalar($stored) ? (string) $stored : '');
            $lines[] = Loose::text(Loose::at($selection, 'questionTitle')) . ' [#' . $questionId . ']: ' . Loose::text(Loose::at($selection, 'outputValue')) . $price
                . ($isDefault ? '  [matches the preset default]' : '');
        }

        if (!\count($lines)) {
            $lines[] = '(nothing selected)';
        }

        $total = Loose::at($data, 'price', 'total', 'formatted');
        $lines[] = (empty($data['complete']) ? 'INCOMPLETE' : 'complete')
            . (($total !== null) ? ', total ' . Loose::text($total) : '');

        return $lines;
    }

    /**
     * The preset default selection per question, as a comparable selection: the default
     * answer's id for choice questions (skipped when several answers are flagged - ambiguous),
     * else the question's non-empty default_value for free-input questions.
     *
     * @param array<array-key, mixed> $questionIds
     * @return array<int, string> questionId => default selection
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getQuestionDefaults')]
    public function getQuestionDefaults(array $questionIds): array
    {
        $questionIds = \array_values(\array_unique(\array_filter(\array_map(static fn (mixed $id): int => Loose::int($id), $questionIds))));

        if (!\count($questionIds)) {
            return [];
        }

        $defaults = [];
        // Two flagged answers on one question: no single comparable default, leave it out.
        $ambiguous = [];

        $rows = $this->database->getRows("SELECT `question_id`, `id` FROM `#__cbx_answers` WHERE `default` = '1' AND `question_id` IN (:ids)", ['ids' => $questionIds]);
        foreach ($rows as $row) {
            $questionId = (int) $row['question_id'];

            if (isset($defaults[$questionId]) || isset($ambiguous[$questionId])) {
                unset($defaults[$questionId]);
                $ambiguous[$questionId] = true;
            } else {
                $defaults[$questionId] = (string) $row['id'];
            }
        }

        $rows = $this->database->getRows("SELECT `id`, `default_value` FROM `#__cbx_questions` WHERE `default_value` != '' AND `id` IN (:ids)", ['ids' => $questionIds]);
        foreach ($rows as $row) {
            $questionId = (int) $row['id'];

            if (!isset($defaults[$questionId]) && !isset($ambiguous[$questionId])) {
                $defaults[$questionId] = (string) $row['default_value'];
            }
        }

        return $defaults;
    }

    /**
     * What is selected in a configuration: questionId => the selection (an answer id for a choice).
     *
     * @return array<int, string>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getSelectedAnswers')]
    public function getSelectedAnswers(int $cartPositionId): array
    {
        try {
            $response = $this->runtimeApi->run('getConfiguration', ['cartPositionId' => $cartPositionId]);
        } catch (Exception) {
            return [];
        }

        $data = $response['data'] ?? $response;
        $out = [];

        foreach (Loose::rows(Loose::at($data, 'selections')) as $selection) {
            $questionId = Loose::at($selection, 'questionId');
            $stored = Loose::at($selection, 'selection');

            if ($questionId !== null && \is_scalar($stored)) {
                $out[Loose::int($questionId)] = (string) $stored;
            }
        }

        return $out;
    }
}
