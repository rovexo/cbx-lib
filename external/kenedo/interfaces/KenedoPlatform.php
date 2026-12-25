<?php
interface InterfaceKenedoPlatform {

	/**
	 * @return KenedoDatabase or sub class
	 */
	public function &getDb();

	/**
	 * @return object 	stdClass object with members hostname (may contain port as hostname:port), username, password,
	 * 					database (schema name), prefix (table prefix)
	 */
	public function getDbConnectionData();

	/**
	 * Runs any platform-specific initialization code
	 * @return void
	 */
	public function initialize();

	/**
	 * Issues a redirect header (or if not possible adds a JS block redirecting the user)
	 * @param string $url
	 * @param int $httpCode
	 * @return void
	 */
	public function redirect($url, $httpCode = 303);

	/**
	 * Ends the current request, using whatever the host platform's own terminator is.
	 *
	 * Only for tasks that have already streamed a COMPLETE response nothing may be appended to — a
	 * file download, a payment-provider webhook reply. A task whose output is meant to be rendered by
	 * the platform must simply return instead; see KenedoController::sendJsonResponse().
	 *
	 * This is NOT a "cleaner exit": Joomla's Application::close() is literally exit($code), and the
	 * other hosts are the same. The point is that it is a SEAM. Platform-agnostic code stops
	 * hardcoding a PHP builtin, each host gets to use its own documented terminator, and a non-web
	 * context (the CLI commands, the MCP server) can override it so that ending a task does not kill
	 * a long-running process.
	 *
	 * @param int $code Process exit code.
	 * @return void
	 */
	public function endRequest($code = 0);

	/**
	 * Sets the HTTP status code of the response the host is about to send.
	 *
	 * Kenedo tasks echo into a buffer and the HOST owns the response, so PHP's own
	 * http_response_code() does not survive: Joomla emits its headers from the application object
	 * afterwards and overwrites it. (That is not theoretical - controllers/testautomation.php called
	 * http_response_code(403) for years and clients received 200.) Each platform therefore has to go
	 * through its own response object, which is what this method is for.
	 *
	 * Call it before writing the body. A platform that cannot set a status is free to no-op; callers
	 * must not depend on the status alone to convey a refusal that also matters semantically.
	 *
	 * @param int $code HTTP status code, e.g. 200, 400, 403, 404, 409, 422, 500.
	 * @return void
	 */
	public function setResponseStatus($code);

	/**
	 * Sets an arbitrary response header.
	 *
	 * The same problem as setResponseStatus(), for the same reason: the HOST owns the response, so a
	 * bare header() call can be replaced when the host emits its own. Each platform routes this
	 * through its own response object.
	 *
	 * This exists because some statuses are incomplete without a header. RFC 6750 requires a 401
	 * from a bearer-protected resource to carry `WWW-Authenticate`, so a client knows which scheme
	 * to retry with; RFC 9110 requires a 405 to carry `Allow`. A response missing them is not merely
	 * less helpful, it is non-conforming.
	 *
	 * Call it before writing the body. A platform that cannot set headers is free to no-op.
	 *
	 * @param string $name  Header name, e.g. 'WWW-Authenticate'
	 * @param string $value Header value
	 * @return void
	 */
	public function setResponseHeader($name, $value);

	/**
	 * Says that this answer holds something of the person who asked for it, so nothing may keep it and hand it to
	 * somebody else: no page cache of the host, no cache in front of the server. The component's entry file says so for
	 * every ConfigBox page before its controller runs. A controller whose answer is the same for everybody sets its own
	 * Cache-Control afterwards.
	 *
	 * @return void
	 */
	public function markResponsePrivate();

	/**
	 * Logs the current user out
	 * @return bool Success or failure
	 */
	public function logout();

	/**
	 * Authenticate a user (basically check if username and password is valid) - mind it does not log the user in
	 * @param string $username
	 * @param string $passwordClear
	 * @param string $secretKey
	 * @return bool Success or failure
	 */
	public function authenticate($username, $passwordClear, $secretKey = '');

	/**
	 * Login in a user with given user name
	 * @param string $username The platform username of the user
	 * @return bool Success or failure
	 */
	public function login($username);

	/**
	 * @return string Currently installed version of ConfigBox (mind it's the app, not the library)
	 */
	public function getApplicationVersion();

	public function sendSystemMessage($text, $type = NULL);
	public function getVersionShort();
	public function getDebug();
	/**
	 * @deprecated since 3.8.97 - use getSiteTimezoneName(). Kept for old callers; returns the same.
	 * @return string
	 */
	public function getConfigOffset();

	/**
	 * The website's own time zone, as the platform's configuration names it (Joomla: Global Configuration,
	 * Website Time Zone; WordPress: Settings, General, Timezone; Magento: general/locale/timezone of the
	 * current store; standalone: PHP's default zone).
	 *
	 * THE way to the site's zone: nothing outside platforms/ reads a platform's configuration, PHP's default
	 * zone or ini settings for it - every platform answers the same call.
	 *
	 * @return string IANA zone name (e.g. Europe/Vienna); 'UTC' when the platform names none or an invalid one
	 */
	public function getSiteTimezoneName();

