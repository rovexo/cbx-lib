<?php

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Kernel;

/**
 * Magento's platform class from before the contracts. It answers what the Magento host (Rovexo\Cbx\Host\MagentoHost in the
 * module) does not bring yet: a method that is deleted here is answered by the host's contract from then on (OldPlatform).
 */
class KenedoPlatformMagento2 extends \Rovexo\CbxCore\Framework\Platform\OldPlatform {

	/**
	 * @var bool True while the module's Host\MagentoHostUsers::authenticate() checks a password for ConfigBox's own sign-in - the module's
	 *           second-step guard on AccountManagement::authenticate() must not refuse that check
	 *           (ConfigBox asks for the second step itself before it signs in).
	 */
	public static $checkingPasswordForConfigbox = false;

	/**
	 * @var bool Read by the module's Host\MagentoAccountSecurity::isOn(). Set to true by the code that guards the platform's OWN sign-in (the module's plugin after AccountManagement::authenticate())
	 *           when it registers the guard. Until then getAccountSecuritySupport() answers false, so
	 *           that nobody sets up a second step which the platform's own login does not ask for. See "Wiring" in docs/technical/com_configbox_account_security.md.
	 */
	public static $signInGuardInstalled = false;
	
	protected $db;

	/**
	 * @var Magento\Framework\App\ObjectManager
	 */
	private $objectManager;

    /**
     * @var Magento\Framework\App\Filesystem\DirectoryList
     */
	private $directoryList;

    /**
     * @var Magento\Framework\Locale\OptionInterface
     */
	private $locale;

    /**
     * @var Magento\Framework\App\State
     */
	private $state;

    /**
     * @var Magento\Store\Model\StoreManagerInterface
     */
	private $storeManager;

    /**
     * @var Magento\Framework\Data\Form\FormKey
     */
	private $formKey;

    /**
     * @var Magento\Backend\Model\UrlInterface
     */
	private $backendUrl;

    /**
     * @var Magento\Framework\UrlInterface
     */
	private $url;

    /**
     * @var Magento\Framework\Module\Dir\Reader
     */
	private $moduleReader;

    /**
     * @var Magento\Framework\View\Asset\Repository
     */
	private $assetRepository;

	/**
	 * @var string[] $errors
	 */
	protected $errors;

	public $scriptDeclarations = array();






	/** @var \Magento\Customer\Model\Session|null */
	protected $customerSession;

	/** @var \Magento\Customer\Api\AccountManagementInterface|null */
	protected $accountManagement;

	/** @var \Magento\Customer\Api\CustomerRepositoryInterface|null */
	protected $customerRepository;

	/**
	 * The STOREFRONT customer session. Magento keeps two identity spaces - backend admin users and
	 * storefront customers - where Joomla and WordPress have one user table, and ConfigBox's
	 * platform-user concept means the customer here. That is not a choice made in this commit; it is
	 * what platformUserIsSuperUser() below already documents ("ConfigBox users map to Magento
	 * customers; no customer is an admin").
	 *
	 * In the adminhtml area this session simply holds no logged-in customer, so the accessors built
	 * on it answer 0/false there - the same values they returned when they were stubs, which is what
	 * keeps the admin callers (adminorders, the chat views, producttransferjob) writing what they
	 * wrote before.
	 *
	 * @return \Magento\Customer\Model\Session
	 */
	protected function getM2CustomerSession() {
		$this->getM2ObjectManager();
		if ($this->customerSession === null) {
			$this->customerSession = $this->getM2ObjectManager()->get('Magento\Customer\Model\Session');
		}
		return $this->customerSession;
	}

	/**
	 * @return \Magento\Customer\Api\AccountManagementInterface
	 */
	protected function getM2AccountManagement() {
		$this->getM2ObjectManager();
		if ($this->accountManagement === null) {
			$this->accountManagement = $this->getM2ObjectManager()->get('Magento\Customer\Api\AccountManagementInterface');
		}
		return $this->accountManagement;
	}

	/**
	 * @return \Magento\Customer\Api\CustomerRepositoryInterface
	 */
	protected function getM2CustomerRepository() {
		$this->getM2ObjectManager();
		if ($this->customerRepository === null) {
			$this->customerRepository = $this->getM2ObjectManager()->get('Magento\Customer\Api\CustomerRepositoryInterface');
		}
		return $this->customerRepository;
	}

