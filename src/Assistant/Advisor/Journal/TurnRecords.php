<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Journal;

use Exception;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * A turn in the journal: its row, its events (TurnEvents) and its numbers rolled up onto the conversation - the
 * counters the journal's list filters and sorts by.
 *
 * It never throws: the journal must not take the conversation down with it. A failure is logged.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Journal\TurnRecords`.
 */
class TurnRecords
{
    public function __construct(
        protected Database $database,
        protected TurnEvents $events,
        protected JournalWriter $writer
    ) {
    }

    /**
     * @param object               $conversation As Conversations::resolve() gave it
     * @param array<array-key, mixed> $diag         The turn's diagnostic record
     * @param object|null          $turn         The turn's collector; not read
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::persistTurn')]
    public function persist(object $conversation, array $diag, ?object $turn = null): void
    {
        try {
            $conversationId = TraceValues::int($conversation->id ?? null);
            $note = $diag['note'] ?? null;
            $error = $diag['error'] ?? null;
            $tokensIn = TraceValues::int(TraceValues::at($diag, 'usage', 'input'));
            $tokensOut = TraceValues::int(TraceValues::at($diag, 'usage', 'output'));

            $turnId = $this->writer->insert('#__cbx_chat_turns', [
                'conversation_id' => $conversationId,
                'ordering' => TraceValues::int($conversation->turn_count ?? 0) + 1,
                'visitor_message' => $diag['visitorMessage'] ?? null,
                // The two halves of "what did it read?": where the visitor was (which decides the whole toolset)
                // and the state note put together for this turn, word for word. Only the cart has a note.
                'surface' => \substr(TraceValues::text($diag['surface'] ?? null), 0, 16),
                'prompt_note' => ($note !== '') ? $note : null,
                'reply' => $diag['reply'] ?? null,
                'selections_before' => \json_encode($diag['selectionsBefore'] ?? null, JSON_UNESCAPED_UNICODE),
                'selections_after' => \json_encode($diag['selectionsAfter'] ?? null, JSON_UNESCAPED_UNICODE),
                'tokens_in' => $tokensIn,
                'tokens_out' => $tokensOut,
                'duration_ms' => TraceValues::int($diag['durationMs'] ?? null),
                'error' => ($error !== '') ? $error : null,
                'created_at' => $this->now(),
            ]);

            $this->events->persist($turnId, $conversationId, $diag);

            $selectionsMade = 0;
            $refusals = 0;
            $addedToCart = false;
            $stuck = 0;

            foreach (TraceValues::items($diag['actions'] ?? null) as $action) {
                $name = TraceValues::at($action, 'action');
                $accepted = !empty(TraceValues::at($action, 'accepted'));
                $outcome = TraceValues::at($action, 'outcome');

                if ($name === 'set_selection') {
                    if ($accepted) {
                        $selectionsMade++;
                    } elseif ($outcome === 'did-not-stick') {
                        // Its own count, not a refusal: the engine SAID yes and the read-back found the question
                        // holding something else. A refusal is the system working; this is the assistant one
                        // sentence away from telling the visitor a change happened that did not.
                        $stuck++;
                    } elseif ($outcome !== 'needs-confirmation' && \strpos(TraceValues::text($outcome), 'not-needed') !== 0 && $outcome !== 'not-the-size-named') {
                        // not-needed / not-needed-undone: the advisor's own hold on a paid extra, not a refusal
                        $refusals++;
                    }
                }

                if ($name === 'add_to_cart' && $accepted) {
                    $addedToCart = true;
                }
            }

            // THE TURN THAT WAS HANDED THE ANSWER AND DID NOTHING WITH IT. Every cue is a fact the server put
            // into the note - which line their words named, which line they just tapped, which removal is
            // outstanding - so acting needs no judgement from the model. "No tool call" on its own is mostly
            // noise ("hey man"); with a cue it is precise.
            $unactedCues = (!$this->hadToolCall($diag)) ? \count(TraceValues::items($diag['cues'] ?? null)) : 0;

            // An "unfulfilled" is a wish a visitor's request triggered - the demand signal the list's filter and
            // the insights count separately from gaps the assistant noticed itself
            $wishes = TraceValues::items($diag['wishes'] ?? null);
            $unfulfilledCount = 0;

            foreach ($wishes as $wish) {
                if ((TraceValues::items($wish)['visitorRequest'] ?? null) !== '') {
                    $unfulfilledCount++;
                }
            }

            $pageUrl = $diag['pageUrl'] ?? null;

            $this->database->run(
                'UPDATE `#__cbx_chat_conversations` SET
				`turn_count` = `turn_count` + 1,
				`tokens_in` = `tokens_in` + :tokensIn,
				`tokens_out` = `tokens_out` + :tokensOut,
				`selection_count` = `selection_count` + :selections,
				`refusal_count` = `refusal_count` + :refusals,
				`stuck_count` = `stuck_count` + :stuck,
				`unacted_cue_count` = `unacted_cue_count` + :unactedCues,
				`wish_count` = `wish_count` + :wishes,
				`unfulfilled_count` = `unfulfilled_count` + :unfulfilled,
				`error_count` = `error_count` + :errors,
				`added_to_cart` = ' . ($addedToCart ? "'1'" : '`added_to_cart`') . ',
				`page_url` = ' . (($pageUrl !== '') ? ':pageUrl' : '`page_url`') . ',
				`updated_at` = :updatedAt
			WHERE `id` = :id',
                [
                    'tokensIn' => $tokensIn,
                    'tokensOut' => $tokensOut,
                    'selections' => $selectionsMade,
                    'refusals' => $refusals,
                    'stuck' => $stuck,
                    'unactedCues' => $unactedCues,
                    'wishes' => \count($wishes),
                    'unfulfilled' => $unfulfilledCount,
                    'errors' => ($error !== '') ? 1 : 0,
                    'updatedAt' => $this->now(),
                    'id' => $conversationId,
                ] + (($pageUrl !== '') ? ['pageUrl' => \substr(TraceValues::text($pageUrl), 0, 1024)] : [])
            );
        } catch (Exception $e) {
            KLog::log('Chat advisor journal write failed: ' . $e->getMessage(), 'error');
        }
    }

    /**
     * @param array<array-key, mixed> $diag
     * @return bool Whether any round of the turn called a tool
     */
    protected function hadToolCall(array $diag): bool
    {
        foreach (TraceValues::items($diag['rounds'] ?? null) as $round) {
            if (\count(TraceValues::items(TraceValues::at($round, 'tools')))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string Now in UTC, as the journal's tables keep times
     */
    protected function now(): string
    {
        return \gmdate('Y-m-d H:i:s');
    }
}
