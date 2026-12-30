<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Conversation;

use Exception;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\TurnBriefing;
use Rovexo\CbxCore\Assistant\Advisor\Finder\FinderBriefing;
use Rovexo\CbxCore\Assistant\Advisor\Journal\Conversations;
use Rovexo\CbxCore\Assistant\Advisor\Journal\DiagnosticLog;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TurnRecords;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorAvailability;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSurfaces;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Collector;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Loose;
use Rovexo\CbxCore\Assistant\Advisor\ToolSet\ToolDefinitions;
use Rovexo\CbxCore\Assistant\Advisor\Transport\ModelTransport;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use stdClass;

/**
 * One message of a visitor to the assistant, from the request to the reply: the turn.
 *
 * It checks that the assistant is on for the surface, finds the journal's conversation, makes the collector the
 * tools write to, tells the model about the configuration (or, on the product finder, about the catalog), lets
 * the rounds with the model run (ModelRounds), makes the reply of what was said (ReplyFinishing) and answers
 * with the reply and what happened to the configuration on the way. Whatever happens after the rounds began, the
 * turn is written to the diagnostic log and to the journal.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Conversation\AdvisorTurns`, or any step of it
 * (TurnNotes, CartNote, ModelRounds, ReplyFinishing) the same way.
 */
class AdvisorTurns
{
    public function __construct(
        protected AdvisorSurfaces $surfaces,
        protected AdvisorAvailability $availability,
        protected AdvisorSettings $settings,
        protected HistoryCleaning $historyCleaning,
        protected Conversations $conversations,
        protected TurnBriefing $turnBriefing,
        protected FinderBriefing $finderBriefing,
        protected ToolDefinitions $toolDefinitions,
        protected ModelTransport $transport,
        protected TurnNotes $notes,
        protected ModelRounds $rounds,
        protected ReplyFinishing $finishing,
        protected SelectionSnapshots $snapshots,
        protected DiagnosticLog $diagnosticLog,
        protected TurnRecords $turnRecords
    ) {
    }