	/**
	 * Whether the host's URL rewriting is switched on in its settings - what readable addresses such as
	 * /cbx-api/... need to reach the component (Joomla: Global Configuration > Use URL Rewriting;
	 * WordPress: any permalink structure but "Plain"; Magento: web/seo/use_rewrites). Only the SETTING:
	 * whether the web server rewrites too is answered by a request (ConfigboxUrlRewritingHelper).
	 *
	 * @return bool|null null when the platform has no such setting (it always routes)
	 */
	public function isUrlRewritingOn();

	/**
	 * The name the host knows the shop by - what the setup assistant proposes as the store's name while Store
	 * information has none (Joomla: Global Configuration > Site Name; WordPress: Settings > General > Site Title;
	 * Magento: Store Information > Store Name, else the store view's name).
	 *
	 * @return string '' when the host has none
	 */
	public function getSiteName();

	public function getMailerFromName();
	public function getMailerFromEmail();
	public function getTmpPath();
	public function getLogPath();
	public function getLanguageTag();
	public function getLanguageUrlCode($languageTag = NULL);
	public function getDocumentType();
	public function addScript($path, $type = "text/javascript", $defer = false, $async = false);
	public function addScriptDeclaration($js, $newTag = false, $toBody = false);
	public function addStylesheet($path, $type="text/css", $media = 'all');
	public function addStyleDeclaration($css);
	public function isAdminArea();
	public function isSiteArea();
	/**
	 * The resolved colour scheme for the admin area: 'light', 'dark', or 'auto' (follow the OS).
	 * ConfigBox's admin CSS is driven by the standard data-bs-theme attribute; this lets each host
	 * platform report its own admin light/dark preference so ConfigBox can align with it. Return
	 * 'auto' when the host provides no signal (ConfigBox then falls back to prefers-color-scheme).
	 * @return string One of 'light', 'dark', 'auto'.
	 */
	public function getAdminColorScheme();
	/**
	 * Full URLs of the host-adaptation stylesheets for the current request (see assets/css/hosts/).
	 * These files counter host CSS bleeding into ConfigBox output and adapt ConfigBox to the host's
	 * chrome. Each platform decides which files apply, keyed by platform, area (admin/site) and -
	 * where the host has interchangeable themes - the active theme (e.g. Joomla's admin template).
	 * Only stylesheets whose file exists get returned; KenedoPlatform::buildHostStyleSheetUrls()
	 * does the name-to-URL resolution. Return an empty array when nothing applies.
	 * @return string[] Full stylesheet URLs, in load order.
	 */
	public function getHostStyleSheetUrls();
	public function autoload($className, $classPath);
	public function processContentModifiers($text);
	public function triggerEvent($eventName, $data);
	public function raiseError($errorCode, $errorMessage);
	public function renderHtmlEditor($dataFieldKey, $content, $width, $height, $cols, $rows);
	public function sendEmail($from, $fromName, $recipient, $subject, $body, $isHtml = false, $cc = NULL, $bcc = NULL, $attachmentPath = NULL);
	public function getGeneratorTag();

	/**
	 * Adds a generator meta tag to the page's head, next to the host's own (which stays).
	 * @param string $string Plain text
	 * @see ConfigboxViewHelper::addGeneratorTag()
	 */
	public function setGeneratorTag($string);
	public function getUrlBase();
	public function getUrlBaseAssets();
	public function getDocumentBase();
	public function setDocumentBase($string);
	public function setDocumentMimeType($mime);
	public function getDocumentTitle();
	public function setDocumentTitle($string);
	/**
	 * Appends the current page to the host's own breadcrumb trail, where the host keeps one (Joomla's
	 * pathway, which its breadcrumbs module shows). A view that would otherwise draw a breadcrumb of
	 * its own draws none when this answers true - two trails on one page say the same thing twice.
	 *
	 * @param string $title The page's name in the trail
	 * @param string $url   Its address, '' for the current page (not linked)
	 * @return bool true when the host keeps the trail, false when the view has to draw its own
	 */
	public function addToHostBreadcrumb($title, $url = '');
	/**
	 * Whether a product list has a page of its own on the storefront, in the current language: a published
	 * menu item on Joomla, the list's published post on WordPress. Magento shows no ConfigBox lists.
	 *
	 * @param int $listId
	 * @return bool
	 */
	public function hasProductListPage($listId);
	/**
	 * Whether the website itself uses a word as an address, so that a ConfigBox record with it would not be
	 * reached: on WordPress a published page or post, or another record's hidden post. Asked when a product
	 * or a product list gets its URL segment; a taken word gets a number behind it (industry-2). ConfigBox's
	 * own words, products and lists are checked before (ConfigboxUrlSegmentHelper::getFreeSegment()).
	 *
	 * A host whose addresses cannot collide with ConfigBox's answers false: on Joomla ConfigBox's words
	 * stand behind a menu item.
	 *
	 * @param string $word        The URL segment, as it would be stored
	 * @param string $languageTag The language it is for (de-DE)
	 * @param string $recordType  'list' or 'product': what gets the word
	 * @param int    $recordId    Its id, 0 for a new one. What this record uses itself does not count.
	 * @return bool
	 */
	public function isAddressWordTaken($word, $languageTag, $recordType, $recordId);
	/**
	 * Names the one address of the page for search engines (<link rel="canonical">): the page also answers
	 * under others (a sort order, "Show more"). Nothing to do for a host that prints its own.
	 *
	 * @param string $url Absolute
	 */
	public function setCanonicalUrl($url);
	public function setMetaTag($tag,$content);
	public function isLoggedIn();
	public function getUserId();
	public function getUserName($userId = NULL);
	public function getUserFullName($userId = NULL);
	public function getUserPasswordEncoded($userId = NULL);
	public function getUserIdByUsername($username);
	/**
	 * The zone to show a platform user times in: their own (getUserOwnTimezoneName()), else the site's
	 * (getSiteTimezoneName()).
	 * @param int|null $userId Platform user id, NULL for the current user
	 * @return string IANA zone name
	 */
	public function getUserTimezoneName($userId = NULL);

