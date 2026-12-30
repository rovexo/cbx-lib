<?php

namespace Rovexo\CbxCore\Pricing\Views\Admin;

use ConfigboxBuyerType;
use ConfigboxCommerce2Party;
use ConfigboxUpdateHelper;
use ConfigboxUserHelper;
use ConfigboxVatIdValidation;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Pricing\Views\Admin\VatIdCheckView as ConfigboxViewAdminvatidcheck;

use function in_array;
use function is_array;
use function json_decode;
use function sprintf;
use function trim;

/**
 * The VAT ID check panel of a back-office document (ConfigboxVatIdValidation): what VIES said about the buyer's VAT
 * ID, the consultation number and date, the "not verified" warning, a hint when the name VIES has on record differs
 * from the customer's company - and the button "Check the VAT ID again".
 *
 * Embedded in the Commerce order (salesorder, part vatidcheck), the quote (quote, part vatidcheck), the classic
 * order (adminorder, part vatidcheck), the Commerce address (address, part vatidcheck) and the customer (admincustomer,
 * part vatidcheck); the controller adminvatidcheck renders it again after a re-check. A store
 * overrides it as templates/adminvatidcheck/default.php in its customization folder.
 *
 *   $view = KenedoView::getView('ConfigboxViewAdminvatidcheck');
 *   echo $view->setDocument('order', $orderId)->getViewOutput('default');
 */
