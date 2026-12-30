<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxConfiguratorApiHelper;
use ConfigboxQuestion;
use Exception;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\ProductStructure;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\RuleExplanations;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\RuleSentences;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use stdClass;

/**
 * What a change would do before it is made, and what a change opened once it is made.
 */
class SelectionPreviews
{
    public function __construct(
        protected AnswerFacts $answerFacts,
        protected RuleExplanations $explanations,
        protected RuleSentences $rules,
        protected ProductStructure $structure
    ) {
    }

    /**
     * The preview_selection tool: one change or several, previewed TOGETHER through the engine.
     *
     * Several changes in one overlay is the point. With one question per preview, "what would it
     * cost with the motor and 5 m width?" had the model adding up two previews' figures - and it
     * quoted the motor-only total, or the motor's surcharge twice, never what the configurator
     * shows for the combination. The store computes the combination itself, price-table rounding included.
     *
     * Refuses exactly what the previewSelection task refuses (a position that is not the visitor's,
     * a question of another product, an answer the question does not have), in the same problem
     * shape, so the model reads a refusal the same way as before.
     *
     * @param array<array-key, mixed> $input {question_id, selection} or {changes: [{question_id, selection}]}
     * @return array<array-key, mixed>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::previewChanges')]
    public function preview(array $input, int $cartPositionId): array
    {
        $raw = (isset($input['changes']) && \is_array($input['changes']) && \count($input['changes']))
            ? $input['changes']
            : [[
                'question_id' => $input['question_id'] ?? 0,
                'selection' => $input['selection'] ?? '',
            ]];

        $productId = $this->getProductOfOwnedPosition($cartPositionId);

        if ($productId === null) {
            return ['code' => 'CART_POSITION_NOT_FOUND', 'detail' => 'Cart position does not exist or does not belong to the visitor.'];
        }

        $changes = [];

        foreach ($raw as $change) {
            $questionId = (\is_array($change) && isset($change['question_id'])) ? Loose::int($change['question_id']) : 0;
            $selection = (\is_array($change) && isset($change['selection']) && \is_scalar($change['selection'])) ? (string) $change['selection'] : '';

            if (!$questionId) {
                return ['code' => 'NO_QUESTION', 'detail' => 'Every change needs a question_id.'];
            }

            if (!$this->questionBelongsToProduct($questionId, $productId)) {
                return ['code' => 'QUESTION_NOT_IN_PRODUCT', 'detail' => 'Question ' . $questionId . ' is not part of the product being configured.'];
            }

            if (!$this->isSelectableValue($questionId, $selection)) {
                return ['code' => 'UNKNOWN_ANSWER', 'detail' => '"' . $selection . '" is not one of the answers of question ' . $questionId . '.'];
            }

            $changes[] = ['questionId' => $questionId, 'selection' => $selection];
        }

        try {
            return $this->previewSelections($cartPositionId, $changes);
        } catch (Exception $e) {
            KLog::logException($e);

            return ['code' => 'PREVIEW_FAILED', 'detail' => $e->getMessage()];
        }
    }

    /**
     * The preview_selection tool: the preview, with how to read it, what comes with a question that appears, the
     * rule of each answer that comes or goes, and the store's own words on the changed answers.
     *
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function previewSelection(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $preview = $this->preview($input, $cartPositionId);

        // How to read it - the what-if that called 115 V impossible with the cooling unit had a
        // preview listing 115 V among the answers that become selectable
        if (isset($preview['effects'])) {
            $preview['readThis'] = 'answersBecomeUnavailable lists EVERY answer these changes rule out; any'
                . ' answer not listed there stays possible - do not say otherwise. price.after is the whole'
                . ' price with these changes and the presets of questions that appear (comesWith): add nothing'
                . ' to it, and do not bring up the prices of their other answers unless asked - they are'
                . ' choices, not needs, unless an answer\'s own description says so. What the changed answers'
                . ' are, need or take (delivery included) is in storeSays, in the store\'s words.';

            if (\is_array($preview['effects'])) {
                $effects = $preview['effects'];

                if (isset($effects['appear']) && \is_array($effects['appear'])) {
                    $appear = $effects['appear'];

                    foreach ($appear as $index => $appearing) {
                        $preset = $this->answerFacts->getPresetAnswerTitle(Loose::int(Loose::at($appearing, 'questionId')));

                        if ($preset !== '') {
                            $appearing = Loose::rows($appearing);
                            $appearing['comesWith'] = $preset;
                            $appearing['note'] = 'Comes with its preset, already in price.after.'
                                . ' Not part of the difference: leave its other answers and their prices out unless the'
                                . ' visitor asks about them.';
                            $appear[$index] = $appearing;
                        }
                    }

                    $effects['appear'] = $appear;
                }

                // Each answer that comes or goes with its rule's alternatives, all of them
                $ruleTexts = [];

                foreach (['answersBecomeSelectable', 'answersBecomeUnavailable'] as $listKey) {
                    if (!isset($effects[$listKey]) || !\is_array($effects[$listKey])) {
                        continue;
                    }

                    $entries = $effects[$listKey];

                    foreach ($entries as $entryIndex => $entry) {
                        $entryQuestion = Loose::int(Loose::at($entry, 'questionId'));

                        if (!isset($ruleTexts[$entryQuestion])) {
                            $ruleTexts[$entryQuestion] = [];
                            $explanation = $this->explanations->get($cartPositionId, $entryQuestion);

                            foreach (Loose::rows($explanation['answers'] ?? []) as $explained) {
                                $explainedTitle = Loose::at($explained, 'title');
                                $ruleTexts[$entryQuestion][Loose::int(Loose::at($explained, 'id'))] = $this->rules->inWords(
                                    Loose::rows(Loose::at($explained, 'rule')),
                                    ($explainedTitle !== null) ? Loose::text($explainedTitle) : ''
                                );
                            }
                        }

                        $entryAnswer = Loose::int(Loose::at($entry, 'answerId'));

                        if (!empty($ruleTexts[$entryQuestion][$entryAnswer])) {
                            $entry = Loose::rows($entry);
                            $entry['availableWhen'] = $ruleTexts[$entryQuestion][$entryAnswer];
                            $entries[$entryIndex] = $entry;
                        }
                    }

                    $effects[$listKey] = $entries;
                }

                $preview['effects'] = $effects;
            }

            $storeSays = [];

            foreach (((isset($input['changes']) && \is_array($input['changes'])) ? $input['changes'] : []) as $change) {
                $changeQuestion = Loose::at($change, 'question_id');
                $changeSelection = Loose::at($change, 'selection');
                $facts = $this->answerFacts->get(Loose::int($changeQuestion), Loose::text($changeSelection));

                if ($facts) {
                    $storeSays[] = ['questionId' => Loose::int($changeQuestion), 'selection' => Loose::text($changeSelection)] + $facts;
                }
            }

            $preview['storeSays'] = $storeSays;
        }

        return $preview;
    }

    /**
     * The questions that are open and answerable right now, with the answers the rules currently
     * allow - excluding the question just answered.
     *
     * Deliberately narrow: only questions that APPLY, are unanswered, and have selectable answers.
     * That is the set a visitor can act on next, which is what the assistant should be naming.
     *
     * @return list<array<string, mixed>> [{questionId, title, pageId, required, options: [{id, title, price}]}]
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getNewlyAvailableOptions')]
    public function getNewlyAvailableOptions(int $productId, int $cartPositionId, int $justAnsweredQuestionId): array
    {
        try {
            $structure = $this->structure->read($productId, $cartPositionId);
        } catch (Exception) {
            return [];
        }

        $out = [];

        foreach (Loose::rows($structure['pages'] ?? []) as $page) {
            foreach (Loose::rows(Loose::at($page, 'questions')) as $question) {
                $question = Loose::rows($question);

                if (Loose::int($question['id'] ?? null) === $justAnsweredQuestionId) {
                    continue;
                }

                if (isset($question['applies']) && !$question['applies']) {
                    continue;
                }

                if (!empty($question['answered'])) {
                    continue;
                }

                // It only shows something: nothing to offer
                if (isset($question['takesSelection']) && $question['takesSelection'] === false) {
                    continue;
                }

                $options = [];
                foreach (Loose::rows($question['answers'] ?? []) as $answer) {
                    $answer = Loose::rows($answer);

                    if (isset($answer['selectable']) && !$answer['selectable']) {
                        continue;
                    }

                    $options[] = [
                        'id' => Loose::int($answer['id'] ?? null),
                        'title' => Loose::text($answer['title'] ?? null),
                        'price' => Loose::at($answer, 'price', 'formatted'),
                    ];
                }

                $entry = [
                    'questionId' => Loose::int($question['id'] ?? null),
                    'title' => Loose::text($question['title'] ?? null),
                    'pageId' => Loose::int(Loose::at($page, 'id')),
                    'required' => !empty($question['required']),
                    'options' => $options,
                ];

                // A question WITHOUT answer rows (free-value or a custom multi-value type) has no
                // options to list - but naming it with its value format is exactly as useful as
                // naming options: a cascade that unlocks such a question would otherwise open it
                // SILENTLY, and the assistant could not tell the visitor what to provide next.
                if (!\count($options)) {
                    $hasAnswerRows = isset($question['answers']) && \count(Loose::rows($question['answers']));

                    if ($hasAnswerRows) {
                        // Answer rows exist but none is currently selectable: nothing actionable.
                        continue;
                    }

                    if (isset($question['choices']) && \count(Loose::rows($question['choices']))) {
                        $entry['choices'] = $question['choices'];
                    } elseif (!empty($question['selectionFormat'])) {
                        $entry['selectionFormat'] = Loose::text($question['selectionFormat']);
                    }

                    unset($entry['options']);
                }

                $out[] = $entry;
            }
        }

        return $out;
    }

    /**
     * @return mixed The product of a position that is the visitor's own; NULL without such a position
     */
    protected function getProductOfOwnedPosition(int $cartPositionId): mixed
    {
        $position = ConfigboxConfiguratorApiHelper::getOwnedPosition($cartPositionId);

        if (!$position) {
            return null;
        }

        return $position->prod_id ?? 0;
    }

    protected function questionBelongsToProduct(int $questionId, mixed $productId): bool
    {
        return (ConfigboxConfiguratorApiHelper::questionBelongsToProduct($questionId, Loose::int($productId)) != false);
    }

    protected function isSelectableValue(int $questionId, string $selection): bool
    {
        return (ConfigboxConfiguratorApiHelper::isSelectableValue(ConfigboxQuestion::getQuestion($questionId), $selection) != false);
    }

    /**
     * @param list<array{questionId: int, selection: string}> $changes
     * @return array<array-key, mixed>
     * @throws Exception
     */
    protected function previewSelections(int $cartPositionId, array $changes): array
    {
        return ConfigboxConfiguratorApiHelper::previewSelections($cartPositionId, $changes);
    }
}