    /**
     * Handles one visitor message: runs the rounds with the model and returns the reply plus what happened to
     * the configuration on the way.
     *
     * @param int                     $cartPositionId  The visitor's cart position (every tool checks whose it is)
     * @param int                     $productId       The product being configured
     * @param array<array-key, mixed> $history         The conversation as [{role: 'user'|'assistant', content}, ...],
     *                                                 newest last, the new visitor message included
     * @param string                  $pageUrl         The address of the configurator page the panel sits on, for
     *                                                 the journal
     * @param string                  $conversationRef The journal's reference (CADV-...) the panel echoes back, or
     *                                                 '' for a new conversation
     * @param string                  $surface         configurator, cart or productlist: which panel sent this
     * @param string                  $pageContext     What the host page says about itself (product finder only)
     * @return array{reply: string, stateChanged: mixed, addedToCart: mixed, cartChanged: mixed, positionRemoved: mixed,
     *               rebindCartPositionId: mixed, openedForEditing: mixed, scrollQuestionId: mixed, redirectUrl: mixed,
     *               conversationRef: mixed, uiCommands: mixed, quickReplies: mixed}
     * @throws Exception When the assistant is not on, the conversation does not end with the visitor, or the
     *                   provider fails
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::handleMessage')]
    public function handle(int $cartPositionId, int $productId, array $history, string $pageUrl = '', string $conversationRef = '', string $surface = 'configurator', string $pageContext = ''): array
    {
        $surface = $this->surfaces->normalize($surface);

        if (!$this->availability->isAvailable($surface)) {
            throw new Exception('The chat advisor is not configured on this site.');
        }

        $settings = $this->settings->get();

        // THE PRODUCT FINDER HAS NO BINDING. It sits in front of the catalog, before the visitor has picked
        // anything, so there is no cart position to act on and no product to be briefed on. Forced to 0 and not
        // trusted from the request: a pair arriving from a list page is a bug or an attempt to reach the
        // configurator's tools from a surface that does not hold them.
        $isCatalog = ($surface === 'productlist');

        if ($isCatalog) {
            $cartPositionId = 0;
            $productId = 0;
        }

        // The journal's page address means THE PRODUCT'S configurator page. A turn made on the cart carries the
        // cart's address: blanked, so that it never replaces (or seeds) the stored one.
        if ($surface === 'cart') {
            $pageUrl = '';
        }

        $messages = $this->historyCleaning->clean($history);

        if (!\count($messages) || $messages[\count($messages) - 1]['role'] !== 'user') {
            throw new Exception('The conversation must end with a visitor message.');
        }

        $startedAt = \microtime(true);

        $conversation = $this->conversations->resolve($conversationRef, $cartPositionId, $productId, $pageUrl, $settings, $surface);

        $turn = $this->makeCollector($messages, $conversation);

        // What the model is told about the configuration, built once by the same service the payload checks read
        $briefing = $isCatalog ? null : $this->turnBriefing->buildContext($productId, $cartPositionId);

        $trace = new TurnTrace();
        $trace->reference = $conversation->reference ?? null;
        $trace->pageUrl = $pageUrl;
        $trace->productId = $productId;
        $trace->cartPositionId = $cartPositionId;
        $trace->model = $settings['model'] ?? null;
        $trace->persona = $settings['persona'] ?? null;
        $trace->visitorMessage = $messages[\count($messages) - 1]['content'];
        $trace->selectionsBefore = ($briefing !== null) ? $briefing['selections'] : [];
        // What the model was told is recorded beside what it did: the surface decides which tools exist
        $trace->surface = $surface;

        $messages = $this->notes->addTo($messages, $surface, ($briefing !== null) ? $briefing['messageNote'] : null, $cartPositionId, Loose::int($turn->conversationId), $settings, $pageContext, $trace);

        // A model that thinks by default spends max_tokens on thinking PLUS the visible reply: the configured
        // budget (sized for a short chat answer) would be eaten by hidden reasoning. Low effort keeps the thinking
        // small and the floor leaves room for it. A model that does not think unasked keeps the plain payload.
        $modelThinksByDefault = $this->transport->thinksByDefault(Loose::text($settings['model'] ?? null));

        $payload = [
            'model' => $settings['model'] ?? null,
            'max_tokens' => $modelThinksByDefault ? \max(Loose::int($settings['maxTokens'] ?? null), 4000) : ($settings['maxTokens'] ?? null),
            'system' => ($briefing !== null) ? $briefing['systemBlocks'] : $this->finderBriefing->build(),
            'tools' => $this->toolDefinitions->get($surface, $cartPositionId, $productId),
            'messages' => $messages,
        ];

        if ($modelThinksByDefault) {
            $payload['output_config'] = ['effort' => 'low'];
        }

        // What is selected before the turn, by ids: the reply's claims of change are checked against the
        // configuration after it
        $selectedBefore = (!$isCatalog && $cartPositionId) ? $this->snapshots->getSelectedAnswers($cartPositionId) : [];

        try {
            $outcome = $this->rounds->run($payload, $cartPositionId, $productId, $turn, $surface, $trace);

            $reply = $this->finishing->finish($outcome['spoken'], $outcome['payload'], $outcome['toolResults'], $cartPositionId, $productId, $isCatalog, $turn, $selectedBefore, $trace);

            $this->finishing->pointAtTheChange($turn);

            return [
                'reply' => $reply,
                'stateChanged' => $turn->stateChanged,
                'addedToCart' => $turn->addedToCart,
                'cartChanged' => $turn->cartChanged,
                'positionRemoved' => $turn->positionRemoved,
                'rebindCartPositionId' => $turn->rebindCartPositionId,
                'openedForEditing' => $turn->openedForEditing,
                'scrollQuestionId' => $turn->scrollQuestionId,
                'redirectUrl' => $turn->redirectUrl,
                'conversationRef' => $conversation->reference ?? null,
                'uiCommands' => $turn->uiCommands,
                'quickReplies' => $turn->quickReplies,
            ];
        } catch (Exception $e) {
            $trace->error = $e->getMessage();

            throw $e;
        } finally {
            $trace->actions = $turn->actions;
            $trace->wishes = $turn->wishes;
            $trace->droppedConfirmations = $turn->droppedConfirmations;
            $trace->durationMs = (int) \round((\microtime(true) - $startedAt) * 1000);
            $trace->selectionsAfter = (!$isCatalog && ($turn->stateChanged || $trace->error !== ''))
                ? $this->snapshots->getSummary($cartPositionId)
                : $trace->selectionsBefore;
            $trace->ended = true;

            if ($settings['journalToFile'] ?? null) {
                $this->diagnosticLog->write($trace->toArray());
            }

            if ($settings['journal'] ?? null) {
                $this->turnRecords->persist($conversation, $trace->toArray(), $turn);
            }
        }
    }

    /**
     * The collector of a turn: everything the tools do to the configuration, kept for the answer's flags and for
     * the journal alike. A plain object without declared fields, as the tools, the checkout assistant and the
     * test automation know it.
     *
     * @param list<array{role: string, content: string}> $messages     The conversation
     * @param object                                     $conversation The journal's conversation
     */
    protected function makeCollector(array $messages, object $conversation): stdClass
    {
        $turn = new stdClass();
        $turn->stateChanged = false;
        $turn->addedToCart = false;
        // The CART changed - a quantity, a line removed. Separate from stateChanged, which the panel answers by
        // showing the configurator anew: there is no configurator on the cart page.
        $turn->cartChanged = false;
        // The line this conversation is ABOUT is gone: the panel drops its stored conversation
        $turn->positionRemoved = false;
        // The conversation MOVES to another position (the copy of a cart line, which has a new id)
        $turn->rebindCartPositionId = 0;
        $turn->openedForEditing = false;
        $turn->scrollQuestionId = 0;
        $turn->redirectUrl = '';
        $turn->actions = [];
        // Wishlist items filed this turn (add_wishlist_item)
        $turn->wishes = [];
        // What the visitor wrote in this conversation, for the tools that check a choice against it (sizes)
        $turn->visitorTexts = [];
        // Products the finder read or opened this turn (get_product_details, open_configurator)
        $turn->productsDiscussed = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'user') {
                Collector::add($turn, 'visitorTexts', $message['content']);
            }
        }

        $turn->uiCommands = [];
        $turn->quickReplies = [];
        $turn->droppedConfirmations = [];
        // The tools need it for the confirmation guard's lookup
        $turn->conversationId = Loose::int($conversation->id ?? null);
        // The question of the last accepted selection: the panel points at it, so the visitor SEES what changed
        $turn->lastChangedQuestionId = 0;

        return $turn;
    }
}