	/**
	 * The zone the user chose in the platform's own account settings - and ONLY that: '' when they chose none.
	 * getUserTimezoneName() falls back to the site's zone, which hides "not set"; ConfigBox needs to know so a
	 * back-office user without a zone of their own gets the browser's zone before the store's.
	 * @param int|null $userId Platform user id, NULL for the current user
	 * @return string IANA zone name or ''
	 */
	public function getUserOwnTimezoneName($userId = NULL);

	public function registerUser($data,$groupIds = array());
	public function isAuthorized($task,$userId = NULL, $minGroupId = NULL);
	public function changeUserPassword($userId, $passwordClear);

	/**
	 * Sets the language a platform user sees the site in, where the platform keeps one per account (Joomla: the
	 * user's site language; WordPress: the user's locale). Nothing is changed where it already is that one.
	 * @param int $userId Platform user id
	 * @param string $languageTag e.g. de-DE
	 * @return bool|null true when it was changed, false when it already was that one, NULL where the platform
	 *          keeps no language per account, or none for that language (Magento keeps it as the customer's store view)
	 */
	public function setUserLanguage($userId, $languageTag);

	/**
	 * Hands ConfigBox products to the host's own site search, so that it re-reads them (or drops one that is no
	 * longer indexable: ConfigboxSearchIndexHelper::isIndexable()). Called once per request with every product the
	 * request changed (ConfigboxSearchIndexHelper::flushPendingUpdates()), and by a full run. The documents come from
	 * ConfigboxSearchIndexHelper::getDocument(); the platform only puts them where its search finds them.
	 * Joomla: the plg_finder_configbox Smart Search adapter; WordPress: the plugin's search.php; Magento: the module's
	 * Model\Search\SiteSearchAdapter (Magento's Catalog Search index).
	 * @param int[] $productIds ConfigBox product ids
	 * @return bool|null true when handed over, NULL where the platform has no site search adapter (or it is off)
	 */
	public function updateSearchIndex(array $productIds);
	public function passwordsMatch($passwordClear, $passwordEncrypted);
	public function getRootDirectory();
	public function getAppParameters();

    /**
     * Tells how to respond to an HTTP request
     * - 'view_only': Output only the content of the requested view (with nothing wrapping the output)
     * - 'in_html_doc': Output the view's content within a HTML doc (containing nothing but the view content and head data)
     * - 'in_platform_output': Output the view within the platform's output (as in along with the Joomla/WP/M1/M2 page)
     * @return string (view_only, in_html_doc, in_platform_output)
     */
	public function getOutputMode();
	public function renderOutput(&$output);

	public function getPasswordResetLink();
	public function getPlatformLoginLink();

	/**
	 * The platform's account-registration page, or '' when the platform offers none (or the store
	 * has registration switched off). What a sign-in note - or the product finder, on a store that
	 * configures for signed-in customers only - hands to a visitor who has no account yet.
	 * @return string
	 */
	public function getPlatformRegisterLink();

	/**
	 * Whether the HOST's cart is the cart - a configuration reaches it through the host's own
	 * add-to-cart (on Magento the product page's form, which the M2 module turns into a quote item
	 * carrying the configuration) and never through ConfigBox's cart task, whose cart page the
	 * host does not use. True on Magento; false on Joomla, WordPress and standalone, where
	 * ConfigBox's cart and checkout are the cart.
	 *
	 * Read by the chat advisor's add_to_cart tool: on a host-owned cart it validates and then has
	 * the panel submit the host's form, instead of finishing the position into ConfigBox's cart.
	 * @return bool
	 */
	public function hostOwnsCart();

	/**
	 * Whether the HOST runs checkout - payment, order numbers, order e-mails, invoices - so that
	 * ConfigBox's own checkout, payment and order-confirmation pages must not be offered. True on
	 * Magento, where an accepted Commerce 2 quote goes into Magento's cart and becomes a Magento
	 * order (cbx/docs/internal/specs/commerce2-sales-partners-on-magento-proposal.md); false on
	 * Joomla, WordPress and standalone.
	 *
	 * A different question from hostOwnsCart(), although both are true on the same platform today.
	 * Callers read it through ConfigboxCommerce2Settings::hostOwnsCheckout().
	 * @return bool
	 */
	public function hostOwnsCheckout();

