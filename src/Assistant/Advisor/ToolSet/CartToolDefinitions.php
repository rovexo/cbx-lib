<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\ToolSet;

use ConfigboxChatCheckoutHelper;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Assistant\Advisor\Tools\CartLines;
use stdClass;

/**
 * What the cart page changes in the advisor's tools: the tools that would change a finished configuration or
 * drive a configurator page are taken away, and the cart's own come: the ways on to the checkout, the list of
 * lines, and - behind the store's permission and the cart's state - quantity, removal, copy and reopening.
 *
 * The definitions are part of what the provider's prompt cache holds: order and every character as they were.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\ToolSet\CartToolDefinitions` in
 * `<customization>/src/Assistant/Advisor/ToolSet/`.
 */
class CartToolDefinitions
{
    public function __construct(protected CartLines $cartLines)
    {
    }

    /**
     * @param array<array-key, mixed> $tools    The configuration's tools so far
     * @param array<array-key, mixed> $settings The advisor's settings: mayEditCart, journal, mayDrivePage
     * @return array<array-key, mixed> The tools of the cart page
     */
    public function apply(array $tools, array $settings, int $cartPositionId): array
    {
        $withheld = ['set_selection', 'show_page', 'scroll_to_question'];

        $tools = array_values(array_filter($tools, static fn (mixed $tool): bool => !\in_array(LooseValue::items($tool)['name'] ?? null, $withheld, true)));

        // THE CART OPERATIONS - the same four things the buttons on the cart page do. All of
        // them change the basket, so all of them sit behind the same two gates, applied here
        // rather than at call time for the reason above:
        //
        //   - the store's own permission (ai_may_edit_cart). Agreeing that the assistant may
        //     complete a purchase is not agreeing that it may empty the basket, so this is its
        //     own setting and not a reading of ai_may_add_to_cart.
        //   - the order's status (editOrder). A cart that has been checked out, ordered or paid
        //     is not a basket anymore, and the tasks behind these tools refuse it with a 409.
        //
        // The two that hand the visitor to the configurator need the navigation permission on
        // top: a copy that nobody is taken to configure is an unfinished line the visitor never
        // asked for and cannot see.
        $mayEditCart = ($settings['mayEditCart'] && $this->cartLines->isEditable($cartPositionId));

        $waysOut = $this->getWaysOut();

        if ($waysOut) {
            $tools[] = [
                'name'        => 'open_checkout',
                'description' => 'Take the visitor from the cart to the next page: `checkout` to order, `quote` to request a non-binding quote. Only what is open to them is listed. The conversation goes along and you help them fill in that page. Nothing is ordered or requested by opening it. Only when they said they want to go on.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => ['way' => ['type' => 'string', 'enum' => array_keys($waysOut)]],
                    'required'   => ['way'],
                ],
            ];
        }

        // READING THE CART IS NOT CHANGING IT, so this one is not behind the edit permission: a
        // visitor on the cart page asking "what have I got in here?" deserves an answer even in a
        // store that lets the assistant touch nothing. It is also what makes every tool below
        // usable on a line OTHER than the one the panel is grounded in — the ids come from here,
        // so a line the assistant has not been told about cannot be acted on.
        $tools[] = [
            'name'        => 'list_cart_lines',
            'description' => 'Everything in the visitor\'s cart: each line with its cartPositionId, what it is, how many, what it costs and the selections shown on the cart page. Call it whenever the visitor talks about a line that is not the one this conversation is about ("the other one", "the blue one", "my second bike") - the cartPositionId it returns is what the other cart tools take. `isThisConversation` marks the line the panel is grounded in, which is the one they mean by "this".',
            'input_schema' => ['type' => 'object', 'properties' => new stdClass()],
        ];

