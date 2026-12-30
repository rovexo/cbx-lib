<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxConfiguratorApiHelper;
use ConfigboxPrices;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Models\CartModel as ConfigboxModelCart;
use Rovexo\CbxCore\Sales\Views\BlockCartView as ConfigboxViewBlockcart;

use function implode;
use function trim;

#[LegacyName('ConfigboxViewBlockcart')]
class BlockCartView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'blockcart';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var KStorage Joomla module parameters if applicable
	 */
	public $params;

	/**
	 * @var object Cart data
	 * @see ConfigboxModelCart::getCartDetails
	 */
	public $cartDetails;

	/**
	 * @var string The property name for the cart total in cartDetails. Depends on B2B/B2C mode 'totalNet', 'totalGross'
	 */
	public $totalKey;

	/**
	 * @var string Same as totalKey for recurring price. Depends on B2B/B2C mode 'totalRecurringNet', 'totalRecurringGross'
	 * @see totalKey
	 */
	public $totalKeyRecurring;

	/**
	 * @var string Property name of a line's total in cartDetails->positions, as the cart page shows it
	 */
	public $lineKey;

	/**
	 * @var string Same as lineKey for the recurring price
	 */
	public $lineKeyRecurring;

	/**
	 * @var string CSS classes for the block's wrapper
	 */
	public $wrapperClasses;

	/**
	 * @var bool Whether the block shows its total: the customer may see prices and no line hides its price
	 *      (ConfigboxConfiguratorApiHelper::mayShowCartTotal()).
	 */
	public $showPricing = true;

	/**
	 * @var bool The same for the recurring total
	 */
	public $showRecurringPricing = true;

	/**
	 * @var array[] Which prices each line shows, by position id (ConfigboxConfiguratorApiHelper::getShownPrices())
	 */
	public $shownPrices = array();

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars($tpl = null) {
			
		if (empty($this->params)) {
			$params = new KStorage();
			$this->params = $params;
		}
		
		$model = KenedoModel::getModel('ConfigboxModelCart');
		$cartId = $model->getSessionCartId();
		if ($cartId) {
			$cartDetails = $model->getCartDetails($cartId);
		}
		else {
			$cartDetails = NULL;
		}

		$this->cartDetails = $cartDetails;
		$this->showPricing = ConfigboxConfiguratorApiHelper::mayShowCartTotal($cartDetails);
		$this->showRecurringPricing = ConfigboxConfiguratorApiHelper::mayShowCartTotal($cartDetails, 'recurring');

		foreach (($cartDetails && !empty($cartDetails->positions) ? $cartDetails->positions : array()) as $positionId => $position) {
			$this->shownPrices[$positionId] = ConfigboxConfiguratorApiHelper::getShownPrices($position->prod_id);
		}

		if ( ConfigboxPrices::showNetPrices() ) {
			$this->totalKey = 'totalNet';
			$this->totalKeyRecurring = 'totalRecurringNet';
			$this->lineKey = 'totalUnreducedNet';
			$this->lineKeyRecurring = 'totalUnreducedRecurringNet';
		}
		else {
			$this->totalKey = 'totalGross';
			$this->totalKeyRecurring = 'totalRecurringGross';
			$this->lineKey = 'totalUnreducedGross';
			$this->lineKeyRecurring = 'totalUnreducedRecurringGross';
		}

		$wrapperClasses = array(
			'cb-content',
			'configbox-block',
			'block-cart',
			$this->params->get('moduleclass_sfx', ''),
		);

		$this->wrapperClasses = trim(implode(' ', $wrapperClasses));

	}

}