	/**
	 * Whether the HOST has the shop's product lists and product pages, so that ConfigBox's own must not
	 * show a second set of them. True on Magento, whose catalogue sells the products and embeds the
	 * configurator in its product page; false on Joomla, WordPress and standalone.
	 *
	 * Everything that shows or links to ConfigBox's list or product page asks for the rule through
	 * ConfigboxStorefrontCatalogHelper (requireOwnProductPages(), getProductUrl(), getProductListUrl()).
	 * @return bool
	 */
	public function hostOwnsProductPages();

	/**
	 * Creates a host account (a customer login) for a person ConfigBox is about to know - a sales partner's
	 * applicant, a company's requester, an agent's owner, a partner's customer. Callers:
	 * docs/internal/specs/agentic-users-and-access-requests-proposal.md section 3.7 and
	 * commerce2-sales-partners-on-magento-proposal.md, "Identity details".
	 *
	 * The contract, on every platform:
	 * - No password goes in. The host sends its own set-password (welcome) e-mail, in $data['locale'] -
	 *   unless $data['sendHostMail'] is false: then the host sends nothing, because the caller sends a
	 *   mail of its own that carries the way in (an invitation: ConfigboxInvitationHelper). A host that
	 *   cannot create an account without its mail sends it anyway and says so with passwordSetByHost.
	 * - `passwordSetByHost` in the answer is true when the HOST gave the person the way to set their
	 *   password (its own mail with a set-password link). False means the caller has to: with
	 *   changeUserPassword(), or by pointing the person at the host's "forgot password" page.
	 * - Nobody is signed in, and no session of the new person is needed: callable from a page, an API
	 *   request or the console.
	 * - Never attaches to an existing account: an address that has one is refused as `email_taken`,
	 *   with that account's id in platformUserId so the caller can decide to link it, explicitly.
	 * - Does not create the ConfigBox customer record - that is the caller's job.
	 * - Never throws: a refusal is a result.
	 *
	 * @param array  $data    email (required), firstname, lastname, locale ('de-DE'; host default when
	 *                        empty), groupIds (host customer group ids; empty = host default), storeId
	 *                        (optional host store hint), sendHostMail (bool, default true: false asks the
	 *                        host not to send its own welcome / set-password e-mail)
	 * @param string $context partner_request | company_request | agent_access_request | partner_customer | invitation
	 * @return array{ok:bool, platformUserId:int, username:string, passwordSetByHost:bool, code:?string, message:string}
	 *               code on refusal: email_taken | email_invalid | refused_by_host | not_supported
	 */
	public function createPlatformUser(array $data, $context);

	/**
	 * Extra fields to post with the host's add-to-cart form when the chat advisor submits it, as
	 * name => value. What makes the host show its CART afterwards rather than bounce back to the
	 * product page: on Magento `in_cart=1` (the add controller's own switch - its default is to
	 * return to the referer, and the advisor has just told the visitor they are going to the
	 * cart). Empty where the host owns no cart.
	 * @return array<string, string>
	 */
	public function getHostCartSubmitFields();

	/**
	 * Returns a URI or URL from a standard Joomla non-SEF URI (index.php? followed by a query string)
	 * @param string $url
	 * @param bool $encode
	 * @param int $secure 0: (default) Use scheme used in the current request
	 *                    1: Use HTTPS
	 *                    2: Use HTTP
	 * @return string
	 */
	public function getRoute($url, $encode = true, $secure = NULL);

	/**
	 * Returns a clean, generic endpoint URL for making XHR/API calls to a ConfigBox
	 * controller task. On platforms that support it, the URL has the shape
	 * [host]/[frontname]/[controller]/[task] (e.g. Joomla with SEF on -> /cbx-api/cart/checkoutCart).
	 *
	 * The controller and task name always appear in the URL on every platform (as path
	 * segments where the platform supports SEF/pretty URLs, otherwise as query parameters).
	 *
	 * Falls back gracefully to the non-SEF query-string URL where pretty URLs are not
	 * available (e.g. Joomla with SEF turned off), so callers can rely on it unconditionally.
	 *
	 * @param string $controllerName Name of the ConfigBox controller to receive the call
	 * @param string $taskName Task name within the given controller
	 * @param bool $encode Whether to HTML-encode the URL (& -> &amp;), same meaning as getRoute()
	 * @return string
	 */
	public function getEndpointUrl($controllerName, $taskName, $encode = false);

	/**
	 * The URL where a visitor configures a product on THIS host - the page the configurator lives on.
	 *
	 * On Joomla, WordPress and the standalone platform that is ConfigBox's own configurator page,
	 * `index.php?option=com_configbox&view=configuratorpage&prod_id=..&page_id=..` through getRoute().
	 * On Magento the configurator is embedded in the host's product page (the module's
	 * catalog_product_view layout), so the platform resolves the Magento product mapped to the
	 * ConfigBox product (product attribute `configbox_product_id`) and returns THAT page's URL; only
	 * when no enabled, visible product is mapped does it fall back to the ConfigBox route.
	 *
	 * Anything that hands a visitor a link to configure a product - the product finder's catalog
	 * index, the product list, the product page - builds it here rather than through getRoute() with
	 * the configuratorpage query, or on Magento the visitor lands on a bare ConfigBox page instead of
	 * the product page the store actually sells from.
	 *
	 * @param int $productId ConfigBox product id
	 * @param int $pageId The configurator page to open; 0 for the product's first page
	 * @param bool $encode Whether to HTML-encode the URL (& -> &amp;), same meaning as getRoute()
	 * @return string
	 */
	public function getConfiguratorPageUrl($productId, $pageId = 0, $encode = false);

