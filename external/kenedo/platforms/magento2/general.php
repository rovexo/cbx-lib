<?php


class KenedoPlatformMagento2 implements InterfaceKenedoPlatform {

	/**
	 * @var bool True while authenticate() checks a password for ConfigBox's own sign-in - the module's
	 *           second-step guard on AccountManagement::authenticate() must not refuse that check
	 *           (ConfigBox asks for the second step itself before it signs in).
	 */
	public static $checkingPasswordForConfigbox = false;

	/**
	 * @var bool Set to true by the code that guards the platform's OWN sign-in (the module's plugin after AccountManagement::authenticate())
	 *           when it registers the guard. Until then getAccountSecuritySupport() answers false: a
	 *           customer who set up a second step could still sign in on the platform's login with the
	 *           password alone. See "Wiring" in docs/technical/com_configbox_account_security.md.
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

    /**
     * @var string[]
     * @see renderHeadScriptDeclarations, addScriptDeclaration
     */
    public $headScriptDeclarations = array();

    /**
     * @var string[]
     * @see renderBodyScriptDeclarations, addScriptDeclaration
     */
    public $bodyScriptDeclarations = array();

    /**
     * @var string[]
     */
    protected $stylesheetUrls = array();

    /**
     * @var string[]
     */
    protected $inlineStyles = array();

    /**
     * @var string[][] array of arrays with keys 'url', 'type', 'defer' and 'async'
     */
    protected $scriptAssets = array();

	/** @var string[] Memo for getConfiguratorPageUrl(), keyed by product id, page id and encoding */
	protected $configuratorPageUrls = array();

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

	protected $memoConnectionData;

	public function getDbConnectionData() {

		if ($this->memoConnectionData === NULL) {

			$objectManager = $this->getM2ObjectManager();
			/**
			 * @var \Magento\Framework\App\ResourceConnection $resource
			 */
			$resource = $objectManager->get('Magento\Framework\App\ResourceConnection');
			$connection = $resource->getConnection('default');
			$config = $connection->getConfig();

			/**
			 * @var \Magento\Framework\App\DeploymentConfig $deploymentConfig
			 */
			$deploymentConfig = $objectManager->get('Magento\Framework\App\DeploymentConfig');
			$prefix = $deploymentConfig->get('db/table_prefix');

			$connection = new stdClass();
			$connection->port = !empty($config['port']) ? $config['port'] : null;
			$connection->socket = !empty($config['unix_socket']) ? $config['unix_socket'] : null;
			$connection->hostname = !empty($config['host']) ? $config['host'] : null;
			$connection->username = $config['username'];
			$connection->password = $config['password'];
			$connection->database = $config['dbname'];
			$connection->prefix = $prefix;

			$this->memoConnectionData = $connection;

		}

		return $this->memoConnectionData;

	}
	
	public function &getDb() {
		if (!$this->db) {
			require_once(dirname(__FILE__).'/database.php');
			$this->db = new KenedoDatabaseMagento2();
		}
		
		return $this->db;
	}
	
