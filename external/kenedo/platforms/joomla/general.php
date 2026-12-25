<?php
defined('CB_VALID_ENTRY') or die();

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\AbstractEvent;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserHelper;
use Joomla\CMS\Version;
use Joomla\Registry\Registry;

class KenedoPlatformJoomla implements InterfaceKenedoPlatform {

    protected $db;
    protected $languages = NULL;
    protected $cache;
    protected $errors;
    public $scriptDeclarations = array();
    public $styleSheetUrls = array();

    public function initialize() {

        // Joomla's direct execution safeguard
        if (!defined('_JEXEC')) {
            define('_JEXEC',1);
        }

        // Set the document base in frontend (since many templates neglect to do so)
        if ($this->isAdminArea() == false) {
            // Set the base URL
            $this->setDocumentBase( $this->getUrlBase().'/' );
        }

        // At some Joomla 3.0 builds SEF URLs with suffix .raw when you got format=raw in query string
        // but does set format=raw on parsing the SEF URL - working around it here
        if (!empty($_SERVER['REQUEST_URI']) && substr($_SERVER['REQUEST_URI'], -4) == '.raw') {
            KRequest::setVar('format', 'raw');
        }

        $this->defineLegacyConstants();
    }

    private function defineLegacyConstants() {

        define('CONFIGBOX_DIR_CACHE',						KenedoPlatform::p()->getDirCache().'/configbox');
        define('CONFIGBOX_DIR_SETTINGS',					KenedoPlatform::p()->getDirCustomizationSettings());
        define('CONFIGBOX_DIR_MODEL_PROPERTY_CUSTOMIZATION',KenedoPlatform::p()->getDirCustomization().'/model_property_customization');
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
         * Full path to the platform's root directory (not the web server's root)
         * @const  KPATH_ROOT
         */
        define('KPATH_ROOT', KenedoPlatform::p()->getRootDirectory());

