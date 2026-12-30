<?php

namespace Rovexo\CbxCore\Customer\Views\Admin;

use ConfigboxBuyerType;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerceHelper;
use ConfigboxTaxTreatment;
use ConfigboxVatIdValidation;
use ConfigboxWithdrawal;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Views\Admin\BuyerTypeView as ConfigboxViewAdminbuyertype;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

use function array_filter;
use function in_array;
use function sprintf;

/**
 * The buyer type panel of a back-office order or quote (ConfigboxBuyerType): "Bought as" / "Requested as" with where
 * it came from, what it means (consumer rights, prices, VAT ID) - or, for a document from before the feature, "Not
 * recorded" with the old guess and why - and, on an order, "Correct" with a required reason (written to the staff
 * activity; the prices stay, nothing is sent).
 *
 * Embedded in the Commerce order (salesorder, part buyertype) and quote (quote, part buyertype); the controller
 * adminbuyertype renders it again after a correction. A store overrides templates/adminbuyertype/<part>.php in its
 * customization folder. Parts: default (the panel), correct (the correction form).
 *
 *   echo KenedoView::getView('ConfigboxViewAdminbuyertype')->setDocument('order', $orderId)->getViewOutput('default');
 *
 * Hooks for the page script (configbox/adminbuyertype): .cb-buyer-type-panel (data-doc-type, data-doc-id),
 * [data-cb-buyer-correct-toggle], [data-cb-buyer-correct-form], [data-cb-buyer-correct-save],
 * [data-cb-buyer-correct-cancel]. After a correction the fresh panel fires `cbBuyerTypeCorrected` (bubbling, detail
 * {buyerType}).
 */
