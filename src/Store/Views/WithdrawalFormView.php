<?php

namespace Rovexo\CbxCore\Store\Views;

use ConfigboxCountryHelper;
use ConfigboxLegalTextVersions;
use ConfigboxStoreHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Views\WithdrawalFormView as ConfigboxViewWithdrawalform;

use function array_filter;
use function array_map;
use function array_values;
use function html_entity_decode;
use function implode;
use function rtrim;
use function str_replace;
use function strip_tags;
use function trim;

/**
 * The model withdrawal form, printable: the store's own (Store information, `withdrawalform`), or - where it wrote none -
 * the statutory model form (Directive 2011/83/EU, Annex I(B)) addressed to the store (part 'statutory'). Its lines are
 * the official wording of the annex in each EU language pack (EUR-Lex, consolidated version 02011L0083-20260927 - the
 * source is named in a comment in each pack); the English defaults here are the official English text.
 *
 * The order confirmation carries the same form (ConfigboxCommerce2OrderMail, getFormText()).
 *
 * Templates: 'default' (the page with the print button), part 'statutory' (the model form). Override either in the
 * customization folder.
 */
#[LegacyName('ConfigboxViewWithdrawalform')]
class WithdrawalFormView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'withdrawalform';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var string The heading */
	public $heading = '';

	/** @var string The store's own form, HTML; '' for the statutory one */
	public $ownForm = '';

	/** @var string[] The store's name and address lines the statutory form is addressed to */
	public $traderLines = array();

	/** @var string[] The statutory form's fields, each a label to write after */
	public $fields = array();

	/** @var string The form's opening sentence */
	public $declaration = '';

	/** @var string The note under the form ("(*) Delete as appropriate.") */
	public $footnote = '';

	/** @var string "Last updated …": the date of the store's own form's latest version, '' for the statutory one (part legalpage/head) */
	public $updatedDate = '';

	/** @var bool Opened with ?print=1: the page prints itself (part legalpage/head) */
	public $autoPrint = false;

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/legalpages::initPrintButtons';
		return $calls;
	}

	function prepareTemplateVars() {

		$shopData = ConfigboxStoreHelper::getStoreRecord();

		$this->heading = KText::_('LEGAL_PAGE_WITHDRAWAL_FORM', 'Model withdrawal form');
		// The page's name ends the site's breadcrumb trail (a menu item for the page has put it there already)
		KenedoPlatform::p()->addToHostBreadcrumb((string) $this->heading);
		KenedoPlatform::p()->setDocumentTitle($this->heading);

		$own = (string) ($shopData->withdrawalform ?? '');
		$this->ownForm = (trim(strip_tags($own)) !== '') ? $own : '';
		$this->updatedDate = ($this->ownForm !== '') ? ConfigboxLegalTextVersions::getCurrentVersionDate('withdrawalform') : '';
		$this->autoPrint = (KRequest::getInt('print') === 1);

		$this->prepareStatutoryVars($shopData);
	}

	/**
	 * What the part 'statutory' needs, without the page around it - also for the PDF of the order confirmation and the
	 * version kept with an acceptance (ConfigboxLegalTextVersions::getStatutoryFormHtml()).
	 *
	 * @param object $shopData The store record
	 * @return $this
	 */
	public function prepareStatutoryVars($shopData) {
		$this->traderLines = self::getTraderLines($shopData);
		$this->declaration = KText::_('WITHDRAWAL_FORM_DECLARATION', 'I/We (*) hereby give notice that I/We (*) withdraw from my/our (*) contract of sale of the following goods (*)/for the provision of the following service (*),');
		$this->fields = self::getFieldLabels();
		$this->footnote = KText::_('WITHDRAWAL_FORM_FOOTNOTE', '(*) Delete as appropriate.');
		return $this;
	}

	/**
	 * @param object $shopData The store record
	 * @return string[] Name, address, e-mail of the store - who the form goes to
	 */
	public static function getTraderLines($shopData) {
		$lines = array(
			(string) $shopData->shopname,
			(string) $shopData->shopaddress1,
			(string) $shopData->shopaddress2,
			trim($shopData->shopzipcode.' '.$shopData->shopcity),
			$shopData->country_id ? (string) ConfigboxCountryHelper::getCountryName($shopData->country_id) : '',
			(string) ($shopData->shopemailsupport ?: $shopData->shopemailsales),
		);
		return array_values(array_filter(array_map('trim', $lines), 'strlen'));
	}

	/**
	 * @return string[] The statutory form's fields
	 */
	public static function getFieldLabels() {
		return array(
			KText::_('WITHDRAWAL_FORM_GOODS', 'Goods or service'),
			// One line, word for word as in Directive 2011/83/EU Annex I(B): the official model form
			KText::_('WITHDRAWAL_FORM_ORDERED_RECEIVED_ON', 'Ordered on (*)/received on (*)'),
			KText::_('WITHDRAWAL_FORM_NAME', 'Name of consumer(s)'),
			KText::_('WITHDRAWAL_FORM_ADDRESS', 'Address of consumer(s)'),
			KText::_('WITHDRAWAL_FORM_SIGNATURE', 'Signature of consumer(s) (only if this form is notified on paper)'),
			KText::_('WITHDRAWAL_FORM_DATE', 'Date'),
		);
	}

	/**
	 * The form as plain text, for e-mails: the store's own (its HTML as text) or the statutory one.
	 *
	 * @return string
	 */
	public static function getFormText() {

		$shopData = ConfigboxStoreHelper::getStoreRecord();
		$own = (string) ($shopData->withdrawalform ?? '');
		if (trim(strip_tags($own)) !== '') {
			return trim(html_entity_decode(strip_tags(str_replace(array('</p>', '<br>', '<br />', '</li>'), "\n", $own)), ENT_QUOTES, 'UTF-8'));
		}

		$text = KText::_('LEGAL_PAGE_WITHDRAWAL_FORM', 'Model withdrawal form')."\n";
		$text .= KText::_('WITHDRAWAL_FORM_INTRO', '(complete and return this form only if you wish to withdraw from the contract)')."\n\n";
		$text .= KText::_('WITHDRAWAL_FORM_TO', 'To:').' '.implode(', ', self::getTraderLines($shopData))."\n\n";
		$text .= KText::_('WITHDRAWAL_FORM_DECLARATION', 'I/We (*) hereby give notice that I/We (*) withdraw from my/our (*) contract of sale of the following goods (*)/for the provision of the following service (*),')."\n\n";
		foreach (self::getFieldLabels() as $label) {
			$text .= rtrim($label, ': ').": ______________________\n";
		}
		$text .= "\n".KText::_('WITHDRAWAL_FORM_FOOTNOTE', '(*) Delete as appropriate.');

		return $text;
	}

}