        /**
         * Full path to CB's lib directory
         * @const KPATH_DIR_CB
         */
        define('KPATH_DIR_CB', KenedoPlatform::p()->getComponentDir('com_configbox') );


    }

    /**
     * @inheritDoc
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

        $connection->hostname   = $this->getJoomlaConfig('host');
        $connection->username   = $this->getJoomlaConfig('user');
        $connection->password   = $this->getJoomlaConfig('password');
        $connection->database   = $this->getJoomlaConfig('db');
        $connection->prefix     = $this->getJoomlaConfig('dbprefix');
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
            $this->db = new KenedoDatabaseJoomla();
        }

        return $this->db;
    }

    public function redirect($url, $httpCode = 303) {

        // Normalize the URL
        $url = str_replace('&amp;','&',$url);

        $this->getJApplication()->redirect($url, $httpCode);

    }

    /**
     * @inheritDoc
     */
    public function setResponseStatus($code) {
        // Joomla's sendHeaders() special-cases a header literally named "status" and turns it into the
        // HTTP status line (AbstractWebApplication::sendHeaders). Going through the application is the
        // only way that survives - a bare http_response_code() is overwritten when Joomla sends its own.
        $this->getJApplication()->setHeader('status', (int) $code, true);
    }

    /**
     * @inheritDoc
     */
    public function setResponseHeader($name, $value) {
        // Same route as the status, and for the same reason: Joomla emits its headers from the
        // application object, so anything set with a bare header() can be dropped on the way out.
        $this->getJApplication()->setHeader((string) $name, (string) $value, true);
    }

    /**
     * @inheritDoc
     */
    public function markResponsePrivate() {
        $app = $this->getJApplication();
        if (method_exists($app, 'allowCache')) {
            $app->allowCache(false);
        }
    }

    /**
     * @inheritDoc
     */
    public function endRequest($code = 0) {
        // Joomla's own terminator. It is exit($code) under the hood (Joomla\Application\
        // AbstractApplication::close()), but it is the documented seam core itself uses, and going
        // through the application means a subclass or a test harness can intercept it.
        $this->getJApplication()->close($code);
    }

    public function logout() {
        $this->getJApplication()->logout();
    }

    /**
     * @inheritDoc
     */
    public function getApplicationVersion() {
        $path = JPATH_ADMINISTRATOR.'/components/com_configbox/configbox.xml';
        $manifest = simplexml_load_file($path);
        $version = $manifest->version->__toString();
        return $version;
    }

    /**
     * @inheritDoc
     */
    public function authenticate($username, $passwordClear, $secretKey = '') {

        $platformUserId = (int) $this->getUserIdByUsername($username);

        // Not a login name: the e-mail address of a ConfigBox account
        if (!$platformUserId) {
            $userId = ConfigboxUserHelper::getUserIdByEmail($username);
            $user = $userId ? ConfigboxUserHelper::getUser($userId, NULL, false) : NULL;
            $platformUserId = ($user && $user->platform_user_id) ? (int) $user->platform_user_id : 0;
        }

        return $this->checkPassword($platformUserId, $username, $passwordClear, $secretKey);

    }

    /**
     * Checks the password of one account. Not part of InterfaceKenedoPlatform: callers ask method_exists()
     * first and use authenticate() on a host without it (ConfigboxUserHelper::authenticateUser()).
     *
     * @param int $platformUserId Joomla user ID
     * @param string $passwordClear
     * @param string $secretKey 2FA secret key (optional)
     * @return bool
     */
    public function authenticateAccount($platformUserId, $passwordClear, $secretKey = '') {
        $username = $this->readAccountForPasswordCheck($platformUserId)->username;
        return $this->checkPassword((int) $platformUserId, $username, $passwordClear, $secretKey);
    }

    /**
     * Checks the password of this account with Joomla's authentication plugins.
     *
     * @param int $platformUserId The account the password has to belong to, 0 if there is none
     * @param string $username The login name to ask Joomla for
     * @param string $passwordClear
     * @param string $secretKey
     * @return bool
     */
    protected function checkPassword($platformUserId, $username, $passwordClear, $secretKey = '') {

        $credentials = array(
                'username'=>$username,
                'password'=>$passwordClear,
                'secretkey'=>$secretKey,
        );

        $options = array();
        $response = \Joomla\CMS\Authentication\Authentication::getInstance()->authenticate($credentials, $options);

        $isRight = ($response->status === \Joomla\CMS\Authentication\Authentication::STATUS_SUCCESS);

        if ($isRight && (string) $response->type === 'Cookie') {
            $hash = (string) $this->readAccountForPasswordCheck($platformUserId)->password;
            $isRight = ($platformUserId > 0 && (string) $passwordClear !== '' && $hash !== '' && UserHelper::verifyPassword($passwordClear, $hash));
        }
        elseif ($isRight) {
            $isRight = ($platformUserId > 0 && (int) $this->getUserIdByUsername($response->username) === (int) $platformUserId);
        }

        if ($isRight) {
            return true;
        }

        // The plugins that listen hear about the account that was asked for
        $response->status = \Joomla\CMS\Authentication\Authentication::STATUS_FAILURE;
        $response->username = $username;

        $this->triggerEvent('onUserLoginFailure', [(array) $response, $options]);
        return false;

    }

    /**
     * Login name and password hash as stored now - Joomla's user objects stay in memory, and the password may
     * have been changed in this request.
     *
     * @param int $platformUserId
     * @return object username, password ('' when there is no such account)
     */
    protected function readAccountForPasswordCheck($platformUserId) {
        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery("SELECT `username`, `password` FROM `#__users` WHERE `id` = :id", array('id' => (int) $platformUserId));
        $account = $db->loadObject();
        return $account ?: (object) array('username' => '', 'password' => '');
    }

    /**
     * Signs the user in to Joomla (the password was checked before, with authenticate()).
     *
     * @param string $username Joomla login name
     * @param bool $remember Keep them signed in ("Remember me" - Joomla's cookie authentication
     *                       plugin; an optional parameter the interface does not declare)
     * @return bool
     */
    public function login($username, $remember = false) {

        PluginHelper::importPlugin('user');

        $platformUserId = $this->getUserIdByUsername($username);

        if (!$platformUserId) {
            KLog::log('Platform login for username "'.$username.'" requested, but that user does not exist.');
            $this->setError('Cannot login user. User with username "'.$username.'" was not found.');
            return false;
        }

        $fakeAuthResponse = array(
                'username' => $username,
                'language' => $this->getLanguageTag(),
                'fullname' => $this->getUserFullName($platformUserId),
        );

        $options = array(
                'action' => 'core.login.site',
        );

        $results = $this->getJApplication()->triggerEvent('onUserLogin', array($fakeAuthResponse, $options));

        if (!in_array(true, $results)) {
            return false;
        }

        // Signed in means signed in for JOOMLA. ConfigBox's own user plugin answers true whatever
        // Joomla's plugin decided, so a true in the results is not enough: an account Joomla refuses
        // (no group that may sign in to the site - "You can't access the private section of this
        // site") would count as a success here while Joomla has nobody signed in, and the next
        // request - which binds ConfigBox's session to Joomla's (syncWithPlatformUser()) - would
        // sign the customer out again without a word. Refused here, the sign-in form says so.
        $identity = $this->getJApplication()->getIdentity();
        if (!$identity || (int) $identity->id !== (int) $platformUserId) {
            KLog::log('Platform login for username "'.$username.'" was refused by Joomla (the account may sign in to no part of the site - check its user groups).', 'warning');
            $this->setError('Joomla did not sign in user "'.$username.'".');
            return false;
        }

        // What Joomla's own login does next (CMSApplication::login()): the after-login event. The
        // cookie authentication plugin sets its "Remember me" cookie there when asked to, and the
        // action log records the sign-in.
        try {
            PluginHelper::importPlugin('authentication');
            PluginHelper::importPlugin('actionlog');
            $afterLoginOptions = ['remember' => (bool) $remember, 'action' => 'core.login.site', 'user' => $identity, 'responseType' => 'Joomla'];
            if (class_exists('\Joomla\CMS\Event\User\AfterLoginEvent')) {
                $this->getJApplication()->getDispatcher()->dispatch('onUserAfterLogin', new \Joomla\CMS\Event\User\AfterLoginEvent('onUserAfterLogin', [
                    'options' => $afterLoginOptions,
                    'subject' => $fakeAuthResponse + ['status' => \Joomla\CMS\Authentication\Authentication::STATUS_SUCCESS, 'type' => 'Joomla'],
                ]));
            }
            else {
                // Joomla 4 has no event class for it; its own login() triggers the event with the options.
                $this->getJApplication()->triggerEvent('onUserAfterLogin', [$afterLoginOptions]);
            }
        }
        catch (\Throwable $e) {
            KLog::log('The after-login event failed after signing in "'.$username.'": '.$e->getMessage(), 'warning');
        }

        return true;

    }

    /**
     * The site's default template - where Joomla template overrides of Kenedo views live
     * (templates/<name>/html/com_configbox/...). Read from the database rather than the running
     * application on purpose: the admin area and the CLI have their own template, and the
     * override path must be the SITE's whichever side renders.
     *
     * Memoized for the request. KenedoView resolves its template paths on every render, so this
     * ran once per rendered view - 209 queries on a 50-question configurator page, a quarter of
     * all its SQL, for a value that cannot change mid-request.
     *
     * @return string Template name, '' when the site has no default style
     */
    public function getTemplateName() {
        static $memo = null;
        if ($memo === null) {
            $db = $this->getDb();
            $query = "SELECT `template` FROM `#__template_styles` WHERE `client_id` = 0 AND `home` = 1";
            $db->setQuery($query);
            $memo = (string) $db->loadResult();
        }
        return $memo;
    }

    public function sendSystemMessage($text, $type = NULL) {
        $this->getJApplication()->enqueueMessage($text, $type);
    }

    public function getVersionShort() {
        static $memo = null;
        if ($memo === null) {
            $version = new Version();
            $memo = $version::MAJOR_VERSION.'.'.$version::MINOR_VERSION;
        }
        return $memo;
    }

    public function getDebug() {
        return $this->getJoomlaConfig('debug');
    }

    /** @deprecated since 3.8.97 - getSiteTimezoneName() */
    public function getConfigOffset() {
        return $this->getSiteTimezoneName();
    }

    /** Global Configuration, Server, Website Time Zone ($offset) */
    public function getSiteTimezoneName() {
        $name = (string) $this->getJoomlaConfig('offset');
        return in_array($name, DateTimeZone::listIdentifiers(), true) ? $name : 'UTC';
    }

    /** Global Configuration > SEO: "Search Engine Friendly URLs" and "Use URL Rewriting", both. */
    public function isUrlRewritingOn() {
        return ((int) $this->getJoomlaConfig('sef') === 1 && (int) $this->getJoomlaConfig('sef_rewrite') === 1);
    }

    /**
     * The website's name (Global Configuration > Site Name) - what the setup assistant proposes as the store's name
     * while Store information has none (InterfaceKenedoPlatform::getSiteName()).
     *
     * @return string
     */
    public function getSiteName() {
        return trim((string) $this->getJoomlaConfig('sitename'));
    }

    public function getMailerFromName() {
        return $this->getJoomlaConfig('fromname');
    }

    public function getMailerFromEmail() {
        return $this->getJoomlaConfig('mailfrom');
    }

    public function getTmpPath() {
        return $this->getJoomlaConfig('tmp_path');
    }

    public function getLogPath() {
        return $this->getJoomlaConfig('log_path');
    }

    public function getLanguageTag() {
        return $this->getJLanguage()->get('tag');
    }

    /**
     * @param string $key Joomla Config key
     *
     * @return string|null Value from $key in Joomla Config
     */
    protected function getJoomlaConfig($key) {
        return $this->getJConfig()->get($key);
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
        return $this->getJDocument()->getType();
    }

    public function addScript($path, $type = "text/javascript", $defer = false, $async = false) {
        if ($this->getDocumentType() == 'html') {

            $doc = $this->getJDocument();

            if (method_exists($doc, 'getWebAssetManager')) {
                $wa = $doc->getWebAssetManager();
                $assetName = 'cb-script-'.md5($path);
                $wa->registerAndUseScript($assetName, $path, [], ['defer' => $defer, 'async' => $async]);
            }
            else {
                /** @noinspection PhpDeprecationInspection */
                $doc->addScript($path, $type, $defer , $async);
            }

        }
    }

    public function addScriptDeclaration($js, $newTag = false, $toBody = false) {

        if ($this->getDocumentType() != 'html') {
            return;
        }

        if ($toBody) {
            $this->scriptDeclarations[] = $js;
            return;
        }

        if ($newTag) {
            $js = trim($js);
            if (substr($js,0,7) != '<script') {
                $tag = '<script type="text/javascript">';
                $tag.= "\n'use strict';\n";
                $tag.= $js;
                $tag.= '</script>';
                $js = $tag;
            }

            /** @noinspection PhpUndefinedMethodInspection */
            $this->getJDocument()->addCustomTag($js);
        }
        else {
            $this->getJDocument()->addScriptDeclaration($js,'text/javascript');
        }

    }


    public function addStylesheet($path, $type = 'text/css', $media = 'all') {
        if ($this->getDocumentType() == 'html') {

            // Once per URL per request. Every Kenedo view render adds its stylesheets, so a page of
            // 50 questions handed Joomla the same four URLs 840 times - each registration a
            // WebAssetRegistry event and a lookup, for a document that already had them.
            if (in_array($path, $this->styleSheetUrls)) {
                return;
            }
            $this->styleSheetUrls[] = $path;

            $doc = $this->getJDocument();
            $joomlaVersion = $this->getVersionShort();

            if (method_exists($doc, 'getWebAssetManager')) {
                /** @noinspection PhpUndefinedMethodInspection */
                $wa  = $this->getJDocument()->getWebAssetManager();
                $wa->registerAndUseStyle('cb-'.md5($path), $path);
            }
            elseif (version_compare($joomlaVersion, '3.7.0', '>=')) {
                /** @noinspection PhpDeprecationInspection */
                $doc->addStyleSheet($path, ['type'=>$type, 'media'=>$media]);
            }
            else {
                /** @noinspection PhpDeprecationInspection */
                $doc->addStyleSheet($path, $type, $media);
            }

            $this->keepCustomCssLast($path);

        }
    }

    /**
     * Moves the store's custom.css behind a stylesheet a later view added (see KenedoPlatform::getUrlsWithCustomCssLast()).
     * The asset manager orders by when an asset was enabled, so disabling and enabling it again puts it last.
     *
     * @param string $addedPath The stylesheet just added
     */
    protected function keepCustomCssLast($addedPath) {

        if (KenedoPlatform::isCustomCssUrl($addedPath)) {
            return;
        }

        $ordered = array_values(KenedoPlatform::getUrlsWithCustomCssLast($this->styleSheetUrls));

        if ($ordered === $this->styleSheetUrls) {
            return;
        }

        $this->styleSheetUrls = $ordered;
        $doc = $this->getJDocument();

        foreach ($ordered as $url) {

            if (!KenedoPlatform::isCustomCssUrl($url)) {
                continue;
            }

            if (method_exists($doc, 'getWebAssetManager')) {
                /** @noinspection PhpUndefinedMethodInspection */
                $doc->getWebAssetManager()->disableStyle('cb-'.md5($url))->useStyle('cb-'.md5($url));
            }
            elseif (isset($doc->_styleSheets[$url])) {
                $entry = $doc->_styleSheets[$url];
                unset($doc->_styleSheets[$url]);
                $doc->_styleSheets[$url] = $entry;
            }
        }
    }

    public function addStyleDeclaration($css) {
        if ($this->getDocumentType() == 'html') {
            $this->getJDocument()->addStyleDeclaration($css);
        }
    }

    public function isAdminArea() {

        $app = $this->getJApplication();

        if (method_exists($app, 'isClient')) {
            return $app->isClient('administrator');
        }
        else {
            /** @noinspection PhpDeprecationInspection */
            return $this->getJApplication()->isAdmin();
        }

    }

    public function isSiteArea() {

        $app = $this->getJApplication();

        if (method_exists($app, 'isClient')) {
            return $app->isClient('site');
        }
        else {
            /** @noinspection PhpDeprecationInspection */
            return $this->getJApplication()->isSite();
        }

    }

    /**
     * The scheme the Atum admin template renders in - mirrored from administrator/templates/atum/index.php
     * step for step, because ConfigBox has to land on the SAME answer Atum does or the page splits:
     *
     *   1. the template style's `colorScheme` parameter. When it is empty Atum skips its whole colour-mode
     *      block: no attribute on <html>, no cookies read, the page is light whatever the OS prefers. A
     *      site that configured Atum under Joomla 4 (before the parameter existed) and updated carries
     *      "0" here - the public-peace site did, and ConfigBox reported 'auto' for it, so its panels went
     *      dark from the OS preference inside a light Atum: white inputs and tables on dark surfaces.
     *   2. the user's cookie `userColorScheme` (the header switcher), light or dark.
     *   3. the user profile's `colorScheme` parameter, falling back to the template's; 'os' means Atum
     *      stamps `data-color-scheme-os` and follows the OS - 'auto' here.
     *
     * KenedoView stamps an explicit light/dark on the view wrapper (the admin CSS's :not([data-bs-theme=light])
     * guards then keep the OS fallback off), so this method's answer, not <html>, is what decides.
     *
     * @return string 'light' | 'dark' | 'auto'
     */
    public function getAdminColorScheme() {

        try {
            $app = $this->getJApplication();
            $input = $app->getInput();

            // 1. The template style. Atum: `$this->params->get('colorScheme', 'os')`, then `if ($colorScheme)`.
            $templateScheme = 'os';
            if (method_exists($app, 'getTemplate')) {
                $template = $app->getTemplate(true);
                if (is_object($template) && !empty($template->params) && method_exists($template->params, 'get')) {
                    $templateScheme = $template->params->get('colorScheme', 'os');
                }
            }
            if (empty($templateScheme)) {
                return 'light';
            }

            // 2. The user's switcher cookie.
            $userChoice = $input->cookie->get('userColorScheme', '');
            if (in_array($userChoice, array('light', 'dark'), true)) {
                return $userChoice;
            }

            // 3. The user profile's parameter, falling back to the template's.
            $scheme = $templateScheme;
            $identity = method_exists($app, 'getIdentity') ? $app->getIdentity() : null;
            if ($identity) {
                $scheme = $identity->getParam('colorScheme', $scheme);
            }

            return ($scheme === 'light' || $scheme === 'dark') ? $scheme : 'auto';
        }
        catch (Throwable $e) {
            return 'auto';
        }

    }

    public function getHostStyleSheetUrls() {

        $baseNames = array();

        if ($this->isAdminArea()) {

            // Fixes for any Joomla admin template first, then - if such a file exists - fixes for
            // the active admin template (e.g. hosts/joomla-admin-atum.css when Atum runs).
            $baseNames[] = 'joomla-admin';

            try {
                $template = $this->getJApplication()->getTemplate();
                if ($template) {
                    $baseNames[] = 'joomla-admin-'.strtolower($template);
                    // The native skin for that template - the look, kept apart from the fixes above.
                    $baseNames[] = 'joomla-admin-'.strtolower($template).'-native';
                }
            }
            catch (Throwable $e) {
                // No template info (CLI etc.) - the generic file alone is fine.
            }

        }

        return KenedoPlatform::buildHostStyleSheetUrls($baseNames);

    }

    public function autoload($className, $classPath) {

        return KenedoAutoload::registerClass($className, $classPath);

    }

    public function processContentModifiers($text) {

        $item = new stdClass();

        $item->text = $text;
        $item->introtext = $text;
        $item->fulltext = $text;

        $params = array();

        PluginHelper::importPlugin('content');
        $page = 0;
        $data = array('com_configbox.content', &$item, &$params, &$page);
        $this->triggerEvent('onContentPrepare', $data);

        return $item->text;

    }

    public function triggerEvent($eventName, $data) {
        // J4 and above
        $app = $this->getJApplication();
        if (method_exists($app, 'getDispatcher')) {
            if (is_array($data) && empty($data['subject'])) {
                $data['subject'] = new stdClass();
            }
            $event = AbstractEvent::create($eventName, $data);
            return $this->getJApplication()->getDispatcher()->dispatch($event->getName(), $event);
        }
        // J3
        else {
            return $this->getJApplication()->triggerEvent($eventName, $data);
        }
    }

    public function raiseError($errorCode, $errorMessage) {
        throw new Exception($errorMessage, intval($errorCode));
    }

    public function renderHtmlEditor($dataFieldKey, $content, $width, $height, $cols, $rows) {

        $style = 'width:'.$width.'; height:'.$height;

        return '<textarea name="'.hsc($dataFieldKey).'" class="kenedo-html-editor not-initialized" style="'.$style.'" rows="'.intval($rows).'" cols="'.intval($cols).'">'.hsc($content).'</textarea>';

    }

    public function sendEmail($from, $fromName, $recipient, $subject, $body, $isHtml = false, $cc = NULL, $bcc = NULL, $attachmentPath = NULL) {

        $mailer = $this->getJMailer();

        $reflect = new ReflectionObject($mailer);

        // At some point Joomla must have introduced that sendMail function. Seems more best-practice-like
        if ($reflect->hasMethod('sendMail')) {

            // Attached by hand with their type: Joomla's addAttachment() calls every file application/octet-stream,
            // so a mail client offers a PDF as an unknown download instead of showing it
            if ($attachmentPath !== NULL && $attachmentPath !== '' && $attachmentPath !== array()) {
                foreach ((array) $attachmentPath as $path) {
                    $type = (function_exists('mime_content_type') && is_file($path)) ? (string) mime_content_type($path) : '';
                    $mailer->addAttachment($path, basename($path), 'base64', ($type !== '') ? $type : 'application/octet-stream');
                }
                $attachmentPath = NULL;
            }

            $response = $mailer->sendMail($from, $fromName, $recipient, $subject, $body, $isHtml, $cc, $bcc, $attachmentPath, $from, $fromName);

            if ($response == false) {
                $args = func_get_args();
                if (is_string($args[4]) && mb_strlen($args[4]) > 200) {
                    $args[4] = mb_substr($args[4], 0, 200) . ' (shortened to 100 chars).';
                }
                KLog::log('Sending email failed. Error message from JMailer is "'.$mailer->ErrorInfo.'". Function arguments were '.var_export($args, true), 'error');
                return false;
            }
            elseif(is_a($response, 'Exception')) {
                /** @noinspection PhpUndefinedMethodInspection */
                KLog::log('Sending email failed. Error message from JMailer is "'.$response->getMessage().'". Function arguments were '.var_export(func_get_args(), true), 'error');
                return false;
            }
            else {
                return true;
            }

        }

        $mailer->setSender(array($from, $fromName));
        $mailer->addRecipient($recipient);
        $mailer->setSubject($subject);
        $mailer->setBody($body);
        $mailer->setFrom($from, $fromName);
        $mailer->addReplyTo($from, $fromName);
        $mailer->isHtml( $isHtml );

        $mailer->addCc($cc);
        $mailer->addBcc($bcc);

        $reflect = new ReflectionObject($mailer);

        if ($reflect->hasProperty('Sender') && $reflect->getProperty('Sender')->isPublic() ) {
            $mailer->Sender = $from;
        }

        if (!empty($attachmentPath)) {
            if (is_string($attachmentPath)) {
                $mailer->addAttachment($attachmentPath);
            }
            elseif (is_array($attachmentPath)) {
                foreach ($attachmentPath as $attachmentItem) {
                    $mailer->addAttachment($attachmentItem);
                }
            }
        }

        $response = $mailer->Send();

        return $response;

    }

    public function getGeneratorTag() {
        return $this->getJDocument()->getGenerator();
    }

    public function setGeneratorTag($string) {
        // A tag of its own: Joomla sets its generator after the component has started, and it stays as it is
        $document = $this->getJDocument();
        if ($document instanceof \Joomla\CMS\Document\HtmlDocument) {
            $document->addCustomTag('<meta name="generator" content="'.hsc($string).'">');
        }
    }

    public function getUrlBase() {

        // Under CLI there is no request to derive a base from, and Uri::base() reaches for the
        // SCRIPT's path instead - PHP_SELF is whatever was typed into the shell, so with
        // --live-site set the result came out as host and script path glued together
        // (https://example.comcli/joomla.php). What IS dependable in CLI is what
        // ConsoleApplication::populateHttpHost() writes into $_SERVER from --live-site or the
        // live_site config: scheme, host(:port), and the live site's own path prefix in
        // REQUEST_URI. Read those and nothing else. No --live-site and no live_site config means
        // Joomla's 'joomla.invalid' placeholder host - wrong for an export, but visibly wrong,
        // and the export command warns about it.
        if (substr(PHP_SAPI, 0, 3) == 'cli') {

            if (empty($_SERVER['HTTP_HOST'])) {
                return '';
            }

            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off') ? 'https' : 'http';
            $prefix = (!empty($_SERVER['REQUEST_URI'])) ? '/'.trim($_SERVER['REQUEST_URI'], '/') : '';

            return rtrim($scheme.'://'.$_SERVER['HTTP_HOST'].$prefix, '/');
        }

        if (!empty($_SERVER['HTTP_HOST'])) {
            $base = Uri::base();
        }
        else {
            $base = '';
        }

        if ($this->isAdminArea()) {
            $base = rtrim($base, '/');
            $ex = explode('/', $base);
            if (array_pop($ex) == 'administrator') {
                $base = implode('/',$ex);
            }
        }

        $base = rtrim($base, '/');
        $base = rtrim($base, '.');

        return $base;

    }

    public function getUrlBaseAssets() {
        return $this->getUrlBase();
    }

    public function getDocumentBase() {
        return $this->getJDocument()->getBase();
    }
    public function setDocumentBase($string) {
        return $this->getJDocument()->setBase($string);
    }

    public function setDocumentMimeType($mime) {
        return $this->getJDocument()->setMimeEncoding($mime);
    }

    public function getDocumentTitle() {
        return $this->getJDocument()->getTitle();
    }

    public function setDocumentTitle($string) {
        return $this->getJDocument()->setTitle($string);
    }

    public function addToHostBreadcrumb($title, $url = '') {

        $pathway = Factory::getApplication()->getPathway();
        $names = $pathway->getPathwayNames();

        // A menu item for the page itself has put it in the trail already.
        if (end($names) !== $title) {
            $pathway->addItem($title, $url);
        }

        return true;

    }

    /** @inheritDoc */
    public function hasProductListPage($listId) {
        return (bool) KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=productlist&list_id='.(int) $listId);
    }

    /** @inheritDoc */
    public function isAddressWordTaken($word, $languageTag, $recordType, $recordId) {
        return false;
    }

    /** @inheritDoc */
    public function setCanonicalUrl($url) {

        // A part of the page that a script fetches has no head
        if ($this->getJDocument()->getType() !== 'html') {
            return;
        }

        // A domain in the plugin System - SEF: that plugin looks for the document's canonical link and puts the domain in
        if (PluginHelper::isEnabled('system', 'sef')) {
            $params = json_decode((string) PluginHelper::getPlugin('system', 'sef')->params, true);
            if (!empty($params['domain'])) {
                $this->getJDocument()->addHeadLink($url, 'canonical');
                return;
            }
        }

        // Not addHeadLink(): the document keeps one link per address, and the language filter's
        // hreflang link for the same address would replace it
        $this->getJDocument()->addCustomTag('<link href="'.hsc($url).'" rel="canonical">');

    }

    public function setMetaTag($tag,$content) {
        $this->getJDocument()->setMetaData($tag, $content);
    }

    public function isLoggedIn() {
        return ($this->getJUser()->get('id') != 0);
    }

    public function getUserId() {
        return $this->getJUser()->get('id');
    }

    /** @var int The account this request works as, 0 for whoever is signed in - see actAsUser() */
    protected $actingUserId = 0;

    /**
     * Lets the rest of this request work as an account that is not signed in here. Nothing reaches the session: the
     * next request is the visitor's again. Optional for a platform; the caller has checked that the request may do it
     * (ConfigboxBuilderSession::actAsAdministrator()).
     *
     * @param int $userId 0 for whoever is signed in
     */
    public function actAsUser($userId) {
        $this->actingUserId = (int) $userId;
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

    public function getUserName($userId = NULL) {
        return $this->getJUser($userId)->get('username');
    }

    public function getUserFullName($userId = NULL) {
        return $this->getJUser($userId)->get('name');
    }

    /**
     * When the user last signed in (UTC, Y-m-d H:i:s), '' when never. Not part of InterfaceKenedoPlatform:
     * callers ask method_exists() first and show a dash on a host that does not keep it
     * (ConfigboxCommerce2PartnerTeam::getColleagues()).
     *
     * @param int $userId
     * @return string
     */
    public function getUserLastSignIn($userId) {
        $value = (string) $this->getJUser((int) $userId)->get('lastvisitDate');
        return ($value === '' || strpos($value, '0000') === 0) ? '' : $value;
    }

    public function getUserPasswordEncoded($userId = NULL) {
        return $this->getJUser($userId)->get('password');
    }

    public function getUserIdByUsername($username) {
        return UserHelper::getUserId($username);
    }

    public function getUserTimezoneName($userId = NULL) {
        $user = $this->getJUser($userId);
        $own = $this->getUserOwnTimezoneName($userId);
        return ($own !== '' && in_array($own, DateTimeZone::listIdentifiers(), true)) ? $own : $this->getSiteTimezoneName();
    }

    public function getUserOwnTimezoneName($userId = NULL) {
        // Joomla stores "Use Default" as an empty string in the user's params.
        $user = $this->getJUser($userId);
        if (!$user || !$user->id) {
            return '';
        }
        return (string) $user->getParam('timezone', '');
    }

    public function registerUser($data, $groupIds = array()) {

        $user['email'] = $data->email;
        $user['name'] = $data->name;
        $user['username'] = $data->username;
        $user['password'] = $data->password;
        $user['password2'] = $data->password2;
        $user['groups'] = $groupIds;

        $this->unsetErrors();

        $juser = User::getInstance(0);
        if (!$juser->bind($user)) {
            /** @noinspection PhpDeprecationInspection */
            foreach ($juser->getErrors() as $error) {
                $this->setError($error);
            }
            return false;
        }

        // Suppress Joomla's account email dispatch
        if (method_exists('Joomla\CMS\Plugin\PluginHelper','getPlugin')) {
            $plugin = PluginHelper::getPlugin('user', 'joomla');
            if ($plugin) {
                $data = new KStorage($plugin->params);
                $data->set('mail_to_user', 0);
                $plugin->params = $data->toString('json');
            }
        }

        if (!$juser->save()) {
            /** @noinspection PhpDeprecationInspection */
            foreach ($juser->getErrors() as $error) {
                $this->setError($error);
            }
            return false;
        }

        $userObject = new stdClass();

        $userObject->id 		= $juser->get('id');
        $userObject->name 		= $juser->get('name');
        $userObject->username 	= $juser->get('username');
        $userObject->password 	= $juser->get('password');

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

    public function isAuthorized($task, $userId = NULL, $minGroupId = NULL) {

        $exp = explode('.',$task,2);
        $component = $exp[0];
        $task = $exp[1];

        return ($this->getJUser($userId)->authorise($task,$component) === true) ? true : false;

    }

    public function passwordsMatch($passwordClear, $passwordEncrypted) {
        return UserHelper::verifyPassword($passwordClear, $passwordEncrypted);
    }

    public function passwordMeetsStandards($password) {

        if (mb_strlen($password) < 6) {
            return false;
        }

        return true;
    }

    public function getPasswordStandardsText() {

        return KText::_('Your password should contain at least 6 characters.');

        //return KText::_('Your password should contain at least 8 characters and should contain numbers and letters.');
    }

    /**
     * Smart Search: plg_finder_configbox listens. Importing the plugin is what makes a disabled one cost nothing -
     * importPlugin() does not load a disabled plugin, so the event has no listener and dispatching it is a no-op.
     * @param int[] $productIds
     * @return bool|null
     */
    public function updateSearchIndex(array $productIds) {

        \Joomla\CMS\Plugin\PluginHelper::importPlugin('finder', 'configbox');

        if (!\Joomla\CMS\Plugin\PluginHelper::isEnabled('finder', 'configbox')) {
            return null;
        }

        $event = new \Joomla\Event\Event('onConfigboxSearchIndexUpdate', array('productIds' => $productIds));
        \Joomla\CMS\Factory::getApplication()->getDispatcher()->dispatch('onConfigboxSearchIndexUpdate', $event);

        return true;

    }

    public function setUserLanguage($userId, $languageTag) {

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery("SELECT `params` FROM `#__users` WHERE `id` = :id", array('id' => (int) $userId));
        $params = json_decode((string) $db->loadResult(), true);
        $params = is_array($params) ? $params : array();

        if (isset($params['language']) && $params['language'] === $languageTag) {
            return false;
        }

        $params['language'] = (string) $languageTag;
        $db->setPreparedQuery("UPDATE `#__users` SET `params` = :params WHERE `id` = :id", array('params' => json_encode($params), 'id' => (int) $userId));
        $db->query();
        return true;
    }

    public function changeUserPassword($userId, $passwordClear) {

        $user = User::getInstance($userId);

        $data = $user->getProperties();
        $data['password'] = $passwordClear;
        $data['password2'] = $passwordClear;

        // bind() sets it from the new password; the empty one from the properties would replace that, and Joomla
        // would keep the account's "remember me" cookies (System - Remember Me, onUserBeforeSave)
        unset($data['password_clear']);

        $data['params'] = json_decode($data['params'], true);
        if (isset($data['params'][0])) {
            unset($data['params'][0]);
        }

        $user->bind($data);
        $success = $user->save(true);

        if ($success == false) {
            /** @noinspection PhpDeprecationInspection */
            KLog::log('Could not change user password for user ID "'.$userId.'". Error messages from platform are "'.var_export($user->getErrors(),true),'error');
            return false;
        }

        $this->endOtherSessions((int) $userId);
        return true;

    }

    /**
     * Signs the account out on every other device: whoever signed in with the old password is out. Joomla does it
     * after its own password reset, not when an account is saved; its "remember me" cookies go with the saving.
     * ConfigBox's own session follows the host's (ConfigboxUserHelper::syncWithPlatformUser()). The session that
     * changes the password stays. The password is changed by now, so a failure here is logged, not returned.
     *
     * @param int $userId
     */
    protected function endOtherSessions($userId) {
        try {
            UserHelper::destroyUserSessions($userId, true);
        }
        catch (\Throwable $e) {
            KLog::log('The password of user ID "'.$userId.'" is changed, but their other sessions could not be ended: '.$e->getMessage(), 'error');
        }
    }

    public function getRootDirectory() {
        return JPATH_SITE;
    }

    public function getAppParameters() {

        $option = KRequest::getKeyword('option');
        $params = ComponentHelper::getParams($option);

        /** @noinspection PhpUndefinedMethodInspection */
        $appParams = $this->getJApplication()->getParams();
        $params->merge($appParams);

        $obj = $params->toObject();

        $params = new KStorage();
        foreach ($obj as $key=>$value) {
            if ($key == 'show_page_title' or $key == 'show_page_heading') $key = 'show_page_heading';
            if ($key == 'page_title') $key = 'page_title';
            $params->set($key,$value);
        }
        return $params;
    }

    public function renderOutput(&$output) {
        static $cssDone = false;

        echo $output;

        if (count($this->scriptDeclarations)) {
            ?>
            <script type="text/javascript">
				'use strict';
                <?php
                foreach ($this->scriptDeclarations as $js) {
                    echo $js."\n";
                }
                ?>
            </script>
            <?php
            $this->scriptDeclarations = [];
        }

        if (!$cssDone && $this->getDocumentType() == 'html') {
            $cssDone = true;
            ?>
            <script id="cb-stylesheets" type="application/json"><?php echo json_encode($this->styleSheetUrls);?></script>
            <?php
        }

    }

    public function getPasswordResetLink() {
        return KLink::getRoute('index.php?option=com_users&view=reset');
    }

    public function getPlatformLoginLink() {
        return KLink::getRoute('index.php?option=com_users&view=login');
    }

    /**
     * com_users' login page, set to bring the customer back to $returnUrl - Joomla's own `return`
     * parameter, base64 of the address, which com_users honours when it is an address of this site.
     * Optional platform method, read with method_exists() by ConfigboxLoginHelper::getLoginUrl().
     *
     * @param string $returnUrl Absolute URL of this site
     * @return string
     */
    public function getPlatformLoginLinkTo($returnUrl) {
        if ((string) $returnUrl === '') {
            return $this->getPlatformLoginLink();
        }
        return KLink::getRoute('index.php?option=com_users&view=login&return='.rawurlencode(base64_encode((string) $returnUrl)), false);
    }

    /**
     * Whether login($username, true) can keep a customer signed in: Joomla's "Authentication - Cookie"
     * plugin does that ("Remember me"), when it is enabled. Optional platform method, read by
     * ConfigboxLoginHelper::supportsRememberedLogin().
     *
     * @return bool
     */
    public function supportsRememberedLogin() {
        return PluginHelper::isEnabled('authentication', 'cookie');
    }

    /**
     * com_users' registration view - only while the site allows registration, because the view
     * answers "Registration is disabled" otherwise and a link to that helps nobody.
     *
     * @return string
     */
    public function getPlatformRegisterLink() {
        try {
            if (!ComponentHelper::getParams('com_users')->get('allowUserRegistration')) {
                return '';
            }
            return KLink::getRoute('index.php?option=com_users&view=registration');
        }
        catch (\Throwable $e) {
            return '';
        }
    }

    public function hostOwnsCart() {
        return false;
    }

    public function getHostCartSubmitFields() {
        return array();
    }


    public function getRoute($url, $encode = true, $secure = NULL) {
        if (strstr($url, 'option=com_cbcheckout')) {

            $log = 'Found a getRoute call for "'.$url.'". Most likely in a custom Configbox template or other customization. The value for parameter option should be replaced with com_cbcheckout (option=com_cbcheckout is now option=com_configbox).';
            $log .= ' We keep supporting the old link until version 2.7 only, please change the link as soon as you can.';
            KLog::logLegacyCall($log, 1);

            $url = str_replace('option=com_cbcheckout', 'option=com_configbox', $url);
        }
        return Route::_($url,$encode,$secure);
    }

    /**
     * The STOREFRONT's address of a link, from wherever this runs - the back office and the console
     * included, where getRoute() yields back-office addresses. Used for links that go into e-mails
     * (ConfigboxInvitationHelper::getStorefrontUrl()). Not part of InterfaceKenedoPlatform: callers
     * check for it and fall back to the plain address.
     *
     * Joomla's language filter adds the language's word (/de/...) only while the site application
     * runs, so outside of it the word is put in front here - when the site uses language words at
     * all (the filter is on and the router did not add one).
     *
     * @param string $link        index.php?option=com_configbox&view=...
     * @param string $languageTag de-DE; '' for the current language
     * @return string A path from the site's root ('' when Joomla cannot route for the site)
     */
    public function getStorefrontRoute($link, $languageTag = '') {

        if (!is_callable(array('\\Joomla\\CMS\\Router\\Route', 'link'))) {
            return '';
        }

        $languageTag = (string) $languageTag;
        $languages = $this->getLanguages();
        $urlCode = ($languageTag !== '' && isset($languages[$languageTag])) ? (string) $languages[$languageTag]->urlCode : '';

        if ($languageTag !== '' && strpos($link, 'lang=') === false) {
            $link .= '&lang='.$languageTag;
        }

        $routed = (string) Route::link('site', $link, false);

        if ($routed === '' || strpos($routed, '/administrator/') !== false) {
            return '';
        }

        // Routed outside the site application: the language's word is missing, and `lang` rides along instead.
        if ($urlCode !== '' && PluginHelper::isEnabled('system', 'languagefilter') && preg_match('#(^|/)'.preg_quote($urlCode, '#').'/#', $routed) !== 1) {

            $routed = preg_replace('/([?&])lang=[^&]*(&|$)/', '$1', $routed);
            $routed = rtrim($routed, '?&');

            $base = rtrim((string) Uri::root(true), '/');
            $base = preg_replace('#/administrator$#', '', $base);
            $path = ($base !== '' && strpos($routed, $base.'/') === 0) ? substr($routed, strlen($base)) : $routed;
            $path = '/'.ltrim($path, '/');

            if (strpos($path, '/index.php/') === 0) {
                $routed = $base.'/index.php/'.$urlCode.substr($path, strlen('/index.php'));
            }
            elseif (strpos($path, '/index.php') !== 0) {
                $routed = $base.'/'.$urlCode.$path;
            }
        }

        return $routed;
    }

    public function getEndpointUrl($controllerName, $taskName, $encode = false) {

        // We build the regular internal ConfigBox URL and let getRoute() (Route::_) turn it
        // into a URL. When SEF is on, the System - ConfigBox plugin's frontname build rule
        // rewrites this into /cbx-api/[controller]/[task]. When SEF is off, getRoute() returns
        // the plain query-string URL - that is our graceful fallback (matches the old urlXhr).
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
        $activeItem	= $this->getJApplication()->getMenu()->getActive();
        if ($activeItem) {
            return $activeItem->id;
        }
        else {
            return NULL;
        }
    }

    public function getLanguages() {

        if ($this->languages === NULL) {
            $db = $this->getDb();
            $query = "SELECT `lang_code` AS `tag`, `sef` AS `urlCode`, `title` AS `label` FROM `#__languages` ORDER BY `lang_id`";
            $db->setQuery($query);
            $this->languages = $db->loadObjectList('tag');
        }

        return $this->languages;
    }

    public function platformUserEditFormIsReachable() {
        return false;
    }

    public function userCanEditPlatformUsers() {
        $user = $this->getJUser();
        return $user->authorise('core.manage', 'com_users');
    }

    public function platformUserIsSuperUser($platformUserId) {
        $jUser = \Joomla\CMS\Factory::getContainer()
            ->get(\Joomla\CMS\User\UserFactoryInterface::class)
            ->loadUserById((int) $platformUserId);
        return $jUser && $jUser->authorise('core.admin');
    }

    public function getPlatformUserEditUrl($platformUserId) {
        $link = KenedoPlatform::p()->getUrlBase().'/administrator/index.php?option=com_users&view=user&layout=edit&id='.$platformUserId;
        return $link;
    }

    /**
     * @return string The back office's list of the website's users
     */
    public function getUserListUrl() {
        return KenedoPlatform::p()->getUrlBase().'/administrator/index.php?option=com_users&view=users';
    }

    public function getComponentDir($componentName) {
        return JPATH_SITE.'/components/'.strtolower($componentName);
    }

    public function getUrlAssets() {
        $path = $this->getUrlBaseAssets().'/components/com_configbox/assets';
        return $path;
    }

    public function getDirAssets() {
        $path = $this->getComponentDir('com_configbox').'/assets';
        return $path;
    }

    public function getDirCache() {
        // Not using JPATH_CACHE on purpose to avoid writing into the admin cache
        return JPATH_SITE.'/cache';
    }

    public function getDirCustomization() {
        $path = $this->getComponentDir('com_configbox').'/data/customization';
        return $path;
    }

    public function getDirCustomizationAssets() {
        $path = $this->getComponentDir('com_configbox').'/data/customization/assets';
        return $path;
    }

    public function getUrlCustomization() {
        $path = $this->getUrlBase().'/components/com_configbox/data/customization';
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
        $path = JPATH_SITE .'/templates/'. $this->getTemplateName() .'/html/'. $component .'/'. $viewName .'/'. $templateName.'.php';
        return $path;
    }

    /**
     * Get Joomla Application
     * @return CMSApplication
     *
     * @since 3.1
     */
    protected function getJApplication() {
        static $app;

        if (!$app) {
            if (method_exists(Joomla\CMS\Factory::class, 'getContainer')) {
                $container = Factory::getContainer();
                if (defined('JPATH_BASE') && defined('JPATH_ADMINISTRATOR') && JPATH_BASE === JPATH_ADMINISTRATOR) {
                    /**
                     * @var CMSApplication $app
                     */
                    $app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
                }
                else {
                    /**
                     * @var CMSApplication $app
                     */
                    $app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
                }
                $app->loadLanguage();

            }
            else {
                $app = Factory::getApplication();
            }

        }
        return $app;
    }

    /**
     * Get Joomla Document
     * @return Document
     * @since 3.1
     */
    protected function getJDocument() {
        static $doc;

        if (!$doc) {
            $doc = Factory::getDocument();
            if (!$doc) {
                if (method_exists(Joomla\CMS\Factory::class, 'getContainer')) {
                    $docFactory = Factory::getContainer()->get(Joomla\CMS\Document\Factory::class);
                    $doc = $docFactory->createDocument('html');
                }
                else {
                    $doc = $this->getJApplication()->getDocument();
                    if (!$doc) {
                        $doc = Factory::getDocument();
                    }
                }
            }
        }
        return $doc;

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
     * A Joomla user in the group Joomla gives new registrations (Users > Options > New User
     * Registration Group; "Registered" unless the site changed it), or in $data['groupIds'] when the
     * caller names groups. The username is the e-mail address - what ConfigBox's own registration
     * uses, and what its login looks accounts up by. The password is random and hidden: nobody ever
     * sees it. The account's language (site and back office) is $data['locale'] when Joomla has that
     * language installed.
     *
     * JOOMLA HAS NO SET-PASSWORD MAIL OF ITS OWN for an account somebody else created, so
     * `passwordSetByHost` is always false here: the caller gives the person the way in - an
     * invitation link and changeUserPassword(), or the site's "forgot your password" page.
     * `sendHostMail` false additionally keeps Joomla's "your account was created" notice (sent by
     * plg_user_joomla when an account is made in the back office or through the API) from going out.
     *
     * Does not create the ConfigBox customer: the user plugin's onAfterStoreUser is told to stay out
     * (the `noUserSetup` session flag ConfigboxUserHelper::registerPlatformUser() uses too).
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

        $flagSet = false;

        try {

            $existingId = $this->findJoomlaUserIdByEmail($email);

            if ($existingId) {
                $result['code'] = 'email_taken';
                $result['platformUserId'] = $existingId;
                $result['username'] = (string) $this->getUserName($existingId);
                $result['message'] = 'An account with that e-mail address exists already.';
                return $result;
            }

            $firstname = trim((string) ($data['firstname'] ?? ''));
            $lastname = trim((string) ($data['lastname'] ?? ''));
            $name = trim($firstname.' '.$lastname);

            $groupIds = array_values(array_filter(array_map('intval', (array) ($data['groupIds'] ?? array()))));

            if (!$groupIds) {
                $groupIds = array((int) ComponentHelper::getParams('com_users')->get('new_usertype', 2));
            }

            $password = UserHelper::genRandomPassword(32);

            $user = array(
                'name'      => ($name !== '') ? $name : (string) strstr($email, '@', true),
                'username'  => $email,
                'email'     => $email,
                'password'  => $password,
                'password2' => $password,
                'groups'    => $groupIds,
                'block'     => 0,
                'activation' => '',
            );

            // The person's language, when Joomla has it. A language Joomla does not know is left out:
            // the account then follows the site's default.
            $locale = trim((string) ($data['locale'] ?? ''));

            if ($locale !== '' && \Joomla\CMS\Language\LanguageHelper::exists($locale, JPATH_SITE)) {
                $user['params'] = array('language' => $locale, 'admin_language' => '');
            }

            $sendHostMail = !array_key_exists('sendHostMail', $data) || (bool) $data['sendHostMail'];

            if (!$sendHostMail) {
                $plugin = PluginHelper::getPlugin('user', 'joomla');
                if ($plugin) {
                    $pluginParams = new KStorage($plugin->params);
                    $pluginParams->set('mail_to_user', 0);
                    $plugin->params = $pluginParams->toString('json');
                }
            }

            $juser = User::getInstance(0);

            if (!$juser->bind($user)) {
                $result['code'] = 'refused_by_host';
                /** @noinspection PhpDeprecationInspection */
                $result['message'] = implode(' ', array_map('strval', (array) $juser->getErrors()));
                return $result;
            }

            // The ConfigBox customer is the caller's job - keep the user plugin from making one.
            KSession::set('noUserSetup', true);
            $flagSet = true;

            if (!$juser->save()) {
                // Lost a race with another request creating the same address?
                $existingId = $this->findJoomlaUserIdByEmail($email);

                if ($existingId) {
                    $result['code'] = 'email_taken';
                    $result['platformUserId'] = $existingId;
                    $result['username'] = (string) $this->getUserName($existingId);
                    $result['message'] = 'An account with that e-mail address exists already.';
                }
                else {
                    $result['code'] = 'refused_by_host';
                    /** @noinspection PhpDeprecationInspection */
                    $result['message'] = implode(' ', array_map('strval', (array) $juser->getErrors()));
                    KLog::log('createPlatformUser ('.$context.') refused by Joomla: '.$result['message'], 'error');
                }

                return $result;
            }

            $result['ok'] = true;
            $result['platformUserId'] = (int) $juser->get('id');
            $result['username'] = (string) $juser->get('username');

        }
        catch (\Throwable $e) {
            KLog::log('createPlatformUser ('.$context.') refused by Joomla: '.$e->getMessage(), 'error');
            $result['ok'] = false;
            $result['code'] = 'refused_by_host';
            $result['message'] = $e->getMessage();
        }
        finally {
            if ($flagSet) {
                try {
                    KSession::delete('noUserSetup');
                }
                catch (\Throwable $e) {
                    // Nothing to do: the flag lives in the request's session at most.
                }
            }
        }

        return $result;

    }

    /**
     * The Joomla account with an e-mail address - as its address or as its username (ConfigBox's own
     * registrations use the address for both).
     *
     * @param string $email
     * @return int 0 when there is none
     */
    protected function findJoomlaUserIdByEmail($email) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__users'))
            ->where('('.$db->quoteName('email').' = '.$db->quote($email).' OR '.$db->quoteName('username').' = '.$db->quote($email).')')
            ->order($db->quoteName('id'));
        $db->setQuery($query, 0, 1);

        return (int) $db->loadResult();
    }

    /**
     * What Joomla itself asks of a password (Users > Options > Password Options) - read by
     * ConfigboxPasswordRules, which applies whichever of its own and the host's rules is stricter.
     * Not part of InterfaceKenedoPlatform: a platform without rules of its own simply has no such method.
     *
     * @return int[] minLength, minDigits, minSymbols, minUppercase, minLowercase
     */
    public function getHostPasswordRules() {

        $params = ComponentHelper::getParams('com_users');

        return array(
            'minLength'    => (int) $params->get('minimum_length', 12),
            'minDigits'    => (int) $params->get('minimum_integers', 0),
            'minSymbols'   => (int) $params->get('minimum_symbols', 0),
            'minUppercase' => (int) $params->get('minimum_uppercase', 0),
            'minLowercase' => (int) $params->get('minimum_lowercase', 0),
        );
    }

    /**
     * Get Joomla Mailer
     * @return Mail
     *
     * @since 3.1
     */
    protected function getJMailer() {
        return Factory::getMailer();
    }

    /**
     * Get Joomla User
     * @param int $userId
     * @return User
     *
     * @since 3.1
     */
    protected function getJUser($userId = NULL) {

        if (!$userId && $this->actingUserId) {
            $userId = $this->actingUserId;
        }

        // A named account is loaded as such. Factory::getUser($id) reads the visitor's session first, which
        // starts it - and that fails once headers are out (mails written at the end of a webhook or an API
        // request that answered without a session, ConfigboxCommerce2OrderMail).
        if ($userId) {
            return User::getInstance($userId);
        }

        // Work after the answer of a request that never opened a session (the same mails and their PDF):
        // nobody is signed in there, and Joomla throws instead of saying so.
        try {
            return Factory::getUser();
        }
        catch (RuntimeException $e) {
            if (!headers_sent()) {
                throw $e;
            }
            return new User();
        }
    }

    /**
     * Get Joomla Language
     * @return Language
     *
     * @since 3.1
     */
    protected function getJLanguage() {
        return Factory::getLanguage();
    }

    /**
     * Get Joomla Config
     * @return Registry
     *
     * @since 3.1
     */
    protected function getJConfig() {
        $app = $this->getJApplication();
        if (method_exists($app, 'getConfig')) {
            return $app->getConfig();
        }
        else {
            return Factory::getConfig();
        }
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
     * Sets the exception handler (pick if the platform needs it or not)
     * @param callable $callable
     * @see set_exception_handler()
     */
    public function setExceptionHandler($callable) {
        set_exception_handler($callable);
    }

    /**
     * Should set the given error handler callable unless the app should not deal with custom error handling on this platform
     * @see restore_exception_handler()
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
        return Session::getFormToken();
    }

    /**
     * @inheritDoc
     */
    public function getCsrfTokenValue() {
        return '1';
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
     * The host's installation secret — entropy for derived keys (ConfigboxSecretStore). Never
     * used directly as a key, never shown, never sent anywhere.
     *
     * @return string
     */
    public function getSecret() {
        try {
            return (string) \Joomla\CMS\Factory::getApplication()->get('secret', '');
        }
        catch (Throwable $e) {
            return '';
        }
    }


    /**
     * @see InterfaceKenedoPlatform::getBackOfficeUserId()
     * @return int The Joomla user of this request. Joomla has one user table, and a user with the
     *             component's core.manage passes ConfigBox's back-office gate from the site
     *             application too (/cbx-api/{controller}/{task}), so this is not asked of the
     *             administrator application only.
     */
    public function getBackOfficeUserId() {
        try {
            return (int) $this->getJUser()->id;
        }
        catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * @see InterfaceKenedoPlatform::getBackOfficeUsers()
     * @return object[] The unblocked users of every group that may log in to the administrator
     *                  (core.login.admin) and open the component (core.manage on com_configbox)
     */
    public function getBackOfficeUsers() {

        $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__usergroups')));
        $groupIds = array();

        foreach ((array) $db->loadColumn() as $groupId) {

            $groupId = (int) $groupId;

            if (\Joomla\CMS\Access\Access::checkGroup($groupId, 'core.admin')) {
                $groupIds[] = $groupId;
                continue;
            }

            if (\Joomla\CMS\Access\Access::checkGroup($groupId, 'core.login.admin') && \Joomla\CMS\Access\Access::checkGroup($groupId, 'core.manage', 'com_configbox')) {
                $groupIds[] = $groupId;
            }
        }

        if (count($groupIds) == 0) {
            return array();
        }

        $query = $db->getQuery(true)
            ->select('DISTINCT '.$db->quoteName('u.id').', '.$db->quoteName('u.name').', '.$db->quoteName('u.username').', '.$db->quoteName('u.email'))
            ->from($db->quoteName('#__users', 'u'))
            ->join('INNER', $db->quoteName('#__user_usergroup_map', 'm').' ON '.$db->quoteName('m.user_id').' = '.$db->quoteName('u.id'))
            ->where($db->quoteName('u.block').' = 0')
            ->where($db->quoteName('m.group_id').' IN ('.implode(',', $groupIds).')')
            ->order($db->quoteName('u.name'));

        $db->setQuery($query);
        $users = array();

        foreach ((array) $db->loadObjectList() as $row) {
            $row->id = (int) $row->id;
            $users[] = $row;
        }

        return $users;
    }

    /**
     * @see InterfaceKenedoPlatform::getBackOfficeAccessLevel()
     * @param int $backOfficeUserId
     * @return string full for a Super User; regional_manager for a user whose groups carry the
     *                component's "Regional sales manager only" permission
     *                (configbox.regionalmanager in access.xml); standard for everybody else
     */
    public function getBackOfficeAccessLevel($backOfficeUserId) {

        $jUser = \Joomla\CMS\Factory::getContainer()
            ->get(\Joomla\CMS\User\UserFactoryInterface::class)
            ->loadUserById((int) $backOfficeUserId);

        if (!$jUser || !$jUser->id) {
            return 'standard';
        }

        if ($jUser->authorise('core.admin')) {
            return 'full';
        }

        if ($jUser->authorise('configbox.regionalmanager', 'com_configbox')) {
            return 'regional_manager';
        }

        return 'standard';
    }

    /**
     * A capability is the component permission `configbox.<capability>` in the admin wrapper's
     * access.xml (configbox.settings = "Edit ConfigBox settings"), set per user group under
     * ConfigBox > Options > Permissions like every other Joomla permission. A Super User has all.
     *
     * NEVER DECIDED = AS BEFORE. While the component's permissions hold no entry at all for the
     * action - no group was ever allowed or denied it, which is a site whose upgrade could not seed
     * it (grantBackOfficeCapabilityToManagers()) - everybody who can manage ConfigBox passes, as
     * they did before the permission existed. The first rule anybody saves for it ends that.
     *
     * @see InterfaceKenedoPlatform::canBackOfficeUser()
     * @param string   $capability
     * @param int|null $backOfficeUserId
     * @return bool
     */
    public function canBackOfficeUser($capability, $backOfficeUserId = NULL) {

        $action = 'configbox.'.preg_replace('/[^a-z0-9_]/', '', strtolower((string) $capability));

        try {
            $jUser = ($backOfficeUserId === NULL) ? $this->getJUser() : \Joomla\CMS\Factory::getContainer()
                ->get(\Joomla\CMS\User\UserFactoryInterface::class)
                ->loadUserById((int) $backOfficeUserId);
        }
        catch (Throwable $e) {
            return false;
        }

        if (!$jUser || !$jUser->id) {
            return false;
        }

        if ($jUser->authorise('core.admin')) {
            return true;
        }

        if ($this->backOfficeActionWasEverDecided($action) == false) {
            return ($jUser->authorise('core.manage', 'com_configbox') === true);
        }

        return ($jUser->authorise($action, 'com_configbox') === true);
    }

    /**
     * @param string $action configbox.settings ...
     * @return bool Whether the component's permissions name the action at all
     */
    protected function backOfficeActionWasEverDecided($action) {

        if ($this->componentRules === NULL) {
            $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
            $db->setQuery($db->getQuery(true)->select($db->quoteName('rules'))->from($db->quoteName('#__assets'))->where($db->quoteName('name').' = '.$db->quote('com_configbox')));
            $rules = json_decode((string) $db->loadResult(), true);
            $this->componentRules = is_array($rules) ? $rules : array();
        }

        return array_key_exists($action, $this->componentRules);
    }

    /** @var array|null The component's permission rules, as read in this request (NULL: not yet / changed) */
    protected $componentRules = NULL;

    /**
     * Allows the action for every user group that can manage ConfigBox (core.manage on
     * com_configbox) and is neither a Super User group (they pass anyway) nor a regional sales
     * managers' group (configbox.regionalmanager) - those are denied it explicitly, so a group that
     * sits under an allowed one does not inherit it. A group whose parent was allowed is left to
     * inherit. Does nothing once the component's permissions name the action.
     *
     * @see InterfaceKenedoPlatform::grantBackOfficeCapabilityToManagers()
     * @param string $capability
     * @return string[] The titles of the groups that were allowed it
     */
    public function grantBackOfficeCapabilityToManagers($capability) {

        $action = 'configbox.'.preg_replace('/[^a-z0-9_]/', '', strtolower((string) $capability));

        $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'rules')))->from($db->quoteName('#__assets'))->where($db->quoteName('name').' = '.$db->quote('com_configbox')));
        $asset = $db->loadObject();

        if (!$asset) {
            return array();
        }

        $rules = json_decode((string) $asset->rules, true);
        $rules = is_array($rules) ? $rules : array();

        if (array_key_exists($action, $rules)) {
            return array();
        }

        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'parent_id', 'title')))->from($db->quoteName('#__usergroups'))->order($db->quoteName('lft')));
        $groups = (array) $db->loadObjectList('id');

        $rules[$action] = array();
        $allowed = array();
        $granted = array();

        // Parents come before their children (ordered by lft).
        foreach ($groups as $group) {

            $groupId = (int) $group->id;

            if (\Joomla\CMS\Access\Access::checkGroup($groupId, 'core.admin')) {
                continue;
            }

            if (\Joomla\CMS\Access\Access::checkGroup($groupId, 'core.manage', 'com_configbox') == false) {
                continue;
            }

            if (\Joomla\CMS\Access\Access::checkGroup($groupId, 'configbox.regionalmanager', 'com_configbox')) {
                $rules[$action][$groupId] = 0;
                continue;
            }

            $allowed[$groupId] = true;

            if (!isset($allowed[(int) $group->parent_id])) {
                $rules[$action][$groupId] = 1;
                $granted[] = (string) $group->title;
            }
        }

        $query = $db->getQuery(true)->update($db->quoteName('#__assets'))
            ->set($db->quoteName('rules').' = '.$db->quote(json_encode($rules)))
            ->where($db->quoteName('id').' = '.(int) $asset->id);
        $db->setQuery($query);
        $db->execute();

        \Joomla\CMS\Access\Access::clearStatics();
        $this->componentRules = NULL;

        return $granted;
    }

    // ================================================================================================
    // Store setup: Joomla user groups and the site menus (the dashboard's setup checklist)
    // @see docs/technical/com_configbox_setup_checklist.md
    // ================================================================================================

    /**
     * @see InterfaceKenedoPlatform::supportsPlatformGroupSetup()
     */
    public function supportsPlatformGroupSetup() {
        return true;
    }

    /**
     * Regional sales managers' group: found by what it does - a group that carries the component's
     * "Regional sales manager only" permission (configbox.regionalmanager) - and else by title. The
     * other kinds by title, case not minding.
     *
     * @see InterfaceKenedoPlatform::findPlatformGroupForRole()
     */
    public function findPlatformGroupForRole($role, array $titles) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'title')))->from($db->quoteName('#__usergroups'))->order($db->quoteName('lft')));
        $groups = (array) $db->loadObjectList();

        if ($role === 'managers') {
            foreach ($groups as $group) {
                if (\Joomla\CMS\Access\Access::checkGroup((int) $group->id, 'core.admin')) {
                    continue;
                }
                if (\Joomla\CMS\Access\Access::checkGroup((int) $group->id, 'configbox.regionalmanager', 'com_configbox')) {
                    return (int) $group->id;
                }
            }
        }

        $wanted = array();
        foreach ($titles as $title) {
            $wanted[] = mb_strtolower(trim((string) $title));
        }

        foreach ($groups as $group) {
            if (in_array(mb_strtolower(trim((string) $group->title)), $wanted, true)) {
                return (int) $group->id;
            }
        }

        return 0;
    }

    /**
     * Customers and partners: a group under the one new accounts get (com_users "New User
     * Registration Group", Registered unless the site changed it) - it is that group's right to sign
     * in to the site the new group inherits. Managers and staff: a group under Public that may log in
     * to the administrator and open ConfigBox, never allowed "Edit ConfigBox settings", in the access
     * level Special (what the administrator's own menu is shown to); managers also carry "Regional
     * sales manager only". The same rules tools/setup-shared-accounts.php gives its two groups.
     *
     * @see InterfaceKenedoPlatform::createPlatformGroupForRole()
     */
    public function createPlatformGroupForRole($role, $title) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $backOffice = in_array($role, array('managers', 'staff'), true);

        $parent = $this->findSetupGroupParent($role);

        // No group to put it under (Registered was deleted, say): nothing is made - the caller says so.
        if (!$parent) {
            KLog::log('Could not create the Joomla group '.$title.': the group it belongs under is not there.', 'warning');
            return 0;
        }

        $table = new \Joomla\CMS\Table\Usergroup($db);
        $table->title = (string) $title;
        $table->parent_id = (int) $parent['id'];

        try {
            if (!$table->check() || !$table->store()) {
                KLog::log('Could not create the Joomla group '.$title.': '.$table->getError(), 'error');
                return 0;
            }
        }
        catch (\Throwable $e) {
            KLog::log('Could not create the Joomla group '.$title.': '.$e->getMessage(), 'error');
            return 0;
        }

        $groupId = (int) $table->id;

        if ($backOffice) {
            $this->setGroupAction('root.1', 'core.login.admin', $groupId, 1);
            $this->setGroupAction('com_configbox', 'core.manage', $groupId, 1);
            if ($role === 'managers') {
                $this->setGroupAction('com_configbox', 'configbox.regionalmanager', $groupId, 1);
            }
            // Never the settings - said explicitly, so it holds wherever the group is moved to.
            $this->setGroupAction('com_configbox', 'configbox.settings', $groupId, 0);
            $this->addGroupToViewLevel('Special', $groupId);
        }

        // The approvals permission (staff, managers, store approvers) is given by seedCapability(),
        // which ConfigboxSetupGroups calls after the groups: given here, it would count as "decided"
        // and the groups that had it so far (whoever manages ConfigBox) would lose it.

        \Joomla\CMS\Access\Access::clearStatics();
        $this->componentRules = NULL;

        return $groupId;
    }

    /**
     * The group a group of the store's setup belongs under:
     *   customers, partners, approvers  the group new accounts get (com_users "New User Registration
     *                                   Group", Registered unless the site changed it), else the group
     *                                   called Registered - its right to sign in to the website is inherited
     *   store_approvers                 the Approvers group (so the Approvers access level covers them), else as above
     *   managers, staff                 Public: they get exactly the back-office rights they need, nothing a
     *                                   Manager or Administrator group would bring along (articles, menus, media)
     *
     * Optional platform method (ConfigboxSetupGroups asks through method_exists).
     *
     * @param string $role
     * @return array|null id, title - null when there is no such group
     */
    public function findSetupGroupParent($role) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        $titleOf = function($groupId) use ($db) {
            $db->setQuery($db->getQuery(true)->select($db->quoteName('title'))->from($db->quoteName('#__usergroups'))->where($db->quoteName('id').' = '.(int) $groupId));
            return (string) $db->loadResult();
        };

        if (in_array($role, array('managers', 'staff'), true)) {
            $title = $titleOf(1);
            return ($title !== '') ? array('id' => 1, 'title' => $title) : null;
        }

        if ($role === 'store_approvers') {
            $approvers = (int) ConfigboxSystemVars::getVar('setup_platform_group_approvers');
            if ($approvers && $titleOf($approvers) !== '') {
                return array('id' => $approvers, 'title' => $titleOf($approvers));
            }
        }

        $newUserGroup = (int) ComponentHelper::getParams('com_users')->get('new_usertype', 2);

        if ($newUserGroup && $titleOf($newUserGroup) !== '' && \Joomla\CMS\Access\Access::checkGroup($newUserGroup, 'core.admin') !== true) {
            return array('id' => $newUserGroup, 'title' => $titleOf($newUserGroup));
        }

        $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__usergroups'))->where('LOWER('.$db->quoteName('title').') = '.$db->quote('registered')));
        $registered = (int) $db->loadResult();

        return $registered ? array('id' => $registered, 'title' => $titleOf($registered)) : null;
    }

    /**
     * Allows (1) or denies (0) a group one action on an asset.
     *
     * @param string $assetName root.1, com_configbox
     * @param string $action
     * @param int    $groupId
     * @param int    $value
     */
    protected function setGroupAction($assetName, $action, $groupId, $value) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'rules')))->from($db->quoteName('#__assets'))->where($db->quoteName('name').' = '.$db->quote($assetName)));
        $asset = $db->loadObject();

        if (!$asset) {
            return;
        }

        $rules = json_decode((string) $asset->rules, true);
        $rules = is_array($rules) ? $rules : array();
        $rules[$action] = (isset($rules[$action]) && is_array($rules[$action])) ? $rules[$action] : array();
        $rules[$action][$groupId] = (int) $value;

        $db->setQuery($db->getQuery(true)->update($db->quoteName('#__assets'))
            ->set($db->quoteName('rules').' = '.$db->quote(json_encode($rules)))
            ->where($db->quoteName('id').' = '.(int) $asset->id));
        $db->execute();
    }

    /**
     * @param string $levelTitle
     * @param int    $groupId
     */
    protected function addGroupToViewLevel($levelTitle, $groupId) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'rules')))->from($db->quoteName('#__viewlevels'))->where($db->quoteName('title').' = '.$db->quote($levelTitle)));
        $level = $db->loadObject();

        if (!$level) {
            return;
        }

        $groups = json_decode((string) $level->rules, true);
        $groups = is_array($groups) ? array_map('intval', $groups) : array();

        if (in_array((int) $groupId, $groups, true)) {
            return;
        }

        $groups[] = (int) $groupId;

        $db->setQuery($db->getQuery(true)->update($db->quoteName('#__viewlevels'))
            ->set($db->quoteName('rules').' = '.$db->quote(json_encode($groups)))
            ->where($db->quoteName('id').' = '.(int) $level->id));
        $db->execute();
    }

    /**
     * @see InterfaceKenedoPlatform::getPlatformGroupTitle()
     */
    public function getPlatformGroupTitle($groupId) {

        if (!(int) $groupId) {
            return '';
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName('title'))->from($db->quoteName('#__usergroups'))->where($db->quoteName('id').' = '.(int) $groupId));

        return (string) $db->loadResult();
    }

    /**
     * @see InterfaceKenedoPlatform::addUserToPlatformGroup()
     */
    public function addUserToPlatformGroup($platformUserId, $groupId) {

        if (!(int) $platformUserId || !(int) $groupId) {
            return false;
        }

        if ($this->isUserInPlatformGroup($platformUserId, $groupId)) {
            return true;
        }

        try {
            UserHelper::addUserToGroup((int) $platformUserId, (int) $groupId);
        }
        catch (\Throwable $e) {
            KLog::log('Could not add Joomla user '.(int) $platformUserId.' to group '.(int) $groupId.': '.$e->getMessage(), 'error');
            return false;
        }

        // Joomla keeps each user's groups (and what they may) per request: without this, a permission
        // the group carries is not there for the rest of the request (the setup assistant gives a role
        // and checks it in the same request).
        \Joomla\CMS\Access\Access::clearStatics();

        return $this->isUserInPlatformGroup($platformUserId, $groupId);
    }

    /**
     * @see InterfaceKenedoPlatform::isUserInPlatformGroup()
     */
    public function isUserInPlatformGroup($platformUserId, $groupId) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__user_usergroup_map'))
            ->where($db->quoteName('user_id').' = '.(int) $platformUserId)
            ->where($db->quoteName('group_id').' = '.(int) $groupId));

        return ((int) $db->loadResult() > 0);
    }

    /**
     * Joomla's user groups in the tree's order. A group counts as back office when it (or a group
     * above it) is allowed core.admin or core.login.admin on the site root - Super Users,
     * Administrator, Manager, and any group set up to sign in to the administrator.
     *
     * @see InterfaceKenedoPlatform::listPlatformGroups()
     */
    public function listPlatformGroups() {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'title', 'parent_id', 'lft')))->from($db->quoteName('#__usergroups'))->order($db->quoteName('lft')));
        $rows = (array) $db->loadObjectList();

        $depths = array();
        $groups = array();

        foreach ($rows as $row) {
            $id = (int) $row->id;
            $parentId = (int) $row->parent_id;
            $depths[$id] = isset($depths[$parentId]) ? $depths[$parentId] + 1 : 0;

            $group = new \stdClass();
            $group->id = $id;
            $group->title = (string) $row->title;
            $group->depth = $depths[$id];
            $group->backOffice = (\Joomla\CMS\Access\Access::checkGroup($id, 'core.admin') || \Joomla\CMS\Access\Access::checkGroup($id, 'core.login.admin'));
            $groups[] = $group;
        }

        return $groups;
    }

    /**
     * @see InterfaceKenedoPlatform::removeUserFromPlatformGroup()
     */
    public function removeUserFromPlatformGroup($platformUserId, $groupId) {

        if (!(int) $platformUserId || !(int) $groupId) {
            return false;
        }

        if (!$this->isUserInPlatformGroup($platformUserId, $groupId)) {
            return true;
        }

        try {
            UserHelper::removeUserFromGroup((int) $platformUserId, (int) $groupId);
        }
        catch (\Throwable $e) {
            KLog::log('Could not take Joomla user '.(int) $platformUserId.' out of group '.(int) $groupId.': '.$e->getMessage(), 'error');
            return false;
        }

        return !$this->isUserInPlatformGroup($platformUserId, $groupId);
    }

    /**
     * @see InterfaceKenedoPlatform::getPlatformGroupIdsOfUser()
     */
    public function getPlatformGroupIdsOfUser($platformUserId) {

        if (!(int) $platformUserId) {
            return array();
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName('group_id'))->from($db->quoteName('#__user_usergroup_map'))
            ->where($db->quoteName('user_id').' = '.(int) $platformUserId));

        return array_map('intval', (array) $db->loadColumn());
    }

    /**
     * With the language filter on, every content language that has a Home item has a menu of its own
     * (the one holding that Home item); without it, the site has one menu for all: '*'.
     *
     * @see InterfaceKenedoPlatform::getStorefrontMenuLanguages()
     */
    public function getStorefrontMenuLanguages() {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        if (PluginHelper::isEnabled('system', 'languagefilter')) {
            $db->setQuery($db->getQuery(true)
                ->select('DISTINCT '.$db->quoteName('m.language'))
                ->from($db->quoteName('#__menu', 'm'))
                ->join('INNER', $db->quoteName('#__languages', 'l').' ON '.$db->quoteName('l.lang_code').' = '.$db->quoteName('m.language'))
                ->where($db->quoteName('m.home').' = 1')
                ->where($db->quoteName('m.client_id').' = 0')
                ->where($db->quoteName('m.published').' = 1')
                ->where($db->quoteName('l.published').' = 1')
                ->order($db->quoteName('l.ordering')));
            $tags = array_values(array_filter(array_map('strval', (array) $db->loadColumn())));

            if ($tags) {
                return $tags;
            }
        }

        return array('*');
    }

    /**
     * @param string $languageTag
     * @return string The menu holding the Home item of that language ('' when there is none)
     */
    protected function getMainMenuType($languageTag) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName('menutype'))->from($db->quoteName('#__menu'))
            ->where($db->quoteName('home').' = 1')
            ->where($db->quoteName('client_id').' = 0')
            ->where($db->quoteName('published').' = 1')
            ->where($db->quoteName('language').' = '.$db->quote((string) $languageTag)), 0, 1);

        return (string) $db->loadResult();
    }

    /**
     * @return string[] The menus a published site menu module shows - an item elsewhere only gives a
     *                  page its address, nobody finds it in the navigation.
     */
    protected function getShownMenuTypes() {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName('params'))->from($db->quoteName('#__modules'))
            ->where($db->quoteName('module').' = '.$db->quote('mod_menu'))
            ->where($db->quoteName('client_id').' = 0')
            ->where($db->quoteName('published').' = 1'));

        $types = array();

        foreach ((array) $db->loadColumn() as $params) {
            $params = json_decode((string) $params, true);
            if (!empty($params['menutype'])) {
                $types[] = (string) $params['menutype'];
            }
        }

        return array_values(array_unique($types));
    }

    /**
     * @param array  $page
     * @param string $languageTag
     * @return object[] Published site menu items that lead to the page, in that language or in all (id, menutype)
     */
    protected function findMenuItemsForPage(array $page, $languageTag) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        $query = $db->getQuery(true)->select($db->quoteName(array('id', 'menutype', 'language', 'access')))->from($db->quoteName('#__menu'))
            ->where($db->quoteName('client_id').' = 0')
            ->where($db->quoteName('published').' = 1')
            ->order($db->quoteName('lft'));

        $hostPage = isset($page['hostPage']) ? (string) $page['hostPage'] : '';

        if ($hostPage === 'logout') {
            $query->where($db->quoteName('link').' LIKE '.$db->quote('index.php?option=com_users%'))
                ->where('('.$db->quoteName('link').' LIKE '.$db->quote('%layout=logout%').' OR '.$db->quoteName('link').' LIKE '.$db->quote('%task=user.menulogout%').')');
        }
        elseif ($hostPage === 'login') {
            $query->where($db->quoteName('link').' LIKE '.$db->quote('index.php?option=com_users&view=login%'))
                ->where($db->quoteName('link').' NOT LIKE '.$db->quote('%layout=logout%'));
        }
        else {
            $query->where($db->quoteName('link').' = '.$db->quote((string) $page['link']));
        }

        if ($languageTag !== '*') {
            $query->where($db->quoteName('language').' IN ('.$db->quote((string) $languageTag).', '.$db->quote('*').')');
        }

        $db->setQuery($query);

        return (array) $db->loadObjectList();
    }

    /**
     * Unpublishes (or publishes again) the items ConfigBox made for the page (note configbox-setup);
     * items an admin made by hand are left as they are.
     *
     * @see InterfaceKenedoPlatform::setStorefrontMenuItemsVisible()
     */
    public function setStorefrontMenuItemsVisible(array $page, $visible) {

        if (empty($page['link'])) {
            return 0;
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->update($db->quoteName('#__menu'))
            ->set($db->quoteName('published').' = '.($visible ? 1 : 0))
            ->where($db->quoteName('client_id').' = 0')
            ->where($db->quoteName('note').' = '.$db->quote('configbox-setup'))
            ->where($db->quoteName('link').' = '.$db->quote((string) $page['link']))
            ->where($db->quoteName('published').' = '.($visible ? 0 : 1)));
        $db->execute();

        return (int) $db->getAffectedRows();
    }

    /**
     * Counts only an item in a menu the site shows (a published menu module): the cart's item in a
     * hidden menu gives the cart its address, it does not lead anybody there.
     *
     * @see InterfaceKenedoPlatform::storefrontMenuItemExists()
     */
    public function storefrontMenuItemExists(array $page, $languageTag) {

        $shown = $this->getShownMenuTypes();
        $items = $this->findMenuItemsForPage($page, $languageTag);

        // A guests-only page (Sign in) shown by a Public item in a shown menu does not count: signed-in
        // people see it too. createStorefrontMenuItem() moves that item into the hidden menu and puts
        // a Guest-level alias in its place.
        $guestsOnly = (isset($page['access']) && $page['access'] === 'guests' && (!isset($page['hostPage']) || $page['hostPage'] !== 'logout'));

        foreach ($items as $item) {
            if (in_array((string) $item->menutype, $shown, true) && (!$guestsOnly || (int) $item->access !== 1)) {
                return true;
            }
        }

        // A menu item of the type "Menu Item Alias" leads to the page too (the sign-in entry for
        // guests only - createStorefrontMenuItem()).
        foreach ($items as $item) {
            if ($this->findShownAliasItemId((int) $item->id, $shown)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param int      $targetId A menu item id
     * @param string[] $shown    Menus the site shows
     * @return int A published alias item in one of them that points at the target, 0 for none
     */
    protected function findShownAliasItemId($targetId, array $shown) {

        if (!$shown) {
            return 0;
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'params')))->from($db->quoteName('#__menu'))
            ->where($db->quoteName('client_id').' = 0')
            ->where($db->quoteName('published').' = 1')
            ->where($db->quoteName('type').' = '.$db->quote('alias'))
            ->where($db->quoteName('menutype').' IN ('.implode(', ', array_map(array($db, 'quote'), $shown)).')'));

        foreach ((array) $db->loadObjectList() as $alias) {
            $params = json_decode((string) $alias->params, true);
            if (isset($params['aliasoptions']) && (int) $params['aliasoptions'] === (int) $targetId) {
                return (int) $alias->id;
            }
        }

        return 0;
    }

    /**
     * The menu in the footer the legal pages go into, per language: a menu a published menu module in the template
     * position "footer" shows (the language's or all languages') under the title "Legal" (in that language), or one
     * that links ConfigBox's legal pages already; else
     * the menu "cbx-legal-<language>" with a menu module "Legal" in that position, both made here. A template without
     * a position "footer" does not show the module - an admin moves it in the module's settings.
     *
     * @param string $languageTag
     * @param string $title The module's title, in that language
     * @return string The menu type, '' when it could not be made
     */
    protected function getLegalMenuType($languageTag, $title) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('params', 'language', 'title')))->from($db->quoteName('#__modules'))
            ->where($db->quoteName('module').' = '.$db->quote('mod_menu'))
            ->where($db->quoteName('client_id').' = 0')
            ->where($db->quoteName('published').' = 1')
            ->where($db->quoteName('position').' = '.$db->quote('footer'))
            ->where($db->quoteName('language').' IN ('.$db->quote((string) $languageTag).', '.$db->quote('*').')')
            ->order($db->quoteName('ordering')));

        $footerMenus = array();
        $titled = '';
        foreach ((array) $db->loadObjectList() as $module) {
            $params = json_decode((string) $module->params, true);
            if (!empty($params['menutype'])) {
                $footerMenus[] = (string) $params['menutype'];
                // A footer menu the site calls "Legal" already (in that language)
                if ($titled === '' && mb_strtolower(trim((string) $module->title)) === mb_strtolower(trim((string) $title))) {
                    $titled = (string) $params['menutype'];
                }
            }
        }

        if ($titled !== '') {
            return $titled;
        }

        // One of them that links a legal page already
        foreach ($footerMenus as $menuType) {
            $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__menu'))
                ->where($db->quoteName('menutype').' = '.$db->quote($menuType))
                ->where($db->quoteName('published').' = 1')
                ->where($db->quoteName('link').' REGEXP '.$db->quote('view=(terms|privacypolicy|refundpolicy|deliveryinfo|accessibilitystatement|imprint)')));
            if ((int) $db->loadResult() > 0) {
                return $menuType;
            }
        }

        $menuType = 'cbx-legal-'.strtolower($languageTag === '*' ? 'all' : (string) $languageTag);

        if (in_array($menuType, $footerMenus, true)) {
            return $menuType;
        }

        try {
            $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__menu_types'))
                ->where($db->quoteName('menutype').' = '.$db->quote($menuType)));

            if ((int) $db->loadResult() === 0) {
                $table = \Joomla\CMS\Table\Table::getInstance('MenuType', 'Joomla\\CMS\\Table\\', array('dbo' => $db));
                $table->bind(array('id' => 0, 'menutype' => $menuType, 'title' => $title.' ('.$languageTag.')', 'description' => 'The legal pages of the shop, shown in the footer (made by ConfigBox).', 'client_id' => 0));
                if (!$table->check() || !$table->store()) {
                    return '';
                }
            }

            $module = \Joomla\CMS\Table\Table::getInstance('Module', 'Joomla\\CMS\\Table\\', array('dbo' => $db));
            $module->bind(array(
                'title' => $title, 'note' => 'configbox-setup', 'content' => '', 'position' => 'footer', 'module' => 'mod_menu',
                'access' => 1, 'showtitle' => 1, 'published' => 1, 'client_id' => 0, 'language' => (string) $languageTag,
                'params' => json_encode(array('menutype' => $menuType, 'startLevel' => 1, 'endLevel' => 0, 'showAllChildren' => 1)),
            ));
            if (!$module->check() || !$module->store()) {
                return '';
            }

            // On every page
            $db->setQuery('INSERT INTO '.$db->quoteName('#__modules_menu').' ('.$db->quoteName('moduleid').', '.$db->quoteName('menuid').') VALUES ('.(int) $module->id.', 0)');
            $db->execute();
        }
        catch (\Throwable $e) {
            KLog::log('Could not make the footer menu for the legal pages ('.$languageTag.'): '.$e->getMessage(), 'error');
            return '';
        }

        return $menuType;
    }

    /**
     * The menu for items that only give a page its address: the language's "hidden" menu, made when
     * there is none. No menu module shows it.
     *
     * @param string $languageTag
     * @return string The menu type, '' when it could not be made
     */
    protected function getAddressMenuType($languageTag) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $menuType = 'hidden-'.strtolower((string) $languageTag);

        $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__menu_types'))
            ->where($db->quoteName('menutype').' = '.$db->quote($menuType)));

        if ((int) $db->loadResult() === 0) {
            try {
                $table = \Joomla\CMS\Table\Table::getInstance('MenuType', 'Joomla\\CMS\\Table\\', array('dbo' => $db));
                $table->bind(array('id' => 0, 'menutype' => $menuType, 'title' => 'Hidden ('.$languageTag.')', 'description' => 'Addresses of ConfigBox pages; not displayed anywhere.', 'client_id' => 0));
                if (!$table->check() || !$table->store()) {
                    return '';
                }
            }
            catch (\Throwable $e) {
                return '';
            }
        }

        return $menuType;
    }

    /**
     * Stores a site menu item, its alias made from the title and numbered where the alias is taken.
     *
     * @param array  $fields Table fields (no alias)
     * @param string $title
     * @param string $fallbackAlias Where the title makes no alias
     * @return array ok (bool), id (int), message (string)
     */
    protected function storeSiteMenuItem(array $fields, $title, $fallbackAlias) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        $baseAlias = \Joomla\CMS\Filter\OutputFilter::stringURLSafe((string) $title);
        if ($baseAlias === '') {
            $baseAlias = $fallbackAlias;
        }

        $error = '';

        for ($attempt = 1; $attempt <= 10; $attempt++) {

            $table = \Joomla\CMS\Table\Table::getInstance('Menu', 'Joomla\\CMS\\Table\\', array('dbo' => $db));
            $table->setLocation(1, 'last-child');
            $table->bind($fields + array('title' => (string) $title, 'alias' => ($attempt === 1) ? $baseAlias : $baseAlias.'-'.$attempt));

            try {
                if ($table->check() && $table->store()) {
                    return array('ok' => true, 'id' => (int) $table->id, 'message' => '');
                }
                $error = (string) $table->getError();
            }
            catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return array('ok' => false, 'id' => 0, 'message' => $error);
    }

    /**
     * In the menu holding the language's Home item. An item for the page that sits in a menu nobody
     * sees (a "hidden" menu giving the page its address) is MOVED there instead - its address stays,
     * and the site gets no second item for the same page. Otherwise a new item, its alias made from
     * the title and numbered where the alias is taken.
     *
     * @see InterfaceKenedoPlatform::createStorefrontMenuItem()
     */
    public function createStorefrontMenuItem(array $page, $languageTag, $title) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        // The legal pages go into a menu in the footer (ConfigboxSetupMenu: 'menu' => 'legal'), the others into the main menu.
        $isLegal = (isset($page['menu']) && $page['menu'] === 'legal');
        $menuType = $isLegal ? $this->getLegalMenuType($languageTag, isset($page['menuTitle']) ? (string) $page['menuTitle'] : 'Legal') : $this->getMainMenuType($languageTag);

        if ($menuType === '') {
            return array('ok' => false, 'message' => $isLegal ? 'The footer menu for '.$languageTag.' could not be made.' : 'There is no menu with a Home item for '.$languageTag.'.');
        }

        if ($this->storefrontMenuItemExists($page, $languageTag)) {
            return array('ok' => true, 'message' => '');
        }

        // Access: 'all' (Public), 'signed_in' (Registered - Log out), 'guests' (Guest). An item that is
        // the page's address must stay Public: Joomla refuses an item's address to anybody outside its
        // level, and a signed-in customer sent to the sign-in page would get "not authorised".
        $levels = array('all' => 1, 'signed_in' => 2, 'guests' => 5);
        $levelTitles = array('signed_in' => 'Registered', 'guests' => 'Guest');
        $accessKey = isset($page['access']) ? (string) $page['access'] : 'all';
        $access = isset($levels[$accessKey]) ? $levels[$accessKey] : 1;

        if (isset($levelTitles[$accessKey])) {
            $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__viewlevels'))->where($db->quoteName('title').' = '.$db->quote($levelTitles[$accessKey])));
            $access = (int) $db->loadResult() ?: $access;
        }

        // A page for some people only (Approvals): the access level the store's setup made for them.
        if (!empty($page['accessLevelId'])) {
            $access = (int) $page['accessLevelId'];
        }

        // An entry for guests only (Sign in): the page's address must stay Public - a signed-in customer
        // sent to the sign-in page would get "not authorised" - so the main menu gets a "Menu Item
        // Alias" with the Guest level, pointing at the Public item that gives the page its address (in
        // a hidden menu, made where there is none). Signed in, nobody sees "Sign in" in the menu.
        $hostPageKey = isset($page['hostPage']) ? (string) $page['hostPage'] : '';
        if ($accessKey === 'guests' && $hostPageKey !== 'logout') {
            return $this->createGuestMenuAlias($page, $languageTag, $title, $menuType, $access);
        }

        // An item nobody sees: moved into the main menu.
        foreach ($this->findMenuItemsForPage($page, $languageTag) as $item) {

            if ((string) $item->language !== (string) $languageTag) {
                continue;
            }

            $db->setQuery($db->getQuery(true)->update($db->quoteName('#__menu'))
                ->set($db->quoteName('menutype').' = '.$db->quote($menuType))
                ->where($db->quoteName('id').' = '.(int) $item->id));
            $db->execute();

            // To the end of the menu, after what the site has there already.
            try {
                $table = \Joomla\CMS\Table\Table::getInstance('Menu', 'Joomla\\CMS\\Table\\', array('dbo' => $db));
                $table->moveByReference(1, 'last-child', (int) $item->id);
            }
            catch (\Throwable $e) {
                // Where it sits is cosmetic.
            }

            return array('ok' => true, 'message' => '');
        }

        $hostPage = isset($page['hostPage']) ? (string) $page['hostPage'] : '';

        if ($hostPage === 'logout') {
            $link = 'index.php?option=com_users&view=login&layout=logout&task=user.menulogout';
        }
        elseif ($hostPage === 'login') {
            $link = 'index.php?option=com_users&view=login';
        }
        else {
            $link = (string) $page['link'];
        }

        parse_str((string) parse_url($link, PHP_URL_QUERY), $linkQuery);
        $element = isset($linkQuery['option']) ? (string) $linkQuery['option'] : 'com_configbox';

        $db->setQuery($db->getQuery(true)->select($db->quoteName('extension_id'))->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type').' = '.$db->quote('component'))
            ->where($db->quoteName('element').' = '.$db->quote($element)));
        $componentId = (int) $db->loadResult();

        $baseAlias = \Joomla\CMS\Filter\OutputFilter::stringURLSafe((string) $title);
        if ($baseAlias === '') {
            $baseAlias = preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $page['key']));
        }

        $error = '';

        for ($attempt = 1; $attempt <= 10; $attempt++) {

            $alias = ($attempt === 1) ? $baseAlias : $baseAlias.'-'.$attempt;

            $table = \Joomla\CMS\Table\Table::getInstance('Menu', 'Joomla\\CMS\\Table\\', array('dbo' => $db));
            $table->setLocation(1, 'last-child');

            $table->bind(array(
                'title' => (string) $title, 'alias' => $alias, 'note' => 'configbox-setup', 'menutype' => $menuType, 'type' => 'component',
                'link' => $link, 'component_id' => $componentId, 'published' => 1, 'parent_id' => 1, 'level' => 1, 'home' => 0,
                'language' => (string) $languageTag, 'access' => $access, 'client_id' => 0, 'params' => '{}', 'img' => '', 'browserNav' => 0,
            ));

            try {
                if ($table->check() && $table->store()) {
                    return array('ok' => true, 'message' => '');
                }
                $error = (string) $table->getError();
            }
            catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        KLog::log('Could not create the menu item '.$title.' ('.$languageTag.'): '.$error, 'error');

        return array('ok' => false, 'message' => $error);
    }

    /**
     * The guests-only menu entry of createStorefrontMenuItem(): a "Menu Item Alias" in the main menu
     * pointing at the Public item that is the page's address.
     *
     * @param array  $page
     * @param string $languageTag
     * @param string $title
     * @param string $menuType The main menu
     * @param int    $access   The Guest level
     * @return array ok, message
     */
    protected function createGuestMenuAlias(array $page, $languageTag, $title, $menuType, $access) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $shown = $this->getShownMenuTypes();
        $target = null;

        foreach ($this->findMenuItemsForPage($page, $languageTag) as $item) {
            if ($target === null || ((string) $item->language === (string) $languageTag && (string) $target->language !== (string) $languageTag)) {
                $target = $item;
            }
        }

        $targetId = $target ? (int) $target->id : 0;

        // The Public address item shown in a menu (an earlier version put it there): into the hidden
        // menu - the alias below takes its place, for guests only.
        if ($target && (int) $target->access === 1 && in_array((string) $target->menutype, $shown, true)) {

            $addressMenu = $this->getAddressMenuType($languageTag);

            if ($addressMenu !== '') {
                $db->setQuery($db->getQuery(true)->update($db->quoteName('#__menu'))
                    ->set($db->quoteName('menutype').' = '.$db->quote($addressMenu))
                    ->where($db->quoteName('id').' = '.$targetId));
                $db->execute();

                try {
                    $table = \Joomla\CMS\Table\Table::getInstance('Menu', 'Joomla\\CMS\\Table\\', array('dbo' => $db));
                    $table->moveByReference(1, 'last-child', $targetId);
                }
                catch (\Throwable $e) {
                    // Where it sits is cosmetic.
                }
            }
        }

        if ($targetId === 0) {

            $addressMenu = $this->getAddressMenuType($languageTag);
            if ($addressMenu === '') {
                return array('ok' => false, 'message' => 'Could not make the hidden menu for '.$languageTag.'.');
            }

            $link = (isset($page['hostPage']) && $page['hostPage'] === 'login') ? 'index.php?option=com_users&view=login' : (string) $page['link'];
            parse_str((string) parse_url($link, PHP_URL_QUERY), $linkQuery);
            $element = isset($linkQuery['option']) ? (string) $linkQuery['option'] : 'com_configbox';

            $db->setQuery($db->getQuery(true)->select($db->quoteName('extension_id'))->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type').' = '.$db->quote('component'))
                ->where($db->quoteName('element').' = '.$db->quote($element)));

            $address = $this->storeSiteMenuItem(array(
                'note' => 'configbox-setup', 'menutype' => $addressMenu, 'type' => 'component', 'link' => $link,
                'component_id' => (int) $db->loadResult(), 'published' => 1, 'parent_id' => 1, 'level' => 1, 'home' => 0,
                'language' => (string) $languageTag, 'access' => 1, 'client_id' => 0, 'params' => '{}', 'img' => '', 'browserNav' => 0,
            ), $title, preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $page['key'])));

            if (!$address['ok']) {
                KLog::log('Could not create the menu item '.$title.' ('.$languageTag.'): '.$address['message'], 'error');
                return array('ok' => false, 'message' => $address['message']);
            }

            $targetId = $address['id'];
        }
        elseif ($this->findShownAliasItemId($targetId, $shown)) {
            return array('ok' => true, 'message' => '');
        }

        $alias = $this->storeSiteMenuItem(array(
            'note' => 'configbox-setup', 'menutype' => $menuType, 'type' => 'alias', 'link' => 'index.php?Itemid=',
            'component_id' => 0, 'published' => 1, 'parent_id' => 1, 'level' => 1, 'home' => 0,
            'language' => (string) $languageTag, 'access' => (int) $access, 'client_id' => 0, 'img' => '', 'browserNav' => 0,
            'params' => json_encode(array('aliasoptions' => (string) $targetId, 'alias_redirect' => 0, 'menu_text' => 1, 'menu_show' => 1)),
        ), $title, preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $page['key'])).'-guests');

        if (!$alias['ok']) {
            KLog::log('Could not create the menu item '.$title.' ('.$languageTag.'): '.$alias['message'], 'error');
            return array('ok' => false, 'message' => $alias['message']);
        }

        return array('ok' => true, 'message' => '');
    }

    // ================================================================================================
    // Account security: Joomla's own multi-factor authentication and passkeys
    // @see InterfaceKenedoPlatform::getAccountSecuritySupport()
    // @see docs/technical/com_configbox_account_security.md
    //
    // Nothing here keeps a factor of its own. Authenticator apps and backup codes are #__user_mfa
    // records (com_users' MfaTable encrypts their options with the site's secret, its
    // BackupcodesModel makes and uses up the codes, the multifactorauth plugins check them through
    // the onUserMultifactorValidate event), passkeys are plg_system_webauthn's #__webauthn_credentials
    // (its Authentication helper makes the challenges and checks the answers). So a factor set up on
    // ConfigBox's page is asked for by Joomla's login too, and the other way round.
    //
    // Joomla's login asks for the second step when the user has an #__user_mfa record of an enabled
    // method; signing in with a passkey is a "silent" login it does not ask again after. ConfigBox
    // applies the same two rules (needsSecondSignInStep(), and a passkey sign-in counts as both steps).
    // ================================================================================================

    /** Prefix of a factor id that is an #__user_mfa record */
    const FACTOR_PREFIX_MFA = 'mfa:';

    /** Prefix of a factor id that is a passkey (#__webauthn_credentials.id follows) */
    const FACTOR_PREFIX_PASSKEY = 'passkey:';

    /**
     * @see InterfaceKenedoPlatform::getAccountSecuritySupport()
     * @return array
     */
    public function getAccountSecuritySupport() {

        $methods = $this->getEnabledMfaMethodNames();

        return array(
            'secondFactor' => in_array('totp', $methods, true),
            'passkeys' => PluginHelper::isEnabled('system', 'webauthn'),
        );
    }

    /**
     * @see InterfaceKenedoPlatform::getSignInFactors()
     * @param int $platformUserId
     * @return array[]
     */
    public function getSignInFactors($platformUserId) {

        $platformUserId = (int) $platformUserId;
        $factors = array();

        if (!$platformUserId) {
            return $factors;
        }

        $checkedHere = array('totp', 'backupcodes');

        foreach ($this->getMfaRecords($platformUserId) as $record) {

            $isBackupCodes = ($record->method === 'backupcodes');
            $remaining = null;

            if ($isBackupCodes) {
                $codes = is_array($record->options) ? $record->options : array();
                $remaining = count(array_filter($codes, function($code) { return (string) $code !== ''; }));
            }

            $factors[] = array(
                'id' => self::FACTOR_PREFIX_MFA.(int) $record->id,
                'kind' => $isBackupCodes ? 'backup_codes' : (($record->method === 'totp') ? 'authenticator' : 'other'),
                'method' => (string) $record->method,
                'title' => (string) $record->title,
                'createdAt' => $this->toUtcString($record->created_on),
                'lastUsedAt' => $this->toUtcString($record->last_used),
                'remaining' => $remaining,
                'checkedHere' => in_array($record->method, $checkedHere, true),
            );
        }

        foreach ($this->getPasskeyRows($platformUserId) as $row) {
            $factors[] = array(
                'id' => self::FACTOR_PREFIX_PASSKEY.$row->id,
                'kind' => 'passkey',
                'method' => 'passkey',
                'title' => (string) $row->label,
                'createdAt' => '',
                'lastUsedAt' => '',
                'remaining' => null,
                'checkedHere' => true,
            );
        }

        return $factors;
    }

    /**
     * Joomla's rule (MultiFactorAuthenticationHandler::isMultiFactorAuthenticationPending()): a
     * record of a method that is switched on. Backup codes alone do not count.
     *
     * @see InterfaceKenedoPlatform::needsSecondSignInStep()
     * @param int $platformUserId
     * @return bool
     */
    public function needsSecondSignInStep($platformUserId) {

        $methods = $this->getEnabledMfaMethodNames();

        foreach ($this->getMfaRecords((int) $platformUserId) as $record) {
            if ($record->method !== 'backupcodes' && in_array($record->method, $methods, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The secret waits in Joomla's session under the key com_users' own setup page uses, as Joomla's
     * TOTP plugin keeps it (onUserMultifactorGetSetup).
     *
     * @see InterfaceKenedoPlatform::startAuthenticatorSetup()
     * @param int    $platformUserId
     * @param string $accountLabel
     * @param string $issuer
     * @return array
     */
    public function startAuthenticatorSetup($platformUserId, $accountLabel, $issuer) {

        $session = $this->getJApplication()->getSession();
        $secret = (string) $session->get('com_users.totp.key', '');

        if ($secret === '') {
            $secret = (new \Joomla\CMS\Encrypt\Totp())->generateSecret();
            $session->set('com_users.totp.key', $secret);
        }

        $issuer = trim(str_replace(':', ' ', (string) $issuer));
        $label = trim(str_replace(':', ' ', (string) $accountLabel));
        $path = ($issuer !== '') ? rawurlencode($issuer).':'.rawurlencode($label) : rawurlencode($label);
        $uri = 'otpauth://totp/'.$path.'?secret='.rawurlencode($secret).(($issuer !== '') ? '&issuer='.rawurlencode($issuer) : '');

        return array('secret' => $secret, 'uri' => $uri);
    }

    /**
     * Stores the app as com_users' MfaTable record of method `totp` - its store() encrypts the secret
     * and makes the user's backup codes when this is their first method.
     *
     * @see InterfaceKenedoPlatform::confirmAuthenticatorSetup()
     * @param int    $platformUserId
     * @param string $code
     * @param string $title
     * @return array
     */
    public function confirmAuthenticatorSetup($platformUserId, $code, $title) {

        $answer = array('ok' => false, 'factorId' => '', 'backupCodes' => array(), 'message' => '');
        $platformUserId = (int) $platformUserId;
        $session = $this->getJApplication()->getSession();
        $secret = (string) $session->get('com_users.totp.key', '');
        $code = preg_replace('/\D/', '', (string) $code);

        if (!$platformUserId || $secret === '') {
            $answer['message'] = 'NO_SETUP';
            return $answer;
        }

        if (strlen($code) !== 6 || (new \Joomla\CMS\Encrypt\Totp())->checkCode($secret, $code) == false) {
            $answer['message'] = 'WRONG_CODE';
            return $answer;
        }

        try {
            $factory = $this->getComUsersFactory();
            $user = $this->loadJUser($platformUserId);
            $hadBackupCodes = ($factory->createModel('Backupcodes', 'Administrator')->getBackupCodesRecord($user) !== null);

            $record = $factory->createTable('Mfa', 'Administrator');
            $record->reset();
            $record->bind(array(
                'id' => null,
                'user_id' => $platformUserId,
                'title' => (trim((string) $title) !== '') ? mb_substr(trim((string) $title), 0, 180) : (class_exists('ConfigboxAccountSecurity') ? ConfigboxAccountSecurity::getFactorKindLabel('authenticator') : 'Authenticator app'),
                'method' => 'totp',
                'default' => 0,
                'options' => array('key' => $secret),
            ));

            if ($record->store() == false) {
                $answer['message'] = 'STORE_FAILED';
                KLog::log('Could not store the authenticator app of user '.$platformUserId.': '.$record->getError(), 'error');
                return $answer;
            }

            $session->set('com_users.totp.key', null);

            $answer['ok'] = true;
            $answer['factorId'] = self::FACTOR_PREFIX_MFA.(int) $record->id;

            if (!$hadBackupCodes) {
                $codes = $factory->createModel('Backupcodes', 'Administrator')->getBackupCodes($user);
                $answer['backupCodes'] = array_values(array_filter(is_array($codes) ? $codes : array(), 'strlen'));
            }
        }
        catch (\Throwable $e) {
            KLog::log('Could not store the authenticator app of user '.$platformUserId.': '.$e->getMessage(), 'error');
            $answer['message'] = 'STORE_FAILED';
        }

        return $answer;
    }

    /**
     * @see InterfaceKenedoPlatform::createBackupCodes()
     * @param int $platformUserId
     * @return string[]
     */
    public function createBackupCodes($platformUserId) {

        $platformUserId = (int) $platformUserId;

        if (!$platformUserId) {
            return array();
        }

        $user = $this->loadJUser($platformUserId);
        $model = $this->getComUsersFactory()->createModel('Backupcodes', 'Administrator');
        $model->regenerateBackupCodes($user);

        $codes = $this->getComUsersFactory()->createModel('Backupcodes', 'Administrator')->getBackupCodes($user);

        return array_values(array_filter(is_array($codes) ? $codes : array(), 'strlen'));
    }

    /**
     * Authenticator codes go through Joomla's onUserMultifactorValidate event, record by record, as
     * com_users' captive page does; backup codes through its BackupcodesModel, which uses them up.
     *
     * @see InterfaceKenedoPlatform::checkSecondFactorCode()
     * @param int    $platformUserId
     * @param string $kind
     * @param string $code
     * @return bool
     */
    public function checkSecondFactorCode($platformUserId, $kind, $code) {

        $platformUserId = (int) $platformUserId;
        $code = preg_replace('/\D/', '', (string) $code);

        if (!$platformUserId) {
            return false;
        }

        $user = $this->loadJUser($platformUserId);
        $factory = $this->getComUsersFactory();

        if ($kind === 'backup_code') {

            // Eight digits, nothing else: BackupcodesModel::isBackupCode() compares with the used-up
            // codes too, which it keeps as empty strings - an empty code would match one of those.
            if (strlen($code) !== 8) {
                return false;
            }

            $model = $factory->createModel('Backupcodes', 'Administrator');

            if ($model->isBackupCode($code, $user) == false) {
                return false;
            }

            // Loaded AFTER the code was used up: storing a record loaded before would bring the
            // code back (see com_users' CaptiveController::validate()).
            $record = $model->getBackupCodesRecord($user);
            if ($record) {
                $this->markMfaRecordUsed($record);
            }

            return true;
        }

        if ($kind !== 'authenticator' || strlen($code) !== 6) {
            return false;
        }

        PluginHelper::importPlugin('multifactorauth');

        foreach ($this->getMfaRecords($platformUserId) as $record) {

            if ($record->method !== 'totp') {
                continue;
            }

            $event = new \Joomla\CMS\Event\MultiFactor\Validate($record, $user, $code);
            $results = $this->getJApplication()->getDispatcher()->dispatch($event->getName(), $event)->getArgument('result', array());

            if (in_array(true, (array) $results, true)) {
                $this->markMfaRecordUsed($record);
                return true;
            }
        }

        return false;
    }

    /**
     * @see InterfaceKenedoPlatform::removeSignInFactor()
     * @param int    $platformUserId
     * @param string $factorId
     * @return bool
     */
    public function removeSignInFactor($platformUserId, $factorId) {

        $platformUserId = (int) $platformUserId;
        $factorId = (string) $factorId;

        if (!$platformUserId) {
            return false;
        }

        if (strpos($factorId, self::FACTOR_PREFIX_MFA) === 0) {

            $record = $this->getComUsersFactory()->createTable('Mfa', 'Administrator');

            if ($record->load((int) substr($factorId, strlen(self::FACTOR_PREFIX_MFA))) == false || (int) $record->user_id !== $platformUserId || $record->method === 'backupcodes') {
                return false;
            }

            // MfaTable::delete() removes the backup codes too when this was the last method.
            return (bool) $record->delete();
        }

        if (strpos($factorId, self::FACTOR_PREFIX_PASSKEY) === 0) {

            $rowId = substr($factorId, strlen(self::FACTOR_PREFIX_PASSKEY));

            foreach ($this->getPasskeyRows($platformUserId) as $row) {
                if (hash_equals((string) $row->id, $rowId)) {
                    $this->getWebauthnHelper()->getCredentialsRepository()->remove(base64_decode($rowId));
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @see InterfaceKenedoPlatform::removeAllSignInFactors()
     * @param int $platformUserId
     * @return bool
     */
    public function removeAllSignInFactors($platformUserId) {

        $platformUserId = (int) $platformUserId;

        if (!$platformUserId) {
            return false;
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        try {
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__user_mfa'))
                ->where($db->quoteName('user_id').' = '.(int) $platformUserId);
            $db->setQuery($query)->execute();

            if (PluginHelper::isEnabled('system', 'webauthn')) {
                $handle = $this->getWebauthnHelper()->getCredentialsRepository()->getHandleFromUserId($platformUserId);
                $query = $db->getQuery(true)
                    ->delete($db->quoteName('#__webauthn_credentials'))
                    ->where($db->quoteName('user_id').' = '.$db->quote($handle));
                $db->setQuery($query)->execute();
            }
        }
        catch (\Throwable $e) {
            KLog::log('Could not remove the sign-in factors of user '.$platformUserId.': '.$e->getMessage(), 'error');
            return false;
        }

        return true;
    }

    /**
     * @see InterfaceKenedoPlatform::getPasskeyRegistrationOptions()
     * @param int $platformUserId
     * @return string
     */
    public function getPasskeyRegistrationOptions($platformUserId) {

        $platformUserId = (int) $platformUserId;

        // plg_system_webauthn registers for the user signed in to Joomla only.
        if (!$platformUserId || $platformUserId !== (int) $this->getUserId() || !PluginHelper::isEnabled('system', 'webauthn')) {
            return '';
        }

        $options = $this->getWebauthnHelper()->getPubKeyCreationOptions($this->loadJUser($platformUserId));

        return json_encode($options, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @see InterfaceKenedoPlatform::savePasskey()
     * @param int    $platformUserId
     * @param string $response
     * @param string $title
     * @return array
     */
    public function savePasskey($platformUserId, $response, $title) {

        $answer = array('ok' => false, 'factorId' => '', 'message' => '');
        $platformUserId = (int) $platformUserId;
        $session = $this->getJApplication()->getSession();

        if (!$platformUserId || $platformUserId !== (int) $this->getUserId() || !PluginHelper::isEnabled('system', 'webauthn')) {
            $answer['message'] = 'NOT_SIGNED_IN';
            return $answer;
        }

        try {
            $helper = $this->getWebauthnHelper();
            $source = $helper->validateAttestationResponse((string) $response);
            $repository = $helper->getCredentialsRepository();
            $repository->saveCredentialSource($source);

            $credentialId = $source->getPublicKeyCredentialId();

            // Always our label: without one plg_system_webauthn keeps its default, a key of its administrator
            // language file that the site never loads (PLG_SYSTEM_WEBAUTHN_LBL_DEFAULT_AUTHENTICATOR_LABEL)
            $label = trim((string) $title);
            if ($label === '' && class_exists('ConfigboxAccountSecurity')) {
                $label = ConfigboxAccountSecurity::getDefaultPasskeyName();
            }
            if ($label !== '') {
                $repository->setLabel($credentialId, mb_substr($label, 0, 180));
            }

            $answer['ok'] = true;
            $answer['factorId'] = self::FACTOR_PREFIX_PASSKEY.base64_encode($credentialId);
        }
        catch (\Throwable $e) {
            KLog::log('Could not add a passkey for user '.$platformUserId.': '.$e->getMessage(), 'warning');
            $answer['message'] = 'NOT_ACCEPTED';
        }

        // As plg_system_webauthn does after every attempt.
        $session->set('plg_system_webauthn.registration_user_id', null);
        $session->set('plg_system_webauthn.publicKeyCredentialCreationOptions', null);

        return $answer;
    }

    /**
     * @see InterfaceKenedoPlatform::renamePasskey()
     * @param int    $platformUserId
     * @param string $factorId
     * @param string $title
     * @return bool
     */
    public function renamePasskey($platformUserId, $factorId, $title) {

        $title = trim((string) $title);
        $factorId = (string) $factorId;

        if ($title === '' || strpos($factorId, self::FACTOR_PREFIX_PASSKEY) !== 0) {
            return false;
        }

        $rowId = substr($factorId, strlen(self::FACTOR_PREFIX_PASSKEY));

        foreach ($this->getPasskeyRows((int) $platformUserId) as $row) {
            if (hash_equals((string) $row->id, $rowId)) {
                $this->getWebauthnHelper()->getCredentialsRepository()->setLabel(base64_decode($rowId), mb_substr($title, 0, 180));
                return true;
            }
        }

        return false;
    }

    /**
     * @see InterfaceKenedoPlatform::getPasskeySignInOptions()
     * @param int $platformUserId
     * @return string
     */
    public function getPasskeySignInOptions($platformUserId) {

        $platformUserId = (int) $platformUserId;

        if (!$platformUserId || !PluginHelper::isEnabled('system', 'webauthn') || !$this->getPasskeyRows($platformUserId)) {
            return '';
        }

        $options = $this->getWebauthnHelper()->getPubkeyRequestOptions($this->loadJUser($platformUserId));

        return $options ? json_encode($options, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
    }

    /**
     * The same checks as plg_system_webauthn's own passkey login (AjaxHandlerLogin): the answer
     * signed the challenge of this session, with a passkey of this user's.
     *
     * @see InterfaceKenedoPlatform::checkPasskeySignIn()
     * @param int    $platformUserId
     * @param string $response
     * @return bool
     */
    public function checkPasskeySignIn($platformUserId, $response) {

        $platformUserId = (int) $platformUserId;
        $session = $this->getJApplication()->getSession();

        if (!$platformUserId || !PluginHelper::isEnabled('system', 'webauthn')) {
            return false;
        }

        $passed = false;

        try {
            $helper = $this->getWebauthnHelper();
            $user = $this->loadJUser($platformUserId);
            $source = $helper->validateAssertionResponse((string) $response, $user);
            $handle = $helper->getCredentialsRepository()->getHandleFromUserId($platformUserId);
            $passed = ($source && hash_equals($handle, (string) $source->getUserHandle()));
        }
        catch (\Throwable $e) {
            KLog::log('A passkey sign-in of user '.$platformUserId.' was refused: '.$e->getMessage(), 'warning');
        }

        $session->set('plg_system_webauthn.publicKeyCredentialRequestOptions', null);

        return $passed;
    }

    /**
     * Joomla asks every signed-in user with a factor for the second step on its captive page until
     * the session flag com_users.mfa_checked is set (its user plugin clears it on every login).
     *
     * @see InterfaceKenedoPlatform::confirmSecondSignInStep()
     */
    public function confirmSecondSignInStep() {
        $session = $this->getJApplication()->getSession();
        $session->set('com_users.mfa_checked', 1);
        $session->set('com_users.mandatory_mfa_setup', 0);
    }

    /**
     * com_users' captive page, which Joomla keeps a user on until they pass.
     *
     * @see InterfaceKenedoPlatform::getSecondSignInStepUrl()
     * @param string $returnUrl
     * @return string
     */
    public function getSecondSignInStepUrl($returnUrl) {

        if ($returnUrl !== '' && Uri::isInternal($returnUrl)) {
            $this->getJApplication()->getSession()->set('com_users.return_url', $returnUrl);
        }

        return Route::_('index.php?option=com_users&view=captive', false);
    }

    /**
     * @return string[] Names of the multifactorauth methods switched on (backupcodes is not one)
     */
    protected function getEnabledMfaMethodNames() {

        try {
            return array_values(array_map('strval', array_keys(\Joomla\Component\Users\Administrator\Helper\Mfa::getMfaMethods())));
        }
        catch (\Throwable $e) {
            return array();
        }
    }

    /**
     * @param int $platformUserId
     * @return \Joomla\Component\Users\Administrator\Table\MfaTable[] With options decrypted
     */
    protected function getMfaRecords($platformUserId) {

        if (!$platformUserId) {
            return array();
        }

        try {
            return array_values(\Joomla\Component\Users\Administrator\Helper\Mfa::getUserMfaRecords((int) $platformUserId));
        }
        catch (\Throwable $e) {
            KLog::log('Could not read the MFA records of user '.$platformUserId.': '.$e->getMessage(), 'error');
            return array();
        }
    }

    /**
     * @param int $platformUserId
     * @return object[] id, label - the user's rows of #__webauthn_credentials (credential left out)
     */
    protected function getPasskeyRows($platformUserId) {

        if (!$platformUserId || !PluginHelper::isEnabled('system', 'webauthn')) {
            return array();
        }

        try {
            $handle = $this->getWebauthnHelper()->getCredentialsRepository()->getHandleFromUserId((int) $platformUserId);
            $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select(array($db->quoteName('id'), $db->quoteName('label')))
                ->from($db->quoteName('#__webauthn_credentials'))
                ->where($db->quoteName('user_id').' = '.$db->quote($handle))
                ->order($db->quoteName('label'));
            return $db->setQuery($query)->loadObjectList() ?: array();
        }
        catch (\Throwable $e) {
            KLog::log('Could not read the passkeys of user '.$platformUserId.': '.$e->getMessage(), 'error');
            return array();
        }
    }

    /**
     * Updates the record's last use, and clears the failed tries as com_users' captive page does.
     *
     * @param \Joomla\Component\Users\Administrator\Table\MfaTable $record
     */
    protected function markMfaRecordUsed($record) {
        try {
            $record->last_used = \Joomla\CMS\Date\Date::getInstance()->toSql();
            $record->tries = 0;
            $record->last_try = null;
            $record->store();
        }
        catch (\Throwable $e) {
            KLog::log('Could not update the last use of MFA record '.$record->id.': '.$e->getMessage(), 'warning');
        }
    }

    /**
     * @return \Joomla\CMS\MVC\Factory\MVCFactoryInterface com_users' (administrator models and tables)
     */
    protected function getComUsersFactory() {
        return $this->getJApplication()->bootComponent('com_users')->getMVCFactory();
    }

    /**
     * @return \Joomla\Plugin\System\Webauthn\Authentication plg_system_webauthn's helper
     */
    protected function getWebauthnHelper() {
        return $this->getJApplication()->bootPlugin('webauthn', 'system')->getAuthenticationHelper();
    }

    /**
     * @param int $platformUserId
     * @return User
     */
    protected function loadJUser($platformUserId) {
        return Factory::getContainer()->get(\Joomla\CMS\User\UserFactoryInterface::class)->loadUserById((int) $platformUserId);
    }

    /**
     * @param string|null $sqlDate
     * @return string 'Y-m-d H:i:s' or '' for none
     */
    protected function toUtcString($sqlDate) {
        $sqlDate = (string) $sqlDate;
        return ($sqlDate === '' || strpos($sqlDate, '0000') === 0) ? '' : substr($sqlDate, 0, 19);
    }

    // ================================================================================================
    // Approvals: the permission for any account, who holds it, access levels, accounts by address.
    // Optional platform methods - ConfigBox asks through method_exists, so a platform without them
    // simply has no accounts to offer. @see docs/technical/com_configbox_approvals.md
    // ================================================================================================

    /**
     * Whether an account holds a component permission (configbox.<capability>) - any account, signed
     * in to the administrator or only to the website (an approver who never sees the back office).
     * The same rules as canBackOfficeUser(): a Super User has all; while nobody ever decided the
     * permission, whoever can manage ConfigBox has it.
     *
     * @param string          $capability
     * @param int|string|null $platformUserId NULL for the current user
     * @return bool
     */
    public function canPlatformUser($capability, $platformUserId = NULL) {
        return $this->canBackOfficeUser($capability, $platformUserId);
    }

    /**
     * @param string $capability
     * @return int[] The groups whose members hold the permission (inherited ones included)
     */
    protected function getGroupIdsWithCapability($capability) {

        $action = 'configbox.'.preg_replace('/[^a-z0-9_]/', '', strtolower((string) $capability));
        $decided = $this->backOfficeActionWasEverDecided($action);

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__usergroups')));

        $groupIds = array();

        foreach ((array) $db->loadColumn() as $groupId) {
            $groupId = (int) $groupId;
            if (\Joomla\CMS\Access\Access::checkGroup($groupId, 'core.admin')
                || \Joomla\CMS\Access\Access::checkGroup($groupId, $decided ? $action : 'core.manage', 'com_configbox')) {
                $groupIds[] = $groupId;
            }
        }

        return $groupIds;
    }

    /**
     * @param string $capability
     * @return object[] The unblocked accounts that hold the permission: id, name, email
     */
    public function getPlatformUsersWithCapability($capability) {

        $groupIds = $this->getGroupIdsWithCapability($capability);

        if (!$groupIds) {
            return array();
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)
            ->select('DISTINCT '.implode(', ', $db->quoteName(array('u.id', 'u.name', 'u.email'))))
            ->from($db->quoteName('#__users', 'u'))
            ->join('INNER', $db->quoteName('#__user_usergroup_map', 'm').' ON '.$db->quoteName('m.user_id').' = '.$db->quoteName('u.id'))
            ->where($db->quoteName('m.group_id').' IN ('.implode(',', array_map('intval', $groupIds)).')')
            ->where($db->quoteName('u.block').' = 0')
            ->order($db->quoteName('u.name')));

        $users = array();

        foreach ((array) $db->loadObjectList() as $row) {
            // A user denied the permission in another of their groups does not hold it.
            if ($this->canBackOfficeUser($capability, (int) $row->id)) {
                $users[] = (object) array('id' => (int) $row->id, 'name' => (string) $row->name, 'email' => (string) $row->email);
            }
        }

        return $users;
    }

    /**
     * @param int|string $groupId
     * @return int[] The group's members and those of the groups below it
     */
    public function getPlatformGroupMemberIds($groupId) {

        if (!(int) $groupId) {
            return array();
        }

        return array_values(array_unique(array_map('intval', (array) \Joomla\CMS\Access\Access::getUsersByGroup((int) $groupId, true))));
    }

    /**
     * @param int|string $platformUserId
     * @return array|null id, name, email, username, language (the account's site language, '' for the
     *                    site's default), blocked
     */
    public function getPlatformUserContact($platformUserId) {

        if (!(int) $platformUserId) {
            return null;
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'name', 'username', 'email', 'block', 'params')))->from($db->quoteName('#__users'))->where($db->quoteName('id').' = '.(int) $platformUserId));
        $row = $db->loadObject();

        if (!$row) {
            return null;
        }

        $params = json_decode((string) $row->params, true);

        return array(
            'id'       => (int) $row->id,
            'name'     => (string) $row->name,
            'username' => (string) $row->username,
            'email'    => (string) $row->email,
            'language' => (is_array($params) && !empty($params['language'])) ? (string) $params['language'] : '',
            'blocked'  => ((int) $row->block === 1),
        );
    }

    /**
     * When the account was made and when it last signed in (the setup assistant's accounts in no group).
     *
     * @param int|string $platformUserId
     * @return array|null registered, lastVisit - UTC 'Y-m-d H:i:s', '' where the site does not know;
     *                    lastVisitKnown - true: an empty lastVisit means never signed in
     */
    public function getPlatformUserDates($platformUserId) {

        if (!(int) $platformUserId) {
            return null;
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('registerDate', 'lastvisitDate')))->from($db->quoteName('#__users'))->where($db->quoteName('id').' = '.(int) $platformUserId));
        $row = $db->loadObject();

        if (!$row) {
            return null;
        }

        $clean = function ($value) {
            $value = (string) $value;
            return ($value === '' || strpos($value, '0000-00-00') === 0) ? '' : $value;
        };

        return array('registered' => $clean($row->registerDate), 'lastVisit' => $clean($row->lastvisitDate), 'lastVisitKnown' => true);
    }

    /**
     * @param string $email
     * @return int The account with that address, 0 for none
     */
    public function getPlatformUserIdByEmail($email) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__users'))
            ->where('LOWER('.$db->quoteName('email').') = '.$db->quote(strtolower(trim((string) $email))))->order($db->quoteName('id')), 0, 1);

        return (int) $db->loadResult();
    }

    /**
     * For the shared sample data (ConfigboxSampleDataHelper::renameFormerAddresses(); optional, found with
     * method_exists()): a demo person's account moves from a made-up address to their own. The user name goes
     * along where it was the address (the seeder's accounts sign in with it).
     *
     * @param int    $platformUserId
     * @param string $oldEmail
     * @param string $newEmail
     * @return bool true when the account has the new address now
     */
    public function sampleDataChangeUserEmail($platformUserId, $oldEmail, $newEmail) {

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery("UPDATE `#__users` SET `username` = IF(`username` = :oldName, :newName, `username`), `email` = :newEmail WHERE `id` = :id AND `email` = :oldEmail",
            array('oldName' => (string) $oldEmail, 'newName' => (string) $newEmail, 'newEmail' => (string) $newEmail, 'oldEmail' => (string) $oldEmail, 'id' => (int) $platformUserId));
        $db->query();

        $db->setPreparedQuery("SELECT `email` FROM `#__users` WHERE `id` = :id", array('id' => (int) $platformUserId));

        return (string) $db->loadResult() === (string) $newEmail;
    }

    /**
     * The site's unblocked accounts whose name, user name or e-mail address contains the term - for
     * the pickers of Settings › Approvals and the setup assistant. An empty term gives the first ones
     * by name.
     *
     * @param string $term
     * @param int    $limit
     * @return object[] id, name, email - by name
     */
    public function searchPlatformUsers($term, $limit = 30) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(array('id', 'name', 'email')))
            ->from($db->quoteName('#__users'))
            ->where($db->quoteName('block').' = 0')
            ->order($db->quoteName('name'));

        $term = trim((string) $term);

        if ($term !== '') {
            $like = $db->quote('%'.$db->escape($term, true).'%', false);
            $query->where('('.$db->quoteName('name').' LIKE '.$like.' OR '.$db->quoteName('username').' LIKE '.$like.' OR '.$db->quoteName('email').' LIKE '.$like.')');
        }

        $db->setQuery($query, 0, max(1, (int) $limit));

        $out = array();

        foreach ((array) $db->loadObjectList() as $row) {
            $out[] = (object) array('id' => (int) $row->id, 'name' => (string) $row->name, 'email' => (string) $row->email);
        }

        return $out;
    }

    /**
     * @param int|string $platformUserId
     * @return bool Whether the account may log in to the administrator or administer the site - the
     *              accounts the group backfill never touches
     */
    public function isPlatformBackOfficeUser($platformUserId) {

        $jUser = \Joomla\CMS\Factory::getContainer()->get(\Joomla\CMS\User\UserFactoryInterface::class)->loadUserById((int) $platformUserId);

        if (!$jUser || !$jUser->id) {
            return false;
        }

        return ($jUser->authorise('core.admin') === true || $jUser->authorise('core.login.admin') === true);
    }

    /**
     * @return int[] Every account of the site
     */
    public function listPlatformUserIds() {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__users'))->order($db->quoteName('id')));

        return array_map('intval', (array) $db->loadColumn());
    }

    /**
     * Gives a permission to groups once, when it is new: while nobody ever decided it, every group
     * that can manage ConfigBox and is no Super User group gets it (the topmost of them - the others
     * inherit), regional sales managers' groups included (they decide their own partners' approvals).
     * The groups named get it in any case, unless a rule about them is there already.
     *
     * @param string $capability
     * @param int[]  $groupIds
     * @return string[] The titles of the groups given it now
     */
    public function seedCapability($capability, array $groupIds = array()) {

        $action = 'configbox.'.preg_replace('/[^a-z0-9_]/', '', strtolower((string) $capability));

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'rules')))->from($db->quoteName('#__assets'))->where($db->quoteName('name').' = '.$db->quote('com_configbox')));
        $asset = $db->loadObject();

        if (!$asset) {
            return array();
        }

        $rules = json_decode((string) $asset->rules, true);
        $rules = is_array($rules) ? $rules : array();
        $isNew = !array_key_exists($action, $rules);
        $rules[$action] = (isset($rules[$action]) && is_array($rules[$action])) ? $rules[$action] : array();

        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'parent_id', 'title')))->from($db->quoteName('#__usergroups'))->order($db->quoteName('lft')));
        $groups = (array) $db->loadObjectList('id');
        $granted = array();

        if ($isNew) {
            $allowed = array();
            foreach ($groups as $group) {
                $groupId = (int) $group->id;
                if (\Joomla\CMS\Access\Access::checkGroup($groupId, 'core.admin') || \Joomla\CMS\Access\Access::checkGroup($groupId, 'core.manage', 'com_configbox') == false) {
                    continue;
                }
                $allowed[$groupId] = true;
                if (!isset($allowed[(int) $group->parent_id])) {
                    $rules[$action][$groupId] = 1;
                    $granted[] = (string) $group->title;
                }
            }
        }

        foreach ($groupIds as $groupId) {
            $groupId = (int) $groupId;
            if ($groupId && isset($groups[$groupId]) && !array_key_exists((string) $groupId, $rules[$action]) && !array_key_exists($groupId, $rules[$action])) {
                $rules[$action][$groupId] = 1;
                $granted[] = (string) $groups[$groupId]->title;
            }
        }

        $db->setQuery($db->getQuery(true)->update($db->quoteName('#__assets'))
            ->set($db->quoteName('rules').' = '.$db->quote(json_encode($rules)))
            ->where($db->quoteName('id').' = '.(int) $asset->id));
        $db->execute();

        \Joomla\CMS\Access\Access::clearStatics();
        $this->componentRules = NULL;

        return array_values(array_unique($granted));
    }

    /**
     * Lets these groups sign in on the website (core.login.site on the site's root rules) - the
     * back-office groups of the setup sit under Public, which may not, and their members approve on
     * the storefront page Approvals too. A group the site has decided for already is left as it is.
     *
     * @param int[] $groupIds
     * @return string[] Titles of the groups that got it
     */
    public function grantSiteLogin(array $groupIds) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'rules')))->from($db->quoteName('#__assets'))->where($db->quoteName('parent_id').' = 0'));
        $root = $db->loadObject();

        if (!$root) {
            return array();
        }

        $rules = json_decode((string) $root->rules, true);
        $rules = is_array($rules) ? $rules : array();
        $rules['core.login.site'] = (isset($rules['core.login.site']) && is_array($rules['core.login.site'])) ? $rules['core.login.site'] : array();
        $granted = array();

        foreach ($groupIds as $groupId) {
            $groupId = (int) $groupId;
            if (!$groupId || array_key_exists((string) $groupId, $rules['core.login.site']) || \Joomla\CMS\Access\Access::checkGroup($groupId, 'core.login.site')) {
                continue;
            }
            $rules['core.login.site'][(string) $groupId] = 1;
            $db->setQuery($db->getQuery(true)->select($db->quoteName('title'))->from($db->quoteName('#__usergroups'))->where($db->quoteName('id').' = '.$groupId));
            $granted[] = (string) $db->loadResult();
        }

        if ($granted) {
            $db->setQuery($db->getQuery(true)->update($db->quoteName('#__assets'))
                ->set($db->quoteName('rules').' = '.$db->quote(json_encode($rules)))
                ->where($db->quoteName('id').' = '.(int) $root->id));
            $db->execute();
            \Joomla\CMS\Access\Access::clearStatics();
        }

        return $granted;
    }

    /**
     * @param string $capability
     * @return bool Whether any group of the site holds the permission (Super Users left out)
     */
    public function isCapabilityGrantedToAnyGroup($capability) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        foreach ($this->getGroupIdsWithCapability($capability) as $groupId) {
            if (\Joomla\CMS\Access\Access::checkGroup($groupId, 'core.admin') == false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Makes sure an access level of that title exists and holds these groups (and the Super Users).
     * One the store's setup made before is found by its id first - renamed or not.
     *
     * @param string $title
     * @param int[]  $groupIds
     * @param int    $knownLevelId
     * @return int The level's id, 0 when it could not be made
     */
    public function ensurePlatformAccessLevel($title, array $groupIds, $knownLevelId = 0) {

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $level = null;

        if ((int) $knownLevelId) {
            $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'rules')))->from($db->quoteName('#__viewlevels'))->where($db->quoteName('id').' = '.(int) $knownLevelId));
            $level = $db->loadObject();
        }

        if (!$level) {
            $db->setQuery($db->getQuery(true)->select($db->quoteName(array('id', 'rules')))->from($db->quoteName('#__viewlevels'))->where('LOWER('.$db->quoteName('title').') = '.$db->quote(mb_strtolower(trim((string) $title)))));
            $level = $db->loadObject();
        }

        // The Super Users see everything a level shows.
        $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__usergroups')));
        foreach ((array) $db->loadColumn() as $groupId) {
            if (\Joomla\CMS\Access\Access::checkGroup((int) $groupId, 'core.admin')) {
                $groupIds[] = (int) $groupId;
            }
        }

        $groupIds = array_values(array_unique(array_filter(array_map('intval', $groupIds))));

        if (!$level) {

            $table = new \Joomla\CMS\Table\ViewLevel($db);
            $table->title = (string) $title;
            $table->rules = json_encode($groupIds);

            try {
                if (!$table->check() || !$table->store()) {
                    KLog::log('Could not create the access level '.$title.': '.$table->getError(), 'error');
                    return 0;
                }
            }
            catch (\Throwable $e) {
                KLog::log('Could not create the access level '.$title.': '.$e->getMessage(), 'error');
                return 0;
            }

            return (int) $table->id;
        }

        $current = json_decode((string) $level->rules, true);
        $current = is_array($current) ? array_map('intval', $current) : array();
        $merged = array_values(array_unique(array_merge($current, $groupIds)));

        if (count($merged) !== count($current)) {
            $db->setQuery($db->getQuery(true)->update($db->quoteName('#__viewlevels'))
                ->set($db->quoteName('rules').' = '.$db->quote(json_encode($merged)))
                ->where($db->quoteName('id').' = '.(int) $level->id));
            $db->execute();
        }

        return (int) $level->id;
    }

    /**
     * @param int $levelId
     * @return string The access level's title, '' when there is none
     */
    public function getPlatformAccessLevelTitle($levelId) {

        if (!(int) $levelId) {
            return '';
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery($db->getQuery(true)->select($db->quoteName('title'))->from($db->quoteName('#__viewlevels'))->where($db->quoteName('id').' = '.(int) $levelId));

        return (string) $db->loadResult();
    }

}
