<?php
class KRequest {

	static protected $purifierConfig = NULL;

	static function getString($key, $default = NULL, $from = 'METHOD') {
		$value = self::getValue($key, $default, $from, 'string');
		return $value;
	}

	static function getArray($key, $default = array(), $from = 'METHOD') {
		$value = self::getValue($key, $default, $from, 'array');
		return $value;
	}

	static function getFile($key, $default = array()) {
		$array = !empty($_FILES[$key]['tmp_name']) ? $_FILES[$key] : $default;
		return $array;
	}

	static function getKeyword($key, $default = NULL, $from = 'METHOD') {
		$value = self::getValue($key, $default, $from, 'string');
		$value = str_replace(' ', '', (string)$value);
		return $value;
	}

	static function getHtml($key, $default = NULL, $from = 'METHOD') {
		$value = self::getValue($key, $default, $from, 'html');
		return $value;
	}

	/**
	 * @param $key
	 * @param int|null $default
	 * @param string $from
	 * @return int
	 */
	static function getInt($key, $default = NULL, $from = 'METHOD') {
		$value = self::getValue($key, $default, $from, 'int');
		return $value;
	}

	static function getFloat($key, $default = NULL, $from = 'METHOD') {
		$value = self::getValue($key, $default, $from, 'float');
		return $value;
	}

	static function getVar($key, $default = NULL, $from = 'METHOD', $sanitationType = 'raw') {
		$value = self::getValue($key, $default, $from, $sanitationType);
		return $value;
	}

	/**
	 * Puts a value into the request, for getVar() and its kin to read. On WordPress it goes in with
	 * slashes, like everything else in there (wp_magic_quotes()): reading takes one layer off, and a value
	 * put in without one lost its own backslashes - in a record's untouched fields too, which a partial
	 * update seeds the request with.
	 *
	 * @param string $key
	 * @param mixed $value
	 * @param string $from GET/POST, METHOD for the request's own
	 */
	static function setVar($key, $value, $from = 'METHOD') {

		if (KenedoPlatform::getName() == 'wordpress') {
			$value = self::addSlashes($value);
		}

		if ($from == 'METHOD') {
			$from = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : '';
		}
		if ($from == 'POST') {
			$_POST[$key] = $value;
		}
		if ($from == 'GET') {
			$_GET[$key] = $value;
		}
		$_REQUEST[$key] = $value;

	}

	/**
	 * A $_SERVER value as the web server set it. WordPress adds slashes to $_SERVER as well
	 * (wp_magic_quotes()), so a header with quotes in it - UCP-Agent: profile="https://...", the
	 * Signature-Input of RFC 9421 - reads profile=\"https://...\" there. Read such values through here.
	 *
	 * @param string $key
	 * @param string $default
	 * @return string
	 */
	static function getServer($key, $default = '') {

		if (!isset($_SERVER[$key])) {
			return $default;
		}

		$value = $_SERVER[$key];

		if (KenedoPlatform::getName() == 'wordpress') {
			$value = self::stripSlashes($value);
		}

		return (string) $value;

	}

	/**
	 * A request header, trimmed; '' when the request has none.
	 *
	 * @param string $name As written in HTTP, e.g. 'Idempotency-Key'
	 * @return string
	 * @see KRequest::getServer()
	 */
	static function getHeader($name) {
		return trim(self::getServer('HTTP_'.strtoupper(str_replace('-', '_', $name))));
	}

	/**
	 * Takes a copy of the request state, so it can be put back with restoreSnapshot() later.
	 *
	 * There is deliberately no "unset one key" counterpart to setVar(): a task reads whatever it likes
	 * and the caller cannot know which keys were touched. Snapshot-and-restore is the honest primitive
	 * — it puts the request back exactly as it was, whatever happened in between.
	 *
	 * ONLY the three superglobals setVar() can write are covered ($_GET, $_POST, $_REQUEST). $_COOKIE
	 * and $_FILES are readable through KRequest but never written by it, so they are left alone.
	 *
	 * In a normal web request there is nothing to restore — one request, one process, then PHP throws
	 * the superglobals away. This exists for the callers that run SEVERAL tasks in ONE process, where
	 * one task's parameters would otherwise still be lying around for the next one to read. Today that
	 * means ConfigboxCliHelper::runTask(); see the note there.
	 *
	 * PHP arrays are copied on assignment, so what comes back is a genuine snapshot, not a reference
	 * that mutates along with the live superglobal.
	 *
	 * @return array Opaque state for restoreSnapshot(). Do not read it — the shape may change.
	 * @see KRequest::restoreSnapshot()
	 */
	static function getSnapshot() {

		return array(
			'GET'     => $_GET,
			'POST'    => $_POST,
			'REQUEST' => $_REQUEST,
		);

	}

	/**
	 * Puts back a request state taken with getSnapshot(), discarding everything written since.
	 *
	 * @param array $snapshot The value getSnapshot() returned.
	 * @return bool True when the snapshot was applied, false when it was not usable.
	 * @see KRequest::getSnapshot()
	 */
	static function restoreSnapshot($snapshot) {

		if (!is_array($snapshot)) {
			KLog::log('KRequest::restoreSnapshot() got a '.gettype($snapshot).' instead of a snapshot array. The request state was left as it was.', 'warning');
			return false;
		}

		foreach (array('GET', 'POST', 'REQUEST') as $key) {
			if (!array_key_exists($key, $snapshot) || !is_array($snapshot[$key])) {
				KLog::log('KRequest::restoreSnapshot() got a snapshot without a usable "'.$key.'" entry. The request state was left as it was.', 'warning');
				return false;
			}
		}

		$_GET     = $snapshot['GET'];
		$_POST    = $snapshot['POST'];
		$_REQUEST = $snapshot['REQUEST'];

		return true;

	}

