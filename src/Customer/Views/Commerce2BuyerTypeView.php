<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxBuyerType;
use ConfigboxCommerce2Settings;
use ConfigboxVatIdValidation;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Views\Commerce2BuyerTypeView as ConfigboxViewCommerce2Buyertype;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function implode;
use function sprintf;

/**
 * ConfigboxViewCommerce2Buyertype - "I'm buying as: a private person / a company" (ConfigboxBuyerType).
 *
 * Not routed on its own: the Commerce checkout (views/commerce2checkout, part 'buyertype'), the quote request
 * (views/commerce2exit, part 'buyertype') and the customer area's Overview (views/commerce2customer, part 'buyertype')
 * render it into their forms, so all show the same block and a store overrides it once
 * (templates/commerce2buyertype/<part>.php in its customization folder).
 *
 * Parts: default (the block), known (a returning customer's choice in one line with "Change"), choice (the two options),
 * company (company name and VAT ID, for "a company"), vatnotice (what the EU's VIES service said about the VAT ID),
 * actions (the customer area's "Save" and "Cancel", with what a change applies to).
 *
 * The form posts buyer_type (private | company), buyer_company_name and buyer_vat_id. configbox/buyertype shows and
 * hides the company fields, checks the choice before the form is sent and fires `cbBuyerTypeChanged` (bubbling, detail
 * {buyerType}) on the block ([data-cb-buyer-type]) when the choice changes - the checkout asks for its summary again.
 */
