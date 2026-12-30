<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxCommerce2Partner;
use ConfigboxCurrencyHelper;
use ConfigboxInvitationHelper;
use ConfigboxOrderRefund;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Views\EmailCommerceRefundView as ConfigboxViewEmailcommercerefund;

use function sprintf;

/**
 * The e-mail that tells a customer about a refund the store recorded ("Tell the customer by e-mail" on Mark as
 * refunded, ConfigboxOrderRefund::mailCustomer()), framed by the store's mail template. Override
 * templates/emailcommercerefund/default.php in the customization folder to change its words.
 */
#[LegacyName('ConfigboxViewEmailcommercerefund')]
class EmailCommerceRefundView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'emailcommercerefund';

	public $component = 'com_configbox';
	public $controllerName = 'emailcommercerefund';

	/** @var object The refund with its lines (ConfigboxOrderRefund::get()). SET BEFORE prepareTemplateVars(). */
	public $refund;

	/** @var object The order row (#__cbx_order). SET BEFORE prepareTemplateVars(). */
	public $order;

	/** @var array The recipient (ConfigboxCommerce2OrderMail::getCustomerRecipient()). SET BEFORE prepareTemplateVars(). */
	public $recipient;

	/** @var string[] What went back, "Title × 2" */
	public $items = array();

	/** @var string The amount, formatted */
	public $amount = '';

	/** @var string Where the customer finds the order and its credit note */
	public $orderLink = '';

	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {
		$titles = array();
		foreach (ConfigboxOrderRefund::getRefundableLines((int) $this->order->id) as $line) {
			$titles[$line->lineId] = $line->title;
		}
		$this->items = array();
		foreach ($this->refund->lines as $line) {
			$this->items[] = sprintf('%s × %d', isset($titles[(int) $line->line_id]) ? $titles[(int) $line->line_id] : '', (int) $line->quantity);
		}
		$this->amount = ConfigboxCurrencyHelper::getFormattedIn($this->refund->amount, $this->refund->currency);
		$partyId = isset($this->recipient['partyId']) ? (int) $this->recipient['partyId'] : 0;
		$this->orderLink = $partyId ? ConfigboxInvitationHelper::getStorefrontUrl(ConfigboxCommerce2Partner::getDocumentLinkForParty('order', (int) $this->order->id, '', $partyId), KText::getLanguageTag()) : '';
	}

}