	/**
	 * @return \Magento\Framework\Module\Dir\Reader
	 */
	protected function getM2ModuleReader() {
		$this->getM2ObjectManager();
		if ($this->moduleReader === null) {
			$this->moduleReader =  $this->getM2ObjectManager()->get('Magento\Framework\Module\Dir\Reader');
		}
		return $this->moduleReader;
	}

	/**
	 * @return \Magento\Framework\App\State
	 */
	protected function getM2State() {
		$this->getM2ObjectManager();
		if ($this->state === null) {
			$this->state =  $this->getM2ObjectManager()->get('Magento\Framework\App\State');
		}
		return $this->state;
    }

	/**
	 * @return \Magento\Store\Model\StoreManagerInterface
	 */
	protected function getM2StoreManager() {
		$this->getM2ObjectManager();
		if ($this->storeManager === null) {
			$this->storeManager = $this->getM2ObjectManager()->get('Magento\Store\Model\StoreManagerInterface');
		}
		return $this->storeManager;
	}

	/**
	 * @return \Magento\Framework\App\Filesystem\DirectoryList
	 */
	protected function getM2DirectoryList() {

		$this->getM2ObjectManager();
		if ($this->directoryList === null) {
			$this->directoryList = $this->getM2ObjectManager()->get('Magento\Framework\App\Filesystem\DirectoryList');
		}
		return $this->directoryList;

	}

	/**
	 * @return \Magento\Framework\UrlInterface
	 */
	protected function getM2Url() {

		$this->getM2ObjectManager();
		if ($this->url === null) {
			$this->url = $this->getM2ObjectManager()->get('Magento\Framework\UrlInterface');
		}
		return $this->url;

	}

	/**
	 * @return \Magento\Framework\UrlInterface
	 */
	protected function getM2BackendUrl() {

		$this->getM2ObjectManager();
		if ($this->backendUrl === null) {
			$this->backendUrl = $this->getM2ObjectManager()->get('Magento\Backend\Model\UrlInterface');
		}
		return $this->backendUrl;

	}

	/**
	 * @return \Magento\Framework\Data\Form\FormKey
	 */
	protected function getM2FormKey() {

		$this->getM2ObjectManager();
		if ($this->formKey === null) {
			$this->formKey = $this->getM2ObjectManager()->get('Magento\Framework\Data\Form\FormKey');
		}
		return $this->formKey;

	}

	/**
	 * @return \Magento\Framework\View\Asset\Repository
	 */
	protected function getM2AssetsRepository() {

		$this->getM2ObjectManager();
		if ($this->assetRepository === null) {
			$this->assetRepository = $this->getM2ObjectManager()->get('Magento\Framework\View\Asset\Repository');
		}
		return $this->assetRepository;

	}

	/**
	 * @return \Magento\Framework\App\ObjectManager
	 */
	protected function getM2ObjectManager() {
		$current = \Magento\Framework\App\ObjectManager::getInstance();
		// Magento can replace its ObjectManager after ConfigBox started: bin/magento boots ConfigBox
		// while it builds its command list (Console/CommandList), and setup:upgrade then runs under a
		// new one. Objects kept from the old one are no longer the ones Magento uses - an area set
		// or emulated on the new State never reached getM2State(), and migrations ran with "Area code
		// is not set". So every getter here starts with this call, and a new instance drops them all.
		if ($this->objectManager !== $current) {
			$this->objectManager = $current;
			foreach (array('customerSession', 'accountManagement', 'customerRepository', 'moduleReader', 'state', 'storeManager', 'directoryList', 'url', 'backendUrl', 'formKey', 'assetRepository') as $property) {
				$this->$property = null;
			}
		}
		return $this->objectManager;
	}

    public function initialize() {
		// Set the option request var like for Joomla, as all is built around that
		if (KRequest::getVar('option') == '') {
			KRequest::setVar('option', 'com_configbox');
		}
	}

