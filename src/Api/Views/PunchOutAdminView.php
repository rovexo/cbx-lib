<?php

namespace Rovexo\CbxCore\Api\Views;

use ConfigboxCommerce2ManagerScope;
use ConfigboxOauthHelper;
use ConfigboxPunchoutDocuments;
use ConfigboxPunchoutHelper;
use ConfigboxPunchoutOrderHelper;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Api\Controllers\PunchOutAdminController as ConfigboxControllerPunchoutadmin;
use Rovexo\CbxCore\Api\Views\PunchOutAdminView as ConfigboxViewPunchoutadmin;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function is_array;
use function rtrim;

/**
 * ConfigboxViewPunchoutadmin - the back office's "PunchOut and purchase orders".
 *
 * @see ConfigboxControllerPunchoutadmin
 */
#[LegacyName('ConfigboxViewPunchoutadmin')]
class PunchOutAdminView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'punchoutadmin';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'punchoutadmin';

	/** @var array ConfigboxPunchoutHelper::getNetworkSettings() */
	public $network = array();

	/** @var object[] every PunchOut account, with customer_email and its settings */
	public $accounts = array();

	/** @var int The account whose settings are open (account_id) */
	public $openAccountId = 0;

	/** @var object[] purchase orders received, newest first */
	public $requests = array();

	/** @var object[] documents sent back, newest first */
	public $documents = array();

	/** @var string[] document type => label */
	public $documentTypes = array();

	/** @var bool Whether purchase orders are taken at all (Commerce 2 owns the checkout) */
	public $takesOrders = false;

	/** @var bool A regional sales manager sees the lists, not the settings */
	public $mayChange = true;

	public $urlSelf = '';
	public $urlSaveNetwork = '';
	public $urlSaveAccount = '';
	public $urlSendTest = '';
	public $urlRetry = '';
	public $urlSystems = '';
	public $urlCreateAccount = '';
	public $urlRevokeAccount = '';
	public $urlNewSecret = '';
	public $urlSearchCustomers = '';

	/**
	 * A secret just made (New PunchOut account or New secret), for this one rendering - then forgotten.
	 *
	 * @var array|null occasion (created|renewed), id, protocol, identity, secret, previousUntil
	 */
	public $newSecret = null;

	/** @var array|null ConfigboxPunchoutHelper::getHandOff() for $newSecret */
	public $handOff = null;

	/** @var bool Whether accounts can be made at all (ConfigboxPunchoutHelper::isAvailable()) */
	public $canCreate = false;

	/** @var array<int, int> account id => hours the old secret may keep working, offered by New secret */
	public $overlapChoices = array();

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/apiUsage::initApiUsageOnce';
		$calls[] = 'configbox/punchoutAdmin::initOnce';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/punchoutAdmin::initEach';
		return $calls;
	}
	public $endpointCxml = '';
	public $endpointOci = '';
	public $endpointSecureOci = '';

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('PUNCHOUT_ADMIN_TITLE', 'PunchOut and purchase orders');
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cb-punchout-admin-view';
		return $classes;
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		$this->network = ConfigboxPunchoutHelper::getNetworkSettings();
		$this->openAccountId = KRequest::getInt('account_id', 0);
		$this->takesOrders = ConfigboxPunchoutHelper::takesPurchaseOrders();
		$this->mayChange = (ConfigboxCommerce2ManagerScope::isRestricted() == false);
		$this->documentTypes = ConfigboxPunchoutDocuments::getTypeLabels();

		$db = KenedoPlatform::getDb();
		$db->setQuery("
			SELECT a.*, u.`billing_email` AS `customer_email`, u.`billing_company_name` AS `customer_company`
			FROM `#__cbx_punchout_account` AS a
			LEFT JOIN `#__cbx_users` AS u ON u.`id` = a.`cb_user_id`
			ORDER BY a.`published` DESC, a.`id` DESC");
		$this->accounts = (array) $db->loadObjectList();

		// The system access each account belongs to, if a customer set it up through one.
		$accessByAccount = array();
		foreach (ConfigboxPunchoutHelper::listAccounts() as $listed) {
			if ($listed['systemAccessId']) {
				$accessByAccount[$listed['id']] = $listed['systemAccessName'];
			}
		}

		foreach ($this->accounts as $account) {
			$account->system_access_name = isset($accessByAccount[(int) $account->id]) ? $accessByAccount[(int) $account->id] : null;
			$account->has_outbound_secret = ((string) $account->outbound_secret !== '');
			$account->wanted_documents = ConfigboxPunchoutDocuments::getWantedTypes($account);
			unset($account->secret_hash, $account->secret_prev_hash, $account->outbound_secret);
		}

		$this->requests = ConfigboxPunchoutOrderHelper::getOrderRequests(0, 50);
		$this->documents = ConfigboxPunchoutDocuments::getLog(0, 50);

		$issuer = rtrim(ConfigboxOauthHelper::getIssuer(), '/');
		$this->endpointCxml = $issuer.'/cbx-api/punchout/cxml';
		$this->endpointOci = $issuer.'/cbx-api/punchout/oci';
		$this->endpointSecureOci = $issuer.'/cbx-api/punchout/secureOci';

		$base = 'index.php?option=com_configbox&controller=punchoutadmin';
		$this->urlSelf = KLink::getRoute($base, false);
		$this->urlSaveNetwork = KLink::getRoute($base.'&task=saveNetwork', false);
		$this->urlSaveAccount = KLink::getRoute($base.'&task=saveAccount', false);
		$this->urlSendTest = KLink::getRoute($base.'&task=sendTest', false);
		$this->urlRetry = KLink::getRoute($base.'&task=retry', false);
		$this->urlSystems = KLink::getRoute('index.php?option=com_configbox&controller=machineaccesses', false);
		$this->urlCreateAccount = KLink::getRoute($base.'&task=createAccount', false);
		$this->urlRevokeAccount = KLink::getRoute($base.'&task=revokeAccount', false);
		$this->urlNewSecret = KLink::getRoute($base.'&task=newSecret', false);
		$this->urlSearchCustomers = KLink::getRoute($base.'&task=searchCustomers&output_mode=view_only', false);

		$this->canCreate = ConfigboxPunchoutHelper::isAvailable();
		$this->overlapChoices = array(0, 1, 24, 72, 168);

		// Shown once: taken out of the session here, so a reload no longer has it.
		$parked = KSession::get(ConfigboxPunchoutHelper::FLASH_KEY_NEW_SECRET);
		if (is_array($parked) && !empty($parked['secret'])) {
			KSession::delete(ConfigboxPunchoutHelper::FLASH_KEY_NEW_SECRET);
			$this->newSecret = $parked;
			$this->handOff = ConfigboxPunchoutHelper::getHandOff($parked['protocol'], $parked['identity']);
		}
	}

}
