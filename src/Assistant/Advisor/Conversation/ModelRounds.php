<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Conversation;

use Exception;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Journal\ToolOutcomeLines;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Loose;
use Rovexo\CbxCore\Assistant\Advisor\Tools\ToolRunner;
use Rovexo\CbxCore\Assistant\Advisor\Transport\ModelTransport;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use stdClass;

/**
 * The rounds of a turn with the model: the request goes out, the model answers with text and with the tools it
 * wants run, the tools run, their results go back, and so on until the model has nothing more to call - at most
 * MAX_ROUNDS times.
 *
 * THE ONLY PLACE OF A TURN THAT SENDS TO A MODEL, and it sends through ModelTransport alone: one blocking request
 * per round, with the transport's own timeout, never repeated.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Conversation\ModelRounds`.
 */
class ModelRounds
{
    /** The most rounds of one turn */
    protected const MAX_ROUNDS = HistoryCleaning::MAX_TOOL_ROUNDS;

    public function __construct(
        protected ModelTransport $transport,
        protected ToolRunner $toolRunner,
        protected ToolOutcomeLines $outcomeLines
    ) {
    }

    /**
     * Runs the rounds of one turn.
     *
     * The trace is written as the rounds go: the tokens of every answer, the text of the last round that ran
     * (`reply`) and each finished round. So it holds what happened when a request or a tool fails, which passes on
     * to the caller (an Exception of a tool is logged and handed to the model as the tool's error instead).
     *
     * @param array<string, mixed> $payload        The request: model, max_tokens, system, tools, messages
     * @param int                  $cartPositionId The configuration in hand; 0 where there is none
     * @param int                  $productId      The product in hand; 0 where there is none
     * @param stdClass             $turn           The turn's collector, for the tools
     * @param string               $surface        configurator, cart, productlist ...
     * @param TurnTrace            $trace          Gets the tokens, the rounds and the last round's text
     * @return array{payload: array<string, mixed>, spoken: list<string>, toolResults: list<mixed>} The request as
     *         it stands after the rounds (with the model's blocks and the tool results in its messages), what
     *         the model said in the order it said it (one entry per round that produced text; a plan the tools
     *         overruled is left out), and every tool result of the turn as the model got it
     * @throws Exception What the transport throws (the provider's failure)
     */
    public function run(array $payload, int $cartPositionId, int $productId, stdClass $turn, string $surface, TurnTrace $trace): array
    {
        // Everything the model said, in the order it said it - one entry per round that produced text. A round's
        // text is normally the model's reasoning before acting, but a round that answers AND calls a tool (which
        // suggest_replies invites) would lose its answer to whatever the next round says.
        $spoken = [];

        // Every tool result of the turn, as the model got it: the figures a reply may name
        $toolResults = [];

        $messages = Loose::rows($payload['messages'] ?? null);

        for ($round = 0; $round < static::MAX_ROUNDS; $round++) {
            $response = $this->transport->send($payload);

            if (isset($response['usage'])) {
                $trace->usage['input'] += Loose::int(Loose::at($response, 'usage', 'input_tokens'));
                $trace->usage['output'] += Loose::int(Loose::at($response, 'usage', 'output_tokens'));
            }

            $content = Loose::rows($response['content'] ?? null);

            // Collect the text parts as they come - on the final round they ARE the reply; in tool rounds they are
            // the model's REASONING (the prompt asks for one sentence before acting), which goes into the journal.
            $replyText = '';
            $toolUses = [];

            foreach ($content as $block) {
                if (Loose::at($block, 'type') === 'text') {
                    $replyText .= Loose::text(Loose::at($block, 'text'));
                }

                if (Loose::at($block, 'type') === 'tool_use') {
                    $toolUses[] = $block;
                }
            }

            $trace->reply = $replyText;

            $spokenIndex = null;

            if (\trim($replyText) !== '') {
                $spoken[] = \trim($replyText);
                $spokenIndex = \count($spoken) - 1;
            }

            $traceRound = ['reasoning' => \trim($replyText), 'tools' => []];

            if (empty($response['stop_reason']) || $response['stop_reason'] !== 'tool_use' || !\count($toolUses)) {
                $trace->rounds[] = $traceRound;

                break;
            }

            // A ROUND THAT ONLY ASKED FOR BUTTONS IS THE LAST ROUND. suggest_replies returns nothing the model
            // could react to - the buttons go under what it has already written - so calling it again can only
            // produce a restatement of that text. The text of such a round, when it holds the question the
            // buttons answer, IS the reply; the tool is still run below (the buttons must be offered), and the
            // rounds end there. A round whose text does not ask anything yet goes around once more.
            $onlyQuickReplies = true;

            foreach ($toolUses as $toolUse) {
                if (Loose::text(Loose::at($toolUse, 'name')) !== 'suggest_replies') {
                    $onlyQuickReplies = false;
                }
            }

            $endAfterThisRound = $onlyQuickReplies && \mb_strlen(\trim($replyText)) >= 40 && \strpos($replyText, '?') !== false;

            // The model's blocks go back as they came, but `input` must stay an OBJECT: a tool without arguments
            // sent {}, which was decoded to an empty list and would be sent back as [], which the provider refuses.
            foreach ($content as $i => $block) {
                if (\is_array($block) && Loose::at($block, 'type') === 'tool_use' && (!isset($block['input']) || $block['input'] === [])) {
                    $block['input'] = new stdClass();
                    $content[$i] = $block;
                }
            }

            $messages[] = ['role' => 'assistant', 'content' => $content];
            $payload['messages'] = $messages;

            $results = [];

            foreach ($toolUses as $toolUse) {
                $name = Loose::text(Loose::at($toolUse, 'name'));
                $input = Loose::rows(Loose::at($toolUse, 'input'));

                try {
                    $result = $this->toolRunner->run($name, $input, $cartPositionId, $productId, $turn, $surface);
                } catch (Exception $e) {
                    KLog::log('Chat advisor tool "'.$name.'" failed: '.$e->getMessage(), 'error');
                    $result = ['error' => $e->getMessage()];
                }

                $traceRound['tools'][] = [
                    'name' => $name,
                    'input' => $input,
                    'outcome' => $this->outcomeLines->summarize($name, $result),
                ];

                $encoded = \json_encode($result, JSON_UNESCAPED_UNICODE);

                $results[] = [
                    'type' => 'tool_result',
                    'tool_use_id' => Loose::text(Loose::at($toolUse, 'id')),
                    'content' => $encoded,
                ];
                $toolResults[] = $encoded;
            }

            // A PLAN THE TOOLS OVERRULED IS NOT SAID. The text before the calls announces what the model is about
            // to select; when the tools held one of those selections back or put one back, that announcement is
            // now false. It stays in the journal as reasoning.
            if ($spokenIndex !== null && !$endAfterThisRound && $this->wasOverruled($results)) {
                unset($spoken[$spokenIndex]);
                $spoken = \array_values($spoken);
                $traceRound['planDropped'] = true;
            }

            if ($endAfterThisRound) {
                $traceRound['endedAfterQuickReplies'] = true;
                $trace->rounds[] = $traceRound;

                break;
            }

            $trace->rounds[] = $traceRound;

            $messages[] = ['role' => 'user', 'content' => $results];
            $payload['messages'] = $messages;
        }

        return ['payload' => $payload, 'spoken' => $spoken, 'toolResults' => $toolResults];
    }

    /**
     * Whether a round's tool results held a selection back or put one back (notNeeded, undone).
     *
     * @param array<array-key, mixed> $results The round's tool_result blocks
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::roundWasOverruled')]
    public function wasOverruled(array $results): bool
    {
        foreach ($results as $result) {
            $decoded = \json_decode(Loose::text(Loose::at($result, 'content')), true);

            if (\is_array($decoded) && (!empty($decoded['notNeeded']) || !empty($decoded['undone']) || !empty(Loose::at($decoded, 'data', 'undone')))) {
                return true;
            }
        }

        return false;
    }
}
