<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Conversation;

use Rovexo\CbxCore\Assistant\Advisor\Journal\PendingQuestions;

/**
 * The notes a turn appends to the visitor's last message, in this order: the configuration as it is now, the
 * wishes already filed in the conversation, where the visitor is standing (the product finder on a host's own
 * page), and the cart's note (CartNote).
 *
 * They ride with the message and not in the system prompt, because the model reads what stands right below the
 * question as the present: with the same facts in a system block above a transcript of several turns it answered
 * from what it had said earlier.
 *
 * The texts are fixed English for the model and are sent as they stand.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Conversation\TurnNotes`.
 */
class TurnNotes
{
    /** The most bytes of the host page's own words that are sent (as one message's: HistoryCleaning) */
    protected const MAX_PAGE_CONTEXT_BYTES = HistoryCleaning::MAX_MESSAGE_CHARS;

    public function __construct(protected CartNote $cartNote, protected PendingQuestions $pendingQuestions)
    {
    }

    /**
     * @param list<array{role: string, content: string}> $messages       The conversation, the visitor's message last
     * @param string                                     $surface        configurator, cart, productlist ...
     * @param string|null                                $configuration  The note on the configuration (TurnBriefing's
     *                                                                   messageNote); null on the product finder
     * @param int                                        $cartPositionId The cart line the conversation is about
     * @param int                                        $conversationId The journal's conversation
     * @param array<array-key, mixed>                    $settings       The assistant's settings
     * @param string                                     $pageContext    What the page that hosts the product finder
     *                                                                   says about itself, as the request sent it
     * @param TurnTrace                                  $trace          Gets the note of the page and its cues
     * @return list<array{role: string, content: string}> The conversation with the notes on its last message
     */
    public function addTo(array $messages, string $surface, ?string $configuration, int $cartPositionId, int $conversationId, array $settings, string $pageContext, TurnTrace $trace): array
    {
        // What is added to the visitor's message, in the order it is added
        $added = '';
        $isCatalog = ($surface === 'productlist');

        // The live state rides with the visitor's message, not only in the system prompt
        if ($configuration !== null) {
            $added .= $configuration;
        }

        // The model's own earlier filings, because it cannot remember them: tool exchanges are not replayed across
        // the panel's turns, and a conscientious model filed the same gap twice in one conversation
        $filedWishes = $this->pendingQuestions->getFiledWishSummaries($conversationId);

        if (\count($filedWishes)) {
            $added .= "\n\n[WISHLIST ITEMS ALREADY FILED in this conversation - these gaps are recorded, do not "
                ."file them again. File only gaps not in this list:\n".\implode("\n", $filedWishes).']';
        }

        // Where the visitor is standing, when the product finder is hosted somewhere other than a product list.
        // The host page says what it is through the panel's page-context attribute. Plain text, bounded, and
        // stripped of anything that could pass for markup: it comes from the page, but arrives through the request.
        if ($isCatalog) {
            $pageContext = \trim(\strip_tags($pageContext));

            if (\strlen($pageContext) > static::MAX_PAGE_CONTEXT_BYTES) {
                $pageContext = \substr($pageContext, 0, static::MAX_PAGE_CONTEXT_BYTES);
            }

            if ($pageContext !== '') {
                $note = "\n\n[WHERE THE VISITOR IS - the page hosting this chat says: ".$pageContext.']';
                $trace->note = $note;
                $added .= $note;
            }
        }

        if ($surface === 'cart') {
            $note = $this->cartNote->build($cartPositionId, $settings, $trace->visitorMessage, $conversationId, $trace);
            // The journal keeps the note without the closing bracket the message gets (as it always did)
            $trace->note = $note;
            $added .= $note.']';
        }

        // The turn refuses a conversation without a last message of the visitor before it comes here
        $visitorMessage = \array_pop($messages);

        if ($visitorMessage !== null) {
            $visitorMessage['content'] .= $added;
            $messages[] = $visitorMessage;
        }

        return $messages;
    }
}