	static protected function getValue($key, $default, $from, $sanitationType) {

		$from = self::getFrom($from);

		$value = isset($from[$key]) ? $from[$key] : NULL;

		if ($value === NULL) {
			return $default;
		}

		if (ini_get('magic_quotes_gpc')) {
			$value = self::stripSlashes($value);
		}

		switch ($sanitationType) {
			case 'int':
				$sanitized = (int)$value;
				break;

			case 'float':
				$sanitized = (float)$value;
				break;

			case 'string':
				$sanitized = htmlspecialchars($value, ENT_NOQUOTES);
				$sanitized = str_replace('&amp;', '&', $sanitized);
				$sanitized = str_replace('&lt;', '<', $sanitized);
				$sanitized = str_replace('&gt;', '>', $sanitized);
				break;

			case 'html':
				$sanitized = self::filterHtml($value);
				break;

			case 'raw':
				$sanitized = $value;
				break;

			case 'array':
				if (!is_array($value)) {
					$value = array($value);
				}
				$sanitized = $value;
				break;

			default:
				KLog::log('Unknown sanitationType "'.$sanitationType.'" selected. Returning nothing.', 'error');
				$sanitized = '';

		}

		return $sanitized;

	}

	/**
	 * @param string $from GET/POST Defaults to METHOD, giving you REQUEST
	 * @return array
	 */
	static public function getAll($from = 'METHOD') {
		return self::getFrom($from);
	}

	/**
	 * A copy of a request array, without WordPress's slashes. A copy on purpose: this used to work on a
	 * reference and so wrote the stripped values back, and every further read of the request took away
	 * another layer of backslashes - the value's own.
	 *
	 * @param string $from
	 * @return array
	 */
	static protected function getFrom($from) {
		$from = strtoupper( $from );
		if ($from == 'METHOD') {
			$from = 'REQUEST';
		}

		switch ($from) {

			case 'POST':
				$return = $_POST;
				break;

			case 'GET':
				$return = $_GET;
				break;

			case 'COOKIE':
				$return = $_COOKIE;
				break;

			case 'REQUEST':
				$return = $_REQUEST;
				break;

			case 'FILES':
				// WordPress adds no slashes to $_FILES
				return $_FILES;

			default:
				$return = $_REQUEST;
				break;
		}

		if (KenedoPlatform::getName() == 'wordpress') {
			$return = self::stripSlashes($return);
		}

		return $return;
	}

	static protected function filterHtml($value) {

		// Skip loading HTMLPurifier and filtering if there isn't anything
		if (trim($value) == '') {
			return $value;
		}

		if (!self::$purifierConfig) {

			$config = HTMLPurifier_Config::createDefault();
			$config->set('Cache.SerializerPath', KenedoPlatform::p()->getDirDataStore().'/private/htmlpurifier/');
			$config->set('Core.Encoding', 'utf-8');
			$config->set('Core.RemoveScriptContents', true);

			$config->set('HTML.Doctype', 'XHTML 1.0 Transitional');
			$config->set('HTML.TidyLevel', 'medium');
			$config->set('HTML.Allowed', null);
			$config->set('Cache.DefinitionImpl', null);
			$config->set('HTML.SafeIframe', true);
			$config->set('URI.SafeIframeRegexp', '%//%');



			$config->set('Attr.EnableID', true);

			$config->set('HTML.Trusted', false);
			$config->set('CSS.Proprietary', true );

			$config->set('Attr.AllowedFrameTargets', array(
				0=>'_self',
				1=>'_blank',
				2=>'_parent',
				3=>'_top'
			));

			$def = $config->getHTMLDefinition(true);

			$def->addElement('video', 'Block', 'Optional: #PCDATA | Flow | source', false, array(
				'width' => 'Text',
				'height' => 'Text',
				'src' => 'Text',
				'controls' => 'Text',
				'type' => 'Text',
				'track' => 'Text',
				'poster' => 'Text',
			));

			$def->addElement('audio', 'Block', 'Inline', false, array(
				'width' => 'Text',
				'height' => 'Text',
				'src' => 'Text',
				'controls' => 'Text',
				'type' => 'Text',
				'track' => 'Text',
				'poster' => 'Text',
			));

			$def->addElement('source', false, 'Empty', false,array(
				'src' => 'Text',
				'type' => 'Text',
			));

			$def->addAttribute('a', 'data-modal-width', 'Number');
			$def->addAttribute('a', 'data-modal-height', 'Number');

			self::$purifierConfig = $config;
		}

		// perform the replacement
		$purifier = new HTMLPurifier(self::$purifierConfig);

		$value = $purifier->purify($value);

		return $value;

	}

	/**
	 * WordPress adds slashes to the request superglobals (wp_magic_quotes()); this takes them off.
	 * Strings only: stripslashes() makes '' of NULL (and a string of a number), and a NULL in the
	 * request is meaningful - ConfigboxEntityApiHelper seeds an update with the stored record, whose
	 * empty joins are NULL. Turned into '', a nullable INT column refused the row under the strict
	 * connection ("Incorrect integer value: '' for column 'calcmodel_id_min_val'"), so every API or
	 * MCP update of a question or materials row failed on WordPress only.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	protected static function stripSlashes($value) {
		if (is_array($value)) {
			return array_map(array('KRequest', 'stripSlashes'), $value);
		}
		return is_string($value) ? stripslashes($value) : $value;
	}

	/**
	 * The counterpart of stripSlashes(), strings only for the same reason.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	protected static function addSlashes($value) {
		if (is_array($value)) {
			return array_map(array('KRequest', 'addSlashes'), $value);
		}
		return is_string($value) ? addslashes($value) : $value;
	}

}