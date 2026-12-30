<?php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Request;

/**
 * The request, for code from before the namespaces: static calls that read and write THE CURRENT REQUEST,
 * the object the container holds (Rovexo\CbxCore\Framework\Http\Request, Cbx::get(Request::class)).
 *
 * Unless a host handed in its own, that object is PHP's own request - the superglobals, read and written
 * in place (GlobalsRequest). So what is written to $_GET, $_POST or $_REQUEST directly is seen here at
 * once, and what setVar() writes is in the superglobals, as it always was.
 *
 * Every method gives what it gave before the request became an object; the leniency about what callers
 * pass (a default of any type, NULL for a key) is kept here, the object is typed. New code takes the
 * Request in its constructor instead.
 */
class KRequest {

	static protected $purifierConfig = NULL;

	static function getString($key, $default = NULL, $from = 'METHOD') {
		return Cbx::get(Request::class)->getVar($key ?? '', $default, $from ?? 'METHOD', 'string');
	}

	static function getArray($key, $default = array(), $from = 'METHOD') {
		return Cbx::get(Request::class)->getVar($key ?? '', $default, $from ?? 'METHOD', 'array');
	}

	static function getFile($key, $default = array()) {
		$file = Cbx::get(Request::class)->getFile($key ?? '');
		return $file ? $file : $default;
	}

	static function getKeyword($key, $default = NULL, $from = 'METHOD') {
		$value = Cbx::get(Request::class)->getVar($key ?? '', $default, $from ?? 'METHOD', 'string');
		$value = str_replace(' ', '', (string)$value);
		return $value;
	}

	static function getHtml($key, $default = NULL, $from = 'METHOD') {
		return Cbx::get(Request::class)->getVar($key ?? '', $default, $from ?? 'METHOD', 'html');
	}

	/**
	 * @param $key
	 * @param int|null $default
	 * @param string $from
	 * @return int
	 */
	static function getInt($key, $default = NULL, $from = 'METHOD') {
		return Cbx::get(Request::class)->getVar($key ?? '', $default, $from ?? 'METHOD', 'int');
	}

	static function getFloat($key, $default = NULL, $from = 'METHOD') {
		return Cbx::get(Request::class)->getVar($key ?? '', $default, $from ?? 'METHOD', 'float');
	}

	static function getVar($key, $default = NULL, $from = 'METHOD', $sanitationType = 'raw') {
		return Cbx::get(Request::class)->getVar($key ?? '', $default, $from ?? 'METHOD', $sanitationType);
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
		Cbx::get(Request::class)->set($key ?? '', $value, (string) $from);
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

		$request = Cbx::get(Request::class);

		if (is_string($default)) {
			return $request->getServer($key ?? '', $default);
		}

		// A default that is no text comes back as it was passed
		return $request->hasServer($key ?? '') ? $request->getServer($key ?? '') : $default;

	}

	/**
	 * A request header, trimmed; '' when the request has none.
	 *
	 * @param string $name As written in HTTP, e.g. 'Idempotency-Key'
	 * @return string
	 * @see KRequest::getServer()
	 */
	static function getHeader($name) {
		return Cbx::get(Request::class)->getHeader($name ?? '');
	}

	/**
	 * Takes a copy of the request state, so it can be put back with restoreSnapshot() later.
	 *
	 * There is deliberately no "unset one key" counterpart to setVar(): a task reads whatever it likes
	 * and the caller cannot know which keys were touched. Snapshot-and-restore is the honest primitive
	 * — it puts the request back exactly as it was, whatever happened in between.
	 *
	 * ONLY the three parts setVar() can write are covered (the query, the posted values and the two
	 * together: $_GET, $_POST, $_REQUEST). The cookies and the files are readable through KRequest but
	 * never written by it, so they are left alone.
	 *
	 * In a normal web request there is nothing to restore — one request, one process, then PHP throws
	 * the superglobals away. This exists for the callers that run SEVERAL tasks in ONE process, where
	 * one task's parameters would otherwise still be lying around for the next one to read. Today that
	 * means ConfigboxCliHelper::runTask(); see the note there.
	 *
	 * PHP arrays are copied on assignment, so what comes back is a genuine snapshot, not a reference
	 * that mutates along with the live request.
	 *
	 * @return array Opaque state for restoreSnapshot(). Do not read it — the shape may change.
	 * @see KRequest::restoreSnapshot()
	 */
	static function getSnapshot() {
		return Cbx::get(Request::class)->getSnapshot();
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

		return Cbx::get(Request::class)->restoreSnapshot($snapshot);

	}

	/**
	 * @param string $from GET/POST Defaults to METHOD, giving you REQUEST
	 * @return array
	 */
	static public function getAll($from = 'METHOD') {
		return Cbx::get(Request::class)->getAll((string) $from);
	}

	/**
	 * Cleans HTML somebody sent: scripts and everything that is not allowed go. It is what the request's
	 * HTML filter asks unless a host or a store named another one (Rovexo\CbxCore\Framework\Http\HtmlFilter),
	 * and so what getHtml() gives.
	 *
	 * @param string $value
	 * @return string
	 */
	static public function filterHtml($value) {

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

}
