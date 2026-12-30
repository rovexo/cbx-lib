<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxCustomerSelectHelper;
use ConfigboxStepAddresses;
use Rovexo\CbxCore\Customer\Views\Commerce2CustomerPickerView as ConfigboxViewCommerce2Customerpicker;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * ConfigboxViewCommerce2Customerpicker — a small agent-only sub-view rendered INTO the exit screen. Lists the
 * customers the agent owns as a <select> that posts to commerce2exit&task=bindCustomer, plus an "add new
 * customer" affordance (posts to commerce2exit&task=... ; Phase-1 minimal, name/email only).
 *
 * Not routed on its own — always composed via getViewOutput() by the exit view, which sets the public props
 * below before calling prepareTemplateVars().
 */
#[LegacyName('ConfigboxViewCommerce2Customerpicker')]
class Commerce2CustomerPickerView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2customerpicker';

	public $component = 'com_configbox';
	public $controllerName = 'commerce2exit';

	/** @var int */
	public $agentPartyId = 0;
	/** @var object[] customers owned by the agent */
	public $customers = array();
	/** @var int currently-bound customer, 0 if none */
	public $boundCustomerPartyId = 0;
	/** @var int */
	public $cartId = 0;
	/** @var string bindCustomer action URL */
	public $urlBindCustomer = '';
	/** @var string add-customer action URL */
	public $urlAddCustomer = '';

	/** @var string The name of the customer the cart is bound to ('' for none) */
	public $boundCustomerName = '';

	/**
	 * @var string The searchable select of the agent's customers (ConfigboxCustomerSelectHelper, the quote dialog's), empty
	 *             with "Choose a customer" while nobody is chosen; a long list asks the server as somebody types
	 */
	public $customerSelectHtml = '';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		// Self-default the form actions so the picker is a correct standalone sub-view even if the host view
		// did not pass them (or passed them before it had built them) — the bind form's action MUST resolve,
		// or the "use this customer" submit would post to the wrong place and never bind.
		if (empty($this->urlBindCustomer)) {
			$this->urlBindCustomer = KLink::getRoute('index.php?option=com_configbox&controller=commerce2exit&task=bindCustomer&cart_id='.(int) $this->cartId, false);
		}
		if (empty($this->urlAddCustomer)) {
			$this->urlAddCustomer = KLink::getRoute('index.php?option=com_configbox&controller=commerce2exit&task=addCustomer&cart_id='.(int) $this->cartId.((ConfigboxStepAddresses::getRequestedWay() !== '') ? '&for='.ConfigboxStepAddresses::getRequestedWay() : ''), false);
		}

		$this->customerSelectHtml = ConfigboxCustomerSelectHelper::getSelectHtml((int) $this->agentPartyId, array(
			'name'        => 'customer_party_id',
			'id'          => 'commerce2-pick-customer',
			'placeholder' => KText::_('COMMERCE2_STORE_PICK_CUSTOMER', 'Choose a customer'),
			'selected'    => $this->boundCustomerPartyId ? (string) (int) $this->boundCustomerPartyId : '',
		));
	}

}
