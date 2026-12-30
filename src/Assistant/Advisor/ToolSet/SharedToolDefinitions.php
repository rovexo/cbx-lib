<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\ToolSet;

use ConfigboxDealerTools;
use ConfigboxPartnerLocator;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The tools every surface of the advisor holds (the tappable replies, the wishlist), the dealer locator's tools
 * and the ground rule that goes with them.
 *
 * The definitions are part of what the provider's prompt cache holds: the order of the tools, the order of the
 * keys and every character of a description are as they were. The checkout assistant
 * (ConfigboxChatCheckoutHelper) puts the same shared tools into its own set.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\ToolSet\SharedToolDefinitions` in
 * `<customization>/src/Assistant/Advisor/ToolSet/`; tools of its own it registers with the event
 * `onConfigboxGetCustomTools` (StoreToolDefinitions).
 */
class SharedToolDefinitions
{
    public function __construct(protected AdvisorSettings $settings)
    {
    }

    /**
     * @return list<array<string, mixed>> The dealer tools (when the store has a dealer locator), then suggest_replies
     *                                    and add_wishlist_item
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getSharedToolDefinitions')]
    public function get(): array
    {
        return array_merge($this->getDealerTools(), [

            [
                'name'        => 'suggest_replies',
                'description' => 'Offer the visitor 2 or 3 one-tap answers to the question you are about to ask, so they can click instead of type. ONLY when the sensible answers are a small closed set - yes/no, a choice between two named options, "add it to the cart" vs "keep configuring". Never for open questions ("what will you use it for?"), and never as a substitute for asking: your reply must still contain the question in words, because the buttons are a shortcut, not the message. Each label is sent verbatim as the visitor\'s next message, so write them as something they would actually say ("Yes, add it to the cart", not "confirm"). Write the labels in the language of your reply and of the page, and name that language in `language`.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'replies' => [
                            'type'        => 'array',
                            'minItems'    => 2,
                            'maxItems'    => 3,
                            'items'       => ['type' => 'string'],
                            'description' => 'The tappable answers, in the order they should appear. Short - a few words each.',
                        ],
                        'language' => [
                            'type'        => 'string',
                            'description' => 'The language the labels are written in, as a two-letter code: de, en, fr ...',
                        ],
                    ],
                    'required'   => ['replies', 'language'],
                ],
            ],

            // THE WISHLIST - one telemetry tool for everything this conversation exposes that some
            // team should fix or build. The category routes each item to its audience: content and
            // translation items go to the store's content managers, feature requests and bug
            // reports to the software vendor, ux-friction to whoever owns the storefront. This
            // replaced the earlier report_unfulfilled_request / report_missing_capability pair -
            // two overlapping tools made the model pick, one tool with categories makes it file.
            [
                'name'        => 'add_wishlist_item',
                'description' => 'Team telemetry, invisible to the visitor - file one wishlist item whenever this conversation exposes something the store team or the software vendor should know. File BEFORE you tell the visitor you cannot do or answer something; every "I don\'t have that information", "I can\'t do that" or "that is not in the range" owes one item. Categories: `content` = the visitor wanted product information your data does not cover (specs, dimensions, consumption, materials, delivery, stock, comparisons), OR wanted an option, variant or value the catalog does not OFFER - a colour temperature, a length, a finish, an accessory outside the offered range. That second kind is measured product demand, the single most valuable signal this tool collects: file it even when you offered a close alternative or a factory referral. Put the product and the exact wanted value INTO THE TITLE - and any qualifier that gives the demand its meaning (a delivery destination, a deadline, a standard or certification name); a title a manager scans must not hide the one detail that matters. Consumed by content and product managers. `feature-request` = a legitimate action you have no tool for, or an ability that would have served the visitor better than what you did (e.g. applying a voucher code, comparing two configurations side by side). `bug-report` = something behaved wrongly or inconsistently (a price that does not add up, a selection that will not stick without reason, contradictory data, an error a tool returned). `translation` = missing or wrong wording in the visitor\'s language. `ux-friction` = the visitor was confused or misled by how the configurator itself works or presents things. `other` = anything else worth passing on. One item per distinct gap, not per message; do NOT file requests unrelated to your role (decline those without filing). Keep serving the visitor with what you have.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'category'        => ['type' => 'string', 'enum' => ['content', 'feature-request', 'bug-report', 'translation', 'ux-friction', 'other'], 'description' => 'Who this is for and what kind of gap it is.'],
                        'title'           => ['type' => 'string', 'description' => 'One short line naming the gap, concrete enough to act on ("No fuel consumption data for the Car product").'],
                        'details'         => ['type' => 'string', 'description' => 'What is missing, wrong or needed; why it matters; what it would have enabled in THIS conversation.'],
                        'visitor_request' => ['type' => 'string', 'description' => 'MANDATORY whenever the visitor\'s message triggered this item: what they asked for, QUOTED VERBATIM from their message - copy their words exactly, typos and all; the admin shows this as "what the visitor asked" and a silently polished quote is a false record. Shorten only by leaving whole sentences out. This field is how the shop measures real demand - an item filed without it counts as a gap you noticed yourself, which is the WRONG signal when a real visitor actually asked. Omit ONLY for gaps no visitor message prompted.'],
                    ],
                    'required'   => ['category', 'title', 'details'],
                ],
            ],

        ]);
    }

    /**
     * The dealer locator as tools: find_dealers and get_dealer, and contact_dealer when the journal is on (the
     * asking is read back from it) and the locator's contact form is.
     *
     * @return list<array<string, mixed>> Empty for a store without a dealer locator
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getDealerToolDefinitions')]
    public function getDealerTools(): array
    {
        if (!$this->dealersAvailable()) {
            return [];
        }

        $tools = [

            [
                'name'        => 'find_dealers',
                'description' => 'Find the store\'s sales partners (dealers, resellers, local partners) nearest to the visitor. Use it whenever the visitor wants to buy locally, see or try a product in person, get advice, delivery or installation from somebody near them, or asks "where can I buy this?", "is there a dealer near me?", "who sells this in <place>?". Give the country and, when the visitor named one, the postal code or city - ask for the postal code if they want the NEAREST partner and have not said where they are. Returns the partners nearest first, with address, phone, website, distance (straight line), whether each sits or sells in that country, whether the store can pass them a message (canContact) and pageUrl - the store\'s dealer locator with that partner\'s details, map and contact form open. Give the visitor the name, the town, the distance and how to reach it; link pageUrl.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'country'     => ['type' => 'string', 'description' => 'The country: a two-letter ISO code (AT, DE, US) or its English name.'],
                        'postal_code' => ['type' => 'string', 'description' => 'Optional. The visitor\'s postal code, exactly as they gave it.'],
                        'city'        => ['type' => 'string', 'description' => 'Optional. A city or town, when no postal code is known.'],
                        'limit'       => ['type' => 'integer', 'description' => 'How many partners at most. Defaults to 3; at most 10.'],
                    ],
                ],
            ],

            [
                'name'        => 'get_dealer',
                'description' => 'Everything about ONE sales partner from a find_dealers result: full address, phone, website, the countries it sells in, a route planner link (directionsUrl), and pageUrl (the dealer locator with its details and contact form). Use it when the visitor wants to get in touch with a partner or asks for its details. Partners have no e-mail address to hand out - a message goes through the store (contact_dealer, or the contact form behind pageUrl).',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'dealer_id' => ['type' => 'integer', 'description' => 'The partner\'s id, from find_dealers.'],
                    ],
                    'required'   => ['dealer_id'],
                ],
            ],

        ];

        $settings = $this->settings->get();

        // WITHHELD WITHOUT THE JOURNAL, like remove_cart_line: the asking is read back from the journal.
        if ($settings['journal'] && $this->dealerContactEnabled()) {
            $tools[] = [
                'name'        => 'contact_dealer',
                'description' => 'Send a sales partner a message from the visitor - the dealer locator\'s contact form, e-mailed to the partner\'s team, who answer the visitor directly at their e-mail address. Only for a partner whose canContact is true, only when the visitor ASKED you to get in touch, and only with their name, their own e-mail address and what THEY want said - ask for whatever is missing; never invent an address or a name. THE ASKING IS DONE BY CALLING THIS TOOL: call it WITHOUT confirmed, and nothing is sent - you get back the question to put to the visitor (show them the message and the name and address it goes out with). Only when they say yes in a LATER message, call it again with EXACTLY the same fields and confirmed=true. A changed message or address needs asking again. Nothing about this is a quote or an order.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'dealer_id'   => ['type' => 'integer', 'description' => 'The partner\'s id, from find_dealers.'],
                        'name'        => ['type' => 'string', 'description' => 'The visitor\'s name, as they gave it.'],
                        'email'       => ['type' => 'string', 'description' => 'The visitor\'s own e-mail address, as they gave it - where the partner answers.'],
                        'phone'       => ['type' => 'string', 'description' => 'Optional. A phone number, if the visitor wants a call back.'],
                        'postal_code' => ['type' => 'string', 'description' => 'Optional. The visitor\'s postal code.'],
                        'message'     => ['type' => 'string', 'description' => 'What the visitor wants, in their language: the product, the configuration they made, roughly how many, by when. At least a sentence.'],
                        'confirmed'   => ['type' => 'boolean', 'description' => 'Only true after the visitor agreed, in a message that came AFTER this tool asked.'],
                    ],
                    'required'   => ['dealer_id', 'name', 'email', 'message'],
                ],
            ];
        }

        return $tools;
    }

    /**
     * @return string The line of the ground rules about local sales partners, ending in a line break; '' for a
     *                store without a dealer locator
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getDealerRule')]
    public function getDealerRule(): string
    {
        if (!$this->dealersAvailable()) {
            return '';
        }

        return "- LOCAL SALES PARTNERS are part of your job: when the visitor wants to buy locally, see a product in person, or find a dealer, installer or partner near them, use find_dealers (ask for their postal code if you need it) and give them the partner's name, town, distance and how to reach it - link its pageUrl. Never invent a partner or a contact detail.\n";
    }

    /**
     * @return bool Whether the store has a dealer locator the advisor may use
     */
    protected function dealersAvailable(): bool
    {
        return (bool) ConfigboxDealerTools::isAvailable();
    }

    /**
     * @return bool Whether the dealer locator's contact form is switched on
     */
    protected function dealerContactEnabled(): bool
    {
        return (bool) ConfigboxPartnerLocator::contactEnabled();
    }
}
