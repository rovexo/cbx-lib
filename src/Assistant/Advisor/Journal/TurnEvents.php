<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Journal;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The events of a turn - the record of everything that happened in it, one row each: a reasoning line, a tool
 * call, a selection or cart action, a wish, a cue nobody acted on, a dropped confirmation flag, an error.
 *
 * This is what makes "every refused selection", "which tool errors most" or "all unfulfilled requests by
 * category" plain SQL instead of a walk through JSON - for the journal's screens and for the analysis alike.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Journal\TurnEvents`.
 */
class TurnEvents
{
    /**
     * What an action is filed as, for filtering:
     *   configuration - changes to the visitor's selections
     *   navigation    - driving what the visitor SEES
     *   cart          - what is in the basket: the purchase step and the cart operations. edit_configuration and
     *                   copy_cart_line navigate as well, but they are filed by their effect: a line leaves the cart.
     */
    protected const ACTION_CATEGORIES = [
        'set_selection' => 'configuration',
        'show_page' => 'navigation',
        'scroll_to_question' => 'navigation',
        'edit_configuration' => 'cart',
        'add_to_cart' => 'cart',
        'set_cart_quantity' => 'cart',
        'remove_cart_line' => 'cart',
        'copy_cart_line' => 'cart',
        'ask_which_cart_line' => 'cart',
    ];

    protected const CUE_DETAILS = [
        'named_line' => 'The visitor\'s own words named this cart line, and no tool was called.',
        'answered_chooser' => 'The visitor answered the line chooser with this line, and no tool was called.',
        'pending_removal' => 'A removal of this line was awaiting the visitor\'s yes, and no tool was called.',
    ];

    public function __construct(protected JournalWriter $writer)
    {
    }

