<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\ToolSet;

/**
 * The tools of a configuration: reading it, answering a question, explaining why something is not available, the
 * what-if, the two that move the visitor's page, add_to_cart and the product's own information sources.
 *
 * The definitions are part of what the provider's prompt cache holds: order and every character as they were.
 * ToolDefinitions says which of them a surface gets.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\ToolSet\ConfiguratorToolDefinitions` in
 * `<customization>/src/Assistant/Advisor/ToolSet/`.
 */
class ConfiguratorToolDefinitions
{
    /**
     * @return list<array<string, mixed>> get_configuration, set_selection, explain_question, preview_selection
     */
    public function getBasicTools(): array
    {
        return [

            [
                'name'        => 'get_configuration',
                'description' => 'The current state of the visitor\'s configuration: every question with its current selection, which questions apply, what is still open, and the running total price. Each selection carries its `sku` (the option code the shop uses on order lines), and `configurationSku` joins them in catalog order - THAT is the answer when the visitor asks for the configuration code, part number or spec-sheet code for what they configured so far. Call this before advising when you are unsure of the current state. Pass include_image:true only when the visitor asks for a picture or a link to the picture of what they configured: the answer then carries `image` {url, alt}, the rendered configuration as an address you can give them (`imageNote` when the product has no such picture).',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'include_image' => ['type' => 'boolean', 'description' => 'Also return the address of the rendered picture of this configuration.'],
                ]],
            ],

