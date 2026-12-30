<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use Rovexo\CbxCore\Assistant\Advisor\Finder\CatalogIndex;
use Rovexo\CbxCore\Assistant\Advisor\Finder\ProductDetails;
use Rovexo\CbxCore\Assistant\Advisor\Finder\ProductSearch;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationReader;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationSources;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorAvailability;
use stdClass;

/**
 * The tools of the product finder: they read the catalog, read what the store knows about a product, and hand
 * the visitor over.
 *
 * None of these touch a configuration, because there is not one yet. Every one of them takes a product id FROM
 * THE MODEL, so every one of them checks it against the catalog index before doing anything. The index is
 * already filtered to what this visitor may be offered, so that single check is also the access check: a
 * product the visitor may not see is not in the index, and the tool answers that it does not exist rather than
 * describing it or linking to it.
 */
class FinderTools
{
    public function __construct(
        protected CatalogIndex $index,
        protected ProductSearch $search,
        protected ProductDetails $details,
        protected InformationSources $sources,
        protected InformationReader $reader,
        protected AdvisorAvailability $availability
    ) {
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function findProducts(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $query = isset($input['query']) ? \trim(Loose::text($input['query'])) : '';
        $limit = isset($input['limit']) ? Loose::int($input['limit']) : 20;
        $limit = \max(1, \min(50, $limit));

        if ($query === '') {
            return ['error' => 'Pass something to search for.'];
        }

        $matches = $this->search->find($query, $limit);

        if (!\count($matches)) {
            return [
                'ok' => true,
                'matches' => [],
                'note' => 'Nothing in the catalog matches that. Do not invent a product that would fit - say what the '
                    . 'range does have, and file a wishlist item for the demand.',
            ];
        }

        return ['ok' => true, 'matches' => $matches];
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function getProductDetails(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $wantedId = isset($input['product_id']) ? Loose::int($input['product_id']) : 0;
        $index = $this->index->get();

        if (!isset($index[$wantedId])) {
            return ['error' => 'There is no product ' . $wantedId . ' in this store\'s catalog. Use find_products, or '
                . 'take the ids from your briefing.'];
        }

        // The products this turn talks about - the reply is checked against their rules. A read
        // without a conversation (the test automation passes no turn) has none to note.
        if ($turn !== null) {
            Collector::put($turn, 'productsDiscussed', $wantedId, $wantedId);
        }

        return $this->details->build($wantedId);
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function getProductInformation(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        // The configurator surface's version of this tool acts on the product being
        // configured and takes no id; here the id is required and validated. Same tool name
        // on purpose - it is the same job, and the model should not have to learn two names
        // for "read what the store knows about this product".
        $infoProductId = ($surface === 'productlist')
            ? (isset($input['product_id']) ? Loose::int($input['product_id']) : 0)
            : $productId;

        if ($surface === 'productlist') {
            $index = $this->index->get();
            if (!isset($index[$infoProductId])) {
                return ['error' => 'There is no product ' . $infoProductId . ' in this store\'s catalog.'];
            }
        }

        $detail = (isset($input['detail']) && Loose::text($input['detail']) === 'short') ? 'short' : 'full';

        if ($detail === 'short') {
            $sources = $this->sources->getOfProduct($infoProductId);
            $sourceId = isset($input['source']) ? Loose::text($input['source']) : '';

            if (!isset($sources[$sourceId])) {
                return ['error' => 'There is no information source "' . $sourceId . '" for product ' . $infoProductId
                    . '. The ones it has are: ' . (\count($sources) ? \implode(', ', \array_keys($sources)) : '(none)') . '.'];
            }

            $summary = $this->reader->readSummary(Loose::rows($sources[$sourceId]), $infoProductId);

            if ($summary === '') {
                // Falling back to the full read rather than returning nothing: the model asked
                // for the gist, and "this source has no short form" is not an answer it can use.
                return $this->reader->readForAdvisor($sourceId, isset($input['query']) ? Loose::text($input['query']) : '', $infoProductId, $cartPositionId, $surface);
            }

            return ['ok' => true, 'text' => $summary, 'note' => 'This is the SHORT form. Call again with detail "full" if you need the detail.'];
        }

        // The one reader both surfaces go through - it refuses an inline source (already in
        // the prefix) and bounds what comes back. No runtime API task: this is not a configurator
        // operation but whatever the SITE plugged in, so the result is passed through
        // untouched rather than projected - the source owns its own shape.
        return $this->reader->readForAdvisor(
            isset($input['source']) ? Loose::text($input['source']) : '',
            isset($input['query']) ? Loose::text($input['query']) : '',
            $infoProductId,
            $cartPositionId,
            $surface
        );
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function getCatalogInformation(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $read = $this->reader->readOfCatalog(
            isset($input['source']) ? Loose::text($input['source']) : '',
            isset($input['query']) ? Loose::text($input['query']) : '',
            ['surface' => $surface]
        );

        // THE DOCUMENT IS NOT THE CATALOG. A store's selection guide can describe the
        // manufacturer's whole range, and a model reading it recommended a frame the shop
        // does not sell - twice, with the rule against it sitting in the system prompt. The
        // rule is far away when the text is in front of it; the list of what is actually
        // sold, attached to the text itself, is not.
        $sold = [];
        foreach ($this->index->get() as $entry) {
            $sold[] = Loose::text(Loose::at($entry, 'title'));
        }

        $read['productsSoldInThisShop'] = $sold;
        $read['note'] = 'This document may describe products this shop does NOT sell. The shop sells ONLY the products '
            . 'listed in productsSoldInThisShop (your catalog). Any other product named in the text is not available '
            . 'here - do not recommend it, say it is not sold here, and offer the closest product from the catalog.';

        return $read;
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function openConfigurator(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $openId = isset($input['product_id']) ? Loose::int($input['product_id']) : 0;
        $index = $this->index->get();

        if (!isset($index[$openId])) {
            return ['error' => 'There is no product ' . $openId . ' in this store\'s catalog.'];
        }

        $entry = Loose::rows($index[$openId]);

        if (empty($entry['configuratorUrl'])) {
            return ['error' => 'Product ' . $openId . ' has no configurator page to open. Link the visitor to it '
                . 'instead, or offer another product.'];
        }

        $turn = Collector::need($turn);
        Collector::add($turn, 'uiCommands', ['command' => 'openUrl', 'url' => Loose::text($entry['configuratorUrl'])]);
        Collector::put($turn, 'productsDiscussed', $openId, $openId);
        Collector::add($turn, 'actions', [
            'action' => 'open_configurator',
            'productId' => $openId,
            'accepted' => true,
            'outcome' => 'queued',
            'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
        ]);

        $title = Loose::text($entry['title'] ?? null);

        // A GUEST ON A GATED STORE is not going to see a configurator on the other side - the
        // product page shows a sign-in note where it would be. The system prompt says so too,
        // but this note is read in the moment the handover reply is being written, which is
        // where "the first thing it asks about is the mounting" would otherwise come from.
        if ($this->availability->visitorMustSignIn()) {
            return [
                'ok' => true,
                'note' => 'The page of "' . $title . '" opens right after your reply - but THIS VISITOR IS NOT '
                    . 'SIGNED IN and this store configures for signed-in customers only, so that page shows a sign-in '
                    . 'note (and a way to request an account) where the configurator would be, and this conversation '
                    . 'continues there. Write the reply as that handover: say they will need to sign in on the page '
                    . '(or request an account) and that you pick up right where you left off once they have - and '
                    . 'NOT what the configurator asks first, because they will not see it yet.',
            ];
        }

        return [
            'ok' => true,
            'note' => 'The configurator for "' . $title . '" opens right after your reply. Write the reply '
                . 'as the handover - say what it will ask them first, so they are not dropped into a form cold.',
        ];
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function addProductToCart(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $buyId = isset($input['product_id']) ? Loose::int($input['product_id']) : 0;
        $index = $this->index->get();

        if (!isset($index[$buyId])) {
            return ['error' => 'There is no product ' . $buyId . ' in this store\'s catalog.'];
        }

        $entry = Loose::rows($index[$buyId]);
        $title = Loose::text($entry['title'] ?? null);

        // REFUSED FOR A CONFIGURABLE PRODUCT, not just discouraged in the description. A line
        // added without its options is a line the customer did not want, and this is the one
        // tool on the surface that writes something. The description says the same thing; a
        // model under pressure from an insistent visitor needs the server to mean it.
        if (!empty($entry['configurable'])) {
            return ['error' => '"' . $title . '" is configurable, so it cannot be added straight to '
                . 'the cart - the options the visitor wants would be missing. Use open_configurator and tell them you '
                . 'are taking them there to pick the options.'];
        }

        if (empty($entry['buyable'])) {
            return ['error' => '"' . $title . '" cannot be bought directly in this store.'];
        }

        $turn = Collector::need($turn);
        Collector::add($turn, 'uiCommands', ['command' => 'buyProduct', 'productId' => $buyId]);
        Collector::add($turn, 'actions', [
            'action' => 'add_product_to_cart',
            'productId' => $buyId,
            'accepted' => true,
            'outcome' => 'queued',
            'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
        ]);

        // Queued, NOT done. The add runs as the visitor's own request in their own session
        // when the panel sends it (with the form token), which is what keeps
        // the cart's own guards and tracking in the normal path - so the reply must not claim the line is in the cart.
        return [
            'ok' => true,
            'note' => '"' . $title . '" will be added to the cart right after your reply, and the visitor '
                . 'is taken to the cart. Say that is what is about to happen; do not report it as already done.',
        ];
    }
}
