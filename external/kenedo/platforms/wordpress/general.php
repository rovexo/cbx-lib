<?php
defined('CB_VALID_ENTRY') or die();

class KenedoPlatformWordpress implements InterfaceKenedoPlatform {

	/**
	 * @var bool True while authenticate() checks a password for ConfigBox's own sign-in - the plugin's
	 *           second-step guard on the `authenticate` filter must not refuse that check (ConfigBox
	 *           asks for the second step itself before it signs in).
	 */
	public static $checkingPasswordForConfigbox = false;

	/**
	 * @var bool Set to true by the code that guards the platform's OWN sign-in (the plugin's `authenticate` filter)
	 *           when it registers the guard. Until then getAccountSecuritySupport() answers false: a
	 *           customer who set up a second step could still sign in on the platform's login with the
	 *           password alone. See "Wiring" in docs/technical/com_configbox_account_security.md.
	 */
	public static $signInGuardInstalled = false;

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
	 * @var KenedoDatabaseWordpress
	 */
	protected $db;

	/**
	 * @var string[] $errors
	 */
	protected $errors;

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

	public function initialize() {

		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure('/%postname%/');
		$wp_rewrite->flush_rules();

		/*
		 * Mind that the getRoute method also manipulates URLs a little
		 */

		// CB deals with controller or view, WP with page. So here we sneak in page (copied from controller or view)
		if (in_array(KRequest::getKeyword('page'), [NULL, 'configbox'])) {

			$controllerName = KRequest::getKeyword('controller','');
			$viewName = KRequest::getKeyword('view','');

			if ($controllerName) {
				KLog::log('Manipulating page param. Taking controller name "'.$controllerName.'"', 'debug');
				KRequest::setVar('page', $controllerName);
			}
			if ($viewName) {
				KLog::log('Manipulating page param. Taking view name "'.$viewName.'"', 'debug');
				KRequest::setVar('page', $viewName);
			}

		}

		// If there is no 'action' in the request, then create one (in the <page>.<task> form)
		if (in_array(KRequest::getKeyword('action'), [NULL])) {

			// We best don't manipulate the action if the request does not deal with a CB page. For now let it be existence of controller or view param
			$controllerName = KRequest::getKeyword('controller','');
			$viewName = KRequest::getKeyword('view','');
			if ($controllerName or $viewName) {
				$action = KRequest::getKeyword('page').'.'.KRequest::getKeyword('task', 'display');
				KLog::log('Manipulating action param. Making it "'.$action.'"', 'debug');
				KRequest::setVar('action', $action);
			}


		}

		$this->defineLegacyConstants();

		// Set WP noheader if we deal with view_only or blank body
		if (in_array($this->getOutputMode(), array('view_only', 'in_html_doc') )) {
            KRequest::setVar('noheader', '1', 'GET');
		}

		// Add the actions that make inline script tags rendered in template
		add_action('wp_head', array($this, 'renderHeadScriptDeclarations'), 100000);
		add_action('wp_footer', array($this, 'renderBodyScriptDeclarations'), 100000);

		add_action('admin_head', array($this, 'renderHeadScriptDeclarations'), 100000);
		add_action('admin_footer', array($this, 'renderBodyScriptDeclarations'), 100000);

	}

	private function defineLegacyConstants() {

		define('CONFIGBOX_DIR_CACHE',						KenedoPlatform::p()->getDirCache().'/configbox');
		define('CONFIGBOX_DIR_SETTINGS',					KenedoPlatform::p()->getDirCustomizationSettings());

		define('CONFIGBOX_URL_CONFIGURATOR_FILEUPLOADS',	KenedoPlatform::p()->getUrlDataCustomer().'/public/file_uploads' );
		define('CONFIGBOX_URL_POSITION_IMAGES',				KenedoPlatform::p()->getUrlDataCustomer().'/public/position_images' );

		define('CONFIGBOX_DIR_PRODUCT_IMAGES',				KenedoPlatform::p()->getDirDataStore().'/public/product_images');
		define('CONFIGBOX_DIR_PRODUCT_DETAIL_PANE_ICONS',	KenedoPlatform::p()->getDirDataStore().'/public/product_detail_pane_icons');
		define('CONFIGBOX_DIR_VIS_PRODUCT_BASE_IMAGES',		KenedoPlatform::p()->getDirDataStore().'/public/vis_product_images');
		define('CONFIGBOX_DIR_VIS_ANSWER_IMAGES', 			KenedoPlatform::p()->getDirDataStore().'/public/vis_answer_images');
		define('CONFIGBOX_DIR_DEFAULT_IMAGES',				KenedoPlatform::p()->getDirDataStore().'/public/default_images');
		define('CONFIGBOX_DIR_QUESTION_DECORATIONS',		KenedoPlatform::p()->getDirDataStore().'/public/question_decorations');
		define('CONFIGBOX_DIR_ANSWER_IMAGES',				KenedoPlatform::p()->getDirDataStore().'/public/answer_images');
		define('CONFIGBOX_DIR_ANSWER_PICKER_IMAGES',		KenedoPlatform::p()->getDirDataStore().'/public/answer_picker_images');
		define('CONFIGBOX_DIR_SHOP_LOGOS',					KenedoPlatform::p()->getDirDataStore().'/public/shoplogos');
		define('CONFIGBOX_DIR_MAXMIND_DBS',					KenedoPlatform::p()->getDirDataStore().'/private/maxmind');

		define('CONFIGBOX_URL_PRODUCT_IMAGES',				KenedoPlatform::p()->getUrlDataStore().'/public/product_images');
		define('CONFIGBOX_URL_PRODUCT_GALLERY_IMAGES',		KenedoPlatform::p()->getUrlDataStore().'/public/product_gallery_images');
		define('CONFIGBOX_URL_PRODUCT_DETAIL_PANE_ICONS',	KenedoPlatform::p()->getUrlDataStore().'/public/product_detail_pane_icons');
		define('CONFIGBOX_URL_VIS_PRODUCT_BASE_IMAGES',		KenedoPlatform::p()->getUrlDataStore().'/public/vis_product_images');
		define('CONFIGBOX_URL_VIS_ANSWER_IMAGES', 			KenedoPlatform::p()->getUrlDataStore().'/public/vis_answer_images');
		define('CONFIGBOX_URL_DEFAULT_IMAGES',				KenedoPlatform::p()->getUrlDataStore().'/public/default_images');
		define('CONFIGBOX_URL_QUESTION_DECORATIONS',		KenedoPlatform::p()->getUrlDataStore().'/public/question_decorations');
		define('CONFIGBOX_URL_ANSWER_IMAGES',				KenedoPlatform::p()->getUrlDataStore().'/public/answer_images');
		define('CONFIGBOX_URL_ANSWER_PICKER_IMAGES',		KenedoPlatform::p()->getUrlDataStore().'/public/answer_picker_images');
		define('CONFIGBOX_URL_SHOP_LOGOS',					KenedoPlatform::p()->getUrlDataStore().'/public/shoplogos');
		define('CONFIGBOX_URL_MAXMIND_DBS',					KenedoPlatform::p()->getUrlDataStore().'/private/maxmind');

		define('CONFIGBOX_DIR_QUOTATIONS',					KenedoPlatform::p()->getDirDataCustomer().'/private/quotations' );

		// CUSTOMER DATA
		define('CONFIGBOX_DIR_INVOICES',					KenedoPlatform::p()->getDirDataCustomer().'/private/invoices' );
		define('CONFIGBOX_DIR_CONFIGURATOR_FILEUPLOADS',	KenedoPlatform::p()->getDirDataCustomer().'/public/file_uploads' );
		define('CONFIGBOX_DIR_POSITION_IMAGES',				KenedoPlatform::p()->getDirDataCustomer().'/public/position_images' );



		// Define paths
		/**
		 * URL scheme (without colons or backslashes)
		 * E.g. https
		 * @const  KPATH_ROOT
		 */
		define('KPATH_SCHEME', 	KenedoPlatform::p()->requestUsesHttps() ? 'https' : 'http');

		/**
		 * HTTP Hostname
		 * E.g. configbox.dev
		 * @const  KPATH_HOST
		 */
		define('KPATH_HOST', 	(substr(PHP_SAPI, 0, 3) == 'cli') ? '' : $_SERVER['HTTP_HOST']);

		/**
		 * Platform base URL (scheme://host/path) - without a trailing slash
		 * @const  KPATH_URL_BASE
		 */
		define('KPATH_URL_BASE', KenedoPlatform::p()->getUrlBase());

		/**
		 * Full path to the application's root directory (not the web server's root)
		 * @const  KPATH_ROOT
		 */
		define('KPATH_ROOT', KenedoPlatform::p()->getRootDirectory());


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

	public function getDbConnectionData() {

		$connection = new stdClass();
		$connection->hostname 	= DB_HOST;
		$connection->username 	= DB_USER;
		$connection->password 	= DB_PASSWORD;
		$connection->database 	= DB_NAME;
		$connection->prefix 	= $GLOBALS['table_prefix'];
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
			$this->db = new KenedoDatabaseWordpress();
		}

		return $this->db;
	}

	//TODO: Test
	public function redirect($url, $httpCode = 303) {

		if (headers_sent()) {
			echo '<script type="text/javascript">window.location="'.$url.'"</script>';
			return;
		}

		// The request ends here, as on Joomla and Magento. Without that WordPress went on and built the page
		// the form was posted to (the home page), and a ConfigBox block on it took the queued message meant
		// for the target page. wp_redirect() answers false when a filter cancelled the redirect.
		if (wp_redirect($url, $httpCode) && !(defined('WP_CLI') && WP_CLI)) {
			exit;
		}

	}

	/**
	 * @inheritDoc
	 */
	public function setResponseStatus($code) {
		status_header((int) $code);
	}

	/**
	 * @inheritDoc
	 */
	public function setResponseHeader($name, $value) {
		// WordPress has no response object to go through - it writes headers straight out - so
		// header() IS the platform's own mechanism here, not a bypass of it.
		if (!headers_sent()) {
			header((string) $name.': '.(string) $value);
		}
	}

	/**
	 * @inheritDoc
	 */
	public function endRequest($code = 0) {
		exit($code);
	}

