<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Conversation;

use ConfigboxChatCheckoutHelper;
use Rovexo\CbxCore\Assistant\Advisor\Journal\PendingQuestions;
use Rovexo\CbxCore\Assistant\Advisor\Tools\CartLineNaming;
use Rovexo\CbxCore\Assistant\Advisor\Tools\CartLines;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Loose;

/**
 * The note that rides with the visitor's message on the cart page: where they are, what the basket holds, what
 * the assistant can do there, and the three facts the server works out for it (the cues `named_line`,
 * `answered_chooser`, `pending_removal`).
 *
 * It rides with the message and does not sit in the cached system prompt: it changes when the visitor moves, and
 * what stands right below the question is read as the present. Withholding the tools already stops the assistant
 * DOING any of this; the note stops it OFFERING what a visitor would be let down by. What it says must match the
 * tools the turn was handed (ToolSet\CartToolDefinitions): both read the same two settings and the same check
 * whether the cart may be changed.
 *
 * The text is fixed English for the model and is sent as it stands: one changed character changes what every
 * store's assistant is told on the cart.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Conversation\CartNote`.
 */
class CartNote
{
    public function __construct(
        protected CartLines $cartLines,
        protected CartLineNaming $lineNaming,
        protected PendingQuestions $pendingQuestions
    ) {
    }