	/**
	 * Used only in Joomla. Returns the ID of the currency active menu item ID.
	 * @return int|null
	 */
	public function getActiveMenuItemId();

	/**
	 * @return object[]
	 */
	public function getLanguages();

	/**
	 * @return bool Indicates if it's technically possible to edit other users (e.g. is it possible to load a page with a user edit form)
	 */
	public function platformUserEditFormIsReachable();

	/**
	 * @return bool Indicates if the current user can edit other platform users
	 */
	public function userCanEditPlatformUsers();

	/**
	 * @param int $platformUserId User ID of the platform
	 *
	 * @return bool Indicates if that platform user holds the platform's highest privilege
	 *              (Joomla Super User, WP administrator). Used to gate the test-automation endpoint.
	 */
	public function platformUserIsSuperUser($platformUserId);

	/**
	 * @param int $platformUserId User ID of the platform
	 *
	 * @return string Full URL to the user edit page
	 */
	public function getPlatformUserEditUrl($platformUserId);

	/**
	 * @param string $componentName (e.g. com_configbox)
	 *
	 * @return string Full filesystem path to the components base folder
	 */
	public function getComponentDir($componentName);

	/**
	 * @return string Full URL to the extensions assets folder (w/o trailing slash)
	 */
	public function getUrlAssets();

	/**
	 * @return string Full Filesystem path to the extensions assets folder (w/o trailing slash)
	 */
	public function getDirAssets();

	/**
	 * @return string Full filesystem path to the cache folder
	 */
	public function getDirCache();

	/**
	 * @return string Full filesystem path to the customization folder
	 */
	public function getDirCustomization();

	/**
	 * @return string Complete URL to the customizatoin folder
	 */
	public function getUrlCustomization();

	/**
	 * @return string Full filesystem path to the customization settings folder
	 */
	public function getDirCustomizationSettings();

	/**
	 * @return string Full filesystem path to customization assets folder (w/o trailing slash)
	 */
	public function getDirCustomizationAssets();

	/**
	 * @return string Complete URL to the customization assets folder (w/o trailing slash)
	 */
	public function getUrlCustomizationAssets();

	/**
	 * @return string Full filesystem path to the customer data folder (w/o trailing slash)
	 */
	public function getDirDataCustomer();

	/**
	 * @return string Complete URL (scheme to request URI) to the customer data folder (w/o trailing slash)
	 */
	public function getUrlDataCustomer();

	/**
	 * @return string Full filesystem path to the store data folder (w/o trailing slash)
	 */
	public function getDirDataStore();

	/**
	 * @return string Complete URL to the store data folder (w/o trailing slash)
	 */
	public function getUrlDataStore();

	/**
	 * @param string $component
	 * @param string $viewName
	 * @param string $templateName Name of the view's template, not the platform's main template
	 * @return string $path Absolute path to the file or empty the platform does not support template overrides
	 */
	public function getTemplateOverridePath($component, $viewName, $templateName);

	/**
	 * Should set the given error handler callable unless the app should not deal with custom error handling on this platform
	 * @param callable $errorHandler
	 * @return callable|null The handler that was active before (what set_error_handler() returns) - KLog hands
	 *                       errors from outside ConfigBox on to it. NULL when there was none or nothing was set.
	 * @see set_error_handler()
	 */
	public function setErrorHandler($errorHandler);

	/**
	 * Should call restore_error_handler unless the app should not deal with custom error handling on this platform.
	 * @see restore_error_handler()
	 */
	public function restoreErrorHandler();

	/**
	 * Sets the exception handler unless the app should not deal with custom exception handling on this platform
	 * @param callable $callable
	 * @see set_exception_handler()
	 */
	public function setExceptionHandler($callable);

	/**
	 * Should set the given error handler callable unless the app should not deal with custom error handling on this platform
	 * @see restore_exception_handler()
	 */
	public function restoreExceptionHandler();

	/**
	 * Should set the given shutdown function callable unless the app should not deal with custom error handling on
	 * this platform
	 * @param callable $callback
	 * @see register_shutdown_function()
	 */
	public function registerShutdownFunction($callback);

	/**
	 * Returns the POST/GET param name for the Anti-CSRF Token
	 * @return string
	 */
	public function getCsrfTokenName();

	/**
	 * Returns the POST/GET param value for the Anti-CSRF Token
	 * @return string
	 */
	public function getCsrfTokenValue();

	/**
	 * @return bool True if request uses HTTPS, false otherwise (on calls via CLI, false is used)
	 */
	public function requestUsesHttps();