    /**
     * Tells how to respond to an HTTP request
     * - 'view_only': Output only the content of the requested view (with nothing wrapping the output)
     * - 'in_html_doc': Output the view's content within a HTML doc (containing nothing but the view content and head data)
     * - 'in_platform_output': Output the view within the platform's output (as in along with the Joomla/WP/M1/M2 page)
     * @return string (view_only, in_html_doc, in_platform_output)
     */
    function getOutputMode() {

        if (KRequest::getString('output_mode')) {
            $outputMode = KRequest::getString('output_mode');
            if (in_array($outputMode, ['view_only', 'in_html_doc', 'in_platform_output'])) {
                return $outputMode;
            }
        }

        if (KRequest::getInt('ajax_sub_view') || KRequest::getString('format') == 'raw' || KRequest::getString('format') == 'json') {
            return 'view_only';
        }

        if (KRequest::getInt('in_modal') == 1 || KRequest::getVar('tmpl') == 'component') {
            return 'in_html_doc';
        }

        return 'in_platform_output';

    }

	
	public function &getDb() {
		if (!$this->db) {
			require_once(dirname(__FILE__).'/database.php');
			$this->db = new KenedoDatabaseMagento2();
		}
		
		return $this->db;
	}
	
	public function redirect($url, $httpCode = 303) {
		// A kernel that catches the ends of tasks takes the redirect as the task's response, and this call does
		// not come back. Otherwise the process ends below, as it always did. @see Kernel::catchesTaskEnds()
		Cbx::get(Kernel::class)->endTaskWithRedirect((string) $url, (int) $httpCode);

		if ($httpCode == 303) {
			$statusString = 'See Other';
		}
		elseif ($httpCode == 301) {
			$statusString = 'Moved Permanently';
		}
		else {
			$statusString = '';
		}
		$this->handOverMessages();
		header('HTTP/1.1 '.$httpCode.' '. $statusString);
		header('Location: '.$url);
		die();
	}

	/**
	 * On the storefront, messages sent with sendSystemMessage() go to the next page in Magento's "mage-messages" cookie, as
	 * Magento's own results do (Magento\Theme\Controller\Result\MessagePlugin): redirect() ends the request before any result is
	 * rendered, so they would wait in the session - and a page served from the full page cache (a product page) never
	 * takes them from there.
	 */
	protected function handOverMessages() {
		try {
			$om = $this->getM2ObjectManager();
			// Magento's admin shows the session's messages when it renders a page: there they stay in the session
			if ((string) $om->get('Magento\Framework\App\State')->getAreaCode() !== 'frontend') {
				return;
			}
			$plugin = $om->get('Magento\Theme\Controller\Result\MessagePlugin');
			$result = $om->get('Magento\Framework\Controller\Result\RedirectFactory')->create();
			$plugin->afterRenderResult($result, $result);
		}
		catch (\Throwable $e) {
			KLog::log('Could not hand the messages over to the next page: '.$e->getMessage(), 'warning');
		}
	}

	/**
	 * @inheritDoc
	 */
	public function endRequest($code = 0) {
		// A kernel that catches the ends of tasks takes what the task echoed as its whole response, and this call
		// does not come back. Otherwise the process ends below, as it always did. @see Kernel::catchesTaskEnds()
		Cbx::get(Kernel::class)->endTaskWithOutput();

		$this->sendDocumentMimeType();
		exit($code);
	}

	

	

	
	
	



public function autoload($className, $classPath) {
		include_once($classPath);
	}


	public function triggerEvent($eventName, $data) {
		return array(true);
	}

	public function raiseError($errorCode, $errorMessage) {
		die($errorCode . ' - '.$errorMessage);
	}







	/**
	 * The Content-Type header for a raw answer (Joomla's document does this for its raw formats). Until
	 * 2026-12-13 the type was only recorded, so the REST API's JSON and problem+json, openapi.json, OAuth
	 * and .well-known discovery and punchout XML all went out as text/html.
	 *
	 * @return void
	 */
	protected function sendDocumentMimeType() {
		$mime = (string) ($GLOBALS['document']['mimetype'] ?? '');
		if ($mime === '' || headers_sent()) {
			return;
		}
		$textual = (strpos($mime, 'text/') === 0 || preg_match('#[/+](json|xml)$#', $mime));
		header('Content-Type: '.$mime.($textual ? '; charset=utf-8' : ''));
	}







	protected function setErrors($errors) {
		if (is_array($errors) && count($errors)) {
			$this->errors = array_merge((array)$this->errors,$errors);
		}
	}

	public function getErrors() {
		return $this->errors;
	}

	/**
	 * Magento keeps the language of an account as the customer's store view (customer_entity.store_id): Magento's
	 * own e-mails to the customer are in that store view's language. The store view of the customer's website
	 * whose locale (general/locale/code) is the tag - or else has the same language - becomes theirs. Where no
	 * store view speaks it, nothing changes: Magento has no language beside its store views.
	 *
	 * @param int $userId Magento customer id
	 * @param string $languageTag e.g. de-DE
	 * @return bool|null true when the store view was changed, false when it already was that one, NULL where no
	 *                   store view of the customer's website has that language (or the customer is unknown)
	 */