        if ($mayEditCart) {

            // ASKING WHICH LINE IS ITS OWN TOOL, not a note in a reply. The buttons have to be
            // built from the cart's real lines - a chooser the assistant could word itself is a
            // chooser that can offer a line the cart does not have - and the visitor's tap has to
            // come back as something the model can map to an id, which is what the returned
            // `choices` are for.
            $tools[] = [
                'name'        => 'ask_which_cart_line',
                'description' => 'Ask the visitor WHICH line they mean, with one tappable button per line. Use it whenever an instruction could apply to more than one line ("remove the bike" with two bikes in the cart, "make it two" without saying which) - ask rather than guess, because these actions change what they are about to pay for and one of them cannot be undone. ONLY when two or more lines genuinely fit: one line fitting is not a question, it is the answer, so act on it instead of asking them to confirm what they just said. Your reply must still contain the question in words; the buttons are a shortcut, not the message. The tool returns the exact label offered for each cartPositionId, so when the visitor answers you know which line they picked.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'question' => ['type' => 'string', 'description' => 'The question you are putting to the visitor, in their language - for the journal, so the shop team can see what they were asked. Say it in your reply too.'],
                        'cart_position_ids' => [
                            'type'        => 'array',
                            'items'       => ['type' => 'integer'],
                            'minItems'    => 2,
                            'description' => 'The lines that genuinely fit what the visitor said, from list_cart_lines - at least two, or there is no question to ask. Naming them is the point: if you cannot find a second line that fits, the first one is the answer, so act on it instead of asking.',
                        ],
                    ],
                    'required'   => ['question', 'cart_position_ids'],
                ],
            ];

            $tools[] = [
                'name'        => 'set_cart_quantity',
                'description' => 'Change how many of this configured product the visitor wants - the quantity of this line in the cart. Use it when they ask for more or fewer of the SAME configuration ("make it three", "I only need one after all"). The number REPLACES the current quantity, it is not added to it. For another one that differs in some detail, copy_cart_line is the tool instead.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'quantity' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The new quantity, at least 1. To get rid of the line entirely, use remove_cart_line.'],
                        'cart_position_id' => ['type' => 'integer', 'description' => 'The line to act on. Omit it ONLY when the cart holds a single line: with more than one, a call that does not name a line changes nothing and the visitor is asked which they meant, because "this one" is not a fact on a page showing several. The id of the line this conversation is about is in the message you were given, and list_cart_lines has them all. NAME A LINE ONLY WHEN THE VISITOR\'S OWN WORDS SINGLE ONE OUT - a price, a quantity, "the second one", something only one of them is. If what they said fits more than one, do not pick for them: call ask_which_cart_line.'],
                        'reason'   => ['type' => 'string', 'description' => 'One short sentence: what the visitor asked for. Journaled for the shop team; the visitor never sees it.'],
                    ],
                    'required'   => ['quantity', 'reason'],
                ],
            ];

            // WITHHELD WITHOUT THE JOURNAL, deliberately. The two-turn confirmation reads the
            // previous turn's events out of #__cbx_chat_events, which only exist when the
            // journal is on - so with it off the confirmation could never be granted and the tool
            // would refuse every removal forever. A tool that cannot work is worse than no tool:
            // the model would keep offering it and keep failing in front of the visitor. (The
            // same coupling applies to set_selection's confirmed flag, which is older than this.)
            if ($settings['journal']) {
                $tools[] = [
                    'name'        => 'remove_cart_line',
                    'description' => 'Take this configured product out of the visitor\'s cart. THE ASKING IS DONE BY CALLING THIS TOOL, not by asking in your reply alone: call it WITHOUT confirmed, and it changes nothing and hands you back the question to put to the visitor. Only once they have said yes in a LATER message do you call it again with confirmed=true. A confirmed=true is dropped whenever this tool has not asked in the turn before - the visitor cannot have answered a question that was never put through it - and the call then asks instead of removing. That is not a fault and not something to apologise for or report: put the question to the visitor again and remove on their next yes. There is no undo - the configuration and everything chosen in it go with the line.',
                    'input_schema' => [
                        'type'       => 'object',
                        'properties' => [
                            'confirmed' => ['type' => 'boolean', 'description' => 'Only true after the visitor agreed, in their own words, in a message that came AFTER you asked.'],
                            'cart_position_id' => ['type' => 'integer', 'description' => 'The line to act on. Omit it ONLY when the cart holds a single line: with more than one, a call that does not name a line changes nothing and the visitor is asked which they meant, because "this one" is not a fact on a page showing several. The id of the line this conversation is about is in the message you were given, and list_cart_lines has them all. NAME A LINE ONLY WHEN THE VISITOR\'S OWN WORDS SINGLE ONE OUT - a price, a quantity, "the second one", something only one of them is. If what they said fits more than one, do not pick for them: call ask_which_cart_line.'],
                            'reason'    => ['type' => 'string', 'description' => 'One short sentence: what the visitor said. Journaled for the shop team; the visitor never sees it.'],
                        ],
                        'required'   => ['reason'],
                    ],
                ];
            }

            if ($settings['mayDrivePage']) {

                $tools[] = [
                    'name'        => 'copy_cart_line',
                    'description' => 'Duplicate this cart line so the visitor can have a second one that differs in some detail ("another one, but in blue"). The COPY comes back unfinished and is NOT in the cart: the visitor is taken into the configurator with it right after your reply, to change what they wanted different - so phrase the reply as the hand-over it is. The line already in the cart is untouched. For a second IDENTICAL one, raise the quantity instead.',
                    'input_schema' => [
                        'type'       => 'object',
                        'properties' => [
                            'cart_position_id' => ['type' => 'integer', 'description' => 'The line to act on. Omit it ONLY when the cart holds a single line: with more than one, a call that does not name a line changes nothing and the visitor is asked which they meant, because "this one" is not a fact on a page showing several. The id of the line this conversation is about is in the message you were given, and list_cart_lines has them all. NAME A LINE ONLY WHEN THE VISITOR\'S OWN WORDS SINGLE ONE OUT - a price, a quantity, "the second one", something only one of them is. If what they said fits more than one, do not pick for them: call ask_which_cart_line.'],
                            'reason' => ['type' => 'string', 'description' => 'One short sentence: what the visitor wants a second one for, and what they want different. Journaled for the shop team; the visitor never sees it.'],
                        ],
                        'required'   => ['reason'],
                    ],
                ];

                // The one sanctioned way back: reopening the line item takes the visitor to the
                // configurator, where the full toolset returns.
                $tools[] = [
                    'name'        => 'edit_configuration',
                    'description' => 'Reopen this cart line item in the configurator so its selections can be changed - use it when the visitor wants to change something about the configuration in the cart ("go back and change the rims"). The line LEAVES the cart while it is being configured and returns when the visitor finishes it. The visitor is navigated to the configurator right after your reply; the conversation continues there with your full toolset. Pass question_id when they named what to change, so they land on its page with the question in view.',
                    'input_schema' => [
                        'type'       => 'object',
                        'properties' => [
                            'question_id' => ['type' => 'integer', 'description' => 'The question the visitor wants to change (from the product digest) - opens its page and points at it.'],
                            'cart_position_id' => ['type' => 'integer', 'description' => 'The line to act on. Omit it ONLY when the cart holds a single line: with more than one, a call that does not name a line changes nothing and the visitor is asked which they meant, because "this one" is not a fact on a page showing several. The id of the line this conversation is about is in the message you were given, and list_cart_lines has them all. NAME A LINE ONLY WHEN THE VISITOR\'S OWN WORDS SINGLE ONE OUT - a price, a quantity, "the second one", something only one of them is. If what they said fits more than one, do not pick for them: call ask_which_cart_line.'],
                            'reason'      => ['type' => 'string', 'description' => 'One short sentence: what the visitor wants changed and why you are reopening now. Journaled for the shop team; the visitor never sees it.'],
                        ],
                        'required'   => ['reason'],
                    ],
                ];

            }

        }

        return $tools;
    }

    /**
     * @return array<array-key, mixed> The pages the cart leads on to, by their word (checkout, quote); empty when
     *                                 the assistant may not take the visitor there
     */
    protected function getWaysOut(): array
    {
        return LooseValue::items(ConfigboxChatCheckoutHelper::getWaysOut());
    }
}
