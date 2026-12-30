<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Whether the private folders of the data directories can be opened from the web - they must not.
 *
 * `<customer data>/private` holds what belongs to customers (invoices, credit notes, quotations), and
 * `<store data>/private` the store's own files (settings, uploads, databases). Both live below the website's
 * public folder on every platform, and they are kept from visitors by the web server alone: Apache reads the
 * `.htaccess` CBX puts there, nginx, Caddy and IIS ignore it and need a rule of their own.
 *
 * HOW IT KNOWS. Each private folder gets a small canary file with a random name (the name is kept, see
 * CANARY_VAR, so the same file is asked each time). The site asks itself for that file over its public
 * address, like a visitor would:
 *
 *   reachable   the answer is the canary's text - anyone who knows a file's name can download it
 *   protected   any other answer: 403, 404, a login page, the CMS's own "not found" page
 *   unknown     no answer at all (no curl, a firewall that blocks the site's own address, a timeout), a
 *               server error, or the canary could not be written - "could not be checked", never "fine"
 *
 * The result is kept for KEEP_SECONDS in a system variable (RESULT_VAR) - the dashboard does not ask the web
 * server on every load - and asked again at once by "Check again" (the dashboard's checkPrivateFolders task,
 * the store-health fix of the item `private-folders`), or when the addresses to ask change.
 *
 * On a development host (ConfigboxLicense::isDevelopmentHost()) the dashboard shows the result as information,
 * not as a warning: dev servers commonly serve everything, and that is accepted there.
 *
 * CUSTOMIZATION. The event onConfigboxGetPrivateFolders(&$folders) gets the folders to check, key => array
 * (label, dir, url), before anything is asked: a store adds a folder of its own, removes one, or points a
 * folder at the address its visitors really use (a CDN, a proxy). Observers: docs/customization/
 * com_configbox_events_and_observers.md. The class is not final and its methods are protected: a store's
 * system override can change any part.
 *
 * @see docs/admin-guide/getting-started/protect-the-private-folders.md
 */
class ConfigboxPrivateFolders {

	/** The help article, with a section per web server */
	const ARTICLE = 'getting-started/protect-the-private-folders.md';

	/** System var: the random part of the canary files' name */
	const CANARY_VAR = 'private_folders_canary';

	/** System var: the last result, JSON (at, signature, folders) */
	const RESULT_VAR = 'private_folders_check';

	/** How long a result is kept, in seconds */
	const KEEP_SECONDS = 43200;

	/** How long one request may take, in seconds */
	const TIMEOUT = 4;

	/** What a canary file says - and what proves that the answer was the file itself */
	const CANARY_TEXT = 'ConfigBox access check. This file lets ConfigBox test that this folder cannot be opened from the web. It holds nothing else.';

	const STATE_REACHABLE = 'reachable';
	const STATE_PROTECTED = 'protected';
	const STATE_UNKNOWN = 'unknown';

	/** @var array|null The result of this request, once made */
	protected static $memo = null;

	/**
	 * @param bool $fresh Ask again instead of using the kept result
	 * @return array at (time of the check), folders: key => array(label, url, state, code, reason)
	 */
	public static function getStatus($fresh = false) {

		if (!$fresh && self::$memo !== null) {
			return self::$memo;
		}

		$folders = static::getFolders();
		$signature = md5(json_encode($folders));

		if (!$fresh) {
			$kept = json_decode((string) ConfigboxSystemVars::getVar(self::RESULT_VAR), true);
			if (is_array($kept) && isset($kept['at'], $kept['signature'], $kept['folders']) && $kept['signature'] === $signature && (time() - (int) $kept['at']) < self::KEEP_SECONDS) {
				self::$memo = $kept;
				return $kept;
			}
		}

		$result = array('at' => time(), 'signature' => $signature, 'folders' => array());

		foreach ($folders as $key => $folder) {
			$result['folders'][$key] = static::checkFolder($folder);
		}

		ConfigboxSystemVars::setVar(self::RESULT_VAR, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		self::$memo = $result;

		return $result;
	}

	/**
	 * @return string reachable when any folder is, else unknown when any could not be checked, else protected
	 */
	public static function getOverallState(array $status) {

		$states = array_column($status['folders'], 'state');

		if (in_array(self::STATE_REACHABLE, $states, true)) {
			return self::STATE_REACHABLE;
		}

		return in_array(self::STATE_UNKNOWN, $states, true) ? self::STATE_UNKNOWN : self::STATE_PROTECTED;
	}

	/**
	 * @return bool Whether this site runs on a development host - the result is information there, not a warning
	 */
	public static function isDevelopmentSite() {
		return ConfigboxLicense::isDevelopmentHost(ConfigboxLicense::getSiteHost());
	}

	/**
	 * The folders to check, after the store's observers had their say.
	 *
	 * @return array[] key => array(label, dir, url)
	 */
	protected static function getFolders() {

		$platform = KenedoPlatform::p();

		$folders = array(
			'customer' => array(
				'label' => KText::_('PRIVATE_FOLDERS_LABEL_CUSTOMER', 'Customer files (invoices, credit notes, quotations)'),
				'dir'   => rtrim((string) $platform->getDirDataCustomer(), '/').'/private',
				'url'   => rtrim((string) $platform->getUrlDataCustomer(), '/').'/private',
			),
			'store' => array(
				'label' => KText::_('PRIVATE_FOLDERS_LABEL_STORE', 'Store files (settings, uploads)'),
				'dir'   => rtrim((string) $platform->getDirDataStore(), '/').'/private',
				'url'   => rtrim((string) $platform->getUrlDataStore(), '/').'/private',
			),
		);

		KenedoObserver::triggerEvent('onConfigboxGetPrivateFolders', array(&$folders));

		return is_array($folders) ? $folders : array();
	}

	/**
	 * @param array $folder label, dir, url
	 * @return array label, url (the canary's address), state, code (the HTTP status, 0 for none), reason (why unknown)
	 */
	protected static function checkFolder(array $folder) {

		$label = isset($folder['label']) ? (string) $folder['label'] : '';
		$dir = isset($folder['dir']) ? (string) $folder['dir'] : '';
		$url = static::absoluteUrl(isset($folder['url']) ? (string) $folder['url'] : '');

		$item = array('label' => $label, 'url' => '', 'state' => self::STATE_UNKNOWN, 'code' => 0, 'reason' => '');

		$canary = static::writeCanary($dir);
		if ($canary === '') {
			$item['reason'] = 'canary';
			return $item;
		}

		if ($url === '') {
			$item['reason'] = 'address';
			return $item;
		}

		$item['url'] = $url.'/'.$canary;

		$answer = static::ask($item['url']);

		if ($answer === null) {
			$item['reason'] = 'no-answer';
			return $item;
		}

		$item['code'] = $answer['code'];

		// The file itself came back: anyone can download what is in the folder.
		if ($answer['code'] === 200 && strpos($answer['body'], self::CANARY_TEXT) !== false) {
			$item['state'] = self::STATE_REACHABLE;
			return $item;
		}

		// A server error says nothing about the folder.
		if ($answer['code'] >= 500) {
			$item['reason'] = 'server-error';
			return $item;
		}

		// 401, 403, 404, a login page, the CMS's own page: the file was not handed out.
		$item['state'] = self::STATE_PROTECTED;
		return $item;
	}

	/**
	 * Writes the folder's canary file unless it is there, and the folder too, if needed.
	 *
	 * @param string $dir
	 * @return string The file's name, '' when it could not be written
	 */
	protected static function writeCanary($dir) {

		if ($dir === '') {
			return '';
		}

		$name = 'cbx-access-check-'.static::getCanaryToken().'.txt';
		$path = $dir.'/'.$name;

		if (is_file($path) && (string) @file_get_contents($path) === self::CANARY_TEXT) {
			return $name;
		}

		if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
			return '';
		}

		return (@file_put_contents($path, self::CANARY_TEXT) === strlen(self::CANARY_TEXT)) ? $name : '';
	}

	/**
	 * @return string The random part of the canary files' name, made once and kept
	 */
	protected static function getCanaryToken() {

		$token = preg_replace('/[^a-f0-9]/', '', (string) ConfigboxSystemVars::getVar(self::CANARY_VAR));

		if (strlen($token) < 16) {
			$token = bin2hex(random_bytes(12));
			ConfigboxSystemVars::setVar(self::CANARY_VAR, $token);
		}

		return $token;
	}

	/**
	 * @param string $url An address, absolute or from the site's root
	 * @return string The address with scheme and host, '' when none can be made
	 */
	protected static function absoluteUrl($url) {

		$url = rtrim($url, '/');

		if ($url === '' || preg_match('#^https?://#i', $url)) {
			return $url;
		}

		$base = (string) KenedoPlatform::p()->getUrlBase();
		$scheme = (string) parse_url($base, PHP_URL_SCHEME);
		$host = (string) parse_url($base, PHP_URL_HOST);
		$port = parse_url($base, PHP_URL_PORT);

		if ($scheme === '' || $host === '') {
			return '';
		}

		if (strpos($url, '//') === 0) {
			return $scheme.':'.$url;
		}

		return $scheme.'://'.$host.($port ? ':'.$port : '').'/'.ltrim($url, '/');
	}

	/**
	 * @param string $url
	 * @return array|null code, body (the first few KB); null when no answer came at all
	 */
	protected static function ask($url) {

		if (!function_exists('curl_init')) {
			return null;
		}

		$handle = curl_init($url);
		curl_setopt_array($handle, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_TIMEOUT => self::TIMEOUT,
			CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
			// The site asks itself: a dev or intranet certificate is no reason to doubt the answer.
			CURLOPT_SSL_VERIFYPEER => false,
			CURLOPT_SSL_VERIFYHOST => 0,
			CURLOPT_RANGE => '0-4095',
			CURLOPT_USERAGENT => 'ConfigBox folder check',
		));
		$body = curl_exec($handle);
		$code = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

		if ($code === 206) {
			$code = 200;
		}

		return ($code > 0) ? array('code' => $code, 'body' => is_string($body) ? $body : '') : null;
	}

	/**
	 * The dashboard's item: a warning (live site, a folder reachable or not checked), a tip (development host),
	 * or null when all is well.
	 *
	 * @return stdClass|null key, title, problem / prospect, problemItems, solution, access, fixLink, fixLabel, isWarning
	 */
	public static function getDashboardItem() {

		$status = static::getStatus();
		$state = static::getOverallState($status);

		if ($state === self::STATE_PROTECTED) {
			return null;
		}

		$dev = static::isDevelopmentSite();

		$item = new stdClass();
		$item->key = 'private-folders';
		$item->isWarning = !$dev;

		if ($state === self::STATE_REACHABLE) {
			$item->title = $dev
				? KText::_('PRIVATE_FOLDERS_TITLE_DEV', 'Private folders can be opened from the web - fine on this development site, not on a live one')
				: KText::_('PRIVATE_FOLDERS_TITLE', 'Private files can be downloaded by anyone who knows their address');
			$item->problem = KText::_('PRIVATE_FOLDERS_PROBLEM', 'The web server hands out files from the private folders of CBX, where invoices, credit notes, quotations and the store\'s own files are kept. A test request from the website to itself downloaded a test file there. The .htaccess file that protects these folders works on Apache only; nginx, Caddy and IIS ignore it.');
		}
		else {
			$item->title = $dev
				? KText::_('PRIVATE_FOLDERS_TITLE_UNKNOWN_DEV', 'Whether the private folders can be opened from the web could not be checked (development site)')
				: KText::_('PRIVATE_FOLDERS_TITLE_UNKNOWN', 'Whether the private folders can be opened from the web could not be checked');
			$item->problem = KText::_('PRIVATE_FOLDERS_PROBLEM_UNKNOWN', 'The website could not ask itself for the test file in the private folders - the server may block requests to its own address, or the test file could not be written. Invoices, credit notes and the store\'s files are kept there, so check by hand that they cannot be opened.');
		}

		$item->problemItems = array();
		foreach ($status['folders'] as $key => $folder) {
			$item->problemItems[$key] = array('label' => $folder['label'], 'text' => static::describeFolder($folder));
		}

		$item->solution = KText::_('PRIVATE_FOLDERS_SOLUTION', 'Add a rule to the web server that denies all access to the two private folders - the help article “Protect the private folders” has the rule for nginx, Caddy and IIS. Then press “Check again”. On Apache, make sure .htaccess files are allowed (AllowOverride).');
		$item->access = KText::_('PRIVATE_FOLDERS_ACCESS', 'Whoever administers the web server, or the support of your hosting provider.');
		// Development sites: the same item, as information (the dashboard's tips) - what a live site needs, without the alarm.
		$item->prospect = $item->problem.($dev ? ' '.KText::_('PRIVATE_FOLDERS_DEV_NOTE', 'This site runs on a development address, where that is accepted. The live site needs the rule.') : '');

		$item->fixLink = KLink::getRoute('index.php?option=com_configbox&controller=admindashboard&task=checkPrivateFolders');
		$item->fixLabel = KText::_('PRIVATE_FOLDERS_CHECK_AGAIN', 'Check again');

		return $item;
	}

	/**
	 * @param array $folder A folder's result
	 * @return string What was found, in the admin's words
	 */
	protected static function describeFolder(array $folder) {

		switch ($folder['state']) {
			case self::STATE_REACHABLE:
				return sprintf(KText::_('PRIVATE_FOLDERS_FOLDER_REACHABLE', 'Can be opened: %s'), $folder['url']);
			case self::STATE_PROTECTED:
				return sprintf(KText::_('PRIVATE_FOLDERS_FOLDER_PROTECTED', 'Protected (the server answered %s)'), $folder['code']);
			default:
				return ($folder['reason'] === 'canary')
					? KText::_('PRIVATE_FOLDERS_FOLDER_NO_CANARY', 'Could not be checked: the test file could not be written to the folder.')
					: sprintf(KText::_('PRIVATE_FOLDERS_FOLDER_UNKNOWN', 'Could not be checked: no usable answer from %s'), $folder['url']);
		}
	}

	/**
	 * @return string The address of the help article
	 */
	public static function getHelpUrl() {
		try {
			return KLink::getRoute('index.php?option=com_configbox&controller=adminhelp&article='.urlencode(self::ARTICLE), false);
		}
		catch (Throwable $e) {
			return '';
		}
	}
}