#[LegacyName('ConfigboxViewCommerce2Buyertype')]
class Commerce2BuyerTypeView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2buyertype';

	public $component = 'com_configbox';
	public $controllerName = 'commerce2checkout';

	/** @var object ConfigboxBuyerType::resolve() - set by the page */
	public $buyer;
	/** @var string checkout | quote_request | account - set by the page */
	public $context = 'checkout';
	/** @var string The prefix of the block's element ids (two blocks on one page stay apart) - set by the page */
	public $idPrefix = 'buyer';
	/** @var bool A returning customer's choice shows as one line with "Change" ($this->buyer->stored) - set by the page */
	public $showKnown = false;
	/** @var string The auto-fill group of the company's name (the autocomplete attribute's "shipping", "billing" or a "section-..." name), '' for none - set by the page */
	public $autofillSection = '';
	/** @var bool Whether the labels stand inside the fields (.cb-float-fields around the block) - set by the page */
	public $floatingLabels = false;
	/** @var string A fixed buyer type's line ("You buy for Musterbau GmbH (company account)"), '' for none - set by the page */
	public $fixedLine = '';

	/** @var string The quiet line under it in the customer area ("Your company's administrator manages ..."), '' for none */
	public $fixedNote = '';
	/** @var object|null What VIES said about the VAT ID (ConfigboxVatIdValidation::describe()) - set by the page */
	public $vatCheck = null;
	/** @var bool Whether the order would be VAT-free with the VAT ID (the reverse-charge line under "confirmed") - set by the page */
	public $vatExempt = false;
	/** @var bool Whether the block is open for editing at once (the customer area's "Change" opens it) - set by the page */
	public $startOpen = true;

	/** @var bool Whether the two options are shown (not for a fixed buyer type) */
	public $asksChoice = true;
	/** @var bool Whether the company fields are shown when the page opens */
	public $showsCompany = false;
	/** @var string The chosen type when the page opens ('' none) */
	public $chosen = '';
	/** @var string The choice's message line's text when nothing is chosen */
	public $messageMissing = '';
	/** @var string The line of the known choice ("You buy as a company") */
	public $knownTitle = '';
	/** @var string Its details (company name · VAT ID) */
	public $knownDetails = '';
	/** @var string The customer area's card: the chosen type in words ("A company"), '' elsewhere */
	public $knownTypeLabel = '';
	/** @var bool The customer area's card: the VAT ID's latest check said valid (the chip "Confirmed") */
	public $knownVatConfirmed = false;
	/** @var string The known line's button: "Change", or "Choose now" in the customer area when nothing is chosen yet */
	public $changeLabel = '';
	/** @var string The customer area's form target (part 'actions': "Save" and "Cancel") - set by the page; '' elsewhere */
	public $urlSave = '';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/buyertype.css';
		return $urls;
	}

	function prepareTemplateVars() {

		$buyer = $this->buyer;
		$this->chosen = $buyer ? (string) $buyer->type : '';
		// A store that sells to businesses only fixes "a company" and still asks for its name
		$this->asksChoice = $buyer && !$buyer->fixed;
		$this->showsCompany = $buyer && $this->chosen === ConfigboxBuyerType::TYPE_COMPANY && (!$buyer->fixed || $buyer->source === 'store_fixed');
		$this->messageMissing = KText::_('BUYER_TYPE_MISSING', 'Choose whether you buy as a private person or for a company.');

		$this->knownTitle = '';
		$this->knownDetails = '';
		$this->changeLabel = KText::_('BUYER_TYPE_CHANGE', 'Change');
		// The customer area before the first choice: it can be made there already
		if ($this->context === 'account' && $this->asksChoice && $this->chosen === '') {
			$this->knownTitle = KText::_('BUYER_TYPE_NOT_CHOSEN', 'Not chosen yet');
			// Where the host's own checkout takes the orders (Magento), the next time ConfigBox asks is a quote request
			$this->knownDetails = ConfigboxCommerce2Settings::hostOwnsCheckout()
				? KText::_('BUYER_TYPE_NOT_CHOSEN_TEXT_QUOTE', 'We ask at your next quote request.')
				: KText::_('BUYER_TYPE_NOT_CHOSEN_TEXT', 'We ask at your next checkout.');
			$this->changeLabel = KText::_('BUYER_TYPE_CHOOSE_NOW', 'Choose now');
		}
		elseif ($this->context === 'account' && $buyer && $this->chosen !== '') {
			// The customer area's card: the type, the company and its VAT ID as a list (part 'known')
			$labels = ConfigboxBuyerType::getLabels();
			$this->knownTypeLabel = $labels[$this->chosen];
			$latest = ($this->chosen === ConfigboxBuyerType::TYPE_COMPANY && $buyer->vatId !== '') ? ConfigboxVatIdValidation::getLatestResult($buyer->vatId) : null;
			$this->knownVatConfirmed = ($latest && $latest->status === ConfigboxVatIdValidation::STATUS_VALID);
			$this->knownTitle = $this->knownTypeLabel;
			$this->knownDetails = KText::_('BUYER_TYPE_CARD_HINT', 'Decides how prices are shown and which legal texts apply to your orders.');
		}
		elseif ($this->showKnown && $buyer && $this->chosen !== '') {
			$this->knownTitle = ($this->chosen === ConfigboxBuyerType::TYPE_COMPANY)
				? KText::_('BUYER_TYPE_KNOWN_COMPANY', 'You buy as a company')
				: KText::_('BUYER_TYPE_KNOWN_PRIVATE', 'You buy as a private person');
			$details = array();
			if ($this->chosen === ConfigboxBuyerType::TYPE_COMPANY) {
				if ($buyer->companyName !== '') {
					$details[] = $buyer->companyName;
				}
				if ($buyer->vatId !== '') {
					$details[] = sprintf(KText::_('BUYER_TYPE_KNOWN_VAT_ID', 'VAT ID %s'), $buyer->vatId);
				}
			}
			else {
				$details[] = KText::_('BUYER_TYPE_KNOWN_FROM_ACCOUNT', 'From your account');
			}
			$this->knownDetails = implode(' · ', $details);
		}
	}

	/**
	 * @param string $name An element's own part of the id
	 * @return string The id with the block's prefix
	 */
	public function getId($name) {
		return $this->idPrefix.'_'.$name;
	}

	/**
	 * The notice for the VAT ID: confirmed, not confirmed, VIES not answering - or, without a VAT ID, that VAT is charged.
	 *
	 * @return object|null {tone (confirmed | rejected | unavailable | none), title, text}
	 */
	public function getVatNotice() {

		$buyer = $this->buyer;
		if (!$buyer || $buyer->type !== ConfigboxBuyerType::TYPE_COMPANY) {
			return null;
		}

		if ($buyer->vatId === '') {
			return (object) array('tone' => 'none', 'title' => '', 'text' => KText::_('BUYER_TYPE_VAT_NONE', 'Without a VAT ID we charge VAT. Your company name is still on the invoice.'));
		}

		$check = $this->vatCheck;
		if (!$check || $check->status === ConfigboxVatIdValidation::STATUS_UNSUPPORTED || $check->status === ConfigboxVatIdValidation::STATUS_UNCHECKED) {
			return null;
		}

		switch ($check->status) {
			case ConfigboxVatIdValidation::STATUS_VALID:
				return (object) array(
					'tone'  => 'confirmed',
					'title' => sprintf(KText::_('BUYER_TYPE_VAT_CONFIRMED', 'VAT ID %s confirmed'), $buyer->vatId),
					'text'  => $this->vatExempt ? KText::_('BUYER_TYPE_VAT_REVERSE_CHARGE', 'Reverse charge: no VAT is charged on this order.') : '',
				);
			case ConfigboxVatIdValidation::STATUS_INVALID:
			case ConfigboxVatIdValidation::STATUS_BAD_INPUT:
				return (object) array(
					'tone'  => 'rejected',
					'title' => sprintf(KText::_('BUYER_TYPE_VAT_REJECTED', 'We could not confirm VAT ID %s'), $buyer->vatId),
					'text'  => KText::_('BUYER_TYPE_VAT_REJECTED_TEXT', 'The EU register says this number is not valid, so we charge VAT. Check the number above.'),
				);
			default:
				return (object) array(
					'tone'  => 'unavailable',
					'title' => KText::_('BUYER_TYPE_VAT_UNAVAILABLE', 'We could not check your VAT ID just now'),
					'text'  => KText::_('BUYER_TYPE_VAT_UNAVAILABLE_TEXT', 'The EU\'s VAT check service is not answering. We charge VAT for now; once your number is confirmed we refund the VAT.'),
				);
		}
	}

}