	/**
	 * THE BACK-OFFICE USER. Three methods that tell ConfigBox who is signed in to the host's back
	 * office, who could be, and how much of ConfigBox they may see. They exist for the regional
	 * sales manager's view (ConfigboxCommerce2ManagerScope), which narrows the Commerce screens to
	 * one manager's sales partners.
	 *
	 * Not the same as getUserId() everywhere: Joomla and WordPress keep one user table, so the ids
	 * agree; Magento keeps ADMIN users apart from storefront CUSTOMERS, and getUserId() is the
	 * customer there. These three always mean the back-office user store.
	 *
	 * A platform that has not implemented them answers 0, an empty list and 'full' - then nobody
	 * can be linked to a manager and nobody is ever narrowed, which is how the feature is off.
	 *
	 * @return int Id of the user signed in to the back office in this request, 0 for nobody
	 */
	public function getBackOfficeUserId();

	/**
	 * The users who may enter the back office and open ConfigBox there - the ones a regional sales
	 * manager's record can be linked to.
	 *
	 * @return object[] Each with id (int), name, username, email - sorted by name
	 */
	public function getBackOfficeUsers();

	/**
	 * How much of ConfigBox a back-office user may see:
	 *
	 *   full              everything, always - the host's highest privilege (Joomla Super User,
	 *                     WordPress administrator, a Magento admin role with all resources). Never
	 *                     narrowed, even when linked to a manager's record.
	 *   standard          whatever the host's permission to manage ConfigBox gives - narrowed to
	 *                     a manager's sales partners only while linked to that manager's record.
	 *   regional_manager  ALWAYS narrowed: the host marks this user as a regional sales manager
	 *                     and nothing else (Joomla: the "Regional sales manager only" permission of
	 *                     the component). Without a linked record they see no sales partner at all.
	 *
	 * @param int $backOfficeUserId
	 * @return string full | standard | regional_manager
	 */
	public function getBackOfficeAccessLevel($backOfficeUserId);

	/**
	 * WHAT A BACK-OFFICE USER MAY DO BEYOND OPENING CONFIGBOX. A capability is a short name from
	 * ConfigboxBackOfficePermissions::CAPABILITIES (today: `settings` - change the store's
	 * settings); the platform maps it onto its own permission system:
	 *
	 *   Joomla     the component permission configbox.<capability> (access.xml of the admin wrapper)
	 *   WordPress  a capability configbox_<capability> on the roles that should have it
	 *   Magento    an ACL resource Rovexo_Cbx::<capability> in the module's acl.xml
	 *
	 * The host's unrestricted administrator (getBackOfficeAccessLevel() 'full') has every capability.
	 * A platform that has not mapped a capability yet answers true for everybody who may open
	 * ConfigBox - nothing is closed there until it is mapped. Ask through
	 * ConfigboxBackOfficePermissions::can(), which also knows about the command line and the
	 * regional sales managers; do not call this from a controller.
	 *
	 * @param string   $capability       One of ConfigboxBackOfficePermissions::CAPABILITIES
	 * @param int|null $backOfficeUserId The user asked about, NULL for the user of this request
	 * @return bool
	 */
	public function canBackOfficeUser($capability, $backOfficeUserId = NULL);

	/**
	 * Gives a capability to everybody who can manage ConfigBox today. Called ONCE, by the migration
	 * that introduces the capability, so that an upgrade takes nothing away from anybody: whoever
	 * could do the thing before the capability existed is given it explicitly, and from then on the
	 * site's administrator decides. Users the host marks as regional sales managers are left out.
	 *
	 * A platform that has not mapped the capability (see canBackOfficeUser()) does nothing.
	 *
	 * @param string $capability One of ConfigboxBackOfficePermissions::CAPABILITIES
	 * @return string[] Who was given it, as the host names them (group or role titles) - for the log
	 */
	public function grantBackOfficeCapabilityToManagers($capability);

	// ================================================================================================
	// Store setup: the host's user groups and the storefront's menu (dashboard checklist)
	// @see docs/technical/com_configbox_setup_checklist.md ("What a platform implements")
	// ================================================================================================

	/**
	 * @return bool Whether the host has user groups (Joomla user groups, WordPress roles, Magento
	 *              customer groups) ConfigBox can set up for the store's kinds of account. false: the
	 *              checklist leaves the groups out.
	 */
	public function supportsPlatformGroupSetup();

	/**
	 * The host's group for one kind of account, found by what it does or by one of its titles.
	 *
	 * @param string   $role   customers | partners | managers | staff (ConfigboxSetupGroups::ROLES)
	 * @param string[] $titles Titles a group for the role may carry (the translated one, older ones)
	 * @return int|string The group's id, 0 when there is none
	 */
	public function findPlatformGroupForRole($role, array $titles);

	/**
	 * Creates the host's group for one kind of account, with what that kind needs: customers and
	 * partners may sign in to the storefront; managers and staff may sign in to the back office and
	 * open ConfigBox (managers marked as regional sales managers, neither of them allowed the settings).
	 *
	 * @param string $role  customers | partners | managers | staff
	 * @param string $title The group's title
	 * @return int|string The new group's id, 0 when the host refused
	 */
	public function createPlatformGroupForRole($role, $title);

