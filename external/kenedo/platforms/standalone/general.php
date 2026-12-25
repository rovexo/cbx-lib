<?php
defined('CB_VALID_ENTRY') or die();

class KenedoPlatformStandalone implements InterfaceKenedoPlatform {
	
	protected $db;
	/**
	 * @var string[] $errors
	 */
	protected $errors;
	
	public function initialize() {

		session_start();

		// Set the option request var like for Joomla, as all is built around that
		if (KRequest::getVar('option') == '') {
			KRequest::setVar('option', 'com_configbox');
		}
	}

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

	public function getDbConnectionData() {

		require_once(KenedoPlatform::p()->getRootDirectory().'/configuration.php');

		$platformConfig = new JConfig();
		
		$connection = new stdClass();
		$connection->hostname 	= $platformConfig->db;
		$connection->username 	= $platformConfig->user;
		$connection->password 	= $platformConfig->password;
		$connection->database 	= $platformConfig->db;
		$connection->hostname 	= $platformConfig->host;
		$connection->prefix 	= $platformConfig->dbprefix;

		$connection->port       = null;
		$connection->socket     = null;

		if (strpos($connection->hostname,':') !== false) {
			$ex = explode(':',$connection->hostname);
			$connection->hostname = $ex[0];
			if (is_numeric($ex[1])) {
				$connection->port = $ex[1];
			}
			else {
				$connection->socket = $ex[1];
			}
		}

		return $connection;
	
	}
	
