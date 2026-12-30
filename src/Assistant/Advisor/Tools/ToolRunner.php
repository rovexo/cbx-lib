<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use stdClass;

/**
 * Runs one tool the model called: the built-in tools by their names, then a store's own, else a refusal.
 *
 * Each tool takes the model's input, the configuration and the product in hand, the turn's collector (which it
 * writes to) and the surface, and gives the result the model reads. A store replaces the handler class of a
 * family (`CbxCustom\Assistant\Advisor\Tools\TeamTools` ...) to change a built-in tool, or this class to change
 * the list.
 */
class ToolRunner
{
    /** @var array<string, array{0: string, 1: string}> Tool name => the family that handles it and its method */
    protected const BUILT_IN = [
        'find_products' => ['finder', 'findProducts'],
        'get_product_details' => ['finder', 'getProductDetails'],
        'get_product_information' => ['finder', 'getProductInformation'],
        'get_catalog_information' => ['finder', 'getCatalogInformation'],
        'open_configurator' => ['finder', 'openConfigurator'],
        'add_product_to_cart' => ['finder', 'addProductToCart'],
        'get_configuration' => ['selection', 'getConfiguration'],
        'set_selection' => ['selection', 'setSelection'],
        'explain_question' => ['selection', 'explainQuestion'],
        'preview_selection' => ['previews', 'previewSelection'],
        'show_page' => ['page', 'showPage'],
        'scroll_to_question' => ['page', 'scrollToQuestion'],
        'add_to_cart' => ['cartEntry', 'addToCart'],
        'open_checkout' => ['page', 'openCheckout'],
        'list_cart_lines' => ['cartLine', 'listCartLines'],
        'ask_which_cart_line' => ['cartLine', 'askWhichCartLine'],
        'set_cart_quantity' => ['cartLine', 'setCartQuantity'],
        'remove_cart_line' => ['cartLine', 'removeCartLine'],
        'copy_cart_line' => ['cartLine', 'copyCartLine'],
        'edit_configuration' => ['cartLine', 'editConfiguration'],
        'find_dealers' => ['dealer', 'findDealers'],
        'get_dealer' => ['dealer', 'getDealer'],
        'contact_dealer' => ['dealer', 'contactDealer'],
        'suggest_replies' => ['team', 'suggestReplies'],
        'add_wishlist_item' => ['team', 'addWishlistItem'],
    ];

    public function __construct(
        protected FinderTools $finderTools,
        protected SelectionTools $selectionTools,
        protected SelectionPreviews $selectionPreviews,
        protected PageTools $pageTools,
        protected CartEntryTools $cartEntryTools,
        protected CartLineTools $cartLineTools,
        protected DealerTools $dealerTools,
        protected TeamTools $teamTools,
        protected StoreTools $storeTools
    ) {
    }

    /**
     * @param string                  $name           The tool's name, as the model called it
     * @param array<array-key, mixed> $input          The tool's input, as the model sent it
     * @param int                     $cartPositionId The configuration in hand; 0 where there is none
     * @param int                     $productId      The product in hand; 0 where there is none
     * @param stdClass|null           $turn           The turn's collector; null for a read outside a conversation
     * @param string                  $surface        configurator, cart, productlist, or a checkout page's
     * @return array<array-key, mixed> The tool's result
     * @throws Exception For a name that is no tool, and what a tool throws
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::executeTool')]
    public function run(string $name, array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface = 'configurator'): array
    {
        $tool = self::BUILT_IN[$name] ?? null;

        if ($tool !== null) {
            return match ($tool[0]) {
                'finder' => $this->finderTools->{$tool[1]}($input, $cartPositionId, $productId, $turn, $surface),
                'selection' => $this->selectionTools->{$tool[1]}($input, $cartPositionId, $productId, $turn, $surface),
                'previews' => $this->selectionPreviews->{$tool[1]}($input, $cartPositionId, $productId, $turn, $surface),
                'page' => $this->pageTools->{$tool[1]}($input, $cartPositionId, $productId, $turn, $surface),
                'cartEntry' => $this->cartEntryTools->{$tool[1]}($input, $cartPositionId, $productId, $turn, $surface),
                'cartLine' => $this->cartLineTools->{$tool[1]}($input, $cartPositionId, $productId, $turn, $surface),
                'dealer' => $this->dealerTools->{$tool[1]}($input, $cartPositionId, $productId, $turn, $surface),
                default => $this->teamTools->{$tool[1]}($input, $cartPositionId, $productId, $turn, $surface),
            };
        }

        // A store's own tool: after every tool this component ships has had its turn, so that a store's
        // tool cannot take a built-in tool's name
        if ($this->storeTools->isStoreTool($name)) {
            return $this->storeTools->run($name, $input, $cartPositionId, $productId, $turn, $surface);
        }

        throw new Exception('Unknown tool "' . $name . '".');
    }
}