    /**
     * @param array<array-key, mixed> $diag The turn's diagnostic record
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::persistEvents')]
    public function persist(int $turnId, int $conversationId, array $diag): void
    {
        $ordering = 0;
        $rounds = TraceValues::items($diag['rounds'] ?? null);

        foreach ($rounds as $index => $round) {
            $roundNumber = TraceValues::int($index) + 1;
            $reasoning = TraceValues::at($round, 'reasoning');
            $tools = TraceValues::items(TraceValues::at($round, 'tools'));

            if ($reasoning !== '' && \count($tools)) {
                $this->write($turnId, $conversationId, $ordering, ['round' => $roundNumber, 'event_type' => 'reasoning', 'detail' => $reasoning]);
            }

            foreach ($tools as $tool) {
                $questionId = TraceValues::at($tool, 'input', 'question_id');

                $this->write($turnId, $conversationId, $ordering, [
                    'round' => $roundNumber,
                    'event_type' => 'tool_call',
                    'tool_name' => TraceValues::at($tool, 'name'),
                    'question_id' => ($questionId !== null) ? TraceValues::int($questionId) : null,
                    'outcome' => \substr(TraceValues::text(TraceValues::at($tool, 'outcome')), 0, 255),
                    // Slashes unescaped too: "/" needs no escaping in JSON, and a person reads these addresses
                    'payload' => \json_encode(TraceValues::items($tool)['input'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }
        }

        foreach (TraceValues::items($diag['actions'] ?? null) as $action) {
            $name = TraceValues::at($action, 'action');
            $questionId = TraceValues::at($action, 'questionId');
            $selection = TraceValues::at($action, 'selection');
            $previous = TraceValues::at($action, 'previous');
            $previousOutput = TraceValues::at($action, 'previousOutputValue');
            $reason = TraceValues::at($action, 'reason');
            $payload = TraceValues::at($action, 'payload');
            $pageId = TraceValues::at($action, 'pageId');

            $this->write($turnId, $conversationId, $ordering, [
                'event_type' => ($name === 'add_to_cart') ? 'cart' : $name,
                'question_id' => ($questionId !== null) ? TraceValues::int($questionId) : null,
                'selection' => ($selection !== null) ? \substr(TraceValues::text($selection), 0, 255) : null,
                'previous_selection' => ($previous !== null) ? \substr(TraceValues::text($previous), 0, 255) : null,
                // The LABEL of what was replaced, beside the raw value: `previous_selection` is an answer's id
                // for a choice question and the typed value for everything else
                'previous_output_value' => ($previousOutput !== null && $previousOutput !== '') ? \substr(TraceValues::text($previousOutput), 0, 255) : null,
                'accepted' => !empty(TraceValues::at($action, 'accepted')) ? '1' : '0',
                'outcome' => \substr(TraceValues::text(TraceValues::at($action, 'outcome')), 0, 255),
                'category' => (\is_string($name) || \is_int($name)) ? (static::ACTION_CATEGORIES[$name] ?? null) : null,
                // The model's own why - the driving tools require it in their input
                'detail' => ($reason !== null && $reason !== '') ? $reason : null,
                // An action may carry its own payload; pageId is the old shorthand for the one that only ever
                // needed a page. The line chooser stores what it OFFERED here, which lets the next turn read
                // the visitor's tap back to a cart position.
                'payload' => ($payload !== null)
                    ? \json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : (($pageId !== null) ? \json_encode(['pageId' => TraceValues::int($pageId)]) : null),
            ]);
        }

        // Wishes: the title leads (detail), the full structure rides in the payload. A wish WITH a visitor
        // request is what the old event type 'unfulfilled' was.
        foreach (TraceValues::items($diag['wishes'] ?? null) as $wish) {
            $wish = TraceValues::items($wish);
            $visitorRequest = $wish['visitorRequest'] ?? null;

            $this->write($turnId, $conversationId, $ordering, [
                'event_type' => 'wish',
                'category' => \substr(TraceValues::text($wish['category'] ?? null), 0, 64),
                'detail' => $wish['title'] ?? null,
                'outcome' => ($visitorRequest !== '') ? \substr(TraceValues::text($visitorRequest), 0, 255) : null,
                'payload' => \json_encode([
                    'details' => $wish['details'] ?? null,
                    'visitorRequest' => $visitorRequest,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }

        // THE CUE NOBODY ACTED ON. Written only when the turn made no tool call at all. One row per cue, so the
        // timeline names WHICH fact went unused.
        $hadToolCall = false;

        foreach ($rounds as $round) {
            if (\count(TraceValues::items(TraceValues::at($round, 'tools')))) {
                $hadToolCall = true;

                break;
            }
        }

        if (!$hadToolCall) {
            foreach (TraceValues::items($diag['cues'] ?? null) as $cue) {
                $kind = TraceValues::at($cue, 'cue');
                $positionId = TraceValues::at($cue, 'cartPositionId');

                $this->write($turnId, $conversationId, $ordering, [
                    'event_type' => 'unacted_cue',
                    'category' => \substr(TraceValues::text($kind), 0, 64),
                    'selection' => ($positionId !== null) ? (string) TraceValues::int($positionId) : null,
                    'detail' => (\is_string($kind) || \is_int($kind)) ? (static::CUE_DETAILS[$kind] ?? 'A resolved cue went unused.') : 'A resolved cue went unused.',
                ]);
            }
        }

        // A dropped confirmation is either about a QUESTION (set_selection, which names the question and the
        // value it wanted to force through) or about an ACTION with no undo (remove_cart_line, which names only
        // itself). One kind of row, both shapes.
        foreach (TraceValues::items($diag['droppedConfirmations'] ?? null) as $dropped) {
            $tool = TraceValues::at($dropped, 'tool');
            $selection = TraceValues::at($dropped, 'selection');
            $questionId = TraceValues::at($dropped, 'questionId');

            $this->write($turnId, $conversationId, $ordering, [
                'event_type' => 'dropped_confirmation',
                'tool_name' => ($tool !== null) ? $tool : 'set_selection',
                'question_id' => !empty($questionId) ? TraceValues::int($questionId) : null,
                'selection' => ($selection !== null) ? \substr(TraceValues::text($selection), 0, 255) : null,
                'detail' => 'The visitor had not been asked; the confirmed flag was dropped.',
            ]);
        }

        $error = $diag['error'] ?? null;

        if ($error !== '') {
            $this->write($turnId, $conversationId, $ordering, ['event_type' => 'error', 'detail' => $error]);
        }
    }

    /**
     * Stores one event; what it does not name is NULL (the round: 0).
     *
     * @param int                  $ordering Its place in the turn; counted up here
     * @param array<string, mixed> $fields
     */
    protected function write(int $turnId, int $conversationId, int &$ordering, array $fields): void
    {
        $this->writer->insert('#__cbx_chat_events', \array_merge([
            'turn_id' => $turnId,
            'conversation_id' => $conversationId,
            'ordering' => $ordering++,
            'round' => 0,
            'tool_name' => null,
            'question_id' => null,
            'selection' => null,
            'previous_selection' => null,
            'previous_output_value' => null,
            'accepted' => null,
            'outcome' => null,
            'category' => null,
            'detail' => null,
            'payload' => null,
        ], $fields));
    }
}