	public function redirect($url, $httpCode = 303) {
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
	public function setResponseStatus($code) {
		http_response_code((int) $code);
	}

	/**
	 * @inheritDoc
	 */
	public function setResponseHeader($name, $value) {
		if (!headers_sent()) {
			header((string) $name.': '.(string) $value);
		}
	}

	/**
	 * @inheritDoc
	 */
	public function markResponsePrivate() {
		// Magento decides per page whether its full page cache may keep it, from the page's layout and before the
		// component runs: that is the module's business, not this method's
	}

	/**
	 * @inheritDoc
	 */
	public function endRequest($code = 0) {
		$this->sendDocumentMimeType();
		exit($code);
	}
	/**
	 * Signs the storefront customer out, the way Magento's own customer/account/logout does: the customer
	 * session ends (session id regenerated; the cart's quote and other session data stay with Magento's
	 * rules), and the cookie mage-cache-sessid is deleted - without that, Magento's customer-data JS keeps
	 * the header's "Welcome, <name>" from localStorage on the next page. ConfigBox's own user id for this
	 * session is detached too: Magento keeps the rest of the session, and the next request would otherwise
	 * still be the signed-out customer's ConfigBox user. Nothing happens for a visitor who is not signed in.
	 */
	public function logout() {

		$session = $this->getM2CustomerSession();

		if ($session->isLoggedIn()) {
			$lastCustomerId = $session->getId();
			$session->logout()->setLastCustomerId($lastCustomerId);
		}

		KSession::delete('user_id', 'com_configbox');

		$this->dropPrivateContentCookie();
		$this->dropPageCacheContext(false);

	}

	/**
	 * Deletes Magento's mage-cache-sessid cookie, so the browser reloads its private content (the
	 * header greeting, the mini cart) for whoever is signed in now. Magento's own LoginPost and Logout
	 * controllers do the same; without it a sign-in or sign-out made by ConfigBox - mid-page, by XHR -
	 * left the header showing the previous visitor until something else invalidated it.
	 */
	/**
	 * Makes this response replace Magento's X-Magento-Vary cookie, so the next page is not taken from the page
	 * cache for the visitor kind of before. The cookie names the kind of visitor (signed in, customer group,
	 * ConfigBox's price gate and buying options) and is written at the end of every response from the HTTP
	 * context, which was filled at the START of the request - for a sign-in or sign-out made by ConfigBox
	 * mid-page, by XHR, that is the visitor of before. The next full page then came from the cache as a guest's
	 * (the "Sign In" link, the guest's prices and buttons) for somebody signed in, or the other way round.
	 *
	 * A page requested WITHOUT the cookie is looked up under the key of a guest: guests take their own values
	 * as the defaults (the module's Observer\BuyingOptionsContext, PricesOnRequestContext), so their pages are
	 * cached without any vary. So:
	 *  - signed out: the cookie goes (with the context empty Magento deletes it, PageCache HttpPlugin
	 *    sendVary()); the next page is a guest's, which is right.
	 *  - signed in: the cookie must NOT just go, or the next page is the guest's from the cache. It gets a
	 *    value no page is cached under (context cbx_signed_in, which no request sets); the next page misses the
	 *    cache, is rendered for whoever is signed in, and sets the right one. Magento's own LoginPost gets the
	 *    same from the page it redirects to, which the page cache never serves.
	 *
	 * @param bool $signedIn Whether this was a sign-in (true) or a sign-out (false)
	 */
	protected function dropPageCacheContext($signedIn = false) {
		try {
			/** @var \Magento\Framework\App\Http\Context $context */
			$context = $this->getM2ObjectManager()->get('Magento\Framework\App\Http\Context');
			foreach (array_keys((array) $context->getData()) as $name) {
				$context->unsValue($name);
			}
			// And now, for an answer that leaves without Magento's response object (ConfigBox's XHR answers)
			$cookies = $this->getM2ObjectManager()->get('Magento\Framework\Stdlib\Cookie\PhpCookieManager');
			$factory = $this->getM2ObjectManager()->get('Magento\Framework\Stdlib\Cookie\CookieMetadataFactory');
			if ($signedIn) {
				$context->setValue('cbx_signed_in', '1', '0');
				$metadata = $factory->createSensitiveCookieMetadata(array(
					\Magento\Framework\Stdlib\Cookie\CookieMetadata::KEY_DURATION => (int) $this->getM2ObjectManager()->get('Magento\Framework\Session\Config\ConfigInterface')->getCookieLifetime(),
					\Magento\Framework\Stdlib\Cookie\CookieMetadata::KEY_SAME_SITE => 'Lax',
				))->setPath('/');
				$cookies->setSensitiveCookie('X-Magento-Vary', (string) $context->getVaryString(), $metadata);
			}
			elseif ($cookies->getCookie('X-Magento-Vary')) {
				$metadata = $factory->createCookieMetadata();
				$metadata->setPath('/');
				$cookies->deleteCookie('X-Magento-Vary', $metadata);
			}
		}
		catch (\Throwable $e) {
			KLog::log('Could not reset Magento\'s page cache context after a sign-in or sign-out: '.$e->getMessage(), 'warning');
		}
	}

	protected function dropPrivateContentCookie() {
		try {
			$om = $this->getM2ObjectManager();
			/** @var \Magento\Framework\Stdlib\Cookie\PhpCookieManager $cookies */
			$cookies = $om->get('Magento\Framework\Stdlib\Cookie\PhpCookieManager');
			$factory = $om->get('Magento\Framework\Stdlib\Cookie\CookieMetadataFactory');
			if ($cookies->getCookie('mage-cache-sessid')) {
				$metadata = $factory->createCookieMetadata();
				$metadata->setPath('/');
				$cookies->deleteCookie('mage-cache-sessid', $metadata);
			}
			// And make the next page reload every section. Dropping mage-cache-sessid alone is not enough:
			// customer-data.js keeps what its storage holds and reloads only sections that sections.xml
			// says a POST touched - which it learns from Magento's jQuery ajaxComplete, and ConfigBox signs
			// in through its own jQuery. So the header kept greeting a guest after a ConfigBox sign-in.
			// section_data_clean is the cookie customer-data.js reads on start for exactly this.
			$public = $factory->createPublicCookieMetadata();
			$public->setPath('/');
			$public->setDuration(3600);
			$public->setHttpOnly(false);
			// A word, not '1': the script reads the cookie through jquery-storageapi, which makes '1' the
			// number 1, and underscore's isEmpty() calls every number empty (Magento writes a store code).
			$cookies->setPublicCookie('section_data_clean', 'cbx-sign-in', $public);
		}
		catch (\Throwable $e) {
			KLog::log('Could not delete the cookie mage-cache-sessid: '.$e->getMessage(), 'warning');
		}
	}

	protected $memoGetApplicationVersion;

	/**
	 * @inheritDoc
	 */
	public function getApplicationVersion() {

		// The release version, as the Joomla manifest's <version> and the WordPress plugin header carry
		// theirs: the module's composer.json "version". NOT module.xml's setup_version - that is the
		// schema version Magento records in setup_module, unchanged since 3.5.1 and never meant to follow
		// releases. Then composer's own record of the installed package (a production install from a
		// tag carries no "version" field), and only last setup_version.
		if ($this->memoGetApplicationVersion == NULL) {
			$version = '';
			try {
				$moduleDir = \Magento\Framework\App\ObjectManager::getInstance()
					->get('Magento\Framework\Component\ComponentRegistrar')
					->getPath(\Magento\Framework\Component\ComponentRegistrar::MODULE, 'Rovexo_Cbx');
				$composerFile = $moduleDir ? $moduleDir.'/composer.json' : '';
				if ($composerFile && is_file($composerFile)) {
					$composer = json_decode((string) file_get_contents($composerFile), true);
					$version = (is_array($composer) && !empty($composer['version'])) ? (string) $composer['version'] : '';
				}
				if ($version === '' && class_exists('Composer\InstalledVersions') && \Composer\InstalledVersions::isInstalled('rovexo/cbx-magento')) {
					$version = (string) \Composer\InstalledVersions::getPrettyVersion('rovexo/cbx-magento');
					// A branch checkout says dev-master or similar: no release number
					if (!preg_match('/^v?\d+\.\d+/', $version)) {
						$version = '';
					}
					$version = ltrim($version, 'v');
				}
			}
			catch (\Throwable $e) {
				$version = '';
			}
			if ($version === '') {
				$moduleInfo = \Magento\Framework\App\ObjectManager::getInstance()->get('Magento\Framework\Module\ModuleList')->getOne('Rovexo_Cbx');
				$version = (string) $moduleInfo['setup_version'];
			}
			$this->memoGetApplicationVersion = $version;
		}

		return $this->memoGetApplicationVersion;
	}

	/**
	 * Verify a storefront customer's credentials. NO SESSION CHANGE - that is login()'s job, and the
	 * split matters: the OAuth consent flow checks credentials before it decides whether to sign the
	 * visitor in, and ConfigboxControllerTestautomation checks them per request while deliberately
	 * creating no session at all.
	 *
	 * Delegating to Magento's own AccountManagement rather than comparing hashes here is what buys
	 * the things a hand-rolled check silently loses: the configured hashing algorithm, the
	 * rehash-on-login upgrade path, and - the one that matters on a public endpoint - Magento's
	 * failed-login lockout.
	 *
	 * CATCHES \Throwable, NOT just the invalid-credentials exception. authenticate() dispatches
	 * `customer_customer_authenticated`, so third-party observers run inside it; one of them
	 * throwing must read as "not authenticated", never as a 500 on the login endpoint. (Concretely:
	 * under the CLI the persistent-cart observer throws FailureToSendException because it cannot
	 * delete a cookie. Over HTTP - the only place this is reachable - it does not, but the class of
	 * failure is real.)
	 *
	 * @param string $username The ConfigBox 'username', which is the customer's e-mail address here
	 * @param string $passwordClear
	 * @param string $secretKey Unused - Magento has no equivalent second factor at this seam
	 * @return bool
	 */
	public function authenticate($username, $passwordClear, $secretKey = '') {

		if (trim($username) === '' || $passwordClear === '') {
			return false;
		}

		// The module's second-step guard (a plugin after AccountManagement::authenticate()) lets this
		// check through: ConfigBox's own sign-in asks for the second step itself (see the wiring notes
		// in docs/technical/com_configbox_account_security.md).
		self::$checkingPasswordForConfigbox = true;
		try {
			$this->getM2AccountManagement()->authenticate($username, $passwordClear);
			return true;
		}
		catch (\Throwable $e) {
			return false;
		}
		finally {
			self::$checkingPasswordForConfigbox = false;
		}

	}

	/**
	 * Sign the given customer into the STOREFRONT session. Callers authenticate() first; this method
	 * establishes the identity and does not re-check the password.
	 *
	 * regenerateId() is not optional. Magento's own LoginPost controller regenerates after
	 * setCustomerDataAsLoggedIn() so that a session id an attacker planted before the login cannot
	 * be used after it; a login path that skips it is a session-fixation hole, and this one is
	 * reachable from the OAuth consent screen.
	 *
	 * @param string $username The customer's e-mail address
	 * @return bool
	 */
	public function login($username) {

		if (trim($username) === '') {
			return false;
		}

		try {
			$customer = $this->getM2CustomerRepository()->get($username);
			$session = $this->getM2CustomerSession();
			$session->setCustomerDataAsLoggedIn($customer);
			$session->regenerateId();
			$this->dropPrivateContentCookie();
			$this->dropPageCacheContext(true);
			// Magento threw the form key away at the sign-in. The page that stays open gets the new one
			// (configbox/m2, on cbLogin), and the next one must not invent another.
			if (class_exists('Rovexo\\Cbx\\Model\\FormKeyCookie')) {
				$this->getM2ObjectManager()->get('Rovexo\\Cbx\\Model\\FormKeyCookie')->share();
			}
			return true;
		}
		catch (\Throwable $e) {
			return false;
		}

	}

	/**
	 * A message for the next page the visitor sees, through Magento's message manager (the storefront's
	 * and the admin's message block show it, also after a redirect). Joomla's types map onto Magento's:
	 * error, warning, notice; anything else - Joomla's default 'message' - is a success message.
	 * Magento escapes a plain message when it renders it; one with markup goes as the module's complex message
	 * configboxText, which keeps links and simple emphasis (Rovexo_Cbx::messages/text.phtml).
	 *
	 * Never fatal: on the console, or where Magento keeps no session, the message is dropped (as it
	 * always was here) and the caller goes on.
	 */
	public function sendSystemMessage($text, $type = NULL) {

		if (PHP_SAPI === 'cli' || (string) $text === '') {
			return;
		}

		try {
			/** @var \Magento\Framework\Message\ManagerInterface $messages */
			$messages = $this->getM2ObjectManager()->get('Magento\Framework\Message\ManagerInterface');

			// A message with markup (a link to the record it is about) goes as the module's complex message
			// configboxText, whose template keeps links and simple emphasis: Magento escapes a plain one whole.
			if (strpos((string) $text, '<') !== false) {
				$data = array('text' => (string) $text);
				switch ((string) $type) {
					case 'error':
						$messages->addComplexErrorMessage('configboxText', $data);
						break;
					case 'warning':
						$messages->addComplexWarningMessage('configboxText', $data);
						break;
					case 'notice':
						$messages->addComplexNoticeMessage('configboxText', $data);
						break;
					default:
						$messages->addComplexSuccessMessage('configboxText', $data);
				}
				return;
			}

			switch ((string) $type) {
				case 'error':
					$messages->addErrorMessage((string) $text);
					break;
				case 'warning':
					$messages->addWarningMessage((string) $text);
					break;
				case 'notice':
					$messages->addNoticeMessage((string) $text);
					break;
				default:
					$messages->addSuccessMessage((string) $text);
			}
		}
		catch (\Throwable $e) {
			KLog::log('sendSystemMessage on Magento failed: ' . $e->getMessage(), 'warning');
		}
	}

	public function getVersionShort() {
		$productMetadata = $this->getM2ObjectManager()->get('Magento\Framework\App\ProductMetadataInterface');
		$version = $productMetadata->getVersion();
		return $version;
	}

	public function getDebug() {
		return false;
	}

	/** @deprecated since 3.8.97 - getSiteTimezoneName() */
	public function getConfigOffset() {
		return $this->getSiteTimezoneName();
	}

	/** Stores > Configuration > General > Web > Search Engine Optimization > Use Web Server Rewrites. */
	public function isUrlRewritingOn() {

		try {
			return (bool) $this->getM2ObjectManager()->get('Magento\Framework\App\Config\ScopeConfigInterface')
				->isSetFlag('web/seo/use_rewrites', \Magento\Store\Model\ScopeInterface::SCOPE_STORE);
		}
		catch (\Throwable $e) {
			return NULL;
		}
	}

	/**
	 * Where the development licence mock answers, below the site's URL. Magento serves only pub/, so the
	 * component's build/licence-mock/server.php cannot be called directly: the dev site's customization
	 * module includes it (Rovexo_CbxCustomizations, Controller/Index/Index.php). No shop has that route.
	 *
	 * @return string
	 */
	public function getLicenceMockPath() {
		return '/cbxlicencemock/index/index?p=';
	}

	/**
	 * Where the development AI provider mock answers, below the site's URL - for the same reason as
	 * getLicenceMockPath(): the dev site's customization module includes build/ai-mock/server.php. No shop
	 * has that route; the gateway uses the mock only on development hosts with ai_provider_mock on.
	 *
	 * @return string
	 */
	public function getAiMockPath() {
		return '/cbxaimock/index/index?p=';
	}

	/**
	 * Where the development VIES mock answers, below the site's URL - for the same reason as getLicenceMockPath():
	 * the dev site's customization module includes build/vies-mock/server.php. No shop has that route; the VIES
	 * provider uses the mock only on development hosts.
	 *
	 * @return string
	 */
	public function getViesMockPath() {
		return '/cbxviesmock/index/index?p=/check-vat-number';
	}

	/**
	 * Where the test automation's unguarded fixture servers (the webhook receiver, the key set, the REST
	 * fixture) answer, below the site's URL, followed by their task. Magento refuses a POST without its
	 * form key before ConfigBox sees it, so a webhook could not reach the receiver; the dev site's
	 * customization module serves them on a route of its own. No shop has that route, and the test
	 * automation controller is absent from release packages.
	 *
	 * @return string
	 */
	public function getTestReceiverPath() {
		return '/cbxtestreceiver/index/index?';
	}

	/**
	 * The store's time zone (Stores > Configuration > General > Locale Options > Timezone,
	 * general/locale/timezone, read in the scope of the current store view). ConfigBox stores times in
	 * UTC and shows them in the reader's zone; this is the site's. Magento has no per-customer time zone.
	 * 'UTC' when the setting is empty or not a zone PHP knows.
	 *
	 * @return string
	 */
	public function getSiteTimezoneName() {

		static $memo = NULL;

		if ($memo !== NULL) {
			return $memo;
		}

		try {
			$zone = (string) $this->getM2ObjectManager()->get('Magento\Framework\App\Config\ScopeConfigInterface')
				->getValue('general/locale/timezone', \Magento\Store\Model\ScopeInterface::SCOPE_STORE);
			if ($zone !== '') {
				new \DateTimeZone($zone);
				return $memo = $zone;
			}
		}
		catch (\Throwable $e) {
			KLog::log('Could not read the store time zone, using UTC: '.$e->getMessage(), 'warning');
		}

		return $memo = 'UTC';
	}

	/**
	 * The sender CBX mails fall back to while Store information has no sales address or name: the store's
	 * "General Contact" (Stores > Configuration > General > Store Email Addresses), as WordPress falls back
	 * to the site's name and admin address.
	 *
	 * @return string
	 */
	public function getMailerFromName() {
		return $this->getStoreEmailIdentity('name');
	}

	/**
	 * The store's name (Stores > Configuration > General > Store Information > Store Name, else the store view's
	 * name) - what the setup assistant proposes as the store's name while Store information has none
	 * (InterfaceKenedoPlatform::getSiteName()).
	 *
	 * @return string
	 */
	public function getSiteName() {
		try {
			$name = $this->getM2ObjectManager()->get('Magento\Framework\App\Config\ScopeConfigInterface')
				->getValue('general/store_information/name', \Magento\Store\Model\ScopeInterface::SCOPE_STORE);
			if (trim((string) $name) !== '') {
				return trim((string) $name);
			}
			return trim((string) $this->getM2ObjectManager()->get('Magento\Store\Model\StoreManagerInterface')->getStore()->getFrontendName());
		}
		catch (\Throwable $e) {
			KLog::log('Could not read the store name: '.$e->getMessage(), 'warning');
			return '';
		}
	}

	/**
	 * @see getMailerFromName()
	 * @return string
	 */
	public function getMailerFromEmail() {
		return $this->getStoreEmailIdentity('email');
	}

	/**
	 * @param string $field name or email
	 * @return string
	 */
	protected function getStoreEmailIdentity($field) {
		try {
			$value = $this->getM2ObjectManager()->get('Magento\Framework\App\Config\ScopeConfigInterface')
				->getValue('trans_email/ident_general/'.$field, \Magento\Store\Model\ScopeInterface::SCOPE_STORE);
			return trim((string) $value);
		}
		catch (\Throwable $e) {
			KLog::log('Could not read the store e-mail address: '.$e->getMessage(), 'warning');
			return '';
		}
	}

	public function getTmpPath() {
		$path = $this->getM2DirectoryList()->getPath(\Magento\Framework\App\Filesystem\DirectoryList::TMP);
		if (!is_dir($path)) {
			mkdir($path, 0777, true);
		}
		return $path;
	}

	public function getLogPath() {
        $path = $this->getM2DirectoryList()->getPath(\Magento\Framework\App\Filesystem\DirectoryList::LOG);
        if (!is_dir($path)) {
            mkdir($path, 0777, true);
        }
        return $path;
	}

    /**
     * The language the back office is shown in: the signed-in admin's "Interface Locale", as for Magento's own
     * screens. Where ConfigBox does not have that language of the country (de-AT), the same language of another
     * country (de-DE). Asked for by KText (optional platform method).
     *
     * @return string e.g. de-DE; '' outside the back office, or where ConfigBox has no such language
     */
    public function getBackOfficeLanguageTag() {

		if ($this->isAdminArea() == false) {
			return '';
		}

		// The interface, not Magento\Framework\Locale\Resolver: in the back office it stands for the resolver that
		// knows the admin, the class itself only ever says the store's language.
		$locale = (string) $this->getM2ObjectManager()->get('Magento\Framework\Locale\ResolverInterface')->getLocale();
		$languageTag = str_replace('_', '-', $locale);
		$activeTags = KenedoLanguageHelper::getActiveLanguageTags();

		if ($languageTag === '' || in_array($languageTag, $activeTags)) {
			return $languageTag;
		}

		foreach ($activeTags as $activeTag) {
			if (strtok($activeTag, '-') === strtok($languageTag, '-')) {
				return $activeTag;
			}
		}

		return '';

    }

    public function getLanguageTag() {
		$objectManager = $this->getM2ObjectManager();
		$store = $objectManager->get('Magento\Store\Api\Data\StoreInterface');
		$locale = $store->getLocaleCode();

		if (!$locale) {
			$store = $objectManager->get('Magento\Framework\Locale\Resolver');
			$locale = $store->getLocale();
		}

		if (!$locale) {
			$store = $objectManager->get('Magento\Framework\Locale\Resolver');
			$locale = $store->getDefaultLocale();
		}

		if ($locale) {
			$locale = str_replace('_', '-', $locale);
			return $locale;
		}
		else {
			return null;
		}
    }
	
	public function getLanguageUrlCode($languageTag = NULL) {
		if ($languageTag == NULL) {
			$languageTag = $this->getLanguageTag();
		}

		$languages = $this->getLanguages();

		if (!empty($languages[$languageTag])) {
			return $languages[$languageTag]->urlCode;
		}
		else {
			return NULL;
		}

	}

	public function getDocumentType() {
		return 'html';
	}
	
	public function addScript($path, $type = "text/javascript", $defer = false, $async = false) {
		$GLOBALS['document']['scripts'][$path] = $path;

        $this->scriptAssets[$path] = array(
            'url' => $path,
            'type' => $type,
            'defer' => $defer,
            'async' => $async,
        );

    }

    public function addScriptDeclaration($js, $newTag = false, $toBody = false) {

        if ($toBody) {
            $array =& $this->bodyScriptDeclarations;
        }
        else {
            $array =& $this->headScriptDeclarations;
        }

        if ($newTag) {
            $array[] = $js;
        }
        else {
            if (count($array) == 0) {
                $array[] = $js;
            }
            else {
                end($array);
                $key = key($array);
                $array[$key] .= "\n".$js;
            }
        }

    }
	
	public function addStylesheet($path, $type='text/css', $media = 'all') {
        if (in_array($path, $this->stylesheetUrls) == false) {

            $this->stylesheetUrls[] = $path;
            $GLOBALS['document']['stylesheets'][$path] = $path;

            // The store's custom.css stays behind a stylesheet a later view added (KenedoPlatform::getUrlsWithCustomCssLast())
            if (KenedoPlatform::isCustomCssUrl($path) == false) {
                $this->stylesheetUrls = array_values(KenedoPlatform::getUrlsWithCustomCssLast($this->stylesheetUrls));
                $GLOBALS['document']['stylesheets'] = KenedoPlatform::getUrlsWithCustomCssLast($GLOBALS['document']['stylesheets']);
            }
        }
	}
	
	public function addStyleDeclaration($css) {
		$css = '<style type="text/css">'.$css.'</style>';
		$GLOBALS['document']['styles'][] = $css;

        $this->inlineStyles[] = $css;
	}
	
	public function isAdminArea() {
		if ($this->getM2State()->getAreaCode() == 'adminhtml') {
			return true;
		}

		return false;
	}

	public function isSiteArea() {
        if($this->getM2State()->getAreaCode() == 'frontend') {
            return true;
        }

        return false;
	}

		public function getAdminColorScheme() {
		// The Magento 2 backend theme is light-only — it has no dark mode and gives no light/dark signal.
		// Reporting 'auto' would let prefers-color-scheme darken ConfigBox alone, leaving a dark CB panel
		// inside Magento's permanently light admin chrome. Pin light so the two always match; KenedoView
		// stamps data-bs-theme="light", which also suppresses the OS fallback in admin-theme.css.
		return 'light';
	}

	public function getHostStyleSheetUrls() {

		// The Magento 2 backend theme (Magento/backend) is fixed, so a single admin-side file suffices.
		// The storefront gets one too: Magento sets `html { font-size: 62.5% }` on BOTH areas, so the
		// --cbx-rem correction the admin needs is just as necessary in the configurator and checkout.
		// Site themes are interchangeable, unlike the backend's, so magento2-site.css stays limited to
		// what holds for any Blank/Luma descendant.
		$baseNames = array($this->isAdminArea() ? 'magento2-admin' : 'magento2-site');

		// The native skin - the Magento admin look, kept apart from the fixes in magento2-admin.css.
		if ($this->isAdminArea()) {
			$baseNames[] = 'magento2-admin-native';
		}

		return KenedoPlatform::buildHostStyleSheetUrls($baseNames);

	}

public function autoload($className, $classPath) {
		include_once($classPath);
	}

	public function processContentModifiers($text) {
		return $text;
	}

	public function triggerEvent($eventName, $data) {
		return array(true);
	}

	public function raiseError($errorCode, $errorMessage) {
		die($errorCode . ' - '.$errorMessage);
	}

    public function renderHtmlEditor($dataFieldKey, $content, $width, $height, $cols, $rows) {
        $style = 'width:'.$width.'; height:'.$height;
        return '<textarea name="'.hsc($dataFieldKey).'" class="kenedo-html-editor not-initialized" style="'.$style.'" rows="'.intval($rows).'" cols="'.intval($cols).'">'.hsc($content).'</textarea>';
    }

	/**
	 * Sends through Magento's own mail transport - the one the store's order and account mails take,
	 * so SMTP modules, the "Disable Email Communications" switch and mail logging all apply. Built from
	 * the framework's message classes the way Template\TransportBuilder::prepareMessage() builds a
	 * templated mail; ConfigBox has its body ready, so there is no template.
	 *
	 * Was a stub answering false until 2026-12-12, so no ConfigBox mail left a Magento store at all
	 * (invitations, partner and mandate mails, chat outreach, the user helper's mails).
	 *
	 * @param string          $from           Empty: the store's general contact (trans_email/ident_general)
	 * @param string          $fromName
	 * @param string|string[] $recipient      One address, a comma-separated list or an array
	 * @param string          $subject
	 * @param string          $body
	 * @param bool            $isHtml
	 * @param string|string[] $cc
	 * @param string|string[] $bcc
	 * @param string|string[] $attachmentPath Absolute path(s) of files to attach
	 * @return bool Whether the transport took the message
	 */
	public function sendEmail($from, $fromName, $recipient, $subject, $body, $isHtml = false, $cc = NULL, $bcc = NULL, $attachmentPath = NULL) {

		$addresses = function($value) {
			if ($value === NULL || $value === '' || $value === array()) {
				return array();
			}
			$list = is_array($value) ? $value : explode(',', (string) $value);
			return array_values(array_filter(array_map('trim', $list), function($address) {
				return $address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
			}));
		};

		try {

			$om = $this->getM2ObjectManager();

			if (trim((string) $from) === '') {
				$scopeConfig = $om->get('Magento\Framework\App\Config\ScopeConfigInterface');
				$from = (string) $scopeConfig->getValue('trans_email/ident_general/email', 'store');
				if (trim((string) $fromName) === '') {
					$fromName = (string) $scopeConfig->getValue('trans_email/ident_general/name', 'store');
				}
			}

			$to = $addresses($recipient);

			if (!$to || filter_var(trim((string) $from), FILTER_VALIDATE_EMAIL) === false) {
				KLog::log('Mail "'.$subject.'" not sent: no valid recipient or sender address.', 'error');
				return false;
			}

			$converter = $om->get('Magento\Framework\Mail\AddressConverter');
			$partFactory = $om->get('Magento\Framework\Mail\MimePartInterfaceFactory');

			$parts = array($partFactory->create(array(
				'content' => (string) $body,
				'type' => $isHtml ? \Magento\Framework\Mail\MimeInterface::TYPE_HTML : \Magento\Framework\Mail\MimeInterface::TYPE_TEXT,
			)));

			$files = array();

			foreach ((array) $attachmentPath as $path) {
				if (!is_string($path) || $path === '' || !is_file($path) || !is_readable($path)) {
					continue;
				}
				$file = array(
					'content' => (string) file_get_contents($path),
					'type' => (function_exists('mime_content_type') && mime_content_type($path)) ? mime_content_type($path) : 'application/octet-stream',
					'fileName' => basename($path),
				);
				$files[] = $file;
				$parts[] = $partFactory->create($file + array(
					'disposition' => \Magento\Framework\Mail\MimeInterface::DISPOSITION_ATTACHMENT,
					'encoding' => \Magento\Framework\Mail\MimeInterface::ENCODING_BASE64,
				));
			}

			$messageData = array(
				'body' => $om->get('Magento\Framework\Mail\MimeMessageInterfaceFactory')->create(array('parts' => $parts)),
				'to' => $converter->convertMany($to),
				'from' => array($converter->convert(trim((string) $from), ((string) $fromName !== '') ? (string) $fromName : null)),
				'replyTo' => array($converter->convert(trim((string) $from), ((string) $fromName !== '') ? (string) $fromName : null)),
				'subject' => html_entity_decode((string) $subject, ENT_QUOTES),
			);

			if ($addresses($cc)) {
				$messageData['cc'] = $converter->convertMany($addresses($cc));
			}

			if ($addresses($bcc)) {
				$messageData['bcc'] = $converter->convertMany($addresses($bcc));
			}

			$message = $om->get('Magento\Framework\Mail\EmailMessageInterfaceFactory')->create($messageData);
			$this->keepMailAttachments($message, $files);
			$om->get('Magento\Framework\Mail\TransportInterfaceFactory')->create(array('message' => $message))->sendMessage();

			return true;

		}
		catch (\Throwable $e) {
			KLog::log('Mail "'.$subject.'" could not be sent through Magento: '.$e->getMessage(), 'error');
			return false;
		}

	}

	/**
	 * Puts a mail's attachments back where Magento dropped them: since its mail classes build on Symfony (seen in
	 * 2.4.9), Magento\Framework\Mail\MimeMessage keeps the first text part only and sends a mail without its files,
	 * silently. Does nothing where the message has all its parts (older versions, or one that keeps them again).
	 * Made from the files, not from Magento's parts: those turn a text file into mail text without a name.
	 *
	 * @param object $message Magento\Framework\Mail\EmailMessageInterface
	 * @param array[] $files each with content, type and fileName
	 */
	protected function keepMailAttachments($message, array $files) {

		if (!$files || !method_exists($message, 'getSymfonyMessage')) {
			return;
		}

		$symfonyMessage = $message->getSymfonyMessage();
		$body = $symfonyMessage->getBody();

		if (!$body || $body instanceof \Symfony\Component\Mime\Part\AbstractMultipartPart) {
			return;
		}

		$fileParts = array_map(function($file) {
			return new \Symfony\Component\Mime\Part\DataPart($file['content'], $file['fileName'], $file['type']);
		}, $files);

		$symfonyMessage->setBody(new \Symfony\Component\Mime\Part\Multipart\MixedPart($body, ...$fileParts));
	}

	/** @var string ConfigBox's text for the generator meta tag, '' for none */
	protected $generatorTag = '';

	/** @return string */
	public function getGeneratorTag() {
		return $this->generatorTag;
	}

	/**
	 * Printed by the module's Plugin\Result\GeneratorTag: Magento has rendered the head before a product page's
	 * ConfigBox view sets this.
	 *
	 * @param string $string
	 */
	public function setGeneratorTag($string) {
		$this->generatorTag = (string) $string;
	}

	/**
	 * A configuration's short link: /cbx-api/c/<code>, which the module's router (Controller/Router.php) hands to
	 * ConfigboxControllerC. ConfigboxConfigurationLinks::getShortUrl() needs it here: the endpoint addresses carry the
	 * visitor's form key, which must not go into a link that is shared.
	 *
	 * @param string $code
	 * @return string
	 */
	public function getConfigurationShortLinkUrl($code) {
		// URL_TYPE_LINK, not getUrlBase()'s URL_TYPE_WEB: it carries the store code (/de/), so the link keeps the language
		$base = rtrim((string) $this->getM2StoreManager()->getStore()->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_LINK), '/');
		return $base.'/cbx-api/c/'.rawurlencode((string) $code);
	}