	public function logout() {
		wp_logout();
	}

	/**
	 * @inheritDoc
	 */
	public function getApplicationVersion() {

		$path = WP_PLUGIN_DIR.'/configbox/configbox.php';

		$default_headers = array(
			'Version' => 'Version',
		);

		$data = get_file_data( $path, $default_headers, 'plugin');
		return $data['Version'];

	}

	/**
	 * @param string $username CB username (mind this may not be the platform username)
	 * @param string $passwordClear
	 *
	 * @return bool
	 */
	public function authenticate($username, $passwordClear, $secretKey = '') {
		// The CB 'username' is the billing e-mail — the WP login name may differ, so try both.
		$user = get_user_by('email', $username);
		if (!$user) {
			$user = get_user_by('login', $username);
		}
		if (!$user) {
			return false;
		}
		// The plugin's second-step guard on WordPress's `authenticate` filter lets this check through:
		// ConfigBox's own sign-in asks for the second step itself (see the wiring notes in
		// docs/technical/com_configbox_account_security.md).
		self::$checkingPasswordForConfigbox = true;
		try {
			$response = wp_authenticate($user->user_login, $passwordClear);
		}
		finally {
			self::$checkingPasswordForConfigbox = false;
		}
		return (is_wp_error($response) == false);
	}

	/**
	 * @param string $username CB username (mind this may not be the platform username)
	 * @return bool
	 * @throws Exception
	 */
	public function login($username, $remember = false) {

		// The CB 'username' is the billing e-mail — the WP login name may differ, so try both
		// (same resolution as authenticate()).
		$user = get_user_by('email', $username);
		if (!$user) {
			$user = get_user_by('login', $username);
		}
		if (!$user) {
			return false;
		}

		$platformUserId = $user->ID;

		// $remember: "Keep me signed in" - WordPress's long-lived auth cookie (optional parameter, see
		// ConfigboxLoginHelper::signIn()).
		wp_set_auth_cookie($platformUserId, (bool) $remember);
		// The cookie counts from the next request; this request is the user's from here on too (a
		// company account request files itself right after signing a new visitor in).
		wp_set_current_user($platformUserId);
		do_action( 'wp_login', $user->user_login, $user );

		$userId = ConfigboxUserHelper::getUserIdByPlatformUserId($platformUserId);

		$db = KenedoPlatform::getDb();
		$query = "UPDATE `#__configbox_users` SET `is_temporary` = '0' WHERE `id` = ".intval($userId);
		$db->setQuery($query);
		$db->query();

		// Set the CB user ID
		ConfigboxUserHelper::setUserId($userId);

		return true;

	}

	/**
	 * Queues a message for the visitor's next page - Joomla's enqueueMessage(). WordPress has no message
	 * queue of its own, so the messages wait in the ConfigBox session (which outlives the redirect most
	 * of them are sent before) until takeSystemMessages() hands them to a page: the storefront shows
	 * them above the ConfigBox view (tmpl/index.php, the [configbox] shortcode), wp-admin as admin
	 * notices (configbox.php).
	 *
	 * @param string $text Plain text - it is escaped when shown (some come from payment providers)
	 * @param string|null $type message (the default), notice, warning or error, as on Joomla
	 */
	public function sendSystemMessage($text, $type = NULL) {

		$text = trim((string) $text);

		if ($text === '') {
			return;
		}

		$type = in_array($type, array('message', 'notice', 'warning', 'error'), true) ? $type : 'message';

		$queue = KSession::get(self::SYSTEM_MESSAGES_KEY, array());
		$queue = is_array($queue) ? $queue : array();

		// The same message twice (a redirect chain sending it again) is shown once
		foreach ($queue as $queued) {
			if ($queued['text'] === $text && $queued['type'] === $type) {
				return;
			}
		}

		$queue[] = array('text' => $text, 'type' => $type);
		KSession::set(self::SYSTEM_MESSAGES_KEY, $queue);
	}

	/** The session key of the queued messages (sendSystemMessage()). */
	const SYSTEM_MESSAGES_KEY = 'kenedo_system_messages';

	/**
	 * The queued messages, taken out of the queue: whoever calls this shows them.
	 *
	 * @return array[] each: text, type (message, notice, warning, error)
	 */
	public function takeSystemMessages() {

		$queue = KSession::get(self::SYSTEM_MESSAGES_KEY, array());

		if (!empty($queue)) {
			KSession::delete(self::SYSTEM_MESSAGES_KEY);
		}

		return is_array($queue) ? $queue : array();
	}

	/**
	 * The queued messages as storefront markup (and taken out of the queue), '' when there are none. A
	 * page renders them once, above the first ConfigBox view it shows.
	 *
	 * @return string
	 */
	public function renderSystemMessages() {

		$messages = $this->takeSystemMessages();

		if (!$messages) {
			return '';
		}

		$classes = array('message' => 'success', 'notice' => 'info', 'warning' => 'warning', 'error' => 'danger');

		$html = '<div class="kenedo-system-messages cb-content">';

		foreach ($messages as $message) {
			$role = ($message['type'] === 'error' || $message['type'] === 'warning') ? 'alert' : 'status';
			$html .= '<div class="alert alert-'.$classes[$message['type']].' kenedo-system-message kenedo-system-message-'.$message['type'].'" role="'.$role.'">'.hsc($message['text']).'</div>';
		}

		return $html.'</div>';
	}

	public function getVersionShort() {
		return get_bloginfo('version');
	}

	public function getDebug() {
		return WP_DEBUG;
	}

	/** @deprecated since 3.8.97 - getSiteTimezoneName() */
	public function getConfigOffset() {
		return $this->getSiteTimezoneName();
	}

	/** Settings > Permalinks: any structure but "Plain" (an empty permalink_structure). */
	public function isUrlRewritingOn() {
		return ((string) get_option('permalink_structure') !== '');
	}