	/**
	 * @param int|string $groupId
	 * @return string The group's title, '' when it is not there (any more)
	 */
	public function getPlatformGroupTitle($groupId);

	/**
	 * Adds an account to a group; its other groups stay.
	 *
	 * @param int|string $platformUserId
	 * @param int|string $groupId
	 * @return bool Whether the account is in the group now
	 */
	public function addUserToPlatformGroup($platformUserId, $groupId);

	/**
	 * @param int|string $platformUserId
	 * @param int|string $groupId
	 * @return bool
	 */
	public function isUserInPlatformGroup($platformUserId, $groupId);

	/**
	 * Every group of the host's users, for a choice in the back office (the bulk "Add to website
	 * group" of the Companies and All customers lists, ConfigboxGroupAssignment).
	 *
	 * `backOffice` marks a group whose members may administer the site or sign in to its back office
	 * (Joomla: core.admin or core.login.admin, inherited ones included; WordPress: a role with
	 * manage_options, user management, edit_posts or edit_pages). ConfigBox gives and takes such groups only for a
	 * Super User - a tool for storefront customers must not hand out the keys to the back office.
	 *
	 * @return object[] In the host's order; each: id (int|string), title, depth (0 = top level), backOffice (bool).
	 *                  Empty when the host has no groups ConfigBox can manage.
	 */
	public function listPlatformGroups();

	/**
	 * Takes an account out of a group; its other groups stay. The caller makes sure it is not the
	 * account's last group (getPlatformGroupIdsOfUser()) - a Joomla user without a group cannot sign in.
	 *
	 * @param int|string $platformUserId
	 * @param int|string $groupId
	 * @return bool Whether the account is out of the group now
	 */
	public function removeUserFromPlatformGroup($platformUserId, $groupId);

	/**
	 * @param int|string $platformUserId
	 * @return array The ids of the groups the account is in (empty for an unknown account)
	 */
	public function getPlatformGroupIdsOfUser($platformUserId);

	/**
	 * @return string[] The language tags the storefront has a menu ConfigBox can add items to, one
	 *                  menu each ('*' for a site with one menu for all languages). Empty: the host has
	 *                  no menus ConfigBox fills - the checklist leaves the menu items out.
	 */
	public function getStorefrontMenuLanguages();

	/**
	 * Whether the storefront's menus link to a page already, in a language (or for all languages).
	 *
	 * @param array  $page        key, link (ConfigBox's own link, '' for a host page), hostPage
	 *                            (login | logout | ''), access (all | guests | signed_in)
	 * @param string $languageTag A tag of getStorefrontMenuLanguages()
	 * @return bool
	 */
	public function storefrontMenuItemExists(array $page, $languageTag);

	/**
	 * Hides or shows again the menu items ConfigBox made for a page, e.g. the dealer locator's while
	 * it is switched off - so a switched-off feature leaves no dead entry in the menu.
	 *
	 * @param array $page    A page of ConfigboxSetupMenu::getPages()
	 * @param bool  $visible
	 * @return int How many items changed (0 where the platform has no such menu items)
	 */
	public function setStorefrontMenuItemsVisible(array $page, $visible);

	/**
	 * Adds a menu item for a page to the storefront's main menu of a language. A page with 'menu' => 'legal' (a legal
	 * text's page) goes into a menu in the footer where the platform has one (Joomla: a menu module in the position
	 * "footer", made with the title 'menuTitle' where there is none); elsewhere into the main menu.
	 *
	 * @param array  $page        As for storefrontMenuItemExists()
	 * @param string $languageTag
	 * @param string $title       The item's title, in that language
	 * @return array ok (bool), message (string, why not)
	 */
	public function createStorefrontMenuItem(array $page, $languageTag, $title);

	// ================================================================================================
	// Account security: the second sign-in step (authenticator app, backup codes) and passkeys
	// @see docs/technical/com_configbox_account_security.md ("What a platform implements")
	//
	// ConfigBox's sign-in page, its account security section and the back office's reset all go
	// through these methods; the factors themselves live where the PLATFORM keeps them, so a factor
	// set up on ConfigBox's page works on the platform's own login and the other way round (Joomla:
	// #__user_mfa through com_users and its multifactorauth plugins, passkeys in
	// #__webauthn_credentials through plg_system_webauthn). A platform with no such store for its
	// storefront users (WordPress, Magento 2, standalone) delegates to ConfigBox's own,
	// ConfigboxSignInFactorStore. A platform without factors at all answers
	// getAccountSecuritySupport() with both false; then ConfigBox shows no account security section,
	// asks for no second step and offers no passkey sign-in - every other method is never called.
	//
	// A factor as these methods describe it (getSignInFactors()) - never with its secret:
	//   id          string  the platform's id for it, unique per user ("mfa:12", "passkey:...")
	//   kind        string  authenticator | backup_codes | passkey | other
	//   title       string  what the user named it (or the platform's default name)
	//   createdAt   string  'Y-m-d H:i:s' UTC, '' when unknown
	//   lastUsedAt  string  'Y-m-d H:i:s' UTC, '' when never
	//   remaining   int|null backup codes not used yet (backup_codes only)
	//   checkedHere bool    whether ConfigBox's sign-in page can check it (an `other` factor - an
	//                       e-mail code, a YubiKey - is checked on the platform's own page, see
	//                       getSecondSignInStepUrl())
	// ================================================================================================

