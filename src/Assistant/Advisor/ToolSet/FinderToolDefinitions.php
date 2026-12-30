<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\ToolSet;

use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationSources;

/**
 * The product finder's own tools: find_products, get_product_details, get_product_information, the store-wide
 * information sources, the handover to a configurator and the straight way into the cart.
 *
 * The finder's set is built up from nothing rather than filtered out of the configurator's: not one of the
 * configurator's tools applies where there is no configuration. The definitions are part of what the provider's
 * prompt cache holds: order and every character as they were.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\ToolSet\FinderToolDefinitions` in
 * `<customization>/src/Assistant/Advisor/ToolSet/`.
 */
class FinderToolDefinitions
{
    public function __construct(protected InformationSources $sources)
    {
    }

    /**
     * @param array<array-key, mixed> $settings The advisor's settings: mayDrivePage, mayAddToCart
     * @return list<array<string, mixed>> The finder's built-in tools, without the shared and the store's own
     */
    public function get(array $settings): array
    {
        $catalogSources = $this->sources->getOfCatalog();

        $tools = [

            [
                'name'        => 'find_products',
                'description' => 'Search the whole catalog, including products not listed in your briefing. Uses the store\'s own search: product names, SKUs, descriptions, the lists a product sits in, what its configurator offers, and whatever else the store indexed. Several words are alternatives - products matching more of them, or matching in the name rather than in an option, come first. Use it when the visitor names something you cannot place ("do you have the Arc range?"), when you want to be sure you are not missing a candidate, and on any store whose briefing says the catalog was capped. Returns the same short entries your briefing holds.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'What to look for - a product name, a SKU, a category, a material or option, or words describing the application. Several words are matched individually, so "outdoor pendant" finds products matching either. Nothing found? Try other words - a synonym, the singular - before concluding the store does not have it.'],
                        'limit' => ['type' => 'integer', 'description' => 'How many to return at most. Defaults to 20.'],
                    ],
                    'required'   => ['query'],
                ],
            ],

            [
                'name'        => 'get_product_details',
                'description' => 'The full reading of ONE product: its complete description, what its configurator asks (the questions and the choices they offer), whether it is configurable, where its configurator is, and which additional information sources the store keeps for it. CALL THIS before answering any specific question about a product - your briefing holds a one-line summary per product and nothing more. Also the right call before recommending something, so the recommendation rests on more than a summary.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'product_id' => ['type' => 'integer', 'description' => 'The product to read, by the id in your briefing or in a find_products result.'],
                    ],
                    'required'   => ['product_id'],
                ],
            ],

        ];

        // THE PLUGGABLE HALF, per product. The source ids differ from product to product, so
        // unlike the configurator surface this cannot be an enum - there is no single product to
        // enumerate for. get_product_details names each product's sources, which is where the
        // model learns what it may ask for; an unknown id comes back as a plain error naming the
        // ones that exist.
        $tools[] = [
            'name'        => 'get_product_information',
            'description' => 'Read one of a product\'s additional information sources - material the store keeps that is not in the catalog or the product description. get_product_details lists the sources a product has, under `informationSources`. Use `detail` to choose how much: "short" is the summary line, "full" is everything the source holds. Prefer this over answering a specific question from general knowledge, and never claim a source says something you have not read.',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'product_id' => ['type' => 'integer', 'description' => 'Which product the source belongs to.'],
                    'source'     => ['type' => 'string', 'description' => 'The source id, exactly as get_product_details gave it.'],
                    'detail'     => ['type' => 'string', 'enum' => ['short', 'full'], 'description' => 'Defaults to "full". Use "short" when you are still comparing several products and only need the gist of each.'],
                    'query'      => ['type' => 'string', 'description' => 'Optional. What to look for inside the source, when it accepts one.'],
                ],
                'required'   => ['product_id', 'source'],
            ],
        ];

        $fetchableCatalog = [];

        foreach ($catalogSources as $source) {
            if ($source['mode'] === 'fetch') {
                $fetchableCatalog[$source['id']] = $source;
            }
        }

        if (count($fetchableCatalog)) {

            $lines = [];

            foreach ($fetchableCatalog as $source) {
                $line = '- `'.$source['id'].'` ('.$source['title'].'): '.$source['description'];
                if ($source['query'] !== '') {
                    $line .= ' Pass `query` to narrow it: '.$source['query'];
                }
                $lines[] = $line;
            }

            $tools[] = [
                'name'        => 'get_catalog_information',
                'description' => "Read one of the store's CATALOG-WIDE information sources - material about the range as a "
                    .'whole rather than one product: selection guides, comparison data, what distinguishes the ranges. '
                    ."Reach for it when the question is which product rather than what one product does.\n\n"
                    .'Sources:'."\n".implode("\n", $lines),
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'source' => ['type' => 'string', 'enum' => array_keys($fetchableCatalog), 'description' => 'Which source to read.'],
                        'query'  => ['type' => 'string', 'description' => 'Optional. What to look for inside it, when it says it accepts one.'],
                    ],
                    'required'   => ['source'],
                ],
            ];

        }

        // THE HANDOVER. Behind the page-driving permission, like the configurator's show_page and
        // scroll_to_question: a store that does not let the assistant move the visitor around
        // does not let it do this either, and then the assistant links instead.
        if ($settings['mayDrivePage']) {
            $tools[] = [
                'name'        => 'open_configurator',
                'description' => 'Take the visitor to a product\'s configurator - this is the handover your whole job builds towards. Call it once the visitor has settled on a product, or asks to see or configure one. The page opens right after your reply arrives, so write the reply as the handover ("Opening the Midi Arc for you - the first thing it asks about is the mounting.").',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'product_id' => ['type' => 'integer', 'description' => 'The product whose configurator to open.'],
                        'reason'     => ['type' => 'string', 'description' => 'One short sentence: what the visitor said that makes this the right product to open now. Journaled for the shop team; the visitor never sees it.'],
                    ],
                    'required'   => ['product_id', 'reason'],
                ],
            ];
        }

        if ($settings['mayAddToCart']) {
            $tools[] = [
                'name'        => 'add_product_to_cart',
                'description' => 'Put a product straight into the cart, skipping its configurator. ONLY for a product your briefing marks `configurable: false`, and ONLY when the visitor asked to buy or add it in so many words. For a configurable product this is the wrong tool however clearly they asked - it would add an unconfigured line and the options they wanted would be missing; use open_configurator and say why. Agreement with your advice ("yes, that sounds right") is not an instruction to add anything.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'product_id' => ['type' => 'integer', 'description' => 'The product to add.'],
                        'reason'     => ['type' => 'string', 'description' => 'One short sentence: what the visitor said that makes this the moment to add it. Journaled for the shop team; the visitor never sees it.'],
                    ],
                    'required'   => ['product_id', 'reason'],
                ],
            ];
        }

        return $tools;
    }
}
