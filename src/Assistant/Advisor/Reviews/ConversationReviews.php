<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Reviews;

use Exception;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorAvailability;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;
use Rovexo\CbxCore\Assistant\Advisor\Transport\ModelTransport;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Writes (or rewrites) the review of one conversation - its "lessons learned".
 *
 * One request to a model over the whole conversation - transcript, tool trace, refusals, errors and the wishes -
 * for a short review the team reads on the conversation's page and that feeds the recommendation backlog. It is
 * stored on the conversation and added to the lessons log.
 *
 * AN AI AGENT'S SESSION is reviewed with the same key and the same model and comes back in the same shape, so
 * everything after this - the journal, the reconciler, the relay - reads it unchanged. It needs no advisor
 * surface to be on: the session happened through the customers' own assistants, not through this store's.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Reviews\ConversationReviews`.
 */
class ConversationReviews
{
    /** How long the review request may take, in seconds */
    protected const TIMEOUT = 300;

    public function __construct(
        protected Database $database,
        protected AdvisorSettings $settings,
        protected AdvisorAvailability $availability,
        protected ModelTransport $transport,
        protected ReviewPrompt $prompt,
        protected ReviewStorage $storage,
        protected ReviewNeighbours $neighbours
    ) {
    }

    /**
     * @return string The lessons text
     * @throws Exception when the conversation is missing, the advisor is not set up, or the request fails
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::analyzeConversation')]
    public function analyze(int $conversationId): string
    {
        $persona = $this->database->getValue('SELECT `persona` FROM `#__cbx_chat_conversations` WHERE `id` = :id', ['id' => $conversationId]);

        if ((string) $persona === $this->neighbours->getAgentPersona()) {
            return $this->analyzeAgentSession($conversationId);
        }

        // EITHER surface being live is enough. This reviews a conversation that already happened, and a store
        // running only the product finder (configurator advisor off) still has conversations worth reviewing.
        if (!$this->availability->isAvailable('configurator') && !$this->availability->isAvailable('productlist')) {
            throw new Exception('The chat advisor is not configured on this site.');
        }

        $settings = $this->settings->get();

        // The analysis has a model of its own, possibly at another provider than the chat's
        if (!$this->transport->isUsable(TraceValues::text($settings['analysisModel'] ?? null))) {
            throw new Exception('The model chosen for the journal analysis has no key for its provider, so conversations cannot be reviewed.');
        }

        $conversation = $this->neighbours->getConversation($conversationId);

        if (!$conversation) {
            throw new Exception('Conversation ' . $conversationId . ' does not exist.');
        }

        $turns = $this->database->getRows('SELECT * FROM `#__cbx_chat_turns` WHERE `conversation_id` = ' . $conversationId . ' ORDER BY `ordering` ASC, `id` ASC');

        if (!\count($turns)) {
            throw new Exception('Conversation ' . TraceValues::text(\get_object_vars($conversation)['reference'] ?? null) . ' has no turns to analyze.');
        }

        $payload = $this->buildPayload($settings, $this->prompt->getInstructions(), $this->buildTranscript($conversation, $turns));

        return $this->storage->store($conversation, $this->request($conversation, $payload));
    }

    /**
     * A compact replay of the whole conversation, tool trace included - the same facts the journal's timeline
     * shows, as text.
     *
     * @param array<array-key, mixed> $turns The conversation's turns, in their order
     */
    protected function buildTranscript(object $conversation, array $turns): string
    {
        $row = \get_object_vars($conversation);
        $text = static fn (string $name): string => TraceValues::text($row[$name] ?? null);

        $transcript = [];
        $transcript[] = 'Product: ' . (isset($row['product_title']) ? $text('product_title') : '#' . $text('product_id'));
        $transcript[] = 'Persona: ' . $text('persona') . ' | Turns: ' . $text('turn_count')
            . ' | Selections made: ' . $text('selection_count') . ' | Refusals: ' . $text('refusal_count')
            . ' | Reached cart: ' . (($row['added_to_cart'] ?? null) == '1' ? 'yes' : 'no') . ' | Errors: ' . $text('error_count');

        foreach ($turns as $turn) {
            $transcript[] = '';
            $transcript[] = 'VISITOR: ' . TraceValues::text(TraceValues::at($turn, 'visitor_message'));

            $events = $this->database->getRows('SELECT * FROM `#__cbx_chat_events` WHERE `turn_id` = ' . TraceValues::int(TraceValues::at($turn, 'id')) . ' ORDER BY `ordering`, `id`');

            foreach ($events as $event) {
                $line = $this->getEventLine($event);

                if ($line !== null) {
                    $transcript[] = $line;
                }
            }

            $transcript[] = 'ADVISOR: ' . TraceValues::text(TraceValues::at($turn, 'reply'));
        }

        return \implode("\n", $transcript);
    }

    /**
     * @param array<array-key, mixed> $event A row of the events
     * @return string|null The event's line of the transcript; null for a kind the review is not told
     */
    protected function getEventLine(array $event): ?string
    {
        $text = static fn (string $name): string => TraceValues::text($event[$name] ?? null);

        switch ($event['event_type'] ?? null) {
            case 'reasoning':
                return '  (reasoning: ' . $text('detail') . ')';

            case 'tool_call':
                return '  TOOL ' . $text('tool_name') . ' ' . $text('payload') . ' -> ' . $text('outcome');

            case 'wish':
                // New rows carry the structure in payload; rows from before the wishlist was one carried the
                // purpose in outcome and no category
                $wish = \json_decode($text('payload'), true);
                $details = TraceValues::at($wish, 'details');
                $request = TraceValues::at($wish, 'visitorRequest');
                $outcome = $event['outcome'] ?? null;

                return '  WISHLIST ITEM [' . (isset($event['category']) ? $text('category') : 'uncategorized') . ']: ' . $text('detail')
                    . (!empty($details) ? ' — ' . TraceValues::text($details) : '')
                    . (!empty($request) ? ' (visitor asked: "' . TraceValues::text($request) . '")'
                        : (($outcome !== null && $outcome !== '') ? ' — ' . $text('outcome') : ''));

            case 'unfulfilled':
                return '  UNFULFILLED REQUEST [' . $text('category') . ']: ' . $text('detail') . ' — ' . $text('outcome');

            case 'dropped_confirmation':
                return '  CONFIRMATION FLAG DROPPED for question ' . $text('question_id') . ' - the visitor had not been asked.';

            case 'error':
                return '  ERROR: ' . $text('detail');
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $settings The advisor's settings
     * @return array<string, mixed> The request of a review
     */
    protected function buildPayload(array $settings, string $instructions, string $transcript): array
    {
        return [
            'model' => $settings['analysisModel'] ?? null,
            // max_tokens caps THINKING PLUS OUTPUT: the Claude 5 family thinks by default when no thinking
            // parameter is sent, and a long hidden reasoning pass eats the budget before the review is finished.
            // The review itself is short, the rest is headroom.
            'max_tokens' => $this->neighbours->getMaxTokens(),
            'system' => [['type' => 'text', 'text' => $instructions]],
            // THE REVIEW COMES BACK AS A TOOL CALL, so its shape is a schema and not a convention in prose.
            // tool_choice stays `auto`: the current models refuse a forced tool call outright, and the prompt asks
            // for exactly this one. An answer in plain text is still read - see ReviewAnswers::parse().
            'tools' => [$this->prompt->getToolDefinition()],
            'tool_choice' => ['type' => 'auto'],
            'messages' => [['role' => 'user', 'content' => $transcript]],
        ];
    }

    /**
     * The paid request of a review. A failure is kept on the conversation before it is thrown on, so that the
     * scheduled analysis does not send it without end.
     *
     * @param object               $conversation Needs id
     * @param array<string, mixed> $payload
     * @return array<array-key, mixed> The model's answer
     * @throws Exception
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::requestReview')]
    public function request(object $conversation, array $payload): array
    {
        try {
            return $this->transport->send($payload, static::TIMEOUT);
        } catch (Exception $e) {
            $this->neighbours->recordRequestFailure(TraceValues::int(\get_object_vars($conversation)['id'] ?? null), $e);

            throw $e;
        }
    }

    /**
     * The review of an AI agent's session: one request over what the agent did, what was refused or failed, where
     * it went in circles, and what it said itself.
     *
     * @return string The lessons text
     * @throws Exception when the session is missing, the model has no key, or the request fails
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::analyzeAgentSession')]
    public function analyzeAgentSession(int $conversationId): string
    {
        $settings = $this->settings->get();

        if (!$this->transport->isUsable(TraceValues::text($settings['analysisModel'] ?? null))) {
            throw new Exception('The model chosen for the journal analysis has no key for its provider, so agent sessions cannot be reviewed.');
        }

        $session = $this->neighbours->getConversation($conversationId);

        if (!$session) {
            throw new Exception('Agent session ' . $conversationId . ' does not exist.');
        }

        $payload = $this->buildPayload($settings, $this->neighbours->getAgentPrompt(), $this->neighbours->getAgentTranscript($session));

        return $this->storage->store($session, $this->request($session, $payload));
    }
}