	/**
	 * @return array secondFactor (bool: authenticator app and backup codes), passkeys (bool: passkeys,
	 *               for signing in without a password and as a second step)
	 */
	public function getAccountSecuritySupport();

	/**
	 * @param int|string $platformUserId
	 * @return array[] The user's factors (see above), backup codes as one entry
	 */
	public function getSignInFactors($platformUserId);

	/**
	 * Whether a sign-in with this account's password must be followed by a second step - the same
	 * rule the platform's own login applies.
	 *
	 * @param int|string $platformUserId
	 * @return bool
	 */
	public function needsSecondSignInStep($platformUserId);

	/**
	 * Begins adding an authenticator app: a new secret, kept by the platform for this session until
	 * confirmAuthenticatorSetup() (asking again gives the same secret).
	 *
	 * @param int|string $platformUserId
	 * @param string     $accountLabel What the app shows next to the codes (the e-mail address)
	 * @param string     $issuer       The store's name, shown above it
	 * @return array secret (base32, for typing in), uri (otpauth://, for the QR code)
	 */
	public function startAuthenticatorSetup($platformUserId, $accountLabel, $issuer);

	/**
	 * Finishes adding an authenticator app once the user typed a code the app shows.
	 *
	 * @param int|string $platformUserId
	 * @param string     $code  The six digits
	 * @param string     $title What the user calls it
	 * @return array ok (bool), factorId (string), backupCodes (string[] - only when this made the
	 *               user's first backup codes; shown once), message (string, why not)
	 */
	public function confirmAuthenticatorSetup($platformUserId, $code, $title);

	/**
	 * Replaces the user's backup codes with new ones (the old ones stop working).
	 *
	 * @param int|string $platformUserId
	 * @return string[] The new codes - the only time they are handed out
	 */
	public function createBackupCodes($platformUserId);

	/**
	 * Checks a code of the second sign-in step. A backup code is used up by a correct check.
	 *
	 * @param int|string $platformUserId
	 * @param string     $kind authenticator | backup_code
	 * @param string     $code
	 * @return bool
	 */
	public function checkSecondFactorCode($platformUserId, $kind, $code);

	/**
	 * Removes one factor of the user's (an authenticator app or a passkey).
	 *
	 * @param int|string $platformUserId
	 * @param string     $factorId An id getSignInFactors() gave for this user
	 * @return bool
	 */
	public function removeSignInFactor($platformUserId, $factorId);

	/**
	 * Removes every factor of the user's - authenticator apps, backup codes and passkeys. The back
	 * office's "Reset two-factor sign-in" for somebody who lost their phone.
	 *
	 * @param int|string $platformUserId
	 * @return bool
	 */
	public function removeAllSignInFactors($platformUserId);

	/**
	 * Begins adding a passkey for the signed-in user.
	 *
	 * @param int|string $platformUserId
	 * @return string PublicKeyCredentialCreationOptions as JSON (binary values base64url), '' when not possible
	 */
	public function getPasskeyRegistrationOptions($platformUserId);

	/**
	 * Finishes adding a passkey with what the browser's navigator.credentials.create() answered.
	 *
	 * @param int|string $platformUserId
	 * @param string     $response base64 of the JSON the page made of the credential (binary values base64)
	 * @param string     $title    What the user calls it ('' = the platform's default name)
	 * @return array ok (bool), factorId (string), message (string, why not)
	 */
	public function savePasskey($platformUserId, $response, $title);

	/**
	 * @param int|string $platformUserId
	 * @param string     $factorId
	 * @param string     $title
	 * @return bool
	 */
	public function renamePasskey($platformUserId, $factorId, $title);

	/**
	 * Begins a passkey sign-in (or second step) for an account.
	 *
	 * @param int|string $platformUserId
	 * @return string PublicKeyCredentialRequestOptions as JSON, '' when the account has no passkey
	 */
	public function getPasskeySignInOptions($platformUserId);

	/**
	 * Checks what navigator.credentials.get() answered against the options of getPasskeySignInOptions().
	 *
	 * @param int|string $platformUserId
	 * @param string     $response base64 of the JSON the page made of the assertion
	 * @return bool
	 */
	public function checkPasskeySignIn($platformUserId, $response);

	/**
	 * Tells the platform that the user signed in with login() passed the second step (or signed in
	 * with a passkey), so the platform's own check does not ask again in this session. Called right
	 * after login().
	 */
	public function confirmSecondSignInStep();

	/**
	 * The platform's own page for the second step - for a factor ConfigBox cannot check
	 * (`checkedHere` false). The user is signed in with login() WITHOUT confirmSecondSignInStep() and
	 * sent there; the platform keeps them from everything else until they pass.
	 *
	 * @param string $returnUrl Where to go afterwards (an address of this site)
	 * @return string '' when the platform has none
	 */
	public function getSecondSignInStepUrl($returnUrl);

}