	public function renderOutput(&$output) {

    	if ($this->getOutputMode() == 'view_only') {
            require(__DIR__.'/tmpl/raw.php');
            return;
	    }
    	elseif ($this->getOutputMode() == 'in_html_doc') {
            require(__DIR__.'/tmpl/component.php');
        }
    	else {
            require(__DIR__.'/tmpl/raw.php');
	    }

	}

	/**
	 * M2 discourages ob_start, we love it though. Moving call to lib
	 * @param string $output
	 * @return string
	 */
	public function getRenderedOutput(&$output) {
		ob_start();
		$this->renderOutput($output);
		return ob_get_clean();
	}





































	// ConfigBox users map to Magento customers; no customer is an admin, so the
	// test-automation endpoint stays closed on this platform.

    /**
     * A bridge for old theme copies, nothing more: a store theme's own copy of the module's assets.phtml from before the
     * page moved to the module reads $headScriptDeclarations and $bodyScriptDeclarations here (its branch for Magento's CSP
     * renderer loops over them). Both answer with the lists of the module's MagentoDocument, read only: a value written
     * into them is not printed. New code asks Document; see bc-magento-page.
     *
     * @param string $name
     * @return mixed
     */
    public function __get($name) {
        if ($name === 'headScriptDeclarations') {
            return Cbx::get(\Rovexo\CbxCore\Framework\Platform\Document::class)->getHeadScriptDeclarations();
        }
        if ($name === 'bodyScriptDeclarations') {
            return Cbx::get(\Rovexo\CbxCore\Framework\Platform\Document::class)->getBodyScriptDeclarations();
        }
        trigger_error('Undefined property: '.static::class.'::$'.$name, E_USER_WARNING);
        return null;
    }

    /** @param string $name */
    public function __isset($name) {
        return $name === 'headScriptDeclarations' || $name === 'bodyScriptDeclarations';
    }

    /** The page's head scripts, printed by the module's MagentoDocument: kept here for templates that call the platform. */
    public function renderHeadScriptDeclarations() {
        Cbx::get(\Rovexo\CbxCore\Framework\Platform\Document::class)->renderHeadScriptDeclarations();
    }

    public function renderBodyScriptDeclarations() {
        Cbx::get(\Rovexo\CbxCore\Framework\Platform\Document::class)->renderBodyScriptDeclarations();
    }

    public function renderStyleSheetLinks() {
        Cbx::get(\Rovexo\CbxCore\Framework\Platform\Document::class)->renderStyleSheetLinks();
    }

    public function renderStyleDeclarations() {
        Cbx::get(\Rovexo\CbxCore\Framework\Platform\Document::class)->renderStyleDeclarations();
    }

    public function echoOutput($output) {
		$this->sendDocumentMimeType();
		echo $output;
		exit();
    }


	// Requests are handled by admin users only. The customer attribute "ConfigBox permissions" (cbx_permissions) gives
	// no right; it is read once, for the update's notice
	// (Sales\Approvals\Recipients\CustomersToStaff).
	// @see docs/technical/com_configbox_approvals.md, "Magento 2"

	// ================================================================================================
	// CBX's permissions in Magento's admin roles
	// ================================================================================================

	// ================================================================================================
	// Store setup (dashboard checklist). No website groups on Magento, by decision: a customer belongs to exactly ONE customer
	// group, and ConfigBox uses that group for prices (a company's "Customer Group", group prices, prices on request), so
	// putting accounts into a "customers" / "partners" group would replace the group their prices hang on. Back-office access
	// is Magento's admin roles with the ConfigBox ACL resources. The module registers no HostGroups, so the checklist and the
	// group actions leave groups out. Nor menu items: Magento has no generic storefront menu (the top menu is the category
	// tree, the header links are layout blocks), so the module registers no StorefrontMenu either; the partner and customer
	// areas are reached from the header's account links and ConfigBox's own pages.
	// @see docs/technical/com_configbox_setup_checklist.md ("What a platform implements")
	// ================================================================================================

	// Account security (second sign-in step, passkeys) is the module's Host\MagentoAccountSecurity.

}
