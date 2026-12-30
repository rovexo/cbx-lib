<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Runtime;

/**
 * The builder on the storefront: which administrator builds in this visitor session.
 *
 * On Joomla the website and the administrator area have sessions of their own, so being signed in to the back office
 * says nothing on the storefront. The back office therefore makes a link with a secret (createLink()); opening it once
 * (open()) starts the builder in ConfigBox's storefront session. It does not sign anybody in to the website: the
 * session only remembers WHOSE builder it is.
 *
 * That memory alone grants nothing. Every request asks again whether the administrator may still manage ConfigBox and
 * whether the assistant is on (isActive()). The builder ends by itself after LIFETIME_HOURS.
 *
 * @see ConfigboxDraftVisibility what such a session sees
 */
class ConfigboxBuilderSession {

	/** How long a link from the back office waits for its click. */
	const LINK_VALIDITY_MINUTES = 5;

	/** How long the builder stays open. */
	const LIFETIME_HOURS = 12;

	/** Session key: array('userId' => int, 'until' => int) */
	const SESSION_KEY = 'storefront_builder';

	/** @var int The administrator a request without a browser session works for in the builder: see workFor() */
	protected static $workingFor = 0;

	/** @var bool|null Memo of isActive() */
	protected static $isActive = null;

	/**
	 * A link that opens the builder on the storefront, once.
	 *
	 * @param int      $userId    The host's id of the administrator it is for
	 * @param int|null $productId The product to open, null for the start page
	 * @return string The absolute address
	 */
	public static function createLink($userId, $productId = null) {

		$secret = ConfigboxApiTokenHelper::randomUrlToken(32);
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("DELETE FROM `#__cbx_builder_link` WHERE `expires_at` < ?", array(gmdate('Y-m-d H:i:s')));
		$db->query();

		$db->setPreparedQuery("
			INSERT INTO `#__cbx_builder_link` (`token_hash`, `user_id`, `product_id`, `created_at`, `expires_at`)
			VALUES (:hash, :user, :product, :now, :expires)", array(
			'hash'    => hash('sha256', $secret),
			'user'    => (int) $userId,
			'product' => $productId ? (int) $productId : null,
			'now'     => gmdate('Y-m-d H:i:s'),
			'expires' => gmdate('Y-m-d H:i:s', time() + self::LINK_VALIDITY_MINUTES * 60),
		));
		$db->query();

		// The panel on the storefront is the back office's tool and takes the administrator's scheme with it, not the shop
		// template's: light, dark, or auto (the system preference)
		$scheme = KenedoPlatform::p()->getAdminColorScheme();
		$scheme = in_array($scheme, array('light', 'dark'), true) ? $scheme : 'auto';