            [
                'name'        => 'set_selection',
                'description' => 'Select an answer (or enter a value) for one question of the configuration. For choice questions pass the answer id as the selection. When a question in the catalog carries a selectionFormat or selectionSchema, send the selection in EXACTLY that format - for a selectionSchema of type object, the selection is the JSON serialization of an object valid against the schema; never guess another shape. Pass an empty selection to clear. If the result says needsConfirmation, tell the visitor what would be undone and only repeat the call with confirmed=true after they agree.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'question_id' => ['type' => 'integer', 'description' => 'The question to answer.'],
                        'selection'   => ['type' => 'string', 'description' => 'Answer id for choice questions, the value itself for text/number questions, empty string to clear. If the question declares a selectionFormat in the catalog, follow it exactly.'],
                        'confirmed'   => ['type' => 'boolean', 'description' => 'Repeat with true after the visitor agreed to a needsConfirmation response.'],
                        'size_checked' => ['type' => 'boolean', 'description' => 'True only when the result said sizeCheck and the visitor asked for this very answer although it is not the nearest to the size they named, or the size they named was for another dimension.'],
                        'wanted_for_itself' => ['type' => 'boolean', 'description' => 'True only when the visitor named THIS answer, or the answer\'s own description names the use the visitor stated - not to meet another answer\'s rule, and not for a need you infer. Needed when the result said notNeeded: the answer costs extra and the rule it would meet is met already.'],
                    ],
                    'required'   => ['question_id', 'selection'],
                ],
            ],

            [
                'name'        => 'explain_question',
                'description' => 'Why a question or its answers are currently unavailable, and what selections would unlock them. Use when the visitor wants something that does not apply.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'question_id' => ['type' => 'integer'],
                    ],
                    'required'   => ['question_id'],
                ],
            ],

            // A what-if commits nothing, so it is not behind the drive permission (it used to sit in that
            // block by accident, and a shop that switched page-driving off lost every hypothetical with
            // it). It is also how the model turns the catalog's `pricing` block into a quotable figure.
            [
                'name'        => 'preview_selection',
                'description' => 'Answer a WHAT-IF without touching the configuration: what would happen if these questions had those answers - ONE change, or SEVERAL TOGETHER. Returns whether it would be accepted, which questions would appear or disappear, which answers would become selectable or unavailable, what would be cleared or replaced, and the price before and after, computed by the store itself with all the changes applied at once (rules, calculations and price-table rounding included). USE THIS - never set_selection - whenever the visitor is asking rather than instructing ("if I took the wooden frame, which glazing could I still have?", "what would that cost?", "what happens if I change X?"). When they ask about a combination ("with the motor and 5 m width"), put EVERY change in ONE call via `changes` and quote its price.after - never add up the figures of separate previews, they do not combine. An answer listed as becoming selectable is NOT selected by the change. Nothing is committed, so you may call it freely; only act when they actually ask you to.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'question_id' => ['type' => 'integer', 'description' => 'One change: the question to try an answer on. Leave out when you send `changes`.'],
                        'selection'   => ['type' => 'string', 'description' => 'One change: the answer id (choice questions) or the value, exactly as set_selection would take it. When the question carries a selectionFormat or selectionSchema in the catalog, send the selection in EXACTLY that format — the what-if simulates the same validation the commit runs.'],
                        'changes'     => [
                            'type'        => 'array',
                            'description' => 'Several changes previewed TOGETHER, as one hypothetical configuration. Each is a question_id and a selection in the same form as above; an empty selection clears that question.',
                            'items'       => [
                                'type'       => 'object',
                                'properties' => [
                                    'question_id' => ['type' => 'integer'],
                                    'selection'   => ['type' => 'string'],
                                ],
                                'required'   => ['question_id', 'selection'],
                            ],
                            'minItems'    => 1,
                        ],
                    ],
                ],
            ],

        ];
    }

    /**
     * @return list<array<string, mixed>> show_page and scroll_to_question: for a store that lets the assistant
     *                                    drive the page
     */
    public function getPageTools(): array
    {
        return [
        [
            'name'        => 'show_page',
            'description' => 'Switch the visitor\'s configurator to another page of this product - use it when the visitor asks to see a page ("show me the last page", "back to the start") or when your advice concerns questions there. The page switches right after your reply arrives, so phrase the reply accordingly.',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'page_id' => ['type' => 'integer', 'description' => 'The configurator page to show (page ids are in the product digest).'],
                    'reason'  => ['type' => 'string', 'description' => 'One short sentence: why you are taking the visitor to this page right now. Journaled for the shop team; the visitor never sees it.'],
                ],
                'required'   => ['page_id', 'reason'],
            ],
        ],

        [
            'name'        => 'scroll_to_question',
            'description' => 'Scroll the visitor\'s page to one question - use it when the visitor asks where something is, or to point at the question your advice concerns. Switches to the question\'s page first when needed. Happens right after your reply arrives.',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'question_id' => ['type' => 'integer', 'description' => 'The question to bring into view.'],
                    'reason'      => ['type' => 'string', 'description' => 'One short sentence: why you are pointing at this question right now. Journaled for the shop team; the visitor never sees it.'],
                ],
                'required'   => ['question_id', 'reason'],
            ],
        ],

        ];
    }

    /**
     * @return array<string, mixed> add_to_cart
     */
    public function getAddToCart(): array
    {
        return [
            'name'        => 'add_to_cart',
            'description' => 'Add the finished configuration to the cart. Only after the visitor clearly asked for it, and only when no required questions are open (the tool refuses otherwise).',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'reason' => ['type' => 'string', 'description' => 'One short sentence: what the visitor said or did that makes this the moment to add to the cart. Journaled for the shop team; the visitor never sees it.'],
                ],
                'required'   => ['reason'],
            ],
        ];
    }

    /**
     * ONE tool with a `source` enum rather than a tool per source: the tool list is part of the cached prompt
     * prefix, so its shape wants to be stable and small.
     *
     * @param array<array-key, array{id: string, title: string, description: string, query: string}> $fetchable
     *        The product's sources that are read on request, by id; at least one
     * @return array<string, mixed> get_product_information
     */
    public function getProductInformation(array $fetchable): array
    {
        $lines = [];

        foreach ($fetchable as $source) {
            $line = '- `'.$source['id'].'` ('.$source['title'].'): '.$source['description'];
            if ($source['query'] !== '') {
                $line .= ' Pass `query` to narrow it: '.$source['query'];
            }
            $lines[] = $line;
        }

        return [
            'name'        => 'get_product_information',
            'description' => 'Read one of this product\'s additional information sources - material the store keeps '
                .'about the product that is NOT in the catalog above. Use it whenever the visitor asks about '
                ."something a source below covers, and prefer it over answering from general knowledge.\n\n"
                .'Sources for this product:'."\n".implode("\n", $lines),
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'source' => [
                        'type'        => 'string',
                        'enum'        => array_keys($fetchable),
                        'description' => 'Which source to read.',
                    ],
                    'query'  => [
                        'type'        => 'string',
                        'description' => 'Optional. What to look for inside the source, when it says it accepts one.',
                    ],
                ],
                'required'   => ['source'],
            ],
        ];
    }
}
