<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewBlockpricing extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var KStorage $params Joomla module parameters
	 */
	public $params;

	/**
	 * @var string $cssClass Either 'pricing-regular' or 'pricing-recurring'
	 */
	public $cssClass;

	/**
	 * @var bool If the user can see pricing: the customer group may see prices and they are not given in a quote
	 *      (ConfigboxConfiguratorApiHelper::canSeePricing()).
	 */
	public $canSeePricing;

	/**
	 * @var bool Whether "Prices on request" stands where the total would be
	 *      (ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote()).
	 */
	public $showPricesOnRequest = false;

	/**
	 * @var array $pricing Big array with all prices, quantity, tax, delivery, payment
	 * @see ConfigboxModelCartposition::getPricing()
	 */
	public $pricing;

	/**
	 * @var int $productId
	 */
	public $productId;

	/**
	 * @var int $pageId Page ID the visitor is currently on
	 */
	public $pageId;

	/**
	 * @var bool $showPages Indicates if individual pages should be displayed
	 */
	public $showPages;

	/**
	 * @var bool Indicates if individual questions should be displayed
	 */
	public $showQuestions;

	/**
	 * @var bool $showPrices Indicates if pricing should be displayed
	 */
	public $showPrices;

	/**
	 * @var bool $showQuestionPrices Indicates if individual question prices should be displayed
	 */
	public $showQuestionPrices;

	/**
	 * @var bool $showTaxes Indicates if tax summary should be displayed
	 */
	public $showTaxes;

	/**
	 * @var bool $showDelivery Indicates if delivery method infos should be displayed
	 */
	public $showDelivery;

	/**
	 * @var bool $showPayment Indicates if payment method infos should be displayed
	 */
	public $showPayment;

	/**
	 * @var bool $showCartButton Indicates if add-to-cart button should be displayed
	 */
	public $showCartButton;

	/**
	 * @var bool $showNetInB2c Indicates if net total should be displayed when in B2C mode
	 */
	public $showNetInB2c;

	/**
	 * @var int $expandPages If pages should be expanded initially 0 for no, 1 for yes, 2 for only the current one.
	 */
	public $expandPages;

	/**
	 * @var bool $isRegular Indicates if the template deals with regular pricing (otherwise recurrig pricing)
	 */
	public $isRegular;

	/**
	 * @var string $mode Either 'b2b' or 'b2c', depending on customer group setting
	 */
	public $mode;

	/**
	 * @var string $labelKey Either 'priceLabel' or 'priceRecurringLabel'
	 */
	public $labelKey;

	/**
	 * @var string $productPriceKey Either 'productPrice' or 'productPriceRecurring'
	 */
	public $productPriceKey;

	/**
	 * @var string $priceKey Either 'price' or 'priceRecurring'
	 */
	public $priceKey;

	/**
	 * @var string $pricePerItemGrossKey Either 'pricePerItemGross' or 'pricePerItemRecurringGross'
	 */
	public $pricePerItemGrossKey;

	/**
	 * @var string $pricePerItemNetKey Either 'pricePerItemNet' or 'pricePerItemRecurringNet'
	 */
	public $pricePerItemNetKey;

	/**
	 * @var string $totalGrossKey Either 'priceGross' or 'priceRecurringGross'
	 */
	public $totalGrossKey;

	/**
	 * @var string $totalNetKey Either 'priceNet' or 'priceRecurringNet'
	 */
	public $totalNetKey;

	/**
	 * @var string $addToCartLinkClasses CSS classes for the add-to-cart button
	 */
	public $addToCartLinkClasses;

	/** @var bool Somebody of a sales partner: the configuration can go into a quote (ConfigboxCommerce2Partner::getConfiguratorFinishOptions) */
	public $showAddToQuote = false;

	/** @var bool A visitor who is not signed in: "Add to a quote" asks them to sign in first (configbox/loginModal) */
	public $quoteNeedsLogin = false;
	/** @var bool The configuration can go into the cart - not for a sales partner that may not place orders */
	public $showAddToCart = true;

	/**
	 * @var string $addToCartLink URL for adding the product to the cart
	 */
	public $addToCartLink;
    public string $pricePerItemTaxKey;
    public string $totalTaxKey;
    public string $taxRateKey;
    public string $totalKey;

    /**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'configbox-block';
		$classes[] = 'block-pricing';
		return $classes;
	}

	function display() {

		if (empty($this->params)) {
			$this->params = new KStorage();
		}

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		
		$positionId = $positionModel->getId();

		if (!$positionId) {
			return;
		}

		$position = $positionModel->getPosition($positionId);

		$this->pricing = $positionModel->getPricing();

		if (!$this->pricing) {
			return;
		}

		// The template prints each question's outputValue as it is, and a text answer is what the
		// visitor typed: make it HTML-safe here (escaped unless the type declares HTML output), so a
		// template override is safe too. The pricing array is this view's own copy.
		if (!empty($this->pricing['tree']['pages'])) {
			foreach ($this->pricing['tree']['pages'] as $pageId => $page) {
				foreach ($page['questions'] as $questionId => $question) {
					$type = ConfigboxQuestion::questionExists($questionId) ? ConfigboxQuestion::getQuestion($questionId)->getType() : '';
					$this->pricing['tree']['pages'][$pageId]['questions'][$questionId]['outputValue'] = ConfigboxQuestion::getOutputValueHtml($type, $question['outputValue']);
				}
			}
		}

		$productModel = KenedoModel::getModel('ConfigboxModelProduct');
		$product = $productModel->getProduct($position->prod_id);

		if ($this->pageId === NULL) {
			$this->pageId = $product->firstPageId;
		}

		// Net or gross by the one rule (customer group's B2B/B2C mode, and the store's gross-to-B2B switch)
		$this->mode = (ConfigboxPrices::showNetPrices()) ? 'b2b':'b2c';
		$this->canSeePricing = ConfigboxConfiguratorApiHelper::canSeePricing();
		$this->showPricesOnRequest = ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote();
		$this->showDelivery = (CbSettings::getInstance()->get('disable_delivery') == false && $product->pm_show_delivery_options);
		$this->showPayment = $product->pm_show_payment_options;
		$this->showNetInB2c = $product->pm_show_net_in_b2c;

		$this->productId = $product->id;

		$this->addToCartLink = '';
		$this->addToCartLinkClasses = 'trigger-add-to-cart';

		// Somebody of a sales partner puts the configuration in a quote - and in the cart only where
		// the company may place orders.
		$finishOptions = ConfigboxCommerce2Partner::getConfiguratorFinishOptions();
		$this->showAddToQuote = $finishOptions['quote'];
		$this->showAddToCart = $finishOptions['cart'];
		$this->quoteNeedsLogin = !empty($finishOptions['quoteNeedsLogin']);

		if ($product->pm_regular_show_overview) {

			$this->showPrices = $product->pm_regular_show_prices;
			$this->showPages = $product->pm_regular_show_categories;
			$this->showQuestions = $product->pm_regular_show_questions;
			$this->showQuestionPrices = $product->pm_regular_show_questionprices;
			$this->expandPages = $product->pm_regular_expand_categories;
			$this->showTaxes = $product->pm_regular_show_taxes;
			$this->showCartButton = $product->pm_regular_show_cart_button;
			$this->cssClass = 'pricing-regular';
			$this->priceKey = 'price';
			$this->productPriceKey = 'productPrice';
			$this->labelKey = 'priceLabel';
			$this->totalKey = 'price';

			$this->pricePerItemNetKey = 'pricePerItemNet';
			$this->pricePerItemTaxKey = 'pricePerItemTax';
			$this->pricePerItemGrossKey = 'pricePerItemGross';

			$this->taxRateKey = 'taxRate';

			$this->totalNetKey = 'priceNet';
			$this->totalTaxKey = 'priceTax';
			$this->totalGrossKey = 'priceGross';

			$this->isRegular = true;

			if (KenedoPlatform::getName() == 'magento2') {
            	$this->showCartButton = false;
            }
            $regularTree = $this->getViewOutput();
			
		}
		else {
			$regularTree = '';
		}
		
		if ($product->use_recurring_pricing && $product->pm_recurring_show_overview) {

			$this->showPrices = $product->pm_recurring_show_prices;
			$this->showPages = $product->pm_recurring_show_categories;
			$this->showQuestions = $product->pm_recurring_show_questions;
			$this->showQuestionPrices = $product->pm_recurring_show_questionprices;
			$this->expandPages = $product->pm_recurring_expand_categories;
			$this->showTaxes = $product->pm_recurring_show_taxes;
			$this->showCartButton = $product->pm_recurring_show_cart_button;

			$this->cssClass = 'price-recurring';
			$this->priceKey = 'priceRecurring';
			$this->productPriceKey = 'productPriceRecurring';
			$this->labelKey = 'priceRecurringLabel';
			$this->totalKey = 'priceRecurring';

			$this->pricePerItemNetKey = 'pricePerItemRecurringNet';
			$this->pricePerItemTaxKey = 'pricePerItemRecurringTax';
			$this->pricePerItemGrossKey = 'pricePerItemRecurringGross';

			$this->taxRateKey = 'taxRateRecurring';
			$this->totalNetKey = 'priceRecurringNet';
			$this->totalTaxKey = 'priceRecurringTax';
			$this->totalGrossKey = 'priceRecurringGross';

			$this->isRegular = false;


            if (KenedoPlatform::getName() == 'magento2') {
				$this->showCartButton = false;
            }

			$recurringTree = $this->getViewOutput();
		
		}
		else {
			$recurringTree = '';
		}

		$this->priceKey = (ConfigboxPrices::showNetPrices()) ? 'priceNet' : 'priceGross';

		?>
		<div <?php echo $this->getViewAttributes();?>>


			<?php
			if ($product->pm_show_regular_first) {
				echo $regularTree."\n".$recurringTree;
			}
			else {
				echo $recurringTree."\n".$regularTree;
			}
			$this->renderView('footer');

			?>
		</div>
		<?php
		
	}

	/**
	 * Sets the page ID that should be expanded initially
	 * @param int $pageId
	 * @return ConfigboxViewBlockpricing
	 */
	function setPageId($pageId) {
		$this->pageId = $pageId;
		return $this;
	}

}