#[LegacyName('ConfigboxViewAdminbuyertype')]
class BuyerTypeView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbuyertype';

	public $component = 'com_configbox';
	public $controllerName = 'adminbuyertype';

	/** @var string order | quote */
	public $docType = '';
	/** @var int */
	public $docId = 0;
	/** @var object|null The #__cbx_order / #__cbx_quote row */
	public $document = null;
	/** @var object|null ConfigboxBuyerType::forDocument() */
	public $buyer = null;
	/** @var string Private person | Company */
	public $typeLabel = '';
	/** @var string "chosen at checkout, Dec 21, 2026 10:42" - '' when not recorded */
	public $sourceLine = '';
	/** @var string[] label => value: consumer rights, prices, VAT ID, carried into the order */
	public $rows = array();
	/** @var bool Whether "Correct" is offered (orders, staff not limited to a region) */
	public $mayCorrect = false;
	/** @var array The correction's params for the script */
	public $correctParams = array();

	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @param string $docType order | quote
	 * @param int    $docId
	 * @return $this
	 */
	public function setDocument($docType, $docId) {

		$this->docType = ($docType === 'quote') ? 'quote' : 'order';
		$this->docId = (int) $docId;

		$table = ($this->docType === 'quote') ? '#__cbx_quote' : '#__cbx_order';
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `".$table."` WHERE `id` = :id", array('id' => $this->docId));
		$this->document = $db->loadObject();

		$this->prepareTemplateVars();
		return $this;
	}

	function prepareTemplateVars() {

		$this->rows = array();
		$this->buyer = null;
		if (!$this->document) {
			return;
		}

		$doc = $this->document;
		$buyer = ConfigboxBuyerType::forDocument($doc);
		$this->buyer = $buyer;
		$labels = ConfigboxBuyerType::getLabels();
		$this->typeLabel = $labels[$buyer->type];

		$this->sourceLine = '';
		if ($buyer->recorded) {
			$this->sourceLine = $buyer->sourceLabel;
			if (in_array($buyer->source, array('checkout', 'quote_request'), true) && !empty($doc->created_at)) {
				$this->sourceLine .= ', '.KenedoTimeHelper::getFormatted($doc->created_at, '');
			}
		}

		if ($this->docType === 'order') {
			$this->rows[KText::_('BUYER_TYPE_ADMIN_CONSUMER_RIGHTS', 'Consumer rights')] = $this->getConsumerRightsText();
			// Taxed as VAT charged, but the totals carry none (products without a tax class): not "VAT charged"
			$noVat = ConfigboxCommerceHelper::chargesVatButHasNone(ConfigboxTaxTreatment::forSalesOrder((int) $this->docId)->kind,
				array('tax' => $doc->total_tax ?? 0, 'gross' => $doc->total_gross ?? 0));
			if ($buyer->type === ConfigboxBuyerType::TYPE_PRIVATE) {
				$this->rows[KText::_('BUYER_TYPE_ADMIN_PRICES', 'Prices')] = $noVat
					? KText::_('BUYER_TYPE_ADMIN_PRICES_GROSS_ZERO', 'Shown with VAT – 0 % on this order')
					: KText::_('BUYER_TYPE_ADMIN_PRICES_GROSS', 'Shown with VAT');
			}
			else {
				$vatId = ConfigboxVatIdValidation::getDocumentVatId('order', $this->docId);
				$this->rows[KText::_('BUYER_TYPE_VAT_ID', 'VAT ID')] = ($vatId !== '') ? $vatId : ($noVat
					? KText::_('BUYER_TYPE_ADMIN_NO_VAT_ID_ZERO', 'None – VAT 0 % on this order')
					: KText::_('BUYER_TYPE_ADMIN_NO_VAT_ID', 'None – VAT charged'));
			}
			if ($buyer->source === 'correction' && $buyer->note !== '') {
				$this->rows[KText::_('BUYER_TYPE_ADMIN_CORRECTION', 'Reason for the correction')] = $buyer->note;
			}
		}
		else {
			$this->rows[KText::_('BUYER_TYPE_ADMIN_CARRIED', 'Carried into the order')] = KText::_('BUYER_TYPE_ADMIN_CARRIED_YES', 'Yes, when accepted');
		}

		$this->mayCorrect = ($this->docType === 'order' && ConfigboxCommerce2ManagerScope::isRestricted() == false);
		$this->correctParams = array('doc_id' => $this->docId);
	}

	/**
	 * @return string What the buyer type means for the customer's right of withdrawal on this order
	 */
	protected function getConsumerRightsText() {

		if (!$this->buyer->recorded) {
			return KText::_('BUYER_TYPE_ADMIN_RIGHTS_GUESS', 'Follow the guess');
		}
		if ($this->buyer->type !== ConfigboxBuyerType::TYPE_PRIVATE) {
			return KText::_('BUYER_TYPE_ADMIN_RIGHTS_NONE', 'None – business order');
		}
		if (ConfigboxWithdrawal::isEnabled() == false) {
			return KText::_('BUYER_TYPE_ADMIN_RIGHTS_CONSUMER', 'Consumer order');
		}
		// The order's own decision (ConfigboxWithdrawal::getBlocker()): products made to the customer's specification have
		// no right of withdrawal - when all of them are, there is no button to offer
		$lines = ConfigboxWithdrawal::getLines((int) $this->docId);
		$withdrawable = array_filter($lines, function($line) { return !$line->made_to_spec; });
		if ($lines && !$withdrawable) {
			return KText::_('BUYER_TYPE_ADMIN_RIGHTS_MADE_TO_SPEC', 'None – made to the customer’s specification');
		}
		$deadline = ConfigboxWithdrawal::getDeadline($this->document);
		if ($deadline === '') {
			return sprintf(KText::_('BUYER_TYPE_ADMIN_RIGHTS_PERIOD', 'Withdrawal button offered for %s days once the period starts'), ConfigboxWithdrawal::getPeriodDays());
		}
		return sprintf(KText::_('BUYER_TYPE_ADMIN_RIGHTS_UNTIL', 'Withdrawal button offered until %s'), KenedoTimeHelper::getFormatted($deadline, ''));
	}

}
