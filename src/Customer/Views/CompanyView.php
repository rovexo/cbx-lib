<?php

namespace Rovexo\CbxCore\Customer\Views;

use Commerce2CommissionService;
use ConfigboxAccountSecurity;
use ConfigboxApprovals;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2CompanyChange;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2PartnerMail;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Provisional;
use ConfigboxCommerce2Territory;
use ConfigboxCommerceEnums;
use ConfigboxCurrencyHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Models\CompanyModel as ConfigboxModelCompany;
use Rovexo\CbxCore\Customer\Views\CompanyView as ConfigboxViewCompany;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_map;
use function array_merge;
use function implode;
use function trim;

/**
 * ConfigboxViewCompany — one sales partner. On top what the form cannot show: what the company has
 * done so far and earned, and the welcome e-mail. Below, the regular form: the company's details,
 * the decision, its sales territories (a property of the form - KenedoPropertySalesterritories), the
 * conditions and what it earns.
 *
 * A NEW record is the store adding a partner itself; it starts as approved (the store would not add a
 * company in order to think about it).
 */
#[LegacyName('ConfigboxViewCompany')]
class CompanyView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'company';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'companies';

	/** @var object|null The partner (ConfigboxCommerce2Partner::getPartner) */
	public $partner;

	/** @var object[] The people who sign in for the company: party_id, display_name, email */
	public $people = array();

	/** @var int[] customers, quotes, orders */
	public $counts = array('customers' => 0, 'quotes' => 0, 'orders' => 0);

	/** @var array[] A sales partner's customers, quotes and orders as links into their lists: what => array(url, text) */
	public $listLinks = array();

	/** @var array What refunds took back from the sales partner's commission, the newest first (Sales\Commission\DeductionList) */
	public $deductions = array();

	/** @var array|null Commerce2CommissionService::getPartnerTotals() */
	public $earnings;

	/** @var array The partner's general rates (Commerce2CommissionService::resolveRates with no product) */
	public $rates = array();

	/** @var string */
	public $currency = '';

	/** @var string[] status => label */
	public $statusLabels = array();

	public $urlAddPerson = '';
	public $urlRemovePerson = '';
	public $urlSendWelcome = '';

	/** @var string companies.resetPersonSignIn */
	public $urlResetSignIn = '';

	/** @var array[] partyId, name, protected, waits - the people with a shop account (ConfigboxAccountSecurity) */
	public $signInSecurity = array();

	/** @var bool Whether the current user may reset a person's second sign-in step here */
	public $mayResetSignIn = false;

	/** @var object|null A sales partner's change request that waits (ConfigboxCommerce2CompanyChange::getOpen()) */
	public $changeRequest;

	/** @var bool The form's fields carry what was asked rather than the record's values */
	public $changePrefilled = false;

	/** @var bool A regional sales manager without the "requests" switch: shown, not decided */
	public $changeLocked = false;

	/** @var string[] The record's values of the fields a change may be asked for */
	public $changeCurrent = array();

	/** @var array The form's own fields as the record has them (Decline puts them back) */
	public $changeCurrentForm = array();

	/** @var string Who asked */
	public $changeRequesterName = '';

	public $urlDeclineChange = '';
	public $urlChangeShowCurrent = '';
	public $urlChangeFill = '';

	/** @var string Where the Employees list's "Change" dialog saves role, limits and agents */
	public $urlSaveMemberMandate = '';

	/** @var string companies.setPartnerRole - a sales partner's person: employee or supervisor */
	public $urlSetPartnerRole = '';

	/** @var string companies.liftMemberSuspension */
	public $urlLiftSuspension = '';

	public $urlSearchAccounts = '';
	public $urlSummary = '';
	/** @var string Address of a customer's record, to be completed with the ID (the card opens it in a dialog) */
	public $urlCustomerRecord = '';
	/** @var string Address of a regional sales manager's record, to be completed with the ID */
	public $urlManagerRecord = '';

	/** @var array The welcome e-mail as it would go out now: recipients, subject, body */
	public $welcomeDraft = array();

	/** @var string[] What the card's dialogs say */
	public $summaryTexts = array();

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		// The country dropdown fills the state dropdown (customerform owns that cascade).
		$calls[] = 'configbox/customerform::initCustomerForm';
		$calls[] = 'configbox/companyRecord::initOnce';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/companyRecord::initEach';
		return $calls;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/sales-partner-map.css';
		return $urls;
	}

	/**
	 * @return ConfigboxModelCompany
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCompany');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_COMPANY', 'Company');
	}

	function prepareTemplateVarsForm() {

		parent::prepareTemplateVarsForm();

		$this->statusLabels = ConfigboxCommerceEnums::companyStatus();

		// A company that came with a country code only (an account request, an import): the dropdown
		// shows that country, and the next save writes the reference.
		if (empty($this->record->country_id) && !empty($this->record->country_code)) {
			$this->record->country_id = ConfigboxCommerce2Company::getCountryIdForCode($this->record->country_code);
		}

		// A store that does not work with sales territories has none to assign. Nothing is posted for
		// them then, which leaves the territories a partner has untouched.
		if (ConfigboxCommerce2Territory::isEnabled() == false) {
			unset($this->properties['territories_start'], $this->properties['territories'], $this->properties['territories_end']);
		}

		if (empty($this->record->id)) {
			$this->record->status = ConfigboxCommerce2Partner::STATUS_APPROVED;
			// Per-product percentages hang off a record that exists.
			unset($this->properties['product_rates']);
			return;
		}

		$this->prepareChangeRequest();
		$this->prepareSummary((int) $this->record->id);
	}

	/**
	 * A sales partner's change request that waits: the panel above the fields, and the fields filled
	 * in with what was asked (unless `change_view=current`), so Save applies it as it is or adjusted.
	 */
	protected function prepareChangeRequest() {

		$this->changeRequest = ConfigboxCommerce2CompanyChange::getOpen((int) $this->record->id);

		if (!$this->changeRequest) {
			return;
		}

		$company = ConfigboxCommerce2Company::getCompany((int) $this->record->id);
		$this->changeCurrent = ConfigboxCommerce2CompanyChange::getCurrentValues($company);
		$this->changeLocked = (ConfigboxApprovals::mayDecideKind(ConfigboxApprovals::getType(ConfigboxApprovals::TYPE_COMPANY_CHANGE)) == false);
		$this->changePrefilled = (!$this->changeLocked && KRequest::getKeyword('change_view', '') !== 'current');

		$this->changeCurrentForm = array();

		foreach ($this->changeCurrent as $name => $value) {
			$this->changeCurrentForm[$name] = $value;
		}

		// The form chooses the country by its id.
		$this->changeCurrentForm['country_id'] = (string) (int) $this->record->country_id;

		if ($this->changePrefilled) {
			foreach ($this->changeRequest->proposed as $name => $value) {
				$this->record->$name = $value;
				if ($name === 'country_code') {
					$this->record->country_id = ($value !== '') ? ConfigboxCommerce2Company::getCountryIdForCode($value) : null;
				}
			}
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `display_name` FROM `#__cbx_party` WHERE `id` = ?", array((int) $this->changeRequest->requested_by_party_id));
		$this->changeRequesterName = trim((string) $db->loadResult());

		$base = 'index.php?option=com_configbox&controller=companies';
		$this->urlDeclineChange = KLink::getRoute($base.'&task=declineChangeRequest', false);
		$this->urlChangeShowCurrent = KLink::getRoute($base.'&task=edit&id='.(int) $this->record->id.'&change_view=current', false);
		$this->urlChangeFill = KLink::getRoute($base.'&task=edit&id='.(int) $this->record->id, false);

		$this->contentAfterTitle .= $this->getViewOutput('changerequest');
	}

	/**
	 * Everything the summary card (tmpl/summary.php) shows about one company.
	 *
	 * @param int $companyId
	 */
	public function prepareSummary($companyId) {

		$this->partner = ConfigboxCommerce2Partner::getPartner((int) $companyId);

		if (!$this->partner) {
			return;
		}

		$this->statusLabels = ConfigboxCommerceEnums::companyStatus();
		$this->people = array();

		$this->people = ConfigboxCommerce2Partner::getPeople((int) $this->partner->id);

		$db = KenedoPlatform::getDb();
		$companyId = (int) $this->partner->party_id;
		$ownerIds = implode(',', array_map('intval', array_merge(array($companyId), ConfigboxCommerce2Party::getMemberIds($companyId))));

		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_party` WHERE `owner_agent_party_id` IN (".$ownerIds.")");
		$this->counts['customers'] = (int) $db->loadResult();

		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `author_party_id` IN (".$ownerIds.")");
		$this->counts['quotes'] = (int) $db->loadResult();

		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_order` WHERE `author_party_id` IN (".$ownerIds.") AND ".ConfigboxCommerce2Provisional::sqlVisible());
		$this->counts['orders'] = (int) $db->loadResult();

		// A sales partner's figures are links into the customers, quotes and orders lists, filtered to
		// this company - so they count what those filters match: the customers the company keeps, and
		// the documents that carry it as their sales partner.
		$this->listLinks = array();

		if ($this->partner->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {

			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_party` WHERE `owner_agent_party_id` = ".(int) $this->partner->party_id);
			$this->counts['customers'] = (int) $db->loadResult();

			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `sales_partner_id` = ".(int) $this->partner->id);
			$this->counts['quotes'] = (int) $db->loadResult();

			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_order` WHERE `sales_partner_id` = ".(int) $this->partner->id." AND ".ConfigboxCommerce2Provisional::sqlVisible());
			$this->counts['orders'] = (int) $db->loadResult();

			$texts = array(
				'customers' => KText::_('COMMERCE2_PARTNER_LINK_CUSTOMERS', 'Customers of this partner'),
				'quotes'    => KText::_('COMMERCE2_PARTNER_LINK_QUOTES', 'Quotes of this partner'),
				'orders'    => KText::_('COMMERCE2_PARTNER_LINK_ORDERS', 'Orders of this partner'),
			);

			foreach ($texts as $what => $text) {
				$this->listLinks[$what] = array('url' => KLink::getRoute(ConfigboxModelCompany::getFilteredListLink($what, $this->partner), false), 'text' => $text);
			}
		}

		$this->earnings = Commerce2CommissionService::getPartnerTotals((int) $this->partner->id);
		$this->deductions = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Commission\DeductionList::class)->getOfPartner((int) $this->partner->id);
		$this->rates = Commerce2CommissionService::resolveRates($this->partner, 0);
		$this->currency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;

		$base = 'index.php?option=com_configbox&controller=companies';
		$this->urlAddPerson = KLink::getRoute($base.'&task=addPerson', false);
		$this->urlRemovePerson = KLink::getRoute($base.'&task=removePerson', false);
		$this->urlSendWelcome = KLink::getRoute($base.'&task=sendWelcome', false);
		$this->urlResetSignIn = KLink::getRoute($base.'&task=resetPersonSignIn', false);

		// Sign-in security of the people with a shop account: protected or not, never what with.
		$this->signInSecurity = array();
		if (ConfigboxAccountSecurity::isAvailable()) {
			foreach ($this->people as $person) {
				if (!empty($person->shop_user_id)) {
					$this->signInSecurity[] = array(
						'partyId' => (int) $person->party_id,
						'name' => (string) $person->display_name,
						'protected' => ConfigboxAccountSecurity::isProtected((int) $person->shop_user_id),
						// With a passkey only, the password alone may still do
						'asksSecondStep' => \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Customer\AccountSecurity\SignInRequirement::class)->needsSecondStep(ConfigboxAccountSecurity::getPlatformUserId((int) $person->shop_user_id)),
						// Asked for help at sign-in, or was reset and has not set up again
						'waits' => \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Customer\AccountSecurity\Help\SignInHelp::class)->getOpenOf((int) ConfigboxAccountSecurity::getPlatformUserId((int) $person->shop_user_id)) !== null,
					);
				}
			}
		}
		$this->mayResetSignIn = ConfigboxCommerce2ManagerScope::may('security_reset');
		$this->urlSaveMemberMandate = KLink::getRoute($base.'&task=saveMemberMandate', false);
		$this->urlLiftSuspension = KLink::getRoute($base.'&task=liftMemberSuspension', false);
		$this->urlSetPartnerRole = KLink::getRoute($base.'&task=setPartnerRole', false);
		$this->urlSearchAccounts = KLink::getRoute($base.'&task=searchAccounts&output_mode=view_only&format=raw', false);
		$this->urlSummary = KLink::getRoute($base.'&task=summary', false);
		$this->urlCustomerRecord = KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id=', false);
		$this->urlManagerRecord = KLink::getRoute('index.php?option=com_configbox&controller=regionalsalesmanagers&task=edit&id=', false);

		$isPartner = ($this->partner->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER);
		$this->welcomeDraft = $isPartner ? ConfigboxCommerce2PartnerMail::getWelcomeDraft((int) $this->partner->id) : array();

		$this->summaryTexts = array(
			'pickTitle'       => KText::_('COMMERCE2_COMPANY_PICK_TITLE', 'Add a user account to %s'),
			'pickSearch'      => KText::_('COMMERCE2_COMPANY_PICK_SEARCH', 'Search by name, e-mail address, company or city'),
			'pickHint'        => KText::_('COMMERCE2_COMPANY_PICK_HINT', 'These are the registered shop accounts. Whoever you add signs in for this company from then on - a person belongs to one company at a time.'),
			'pickNewest'      => KText::_('COMMERCE2_COMPANY_PICK_NEWEST', 'The newest accounts - type to search all of them.'),
			'pickNone'        => KText::_('COMMERCE2_COMPANY_PICK_NONE', 'No shop account matches. The person has to register in the shop first.'),
			'pickAdd'         => KText::_('COMMERCE2_COMPANY_PICK_ADD', 'Add'),
			'pickMember'      => KText::_('COMMERCE2_COMPANY_PICK_MEMBER', 'Already signs in for this company'),
			'pickElsewhere'   => KText::_('COMMERCE2_COMPANY_PICK_ELSEWHERE_SIGNS_IN', 'Signs in for %s'),
			'pickMove'        => KText::_('COMMERCE2_COMPANY_PICK_MOVE', 'Move here'),
			'pickMoveTitle'   => KText::_('COMMERCE2_COMPANY_PICK_MOVE_TITLE', 'Takes this person out of %s and adds them to this company.'),
			'welcomeTitle'    => KText::_('COMMERCE2_PARTNER_WELCOME_DIALOG_TITLE', 'Welcome e-mail to %s'),
			'welcomeTo'       => KText::_('COMMERCE2_PARTNER_WELCOME_TO', 'Goes to'),
			'welcomeCc'       => KText::_('COMMERCE2_PARTNER_WELCOME_CC', 'Copy to'),
			'welcomeCcHint'   => KText::_('COMMERCE2_PARTNER_WELCOME_CC_HINT', 'Optional. Anybody else who should get this e-mail - several addresses separated by commas.'),
			'welcomeCcInvalid' => KText::_('COMMERCE2_PARTNER_CC_INVALID', '%s is not an e-mail address. Separate several addresses with commas.'),
			'welcomeSubject'  => KText::_('COMMERCE2_PARTNER_WELCOME_SUBJECT', 'Subject'),
			'welcomeBody'     => KText::_('COMMERCE2_PARTNER_WELCOME_BODY', 'Text'),
			'welcomeHint'     => KText::_('COMMERCE2_PARTNER_WELCOME_DIALOG_HINT', 'This is the prepared text with this company filled in. What you change here goes out with this one e-mail only - the prepared text is kept in Settings, under Sales partners.'),
			'welcomeNobody'   => KText::_('COMMERCE2_PARTNER_WELCOME_NOBODY', 'There is nobody to send it to. Give the company an e-mail address, or add somebody who signs in for it.'),
			'welcomeSend'     => KText::_('COMMERCE2_PARTNER_WELCOME_SEND_NOW', 'Send e-mail'),
			'memberTitle'     => KText::_('COMMERCE2_COMPANY_MEMBER_FORM_EDIT', 'Change what %s may do'),
			'memberHint'      => KText::_('COMMERCE2_COMPANY_MEMBER_FORM_EDIT_HINT', 'Their role, their limits and whether they may set up AI agents. A company account always keeps at least one administrator.'),
			'memberRole'      => KText::_('COMMERCE2_COMPANY_ROLE', 'Role'),
			'memberRoles'     => ConfigboxCommerce2Mandate::getRoles(),
			'memberLimit'     => KText::_('COMMERCE2_COMPANY_LIMIT_ORDER', 'Per order, net'),
			'memberMonth'     => KText::_('COMMERCE2_COMPANY_LIMIT_MONTH', 'Per month, net'),
			'memberNoLimit'   => KText::_('COMMERCE2_COMPANY_LIMIT_EMPTY_HINT', 'Leave empty for no limit.'),
			'memberAgents'    => KText::_('COMMERCE2_COMPANY_AGENTS_ALLOWED', 'May set up AI agents'),
			'memberAgentsYes' => KText::_('COMMERCE2_COMPANY_AGENTS_ALLOWED_YES', 'Allowed'),
			'memberAgentsNo'  => KText::_('COMMERCE2_COMPANY_AGENTS_ALLOWED_NO', 'Not allowed'),
			'currency'        => $this->currency,
			'save'            => KText::_('Save'),
			'cancel'          => KText::_('Cancel'),
			'close'           => KText::_('Close'),
			'failed'          => KText::_('COMMERCE2_COMPANY_ACTION_FAILED', 'That did not work - the server did not answer as expected. Reload the page and try again.'),
			'resetTitle'      => KText::_('SIGNIN_RESET_TITLE', 'Reset sign-in: %s'),
			'resetText'       => KText::_('SIGNIN_RESET_CUSTOMER_TEXT', 'The old passkeys, the app and the backup codes stop working. The customer gets an e-mail with a link that works once, for 24 hours, and only together with the password.'),
			'resetSpoken'     => KText::_('SIGNIN_RESET_SPOKEN', 'I have spoken to %s'),
			'resetSpokenText' => KText::_('SIGNIN_RESET_SURE_TEXT', 'Speak in person, or call a number you already know. Do not trust an e-mail or a number sent with the request.'),
			'resetStolen'     => KText::_('SIGNIN_RESET_STOLEN', 'The device was stolen'),
			'resetStolenText' => KText::_('SIGNIN_RESET_STOLEN_CUSTOMER', 'Also signs the customer out everywhere and pauses their keys and connected apps.'),
			'resetReason'     => KText::_('SIGNIN_RESET_REASON', 'Reason'),
			'resetConfirm'    => KText::_('SIGNIN_RESET_BUTTON', 'Reset and send link'),
		);
	}

	/**
	 * The summary card of a company as it is now - what a task done in the card answers with.
	 *
	 * @param int $companyId
	 * @return string HTML, empty when there is no such company
	 */
	public function getSummaryHtml($companyId) {

		ConfigboxCommerce2Partner::flushCache();
		$this->prepareSummary($companyId);

		if (!$this->partner) {
			return '';
		}

		return $this->getViewOutput('summary');
	}

}