    /**
     * @param int                     $cartPositionId The cart line the conversation is about
     * @param array<array-key, mixed> $settings       The assistant's settings (mayEditCart, mayDrivePage)
     * @param mixed                   $visitorMessage What the visitor just wrote, without any note
     * @param int                     $conversationId The journal's conversation, for what the last turn asked
     * @param TurnTrace               $trace          Gets the cues the server resolved
     * @return string The note WITHOUT its closing bracket: the message gets it with one, the journal keeps it
     *                without (as it always did)
     */
    public function build(int $cartPositionId, array $settings, mixed $visitorMessage, int $conversationId, TurnTrace $trace): string
    {
        // The opener sets the frame: the cart page is where a visitor asks for things to be DONE. An opener that
        // cast the model as an explainer made it answer an unmissable instruction with a question and no tool call.
        $note = "\n\n[The visitor is now ON THE CART PAGE and this configuration is in their basket. It is "
            .'finished, so you cannot change its selections from here - but THE BASKET IS YOURS TO WORK. '
            .'What they say on this page is usually something they want done to it, and doing it is your '
            .'job: reach for the tools below rather than describing what could be done. Explaining is for '
            .'when they actually asked to understand something.';

        // The cart may hold more than this one line, and the note says so outright: the model cannot ask which
        // line is meant when it does not know there are two. So the lines themselves ride with the message.
        $lines = $this->cartLines->get($cartPositionId);

        if (\count($lines) > 1) {
            $note .= ' THE CART HOLDS '.\count($lines)." LINES:\n".\implode("\n", $this->renderLines($lines, $cartPositionId))."\n"
                .'So "this one" means the line marked above, and anything else needs a cartPositionId. '
                .'When their words single out one of these - its product, its price, its quantity, '
                .'"the second one" - THAT is the line: name it and act. When what they said fits more '
                .'than one, ASK with ask_which_cart_line instead of picking. list_cart_lines has the '
                .'full detail of each.';
        } else {
            $note .= ' The cart holds this one line only, so every cart tool means it.';
        }

        if ($settings['mayEditCart'] && $this->cartLines->isEditable($cartPositionId)) {
            $note .= ' What you CAN do is the basket itself: set_cart_quantity changes how many they want '
                .'of a line, and remove_cart_line takes one out - ask them first and only remove after they '
                .'say yes in a later message.';

            // Name a cost for acting and none for asking, and it will always ask. The wording says three things
            // and no more: the guard exists (so calling the tool is safe), the judgement is READING and not
            // guessing, and prose is never the way to ask.
            if (\count($lines) > 1) {
                $note .= ' Every cart tool takes the cartPositionId of the line to act on, and you cannot hit '
                    .'the wrong line by leaving it out: in a cart of several, a call that names no line does '
                    .'not act - it shows them the lines to tap. So the decision is only this: does what they '
                    .'said fit exactly ONE of the lines listed above - by product, by price, by quantity, or '
                    .'by where it sits in the list? If it fits exactly one, that IS the line: name its '
                    .'cartPositionId and act, because reading what they told you is not guessing. If it fits '
                    .'more than one, leave the id out or call ask_which_cart_line, and they choose - never ask '
                    .'in prose, which gives them nothing to tap. What you must not do is name a line you are '
                    .'unsure of: an id you supply is acted on as given, it changes what they are about to pay '
                    .'for, and a removal cannot be undone.';
            } else {
                $note .= ' Every cart tool takes the cartPositionId of the line to act on; with this one '
                    .'line in the cart, leaving it out means this one.';
            }

            if ($settings['mayDrivePage']) {
                $note .= " When they want a configuration CHANGED ('go back and change X', 'on second "
                    ."thought...'), call edit_configuration - with the question id of what they named - and "
                    .'they land in the configurator at the right spot, where you can carry on helping. When '
                    .'they want ANOTHER one that differs in some detail, call copy_cart_line instead: the '
                    .'line in the cart stays as it is and they configure the copy. Neither is for a mere '
                    .'look - only when they want a change.';
            } else {
                $note .= ' To change what is configured, tell them to reopen the configuration from the cart.';
            }
        } else {
            $note .= ' You can READ the cart but not change it - if they want something changed, removed '
                ."or added, tell them to use the cart's own controls.";
        }

        // The next page, where the assistant goes on helping
        if ($this->getWaysOut()) {
            $note .= ' When they want to go on (order, check out, request a quote), call open_checkout: it takes them '
                .'there, and you help them fill in that page.';
        }

        // The line their own words name, resolved here and not asked for again: whether a title occurs in a
        // sentence is no judgement, so the server makes it. Two lines named, or none, and nothing is said.
        if (\count($lines) > 1) {
            $namedLine = $this->lineNaming->getLineNamedIn($lines, Loose::text($visitorMessage));

            if ($namedLine) {
                $trace->cues[] = ['cue' => 'named_line', 'cartPositionId' => $namedLine];
                // No imperative to ACT here on purpose: this paragraph is also reached with a read-only cart.
                // It settles WHICH line, and nothing else.
                $note .= ' THEIR MESSAGE NAMES ONE OF THESE LINES AND ONLY ONE: cart line #'.$namedLine
                    .", whose product title is in what they just wrote while no other line's is. That is "
                    .'the line they mean - pass cart_position_id='.$namedLine.' to any tool you call about '
                    .'it. Do not ask them which line, and do not tell them you cannot find it: it is in '
                    .'the list above.';
            }
        }

        // The answer to the question this conversation just asked. When the last turn offered a line chooser, the
        // buttons sent the visitor's tap back as the label verbatim, so the server does the matching itself.
        // Without this the model asks the same question again.
        $offered = $this->pendingQuestions->getOfferedCartChoices($conversationId);

        if (\count($offered)) {
            $rendered = [];
            $answeredId = 0;
            $visitorSaid = \trim(Loose::text($visitorMessage));

            foreach ($offered as $choice) {
                $label = Loose::text(Loose::at($choice, 'label'));
                $rendered[] = '#'.Loose::int(Loose::at($choice, 'cartPositionId')).' = "'.$label.'"';

                if (\mb_strtolower(\trim($label)) === \mb_strtolower($visitorSaid)) {
                    $answeredId = Loose::int(Loose::at($choice, 'cartPositionId'));
                }
            }

            $note .= ' YOU ASKED WHICH LINE last turn and offered: '.\implode(', ', $rendered).'.';

            if ($answeredId) {
                $trace->cues[] = ['cue' => 'answered_chooser', 'cartPositionId' => $answeredId];
            }

            $note .= $answeredId
                ? ' THEIR MESSAGE IS THAT ANSWER: they picked cart line #'.$answeredId.'. Carry out what '
                    .'they originally asked for on THAT line now, passing cart_position_id='.$answeredId.' - do '
                    .'not ask again, they have answered.'
                : ' If this message names one of those, use its cartPositionId and do not ask again.';
        }

        // The outstanding removal, named. Without this the assistant has answered the visitor's "yes, go ahead"
        // with "Done - I've removed it" and called NOTHING. Saying what is pending, and that it has NOT happened,
        // is what turns their yes into the call.
        $pendingRemoval = $this->pendingQuestions->getPendingRemovalPosition($conversationId);

        if ($pendingRemoval) {
            $trace->cues[] = ['cue' => 'pending_removal', 'cartPositionId' => $pendingRemoval];
            $note .= ' PENDING RIGHT NOW: you asked the visitor to confirm removing cart line #'
                .$pendingRemoval.' and NOTHING HAS BEEN REMOVED - the asking does not remove anything. If '
                .'this message is their yes, call remove_cart_line with cart_position_id='.$pendingRemoval
                .' and confirmed=true, and only say it is done after that call comes back successful. If it '
                .'is not a yes, drop it and say so. NEVER report a removal you have not just made.';
        }

        return $note;
    }

    /**
     * @param array<array-key, mixed> $lines The cart's lines, as CartLines::get() gives them
     * @return list<string> One line of text each: its id, title, quantity, total, and a mark on the conversation's own
     */
    protected function renderLines(array $lines, int $cartPositionId): array
    {
        $rendered = [];

        foreach ($lines as $line) {
            $lineId = Loose::int(Loose::at($line, 'cartPositionId'));
            $quantity = Loose::at($line, 'quantity');
            $total = Loose::at($line, 'lineTotal', 'formatted');

            $rendered[] = '#'.$lineId.' '.Loose::text(Loose::at($line, 'title'))
                .' ('.(($quantity !== null) ? Loose::int($quantity) : 1).'×)'
                .(($total !== null) ? ' '.Loose::text($total) : '')
                .(($lineId === $cartPositionId) ? '  <- THIS conversation is about this line' : '');
        }

        return $rendered;
    }

    /**
     * @return array<array-key, mixed> Where the assistant can take the visitor from their cart (checkout, quote);
     *                                 empty when it may not
     */
    protected function getWaysOut(): array
    {
        $waysOut = ConfigboxChatCheckoutHelper::getWaysOut();

        return \is_array($waysOut) ? $waysOut : [];
    }
}
