<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Panel;

use ConfigboxBuilderSession;
use Exception;
use KenedoModel;
use KenedoView;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorAvailability;
use Rovexo\CbxCore\Catalog\Translation\Preview\PreviewSession;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The advisor's panel for a page, once per page - what the storefront's controllers add after the page's view,
 * and what a platform that renders the views without them (WordPress shortcodes, Magento blocks) calls in their
 * place.
 *
 * The panel itself is the view `ConfigboxViewChatadvisor` (the administrator's builder: `ConfigboxViewBuilder`):
 * this class only chooses the view and hands it what the page knows. A store changes the panel through the
 * view's templates, and this choice with `CbxCustom\Assistant\Advisor\Panel\AdvisorPanel`.
 */
class AdvisorPanel
{
    /** Whether this page has its panel already */
    protected bool $rendered = false;

    public function __construct(protected AdvisorAvailability $availability)
    {
    }

    /**
     * Kinds and what each needs:
     *   'productlist'   the product finder (its own switch)
     *   'product'       the product finder, told the product - $view: ConfigboxViewProduct after display()
     *   'configurator'  the configuring assistant (also 'configuratorpage')
     *   'cart'          the advisor on the cart, bound to the cart's lines (getBinding()) -
     *                   $view: ConfigboxViewCart after display(); only where its showAdvisor says so
     *   'checkout'      the Commerce checkout - $view: ConfigboxViewCommerce2Checkout after display()
     *   'quoterequest'  the quote request - $view: ConfigboxViewCommerce2Exit after display()
     *
     * Render the page's view first, then add this after it. The panel brings its own assets.
     *
     * @param object|null $view The page's view, where the kind needs it
     * @return string HTML; '' where the page gets no panel: the surface's switch is off, the product is not
     *                published, the cart is empty, or the page has its panel already
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getPanelHtml')]
    public function getHtml(string $kind, ?object $view = null): string
    {
        if ($this->rendered) {
            return '';
        }

        // The administrator who checks a translation gets its texts
        if ($this->isTranslationPreview()) {
            $this->rendered = true;

            return $this->render('ConfigboxViewTranslationpreview', [['setKind', $kind]]);
        }

        // The administrator building here gets the builder, on every page that could have the visitors' panel
        if ($this->builderIsActive()) {
            $this->rendered = true;

            return $this->render('ConfigboxViewBuilder', [['setKind', $kind]]);
        }

        switch ($kind) {
            case 'productlist':
                if (!$this->availability->isAvailable('productlist')) {
                    return '';
                }

                $setters = [['setSurface', 'productlist']];

                break;

            case 'product':
                // There is no configuration on a product page, so it is the product finder's, by its switch
                $product = ($view !== null) ? ($view->product ?? null) : null;

                if (!\is_object($product) || ($product->published ?? null) != '1' || !$this->availability->isAvailable('productlist')) {
                    return '';
                }

                $setters = [
                    ['setSurface', 'productlist'],
                    ['setPageContext', 'The visitor is on the product page of "' . TraceValues::text($product->title ?? null) . '" (productId ' . TraceValues::int($product->id ?? null) . ').'],
                ];

                break;

            case 'configurator':
            case 'configuratorpage':
                if (!$this->availability->isAvailable()) {
                    return '';
                }

                $setters = [['setSurface', 'configurator']];

                break;

            case 'cart':
                // The cart gives the binding: there is no configurator view to read it from. No binding means an
                // empty cart, and the view decides (ConfigboxViewCart::$showAdvisor).
                if ($view === null || empty($view->showAdvisor)) {
                    return '';
                }

                $binding = $this->getBinding();
                $setters = [
                    ['setSurface', 'cart'],
                    ['setCartPositionId', $binding['cartPositionId']],
                    ['setProductId', $binding['productId']],
                    ['setCartLines', $binding['lines']],
                ];

                break;

            case 'checkout':
            case 'quoterequest':
                // Not on an empty cart, nor where the page only says why nothing is open to this person
                if ($view === null || empty($view->hasItems) || !empty($view->blockedMessage) || !$this->availability->isAvailable($kind)) {
                    return '';
                }

                $setters = [
                    ['setSurface', $kind],
                    ['setCartId', $view->cartId ?? null],
                    ['setQuoteId', $view->quoteId ?? 0],
                    ['setWay', $view->way ?? ''],
                ];

                break;

            default:
                return '';
        }

        $this->rendered = true;

        return $this->render('ConfigboxViewChatadvisor', $setters);
    }

    /**
     * What the panel on the cart is bound to: the cart's first line and its product, and every line with its
     * product.
     *
     * @return array{cartPositionId: int, productId: int, lines: array<int, int>} Zeros and no lines for an empty
     *                                                                            cart, or one that cannot be read
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getPanelBinding')]
    public function getBinding(): array
    {
        $empty = ['cartPositionId' => 0, 'productId' => 0, 'lines' => []];

        $cartModel = $this->getCartModel();
        $cartId = ($cartModel !== null && \method_exists($cartModel, 'getSessionCartId')) ? $cartModel->getSessionCartId() : null;

        if ($cartModel === null || !$cartId) {
            return $empty;
        }

        try {
            $details = \method_exists($cartModel, 'getCartDetails') ? $cartModel->getCartDetails($cartId) : null;
        } catch (Exception $e) {
            KLog::logException($e);

            return $empty;
        }

        if (!\is_object($details) || empty($details->positions)) {
            return $empty;
        }

        $lines = [];
        $firstPositionId = 0;

        foreach (TraceValues::items($details->positions) as $position) {
            $id = TraceValues::int(\is_object($position) ? ($position->id ?? null) : null);
            $lines[$id] = TraceValues::int(\is_object($position) ? ($position->prod_id ?? null) : null);

            if (!$firstPositionId) {
                $firstPositionId = $id;
            }
        }

        return [
            'cartPositionId' => $firstPositionId,
            'productId' => $lines[$firstPositionId] ?? 0,
            'lines' => $lines,
        ];
    }

    /**
     * @return bool Whether an administrator checks a translation of the shop in this session
     */
    protected function isTranslationPreview(): bool
    {
        return Cbx::get(PreviewSession::class)->isOpen();
    }

    /**
     * @return bool Whether an administrator is building on the storefront in this session
     */
    protected function builderIsActive(): bool
    {
        return ConfigboxBuilderSession::isActive() == true;
    }

    /**
     * @return object|null The model of the carts
     */
    protected function getCartModel(): ?object
    {
        $cartModel = KenedoModel::getModel('ConfigboxModelCart');

        return \is_object($cartModel) ? $cartModel : null;
    }

    /**
     * @param string                                  $viewClass The view that is the panel
     * @param list<array{0: string, 1: mixed}>        $setters   What the view is handed, in this order
     * @return string The view's HTML
     */
    protected function render(string $viewClass, array $setters): string
    {
        $panel = KenedoView::getView($viewClass);

        foreach ($setters as [$setter, $value]) {
            $call = [$panel, $setter];

            if (\is_callable($call)) {
                $panel = $call($value);
            }
        }

        $output = [$panel, 'getViewOutput'];

        return \is_callable($output) ? TraceValues::text($output()) : '';
    }
}
