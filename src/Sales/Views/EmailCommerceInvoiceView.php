<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxStoreHelper;
use ConfigboxUserHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Views\EmailCommerceInvoiceView as ConfigboxViewEmailcommerceinvoice;

use function preg_split;
use function trim;

/**
 * The e-mail that brings a Commerce order's invoice (ConfigboxCommerceInvoice::mail()), framed by the store's mail
 * template. Override templates/emailcommerceinvoice/default.php in the customization folder to change its words.
 */
#[LegacyName('ConfigboxViewEmailcommerceinvoice')]
class EmailCommerceInvoiceView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'emailcommerceinvoice';

	public $component = 'com_configbox';
	public $controllerName = 'emailcommerceinvoice';

	/** @var object The invoice row (#__cbx_invoice). SET BEFORE prepareTemplateVars(). */
	public $invoice;

	/** @var object The order row (#__cbx_order). SET BEFORE prepareTemplateVars(). */
	public $order;

	/** @var array The recipient (ConfigboxCommerce2OrderMail::getCustomerRecipient()). SET BEFORE prepareTemplateVars(). */
	public $recipient;

	/** @var object The store's identity */
	public $shopData;

	/** @var string The greeting line */
	public $greeting = '';

	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {
		$this->shopData = ConfigboxStoreHelper::getStoreRecord();
		$name = isset($this->recipient['name']) ? trim((string) $this->recipient['name']) : '';
		$parts = preg_split('/\s+/', $name, 2);
		$this->greeting = ConfigboxUserHelper::getGreeting('EMAIL_INVOICE_SALUTATION', isset($parts[0]) ? $parts[0] : '', isset($parts[1]) ? $parts[1] : '', '');
	}

}
