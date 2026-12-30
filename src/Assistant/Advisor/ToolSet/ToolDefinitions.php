<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\ToolSet;

use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationSources;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;
use Rovexo\CbxCore\Assistant\Advisor\Tools\CartAccess;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The tools the model is offered on a surface of the advisor: which of the built-in ones the surface, the store's
 * settings and the cart's state allow, then the tools every surface holds, then the store's own.
 *
 * A tool the model can see is a tool it will eventually offer: what a surface or a setting does not allow is
 * left out of the list rather than refused in the middle of a conversation. THE ORDER OF THE LIST IS PART OF THE
 * CACHED PROMPT: the tools come in the order the old method listed them, and each family's definitions are in a
 * class of their own (FinderToolDefinitions, ConfiguratorToolDefinitions, CartToolDefinitions,
 * SharedToolDefinitions), character for character.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\ToolSet\ToolDefinitions` in
 * `<customization>/src/Assistant/Advisor/ToolSet/` (to withhold or reorder tools), or one of the families' classes
 * (to reword a tool); tools of its own it registers with the event `onConfigboxGetCustomTools`.
 */
class ToolDefinitions
{
    public function __construct(
        protected FinderToolDefinitions $finderTools,
        protected ConfiguratorToolDefinitions $configuratorTools,
        protected CartToolDefinitions $cartTools,
        protected SharedToolDefinitions $sharedTools,
        protected StoreToolDefinitions $storeTools,
        protected InformationSources $sources,
        protected AdvisorSettings $settings,
        protected CartAccess $cartAccess
    ) {
    }

    /**
     * @param string $surface        configurator, cart, productlist, checkout or quoterequest; any other reads as
     *                               the configurator
     * @param int    $cartPositionId The cart line the panel is grounded in; 0 on the product finder
     * @param int    $productId      The product of the configuration, for its information sources
     * @return array<array-key, mixed> The tool definitions as the provider takes them: name, description, input_schema
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getToolDefinitions')]
    public function get(string $surface = 'configurator', int $cartPositionId = 0, int $productId = 0): array
    {
        $settings = $this->settings->get();

        // THE PRODUCT FINDER'S OWN TOOL SET, returned whole rather than filtered out of the configurator's. Not
        // one of the configurator tools applies here: there is no configuration to read, no question to explain,
        // no position to add to the cart. Building up from nothing is also how the set stays honest - a tool is
        // here because this surface can do it, not because it survived a blocklist somebody forgot to update.
        if ($surface === 'productlist') {
            $tools = $this->finderTools->get($settings);

            // Shared with the other surfaces, and for the same reasons
            $tools = \array_merge($tools, $this->sharedTools->get());

            // And whatever the SITE plugged in for this surface.
            return $this->storeTools->append($tools, $surface, $cartPositionId, $productId);
        }

        $tools = $this->configuratorTools->getBasicTools();

        if ($settings['mayDrivePage']) {
            $tools = \array_merge($tools, $this->configuratorTools->getPageTools());
        }

        // On the cart the configuration is finished. Anything that would change it, or drive a configurator page
        // that is no longer on screen, is taken away rather than left to be refused mid-conversation.
        if ($surface === 'cart') {
            $tools = $this->cartTools->apply($tools, $settings, $cartPositionId);
        }

        if ($surface !== 'cart' && $settings['mayAddToCart'] && $this->cartAccess->isOpen($productId)) {
            $tools[] = $this->configuratorTools->getAddToCart();
        }

        $tools = \array_merge($tools, $this->sharedTools->get());

        // THE PLUGGABLE HALF. Only offered when the site declared a fetchable source for this product, because a
        // tool the model cannot use is a tool it will try anyway, and an enum with nothing in it is not a valid
        // schema.
        $fetchable = [];

        foreach ($this->sources->getOfProduct($productId) as $source) {
            if ($source['mode'] === 'fetch') {
                $fetchable[$source['id']] = $source;
            }
        }

        if (\count($fetchable)) {
            $tools[] = $this->configuratorTools->getProductInformation($fetchable);
        }

        // And whatever the SITE plugged in for this surface.
        return $this->storeTools->append($tools, $surface, $cartPositionId, $productId);
    }
}