	/**
	 * Settings, General, Timezone. A city there is `timezone_string`; a bare "UTC+2" leaves it empty and
	 * sets `gmt_offset` (hours, fractions possible) - that becomes Etc/GMT-2 for whole hours (the Etc sign is
	 * inverted by POSIX convention), else UTC (a fixed fractional offset has no IANA name).
	 */
	public function getSiteTimezoneName() {

		$string = (string) get_option('timezone_string');
		if ($string !== '' && in_array($string, DateTimeZone::listIdentifiers(), true)) {
			return $string;
		}

		$offset = (float) get_option('gmt_offset', 0);
		if ($offset == 0 || $offset != round($offset)) {
			return 'UTC';
		}

		$name = 'Etc/GMT'.(($offset > 0) ? '-' : '+').abs((int) $offset);
		return in_array($name, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? $name : 'UTC';
	}

	//TODO: Test
	public function getMailerFromName() {
		return get_bloginfo('name');
	}

	//TODO: Test
	public function getMailerFromEmail() {
		return get_bloginfo('admin_email');
	}

	/**
	 * The site's languages when something makes WordPress multilingual - WordPress itself has one. A
	 * language plugin (the add-on "CBX Languages") hands them over with the filter `configbox_site_languages`:
	 * a list of arrays, the site's default language first, each with
	 *   locale   WordPress's locale (de_DE, fi) - what get_locale() answers while that language is shown
	 *   tag      the language tag ConfigBox keeps its texts under (de-DE, fi-FI)
	 *   label    the language's name
	 *   urlCode  how the language appears in an address (de)
	 * An address in a language other than the current one comes from the filter `configbox_home_url`
	 * (see getHomeUrlInLanguage()).
	 *
	 * @return array[] [] on a site with one language
	 */
	protected function getSiteLanguages() {

		$languages = array();

		foreach ((array) apply_filters('configbox_site_languages', array()) as $language) {
			if (!empty($language['locale']) && !empty($language['tag'])) {
				$languages[] = $language + array('label' => $language['tag'], 'urlCode' => $language['tag']);
			}
		}

		return $languages;
	}

	/**
	 * @see InterfaceKenedoPlatform::getLanguages()
	 */
	public function getLanguages() {

		$languages = array();

		foreach ($this->getSiteLanguages() as $siteLanguage) {
			$language = new stdClass();
			$language->tag = $siteLanguage['tag'];
			$language->label = $siteLanguage['label'];
			$language->urlCode = $siteLanguage['urlCode'];
			$languages[$language->tag] = $language;
		}

		if ($languages) {
			return $languages;
		}

		$locale = str_replace('_', '-', get_locale());

		$language = new stdClass();
		$language->tag = substr($locale, 0, 5);
		$language->label = $locale;
		$languages[$language->tag] = $language;

		return $languages;

	}

	public function getLanguageTag() {

		$locale = get_locale();

		foreach ($this->getSiteLanguages() as $siteLanguage) {
			if ($siteLanguage['locale'] === $locale) {
				return $siteLanguage['tag'];
			}
		}

		$tag = substr($locale, 0, 5);
		return str_replace('_', '-', $tag);

	}

	public function getLanguageUrlCode($languageTag = NULL) {

		$languages = $this->getLanguages();
		$languageTag = $languageTag ?: $this->getLanguageTag();

		return !empty($languages[$languageTag]->urlCode) ? $languages[$languageTag]->urlCode : $this->getLanguageTag();

	}

	/**
	 * The address of the website in a language, without a slash at the end. One address for all languages
	 * unless a language plugin filters it (https://example.com/de).
	 *
	 * @param string $languageTag
	 * @return string
	 */
	protected function getHomeUrlInLanguage($languageTag) {
		return rtrim((string) apply_filters('configbox_home_url', get_home_url(), $languageTag), '/');
	}

	public function getDocumentType() {
		return KRequest::getKeyword('format','html');
	}

	public function addStylesheet($path, $type = 'text/css', $media = 'all') {

		if (in_array($path, $this->stylesheetUrls) == false) {

			$this->stylesheetUrls[] = $path;
			wp_enqueue_style( uniqid(), $path, array(), null );

		}

	}

	public function addStyleDeclaration($css) {

		$this->inlineStyles[] = $css;
		wp_add_inline_style(uniqid(), $css);

	}

	public function addScript($path, $type = "text/javascript", $defer = false, $async = false) {

		$this->scriptAssets[$path] = array(
			'url' => $path,
			'type' => $type,
			'defer' => $defer,
			'async' => $async,
		);

		wp_enqueue_script(uniqid(), $path, array(), NULL);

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

	public function renderScriptAssets() {
		foreach ($this->scriptAssets as $asset) { ?>
			<script type="<?php echo hsc($asset['type']);?>" async="<?php echo ($asset['async']) ? 'true':'false';?>" defer="<?php echo ($asset['defer']) ? 'true':'false';?>"></script>
		<?php }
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

	public function isAdminArea() {
		return is_admin();
	}

	public function isSiteArea() {
		return (is_admin() == false);
	}

		public function getAdminColorScheme() {
		// The WordPress backend is light-only and gives no light/dark signal. Its admin colour schemes
		// (Default/Modern, Fresh, Light, Blue, Midnight, Sunrise, Ectoplasm, Ocean, Coffee) only restyle
		// the admin menu, toolbar and accents — the content area ConfigBox renders into stays light in
		// every one of them, and core admin CSS carries no prefers-color-scheme handling at all (checked
		// against WordPress 7.0). Reporting 'auto' would let prefers-color-scheme darken ConfigBox alone,
		// leaving a dark CB panel inside that permanently light chrome. Pin light so the two always
		// match; KenedoView stamps data-bs-theme="light", which also suppresses the OS fallback in
		// admin-theme.css. If WordPress ever ships an admin dark mode, read its signal here.
		return 'light';
	}

	public function getHostStyleSheetUrls() {

		// wp-admin is a single theme (the admin colour schemes only re-tint menu and accents),
		// so no theme-specific file is probed on the admin side. The site file counters block
		// themes bleeding into ConfigBox views (formerly the adapter plugin's adapter.css).
		$baseNames = array($this->isAdminArea() ? 'wordpress-admin' : 'wordpress-site');

		// The native skin - the wp-admin look, kept apart from the fixes in wordpress-admin.css.
		if ($this->isAdminArea()) {
			$baseNames[] = 'wordpress-admin-native';
			// The CBX menu in wp-admin's own menu (ConfigboxViewAdmin::isMenuInHostSidebar()). Its rules
			// apply only once the menu has moved, so loading the file unconditionally is harmless.
			$baseNames[] = 'wordpress-admin-sidebar';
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
		throw new Exception($errorMessage, intval($errorCode));
	}

    public function renderHtmlEditor($dataFieldKey, $content, $width, $height, $cols, $rows) {
        $style = 'width:'.$width.'; height:'.$height;
        return '<textarea name="'.hsc($dataFieldKey).'" class="kenedo-html-editor not-initialized" style="'.$style.'" rows="'.intval($rows).'" cols="'.intval($cols).'">'.hsc($content).'</textarea>';
    }

	public function sendEmail($from, $fromName, $recipient, $subject, $body, $isHtml = false, $cc = NULL, $bcc = NULL, $attachmentPath = NULL) {

		$headers = array(
			'From: "'.$fromName.'" <'.$from.'>',
			'Reply-To: "'.$fromName.'" <'.$from.'>',
		);

		if ($isHtml) {
			$headers[] = 'Content-Type: text/html';
		}

		if ($cc) {
			$headers[] = 'Cc: '.$cc;
		}

		if ($bcc) {
			$headers[] = 'Bcc: '.$bcc;
		}

		// wp_mail() takes an array or a newline-separated string of attachments; NULL raises a deprecation
		// in WordPress itself (str_replace() on NULL) - printed into pages and JSON where WP_DEBUG is on.
		$attachments = ($attachmentPath === NULL) ? array() : $attachmentPath;

		$response = wp_mail($recipient, $subject, $body, $headers, $attachments);

		return $response;

	}

	public function getGeneratorTag() {
		return '';
	}

	public function setGeneratorTag($string) {
		$this->setMetaTag('generator', $string);
	}

	/**
	 * CLI-safe by construction, unlike the Joomla platform's version (which needed a fix): under
	 * WP-CLI, get_site_url() reads the DB-backed `siteurl` option and never derives anything from
	 * the request or the script path, so CLI-rendered output (run-task, api-export) carries this
	 * site's real URLs with no --live-site equivalent. Keep it that way — never glue script paths
	 * or $_SERVER request data onto the host here.
	 */
	public function getUrlBase() {
		return get_site_url();
	}

	public function getUrlBaseAssets() {
		return get_site_url();
	}

	public function getDocumentBase() {
		return $this->getUrlBase();
	}

	public function setDocumentBase($string) {
		return true;
	}

	public function setDocumentMimeType($mime) {
		header('Content-Type: '.$mime);
	}

	public function getDocumentTitle() {
		return wp_title(NULL, false);
	}

	//TODO: Implement
	public function setDocumentTitle($string) {

	}

	//TODO: Implement
	public function setMetaTag($tag,$content) {

	}

	public function isLoggedIn() {
		return is_user_logged_in();
	}

	public function getUserId() {
		$user = wp_get_current_user();
		return $user->ID;
	}

	/**
	 * @param int|null $userId Platform user ID (empty to use current user's)
	 * @return string|null
	 */
	public function getUserName($userId = NULL) {

		if ($userId === NULL) {
			$user = wp_get_current_user();
		}
		else {
			$user = get_user_by('id', $userId);
		}

		if (!$user) {
			return NULL;
		}

		return $user->user_login;

	}

	/**
	 * @param int|null $userId Platform user ID (empty to use current user's)
	 * @return string|null
	 */
	public function getUserFullName($userId = NULL) {

		if ($userId === NULL) {
			$user = wp_get_current_user();
		}
		else {
			$user = get_user_by('id', $userId);
		}

		if (!$user) {
			return NULL;
		}

		return $user->display_name;

	}

	/**
	 * @param int|null $userId Platform user ID (empty to use current user's)
	 * @return string|null
	 */
	public function getUserPasswordEncoded($userId = NULL) {

		if ($userId === NULL) {
			$user = wp_get_current_user();
		}
		else {
			$user = get_user_by('id', $userId);
		}

		if (!$user) {
			return NULL;
		}

		return $user->user_pass;

	}

	/**
	 * The user of a login name - or of an e-mail address, as WordPress's own sign-in accepts either. The
	 * component asks with the address where a host signs in with it (an invitation looking for an
	 * existing account, ConfigboxInvitationHelper::findAccount()). Accounts ConfigBox makes have the
	 * address as their login (createPlatformUser(), registerUser()), but older ones and accounts made
	 * in wp-admin may have another name, so the address is tried second.
	 *
	 * @param string $username Platform username, or an e-mail address
	 * @return int|false
	 */
	public function getUserIdByUsername($username) {
		$wpUser = get_user_by('login', $username);
		if (!$wpUser && is_email($username)) {
			$wpUser = get_user_by('email', $username);
		}
		if (!$wpUser) {
			return false;
		}
		return $wpUser->ID;
	}

	/**
	 * @param null $userId
	 * @return string UTC is the fallback
	 */
	/**
	 * WordPress has no time zone per user - only the site's (Settings, General).
	 */
	/** The user meta the wp-admin profile's "Time zone" field (cbx-wordpress adapter) stores the zone in. */
	const USER_TIMEZONE_META = 'cbx_timezone';

	/**
	 * The zone set on the user's WordPress profile (Users > Profile, "Time zone" - WordPress itself has
	 * none per user); '' when they set none.
	 *
	 * @param int|null $userId
	 * @return string
	 */
	public function getUserOwnTimezoneName($userId = NULL) {

		$userId = ($userId === NULL) ? (int) get_current_user_id() : (int) $userId;

		if (!$userId) {
			return '';
		}

		$zone = (string) get_user_meta($userId, self::USER_TIMEZONE_META, true);

		return ($zone !== '' && in_array($zone, DateTimeZone::listIdentifiers(), true)) ? $zone : '';
	}

	public function getUserTimezoneName($userId = NULL) {
		return $this->getSiteTimezoneName();
	}

	/**
	 * @param object $data User information in specific structure
	 * @param int[] $groupIds Group IDs to set for the user
	 * @return false|stdClass
	 */
	public function registerUser($data, $groupIds = array()) {

		$user['email'] = $data->email;
		$user['name'] = $data->name;
		$user['username'] = $data->username;
		$user['password'] = $data->password;
		$user['password2'] = $data->password2;

		$userObject = new stdClass();

		$id = wp_create_user( $data->username, $data->password, $data->email);

		if ($id === false || is_wp_error($id)) {
			if (is_wp_error($id)) {
				$this->setError($id->get_error_message());
			}
			return false;
		}

		// The name on the WordPress user too: the wp_login handler makes the ConfigBox record from it
		// (ConfigboxUserHelper::onLoginUser() splits it at the last space, as here).
		$name = trim((string) $data->name);
		if ($name !== '') {
			$parts = explode(' ', $name);
			$last = (count($parts) > 1) ? array_pop($parts) : '';
			wp_update_user(array(
				'ID'           => $id,
				'first_name'   => implode(' ', $parts),
				'last_name'    => $last,
				'display_name' => $name,
			));
		}

		$wpUser = get_user_by('id', $id);

		$userObject->id 		= $id;
		$userObject->name 		= $data->name;
		$userObject->username 	= $data->username;
		$userObject->password 	= $wpUser->user_pass;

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

	public function isAuthorized($task,$userId = NULL, $minGroupId = NULL) {
		return current_user_can('edit_pages');
	}

	public function platformUserIsSuperUser($platformUserId) {
		return user_can((int) $platformUserId, 'manage_options');
	}

	public function changeUserPassword($userId, $passwordClear) {
		wp_set_password($passwordClear, $userId);
		return true;
	}

	public function passwordsMatch($passwordClear, $passwordEncrypted) {
		return wp_check_password( $passwordClear, $passwordEncrypted);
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

	public function getRootDirectory() {
		return rtrim(ABSPATH, DIRECTORY_SEPARATOR);
	}

	public function getAppParameters() {
		$params = new KStorage();
		return $params;
	}

	public function renderOutput(&$output) {

		$outputMode = $this->getOutputMode();

		if ($outputMode == 'view_only') {

            $level = ob_get_level();

            for ($i = 0; $i < $level; $i++) {
				ob_end_clean();
            }

            echo $output;

            exit();

		}
		elseif ($outputMode == 'in_html_doc') {
            require(__DIR__.'/tmpl/component.php');
            exit();
		}
		elseif ($this->isAdminArea()) {
            echo $output;
        }
        else {
            require(__DIR__.'/tmpl/index.php');
        }

	}

	public function getPasswordResetLink() {
		return wp_lostpassword_url();
	}

	public function getPlatformLoginLink() {
		return wp_login_url();
	}

	/**
	 * wp-login.php, set to bring the customer back to $returnUrl (its `redirect_to`, which WordPress
	 * checks with wp_validate_redirect()). Optional platform method, see ConfigboxLoginHelper::getLoginUrl().
	 *
	 * @param string $returnUrl Absolute URL of this site
	 * @return string
	 */
	public function getPlatformLoginLinkTo($returnUrl) {
		return wp_login_url((string) $returnUrl);
	}

	/**
	 * WordPress can always keep a customer signed in (the "Remember Me" auth cookie).
	 *
	 * @return bool
	 */
	public function supportsRememberedLogin() {
		return true;
	}

	/**
	 * wp-login.php?action=register - only while "Anyone can register" is on, since the page says
	 * "User registration is currently not allowed" otherwise.
	 *
	 * @return string
	 */
	public function getPlatformRegisterLink() {
		return get_option('users_can_register') ? wp_registration_url() : '';
	}

	public function hostOwnsCart() {
		return false;
	}

	/**
	 * @see InterfaceKenedoPlatform::hostOwnsCheckout()
	 * @return bool
	 */
	public function hostOwnsCheckout() {
		return false;
	}

	/**
	 * The WordPress login for a new account with this e-mail address: the address itself - the store's
	 * rule, every registration and every account made in wp-admin (the adapter's "Add New User" takes
	 * it from here) signs in with its address and nobody picks a user name. Only an address WordPress
	 * cannot take as a login (over its 60 characters, a character sanitize_user() drops, such as "+",
	 * or a login that exists already) falls back to the address's local part, made unique with a
	 * number.
	 *
	 * @param string $email
	 * @return string
	 */
	public function getLoginNameForEmail($email) {

		$email = trim((string) $email);

		if ($email !== '' && sanitize_user($email, true) === $email && strlen($email) <= 60 && !username_exists($email)) {
			return $email;
		}

		$base = sanitize_user((string) strstr($email, '@', true), true);
		if ($base === '') {
			$base = 'customer';
		}
		$username = $base;
		$number = 1;
		while (username_exists($username)) {
			$number++;
			$username = $base.$number;
		}

		return $username;
	}

	/**
	 * @see InterfaceKenedoPlatform::createPlatformUser()
	 *
	 * WordPress: a user with the site's default role (Settings > General > New User Default Role) and a
	 * random password nobody sees; WordPress's own new-user e-mail (wp_new_user_notification(), the
	 * "set your password" link) goes out in the person's locale, which is stored on the user. The login
	 * name is the e-mail address itself (getLoginNameForEmail()), as in every ConfigBox registration -
	 * the store's rule: customers sign in with their address, and no form asks for a separate user
	 * name. `groupIds` is not used - WordPress has roles, not customer groups.
	 * `storeId` has no meaning on a single site.
	 *
	 * @param array  $data
	 * @param string $context
	 * @return array
	 */
	public function createPlatformUser(array $data, $context) {

		$result = array('ok' => false, 'platformUserId' => 0, 'username' => '', 'passwordSetByHost' => false, 'code' => null, 'message' => '');

		try {

			$email = trim(isset($data['email']) ? (string) $data['email'] : '');

			if ($email === '' || !is_email($email)) {
				$result['code'] = 'email_invalid';
				$result['message'] = 'The e-mail address is not valid.';
				return $result;
			}

			$existingId = email_exists($email);

			if ($existingId) {
				$result['code'] = 'email_taken';
				$result['platformUserId'] = (int) $existingId;
				$result['message'] = 'There is already an account with this e-mail address.';
				return $result;
			}

			$username = $this->getLoginNameForEmail($email);

			$userData = array(
				'user_login' => $username,
				'user_email' => $email,
				'user_pass' => wp_generate_password(32, true, true),
				'first_name' => isset($data['firstname']) ? (string) $data['firstname'] : '',
				'last_name' => isset($data['lastname']) ? (string) $data['lastname'] : '',
				'role' => get_option('default_role'),
			);

			if (!empty($data['locale'])) {
				$userData['locale'] = str_replace('-', '_', (string) $data['locale']);
			}

			$userId = wp_insert_user($userData);

			if (is_wp_error($userId)) {
				$result['code'] = 'refused_by_host';
				$result['message'] = $userId->get_error_message();
				return $result;
			}

			// The set-password mail, to the new user only (not the site admin), in the user's locale -
			// unless the caller sends its own (an invitation does: $data['sendHostMail'] = false).
			$sendHostMail = !isset($data['sendHostMail']) || $data['sendHostMail'];
			if ($sendHostMail) {
				wp_new_user_notification($userId, null, 'user');
			}

			$result['ok'] = true;
			$result['platformUserId'] = (int) $userId;
			$result['username'] = $username;
			$result['passwordSetByHost'] = $sendHostMail;
			$result['message'] = $sendHostMail ? 'Account created; WordPress sent the set-password e-mail.' : 'Account created; no e-mail sent (the caller sends its own).';
			return $result;

		}
		catch (Throwable $e) {
			KLog::log('createPlatformUser ('.$context.') failed: '.$e->getMessage(), 'error');
			$result['code'] = 'refused_by_host';
			$result['message'] = 'The account could not be created.';
			return $result;
		}

	}

	public function getHostCartSubmitFields() {
		return array();
	}

	/** The store team's storefront pages: view => the word of its address (see getRoute()) */
	const STOREFRONT_PAGE_PATHS = array('approvals' => 'approvals', 'quotepricing' => 'quote-pricing');

	/** @var string[] view => path, as looked up in this request */
	protected static $storefrontPagePaths = array();

	/**
	 * @param string $view
	 * @return string The word of the page's address, '' where it has none - or where the site has a page of
	 *                its own there: that one keeps its address, ConfigBox's page gets a query-string link.
	 */
	public static function getStorefrontPagePath($view) {

		if (!isset(self::STOREFRONT_PAGE_PATHS[$view])) {
			return '';
		}

		if (!isset(self::$storefrontPagePaths[$view])) {
			$path = self::STOREFRONT_PAGE_PATHS[$view];
			$page = get_page_by_path($path, OBJECT, array('page', 'post'));
			self::$storefrontPagePaths[$view] = ($page && $page->post_status === 'publish') ? '' : $path;
		}

		return self::$storefrontPagePaths[$view];
	}

	public function getRoute($url, $encode = true, $secure = null) {

		if (function_exists('getRouteOverride')) {
			return getRouteOverride($url, $encode, $secure);
		}

		$parsed = parse_url($url);
		$query = array();
		if (isset($parsed['query'])) {
			parse_str($parsed['query'], $query);
		}

		$view = (!empty($query['view'])) ? $query['view'] : null;
		$languageTag = (!empty($query['lang'])) ? $query['lang'] : $this->getLanguageTag();

		switch ($view) {

			case 'cart':
				$postId = ConfigboxWordpressHelper::getPostIdForLink('cb_internal', 'type', 'cart', $languageTag);
				$url = get_post_permalink($postId);
				return $url;

			case 'user':
				$postId = ConfigboxWordpressHelper::getPostIdForLink('cb_internal', 'type', 'user', $languageTag);
				$url = get_post_permalink($postId);
				// Needed for the layout param to get to the delivery edit address
				unset($query['view'], $query['option']);
				if (count($query)) {
					$url .= '?'.build_query($query);
				}
				return $url;

			case 'configuratorpage':
				$postId = ConfigboxWordpressHelper::getPostIdForLink('cb_page', 'cb_page_id', $query['page_id'], $languageTag);
				$url = get_post_permalink($postId);
				return $url;

			case 'productlist':
				$postId = ConfigboxWordpressHelper::getPostIdForLink('cb_product_list', 'cb_list_id', $query['list_id'], $languageTag);
				$url = get_post_permalink($postId);
				return $url;

			case 'product':
				$postId = ConfigboxWordpressHelper::getPostIdForLink('cb_product', 'cb_product_id', $query['prod_id'], $languageTag);
				$url = get_post_permalink($postId);
				return $url;

			// The sales partner area, the account request page and an invitation's page: <home>/partner-area/quotes/12/pdf in
			// the link language's words. The area's controller turns the parameters into the words
			// (getUrlSegments(), on ConfigboxCommerce2Partner::PATH_WORDS - the same as Joomla's router);
			// the adapter reads them back (configbox_partner_area_inject_params(), whose existence says
			// it can). A task link (a form target) stays a query-string link, as on Joomla.
			case 'commerce2partner':
			case 'commerce2partnerrequest':
			case 'invitation':
			case 'commerce2customer':
			case 'commerce2customerrequest':
				if (empty($query['task']) && function_exists('configbox_partner_area_inject_params')) {
					// An invitation's link is <home>/invitation/<token> (ConfigboxControllerInvitation); the
					// customer area and its request page are <home>/customer-area/... (ConfigboxControllerCommerce2customer).
					$controllerNames = array('invitation' => 'invitation', 'commerce2customer' => 'commerce2customer', 'commerce2customerrequest' => 'commerce2customer');
					$controllerName = isset($controllerNames[$query['view']]) ? $controllerNames[$query['view']] : 'commerce2partner';
					$controller = KenedoController::getController(KenedoController::getControllerClass('com_configbox', '', $controllerName));
					$rest = $query;
					$rest['lang'] = $languageTag;
					$segments = $controller->getUrlSegments($rest);
					unset($rest['option'], $rest['lang'], $rest['Itemid'], $rest['view'], $rest['page']);
					$url = $this->getHomeUrlInLanguage($languageTag).'/'.implode('/', array_map('rawurlencode', $segments));
					if (count($rest)) {
						$url .= '?'.build_query($rest);
					}
					return $url;
				}
				break;

			// The store team's pages: <home>/approvals and <home>/quote-pricing, a quote's prices at
			// <home>/quote-pricing/12. On Joomla their menu items give them an address; here the adapter reads
			// these back (configbox_storefront_pages_inject_params(), whose existence says it can). What else
			// the link carries (kind, cb_back) stays in the query string.
			case 'approvals':
			case 'quotepricing':
				$path = self::getStorefrontPagePath($view);
				if (empty($query['task']) && $path !== '' && function_exists('configbox_storefront_pages_inject_params')) {
					$url = rtrim(get_home_url(), '/').'/'.$path;
					$rest = $query;
					unset($rest['option'], $rest['lang'], $rest['Itemid'], $rest['view'], $rest['page']);
					if ($view === 'quotepricing' && isset($rest['layout']) && $rest['layout'] === 'quote' && !empty($rest['id'])) {
						$url .= '/'.(int) $rest['id'];
						unset($rest['layout'], $rest['id']);
					}
					if (count($rest)) {
						$url .= '?'.http_build_query($rest);
					}
					return $url;
				}
				break;

		}

		// At this point it is clear that we have no SEF-URL to make. It can be just AJAX links in backend or frontend

		// Transform CB's 'view' or 'controller' query param to WP's 'page' param
		if (!empty($query['view'])) {
			$query['page'] = $query['view'];
		}
		elseif (!empty($query['controller'])) {
			$query['page'] = $query['controller'];
		}

		// Transform CB's 'task' param to WP's 'action' param
		if (!empty($query['task'])) {
			$action = '';
			if (!empty($query['controller'])) {
				$action = $query['controller'].'.';
			}
			$action .= $query['task'];
			$query['action'] = $action;
		}

		$queryString = http_build_query($query);

		if ($this->isAdminArea()) {
			// In the admin area, we need to use admin-ajax.php to render a view-only response
			if (strstr($url, 'output_mode=view_only') || strstr($url, 'format=raw') || strstr($url, 'format=json')) {
				$frontController = 'admin-ajax.php';
			}
			else {
				$frontController = 'admin.php';
			}

			$url = admin_url( $frontController.'?'.$queryString );
			return $url;
		}
		else {
			// page and action are wp-admin's routing. On the storefront initialize() derives them from
			// controller/view/task, so a link carries them only where the derived one would differ (a link
			// with both view and controller and a task: initialize() would take the view's name).
			$derivedPage = !empty($query['view']) ? $query['view'] : (!empty($query['controller']) ? $query['controller'] : '');
			if (isset($query['page']) && $query['page'] === $derivedPage) {
				unset($query['page']);
			}
			if (isset($query['action']) && $query['action'] === $derivedPage.'.'.(!empty($query['task']) ? $query['task'] : 'display')) {
				unset($query['action']);
			}
			$home = $this->getHomeUrlInLanguage($languageTag);
			$sep = strstr($home, '?') ? '&' : '?';
			// The site root with its slash: https://example.com/?option=... (not example.com?option=...)
			$url = (strstr($home, '?') ? $home : $home.'/').$sep.http_build_query($query);
			return $url;
		}
	}

	public function getEndpointUrl($controllerName, $taskName, $encode = false) {

		// Pretty endpoint /cbx-api/<controller>/<task>, same shape as Joomla's frontname route.
		// Only on the frontend (admin XHRs must keep going through admin-ajax.php for the admin
		// context), and only when the WP adapter is new enough to translate the path back into
		// request params - configbox_cb_api_inject_params() in the adapter's configbox.php is
		// that translator, so its existence IS the feature detection. An older adapter paired
		// with this submodule falls through to the classic query-string URL below.
		if ($this->isAdminArea() == false && function_exists('configbox_cb_api_inject_params')) {
			return rtrim(get_home_url(), '/').'/cbx-api/'.rawurlencode($controllerName).'/'.rawurlencode($taskName);
		}

		// WordPress has no frontname router. getRoute() already knows how to turn a
		// com_configbox internal URL into an AJAX endpoint (it maps controller -> page and
		// task -> action, and picks admin-ajax.php vs the frontend home URL). We hand it a
		// standard internal URL so controller and task end up in the resulting URL.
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

	public function platformUserEditFormIsReachable() {
		return false;
	}

	/**
	 * Whether the current user may manage the site's users, their roles included: WordPress asks for
	 * edit_users to change an account and for promote_users to change its role.
	 *
	 * @return bool
	 */
	public function userCanEditPlatformUsers() {
		return (current_user_can('edit_users') && current_user_can('promote_users'));
	}

	public function getPlatformUserEditUrl($platformUserId) {
		return '';
	}

	/**
	 * @return string The dashboard's list of the site's users
	 */
	public function getUserListUrl() {
		return function_exists('admin_url') ? (string) admin_url('users.php') : '';
	}

	public function getComponentDir($componentName) {
		return WP_PLUGIN_DIR.'/'.str_replace('com_', '', $componentName).'/app';
	}

	public function getDirAssets() {
		$path = $this->getComponentDir('com_configbox').'/assets';
		return $path;
	}

	public function getUrlAssets() {
		return $this->getWpPluginsUrl().'/configbox/app/assets';
	}

	public function getDirCustomization() {
		return WP_PLUGIN_DIR.'/configbox-customization';
	}

	public function getUrlCustomization() {
		$url = $this->getWpPluginsUrl().'/configbox-customization';
		return $url;
	}

	public function getDirCustomizationAssets() {
		return $this->getDirCustomization().'/assets';
	}

	public function getUrlCustomizationAssets() {
		$url = $this->getUrlCustomization().'/assets';
		return $url;
	}

	public function getDirCustomizationSettings() {
		return $this->getDirDataStore().'/private/settings';
	}

	public function getDirDataCustomer() {
		$uploadDir = $this->getWpUploadDirInfo();
		$path = $uploadDir['basedir'].'/cb-customer-data';
		return $path;
	}

	public function getUrlDataCustomer() {
		$uploadDir = $this->getWpUploadDirInfo();
		$path = $uploadDir['baseurl'].'/cb-customer-data';
		return $path;
	}

	public function getDirDataStore() {
		$uploadDir = $this->getWpUploadDirInfo();
		$path = $uploadDir['basedir'].'/cb-store-data';
		return $path;
	}

	public function getUrlDataStore() {
		$uploadDir = $this->getWpUploadDirInfo();
		$path = $uploadDir['baseurl'].'/cb-store-data';
		return $path;
	}

	public function getTemplateOverridePath($component, $viewName, $templateName) {
		$path = '';
		return $path;
	}

	public function getDirCache() {
		$uploadDir = $this->getWpUploadDirInfo();
		$path = $uploadDir['basedir'].'/cb-cache';
		return $path;
	}

	public function getTmpPath() {
		$uploadDir = $this->getWpUploadDirInfo();
		$path = $uploadDir['basedir'].'/cb-tmp';
		return $path;
	}

	public function getLogPath() {
		$uploadDir = $this->getWpUploadDirInfo();
		$path = $uploadDir['basedir'].'/cb-logs';
		return $path;
	}

	/**
	 * @var null|string[] Memoizes results of getWpUploadDirInfo
	 */
	protected $memoGetUploadDir = NULL;

	/**
	 * @return string[] Wordpress dir infos as in wp_upload_dir()
	 */
	protected function getWpUploadDirInfo() {
		if (empty($this->memoGetUploadDir)) {
			$this->memoGetUploadDir = wp_upload_dir(null, false);
		}
		return $this->memoGetUploadDir;
	}

	/**
	 * @var null|string[] Memoizes results of getWpUploadDirInfo
	 */
	protected $memoGetPluginsUrl = NULL;

	/**
	 * @return string URL to the WP plugins dir
	 */
	protected function getWpPluginsUrl() {
		if (empty($this->memoGetPluginsUrl)) {
			$this->memoGetPluginsUrl = plugins_url();
		}
		return $this->memoGetPluginsUrl;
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
		restore_error_handler();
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
		return $this->getComponentDir('com_configbox').'/data/customization';
	}

	/**
	 * @return string customization assets dir before CB 3.3.0
	 */
	public function getOldDirCustomizationAssets() {
		return $this->getComponentDir('com_configbox').'/data/customization/assets';
	}


	/**
	 * The host's installation secret (see the Joomla twin). WordPress: AUTH_KEY from wp-config.
	 *
	 * @return string
	 */
	public function getSecret() {
		return defined('AUTH_KEY') ? (string) AUTH_KEY : '';
	}


	/**
	 * Whether this is a dev or demo site, where the sample data may be seeded without --force
	 * (ConfigboxSampleDataHelper's guard; optional, found with method_exists()): WordPress's own
	 * environment type, local or development (WP_ENVIRONMENT_TYPE).
	 *
	 * @return bool
	 */
	public function sampleDataIsDemoSite() {
		return function_exists('wp_get_environment_type') && in_array(wp_get_environment_type(), array('local', 'development'), true);
	}

	/**
	 * The back office's absolute address of a component link, from anywhere (a mail sent on the
	 * storefront, the console, WP-Cron) - wp-admin's admin.php?page=<controller>. Optional, not on the
	 * interface: the mail helpers ask for it with method_exists() and link nowhere without it.
	 *
	 * @param string $link index.php?option=com_configbox&controller=...&...
	 * @return string An absolute wp-admin URL
	 */
	public function getBackOfficeUrl($link) {

		$query = array();
		parse_str((string) parse_url((string) $link, PHP_URL_QUERY), $query);
		unset($query['option']);

		$page = !empty($query['controller']) ? $query['controller'] : (!empty($query['view']) ? $query['view'] : 'admindashboard');
		$query = array_merge(array('page' => $page), $query);

		return admin_url('admin.php?'.build_query($query));
	}

	/**
	 * A storefront address built from anywhere - wp-admin, WP-CLI, WP-Cron - for the mails that carry
	 * one (an invitation's link). Optional, not on the interface: ConfigboxInvitationHelper asks for it
	 * with method_exists(). getRoute() builds the storefront's addresses from the site's home URL in any
	 * context, so this is getRoute() in the language asked for; an answer that points into wp-admin is
	 * refused (''), and the caller then builds the plain address.
	 *
	 * @param string $link        A storefront link before routing (index.php?option=com_configbox&view=...)
	 * @param string $languageTag The reader's language, '' for the site's
	 * @return string An absolute URL, or '' when no storefront address can be made
	 */
	public function getStorefrontRoute($link, $languageTag = '') {

		$link = (string) $link;

		if ((string) $languageTag !== '' && strpos($link, 'lang=') === false) {
			$link .= (strpos($link, '?') === false ? '?' : '&').'lang='.$languageTag;
		}

		$routed = (string) $this->getRoute($link, false);

		if ($routed === '' || strpos($routed, '/wp-admin/') !== false) {
			return '';
		}

		return $routed;
	}

	/**
	 * WordPress keeps one user table, so the back-office user is the signed-in user - when they may
	 * open ConfigBox's back office at all (isAuthorized(): edit_pages, the CBX menu's capability).
	 *
	 * @see InterfaceKenedoPlatform::getBackOfficeUserId()
	 * @see docs/technical/com_configbox_regional_manager_scope.md ("What a platform implements")
	 * @return int
	 */
	public function getBackOfficeUserId() {
		if (!function_exists('is_user_logged_in') || !is_user_logged_in() || !current_user_can('edit_pages')) {
			return 0;
		}
		return (int) get_current_user_id();
	}

	/**
	 * Everyone who may open ConfigBox's back office (edit_pages), sorted by name.
	 *
	 * @see InterfaceKenedoPlatform::getBackOfficeUsers()
	 * @return object[]
	 */
	public function getBackOfficeUsers() {

		$users = array();

		foreach (get_users(array('capability' => 'edit_pages', 'orderby' => 'display_name', 'order' => 'ASC')) as $wpUser) {
			$user = new stdClass();
			$user->id = (int) $wpUser->ID;
			$user->name = (string) $wpUser->display_name;
			$user->username = (string) $wpUser->user_login;
			$user->email = (string) $wpUser->user_email;
			$users[] = $user;
		}

		return $users;
	}

	/**
	 * full = manage_options (an administrator); regional_manager = the capability
	 * configbox_regional_manager (the adapter's role "CBX regional sales manager" carries it); anyone
	 * else who may open ConfigBox is standard.
	 *
	 * @see InterfaceKenedoPlatform::getBackOfficeAccessLevel()
	 * @param int $backOfficeUserId
	 * @return string
	 */
	public function getBackOfficeAccessLevel($backOfficeUserId) {

		$backOfficeUserId = (int) $backOfficeUserId;

		if ($backOfficeUserId && user_can($backOfficeUserId, 'manage_options')) {
			return 'full';
		}

		if ($backOfficeUserId && user_can($backOfficeUserId, 'configbox_regional_manager')) {
			return 'regional_manager';
		}

		return 'standard';
	}

	/**
	 * A capability is the WordPress capability configbox_<capability> on the roles that should have it
	 * (Users > roles, or a role plugin). manage_options (an administrator) has every one. Until any role
	 * carries a decision about it - before the migration that introduces it gave it out - everybody who
	 * may open ConfigBox has it, as before.
	 *
	 * @see InterfaceKenedoPlatform::canBackOfficeUser()
	 * @see docs/technical/com_configbox_backoffice_permissions.md ("What a platform implements")
	 * @param string   $capability
	 * @param int|null $backOfficeUserId
	 * @return bool
	 */
	public function canBackOfficeUser($capability, $backOfficeUserId = NULL) {

		$userId = ($backOfficeUserId === NULL) ? (int) get_current_user_id() : (int) $backOfficeUserId;

		if (!$userId || !user_can($userId, 'edit_pages')) {
			return false;
		}

		if (user_can($userId, 'manage_options')) {
			return true;
		}

		$wpCapability = 'configbox_'.$capability;

		if (!$this->isBackOfficeCapabilityDecided($wpCapability)) {
			return true;
		}

		return user_can($userId, $wpCapability);
	}

	/**
	 * Gives configbox_<capability> to every role that can open ConfigBox (edit_pages), except the
	 * roles of regional sales managers (configbox_regional_manager) - once: when any role already carries
	 * a decision about it, the site's administrator has decided and nothing changes.
	 *
	 * @see InterfaceKenedoPlatform::grantBackOfficeCapabilityToManagers()
	 * @param string $capability
	 * @return string[] The roles given it, by name
	 */
	public function grantBackOfficeCapabilityToManagers($capability) {

		$wpCapability = 'configbox_'.$capability;

		if ($this->isBackOfficeCapabilityDecided($wpCapability)) {
			return array();
		}

		$granted = array();

		foreach (wp_roles()->role_objects as $roleName => $role) {
			if (!$role->has_cap('edit_pages') || $role->has_cap('configbox_regional_manager')) {
				continue;
			}
			$role->add_cap($wpCapability, true);
			$granted[] = translate_user_role(wp_roles()->role_names[$roleName]);
		}

		return $granted;
	}

	/**
	 * @param string $wpCapability
	 * @return bool True when any role has the capability set, granted or denied
	 */
	protected function isBackOfficeCapabilityDecided($wpCapability) {
		foreach (wp_roles()->roles as $role) {
			if (isset($role['capabilities'][$wpCapability])) {
				return true;
			}
		}
		return false;
	}

	// ================================================================================================
	// Store setup (dashboard checklist). Groups are WordPress ROLES, named by their slug: customers and
	// partners a role with `read` (like Subscriber); managers the adapter's cbx_regional_manager (the
	// capability configbox_regional_manager, which getBackOfficeAccessLevel() reads); staff
	// cbx_back_office (edit_pages, configbox_settings denied - canBackOfficeUser()). An account gets a
	// role added, never one taken away. The storefront menu is the header's navigation: a block theme's
	// wp_navigation post (the core/loginout block is Sign in and Log out at once - it carries
	// WordPress's logout nonce), or a classic theme's menu at its primary location, one per language
	// with Polylang.
	// @see docs/technical/com_configbox_setup_checklist.md ("What a platform implements")
	// ================================================================================================

	/** The role slugs the checklist creates (managers: the adapter's own role of the same slug). */
	const SETUP_ROLE_SLUGS = array(
		'customers' => 'cbx_direct_customer',
		'partners' => 'cbx_sales_partner',
		'managers' => 'cbx_regional_manager',
		'staff' => 'cbx_back_office',
		'approvers' => 'cbx_approver',
		'store_approvers' => 'cbx_store_approver',
		'pricers' => 'cbx_quote_pricer',
	);

	/** CSS class on the menu entries the checklist adds - what tells them apart from the site's own. */
	const SETUP_MENU_CLASS = 'cbx-setup-menu';

	public function supportsPlatformGroupSetup() {
		return function_exists('wp_roles');
	}

	/**
	 * @param string   $role   customers | partners | managers | staff
	 * @param string[] $titles Names the group may have (this language, English, earlier names)
	 * @return string The role's slug, '' for none
	 */
	public function findPlatformGroupForRole($role, array $titles) {

		$roles = wp_roles();
		$slug = isset(self::SETUP_ROLE_SLUGS[$role]) ? self::SETUP_ROLE_SLUGS[$role] : '';

		if ($slug !== '' && $roles->is_role($slug)) {
			return $slug;
		}

		// A regional sales manager is whoever carries the capability, whatever the role is called.
		if ($role === 'managers') {
			foreach ($roles->role_objects as $name => $object) {
				if ($object->has_cap('configbox_regional_manager')) {
					return $name;
				}
			}
		}

		$wanted = array_map('mb_strtolower', array_map('trim', $titles));
		foreach ($roles->role_names as $name => $label) {
			if (in_array(mb_strtolower(trim(translate_user_role($label))), $wanted, true) || in_array(mb_strtolower(trim($label)), $wanted, true)) {
				return $name;
			}
		}

		return '';
	}

	/**
	 * @param string $role
	 * @param string $title
	 * @return string The new role's slug, '' when it could not be made
	 */
	public function createPlatformGroupForRole($role, $title) {

		if (!isset(self::SETUP_ROLE_SLUGS[$role])) {
			return '';
		}

		$slug = self::SETUP_ROLE_SLUGS[$role];

		if (wp_roles()->is_role($slug)) {
			return $slug;
		}

		switch ($role) {
			case 'managers':
				$capabilities = array('read' => true, 'edit_pages' => true, 'configbox_regional_manager' => true);
				break;
			case 'staff':
				$capabilities = array('read' => true, 'edit_pages' => true, 'configbox_settings' => false);
				break;
			case 'store_approvers':
				// Decides the store's approvals on the storefront page; no back office.
				$capabilities = array('read' => true, 'configbox_approvals' => true);
				break;
			case 'pricers':
				// Prices quotes on the storefront pages (manual pricing); no back office.
				$capabilities = array('read' => true, 'configbox_price_quotes' => true);
				break;
			default:
				$capabilities = array('read' => true);
		}

		return add_role($slug, (string) $title, $capabilities) ? $slug : '';
	}

	public function getPlatformGroupTitle($groupId) {
		$names = wp_roles()->role_names;
		return isset($names[(string) $groupId]) ? translate_user_role($names[(string) $groupId]) : '';
	}

	public function addUserToPlatformGroup($platformUserId, $groupId) {

		$user = get_user_by('id', (int) $platformUserId);

		if (!$user || !wp_roles()->is_role((string) $groupId)) {
			return false;
		}

		if (!in_array((string) $groupId, (array) $user->roles, true)) {
			$user->add_role((string) $groupId);
		}

		return true;
	}

	public function isUserInPlatformGroup($platformUserId, $groupId) {
		$user = get_user_by('id', (int) $platformUserId);
		return $user && in_array((string) $groupId, (array) $user->roles, true);
	}

	// ================================================================================================
	// Approvals (3.8.150): who may decide, and how to reach them. Optional platform methods -
	// ConfigboxApprovals and ConfigboxApprovalRecipients ask through method_exists. The permission is
	// the capability configbox_approvals; a role is a "group".
	// @see docs/technical/com_configbox_approvals.md ("WordPress")
	// ================================================================================================

	/**
	 * @param string          $capability
	 * @param int|string|null $platformUserId NULL for the current user
	 * @return bool Whether the account holds configbox_<capability> (an administrator holds every one)
	 */
	public function canPlatformUser($capability, $platformUserId = NULL) {

		$userId = ($platformUserId === NULL) ? (int) get_current_user_id() : (int) $platformUserId;

		if (!$userId) {
			return false;
		}

		if (user_can($userId, 'manage_options')) {
			return true;
		}

		$wpCapability = 'configbox_'.$capability;

		// Before any role carries a decision, those who may open ConfigBox have it - as canBackOfficeUser().
		if (!$this->isBackOfficeCapabilityDecided($wpCapability)) {
			return user_can($userId, 'edit_pages');
		}

		return user_can($userId, $wpCapability);
	}

	/**
	 * @param string $capability
	 * @return object[] The accounts that hold it: id, name, email
	 */
	public function getPlatformUsersWithCapability($capability) {

		$out = array();

		foreach (get_users(array('fields' => array('ID', 'display_name', 'user_email'))) as $user) {
			if ($this->canPlatformUser($capability, (int) $user->ID)) {
				$out[] = (object) array('id' => (int) $user->ID, 'name' => (string) $user->display_name, 'email' => (string) $user->user_email);
			}
		}

		return $out;
	}

	/**
	 * @param int|string $groupId A role's slug
	 * @return int[] The accounts with that role
	 */
	public function getPlatformGroupMemberIds($groupId) {
		return array_map('intval', get_users(array('role' => (string) $groupId, 'fields' => 'ID')));
	}

	/**
	 * @param int|string $platformUserId
	 * @return array|null id, name, email, username, language (the account's locale as a tag, '' for the site's)
	 */
	public function getPlatformUserContact($platformUserId) {

		$user = get_user_by('id', (int) $platformUserId);

		if (!$user) {
			return null;
		}

		$locale = (string) get_user_meta($user->ID, 'locale', true);

		return array(
			'id' => (int) $user->ID,
			'name' => (string) $user->display_name,
			'email' => (string) $user->user_email,
			'username' => (string) $user->user_login,
			'language' => ($locale !== '') ? str_replace('_', '-', substr($locale, 0, 5)) : '',
		);
	}

	/**
	 * When the account was made (WordPress does not keep the last sign-in).
	 *
	 * @param int|string $platformUserId
	 * @return array|null registered, lastVisit - UTC 'Y-m-d H:i:s', '' where the site does not know
	 */
	public function getPlatformUserDates($platformUserId) {

		$user = get_user_by('id', (int) $platformUserId);

		if (!$user) {
			return null;
		}

		$registered = (string) $user->user_registered;

		return array('registered' => (strpos($registered, '0000-00-00') === 0) ? '' : $registered, 'lastVisit' => '', 'lastVisitKnown' => false);
	}

	/**
	 * @param string $email
	 * @return int The account with that address, 0 for none
	 */
	public function getPlatformUserIdByEmail($email) {
		$user = get_user_by('email', trim((string) $email));
		return $user ? (int) $user->ID : 0;
	}

	/**
	 * The site's accounts whose name, login or e-mail address contains the term - for the pickers of
	 * Settings › Approvals and the setup assistant. An empty term gives the first ones by name.
	 *
	 * @param string $term
	 * @param int    $limit
	 * @return object[] id, name, email - by name
	 */
	public function searchPlatformUsers($term, $limit = 30) {

		$args = array('fields' => array('ID', 'display_name', 'user_email'), 'orderby' => 'display_name', 'order' => 'ASC', 'number' => max(1, (int) $limit));
		$term = trim((string) $term);

		if ($term !== '') {
			$args['search'] = '*'.$term.'*';
			$args['search_columns'] = array('user_login', 'user_email', 'user_nicename', 'display_name');
		}

		$out = array();

		foreach (get_users($args) as $user) {
			$out[] = (object) array('id' => (int) $user->ID, 'name' => (string) $user->display_name, 'email' => (string) $user->user_email);
		}

		return $out;
	}

	/**
	 * @param int|string $platformUserId
	 * @return bool Whether the account works in the back office (may edit pages, or administers the site)
	 */
	public function isPlatformBackOfficeUser($platformUserId) {
		$userId = (int) $platformUserId;
		return $userId && (user_can($userId, 'edit_pages') || user_can($userId, 'manage_options'));
	}

	/**
	 * @return int[] Every account of the site
	 */
	public function listPlatformUserIds() {
		return array_map('intval', get_users(array('fields' => 'ID')));
	}

	/**
	 * Gives configbox_<capability> once - while no role carries a decision about it - to the roles that
	 * can open ConfigBox, and in any case to the roles named that carry no decision yet.
	 *
	 * @param string   $capability
	 * @param string[] $groupIds Role slugs
	 * @return string[] The roles given it, by name
	 */
	public function seedCapability($capability, array $groupIds = array()) {

		$wpCapability = 'configbox_'.preg_replace('/[^a-z0-9_]/', '', strtolower((string) $capability));
		$granted = array();

		if (!$this->isBackOfficeCapabilityDecided($wpCapability)) {
			foreach (wp_roles()->role_objects as $roleName => $role) {
				if ($role->has_cap('edit_pages') && !$role->has_cap('manage_options')) {
					$role->add_cap($wpCapability, true);
					$granted[] = translate_user_role(wp_roles()->role_names[$roleName]);
				}
			}
		}

		foreach ($groupIds as $slug) {
			$role = get_role((string) $slug);
			if ($role && !isset($role->capabilities[$wpCapability])) {
				$role->add_cap($wpCapability, true);
				$granted[] = translate_user_role(wp_roles()->role_names[(string) $slug]);
			}
		}

		return array_values(array_unique($granted));
	}

	/**
	 * @param string $capability
	 * @return bool Whether any role holds configbox_<capability> (administrators left out)
	 */
	public function isCapabilityGrantedToAnyGroup($capability) {

		$wpCapability = 'configbox_'.$capability;

		foreach (wp_roles()->role_objects as $role) {
			if (!$role->has_cap('manage_options') && $role->has_cap($wpCapability)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The site's roles. A role that may manage options, manage users or write posts or pages reaches
	 * wp-admin beyond the profile page: back office. edit_pages is also what opens ConfigBox's own back
	 * office (cbx_back_office and cbx_regional_manager carry nothing else of the list).
	 *
	 * @see InterfaceKenedoPlatform::listPlatformGroups()
	 */
	public function listPlatformGroups() {

		if (!function_exists('wp_roles')) {
			return array();
		}

		$groups = array();

		foreach (wp_roles()->role_objects as $slug => $role) {
			$group = new stdClass();
			$group->id = (string) $slug;
			$group->title = $this->getPlatformGroupTitle($slug);
			$group->depth = 0;
			$group->backOffice = false;
			foreach (array('manage_options', 'edit_users', 'promote_users', 'create_users', 'edit_posts', 'edit_pages') as $capability) {
				if ($role->has_cap($capability)) {
					$group->backOffice = true;
					break;
				}
			}
			$groups[] = $group;
		}

		return $groups;
	}

	/**
	 * @see InterfaceKenedoPlatform::removeUserFromPlatformGroup()
	 */
	public function removeUserFromPlatformGroup($platformUserId, $groupId) {

		$user = get_user_by('id', (int) $platformUserId);

		if (!$user) {
			return false;
		}

		if (in_array((string) $groupId, (array) $user->roles, true)) {
			$user->remove_role((string) $groupId);
		}

		return true;
	}

	/**
	 * @see InterfaceKenedoPlatform::getPlatformGroupIdsOfUser()
	 */
	public function getPlatformGroupIdsOfUser($platformUserId) {
		$user = get_user_by('id', (int) $platformUserId);
		return $user ? array_values(array_map('strval', (array) $user->roles)) : array();
	}

	/**
	 * The languages the storefront has a navigation for: Polylang's (each with its own classic menu),
	 * else the site's one. [] when there is no navigation ConfigBox could add to.
	 *
	 * @return string[]
	 */
	public function getStorefrontMenuLanguages() {

		$tags = array();

		if (!wp_is_block_theme() && function_exists('pll_languages_list')) {
			foreach ((array) pll_languages_list(array('fields' => 'locale')) as $locale) {
				$tags[] = str_replace('_', '-', substr((string) $locale, 0, 5));
			}
		}

		if (!$tags) {
			$tags[] = $this->getLanguageTag();
		}

		$languages = array();
		foreach ($tags as $tag) {
			if ($this->getStorefrontNavigation($tag)) {
				$languages[] = $tag;
			}
		}

		return $languages;
	}

	public function storefrontMenuItemExists(array $page, $languageTag) {

		$navigation = $this->getStorefrontNavigation($languageTag);

		if (!$navigation) {
			return false;
		}

		$contents = $this->getStorefrontNavigationContents($navigation);

		// WordPress's loginout block is "Log in" to a guest and "Log out" to somebody signed in.
		if ($page['hostPage'] === 'logout' || $page['hostPage'] === 'login' || $page['key'] === 'sign_in') {
			if ($contents['loginout']) {
				return true;
			}
		}

		if ($page['hostPage'] === 'logout') {
			foreach ($contents['urls'] as $url) {
				if (strpos($url, 'action=logout') !== false) {
					return true;
				}
			}
			return false;
		}

		$targets = array($this->normaliseMenuUrl($this->getStorefrontMenuItemUrl($page, $languageTag)));

		// An entry made before the page had a readable address (approvals, quotepricing) still leads there.
		parse_str((string) parse_url((string) $page['link'], PHP_URL_QUERY), $query);
		if (isset($query['view']) && isset(self::STOREFRONT_PAGE_PATHS[$query['view']])) {
			$targets[] = $this->normaliseMenuUrl(home_url('/').'?'.http_build_query($query));
			$targets[] = $this->normaliseMenuUrl(home_url('/').'?'.http_build_query($query + array('lang' => $languageTag)));
		}

		foreach ($contents['urls'] as $url) {
			if (in_array($this->normaliseMenuUrl($url), $targets, true)) {
				return true;
			}
		}

		return false;
	}

	public function createStorefrontMenuItem(array $page, $languageTag, $title) {

		$navigation = $this->getStorefrontNavigation($languageTag);

		if (!$navigation) {
			return array('ok' => false, 'message' => 'The theme shows no navigation ConfigBox can add to.');
		}

		if ($this->storefrontMenuItemExists($page, $languageTag)) {
			return array('ok' => true, 'message' => '');
		}

		$isSession = ($page['hostPage'] === 'logout' || $page['key'] === 'sign_in');

		// Who sees it: WordPress's navigation has no access levels, so the entry carries its audience as
		// a class and the cbx-wordpress adapter hides it from everybody else (configbox_menu_audience_*).
		$classes = self::SETUP_MENU_CLASS.' '.self::getSetupMenuAudienceClass($page);

		if ($navigation['type'] === 'block') {

			if ($isSession) {
				$block = get_comment_delimited_block_content('core/loginout', array('className' => self::SETUP_MENU_CLASS), '');
			}
			else {
				$attributes = array(
					'label' => (string) $title,
					'url' => wp_make_link_relative($this->getStorefrontMenuItemUrl($page, $languageTag)),
					'kind' => 'custom',
					'isTopLevelLink' => true,
					'className' => $classes,
				);
				$block = get_comment_delimited_block_content('core/navigation-link', $attributes, '');
			}

			// wp_update_post() unslashes what it is given: the stored blocks' \u0026 and \" would lose
			// their backslashes without wp_slash().
			$post = get_post($navigation['id']);
			$content = rtrim($post->post_content);

			// Log in / Log out stays the last entry: a page goes before it.
			if (!$isSession && preg_match('/\n?<!-- wp:loginout\b(?:(?!-->).)*-->$/s', $content, $match)) {
				$content = substr($content, 0, -strlen($match[0]))."\n".$block."\n".ltrim($match[0]);
			}
			else {
				$content .= "\n".$block;
			}

			$updated = wp_update_post(wp_slash(array('ID' => $post->ID, 'post_content' => $content)), true);

			return is_wp_error($updated) ? array('ok' => false, 'message' => $updated->get_error_message()) : array('ok' => true, 'message' => '');
		}

		// A classic menu has no "only for guests / signed in": Log out is wp-login.php's own address
		// (WordPress asks before it signs out - a menu cannot carry the per-session nonce).
		$url = ($page['hostPage'] === 'logout') ? site_url('wp-login.php?action=logout', 'login') : $this->getStorefrontMenuItemUrl($page, $languageTag);

		$itemId = wp_update_nav_menu_item($navigation['id'], 0, array(
			'menu-item-title' => (string) $title,
			'menu-item-url' => $url,
			'menu-item-type' => 'custom',
			'menu-item-status' => 'publish',
			'menu-item-classes' => $classes,
		));

		return is_wp_error($itemId) ? array('ok' => false, 'message' => $itemId->get_error_message()) : array('ok' => true, 'message' => '');
	}

	/**
	 * Setup menu entries for some roles only: page key => the class the entry carries and the setup roles
	 * (ConfigboxSetupGroups::ROLES) that see it - Joomla's access levels Approvers and Quote pricing
	 * (ConfigboxSetupGroups::ensureAccessLevels()). Administrators see all of them.
	 */
	const SETUP_MENU_ROLE_AUDIENCES = array(
		'approvals' => array('class' => 'cbx-audience-approvers', 'roles' => array('approvers', 'store_approvers', 'staff', 'managers')),
		'quote_pricing' => array('class' => 'cbx-audience-pricers', 'roles' => array('pricers', 'staff', 'managers')),
	);

	/**
	 * The audience class of a storefront menu entry: the roles of SETUP_MENU_ROLE_AUDIENCES, signed-in
	 * visitors, guests, or everybody.
	 *
	 * @param array $page ConfigboxSetupMenu::getPages() entry
	 * @return string
	 */
	public static function getSetupMenuAudienceClass(array $page) {
		if (isset(self::SETUP_MENU_ROLE_AUDIENCES[$page['key']])) {
			return self::SETUP_MENU_ROLE_AUDIENCES[$page['key']]['class'];
		}
		if ($page['access'] === 'signed_in') {
			return 'cbx-audience-signed-in';
		}
		if ($page['access'] === 'guests') {
			return 'cbx-audience-guests';
		}
		return 'cbx-audience-all';
	}

	/**
	 * Whether a menu entry of that audience is shown to the current visitor. A class this version does
	 * not know (an entry a newer one made) is shown to administrators only.
	 *
	 * @param string $audienceClass getSetupMenuAudienceClass()
	 * @return bool
	 */
	public function showsSetupMenuAudience($audienceClass) {

		$userId = (int) get_current_user_id();

		switch ($audienceClass) {
			case 'cbx-audience-all':
				return true;
			case 'cbx-audience-guests':
				return ($userId === 0);
			case 'cbx-audience-signed-in':
				return ($userId !== 0);
		}

		if (!$userId) {
			return false;
		}

		if (user_can($userId, 'manage_options')) {
			return true;
		}

		foreach (self::SETUP_MENU_ROLE_AUDIENCES as $audience) {
			if ($audience['class'] !== $audienceClass) {
				continue;
			}
			foreach ($audience['roles'] as $role) {
				$groupId = ConfigboxSetupGroups::getStoredGroupId($role);
				if ($groupId && $this->isUserInPlatformGroup($userId, $groupId)) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The header's navigation: a block theme's wp_navigation post (the one the header template part
	 * refers to, else the newest published), or a classic theme's menu at its primary location (with
	 * Polylang, the location of that language).
	 *
	 * @param string $languageTag
	 * @return array|null type block|classic, id
	 */
	protected function getStorefrontNavigation($languageTag) {

		if (wp_is_block_theme()) {

			$id = 0;
			$header = function_exists('get_block_template') ? get_block_template(get_stylesheet().'//header', 'wp_template_part') : null;
			if ($header && preg_match('/wp:navigation\s+\{[^}]*"ref":(\d+)/', (string) $header->content, $match)) {
				$id = (int) $match[1];
			}

			if (!$id || get_post_status($id) !== 'publish') {
				$posts = get_posts(array('post_type' => 'wp_navigation', 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'date', 'order' => 'DESC'));
				$id = $posts ? (int) $posts[0]->ID : 0;
			}

			return $id ? array('type' => 'block', 'id' => $id) : null;
		}

		$locations = get_nav_menu_locations();
		$registered = array_keys(get_registered_nav_menus());
		$location = in_array('primary', $registered, true) ? 'primary' : (isset($registered[0]) ? $registered[0] : '');

		if ($location === '') {
			return null;
		}

		// Polylang keeps a language's menu at "<location>___<slug>" (the default language at the location itself).
		if (function_exists('pll_languages_list') && function_exists('pll_default_language')) {
			foreach ((array) pll_languages_list(array('fields' => '')) as $language) {
				if (str_replace('_', '-', substr((string) $language->locale, 0, 5)) === $languageTag && $language->slug !== pll_default_language()) {
					$location .= '___'.$language->slug;
				}
			}
		}

		return !empty($locations[$location]) ? array('type' => 'classic', 'id' => (int) $locations[$location]) : null;
	}

	/**
	 * @param array $navigation
	 * @return array urls string[], loginout bool
	 */
	protected function getStorefrontNavigationContents(array $navigation) {

		$contents = array('urls' => array(), 'loginout' => false);

		if ($navigation['type'] === 'classic') {
			foreach ((array) wp_get_nav_menu_items($navigation['id']) as $item) {
				$contents['urls'][] = (string) $item->url;
			}
			return $contents;
		}

		$walk = function (array $blocks) use (&$walk, &$contents) {
			foreach ($blocks as $block) {
				if ($block['blockName'] === 'core/loginout') {
					$contents['loginout'] = true;
				}
				if (!empty($block['attrs']['url'])) {
					$contents['urls'][] = (string) $block['attrs']['url'];
				}
				if (!empty($block['innerBlocks'])) {
					$walk($block['innerBlocks']);
				}
			}
		};

		$walk(parse_blocks((string) get_post_field('post_content', $navigation['id'])));

		return $contents;
	}

	/**
	 * @param array  $page
	 * @param string $languageTag
	 * @return string
	 */
	protected function getStorefrontMenuItemUrl(array $page, $languageTag) {

		if ($page['hostPage'] === 'login') {
			return wp_login_url();
		}

		if ($page['hostPage'] === 'logout') {
			return site_url('wp-login.php?action=logout', 'login');
		}

		$link = (string) $page['link'];
		$link .= (strpos($link, 'lang=') === false && $languageTag !== '') ? '&lang='.$languageTag : '';

		$url = KLink::getRoute($link, false);

		// Asked from wp-admin (the dashboard's "Create the missing menu items"), a page without a readable
		// address (approvals, quotepricing) is routed to wp-admin/admin.php. The menu needs the address the
		// storefront gives it - the one getRoute() makes outside of wp-admin.
		if (strpos($url, admin_url()) === 0) {
			parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
			$url = home_url('/').'?'.http_build_query($query);
		}

		return $url;
	}

	/** Path and query, no trailing slash, for comparing a menu's link with a page's address. */
	protected function normaliseMenuUrl($url) {
		$url = html_entity_decode((string) $url);
		$parts = parse_url(wp_make_link_relative($url));
		$path = rtrim(isset($parts['path']) ? $parts['path'] : '', '/');
		return ($path === '' ? '/' : $path).(isset($parts['query']) ? '?'.$parts['query'] : '');
	}

	// ================================================================================================
	// Account security (second sign-in step, passkeys) - ConfigBox's own factor store
	// @see InterfaceKenedoPlatform::getAccountSecuritySupport()
	// @see docs/technical/com_configbox_account_security.md ("ConfigBox's own factor store")
	//
	// WordPress core has no factor store, so the factors live in ConfigBox's own
	// (ConfigboxSignInFactorStore, table #__configbox_signin_factors) - for every WordPress user who
	// signs in on the storefront. The platform user id is the WordPress user ID. wp-login.php does NOT
	// know about them by itself: see "Wiring on WordPress" in the technical doc for the hooks the
	// plugin must add (authenticate filter, the second step on wp-login, the OAuth consent).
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