		return ConfigboxAgentAccessMail::storefrontUrl('index.php?option=com_configbox&controller=builder&task=open&t='.rawurlencode($secret).'&s='.$scheme);
	}

	/**
	 * Opens the builder with a link's secret. The link is used up by it, also where the administrator may not build.
	 *
	 * @param string $secret
	 * @param string $scheme The administrator's colour scheme from the link: light, dark or auto
	 * @return object|null The link's row; null where the link is unknown, used, expired, or its user may not build
	 */
	public static function open($secret, $scheme = 'auto') {

		$db = KenedoPlatform::getDb();
		$hash = hash('sha256', (string) $secret);

		$db->setPreparedQuery("SELECT * FROM `#__cbx_builder_link` WHERE `token_hash` = ? AND `expires_at` >= ? AND `language_tag` = ''", array($hash, gmdate('Y-m-d H:i:s')));
		$link = $db->loadObject();

		if (!$link) {
			return null;
		}

		// Of two clicks at once only one deletes the row
		$db->setPreparedQuery("DELETE FROM `#__cbx_builder_link` WHERE `id` = ?", array((int) $link->id));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1 || self::mayBuild((int) $link->user_id) == false) {
			return null;
		}

		// One tool at the top of the shop at a time: the preview of a translation ends
		$preview = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Catalog\Translation\Preview\PreviewSession::class);
		if ($preview->isOpen()) {
			$preview->close();
		}

		KSession::set(self::SESSION_KEY, array(
			'userId' => (int) $link->user_id,
			'until'  => time() + self::LIFETIME_HOURS * 3600,
			'scheme' => in_array($scheme, array('light', 'dark'), true) ? $scheme : 'auto',
		), 'com_configbox');
		self::startAfresh(true);

		// The last moment before the redirect ends the request, say for a cookie that keeps a page cache away
		KenedoObserver::triggerEvent('onAfterOpenBuilder', array((int) $link->user_id, (int) $link->product_id));

		return $link;
	}

	/** Ends the builder in this session. */
	public static function close() {
		KSession::delete(self::SESSION_KEY, 'com_configbox');
		self::startAfresh(false);
		KenedoObserver::triggerEvent('onAfterCloseBuilder');
	}

	/**
	 * @return bool Whether this request comes from an open builder on the storefront
	 */
	public static function isActive() {

		if (self::$isActive === null) {
			self::$isActive = (self::getUserId() !== 0);
		}

		return self::$isActive;
	}

	/**
	 * The colour scheme of the builder's panel: the administrator's back-office scheme, taken along in the link.
	 *
	 * @return string 'light', 'dark' or 'auto' (the system preference decides)
	 */
	public static function getScheme() {

		if (!self::isActive()) {
			return 'auto';
		}

		$state = KSession::get(self::SESSION_KEY, null, 'com_configbox');
		$scheme = (is_array($state) && isset($state['scheme'])) ? $state['scheme'] : 'auto';

		return in_array($scheme, array('light', 'dark'), true) ? $scheme : 'auto';
	}

	/**
	 * This request works in the builder of an administrator whose browser is there, without being that browser: their
	 * Claude app (ConfigboxAssistantAppTools), which has proved who it is.
	 *
	 * @param int $userId
	 */
	public static function workFor($userId) {
		self::$workingFor = (int) $userId;
		self::$isActive = true;
		ConfigboxDraftVisibility::forgetReadRecords();
	}

	/**
	 * @return int The host's id of the administrator who builds here, 0 where nobody does
	 */
	public static function getUserId() {

		if (self::$workingFor) {
			return self::$workingFor;
		}

		if (Cbx::get(Runtime::class)->isConsole() || KenedoPlatform::p()->isAdminArea()) {
			return 0;
		}

		// Asking the session starts one. A visitor without its cookie has no builder open.
		if (empty($_COOKIE[KSession::getSessionName()])) {
			return 0;
		}

		$state = KSession::get(self::SESSION_KEY, null, 'com_configbox');

		if (!is_array($state) || $state['until'] < time() || self::mayBuild((int) $state['userId']) == false) {
			return 0;
		}

		return (int) $state['userId'];
	}

	/**
	 * Lets a back-office task work as the builder's administrator, for this request. ONLY the tasks of the assistant
	 * and of the builder ask for this (their controllers' isAuthorized()); every other back-office task keeps asking
	 * for a back-office login, whatever this session holds.
	 *
	 * @return bool Whether there is an administrator to work as
	 */
	public static function actAsAdministrator() {

		$userId = self::isActive() ? self::getUserId() : 0;
		$platform = KenedoPlatform::p();

		if (!$userId || self::isOffered() == false) {
			return false;
		}

		$platform->actAsUser($userId);
		ConfigboxCommerce2ManagerScope::forget();
		ConfigboxBackOfficePermissions::forget();

		// Asked again as that person: a regional sales manager has no assistant
		return self::hasAssistant($userId);
	}

	/**
	 * Whether somebody builds with the administrator: the store's own assistant, or an app they connected.
	 *
	 * @param int $userId
	 * @return bool
	 */
	protected static function hasAssistant($userId) {
		return ConfigboxAdminAssistantHelper::isConfigured()
			|| (ConfigboxAssistantApp::hasConnection($userId) && ConfigboxCommerce2ManagerScope::isRestricted() == false);
	}

	/**
	 * @return bool Whether this platform can have a builder: it lets a request work as the link's administrator
	 */
	public static function isOffered() {
		return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Platform\HostUsers::class)->canActAsUser();
	}

	/**
	 * Who may build: everybody who may change the catalog, where the store has its assistant switched on.
	 *
	 * @param int $userId The host's id
	 * @return bool
	 */
	public static function mayBuild($userId) {

		if ((int) $userId <= 0 || self::isOffered() == false) {
			return false;
		}

		$account = ConfigboxBackOfficeAccounts::getAccount((int) $userId);

		if (!$account || !empty($account->blocked)) {
			return false;
		}

		return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Access\AccessCheck::class)->mayAccount((int) $userId, 'catalog:manage') && self::hasAssistant((int) $userId);
	}

	/**
	 * The builder opened or closed: nothing read so far holds any more. The configuration at hand is let go as well,
	 * because one made in the builder may have selections a visitor cannot make.
	 *
	 * @param bool $isActive Said here and not asked again: a browser that had no ConfigBox session before the link
	 *                       sends its cookie with the next request only
	 */
	protected static function startAfresh($isActive) {
		self::$isActive = $isActive;
		KSession::delete('cart_position_id', 'com_configbox');
		KenedoModel::getModel('ConfigboxModelCartposition')->forgetMemoizedData();
		ConfigboxDraftVisibility::forgetReadRecords();
	}

}