	public function &getDb() {
		if (!$this->db) {
			require_once(__DIR__.'/database.php');
			$this->db = new KenedoDatabaseStandalone();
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
		header('HTTP/1.1 '.$httpCode.' '. $statusString);
		header('Location: '.$url);
		die();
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
		$this->setResponseHeader('Cache-Control', 'private, no-store');
	}

	/**
	 * @inheritDoc
	 */
	public function endRequest($code = 0) {
		exit($code);
	}

	//TODO: Implement
	public function logout() {
		KSession::set('logged_in',false);
	}

	/**
	 * @inheritDoc
	 */
	public function getApplicationVersion() {
		//TODO: See about how a release number makes sense for standalone
		return '1.0.0';
	}

	//TODO: Implement
	public function authenticate($username, $passwordClear, $secretKey = '') {
		return true;
	}
	//TODO: Implement
	public function login($username) {
		KSession::set('logged_in',true);
	}

	//TODO: Implement
	public function sendSystemMessage($text, $type = NULL) {
		KSession::set('message',$text);
	}
	//TODO: Implement
	public function getVersionShort() {
		return 1.0;
	}
	//TODO: Implement
	public function getDebug() {
		return 0;
	}

	/** @deprecated since 3.8.97 - getSiteTimezoneName() */
	public function getConfigOffset() {
		return $this->getSiteTimezoneName();
	}

	/** No site configuration of its own: PHP's default zone (php.ini date.timezone). */
	/** No host setting: the standalone front controller routes every address itself. */
	public function isUrlRewritingOn() {
		return NULL;
	}

	public function getSiteTimezoneName() {
		$name = date_default_timezone_get();
		return in_array($name, DateTimeZone::listIdentifiers(), true) ? $name : 'UTC';
	}
	/**
	 * @see InterfaceKenedoPlatform::getSiteName() - a standalone install has no host setting for it
	 * @return string
	 */
	public function getSiteName() {
		return '';
	}

	//TODO: Implement
	public function getMailerFromName() {
		return 'ConfigBox';
	}
	//TODO: Implement
	public function getMailerFromEmail() {
		return '';
	}

	public function getTmpPath() {
		return KenedoPlatform::p()->getRootDirectory().'/tmp';
	}

	public function getLogPath() {
		return KenedoPlatform::p()->getRootDirectory().'/logs';
	}
	//TODO: Implement
	public function getLanguageTag() {

		$map = array(
			'en'=>'en-GB',
			'de'=>'de-DE',
			'nl'=>'nl-NL',
			'da'=>'da-DK',
		);

		$fallBack = 'en-GB';

		$tag = KRequest::getString('lang');
		if (!$tag) {
			$tag = $fallBack;
		}
		elseif (strlen($tag) != '5') {
			$tag = (isset($map[$tag])) ? $map[$tag] : $fallBack;
		}

		return $tag;
	}
	
	//TODO: Check if good enough
	public function getLanguageUrlCode($languageTag = NULL) {
		return $this->getLanguageTag();
	}
	
	//TODO: Check if good enough
	public function getDocumentType() {
		return KRequest::getKeyword('format','html');
	}
	
	public function addScript($path, $type = "text/javascript", $defer = false, $async = false) {
		$GLOBALS['document']['scripts'][$path] = 1;
	}
	
	public function addScriptDeclaration($js, $newTag = false, $toBody = false) {
		$tag = '<script type="text/javascript">'."\n//<![CDATA[\n";
		$tag.= $js;
		$tag.= "\n//]]>\n".'</script>';
		$GLOBALS['document']['script_codes'][] = $tag;
	}
	
	public function addStylesheet($path, $type='text/css', $media = 'all') {

		$GLOBALS['document']['stylesheets'][$path] = $media;

		// The store's custom.css stays behind a stylesheet a later view added (KenedoPlatform::getUrlsWithCustomCssLast())
		if (KenedoPlatform::isCustomCssUrl($path) == false) {
			$sheets = $GLOBALS['document']['stylesheets'];
			$ordered = KenedoPlatform::getUrlsWithCustomCssLast(array_combine(array_keys($sheets), array_keys($sheets)));
			$GLOBALS['document']['stylesheets'] = array();
			foreach ($ordered as $url) {
				$GLOBALS['document']['stylesheets'][$url] = $sheets[$url];
			}
		}
	}
	
	public function addStyleDeclaration($css) {
		$css = '<style type="text/css">'.$css.'</style>';
		$GLOBALS['document']['styles'][] = $css;
	}
	
	public function isAdminArea() {
		return false;
	}
	
	public function isSiteArea() {
		return true;
	}
	
		public function getAdminColorScheme() {
		// No host-provided admin light/dark signal; ConfigBox follows the OS via prefers-color-scheme.
		return 'auto';
	}

	public function getHostStyleSheetUrls() {

		// Standalone has no host chrome around ConfigBox, so there is nothing to adapt to.
		return array();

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
	//TODO: Implement
	public function sendEmail($from, $fromName, $recipient, $subject, $body, $isHtml = false, $cc = NULL, $bcc = NULL, $attachmentPath = NULL) {
		return true;
	}
	//TODO: Use
	public function getGeneratorTag() {
		return (isset($GLOBALS['document']['metatags']['generator'])) ? $GLOBALS['document']['metatags']['generator'] : '';
	}
	//TODO: Use
	public function setGeneratorTag($string) {
		$GLOBALS['document']['metatags']['generator'] = $string;
	}
	
	public function getUrlBase() {
		$uri = str_replace('components/com_configbox/configbox.php', '', $_SERVER['REQUEST_URI']);
		$scheme = $this->requestUsesHttps() ? 'https' : 'http';
		$response = $scheme.'://'.$_SERVER['HTTP_HOST'] . $uri;
		$response = rtrim($response, '/');
		return $response;
	}

	public function getUrlBaseAssets() {
		return $this->getUrlBase();
	}
	
	public function getDocumentBase() {
		return $this->getUrlBase();
	}
	//TODO: Implement
	public function setDocumentBase($string) {
		return true;
	}
	//TODO: Implement
	public function setDocumentMimeType($mime) {
		return $GLOBALS['document']['mimetype'] = $mime;
	}
	//TODO: Use
	public function getDocumentTitle() {
		return (isset($GLOBALS['document']['title'])) ? $GLOBALS['document']['title'] : '';
	}
	
	public function setDocumentTitle($string) {
		$GLOBALS['document']['title'] = $string;
	}

	/** No host, no trail of its own. */
	public function addToHostBreadcrumb($title, $url = '') {
		return false;
	}

	/** @inheritDoc */
	public function hasProductListPage($listId) {
		return true;
	}
	/** @inheritDoc */
	public function isAddressWordTaken($word, $languageTag, $recordType, $recordId) {
		return false;
	}

	/** @inheritDoc */
	public function setCanonicalUrl($url) {
		$GLOBALS['document']['canonical'] = $url;
	}

	//TODO: Use
	public function setMetaTag($tag,$content) {
		$GLOBALS['document']['metatags'][$tag] = $content;
	}
	
	public function isLoggedIn() {
		return KSession::get('logged_in',false);
	}
	//TODO: Implement
	public function getUserId() {
		return KSession::get('user_id',false);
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

	//TODO: Implement
	public function getUserName($userId = NULL) {
		return KSession::get('user_name',false);
	}
	//TODO: Implement
	public function getUserFullName($userId = NULL) {
		return KSession::get('user_fullname',false);
	}
	public function getUserPasswordEncoded($userId = NULL) {
		return KSession::get('user_passwordencoded',false);
	}
	//TODO: Implement
	public function getUserIdByUsername($username) {
		return KSession::get('user_id',false);
	}

	//TODO: Implement
	public function getUserOwnTimezoneName($userId = NULL) {
		return (string) KSession::get('user_tz', '');
	}

	public function getUserTimezoneName($userId = NULL) {
		$own = $this->getUserOwnTimezoneName($userId);
		return ($own !== '' && in_array($own, DateTimeZone::listIdentifiers(), true)) ? $own : $this->getSiteTimezoneName();
	}
	//TODO: Implement
	public function registerUser($data, $groupIds = array()) {
		
		$userObject = new stdClass();
		
		$userObject->id 		= 99;
		$userObject->name 		= 'name';
		$userObject->username 	= 'username';
		$userObject->password 	= 'password';
		
		return $userObject;
		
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
	//TODO: Implement
	public function isAuthorized($task,$userId = NULL, $minGroupId = NULL) {
		return false;
	}
	//TODO: Implement
	public function passwordsMatch($passwordClear, $passwordEncrypted) {
		return true;
	}
	
	public function passwordMeetsStandards($password) {
		if (mb_strlen($password) < 8) {
			return false;
		}
		if ( preg_match("/[0-9]/", $password) == 0 || preg_match("/[a-zA-Z]/", $password) == 0) {
			return false;
		}
	
		return true;
	}
	
	public function getPasswordStandardsText() {
		return KText::_('Your password should contain at least 8 characters and should contain numbers and letters.');
	}
	
	//TODO: Implement
	/**
	 * No site search of its own.
	 * @param int[] $productIds
	 * @return null
	 */
	public function updateSearchIndex(array $productIds) {
		return null;
	}

	public function setUserLanguage($userId, $languageTag) {
		return null;
	}

	public function changeUserPassword($userId, $passwordClear) {
		return true;
	}
	
	//TODO: Implement
	public function getRootDirectory() {
		$path = realpath(dirname(__FILE__).'/../../../../../../');
		return $path;
	}
	//TODO: Implement
	public function getAppParameters() {
		$params = new KStorage();
		return $params;
	}
	
	public function renderOutput(&$output) {
		if ($this->getDocumentType() != 'html') {
			require(__DIR__.'/tmpl/raw.php');
		}
		else {
			require(__DIR__.'/tmpl/'. KRequest::getKeyword('tmpl','index').'.php');
		}
		
	}

	public function getPasswordResetLink() {
		return '';
	}
	
	public function getPlatformLoginLink() {
		return '';
	}

	public function getPlatformRegisterLink() {
		return '';
	}

	public function hostOwnsCart() {
		return false;
	}

	public function getHostCartSubmitFields() {
		return array();
	}

	public function getRoute($url, $encode = true, $secure = NULL) {
		
		$option = KRequest::getKeyword('option');
		
		$parsed = parse_url($url);
		
		if (isset($parsed['query'])) {
			$query = array();
			parse_str($parsed['query'],$query);
			if (isset($query['option'])) {
				$option = $query['option'];
			}
				
		}
		
		if ($secure === NULL) {
			$scheme = $this->requestUsesHttps() ? 'https' : 'http';
		}
		elseif ($secure == true) {
			$scheme = 'http';
		}
		else {
			$scheme = 'https';
		}

		$url = str_replace('index.php', $scheme .'://'. $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) .'/../../components/'.$option.'/'.str_ireplace('com_','',$option).'.php', $url);
		return $url;

	}


	/**
	 * @see InterfaceKenedoPlatform::hostOwnsCheckout()
	 * @return bool
	 */
	public function hostOwnsCheckout() {
		return false;
	}

	/**
	 * @see InterfaceKenedoPlatform::hostOwnsProductPages()
	 * @return bool
	 */
	public function hostOwnsProductPages() {
		return false;
	}

	/**
	 * @see InterfaceKenedoPlatform::createPlatformUser()
	 * Not built on this platform yet (cbx-joomla / cbx-wordpress implement it): a refusal, never an exception.
	 */
	public function createPlatformUser(array $data, $context) {
		return array('ok' => false, 'platformUserId' => 0, 'username' => '', 'passwordSetByHost' => false, 'code' => 'not_supported', 'message' => 'createPlatformUser is not implemented on this platform yet.');
	}

	public function getEndpointUrl($controllerName, $taskName, $encode = false) {

		// Standalone has no SEF/frontname routing. getRoute() turns the internal URL into a
		// direct URL to components/com_configbox/configbox.php. Controller and task ride along
		// in the query string so they show up in the URL.
		$url = 'index.php?option=com_configbox'
			. '&controller=' . rawurlencode($controllerName)
			. '&task=' . rawurlencode($taskName)
			. '&output_mode=view_only';

		return $this->getRoute($url, $encode);

	}

	/**
	 * @see InterfaceKenedoPlatform::getConfiguratorPageUrl()
	 */
	public function getConfiguratorPageUrl($productId, $pageId = 0, $encode = false) {
		return $this->getRoute('index.php?option=com_configbox&view=configuratorpage&prod_id='.(int) $productId.'&page_id='.(int) $pageId, $encode);
	}

	public function getActiveMenuItemId() {
		return 0;
	}
	
	//TODO: Implement
	public function getLanguages() {

		$german = new stdClass();
		$german->tag = 'de-DE';
		$german->label = 'German';

		$english = new stdClass();
		$english->tag = 'en-GB';
		$english->label = 'English';

		return array('de-DE'=>$german, 'en-GB'=>$english);

	}
	
	//TODO: Implement
	public function platformUserEditFormIsReachable() {
		return false;
	}
	
	//TODO: Implement
	public function userCanEditPlatformUsers() {
		return false;
	}

	public function platformUserIsSuperUser($platformUserId) {
		return false;
	}
	
	//TODO: Implement
	public function getPlatformUserEditUrl($platformUserId) {
		return '';
	}

	public function getComponentDir($componentName) {
		return $this->getRootDirectory().'/components/'.strtolower($componentName);
	}

	public function getDirAssets() {
		$path = $this->getComponentDir('com_configbox').'/assets';
		return $path;
	}

	public function getUrlAssets() {
		$path =  $this->getUrlBaseAssets().'/components/com_configbox/assets';
		return $path;
	}

	public function getDirCache() {
		// Not using JPATH_CACHE on purpose to avoid writing into the admin cache
		return $this->getRootDirectory().'/cache';
	}

	public function getDirCustomization() {
		$path = $this->getComponentDir('com_configbox').'/data/customization';
		return $path;
	}

	public function getUrlCustomization() {
		$path = $this->getUrlBase().'/components/com_configbox/data/customization';
		return $path;
	}

	public function getDirCustomizationAssets() {
		$path = $this->getComponentDir('com_configbox').'/data/customization/assets';
		return $path;
	}

	public function getUrlCustomizationAssets() {
		$path = $this->getUrlBaseAssets().'/components/com_configbox/data/customization/assets';
		return $path;
	}

	public function getDirCustomizationSettings() {
		$path = $this->getComponentDir('com_configbox').'/data/store/private/settings';
		return $path;
	}

	public function getDirDataCustomer() {
		$path = $this->getComponentDir('com_configbox').'/data/customer';
		return $path;
	}

	public function getUrlDataCustomer() {
		$path = $this->getUrlBaseAssets().'/components/com_configbox/data/customer';
		return $path;
	}

	public function getDirDataStore() {
		$path = $this->getComponentDir('com_configbox').'/data/store';
		return $path;
	}

	public function getUrlDataStore() {
		$path = $this->getUrlBaseAssets().'/components/com_configbox/data/store';
		return $path;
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
		return set_error_handler($errorHandler);
	}

	/**
	 * Should call restore_error_handler unless the app should not deal with custom error handling on this platform.
	 * @see restore_error_handler()
	 */
	public function restoreErrorHandler() {
		restore_error_handler();
	}

	/**
	 * @inheritDoc
	 */
	public function setExceptionHandler($callable) {
		set_exception_handler($callable);
	}

	/**
	 * @inheritDoc
	 */
	public function restoreExceptionHandler() {
		restore_exception_handler();
	}

	/**
	 * Should set the given shutdown function callable unless the app should not deal with custom error handling on
	 * this platform
	 * @param callable $callback
	 * @see register_shutdown_function()
	 */
	public function registerShutdownFunction($callback) {
		register_shutdown_function($callback);
	}

	/**
	 * @inheritDoc
	 */
	public function getCsrfTokenName() {
		//Note: Not being used on this platform
		return 'cb_form_key';
	}

	/**
	 * @inheritDoc
	 */
	public function getCsrfTokenValue() {
		//Note: Not being used on this platform
		return '';
	}

	/**
	 * @inheritDoc
	 */
	public function requestUsesHttps() {

		// Check what URI scheme we're dealing with
		if (substr(PHP_SAPI, 0, 3) == 'cli') {
			$scheme = '';
		}
		else {
			// Figure out if on http or https (praying for a definite and straight-forward way in future)
			if(!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
				$scheme = strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']);
			}
			elseif(!empty($_SERVER['HTTPS'])) {
				$scheme = (strtolower($_SERVER['HTTPS']) !== 'off') ? 'https':'http';
			}
			else {
				$scheme = ($_SERVER['SERVER_PORT'] == 443) ? 'https':'http';
			}
		}

		return ($scheme === 'https');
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
	 * The host's installation secret (see the Joomla twin). Standalone has no host config —
	 * an empty answer makes ConfigboxSecretStore fall back to its generated system-var key.
	 *
	 * @return string
	 */
	public function getSecret() {
		return '';
	}


	/**
	 * NOT IMPLEMENTED ON THIS PLATFORM YET - the regional sales manager's view is therefore off
	 * here (nobody can be linked to a manager's record, nobody is narrowed).
	 * Standalone has no back-office users of its own.
	 *
	 * @see InterfaceKenedoPlatform::getBackOfficeUserId()
	 * @see docs/technical/com_configbox_regional_manager_scope.md ("What a platform implements")
	 * @return int
	 */
	public function getBackOfficeUserId() {
		return 0;
	}

	/**
	 * @see InterfaceKenedoPlatform::getBackOfficeUsers() - not implemented yet, see getBackOfficeUserId()
	 * @return object[]
	 */
	public function getBackOfficeUsers() {
		return array();
	}

	/**
	 * @see InterfaceKenedoPlatform::getBackOfficeAccessLevel() - not implemented yet, see getBackOfficeUserId()
	 * @param int $backOfficeUserId
	 * @return string
	 */
	public function getBackOfficeAccessLevel($backOfficeUserId) {
		return 'full';
	}

	/**
	 * NOT MAPPED ON THIS PLATFORM YET: standalone has no back-office users of its own; everybody who
	 * gets past its own gate has every capability.
	 *
	 * @see InterfaceKenedoPlatform::canBackOfficeUser()
	 * @see docs/technical/com_configbox_backoffice_permissions.md ("What a platform implements")
	 * @param string   $capability
	 * @param int|null $backOfficeUserId
	 * @return bool
	 */
	public function canBackOfficeUser($capability, $backOfficeUserId = NULL) {
		return true;
	}

	/**
	 * @see InterfaceKenedoPlatform::grantBackOfficeCapabilityToManagers() - nothing to grant, see canBackOfficeUser()
	 * @param string $capability
	 * @return string[]
	 */
	public function grantBackOfficeCapabilityToManagers($capability) {
		return array();
	}

	// ================================================================================================
	// Store setup (dashboard checklist): not implemented on this platform yet - the checklist leaves
	// the groups and the menu items out here. Standalone has neither user groups nor a menu: nothing to set up.
	// @see docs/technical/com_configbox_setup_checklist.md ("What a platform implements")
	// ================================================================================================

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
	// Standalone has no user store of its own; the factors live in ConfigBox's own store
	// (ConfigboxSignInFactorStore, table #__configbox_signin_factors). The store's PHP-level checks
	// run through this class (testautomation task accountSecurity, op ownStore).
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

	/** @inheritDoc */
	public function getAccountSecuritySupport() {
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