#[LegacyName('ConfigboxViewAdminvatidcheck')]
class VatIdCheckView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminvatidcheck';

	public $component = 'com_configbox';
	public $controllerName = 'adminvatidcheck';

	/** @var string quote | order | classic | address | customer */
	public $docType = '';

	/** @var int */
	public $docId = 0;

	/** @var string The VAT ID the document was taxed with, '' for none */
	public $vatId = '';

	/** @var object|null ConfigboxVatIdValidation::describe() - the check recorded on the document */
	public $check = null;

	/** @var string What the check said, in words */
	public $statusLabel = '';

	/** @var string The badge's short word: Confirmed by VIES, Not verified, Not valid ($statusLabel is its tooltip) */
	public $badgeLabel = '';
	/** @var string The badge's Bootstrap class: text-bg-success, text-bg-secondary, text-bg-danger */
	public $badgeClass = 'text-bg-secondary';
	/** @var string What VIES said and when, as a line (consultation number, "did not answer on", "not valid") - '' when there is none */
	public $proofLine = '';

	/** @var string The customer's company name the VIES name is compared with */
	public $companyName = '';

	/** @var bool False when VIES has a name on record that does not look like the company name */
	public $nameMatches = true;

	/** @var string[] The re-check button's data: controller, task, params */
	public $recheckParams = array();

	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @param string $docType quote | order | classic | address
	 * @param int    $docId
	 * @return $this
	 */
	public function setDocument($docType, $docId) {

		$this->docType = (string) $docType;
		$this->docId = (int) $docId;

		if ($this->docType === 'address') {
			$this->loadAddress();
		}
		elseif ($this->docType === 'customer') {
			$this->loadCustomer();
		}
		else {
			$this->vatId = ConfigboxVatIdValidation::getDocumentVatId($this->docType, $this->docId);
			$this->check = ConfigboxVatIdValidation::getDocumentCheck($this->docType, $this->docId);
			$this->companyName = $this->getDocumentCompanyName();
		}

		// A document whose treatment needed no check has none recorded: show what is known of the ID
		if (!$this->check && $this->vatId !== '') {
			$latest = ConfigboxVatIdValidation::getLatestResult($this->vatId);
			$this->check = $latest ? ConfigboxVatIdValidation::describe($latest) : null;
			if ($this->check) {
				$this->check->notVerified = false;
			}
		}

		$this->statusLabel = $this->check ? ConfigboxVatIdValidation::getStatusLabel($this->check->status) : ConfigboxVatIdValidation::getStatusLabel(ConfigboxVatIdValidation::STATUS_UNCHECKED);

		$this->prepareBadge();
		$this->proofLine = $this->getProofLine();

		$this->nameMatches = !$this->check || ConfigboxVatIdValidation::nameMatches($this->check->name, $this->companyName);

		$this->recheckParams = array('doc_type' => $this->docType, 'doc_id' => $this->docId);

		KenedoObserver::triggerEvent('onConfigboxPrepareVatIdCheckPanel', array(&$this));

		return $this;
	}

	/**
	 * The badge: green when VIES confirmed the number, red when it said it is not valid (or not a VAT ID of that
	 * country), grey otherwise (not verified, not checked, cannot be checked).
	 */
	protected function prepareBadge() {
		$status = $this->check ? (string) $this->check->status : ConfigboxVatIdValidation::STATUS_UNCHECKED;
		switch ($status) {
			case ConfigboxVatIdValidation::STATUS_VALID:
				$this->badgeLabel = KText::_('VAT_ID_STATUS_VALID', 'Confirmed by VIES');
				$this->badgeClass = 'text-bg-success';
				break;
			case ConfigboxVatIdValidation::STATUS_INVALID:
			case ConfigboxVatIdValidation::STATUS_BAD_INPUT:
				$this->badgeLabel = KText::_('VAT_ID_BADGE_NOT_VALID', 'Not valid');
				$this->badgeClass = 'text-bg-danger';
				break;
			case ConfigboxVatIdValidation::STATUS_UNSUPPORTED:
				$this->badgeLabel = $this->statusLabel;
				$this->badgeClass = 'text-bg-secondary';
				break;
			default:
				$this->badgeLabel = KText::_('VAT_ID_BADGE_NOT_VERIFIED', 'Not verified');
				$this->badgeClass = 'text-bg-secondary';
		}
	}

	/**
	 * @return string What VIES said and when: the consultation number of a confirmed check, "VIES did not answer on ..."
	 *                or "VIES says this number is not valid (checked ...)" - with "VAT was charged." on a document that
	 *                paid VAT for it. '' when nothing was checked yet.
	 */
	protected function getProofLine() {

		if (!$this->check || $this->check->checkedAt === '') {
			return '';
		}

		$date = KenedoTimeHelper::getFormatted($this->check->checkedAt);

		switch ($this->check->status) {
			case ConfigboxVatIdValidation::STATUS_VALID:
				return ($this->check->ref !== '')
					? sprintf(KText::_('VAT_ID_PROOF_LINE', 'VIES consultation number %1$s, checked on %2$s'), $this->check->ref, $date)
					: sprintf(KText::_('VAT_ID_CHECKED_ON', 'Checked on %s'), $date);
			case ConfigboxVatIdValidation::STATUS_UNAVAILABLE:
				return sprintf(KText::_('VAT_ID_PANEL_NO_ANSWER_ON', 'VIES did not answer on %s.'), $date);
			case ConfigboxVatIdValidation::STATUS_INVALID:
			case ConfigboxVatIdValidation::STATUS_BAD_INPUT:
				$line = sprintf(KText::_('VAT_ID_PANEL_INVALID_ON', 'VIES says this number is not valid (checked %s).'), $date);
				return $this->isDocument() ? $line.' '.KText::_('VAT_ID_PANEL_VAT_CHARGED', 'VAT was charged.') : $line;
			default:
				return sprintf(KText::_('VAT_ID_CHECKED_ON', 'Checked on %s'), $date);
		}
	}

	/**
	 * @return bool Whether the panel sits on a document (quote, Commerce order, classic order) rather than an address or customer
	 */
	public function isDocument() {
		return in_array($this->docType, array('quote', 'order', 'classic'), true);
	}

	/**
	 * @return bool Whether there is anything to show: a VAT ID
	 */
	public function hasVatId() {
		return $this->vatId !== '';
	}

	/**
	 * A classic customer (cbx_users): the VAT ID with its billing country's prefix, the latest check of it.
	 */
	protected function loadCustomer() {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT u.`vat_number`, u.`billing_company_name`, c.`country_2_code` FROM `#__cbx_users` AS u
			LEFT JOIN `#__cbx_countries` AS c ON c.`id` = u.`billing_country_id` WHERE u.`id` = :id", array('id' => $this->docId));
		$customer = $db->loadObject();
		if (!$customer || trim((string) $customer->vat_number) === '') {
			return;
		}
		$this->vatId = ConfigboxVatIdValidation::completeWithCountry((string) $customer->vat_number, (string) $customer->country_2_code);
		$this->companyName = (string) $customer->billing_company_name;
	}

	protected function loadAddress() {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_address` WHERE `id` = :id", array('id' => $this->docId));
		$address = $db->loadObject();
		if (!$address) {
			return;
		}
		$this->vatId = ConfigboxVatIdValidation::normalize((string) $address->tax_id);
		$this->companyName = (string) $address->organization;
		$result = !empty($address->tax_id_validation_check_id) ? ConfigboxVatIdValidation::getResult((int) $address->tax_id_validation_check_id) : null;
		$this->check = $result ? ConfigboxVatIdValidation::describe($result) : null;
		if ($this->check) {
			$this->check->notVerified = false;
		}
	}

	/**
	 * @return string The company the document is for: the billing address's organization, the classic order's company;
	 *                without addresses on the document, getCompanyNameWithoutAddress()
	 */
	protected function getDocumentCompanyName() {

		if ($this->docType === 'classic') {
			$address = ConfigboxUserHelper::getOrderAddress($this->docId, false, false);
			return $address ? trim((string) $address->billing_company_name) : '';
		}

		$db = KenedoPlatform::getDb();
		$table = ($this->docType === 'quote') ? '#__cbx_quote' : '#__cbx_order';
		$db->setPreparedQuery("SELECT * FROM `".$table."` WHERE `id` = :id", array('id' => $this->docId));
		$row = $db->loadObject();
		if (!$row) {
			return '';
		}
		foreach (array('billing_address_snapshot', 'shipping_address_snapshot') as $column) {
			$snapshot = !empty($row->{$column}) ? json_decode($row->{$column}, true) : null;
			if (is_array($snapshot) && !empty($snapshot['organization'])) {
				return trim((string) $snapshot['organization']);
			}
		}

		// No address on the document - a quote from the product page's window has none: the company the buyer named
		// there ("I'm buying as: a company", kept on their party), then the company of their customer record.
		return $this->getCompanyNameWithoutAddress($row);
	}

	/**
	 * The company a quote or order without address snapshots is for: the one the buyer typed in "I'm buying as"
	 * (ConfigboxBuyerType, #__cbx_party.buyer_company_name - a quote's only where it is a company's), else the billing
	 * company of the customer's record (#__cbx_users behind the party's account).
	 *
	 * @param object $row A #__cbx_quote or #__cbx_order row
	 * @return string '' when neither has one
	 */
	protected function getCompanyNameWithoutAddress($row) {

		$partyId = !empty($row->customer_party_id) ? (int) $row->customer_party_id : 0;
		if (!$partyId) {
			return '';
		}

		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_party', 'buyer_company_name')) {
			$type = isset($row->buyer_type) ? ConfigboxBuyerType::normalize($row->buyer_type) : '';
			$stored = ConfigboxBuyerType::getStored($partyId);
			// A document that says it is a private person's is not compared with a company name kept from before
			if ($type !== ConfigboxBuyerType::TYPE_PRIVATE && trim((string) $stored->companyName) !== '') {
				return trim((string) $stored->companyName);
			}
		}

		foreach (ConfigboxCommerce2Party::getCbUserIdsForParty($partyId) as $cbUserId) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `billing_company_name` FROM `#__cbx_users` WHERE `id` = :id", array('id' => (int) $cbUserId));
			$name = trim((string) $db->loadResult());
			if ($name !== '') {
				return $name;
			}
		}

		return '';
	}

}