	public function getUrlBase() {
        $baseUrl = $this->getM2StoreManager()->getStore()->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_WEB);
		return rtrim($baseUrl, '/');
	}

	/**
	 * The one address of this installation, whatever store view (and domain) the request is for: the
	 * default store view's. The licence belongs to it - getUrlBase() would give a shop with a domain per
	 * store view another identity on each of them.
	 *
	 * @return string
	 */
	public function getInstallationUrl() {

		$store = $this->getM2StoreManager()->getDefaultStoreView();

		return $store ? rtrim((string) $store->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_WEB), '/') : $this->getUrlBase();
	}

	/**
	 * Whether the page being built may go out of Magento's full-page cache to other visitors: any
	 * storefront GET while the cache is on, except ConfigBox's own pages (configbox/index/index, kept out
	 * of the cache by layout/configbox_index_index.xml - the only ones with plain ConfigBox POST forms).
	 * Such a page must not carry anything of this visitor's session: ConfigboxViewHelper::getAmdLoaderJs()
	 * then leaves the form token out, and configbox/server gets this session's token from the 403
	 * FORM_TOKEN_INVALID of its first request (optional seam).
	 *
	 * Deliberately not LayoutInterface::isCacheable(): it builds the layout, and on ConfigBox's pages the
	 * view runs before loadLayout() - the layout then came out without the non-cacheable block and Magento
	 * cached the visitor's page publicly (with an empty tag its cache cannot even store).
	 *
	 * @return bool
	 */
	public function isPageSharedByCache() {

		if ($this->isAdminArea() || php_sapi_name() === 'cli') {
			return false;
		}

		$om = \Magento\Framework\App\ObjectManager::getInstance();

		try {
			if (!$om->get(\Magento\PageCache\Model\Config::class)->isEnabled()) {
				return false;
			}

			$request = $om->get(\Magento\Framework\App\RequestInterface::class);

			if (!$request->isGet() && !$request->isHead()) {
				return false;
			}

			return $request->getModuleName() !== 'configbox';
		}
		catch (\Throwable $e) {
			// Cannot tell: leave the token out - the page's scripts get it on their first request.
			return true;
		}
	}

	/**
	 * The current store view's home page (with the store code in the address where the store uses one) -
	 * where Log out lands (ConfigboxUserHelper::getSignedInBarHtml(), optional seam). getUrlBase() is the
	 * site's web base, which serves the DEFAULT store view, so a German customer would land in English.
	 *
	 * @return string An absolute URL ending in '/', '' if the store cannot be told
	 */
	public function getStorefrontHomeUrl() {
		try {
			return rtrim((string) $this->getM2StoreManager()->getStore()->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_LINK), '/').'/';
		}
		catch (\Throwable $e) {
			return '';
		}
	}

	public function getUrlBaseAssets() {
		return $this->getUrlBase();
	}

	public function getDocumentBase() {
		return $this->getUrlBase();
	}

	public function setDocumentBase($string) {
		return true;
	}

	/**
	 * Records the media type of what this request answers. It is sent as Content-Type only where the
	 * output leaves raw - echoOutput() and endRequest(), see sendDocumentMimeType(). A page Magento
	 * renders sets no Content-Type of its own (PHP's default text/html applies), so sending it here
	 * would label a wrapped storefront page as JSON whenever a task set the type in the wrong output mode.
	 *
	 * @param string $mime
	 * @return string
	 */
	public function setDocumentMimeType($mime) {
		return $GLOBALS['document']['mimetype'] = (string) $mime;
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

	/**
	 * The title a ConfigBox storefront view asked for. Magento sets its page title from the layout,
	 * after the view has run: the module's storefront controller (Controller/Index/Index) reads this
	 * and hands it to the page config.
	 *
	 * @var string
	 */
	protected $documentTitle = '';

	public function getDocumentTitle() {
		return $this->documentTitle;
	}

	public function setDocumentTitle($string) {
		$this->documentTitle = (string) $string;
	}

	/** Magento's breadcrumbs block belongs to its catalogue pages; ConfigBox views draw their own. */
	public function addToHostBreadcrumb($title, $url = '') {
		return false;
	}

	/** @inheritDoc */
	public function hasProductListPage($listId) {
		return false;
	}

	/** @inheritDoc */
	public function isAddressWordTaken($word, $languageTag, $recordType, $recordId) {
		return false;
	}

	/** @inheritDoc */
	public function setCanonicalUrl($url) {
		// Magento prints its own
	}

	public function setMetaTag($tag,$content) {

	}

	/**
	 * Whether a storefront customer is signed in. Was a KSession flag nothing ever set, because
	 * login() was a stub - so this answered false forever.
	 *
	 * @return bool
	 */
	public function isLoggedIn() {
		try {
			return (bool) $this->getM2CustomerSession()->isLoggedIn();
		}
		catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * The signed-in storefront customer's id, or 0 for a guest - and 0 in the admin area, where the
	 * customer session holds nobody. That last part is what makes this safe to switch on: the admin
	 * callers that write this value into records (ConfigboxControllerAdminorders' invoice
	 * generation, ConfigboxProductTransferJobHelper) keep getting the 0 the stub gave them.
	 *
	 * @return int
	 */
	public function getUserId() {
		try {
			return (int) $this->getM2CustomerSession()->getCustomerId();
		}
		catch (\Throwable $e) {
			return 0;
		}
	}

	/**
	 * @param int|null $userId Magento customer id; defaults to the signed-in one
	 * @return string The customer's e-mail, which is the 'username' everywhere in this platform
	 */
	public function getUserName($userId = NULL) {

		$userId = ($userId === NULL) ? $this->getUserId() : (int) $userId;

		if (!$userId) {
			return '';
		}

		try {
			return (string) $this->getM2CustomerRepository()->getById($userId)->getEmail();
		}
		catch (\Throwable $e) {
			return '';
		}

	}

	/**
	 * The host site's own privacy policy page, absolute - '' when the host has none it can name. Optional for a
	 * platform (ConfigboxPrivacyLinks asks with method_exists()); WordPress names its Settings > Privacy page.
	 *
	 * @return string
	 */
	public function getPrivacyPolicyUrl() {
		return '';
	}

	/**
	 * @param int|null $userId Magento customer id; defaults to the signed-in one
	 * @return string "First Last", '' for a guest or an unknown id
	 */
	public function getUserFullName($userId = NULL) {

		$profile = $this->getUserProfile($userId);

		return trim($profile['first_name'].' '.$profile['last_name']);

	}

	/**
	 * The signed-in customer's name and e-mail AS MAGENTO KEEPS THEM - first and last name apart.
	 *
	 * Not in the KenedoPlatform interface: the interface offers a full name, and
	 * ConfigboxUserHelper splits it on the last space when that is all a platform has. Magento
	 * stores the two fields separately, so handing them over joined and splitting them again
	 * would mangle every "van der Berg" and every double first name. ConfigboxUserHelper::
	 * syncWithPlatformUser() asks for this method when the platform has it and falls back to the
	 * full name otherwise.
	 *
	 * @param int|null $userId Magento customer id; defaults to the signed-in one
	 * @return array{first_name: string, last_name: string, email: string} Empty strings for a guest or an unknown id
	 */
	public function getUserProfile($userId = NULL) {

		$profile = array('first_name' => '', 'last_name' => '', 'email' => '');

		$userId = ($userId === NULL) ? $this->getUserId() : (int) $userId;

		if (!$userId) {
			return $profile;
		}

		try {
			$customer = $this->getM2CustomerRepository()->getById($userId);
			$profile['first_name'] = (string) $customer->getFirstname();
			$profile['last_name'] = (string) $customer->getLastname();
			$profile['email'] = (string) $customer->getEmail();
		}
		catch (\Throwable $e) {
			// NoSuchEntityException for an id nobody has - a normal answer, not a failure.
		}

		return $profile;

	}

	/**
	 * The stored hash of a customer's password. ConfigBox tells from it whether a password was set.
	 *
	 * @param int|null $userId Magento customer id; defaults to the signed-in one
	 * @return string '' for an account without a password, an unknown id or a guest
	 */
	public function getUserPasswordEncoded($userId = NULL) {

		$userId = ($userId === NULL) ? (int) $this->getUserId() : (int) $userId;

		if ($userId <= 0) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `password_hash` FROM `customer_entity` WHERE `entity_id` = ".$userId);

		return (string) $db->loadResult();
	}

	/**
	 * @param string $username The customer's e-mail address
	 * @return int|null Magento customer id, or NULL when no customer has that address
	 */
	public function getUserIdByUsername($username) {

		if (trim($username) === '') {
			return NULL;
		}

		try {
			$id = (int) $this->getM2CustomerRepository()->get($username)->getId();
			return $id ?: NULL;
		}
		catch (\Throwable $e) {
			// NoSuchEntityException for an address nobody has - a normal answer, not a failure.
			return NULL;
		}

	}

	public function getUserTimezoneName($userId = NULL) {
		return $this->getSiteTimezoneName();
	}

	/**
	 * Magento admin users have an interface locale but no time zone of their own (the zone is a store
	 * configuration, general/locale/timezone - see getSiteTimezoneName()).
	 */
	public function getUserOwnTimezoneName($userId = NULL) {
		return '';
	}

	/**
	 * A storefront customer with the password the person chose - Magento's own registration
	 * (AccountManagement::createAccount() with a password: Magento's password rules, Magento's
	 * welcome mail), in the store view of the request. Used where ConfigBox's own forms create an
	 * account: "Request a company account", "Become a sales partner" (ConfigboxUserHelper::
	 * registerPlatformUser()). Was an empty stub, so on Magento those forms failed for every visitor.
	 *
	 * @param object $data     email, username, name, password
	 * @param int[]  $groupIds Magento customer group ids; the first one is used
	 * @return object|false id, name, username (the e-mail), password (the stored hash)
	 */
	public function registerUser($data, $groupIds = array()) {

		$this->unsetErrors();

		$email = trim((string) ($data->email ?? ''));
		if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			$this->setError(KText::_('Please enter a valid e-mail address.'));
			return false;
		}

		$name = trim((string) ($data->name ?? ''));
		$parts = preg_split('/\s+/', $name, 2);
		$firstName = ($parts[0] ?? '') !== '' ? $parts[0] : $email;
		$lastName = ($parts[1] ?? '') !== '' ? $parts[1] : $firstName;

		try {
			$om = $this->getM2ObjectManager();
			$store = $this->getM2StoreManager()->getStore();

			/** @var \Magento\Customer\Api\Data\CustomerInterface $customer */
			$customer = $om->get('Magento\Customer\Api\Data\CustomerInterfaceFactory')->create();
			$customer->setEmail($email);
			$customer->setFirstname($firstName);
			$customer->setLastname($lastName);
			$customer->setStoreId((int) $store->getId());
			$customer->setWebsiteId((int) $store->getWebsiteId());

			$groupIds = array_values(array_filter(array_map('intval', (array) $groupIds)));
			if ($groupIds) {
				$customer->setGroupId($groupIds[0]);
			}

			$accounts = $om->get('Magento\Customer\Api\AccountManagementInterface');

			if (!empty($data->silentAccount)) {
				// Made on the way (ConfigboxGuestAccount): no password, and ConfigBox's mail instead of Magento's. The
				// only way in is a link mailed to the address, so Magento need not have it confirmed once more.
				$created = \Rovexo\Cbx\Plugin\Customer\WithoutWelcomeMail::during(function() use ($accounts, $customer) {
					return $accounts->createAccount($customer, null);
				});
				$om->get('Rovexo\Cbx\Model\SilentAccount')->confirm((int) $created->getId());
			}
			else {
				$created = $accounts->createAccount($customer, (string) $data->password);
			}

			$user = new stdClass();
			$user->id = (int) $created->getId();
			$user->name = trim($firstName.' '.$lastName);
			$user->username = $email;
			$user->password = (string) $om->get('Magento\Customer\Model\CustomerRegistry')->retrieveSecureData((int) $created->getId())->getPasswordHash();
			return $user;
		}
		catch (\Magento\Framework\Exception\State\InputMismatchException $e) {
			$this->setError(KText::_('An account with this e-mail address exists already. Please sign in.'));
			return false;
		}
		catch (\Magento\Framework\Exception\InputException $e) {
			// Magento's password rules (length, character classes) speak for themselves.
			$this->setError($e->getMessage());
			return false;
		}
		catch (\Throwable $e) {
			KLog::log('Magento refused to create the customer account: '.$e->getMessage(), 'error');
			$this->setError(KText::_('Your account could not be created just now. Please try again in a moment.'));
			return false;
		}

	}

	protected function unsetErrors() {
		$this->errors = array();
	}

	protected function setError($error) {
		$this->errors[] = $error;
	}

	protected function setErrors($errors) {
		if (is_array($errors) && count($errors)) {
			$this->errors = array_merge((array)$this->errors,$errors);
		}
	}

	public function getErrors() {
		return $this->errors;
	}

	public function getError() {
		if (is_array($this->errors) && count($this->errors)) {
			return end($this->errors);
		}
		else {
			return '';
		}
	}

    /**
     * In the admin area everybody who got there may (Magento's ACL let them in). On the storefront nobody may: Magento does
     * not show the admin session there. The one exception is the admin user a request acts as (actAsUser(), the product
     * builder): they may what they may in the back office - open ConfigBox. $userId is answered for only when it is that
     * user: on the storefront ids are customers' (getUserId()), and a customer with an admin user's number is somebody else.
     *
     * @param string   $task
     * @param int|null $userId
     * @param int|null $minGroupId
     * @return bool
     */
    public function isAuthorized($task, $userId = NULL, $minGroupId = NULL) {
        if ($this->isAdminArea()) {
            return true;
        }
        if ($this->actingUserId && ($userId === NULL || (int) $userId === $this->actingUserId)) {
            return $this->canBackOfficeUser('configbox', $this->actingUserId);
        }
        return false;
    }

    /** @var int The admin user this request works as, 0 for none - see actAsUser() */
    protected $actingUserId = 0;

    /**
     * Lets the rest of this request work as an admin user who is not signed in here (the product builder on the storefront,
     * ConfigboxBuilderSession::actAsAdministrator(), which has checked that the request may). getBackOfficeUserId() and
     * isAuthorized() answer for them; getUserId() stays the storefront customer, whose ids are another user store. Nothing
     * reaches a session: the next request is the visitor's again.
     *
     * @param int $userId admin_user.user_id, 0 to stop
     */
    public function actAsUser($userId) {
        $this->actingUserId = max(0, (int) $userId);
    }

	/**
	 * Compares only. A sign-in goes through authenticate(), which counts failed attempts and locks.
	 *
	 * @param string $passwordClear
	 * @param string $passwordEncrypted getUserPasswordEncoded()
	 * @return bool
	 */
	public function passwordsMatch($passwordClear, $passwordEncrypted) {

		if ((string) $passwordClear === '' || (string) $passwordEncrypted === '') {
			return false;
		}

		try {
			return (bool) $this->getM2ObjectManager()->get('Magento\Framework\Encryption\EncryptorInterface')->validateHash((string) $passwordClear, (string) $passwordEncrypted);
		}
		catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * Magento's own rule (AccountManagement::checkPasswordStrength()): its minimum length and number of kinds of
	 * characters. What it refuses beside that (spaces around it, more than 256 characters) it says itself.
	 *
	 * @param string $password
	 * @return bool
	 */
	public function passwordMeetsStandards($password) {

		$standards = $this->getPasswordStandards();
		$password = (string) $password;

		if (mb_strlen($password) < $standards['length']) {
			return false;
		}

		$kinds = 0;
		foreach (array('/[0-9]/', '/[A-Z]/', '/[a-z]/', '/[^a-zA-Z0-9]/') as $pattern) {
			$kinds += preg_match($pattern, $password);
		}

		return ($kinds >= $standards['kinds']);
	}

	public function getPasswordStandardsText() {

		$standards = $this->getPasswordStandards();

		if ($standards['kinds'] <= 1) {
			return sprintf(KText::_('PASSWORD_RULE_LENGTH', 'At least %s characters'), $standards['length']).'.';
		}

		return sprintf(KText::_('PASSWORD_RULE_LENGTH_AND_KINDS', 'At least %s characters, with at least %s of these: small letters, capital letters, digits, special characters.'), $standards['length'], $standards['kinds']);
	}

	/**
	 * Stores > Configuration > Customers > Customer Configuration > Password Options. Read without a store, as
	 * Magento does when it checks a password: a value set for one website or store view has no effect there.
	 *
	 * @return int[] length, kinds
	 */
	protected function getPasswordStandards() {

		/** @var \Magento\Framework\App\Config\ScopeConfigInterface $config */
		$config = $this->getM2ObjectManager()->get('Magento\Framework\App\Config\ScopeConfigInterface');

		return array(
			'length' => max(1, (int) $config->getValue('customer/password/minimum_password_length')),
			'kinds'  => (int) $config->getValue('customer/password/required_character_classes_number'),
		);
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
	/**
	 * Magento's Catalog Search: the module's Model\Search\SiteSearchAdapter writes each product's document into the
	 * hidden searchable attribute cbx_search_text of the Magento products that sell it, one value per store view in
	 * that store's language. Writing it is what marks those products for Magento's indexer ("Update by Schedule":
	 * the attribute table's changelog, so the next indexer run re-reads them; "Update on Save": at once).
	 * @param int[] $productIds
	 * @return bool|null NULL before the module's attribute exists (setup:upgrade not run yet)
	 */
	public function updateSearchIndex(array $productIds) {
		return $this->getM2ObjectManager()->get('Rovexo\Cbx\Model\Search\SiteSearchAdapter')->update($productIds);
	}

	/**
	 * Sample data: moves a demo person's Magento customer account to a new e-mail address. Magento's login is the
	 * address, so this changes the login too. Idempotent: an account already on the new address is a success.
	 *
	 * @param int    $platformUserId the Magento customer id
	 * @param string $oldEmail
	 * @param string $newEmail
	 * @return bool false if the account does not exist or another account of its website has the new address
	 */
	public function sampleDataChangeUserEmail($platformUserId, $oldEmail, $newEmail) {

		$repository = $this->getM2CustomerRepository();
		$newEmail = trim((string) $newEmail);

		try {
			$customer = $repository->getById((int) $platformUserId);
		}
		catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
			return false;
		}

		if (strcasecmp((string) $customer->getEmail(), $newEmail) === 0) {
			return true;
		}

		try {
			$taken = $repository->get($newEmail, (int) $customer->getWebsiteId());
			if ((int) $taken->getId() !== (int) $customer->getId()) {
				return false;
			}
		}
		catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
			// The address is free
		}

		try {
			$customer->setEmail($newEmail);
			$repository->save($customer);
		}
		catch (\Exception $e) {
			KLog::log('Sample data: the e-mail of Magento customer ' . (int) $platformUserId . ' could not be changed: ' . $e->getMessage(), 'error');
			return false;
		}

		return true;
	}

	public function setUserLanguage($userId, $languageTag) {

		$languageTag = str_replace('_', '-', trim((string) $languageTag));

		if ((int) $userId <= 0 || $languageTag === '') {
			return null;
		}

		try {
			$repository = $this->getM2CustomerRepository();
			$customer = $repository->getById((int) $userId);
			$om = $this->getM2ObjectManager();
			/** @var \Magento\Store\Model\StoreManagerInterface $stores */
			$stores = $om->get('Magento\Store\Model\StoreManagerInterface');
			/** @var \Magento\Framework\App\Config\ScopeConfigInterface $config */
			$config = $om->get('Magento\Framework\App\Config\ScopeConfigInterface');

			$exact = null;
			$sameLanguage = null;
			foreach ($stores->getWebsite((int) $customer->getWebsiteId())->getStores() as $store) {
				$locale = str_replace('_', '-', (string) $config->getValue('general/locale/code', \Magento\Store\Model\ScopeInterface::SCOPE_STORE, $store->getId()));
				if ($locale === $languageTag && $exact === null) {
					$exact = (int) $store->getId();
				}
				if (strtok($locale, '-') === strtok($languageTag, '-') && $sameLanguage === null) {
					$sameLanguage = (int) $store->getId();
				}
			}

			$storeId = ($exact !== null) ? $exact : $sameLanguage;

			if ($storeId === null) {
				return null;
			}

			if ((int) $customer->getStoreId() === $storeId) {
				return false;
			}

			$customer->setStoreId($storeId);
			$repository->save($customer);
			return true;
		}
		catch (\Throwable $e) {
			KLog::log('Could not set the store view of Magento customer '.(int) $userId.' to language '.$languageTag.': '.$e->getMessage(), 'warning');
			return null;
		}

	}

	/**
	 * Sets a customer's password through Magento's own reset: a one-off reset token, then
	 * AccountManagement::resetPassword() - Magento's password rules (length, character classes, not the
	 * e-mail address), its hash, the failed-sign-in counter cleared, and the customer's other sessions ended
	 * as Magento does on a password change.
	 *
	 * It answered true without doing anything until 2026-12-13: Account security's "Change password", the
	 * sign-in page's "Forgot your password" (code by e-mail) and an invitation's "choose your password"
	 * told a Magento customer the password was changed while the old one stayed.
	 *
	 * A non-string or empty value is refused: ConfigboxUserHelper::changeUserPassword() rolls back by
	 * passing the ENCODED old password, which on Magento is not a password to set. A stored hash is refused as well.
	 *
	 * @param int $userId Magento customer id
	 * @param string $passwordClear
	 * @return bool false when Magento refuses it (logged with Magento's reason; never the password)
	 */
	public function changeUserPassword($userId, $passwordClear) {

		if (!is_string($passwordClear) || $passwordClear === '' || (int) $userId <= 0) {
			return false;
		}

		// hash:salt:version, as Magento stores it
		if (preg_match('/^[0-9a-f]{32,}:[^:]*:[0-9_:]+$/i', $passwordClear) === 1) {
			return false;
		}

		try {
			$customer = $this->getM2CustomerRepository()->getById((int) $userId);
			/** @var \Magento\Customer\Model\AccountManagement $accountManagement */
			$accountManagement = $this->getM2AccountManagement();
			$token = bin2hex(random_bytes(16));
			$accountManagement->changeResetPasswordLinkToken($customer, $token);
			return (bool) $accountManagement->resetPassword((string) $customer->getEmail(), $token, $passwordClear);
		}
		catch (\Throwable $e) {
			KLog::log('Magento refused the new password of customer '.(int) $userId.': '.$e->getMessage(), 'warning');
			return false;
		}
	}

	public function getRootDirectory() {
        return $this->getM2DirectoryList()->getRoot();
	}

	public function getAppParameters() {
		$params = new KStorage();
		return $params;
	}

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

	public function getPasswordResetLink() {
        return "";
	}

	/**
	 * The storefront's sign-in page, carrying the page the visitor is on as the `referer` so a
	 * customer who signs in to configure lands back on the product they were looking at.
	 *
	 * Magento\Customer\Model\Url builds exactly that - on a GET of a routed page, and unless the
	 * store has "redirect to dashboard after login" switched on, in which case the dashboard wins
	 * and the param is simply not added. The configurator's XHR tasks are POSTs, so the link they
	 * hand back with a LOGIN_REQUIRED refusal would have no referer and sign the customer in to
	 * their dashboard; for those the request's own Referer header - the page the XHR came from -
	 * is used instead, when it is this store's. Returns '' only if no URL can be built at all,
	 * which is what the login-required view treats as "no link".
	 *
	 * @return string
	 */
	public function getPlatformLoginLink() {

		try {

			$objectManager = $this->getM2ObjectManager();

			// A request to ConfigBox's own dispatcher (configbox/index/index) is a task, not a page:
			// the page the visitor should come back to is the one the request came FROM. Magento
			// would otherwise put the dispatcher's own address in the referer on a GET, and nothing
			// at all on a POST (which is what every storefront task is).
			$request = $objectManager->get('Magento\Framework\App\RequestInterface');
			$isDispatcher = (method_exists($request, 'getModuleName') && $request->getModuleName() === 'configbox');

			if ($isDispatcher && !empty($_SERVER['HTTP_REFERER'])) {

				$referer = (string) $_SERVER['HTTP_REFERER'];

				if ($objectManager->get('Magento\Framework\Url\HostChecker')->isOwnOrigin($referer)) {
					$encoded = $objectManager->get('Magento\Framework\Url\EncoderInterface')->encode($referer);
					return (string) $this->getM2Url()->getUrl('customer/account/login', array('referer' => $encoded));
				}

			}

			return (string) $objectManager->get('Magento\Customer\Model\Url')->getLoginUrl();

		}
		catch (\Throwable $e) {
			return '';
		}

	}

	/**
	 * Magento's sign-in page, set to bring the customer back to $returnUrl - the partner area, the
	 * customer area, the invitation's landing page. Optional platform method, read with method_exists()
	 * by ConfigboxCommerce2Partner::getLoginUrl(); without it those pages sent guests to ConfigBox's own
	 * login view, which on Magento is not where customers sign in.
	 *
	 * The way back rides in Magento's own `referer` parameter, which the login honours unless the store
	 * has "redirect to the account dashboard after login" on. Only an address of this store is carried.
	 *
	 * @param string $returnUrl Absolute URL of this store
	 * @return string '' when no URL can be built (the caller falls back)
	 */
	public function getPlatformLoginLinkTo($returnUrl) {

		try {
			$objectManager = $this->getM2ObjectManager();
			if ((string) $returnUrl === '' || !$objectManager->get('Magento\Framework\Url\HostChecker')->isOwnOrigin((string) $returnUrl)) {
				return $this->getPlatformLoginLink();
			}
			$encoded = $objectManager->get('Magento\Framework\Url\EncoderInterface')->encode((string) $returnUrl);
			return (string) $this->getM2Url()->getUrl('customer/account/login', array('referer' => $encoded, '_nosid' => true));
		}
		catch (\Throwable $e) {
			return '';
		}

	}

	/**
	 * The storefront's account-creation page (customer/account/create). Magento has no store-level
	 * switch that closes registration - a store that grants accounts rather than letting anyone
	 * register (as some B2B stores do) still runs the form as the request form - so this is always
	 * a URL here, unlike on Joomla and WordPress.
	 *
	 * @return string
	 */
	public function getPlatformRegisterLink() {

		try {
			return (string) $this->getM2ObjectManager()->get('Magento\Customer\Model\Url')->getRegisterUrl();
		}
		catch (\Throwable $e) {
			return '';
		}

	}

	/**
	 * Magento's cart page (checkout/cart) in the current store view - where a ConfigBox page that would
	 * send somebody to "the cart" sends them on Magento, since the cart is Magento's (hostOwnsCart()).
	 * Optional platform method, asked for with method_exists() (ConfigboxControllerAgenthandoff).
	 *
	 * @return string '' when the URL builder is not available
	 */
	public function getHostCartUrl() {
		try {
			return (string) $this->getM2ObjectManager()->get('Magento\Framework\UrlInterface')->getUrl('checkout/cart');
		}
		catch (\Throwable $e) {
			KLog::log('Could not build the Magento cart URL: '.$e->getMessage(), 'warning');
			return '';
		}
	}

	/**
	 * The Magento cart of a PunchOut session. Null with a module version that has none yet.
	 *
	 * @see ConfigboxPunchoutHelper::getHostCart()
	 * @return \Rovexo\Cbx\Model\Punchout\SessionCart|null
	 */
	public function getPunchoutHostCart() {
		$class = 'Rovexo\Cbx\Model\Punchout\SessionCart';
		return class_exists($class) ? $this->getM2ObjectManager()->get($class) : null;
	}

	/**
	 * Puts the lines of a ConfigBox cart into this browser's Magento cart, each line with its configuration
	 * and quantity - for "Copy into a new quote" on a quote, whose copy is a ConfigBox cart
	 * (Commerce2QuoteService::copyToCart()): on Magento the cart is Magento's (hostOwnsCart()), and ConfigBox's
	 * own cart page plays no part. Optional platform method, asked for with method_exists()
	 * (ConfigboxControllerCommerce2quotes::putIntoCart()).
	 *
	 * @param int $cbCartId
	 * @return bool false with a module version that cannot do it yet
	 * @throws KenedoValidationException when a product is not sold in this store view
	 */
	public function fillHostCart($cbCartId) {
		$cart = $this->getPunchoutHostCart();
		if (!$cart || !method_exists($cart, 'fill')) {
			return false;
		}
		$cart->fill((int) $cbCartId);
		return true;
	}

	/**
	 * Customer accounts are opened on Magento's own form (customer/account/create), not on ConfigBox's
	 * registration page: it is where Magento asks for what its accounts carry and sends its confirmation
	 * mail. Optional, read with method_exists() by ConfigboxLoginHelper::getRegisterLinks().
	 *
	 * @return bool
	 */
	public function ownsCustomerRegistration() {
		return true;
	}

	/**
	 * The quote is the cart. A configuration becomes a quote item through the product page's
	 * add-to-cart form (Rovexo\Cbx\Model\BuyRequest\ConfigurationApplier), which also marks
	 * the position finished; ConfigBox's own cart page plays no part on this platform.
	 *
	 * @return bool
	 */
	public function hostOwnsCart() {
		return true;
	}

	/**
	 * Magento sends its own "set your password" mail for an account ConfigBox creates for somebody
	 * else (createPlatformUser(): passwordSetByHost), so the invitation page asks for a confirmation
	 * from the very first invitation. Optional, read with method_exists() by
	 * ConfigboxInvitationHelper::hostSetsPassword().
	 *
	 * @return bool
	 */
	public function hostSetsPasswords() {
		return true;
	}

	/**
	 * An account made on the way to a quote request or an order is not signed in to: the visitor goes on as a visitor
	 * and gets in with the link of the e-mail. Optional, read with method_exists() by ConfigboxGuestAccount::signsIn().
	 *
	 * @return bool
	 */
	public function signsInSilentAccounts() {
		return false;
	}

	/**
	 * @see InterfaceKenedoPlatform::hostOwnsCheckout()
	 * @return bool
	 */
	public function hostOwnsCheckout() {
		return true;
	}

	/**
	 * @see InterfaceKenedoPlatform::hostOwnsProductPages()
	 * @return bool
	 */
	public function hostOwnsProductPages() {
		return true;
	}

	/**
	 * The shop's start page in the current store view: where "Continue shopping" and "Configure a product"
	 * lead on Magento, which has no ConfigBox product list. Optional platform method, asked for with
	 * method_exists() (ConfigboxStorefrontCatalogHelper::getProductListUrl()).
	 *
	 * @return string '' when the URL builder is not available
	 */
	public function getHostShopUrl() {
		try {
			return (string) $this->getM2ObjectManager()->get('Magento\Framework\UrlInterface')->getUrl('');
		}
		catch (\Throwable $e) {
			KLog::log('Could not build the Magento shop URL: '.$e->getMessage(), 'warning');
			return '';
		}
	}

	/**
	 * The offline payment methods an AI agent's order may be paid with: enabled in the default store and
	 * needing no customer at the screen. Code => title, for the `agent_host_payment_method` setting.
	 *
	 * @return string[]
	 */
	public function getHostAgentPaymentMethods() {
		return $this->getAgentOrderPlacer()->getPaymentMethods();
	}

	/**
	 * The active shipping methods (carrier_method => "Carrier - Method"), for `agent_host_shipping_method`.
	 *
	 * @return string[]
	 */
	public function getHostAgentShippingMethods() {
		return $this->getAgentOrderPlacer()->getShippingMethods();
	}

	/**
	 * Whether the quote can become a Magento order for this party: builds the order without placing it
	 * (account, products, stock, shipping, prices and tax against the quote's own figures).
	 *
	 * @param int $quoteId
	 * @param int $partyId The party who accepts (whose agent asked)
	 * @return void
	 * @throws KenedoValidationException saying what stops it, in words for the agent and the customer
	 */
	public function checkHostOrderForQuote($quoteId, $partyId) {
		$this->getAgentOrderPlacer()->check((int) $quoteId, (int) $partyId);
	}

	/**
	 * What Magento would charge for a quote, or for lines that are no quote yet: shipping and the total
	 * with it. Builds the order without placing it, as checkHostOrderForQuote().
	 *
	 * @param object        $quote   A cbx_quote row, or the same fields of a checkout that is none yet (id 0)
	 * @param object[]|null $lines   As cbx_quote_line has them; null for the quote's own
	 * @param int           $partyId The party whose agent asks
	 * @return array shippingNet, grandTotal, shippingTitle
	 * @throws KenedoValidationException saying what would stop the order
	 */
	public function previewHostOrder($quote, $lines, $partyId) {
		return $this->getAgentOrderPlacer()->preview($quote, $lines, (int) $partyId);
	}

	/**
	 * What a Magento order charges: shipping and the total with it.
	 *
	 * @param string $hostOrderRef Its number (cbx_order.host_order_ref)
	 * @return array|null shippingNet, grandTotal, shippingTitle
	 */
	public function getHostOrderCharges($hostOrderRef) {
		return $this->getHostOrderSync()->getCharges((string) $hostOrderRef);
	}

	/**
	 * getHostOrderCharges() for many orders in one query.
	 *
	 * @param string[] $hostOrderRefs
	 * @return array[] Number => shippingNet, grandTotal, shippingTitle
	 */
	public function getHostOrderChargesByRef(array $hostOrderRefs) {
		return $this->getHostOrderSync()->getChargesByNumber($hostOrderRefs);
	}

	/**
	 * Places the Magento order for an accepted quote and makes its ConfigBox mirror (convert(), with
	 * host_order_ref). Exactly once per quote: a second call returns the order that is there.
	 *
	 * @param int $quoteId
	 * @param int $partyId
	 * @return int The ConfigBox order id (the mirror)
	 * @throws KenedoValidationException when it cannot be placed - nothing is placed then
	 */
	public function placeHostOrderForQuote($quoteId, $partyId) {
		return $this->getAgentOrderPlacer()->place((int) $quoteId, (int) $partyId);
	}

	/**
	 * For the shared sample data (configbox:sampledata:seed), which calls it where the platform has it: a
	 * Magento order for a seeded quote, worked on as far as $status says, dated $date. Sends no mails.
	 *
	 * @param int    $quoteId
	 * @param string $status pending | confirmed | shipped | completed | cancelled
	 * @param bool   $paid
	 * @param string $date   Y-m-d H:i:s, UTC
	 * @return int|null The ConfigBox order id (the mirror), null if none could be placed
	 */
	public function createHostOrderForSeed(int $quoteId, string $status, bool $paid, string $date) {
		return \Magento\Framework\App\ObjectManager::getInstance()->get('Rovexo\\Cbx\\Model\\HostOrder\\SeedOrderPlacer')->seed($quoteId, $status, $paid, $date);
	}

	/**
	 * Cancels a Magento order.
	 *
	 * @param string $hostOrderRef Its number (cbx_order.host_order_ref)
	 * @return void
	 * @throws KenedoValidationException when Magento does not let it be cancelled (invoiced, shipped)
	 */
	public function cancelHostOrder($hostOrderRef) {
		$this->getHostOrderSync()->cancel((string) $hostOrderRef);
	}

	/**
	 * Puts a changed purchase order number and addresses on a Magento order.
	 *
	 * @param string $hostOrderRef
	 * @param object $update The cbx_order fields that change: customer_reference, {billing,shipping}_address_snapshot
	 * @return void
	 * @throws KenedoValidationException when Magento's order can no longer be changed
	 */
	public function updateHostOrder($hostOrderRef, $update) {
		$this->getHostOrderSync()->update((string) $hostOrderRef, $update);
	}

	/**
	 * The (newest) invoice of a Magento order, for the invoice a purchasing system gets.
	 *
	 * @param string $hostOrderRef
	 * @return array|null number, shippingNet, shippingTax
	 */
	public function getHostOrderInvoice($hostOrderRef) {
		return $this->getHostOrderSync()->getInvoice((string) $hostOrderRef);
	}

	/**
	 * @return \Rovexo\Cbx\Model\HostOrder\MirrorSync
	 */
	protected function getHostOrderSync() {
		return \Magento\Framework\App\ObjectManager::getInstance()->get('Rovexo\\Cbx\\Model\\HostOrder\\MirrorSync');
	}

	/**
	 * The shop account the last host order check or placement used: customerId, email, chosenAs.
	 *
	 * @return array|null
	 */
	public function getHostOrderAccount() {
		return $this->getAgentOrderPlacer()->getLastAccount();
	}

	/**
	 * The dashboard's order figures, read with method_exists() by ConfigboxModelDashboard where the
	 * host runs checkout: Magento orders that carry a configured item. ConfigBox's own order tables
	 * stay empty on Magento, so without this the dashboard counts 0 orders.
	 *
	 * @param string $since30 Y-m-d H:i:s UTC, 30 days ago
	 * @param string $since60 Y-m-d H:i:s UTC, 60 days ago
	 * @return object ordersLast30, ordersPrev30, netValueLast30, netValuePrev30 (base currency, net)
	 */
	public function getHostOrderKpis($since30, $since60) {
		$stats = $this->getHostOrderDashboardStats();
		$kpis = new stdClass();
		$kpis->ordersLast30 = $stats->countOrders($since30);
		$kpis->ordersPrev30 = $stats->countOrders($since60, $since30);
		$kpis->netValueLast30 = $stats->netValue($since30);
		$kpis->netValuePrev30 = $stats->netValue($since60, $since30);
		return $kpis;
	}

	/**
	 * getHostOrderKpis()'s orders per ISO week, for the dashboard's activity chart.
	 *
	 * @param string $since Y-m-d
	 * @return int[] YEARWEEK(date, 3) => count
	 */
	public function getHostOrderWeeklyCounts($since) {
		return $this->getHostOrderDashboardStats()->weeklyCounts($since);
	}

	/**
	 * Magento's own page of one of its orders, for a back-office link (a conversation's order, for one). '' when there
	 * is no such order or no admin URL can be built here.
	 *
	 * @param string $hostOrderRef the order's number (its increment id)
	 * @return string
	 */
	public function getHostOrderAdminUrl($hostOrderRef) {
		try {
			$resource = $this->getM2ObjectManager()->get('Magento\Framework\App\ResourceConnection');
			$connection = $resource->getConnection();
			$entityId = (int) $connection->fetchOne(
				$connection->select()->from($resource->getTableName('sales_order'), array('entity_id'))->where('increment_id = ?', (string) $hostOrderRef)->limit(1)
			);
			return $entityId ? (string) $this->getM2BackendUrl()->getUrl('sales/order/view', array('order_id' => $entityId)) : '';
		}
		catch (\Throwable $e) {
			return '';
		}
	}

	/**
	 * The latest Magento orders with a configured item, shaped as the dashboard's recent orders list
	 * reads them, each linking to Magento's own order view.
	 *
	 * @param int $limit
	 * @return object[] id, number, url, created_on, statusCodeString, customerDisplayName, netTotal
	 */
	public function getHostRecentOrders($limit) {
		$orders = array();
		foreach ($this->getHostOrderDashboardStats()->recent((int) $limit) as $row) {
			$order = new stdClass();
			$order->id = $row['entityId'];
			$order->number = $row['number'];
			try {
				$order->url = (string) $this->getM2BackendUrl()->getUrl('sales/order/view', array('order_id' => $row['entityId']));
			}
			catch (\Throwable $e) {
				$order->url = '';
			}
			$order->created_on = $row['createdOn'];
			$order->statusCodeString = $row['statusLabel'];
			$order->customerDisplayName = ($row['customerName'] !== '') ? $row['customerName'] : KText::_('No customer data');
			$order->netTotal = $row['netTotal'];
			$orders[] = $order;
		}
		return $orders;
	}

	/**
	 * @return \Rovexo\Cbx\Model\HostOrder\DashboardStats
	 */
	protected function getHostOrderDashboardStats() {
		return $this->getM2ObjectManager()->get('Rovexo\\Cbx\\Model\\HostOrder\\DashboardStats');
	}

	/**
	 * @return \Rovexo\Cbx\Model\HostOrder\AgentOrderPlacer
	 */
	protected function getAgentOrderPlacer() {
		return \Magento\Framework\App\ObjectManager::getInstance()->get('Rovexo\\Cbx\\Model\\HostOrder\\AgentOrderPlacer');
	}

	/**
	 * A Magento customer, made through AccountManagement::createAccount() with NO password: Magento then
	 * stores no hash, issues a reset token and sends its `registered_no_password` welcome e-mail with the
	 * set-password link (verified in Magento 2.4.9's AccountManagement). It signs nobody in.
	 *
	 * The store: $data['storeId'] when given, else the first store view whose locale matches
	 * $data['locale'] (so the e-mail and the account's "created in" are the person's language), else the
	 * default store view. The e-mail is rendered in that store's frontend environment, which is what makes
	 * the call work from the console as well as from a page.
	 *
	 * Magento has one customer group per customer: the first of $data['groupIds'] is used.
	 *
	 * @see InterfaceKenedoPlatform::createPlatformUser()
	 */
	public function createPlatformUser(array $data, $context) {

		$result = array('ok' => false, 'platformUserId' => 0, 'username' => '', 'passwordSetByHost' => false, 'code' => null, 'message' => '');

		$email = trim((string) ($data['email'] ?? ''));
		if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			$result['code'] = 'email_invalid';
			$result['message'] = 'That is not a valid e-mail address.';
			return $result;
		}

		$existingId = (int) $this->getUserIdByUsername($email);
		if ($existingId) {
			$result['code'] = 'email_taken';
			$result['platformUserId'] = $existingId;
			$result['username'] = $email;
			$result['message'] = 'An account with that e-mail address exists already.';
			return $result;
		}

		$emulation = null;

		try {

			$objectManager = $this->getM2ObjectManager();
			$storeManager = $this->getM2StoreManager();
			$storeId = $this->resolveStoreForNewCustomer($data);
			$store = $storeManager->getStore($storeId);

			// An area is needed to render the welcome e-mail. A web request has one; a bare console run does not.
			$appState = $objectManager->get('Magento\Framework\App\State');
			try {
				$appState->getAreaCode();
			}
			catch (\Magento\Framework\Exception\LocalizedException $e) {
				$appState->setAreaCode(\Magento\Framework\App\Area::AREA_FRONTEND);
			}

			$emulation = $objectManager->get('Magento\Store\Model\App\Emulation');
			$emulation->startEnvironmentEmulation((int) $storeId, \Magento\Framework\App\Area::AREA_FRONTEND, true);

			/** @var \Magento\Customer\Api\Data\CustomerInterface $customer */
			$customer = $objectManager->create('Magento\Customer\Api\Data\CustomerInterfaceFactory')->create();
			$customer->setEmail($email);
			// Both names are required by Magento. An agent-started request may not carry them yet; the
			// person can correct them in their account.
			$firstname = trim((string) ($data['firstname'] ?? ''));
			$lastname = trim((string) ($data['lastname'] ?? ''));
			$customer->setFirstname($firstname !== '' ? $firstname : (string) strstr($email, '@', true));
			$customer->setLastname($lastname !== '' ? $lastname : '-');
			$customer->setStoreId((int) $store->getId());
			$customer->setWebsiteId((int) $store->getWebsiteId());

			$groupIds = array_values(array_filter(array_map('intval', (array) ($data['groupIds'] ?? array()))));
			if ($groupIds) {
				$customer->setGroupId($groupIds[0]);
			}

			/** @var \Magento\Customer\Api\AccountManagementInterface $accounts */
			$accounts = $objectManager->get('Magento\Customer\Api\AccountManagementInterface');
			$created = $accounts->createAccount($customer, null, '');

			$result['ok'] = true;
			$result['platformUserId'] = (int) $created->getId();
			$result['username'] = $email;
			$result['passwordSetByHost'] = true;

		}
		catch (\Magento\Framework\Exception\State\InputMismatchException $e) {
			// Lost a race with another request creating the same address.
			$result['code'] = 'email_taken';
			$result['platformUserId'] = (int) $this->getUserIdByUsername($email);
			$result['username'] = $email;
			$result['message'] = 'An account with that e-mail address exists already.';
		}
		catch (\Throwable $e) {
			KLog::log('createPlatformUser ('.$context.') refused by Magento: '.$e->getMessage(), 'error');
			$result['code'] = 'refused_by_host';
			$result['message'] = $e->getMessage();
		}
		finally {
			if ($emulation) {
				$emulation->stopEnvironmentEmulation();
			}
		}

		return $result;

	}

	/**
	 * The store view a new customer belongs to: see createPlatformUser().
	 *
	 * @param array $data
	 * @return int
	 */
	protected function resolveStoreForNewCustomer(array $data) {

		$storeManager = $this->getM2StoreManager();

		if (!empty($data['storeId'])) {
			return (int) $storeManager->getStore((int) $data['storeId'])->getId();
		}

		$locale = str_replace('-', '_', trim((string) ($data['locale'] ?? '')));
		if ($locale !== '') {
			$scopeConfig = $this->getM2ObjectManager()->get('Magento\Framework\App\Config\ScopeConfigInterface');
			foreach ($storeManager->getStores(false) as $store) {
				if (!$store->isActive()) {
					continue;
				}
				if ($scopeConfig->getValue('general/locale/code', \Magento\Store\Model\ScopeInterface::SCOPE_STORE, $store->getId()) === $locale) {
					return (int) $store->getId();
				}
			}
		}

		return (int) $storeManager->getDefaultStoreView()->getId();

	}

	/**
	 * Unified sample data (helpers/sampledata.php): a store in developer mode is a dev site. Optional
	 * hook, asked with method_exists().
	 *
	 * @return bool
	 */
	public function sampleDataIsDemoSite() {
		try {
			return $this->getM2ObjectManager()->get('Magento\Framework\App\State')->getMode() === \Magento\Framework\App\State::MODE_DEVELOPER;
		}
		catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * Unified sample data: the Magento user with this e-mail address. A shop customer first (customers
	 * and admin users are separate tables on Magento), else an admin user - the regional sales managers
	 * of docs/testing/accounts.md are back-office users. Optional hook.
	 *
	 * @param string $email
	 * @return int 0 for nobody
	 */
	public function sampleDataFindPlatformUserId($email) {

		$customerId = (int) $this->getUserIdByUsername($email);

		if ($customerId) {
			return $customerId;
		}

		$resource = $this->getM2ObjectManager()->get('Magento\Framework\App\ResourceConnection');
		$connection = $resource->getConnection();
		return (int) $connection->fetchOne(
			$connection->select()->from($resource->getTableName('admin_user'), 'user_id')->where('email = ?', (string) $email)->order('user_id')->limit(1)
		);
	}

	/**
	 * Unified sample data: a catalogue product exists - give it its Magento product (the module's
	 * Model\SampleData\CatalogTwin: found by mapping or SKU, else made with the ConfigBox option, the
	 * mapping, names per store view and URL rewrites). Optional hook, called for new and found products.
	 *
	 * @param int    $productId The ConfigBox product
	 * @param string $sku
	 * @param array  $entry     Its entry in sampledata/definition.php
	 * @param bool   $isNew     Whether the seeder made the ConfigBox product in this run
	 */
	public function sampleDataAfterProduct($productId, $sku, $entry, $isNew) {

		/** @var \Rovexo\Cbx\Model\SampleData\CatalogTwin $twin */
		$twin = $this->getM2ObjectManager()->get('Rovexo\Cbx\Model\SampleData\CatalogTwin');
		$lists = (isset($entry['lists']) && is_array($entry['lists'])) ? $entry['lists'] : array();
		$line = $twin->ensure((int) $productId, (string) $sku, (string) $entry['title'], (bool) $isNew, in_array('products', $lists, true));
		KLog::log('Sample data: '.$line, 'debug');
	}

	/**
	 * Unified sample data: done - the cached storefront pages would still show the store before it.
	 * Optional hook.
	 *
	 * @param array $report
	 */
	public function sampleDataAfterSeed($report) {
		try {
			$typeList = $this->getM2ObjectManager()->get('Magento\Framework\App\Cache\TypeListInterface');
			foreach (array('full_page', 'block_html', 'collections') as $type) {
				$typeList->cleanType($type);
			}
		}
		catch (\Throwable $e) {
			KLog::log('Sample data: could not clean the page caches: '.$e->getMessage(), 'warning');
		}
	}

	/**
	 * Lifts Magento's own lock of a customer (its count of wrong passwords, Customer > Account Information > Lock), as
	 * Magento's admin does. Called by ConfigboxSignInLockout::clearForPlatformUser() on an unlock in the back office and
	 * on a new password. Optional hook, not on the interface; never throws.
	 *
	 * @param int|string $platformUserId Magento's customer id
	 */
	public function clearPlatformSignInLock($platformUserId) {
		try {
			/** @var \Magento\Customer\Model\AuthenticationInterface $authentication */
			$authentication = $this->getM2ObjectManager()->get('Magento\Customer\Model\AuthenticationInterface');
			$authentication->unlock((int) $platformUserId);
		}
		catch (\Throwable $e) {
			KLog::log('Could not lift Magento\'s lock of customer '.(int) $platformUserId.': '.$e->getMessage(), 'warning');
		}
	}

	/**
	 * The back office's absolute address of a ConfigBox link, from anywhere (a mail sent on the
	 * storefront, the console, cron) - Magento's admin route configbox/admin/index with the link's
	 * parameters. Optional, not on the interface: the mail helpers ask for it with method_exists().
	 *
	 * WITHOUT Magento's secret key: the key belongs to one admin session, and a mail outlives every
	 * session. The module's admin controller (Controller/Adminhtml/Admin/Index::_processUrlKeys())
	 * turns a key-less request that only DISPLAYS a screen (a list, task=edit of an existing record, or the builder's
	 * openBuilder) into a redirect to the same screen with the
	 * reader's own key; anything that does something still needs the key. A reader who is not signed
	 * in signs in first and lands there.
	 *
	 * @param string $link index.php?option=com_configbox&controller=...&...
	 * @return string An absolute admin URL, '' if none can be built
	 */
	public function getBackOfficeUrl($link) {

		$query = array();
		parse_str((string) parse_url((string) $link, PHP_URL_QUERY), $query);
		$query['option'] = 'com_configbox';
		// A record's form (task=edit with its id) only displays, and the admin controller lets it through key-less. So does
		// the way into the product builder (adminbuilderassistant, task openBuilder): a plain link for a person, a chat and
		// their own Claude app alike (ConfigboxAssistantPages::getOpenBuilderLink()).
		$task = isset($query['task']) ? (string) $query['task'] : '';
		$isBuilderWay = ($task === 'openBuilder' && isset($query['controller']) && $query['controller'] === 'adminbuilderassistant');
		$keepTask = ($task === 'edit' && !empty($query['id']) && (int) $query['id'] > 0) || $isBuilderWay;
		unset($query['form_key'], $query['key']);
		if (!$keepTask) {
			unset($query['task']);
		}

		try {
			/** @var \Magento\Backend\Model\Url $url */
			$url = $this->getM2ObjectManager()->create('Magento\Backend\Model\Url');
			// The builder's way in as a query string: whoever has it adds &id=<product id> at the end (the own Claude app
			// is told so), which a path of Magento's route parameters does not take
			if ($isBuilderWay) {
				return (string) $url->getUrl('configbox/admin/index', array('_nosecret' => true, '_query' => $query));
			}
			return (string) $url->getUrl('configbox/admin/index', array_merge($query, array('_nosecret' => true)));
		}
		catch (\Throwable $e) {
			KLog::log('Could not build the back-office address of "'.$link.'": '.$e->getMessage(), 'warning');
			return '';
		}
	}

	/**
	 * A storefront address for a ConfigBox link, built from anywhere - the back office and the console
	 * included, where getRoute() gives back-office addresses. Optional platform method, read with
	 * method_exists() by ConfigboxInvitationHelper::getStorefrontUrl() for the invitation mail.
	 *
	 * The store view is the one whose locale matches $languageTag (de-DE -> de_DE), else the default
	 * view, so a German invitee lands on the German store. Magento's frontend URL builder, never the
	 * area's own: in the admin the object manager's UrlInterface is the backend one. No form key - a
	 * mailed address outlives any session, and Magento does not ask one of a GET.
	 *
	 * @param string $link        e.g. index.php?option=com_configbox&view=invitation&token=...
	 * @param string $languageTag e.g. de-DE; empty for the default store view
	 * @return string Absolute URL, or '' to let the caller fall back
	 */
	public function getStorefrontRoute($link, $languageTag = '') {

		if (strpos((string) $link, 'http') === 0) {
			return (string) $link;
		}

		$query = array();
		parse_str((string) parse_url((string) $link, PHP_URL_QUERY), $query);

		if (empty($query)) {
			return '';
		}

		$storeId = $this->resolveStoreForNewCustomer(array('locale' => (string) $languageTag));

		/** @var \Magento\Framework\Url $url */
		$url = $this->getM2ObjectManager()->create('Magento\Framework\Url');
		$url->setScope($storeId);

		return (string) $url->getUrl('configbox/index/index', array(
			'_scope' => $storeId,
			'_nosid' => true,
			'_query' => $query,
		));

	}

	/**
	 * The storefront pages of ConfigBox product $productId, one per store view - read with method_exists()
	 * by the product edit form's "View in the shop" link (views/adminproduct/view.html.php), which shows the one
	 * in the back office's language, else the default store view's. Each entry is array('label' => store view
	 * name, 'url' => absolute URL, 'language' => de-DE, 'default' => is it the default store view).
	 *
	 * Per store view, the Magento product mapped to it (configbox_product_id) is loaded in that store's
	 * scope, so a product disabled or hidden in one view is left out there, and the URL carries that
	 * view's URL key and store code. An empty array when no enabled, visible Magento product is mapped:
	 * the form then says the product has no page in the shop, instead of linking to the ConfigBox route,
	 * which from the back office would be an admin URL.
	 *
	 * @param int $productId ConfigBox product id
	 * @return array[]
	 */
	public function getStorefrontProductUrls($productId) {

		$urls = array();

		try {

			$objectManager = $this->getM2ObjectManager();

			$criteria = $objectManager->create('Magento\Framework\Api\SearchCriteriaBuilder');
			$criteria->addFilter('configbox_product_id', (int) $productId, 'eq');

			/** @var \Magento\Catalog\Api\ProductRepositoryInterface $repository */
			$repository = $objectManager->get('Magento\Catalog\Api\ProductRepositoryInterface');
			$mappedIds = array();
			foreach ($repository->getList($criteria->create())->getItems() as $product) {
				$mappedIds[] = (int) $product->getId();
			}

			$scopeConfig = $objectManager->get('Magento\Framework\App\Config\ScopeConfigInterface');
			$defaultView = $this->getM2StoreManager()->getDefaultStoreView();

			foreach ($this->getM2StoreManager()->getStores(false) as $store) {
				if (!$store->isActive()) {
					continue;
				}
				foreach ($mappedIds as $mappedId) {
					/** @var \Magento\Catalog\Model\Product $product */
					$product = $repository->getById($mappedId, false, (int) $store->getId(), true);
					if ((int) $product->getStatus() !== \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED
						|| (int) $product->getVisibility() === \Magento\Catalog\Model\Product\Visibility::VISIBILITY_NOT_VISIBLE
						|| !in_array((int) $store->getWebsiteId(), array_map('intval', (array) $product->getWebsiteIds()), true)) {
						continue;
					}
					$url = (string) $product->getUrlModel()->getUrl($product, array('_scope' => (int) $store->getId(), '_nosid' => true));
					if ($url !== '') {
						$locale = (string) $scopeConfig->getValue('general/locale/code', \Magento\Store\Model\ScopeInterface::SCOPE_STORE, $store->getId());
						$urls[] = array(
							'label' => (string) $store->getName(),
							'url' => $url,
							'language' => str_replace('_', '-', $locale),
							'default' => ($defaultView && (int) $defaultView->getId() === (int) $store->getId()),
						);
						break;
					}
				}
			}

		}
		catch (\Throwable $e) {
			KLog::log('Could not list the storefront pages of ConfigBox product '.(int) $productId.': '.$e->getMessage(), 'warning');
		}

		return $urls;

	}

	/**
	 * `in_cart=1`: Magento\Checkout\Controller\Cart::getBackUrl() sends the visitor to the cart
	 * page after the add when it is set (and keeps the "You added … to your shopping cart"
	 * message), where the store default (`checkout/cart/redirect_to_cart` = 0) returns to the
	 * product page - measured: the advisor's "you are being taken to the cart" ended on the
	 * product page every time.
	 *
	 * @return array<string, string>
	 */
	public function getHostCartSubmitFields() {
		return array('in_cart' => '1');
	}

	public function getRoute($url, $encode = true, $secure = NULL) {
		if (strpos($url,'http') === 0) {
			return $url;
		}

		$parsed = parse_url($url);

		if (isset($parsed['query'])) {
			$params = array();
			parse_str($parsed['query'],$params);
		}

		$params['form_key'] = $this->getM2FormKey()->getFormKey();

		// Magento's route parameters are path segments and take no arrays (te[event]=...): those go in the query.
		foreach ($params as $name => $value) {
			if (is_array($value)) {
				$params['_query'][$name] = $value;
				unset($params[$name]);
			}
		}

		if ($secure !== NULL) {
			$params['_secure'] = $secure;
		}

		// The ConfigBox admin page is always configbox/admin/index (etc/adminhtml/menu.xml). '*/*/index'
		// meant "the route of the page we are on", true only on that page: links built elsewhere in the
		// admin - the CBX entry of Magento's admin menu on every admin page, the product edit form -
		// came out as e.g. admin/dashboard/index/option/com_configbox/... and led nowhere.
		if ($this->isAdminArea()) {
			$url = $this->getM2BackendUrl()->getUrl('configbox/admin/index', $params);
		}
		else {
			if (KRequest::getVar('key')) {
				$params['key'] = KRequest::getString('key');
			}
			$url = $this->getM2Url()->getUrl('configbox/index/index',$params);
		}

		return $url;
	}

	/**
	 * KLink::getShareableRoute(): the same route as getRoute() without the session's tokens - no
	 * form_key (getRoute() adds it for the storefront forms, whose POST Magento's CSRF check refuses
	 * without it) and no admin secret key. In the back office the ConfigBox admin page's key-less
	 * address (the admin controller sends a stale or missing key on to the current one, see
	 * Controller/Adminhtml/Admin/Index::_processUrlKeys()). '' when Magento cannot build it, and
	 * KLink falls back.
	 *
	 * @param string $url A link before routing
	 * @return string An absolute URL
	 */
	public function getShareableRoute($url) {

		if (strpos((string) $url, 'http') === 0) {
			return (string) $url;
		}

		$query = array();
		parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);
		unset($query['form_key'], $query['key']);

		try {
			if ($this->isAdminArea()) {
				return (string) $this->getM2BackendUrl()->getUrl('configbox/admin/index', $query + array('_nosecret' => true));
			}
			return (string) $this->getM2Url()->getUrl('configbox/index/index', $query);
		}
		catch (\Throwable $e) {
			KLog::log('Could not build the shareable address of "'.$url.'": '.$e->getMessage(), 'warning');
			return '';
		}

	}

	public function getEndpointUrl($controllerName, $taskName, $encode = false) {

		// Magento 2 routes ConfigBox through the fixed path configbox/index/index
		// (frontName/controller/action) — the single Index controller is the dispatcher, and it
		// reads the ConfigBox controller/task from the request params below.
		//
		// The route MUST stay 'configbox/index/index'. An earlier version built the route as
		// 'configbox/<controllerName>/<taskName>' to keep those names visible in the URL, but
		// Magento's standard router resolves the first two path segments after the frontName to a
		// real controller class + action (e.g. Controller/M2configurator/GetConfiguratorHtml) —
		// which do not exist (only Controller/Index/Index does) — so every XHR 404'd and the
		// frontend configurator was dead. Controller/task ride in the params instead; getRoute()
		// above uses the same fixed route for the same reason.
		$params = array(
			'controller' => $controllerName,
			'task' => $taskName,
			'output_mode' => 'view_only',
		);

		$params['form_key'] = $this->getM2FormKey()->getFormKey();

		// The backend is a different route. `configbox/index/index` is the FRONTEND dispatcher
		// (Controller/Index/Index); there is no such adminhtml controller, so an XHR built from an
		// admin screen with that route 404s under the admin base URL. getRoute() has always
		// branched here — getEndpointUrl() did not, so every admin screen driving itself through
		// configbox/server (the charset fixer's convert button being the first) silently failed.
		// Named explicitly, not '*/*/index' (the route of the page we are on): an XHR from an admin page
		// other than ConfigBox's own - the product edit form - must reach ConfigBox too. The backend URL
		// builder appends the secret key itself.
		if ($this->isAdminArea()) {
			return $this->getM2BackendUrl()->getUrl('configbox/admin/index', $params);
		}

		if (KRequest::getVar('key')) {
			$params['key'] = KRequest::getString('key');
		}

		return $this->getM2Url()->getUrl('configbox/index/index', $params);
	}

	/**
	 * On Magento the configurator does not have a page of its own: the module embeds it in the
	 * host's product page (view/frontend/layout/catalog_product_view.xml), and a Magento product says
	 * which ConfigBox product it configures through the `configbox_product_id` attribute. So the link
	 * to "configure product 12" is the URL of the Magento product carrying 12 - the page the store
	 * sells from, with its own name, images, price and add-to-cart - and NOT the configuratorpage view
	 * dispatched through configbox/index/index, which renders the configurator on a bare page that
	 * exists mostly for the API and for stores without a product-page integration.
	 *
	 * WHICH PRODUCT, WHEN SEVERAL MAP. More than one Magento product may carry the same ConfigBox id
	 * (a variant per store view, a retired duplicate). Only enabled products that are visible on their
	 * own count, and the first one found wins; a disabled or hidden product would send the visitor to
	 * a 404. When nothing qualifies, the ConfigBox route is returned - the link still works, it is just
	 * not the page a customer would ever have found by browsing.
	 *
	 * The page id has no counterpart on a product page (the fragment loader opens the product's
	 * first page) and is kept only for the fallback. Memoised per request: the catalog index asks
	 * once per product, and the repository search behind it is a real query.
	 *
	 * @see InterfaceKenedoPlatform::getConfiguratorPageUrl()
	 */
	public function getConfiguratorPageUrl($productId, $pageId = 0, $encode = false) {

		$productId = (int) $productId;
		$pageId = (int) $pageId;
		$memoKey = $productId.':'.$pageId.':'.($encode ? '1' : '0');

		if (isset($this->configuratorPageUrls[$memoKey])) {
			return $this->configuratorPageUrls[$memoKey];
		}

		$url = $this->getMappedProductUrl($productId);

		if ($url !== '') {
			if ($encode) {
				$url = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
			}
		}
		else {
			$url = $this->getRoute('index.php?option=com_configbox&view=configuratorpage&prod_id='.$productId.'&page_id='.$pageId, $encode);
		}

		$this->configuratorPageUrls[$memoKey] = $url;

		return $url;

	}

	/** @var float[] getHostProductPriceNet() of this request */
	protected $hostProductPrices = array();

	/**
	 * What Magento charges for the product itself, before ConfigBox's configuration is added: its final
	 * price (special, tier and group prices, catalog price rules) for the current customer, net, in base
	 * currency. Asked for with method_exists() by ConfigboxPrices::getHostProductPrice().
	 *
	 * The customer is ConfigBox's current one and not Magento's session: an agent or an API client acts
	 * for a customer who is signed in nowhere.
	 *
	 * @param int $cbProductId
	 * @param int $quantity
	 * @return float 0.0 when no enabled Magento product sells it
	 */
	public function getHostProductPriceNet($cbProductId, $quantity = 1) {

		$om = $this->getM2ObjectManager();
		$user = ConfigboxUserHelper::getUser();
		$customerId = ($user && !empty($user->platform_user_id)) ? (int) $user->platform_user_id : 0;
		$storeId = (int) $this->getM2StoreManager()->getStore()->getId();
		$memoKey = $cbProductId.':'.$quantity.':'.$customerId.':'.$storeId;

		if (isset($this->hostProductPrices[$memoKey])) {
			return $this->hostProductPrices[$memoKey];
		}

		// The same choice AgentOrderPlacer makes when it places the order.
		/** @var \Magento\Catalog\Model\ResourceModel\Product\Collection $collection */
		$collection = $om->get('Magento\Catalog\Model\ResourceModel\Product\CollectionFactory')->create();
		$collection->addAttributeToFilter('configbox_product_id', (int) $cbProductId);
		$collection->addAttributeToFilter('status', \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED);
		if ($storeId) {
			$collection->addStoreFilter($storeId);
		}
		$collection->setPageSize(1);
		$productId = (int) $collection->getFirstItem()->getId();

		$net = 0.0;

		if ($productId) {

			$groupId = \Magento\Customer\Api\Data\GroupInterface::NOT_LOGGED_IN_ID;

			if ($customerId) {
				try {
					$groupId = (int) $this->getM2CustomerRepository()->getById($customerId)->getGroupId();
				}
				catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
					// The account is gone: what anybody pays.
				}
			}

			// A copy of its own: the group must not stick to the product the page is showing.
			$product = clone $om->get('Magento\Catalog\Api\ProductRepositoryInterface')->getById($productId, false, $storeId);
			$product->setCustomerGroupId($groupId);
			$product->unsetData('final_price');
			// The product alone: a cart filled earlier in this request may have left its configured option on it.
			$product->setCustomOptions(array());
			$final = (float) $product->getFinalPrice($quantity);

			// Entered gross in some shops.
			$net = (float) $om->get('Magento\Catalog\Helper\Data')->getTaxPrice($product, $final, false, null, null, null, null, null, false);
		}

		return $this->hostProductPrices[$memoKey] = $net;
	}

	/** @var string[] getHostProductUrl() of this request, by store and ConfigBox product id */
	protected $hostProductUrls = array();

	/**
	 * The page of a ConfigBox product in the shop. Asked for with method_exists() by
	 * ConfigboxStorefrontCatalogHelper::getProductUrl() (product feed, AI assistants' tools).
	 *
	 * @param int $cbProductId
	 * @return string '' when no enabled, visible Magento product sells it
	 */
	public function getHostProductUrl($cbProductId) {

		$memoKey = (int) $this->getM2StoreManager()->getStore()->getId().':'.(int) $cbProductId;

		if (!isset($this->hostProductUrls[$memoKey])) {
			$this->hostProductUrls[$memoKey] = $this->getMappedProductUrl((int) $cbProductId);
		}

		return $this->hostProductUrls[$memoKey];
	}

	/**
	 * The storefront URL of the enabled, individually visible Magento product mapped to a ConfigBox
	 * product, or '' when there is none (or the lookup failed - logged, never fatal: a link is not
	 * worth a broken page).
	 *
	 * @param int $cbProductId
	 * @return string
	 */
	protected function getMappedProductUrl($cbProductId) {

		try {

			$objectManager = $this->getM2ObjectManager();

			// create(), not get(): the builder accumulates filters, and a shared instance would carry
			// this lookup's filters into whoever asks for one next.
			/** @var \Magento\Framework\Api\SearchCriteriaBuilder $criteria */
			$criteria = $objectManager->create('Magento\Framework\Api\SearchCriteriaBuilder');
			$criteria->addFilter('configbox_product_id', (int) $cbProductId, 'eq');
			$criteria->addFilter('status', \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED, 'eq');
			$criteria->addFilter('visibility', \Magento\Catalog\Model\Product\Visibility::VISIBILITY_NOT_VISIBLE, 'neq');
			$criteria->setPageSize(1);

			/** @var \Magento\Catalog\Api\ProductRepositoryInterface $repository */
			$repository = $objectManager->get('Magento\Catalog\Api\ProductRepositoryInterface');

			foreach ($repository->getList($criteria->create())->getItems() as $product) {
				/** @var \Magento\Catalog\Model\Product $product */
				$url = (string) $product->getProductUrl();
				if ($url !== '') {
					return $url;
				}
			}

		}
		catch (\Throwable $e) {
			KLog::log('Could not resolve the Magento product page for ConfigBox product '.(int) $cbProductId.', falling back to the ConfigBox route: '.$e->getMessage(), 'warning');
		}

		return '';

	}

	public function getActiveMenuItemId() {
		return 0;
	}

    public function getLanguages() {
		$objectManager = \Magento\Framework\App\ObjectManager::getInstance();
		$storeManager = $objectManager->get('Magento\Store\Model\StoreManagerInterface');
		$scopeConfig = $objectManager->get('Magento\Framework\App\Config\ScopeConfigInterface');
		$languages = [];

        $stores = $storeManager->getStores();
        $collectedTags = [];
        foreach($stores as $store) {
            $localeCode = $scopeConfig->getValue('general/locale/code', \Magento\Store\Model\ScopeInterface::SCOPE_STORE, $store->getStoreId());
            $tag = str_replace('_', '-', $localeCode);

            if (in_array($tag, $collectedTags)) {
            	continue;
            }
			$collectedTags[] = $tag;

            $language = \Locale::getPrimaryLanguage($tag);
            $country = \Locale::getRegion($tag);
            $allLanguages = (new \Magento\Framework\Locale\Bundle\LanguageBundle())->get($tag)['Languages'];
            $allCountries = (new \Magento\Framework\Locale\Bundle\RegionBundle())->get($tag)['Countries'];

            $label = $allLanguages[$language] . ' (' . $allCountries[$country] . ')';

            // Keyed by tag, as the interface and the other platforms do: the setup assistant's prices step,
            // getLanguageByTag() and getUrlCodeForLanguageTag() look languages up by their tag.
            $languages[$tag] = new KenedoObject(array('tag'=>$tag, 'label'=>$label, 'urlCode'=>$tag));
        }
        return $languages;
    }

	/**
	 * ConfigBox users map to Magento customers (platform_user_id = customer entity id, kept in
	 * step by ConfigboxUserHelper::syncWithPlatformUser()), and the admin's customer form is
	 * reachable from the admin area - so the order view can link to it.
	 *
	 * @return bool
	 */
	public function platformUserEditFormIsReachable() {
		return $this->isAdminArea();
	}

	/**
	 * Whether the signed-in admin may open Magento's customer form: its own ACL resource,
	 * asked of Magento's authorization rather than assumed.
	 *
	 * @return bool
	 */
	public function userCanEditPlatformUsers() {

		if (!$this->isAdminArea()) {
			return false;
		}

		try {
			return (bool) $this->getM2ObjectManager()->get('Magento\Framework\AuthorizationInterface')->isAllowed('Magento_Customer::manage');
		}
		catch (\Throwable $e) {
			return false;
		}

	}

	// ConfigBox users map to Magento customers; no customer is an admin, so the
	// test-automation endpoint stays closed on this platform.
	public function platformUserIsSuperUser($platformUserId) {
		return false;
	}

	/**
	 * @param int $platformUserId Magento customer id
	 * @return string The admin's customer edit form for that customer, '' outside the admin area
	 */
	public function getPlatformUserEditUrl($platformUserId) {

		if (!$this->isAdminArea() || !(int) $platformUserId) {
			return '';
		}

		try {
			return (string) $this->getM2BackendUrl()->getUrl('customer/index/edit', array('id' => (int) $platformUserId));
		}
		catch (\Throwable $e) {
			return '';
		}

	}

	public function getComponentDir($componentName) {

		// Dev layout (the cbx-magento dev site and its per-worktree site copies): the lib is a
		// git submodule at <project root>/cbx, one level above the Magento root. Resolve it
		// RELATIVE to this Magento root FIRST - a fixed path (like the container-wide
		// CB_M2_COMPONENT_DIR env var below) would point every isolated worktree copy of the
		// site back at the MAIN checkout's lib under bin/magento, which is exactly the
		// cross-contamination worktree isolation exists to prevent. The kenedo dir check keeps
		// a random sibling cbx/ directory from being mistaken for the lib.
		$devDir = dirname($this->getM2DirectoryList()->getRoot()) . '/cbx';
		if (is_dir($devDir . '/external/kenedo')) {
			return $devDir;
		}

		// Env override for dev layouts the relative rule cannot guess.
		$override = getenv('CB_M2_COMPONENT_DIR');
		if (is_string($override) && $override !== '' && is_dir($override)) {
			return rtrim($override, '/');
		}

		// Installed as a composer package: vendor/rovexo/cbx-lib, this repo's tree as it is (flat). The
		// older wrapper package that nested the sources under src/ was rovexo/configbox-php and is not
		// supported since CBX 4 (package rovexo/cbx-lib, 2026-12-15).
		return $this->getM2DirectoryList()->getRoot() . "/vendor/rovexo/cbx-lib";
	}

	private $memoUrlAssets;

	public function getUrlAssets() {

		if ($this->memoUrlAssets === null) {
			$fileId = 'Rovexo_Cbx::lib-assets/main.js';
			$params = [
				'area' => 'frontend'
			];
			$asset = $this->getM2AssetsRepository()->createAsset($fileId, $params);
			$url = $asset->getUrl();

			// Cut the anchor file off the END only. With Magento's JS minification on (Stores >
			// Configuration > Advanced > Developer, a common production setting) the asset comes back
			// as main.min.js - a plain str_replace('/main.js') then removed nothing, and every CBX asset
			// URL was built on top of the file name (lib-assets/main.min.js/css/...: all 404).
			$this->memoUrlAssets = preg_replace('#/main(?:\.min)?\.js$#', '', $url);
		}

		return $this->memoUrlAssets;

	}

	private $memoUrlAdminGuide;

	/**
	 * URL of the shipped admin guide (docs/admin-guide) for serving its co-located
	 * screenshots — see ConfigboxHelpHelper::getGuideUrlBase().
	 *
	 * Magento only serves files under a module's view/<area>/web/, so the guide is
	 * published as lib-docs/admin-guide in the integration module (a symlink next to
	 * lib-assets, materialized where the module ships as a composer package). Resolved
	 * exactly like getUrlAssets() — through the asset repository, anchored on a file
	 * that is guaranteed to exist.
	 *
	 * @return string
	 */
	public function getUrlAdminGuide() {

		if ($this->memoUrlAdminGuide === null) {
			$fileId = 'Rovexo_Cbx::lib-docs/admin-guide/README.md';
			$params = [
				'area' => 'frontend'
			];
			$asset = $this->getM2AssetsRepository()->createAsset($fileId, $params);
			$url = $asset->getUrl();

			$this->memoUrlAdminGuide = preg_replace('#/README\.md$#', '', $url);
		}

		return $this->memoUrlAdminGuide;

	}

	private $memoDirAssets;

	public function getDirAssets() {

		if ($this->memoDirAssets === null) {
			$viewDir = $this->getM2ModuleReader()->getModuleDir(
				\Magento\Framework\Module\Dir::MODULE_VIEW_DIR,
				'Rovexo_Cbx'
			);
			$this->memoDirAssets = $viewDir . '/base/web/lib-assets';
		}

		return $this->memoDirAssets;

	}

	public function getDirCache() {
        return $this->getM2DirectoryList()->getPath(\Magento\Framework\App\Filesystem\DirectoryList::CACHE);
	}

	protected $memoGetDirCustomization;

	/**
	 * @return string Filesystem path to the customization dir.
	 */
	public function getDirCustomization() {

		if ($this->memoGetDirCustomization === null) {

			if ($this->customizationIsModuleInstalled()) {
				$this->memoGetDirCustomization = $this->getM2ModuleReader()->getModuleDir(\Magento\Framework\Module\Dir::MODULE_VIEW_DIR, "Rovexo_CbxCustomizations").'/customizations';
			}
			else {
				$this->memoGetDirCustomization = $this->getTmpPath();
			}

		}

		return $this->memoGetDirCustomization;

    }

	public function getUrlCustomization() {
        return '';
	}

	protected $memoGetDirCustomizationAssets;

	/**
	 * @return string Filesystem path to the customization assets dir.
	 */
	public function getDirCustomizationAssets() {

		if ($this->memoGetDirCustomizationAssets === null) {

			if ($this->customizationIsModuleInstalled()) {
				$this->memoGetDirCustomizationAssets = $this->getM2ModuleReader()->getModuleDir(\Magento\Framework\Module\Dir::MODULE_VIEW_DIR, "Rovexo_CbxCustomizations") . "/base/web";
			}
			else {
				$this->memoGetDirCustomizationAssets = $this->getTmpPath();
			}

		}

		return $this->memoGetDirCustomizationAssets;

	}

	public function getUrlCustomizationAssets() {
		$params = array('_secure' => $this->requestUsesHttps());
		$url = $this->getM2AssetsRepository()->getUrlWithParams('', $params);
		return $url . '/Rovexo_CbxCustomizations';
	}

	public function getDirCustomizationSettings() {
        return $this->getDirCustomization() . "/settings";
	}

	public function getDirDataCustomer() {
        return $this->getM2DirectoryList()->getPath(\Magento\Framework\App\Filesystem\DirectoryList::MEDIA) . "/rovexo/customer";
	}

	public function getUrlDataCustomer() {
        // The media base URL ends with a slash; trimmed, so the address has no '//' in it.
        return rtrim($this->getM2StoreManager()->getStore()->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_MEDIA), '/') . "/rovexo/customer";
	}

	public function getDirDataStore() {
        return $this->getM2DirectoryList()->getPath(\Magento\Framework\App\Filesystem\DirectoryList::MEDIA) . "/rovexo/store";
	}

	public function getUrlDataStore() {
        // The media base URL ends with a slash; trimmed, so the address has no '//' in it.
        return rtrim($this->getM2StoreManager()->getStore()->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_MEDIA), '/') . "/rovexo/store";
	}

	public function getTemplateOverridePath($component, $viewName, $templateName) {
		$path = '';
		return $path;
	}

	/**
	 * Should set the given error handler callable unless the app should not deal with custom error handling on this platform
	 * @param callable $errorHandler
	 * @return callable|null The handler that was active before (what set_error_handler() returns) - KLog hands
	 *                       errors from outside ConfigBox on to it. NULL when there was none or nothing was set.
	 * @see set_error_handler()
	 */
	public function setErrorHandler($errorHandler) {

	}

	/**
	 * Should call restore_error_handler unless the app should not deal with custom error handling on this platform.
	 * @see restore_error_handler()
	 */
	public function restoreErrorHandler() {

	}

	/**
	 * @inheritDoc
	 */
	public function setExceptionHandler($callable) {

	}

	/**
	 * @inheritDoc
	 */
	public function restoreExceptionHandler() {

	}

	/**
	 * Should set the given shutdown function callable unless the app should not deal with custom error handling on
	 * this platform
	 * @param callable $callback
	 * @see register_shutdown_function()
	 */
	public function registerShutdownFunction($callback) {

	}

    public function renderHeadScriptDeclarations() {
        foreach ($this->headScriptDeclarations as $js) {
            ?>
            <script type="text/javascript">
                <?php echo $js;?>
            </script>
            <?php
        }
    }

    public function renderBodyScriptDeclarations() {
        $output = '';
        foreach ($this->bodyScriptDeclarations as $js) {
            $output .= '<script type="text/javascript">'."\n";
            $output .= $js."\n";
            $output .= '</script>';
        }
        echo $output;
    }

    public function renderStyleSheetLinks() {

        foreach ($this->stylesheetUrls as $url) {
            ?>
            <link href="<?php echo hsc($url);?>" rel="stylesheet" />
            <?php
        }
    }

    public function renderStyleDeclarations() {

        foreach ($this->inlineStyles as $css) {
            ?>
            <style type="text/css">
                <?php echo $css;?>
            </style>
            <?php
        }

    }

    public function echoOutput($output) {
		$this->sendDocumentMimeType();
		echo $output;
		exit();
    }

    protected $memoCustomizationIsModuleInstalled;

	/**
	 * @return bool
	 */
    protected function customizationIsModuleInstalled() {

    	if ($this->memoCustomizationIsModuleInstalled === NULL) {
			$moduleManager = $this->getM2ObjectManager()->get('\Magento\Framework\Module\Manager');
			$this->memoCustomizationIsModuleInstalled = $moduleManager->isEnabled('Rovexo_CbxCustomizations');
	    }

		return $this->memoCustomizationIsModuleInstalled;

	}

	/**
	 * @inheritDoc
	 */
	public function getCsrfTokenName() {
		return 'form_key';
	}

	/**
	 * @inheritDoc
	 */
	public function getCsrfTokenValue() {
		$formKey = $this->getM2ObjectManager()->get('Magento\Framework\Data\Form\FormKey');
		return $formKey->getFormKey();
	}

	/**
	 * @inheritDoc
	 */
	public function requestUsesHttps() {
		$storeManager = $this->getM2ObjectManager()->get('Magento\Store\Model\StoreManagerInterface');
		return $storeManager->getStore()->isCurrentlySecure();
	}

	/**
	 * @return string customization dir before CB 3.3.0
	 */
	public function getOldDirCustomization() {
		return $this->getDirCustomization();
	}

	/**
	 * @return string customization assets dir before CB 3.3.0
	 */
	public function getOldDirCustomizationAssets() {
		return $this->getDirCustomizationAssets();
	}


	/**
	 * The host's installation secret (see the Joomla twin). Magento: the crypt key from
	 * app/etc/env.php, via the deployment config when the object manager is up.
	 *
	 * @return string
	 */
	public function getSecret() {
		try {
			$om = \Magento\Framework\App\ObjectManager::getInstance();
			$config = $om->get(\Magento\Framework\App\DeploymentConfig::class);
			return (string) $config->get('crypt/key', '');
		}
		catch (Throwable $e) {
			return '';
		}
	}


	/**
	 * Magento keeps its own orders and carts: an order item names the customer's stored files in its product_options
	 * ("file":"<stored name>"), a cart item in its options. Read by ConfigboxQuestionUpload::getDocumentSources(), so that
	 * an order's file stays when its ConfigBox product and the positions are gone.
	 *
	 * @return array<string, string> table (with #__) => column
	 */
	public function getUploadDocumentSources() {
		return array(
			'#__sales_order_item' => 'product_options',
			'#__quote_item_option' => 'value',
		);
	}

	/**
	 * The back office on Magento is the ADMIN user store (Magento\Backend\Model\Auth\Session), never
	 * the customer getUserId() answers with. The three methods together: the signed-in admin user; the
	 * active admin users whose role reaches ConfigBox (all resources, or Rovexo_Cbx::configbox /
	 * ::administration); and the access level from the role's rules - Magento_Backend::all is `full`,
	 * the module's ACL resource Rovexo_Cbx::regional_manager_only (etc/acl.xml, "Regional sales
	 * manager only") is `regional_manager`, anything else `standard`.
	 *
	 * @see InterfaceKenedoPlatform::getBackOfficeUserId()
	 * @see docs/technical/com_configbox_regional_manager_scope.md ("What a platform implements")
	 * @return int
	 */
	public function getBackOfficeUserId() {

		// The admin user a storefront request acts as (actAsUser()).
		if ($this->actingUserId) {
			return $this->actingUserId;
		}

		// The ADMIN session: on Magento getUserId() is the storefront customer, a different user store.
		try {
			$auth = $this->getM2ObjectManager()->get('Magento\Backend\Model\Auth\Session');
			if ($auth->isLoggedIn() && $auth->getUser()) {
				return (int) $auth->getUser()->getId();
			}
		}
		catch (\Throwable $e) {
			// No admin area in this request (storefront, console): nobody is signed in to the back office.
		}

		return 0;

	}

	/**
	 * @see InterfaceKenedoPlatform::getBackOfficeUsers() - see getBackOfficeUserId()
	 * @return object[]
	 */
	// ================================================================================================
	// Capabilities of storefront customers (approvals and the like)
	// ================================================================================================
	//
	// A Magento customer has one customer group, and ConfigBox uses it for prices - so a customer's
	// ConfigBox capabilities (for example "approvals": decides the store's approvals on the website) are
	// the customer attribute "ConfigBox permissions" (cbx_permissions, a multiselect on the admin customer
	// form; module patch AddConfigboxPermissionsCustomerAttribute). Admin users are a different user
	// store with their own ids: their capabilities are ACL resources (canBackOfficeUser()).
	// @see docs/technical/com_configbox_approvals.md, "Magento 2"

	/** @return int The attribute id of cbx_permissions, 0 while the module's patch has not run */
	protected function getPermissionsAttributeId() {
		static $id = null;
		if ($id === null) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT a.`attribute_id` FROM `eav_attribute` AS a
				JOIN `eav_entity_type` AS t ON t.`entity_type_id` = a.`entity_type_id` AND t.`entity_type_code` = 'customer'
				WHERE a.`attribute_code` = 'cbx_permissions'");
			$id = (int) $db->loadResult();
		}
		return $id;
	}

	/**
	 * @param string   $capability
	 * @param int|null $platformUserId Magento customer id; NULL for the signed-in customer
	 * @return bool Whether the customer holds the capability (attribute "ConfigBox permissions")
	 */
	public function canPlatformUser($capability, $platformUserId = NULL) {

		$customerId = ($platformUserId === NULL) ? $this->getUserId() : (int) $platformUserId;
		$attributeId = $this->getPermissionsAttributeId();

		if (!$customerId || !$attributeId || !preg_match('/^[a-z_]+$/', (string) $capability)) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `customer_entity_varchar` AS v
			JOIN `customer_entity` AS c ON c.`entity_id` = v.`entity_id` AND c.`is_active` = 1
			WHERE v.`entity_id` = :id AND v.`attribute_id` = :attr AND FIND_IN_SET(:cap, v.`value`)",
			array('id' => $customerId, 'attr' => $attributeId, 'cap' => (string) $capability));

		return ((int) $db->loadResult() > 0);
	}

	/**
	 * @param string $capability
	 * @return object[] The active customers that hold the capability: id, name, email
	 */
	public function getPlatformUsersWithCapability($capability) {

		$attributeId = $this->getPermissionsAttributeId();

		if (!$attributeId || !preg_match('/^[a-z_]+$/', (string) $capability)) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT c.`entity_id` AS `id`, TRIM(CONCAT(c.`firstname`, ' ', c.`lastname`)) AS `name`, c.`email`
			FROM `customer_entity_varchar` AS v
			JOIN `customer_entity` AS c ON c.`entity_id` = v.`entity_id` AND c.`is_active` = 1
			WHERE v.`attribute_id` = :attr AND FIND_IN_SET(:cap, v.`value`)
			ORDER BY `name`, c.`email`",
			array('attr' => $attributeId, 'cap' => (string) $capability));

		$users = $db->loadObjectList() ?: array();
		foreach ($users as $user) {
			$user->id = (int) $user->id;
		}
		return $users;
	}

	/**
	 * Gives a customer a capability (or takes it away) - the attribute "ConfigBox permissions".
	 *
	 * @param int    $platformUserId Magento customer id
	 * @param string $capability
	 * @param bool   $grant
	 * @return bool false when the customer or the attribute is not there
	 */
	public function setPlatformUserCapability($platformUserId, $capability, $grant = true) {

		$customerId = (int) $platformUserId;
		$attributeId = $this->getPermissionsAttributeId();

		if (!$customerId || !$attributeId || !preg_match('/^[a-z_]+$/', (string) $capability)) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `value` FROM `customer_entity_varchar` WHERE `entity_id` = :id AND `attribute_id` = :attr",
			array('id' => $customerId, 'attr' => $attributeId));
		$current = array_filter(explode(',', (string) $db->loadResult()));

		$values = $grant ? array_values(array_unique(array_merge($current, array((string) $capability)))) : array_values(array_diff($current, array((string) $capability)));

		$db->setPreparedQuery("INSERT INTO `customer_entity_varchar` (`attribute_id`, `entity_id`, `value`) VALUES (:attr, :id, :value)
			ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
			array('attr' => $attributeId, 'id' => $customerId, 'value' => implode(',', $values)));

		return (bool) $db->query();
	}

	/**
	 * @param int|string $platformUserId Magento customer id
	 * @return array|null id, name, email, username, language ('' - the store view decides), blocked
	 */
	public function getPlatformUserContact($platformUserId) {

		if (!(int) $platformUserId) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `entity_id`, `firstname`, `lastname`, `email`, `is_active` FROM `customer_entity` WHERE `entity_id` = ".(int) $platformUserId);
		$row = $db->loadObject();

		if (!$row) {
			return null;
		}

		return array(
			'id'       => (int) $row->entity_id,
			'name'     => trim($row->firstname.' '.$row->lastname),
			'username' => (string) $row->email,
			'email'    => (string) $row->email,
			'language' => '',
			'blocked'  => ((int) $row->is_active !== 1),
		);
	}

	/**
	 * When the customer account was made (the last visit is Magento's customer log, not read here).
	 *
	 * @param int|string $platformUserId Magento customer id
	 * @return array|null registered, lastVisit - UTC 'Y-m-d H:i:s', '' where the site does not know
	 */
	public function getPlatformUserDates($platformUserId) {

		if (!(int) $platformUserId) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `created_at` FROM `customer_entity` WHERE `entity_id` = ".(int) $platformUserId);
		$created = $db->loadResult();

		if ($created === null) {
			return null;
		}

		return array('registered' => (string) $created, 'lastVisit' => '', 'lastVisitKnown' => false);
	}

	/**
	 * @param string $email
	 * @return int The customer with that address, 0 for none
	 */
	public function getPlatformUserIdByEmail($email) {
		return (int) $this->getUserIdByUsername((string) $email);
	}

	/**
	 * The active customers whose name or e-mail address contains the term - for the pickers of
	 * Settings › Approvals and › Quotes and the setup assistant. An empty term gives the first ones by name.
	 *
	 * @param string $term
	 * @param int    $limit
	 * @return object[] id, name, email - by name
	 */
	public function searchPlatformUsers($term, $limit = 30) {

		$term = trim((string) $term);
		$where = '';
		$params = array();

		if ($term !== '') {
			$like = '%'.addcslashes($term, '%_\\').'%';
			$where = " AND (CONCAT(`firstname`, ' ', `lastname`) LIKE :name OR `email` LIKE :email)";
			$params = array('name' => $like, 'email' => $like);
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `entity_id` AS `id`, TRIM(CONCAT(`firstname`, ' ', `lastname`)) AS `name`, `email`
			FROM `customer_entity`
			WHERE `is_active` = 1".$where."
			ORDER BY `name`, `email` LIMIT ".max(1, (int) $limit), $params);

		$users = $db->loadObjectList() ?: array();
		foreach ($users as $user) {
			$user->id = (int) $user->id;
		}

		return $users;
	}

	/**
	 * @param int|string $platformUserId
	 * @return bool Never: a Magento customer is not an admin user (a separate user store)
	 */
	public function isPlatformBackOfficeUser($platformUserId) {
		return false;
	}

	/**
	 * @param string $capability
	 * @return bool Whether anybody but the all-resources roles holds it: a customer through the attribute,
	 *              or an admin role through the ACL resource Rovexo_Cbx::<capability>
	 */
	/**
	 * Where CBX's permissions are given on Magento: the admin user roles, whose resource tree carries
	 * CBX's capabilities (Rovexo_Cbx::<capability>).
	 *
	 * @return string
	 */
	public function getPermissionsUrl() {
		return (string) $this->getM2BackendUrl()->getUrl('adminhtml/user_role/index');
	}

	public function isCapabilityGrantedToAnyGroup($capability) {

		if (!preg_match('/^[a-z_]+$/', (string) $capability)) {
			return false;
		}

		if ($this->getPlatformUsersWithCapability($capability)) {
			return true;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `authorization_rule` WHERE `permission` = 'allow' AND `resource_id` = :resource",
			array('resource' => 'Rovexo_Cbx::'.$capability));

		return ((int) $db->loadResult() > 0);
	}

	/**
	 * Whether a back-office user is also an account of the storefront, under the same id. Not on
	 * Magento: admin users (admin_user) and customers (customer_entity) are separate accounts with ids
	 * of their own, so a customer id must never be looked up among getBackOfficeUsers(). Joomla and
	 * WordPress have one user table and do not need the method (ConfigboxAccountSecurity::isStaff()
	 * asks for it with method_exists()).
	 *
	 * @return bool
	 */
	public function backOfficeUsersAreStorefrontAccounts() {
		return false;
	}

	/**
	 * One ADMIN user, whatever their role and whether active or not - the counterpart of
	 * getPlatformUserContact(), which is a customer.
	 *
	 * @param int $backOfficeUserId admin_user.user_id
	 * @return array|null id, name, email, username, language, blocked
	 */
	public function getBackOfficeUserContact($backOfficeUserId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `user_id`, `firstname`, `lastname`, `username`, `email`, `is_active`, `interface_locale` FROM `admin_user` WHERE `user_id` = :id",
			array('id' => (int) $backOfficeUserId));
		$row = $db->loadObject();

		if (!$row) {
			return null;
		}

		return array(
			'id'       => (int) $row->user_id,
			'name'     => trim($row->firstname.' '.$row->lastname),
			'username' => (string) $row->username,
			'email'    => (string) $row->email,
			'language' => str_replace('_', '-', (string) $row->interface_locale),
			'blocked'  => ((int) $row->is_active !== 1),
		);
	}

	public function getBackOfficeUsers() {

		// Active admin users whose role reaches ConfigBox: all resources, or ConfigBox's own.
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT DISTINCT u.`user_id` AS `id`, TRIM(CONCAT(u.`firstname`, ' ', u.`lastname`)) AS `name`, u.`username`, u.`email`
			FROM `admin_user` AS u
			JOIN `authorization_role` AS ur ON ur.`user_id` = u.`user_id` AND ur.`role_type` = 'U'
			JOIN `authorization_rule` AS r ON r.`role_id` = ur.`parent_id` AND r.`permission` = 'allow'
				AND r.`resource_id` IN ('Magento_Backend::all', 'Rovexo_Cbx::configbox', 'Rovexo_Cbx::administration')
			WHERE u.`is_active` = 1
			ORDER BY `name`, u.`username`");
		$users = $db->loadObjectList() ?: array();

		foreach ($users as $user) {
			$user->id = (int) $user->id;
		}

		return $users;

	}

	/**
	 * @see InterfaceKenedoPlatform::getBackOfficeAccessLevel() - see getBackOfficeUserId()
	 * @param int $backOfficeUserId
	 * @return string
	 */
	public function getBackOfficeAccessLevel($backOfficeUserId) {

		$backOfficeUserId = (int) $backOfficeUserId;

		if ($backOfficeUserId === 0) {
			return 'standard';
		}

		// What the user's role allows: Magento_Backend::all is full access; the module's own
		// "Regional sales manager only" resource marks a manager; anything else is standard.
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT r.`resource_id`
			FROM `authorization_role` AS ur
			JOIN `authorization_rule` AS r ON r.`role_id` = ur.`parent_id` AND r.`permission` = 'allow'
			WHERE ur.`user_id` = ".$backOfficeUserId." AND ur.`role_type` = 'U'
				AND r.`resource_id` IN ('Magento_Backend::all', 'Rovexo_Cbx::regional_manager_only')");
		$resources = $db->loadResultList() ?: array();

		if (in_array('Magento_Backend::all', $resources, true)) {
			return 'full';
		}

		if (in_array('Rovexo_Cbx::regional_manager_only', $resources, true)) {
			return 'regional_manager';
		}

		return 'standard';

	}

	/**
	 * A back-office capability is the module's ACL resource Rovexo_Cbx::<capability>
	 * (etc/acl.xml - Rovexo_Cbx::settings, "Edit ConfigBox settings"), read from the admin user's
	 * role. A role with all resources (Magento_Backend::all) always passes. No admin user (0) never
	 * passes; the console is let through before the platform is asked
	 * (ConfigboxBackOfficePermissions::can()).
	 *
	 * @see InterfaceKenedoPlatform::canBackOfficeUser()
	 * @see docs/technical/com_configbox_backoffice_permissions.md ("What a platform implements")
	 * @param string   $capability e.g. 'settings'
	 * @param int|null $backOfficeUserId NULL: the admin user of this request
	 * @return bool
	 */
	public function canBackOfficeUser($capability, $backOfficeUserId = NULL) {

		$userId = ($backOfficeUserId === NULL) ? $this->getBackOfficeUserId() : (int) $backOfficeUserId;

		if ($userId === 0 || !preg_match('/^[a-z_]+$/', (string) $capability)) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT r.`resource_id`
			FROM `authorization_role` AS ur
			JOIN `authorization_rule` AS r ON r.`role_id` = ur.`parent_id` AND r.`permission` = 'allow'
			WHERE ur.`user_id` = :uid AND ur.`role_type` = 'U'
				AND r.`resource_id` IN ('Magento_Backend::all', :resource)",
			array('uid' => $userId, 'resource' => 'Rovexo_Cbx::'.$capability));

		return (bool) ($db->loadResultList() ?: array());
	}

	/**
	 * Gives the capability to every admin role that can open ConfigBox today, except regional-manager
	 * roles and roles that have a rule for it already (Rovexo\Cbx\Model\Acl\CapabilityGrant; the
	 * module's data patch GrantConfigboxSettingsToRoles does the same once on upgrade).
	 *
	 * @see InterfaceKenedoPlatform::grantBackOfficeCapabilityToManagers()
	 * @param string $capability
	 * @return string[] Names of the roles that got it now
	 */
	public function grantBackOfficeCapabilityToManagers($capability) {
		try {
			return (array) $this->getM2ObjectManager()->get('Rovexo\Cbx\Model\Acl\CapabilityGrant')->grant((string) $capability);
		}
		catch (\Throwable $e) {
			KLog::log('Could not give the back-office capability "'.$capability.'" to the admin roles: '.$e->getMessage(), 'error');
			return array();
		}
	}

	// ================================================================================================
	// Store setup (dashboard checklist): not implemented on this platform yet - the checklist leaves
	// the groups and the menu items out here. Magento has customer groups for the storefront (customers, partners) and admin roles for the back office (managers, staff): the Magento session implements these, and the storefront menu as the theme's top links, or leaves it out.
	// @see docs/technical/com_configbox_setup_checklist.md ("What a platform implements")
	// ================================================================================================

	/**
	 * "Store setup" groups: not on Magento, by decision. A Magento customer belongs to exactly ONE
	 * customer group, and ConfigBox already uses that group for prices (a company's "Customer Group",
	 * group prices, prices on request). Putting accounts into a "customers" / "partners" group at sign-in
	 * would replace the group their prices hang on. Back-office access is Magento's admin roles with the
	 * ConfigBox ACL resources, set up in Magento's own role editor. So the checklist leaves groups out.
	 *
	 * @return bool
	 */
	public function supportsPlatformGroupSetup() {
		return false;
	}

	public function findPlatformGroupForRole($role, array $titles) {
		return 0;
	}

	public function createPlatformGroupForRole($role, $title) {
		return 0;
	}

	public function getPlatformGroupTitle($groupId) {
		return '';
	}

	public function addUserToPlatformGroup($platformUserId, $groupId) {
		return false;
	}

	public function isUserInPlatformGroup($platformUserId, $groupId) {
		return false;
	}

	// The bulk website-group actions (ConfigboxGroupAssignment) need these three; until this platform
	// implements them the lists do not offer the actions (listPlatformGroups() is empty).
	public function listPlatformGroups() {
		return array();
	}

	public function removeUserFromPlatformGroup($platformUserId, $groupId) {
		return false;
	}

	public function getPlatformGroupIdsOfUser($platformUserId) {
		return array();
	}

	/**
	 * "Store setup" menu items: not on Magento. Magento has no generic storefront menu - the top menu is
	 * the category tree and the header links are layout blocks - so there is nothing to add an item to;
	 * the partner and customer areas are reached from the header's account links and ConfigBox's own
	 * pages. The checklist leaves menu items out.
	 *
	 * @return string[]
	 */
	public function getStorefrontMenuLanguages() {
		return array();
	}

	public function storefrontMenuItemExists(array $page, $languageTag) {
		return false;
	}

	public function setStorefrontMenuItemsVisible(array $page, $visible) {
		return 0;
	}

	public function createStorefrontMenuItem(array $page, $languageTag, $title) {
		return array('ok' => false, 'message' => 'This platform has no storefront menu ConfigBox can add to.');
	}

	// ================================================================================================
	// Account security (second sign-in step, passkeys) - ConfigBox's own factor store
	// @see InterfaceKenedoPlatform::getAccountSecuritySupport()
	// @see docs/technical/com_configbox_account_security.md ("ConfigBox's own factor store")
	//
	// Magento's own two-factor module (Magento_TwoFactorAuth) protects ADMIN users only and stays in
	// charge of them; storefront CUSTOMERS' factors live in ConfigBox's own store
	// (ConfigboxSignInFactorStore, table #__configbox_signin_factors). The platform user id is the
	// customer entity id. Magento's customer login does NOT know about them by itself: see "Wiring on
	// Magento 2" in the technical doc for the plugins the module must add.
	// ================================================================================================

	/** @var ConfigboxSignInFactorStore|null */
	protected $signInFactorStore = null;

	/**
	 * @return ConfigboxSignInFactorStore
	 */
	protected function getSignInFactorStore() {
		if ($this->signInFactorStore === null) {
			$this->signInFactorStore = new ConfigboxSignInFactorStore($this);
		}
		return $this->signInFactorStore;
	}

	/**
	 * Off until the platform's own sign-in is guarded (self::$signInGuardInstalled).
	 *
	 * @inheritDoc
	 */
	public function getAccountSecuritySupport() {
		if (self::$signInGuardInstalled == false) {
			return array('secondFactor' => false, 'passkeys' => false);
		}
		return ConfigboxSignInFactorStore::getSupport();
	}

	/** @inheritDoc */
	public function getSignInFactors($platformUserId) {
		return $this->getSignInFactorStore()->getSignInFactors($platformUserId);
	}

	/** @inheritDoc */
	public function needsSecondSignInStep($platformUserId) {
		return $this->getSignInFactorStore()->needsSecondSignInStep($platformUserId);
	}

	/** @inheritDoc */
	public function startAuthenticatorSetup($platformUserId, $accountLabel, $issuer) {
		return $this->getSignInFactorStore()->startAuthenticatorSetup($platformUserId, $accountLabel, $issuer);
	}

	/** @inheritDoc */
	public function confirmAuthenticatorSetup($platformUserId, $code, $title) {
		return $this->getSignInFactorStore()->confirmAuthenticatorSetup($platformUserId, $code, $title);
	}

	/** @inheritDoc */
	public function createBackupCodes($platformUserId) {
		return $this->getSignInFactorStore()->createBackupCodes($platformUserId);
	}

	/** @inheritDoc */
	public function checkSecondFactorCode($platformUserId, $kind, $code) {
		return $this->getSignInFactorStore()->checkSecondFactorCode($platformUserId, $kind, $code);
	}

	/** @inheritDoc */
	public function removeSignInFactor($platformUserId, $factorId) {
		return $this->getSignInFactorStore()->removeSignInFactor($platformUserId, $factorId);
	}

	/** @inheritDoc */
	public function removeAllSignInFactors($platformUserId) {
		return $this->getSignInFactorStore()->removeAllSignInFactors($platformUserId);
	}

	/** @inheritDoc */
	public function getPasskeyRegistrationOptions($platformUserId) {
		return $this->getSignInFactorStore()->getPasskeyRegistrationOptions($platformUserId);
	}

	/** @inheritDoc */
	public function savePasskey($platformUserId, $response, $title) {
		return $this->getSignInFactorStore()->savePasskey($platformUserId, $response, $title);
	}

	/** @inheritDoc */
	public function renamePasskey($platformUserId, $factorId, $title) {
		return $this->getSignInFactorStore()->renamePasskey($platformUserId, $factorId, $title);
	}

	/** @inheritDoc */
	public function getPasskeySignInOptions($platformUserId) {
		return $this->getSignInFactorStore()->getPasskeySignInOptions($platformUserId);
	}

	/** @inheritDoc */
	public function checkPasskeySignIn($platformUserId, $response) {
		return $this->getSignInFactorStore()->checkPasskeySignIn($platformUserId, $response);
	}

	/** @inheritDoc */
	public function confirmSecondSignInStep() {
		$this->getSignInFactorStore()->confirmSecondSignInStep();
	}

	/**
	 * Every factor of the own store is checked on ConfigBox's sign-in card - the platform has no
	 * page of its own for it.
	 *
	 * @inheritDoc
	 */
	public function getSecondSignInStepUrl($returnUrl) {
		return '';
	}

}
