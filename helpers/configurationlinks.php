<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxConfigurationLinks - links that open the configurator with a configuration in it.
 *
 *   the full link    <configurator page>#cfg-1<payload>   holds the selections itself and never expires
 *   the short link   /cbx-api/c/<code>                    a row of #__configbox_configuration_links, works for
 *                                                         `configuration_short_link_days` days; leads to
 *                                                         <configurator page>#cfg-s<code>
 *
 * WHY THE FRAGMENT (#). It holds what the customer typed. The browser never sends it, so it is in no server log and
 * no referrer, and a page cache sees one address per product. The page's script (configbox/configurationlinks) hands
 * it to open() after the page has loaded, on every platform the same way. The part after # is letters, digits, - and _
 * only: themes pass location.hash to jQuery as a selector.
 *
 * THE PAYLOAD is JSON, compressed: {"p": product id, "s": {question id: selection}}. A selection is what the question's
 * type says a link carries (ConfigboxQuestion::getLinkSelection()); null means the customer left a question empty that
 * starts with an answer. It is not signed: open() trusts nothing in it and checks every selection as if a customer made it.
 *
 * OPENING never changes a configuration the visitor has: it makes a new cart position. What no longer exists or no
 * longer applies is left out, and the answer names it. Questions the link does not know (added since) start as they do
 * in a new configuration.
 *
 * UPLOADED FILES are not in the link; it names the stored file, and opening gives the new configuration a copy. A short
 * link keeps its files for as long as it works (ConfigboxQuestionUpload::DOCUMENT_SOURCES). A file only full links name
 * is kept for the same number of days (getUploadGraceSeconds()), unless the customer removes it.
 *
 * Events:
 * - onConfigboxBeforeOpenConfigurationLink (&$selections, $productId)          question id => selection, e.g. to map
 *                                                                              retired answers to their successors
 * - onConfigboxAfterOpenConfigurationLink ($positionId, $productId, $leftOut)  $leftOut: ids of the questions left out
 * - onConfigboxGetConfigurationShortLinkUrl (&$url, $code)                     an address of the store's own
 */
class ConfigboxConfigurationLinks {

	/** What a link's fragment starts with. A platform's own page fragment (Magento's #page-2) stands before it, with -- between. */
	const FRAGMENT_PREFIX = 'cfg-';

	/** The first character of a code: how to read the rest. */
	const FORMAT_FULL = '1';
	const FORMAT_SHORT = 's';

	/** Unpacked size limit of a payload, in bytes - a small link must not unpack to something huge. */
	const MAX_PAYLOAD_BYTES = 262144;

	const DEFAULT_DAYS = 28;

	/** An expired link still leads to its product for this many days, then its row goes. */
	const REMEMBER_EXPIRED_DAYS = 365;

	/** A short link's code: no characters that are read for one another. */
	const CODE_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';
	const CODE_LENGTH = 10;

	const STATUS_OPENED = 'opened';
	const STATUS_UNCHANGED = 'unchanged';
	const STATUS_EXPIRED = 'expired';
	const STATUS_INVALID = 'invalid';

	// ================================================================================================
	// Settings
	// ================================================================================================

	/** @return bool Whether the address bar follows the selections */
	public static function isInUrl() {
		return (string) CbSettings::getInstance()->get('configuration_link_in_url') !== '0';
	}

	/** @return bool Whether customers get the button for the full link */
	public static function hasLinkButton() {
		return (string) CbSettings::getInstance()->get('configuration_link_button') !== '0';
	}

	/** @return bool Whether short links can be made. Links made before still work when this is off. */
	public static function hasShortLinks() {
		return (string) CbSettings::getInstance()->get('configuration_short_links') !== '0'
			&& ConfigboxUpdateHelper::tableExists('#__configbox_configuration_links');
	}

	/** @return int How many days a short link works */
	public static function getShortLinkDays() {
		$days = (int) CbSettings::getInstance()->get('configuration_short_link_days');
		return ($days > 0) ? $days : self::DEFAULT_DAYS;
	}

	/**
	 * How long the cleanup leaves a file alone that no configuration names: a full link may.
	 *
	 * @param int $default
	 * @return int seconds
	 */
	public static function getUploadGraceSeconds($default) {
		if (self::isInUrl() == false && self::hasLinkButton() == false) {
			return (int) $default;
		}
		return max((int) $default, self::getShortLinkDays() * 86400);
	}

	// ================================================================================================
	// Making links
	// ================================================================================================

	/**
	 * @param int $positionId
	 * @return array{p: int, s: array<int, string|null>} What a link to this configuration holds
	 */
	public static function getPayload($positionId) {

		$configuration = ConfigboxConfiguration::getInstance($positionId);
		$productId = (int) $configuration->getProductId();
		$stored = $configuration->getSelections(false);
		$selections = array();

		foreach (ConfigboxAssignmentsHelper::getProductQuestionIds($productId) as $questionId) {

			$question = ConfigboxQuestion::getQuestion($questionId);

			if ($question->takesSelection() == false) {
				continue;
			}

			$selection = isset($stored[$questionId]) ? (string) $stored[$questionId] : '';

			if ($selection !== '') {
				$value = $question->getLinkSelection($selection);
				if ($value !== null) {
					$selections[(int) $questionId] = (string) $value;
				}
			}
			elseif ($question->getInitialValue() !== null) {
				$selections[(int) $questionId] = null;
			}

		}

		ksort($selections);

		return array('p' => $productId, 's' => $selections);
	}

	/**
	 * @param array $payload getPayload()
	 * @return string The code after #cfg- of a full link
	 */
	public static function encode(array $payload) {
		return self::FORMAT_FULL.rtrim(strtr(base64_encode(gzdeflate(self::toJson($payload), 9)), '+/', '-_'), '=');
	}

	/**
	 * @param string $code The code of a full link
	 * @return array|null The payload, null for anything that is not one
	 */
	public static function decode($code) {

		$code = (string) $code;

		if (!preg_match('/^'.self::FORMAT_FULL.'[A-Za-z0-9_-]+$/', $code) || strlen($code) > self::MAX_PAYLOAD_BYTES) {
			return null;
		}

		$packed = base64_decode(strtr(substr($code, 1), '-_', '+/'));
		$json = ($packed === false) ? false : @gzinflate($packed, self::MAX_PAYLOAD_BYTES);

		return ($json === false) ? null : self::fromJson($json);
	}

	/**
	 * @param array $payload
	 * @return string
	 */
	protected static function toJson(array $payload) {
		return (string) json_encode(
			array('p' => (int) $payload['p'], 's' => (object) $payload['s']),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
		);
	}

	/**
	 * @param string $json
	 * @return array|null
	 */
	protected static function fromJson($json) {

		$data = json_decode((string) $json, true);

		if (!is_array($data) || empty($data['p']) || !is_int($data['p']) || !isset($data['s']) || !is_array($data['s'])) {
			return null;
		}

		$selections = array();

		foreach ($data['s'] as $questionId => $selection) {
			if (!is_int($questionId) || $questionId <= 0 || !($selection === null || is_string($selection))) {
				return null;
			}
			$selections[$questionId] = $selection;
		}

		return array('p' => $data['p'], 's' => $selections);
	}

	/**
	 * The code the configurator page keeps in the address bar and puts into the full link.
	 *
	 * @param int $positionId
	 * @return string '' where the store uses no full links
	 */
	public static function getCodeForPage($positionId) {
		if (!$positionId || (self::isInUrl() == false && self::hasLinkButton() == false)) {
			return '';
		}
		return self::encode(self::getPayload($positionId));
	}

	/**
	 * @param int    $productId
	 * @param string $code A full or short code, with its format character
	 * @return string The configurator page's absolute address with the code
	 */
	public static function getPageUrl($productId, $code) {

		$product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct((int) $productId);
		$pageId = ($product && isset($product->firstPageId)) ? (int) $product->firstPageId : 0;
		$url = self::toAbsoluteUrl(KenedoPlatform::p()->getConfiguratorPageUrl((int) $productId, $pageId));

		return $url.(strpos($url, '#') === false ? '#' : '--').self::FRAGMENT_PREFIX.$code;
	}

	/**
	 * Makes a short link. The same configuration gets the same link again, its time starting anew.
	 *
	 * @param int $positionId
	 * @return array{code: string, url: string, expiresAt: string} expiresAt in UTC
	 * @throws Exception
	 */
	public static function createShortLink($positionId) {

		$payload = self::getPayload($positionId);
		$json = self::toJson($payload);
		$hash = hash('sha256', $json);

		$now = gmdate('Y-m-d H:i:s');
		$expires = gmdate('Y-m-d H:i:s', time() + self::getShortLinkDays() * 86400);
		$db = KenedoPlatform::getDb();

		// One statement, so two requests for the same configuration end up with one row
		$db->setPreparedQuery("
			INSERT INTO `#__configbox_configuration_links` (`code`, `product_id`, `selections`, `content_hash`, `created_at`, `expires_at`)
			VALUES (:code, :product, :selections, :hash, :now, :expires)
			ON DUPLICATE KEY UPDATE `expires_at` = IF(`content_hash` = VALUES(`content_hash`), GREATEST(`expires_at`, VALUES(`expires_at`)), `expires_at`)", array(
			'code'       => self::makeCode(),
			'product'    => $payload['p'],
			'selections' => $json,
			'hash'       => $hash,
			'now'        => $now,
			'expires'    => $expires,
		));
		$db->query();

		$db->setPreparedQuery("SELECT `code`, `expires_at` FROM `#__configbox_configuration_links` WHERE `content_hash` = ?", array($hash));
		$row = $db->loadObject();

		if (!$row) {
			throw new Exception('The short link could not be stored.');
		}

		return array(
			'code'      => (string) $row->code,
			'url'       => self::getShortUrl($row->code),
			'expiresAt' => (string) $row->expires_at,
		);
	}

	/** @return string */
	protected static function makeCode() {
		$code = '';
		for ($i = 0; $i < self::CODE_LENGTH; $i++) {
			$code .= substr(self::CODE_ALPHABET, random_int(0, strlen(self::CODE_ALPHABET) - 1), 1);
		}
		return $code;
	}

	/**
	 * A short link's address. A platform whose endpoint addresses do not fit a link to share gives its own with
	 * getConfigurationShortLinkUrl($code) - Magento does (its endpoint addresses carry the visitor's form key). Every
	 * other platform takes its endpoint address.
	 *
	 * @param string $code
	 * @return string
	 * @see ConfigboxControllerC
	 */
	public static function getShortUrl($code) {

		$platform = KenedoPlatform::p();

		if (method_exists($platform, 'getConfigurationShortLinkUrl')) {
			$url = (string) $platform->getConfigurationShortLinkUrl($code);
		}
		else {
			// Joomla adds its .html suffix to every address; the route reads it with and without
			$url = preg_replace('/\.html$/', '', (string) $platform->getEndpointUrl('c', $code));
		}

		$url = self::toAbsoluteUrl($url);

		KenedoObserver::triggerEvent('onConfigboxGetConfigurationShortLinkUrl', array(&$url, $code));

		return $url;
	}

	/**
	 * @param string $url
	 * @return string
	 */
	protected static function toAbsoluteUrl($url) {

		if (preg_match('#^https?://#i', $url)) {
			return $url;
		}

		$base = (string) KenedoPlatform::p()->getUrlBase();

		if (strpos($url, '/') === 0 && preg_match('#^(https?://[^/]+)#i', $base, $matches)) {
			return $matches[1].$url;
		}

		return rtrim($base, '/').'/'.$url;
	}

	// ================================================================================================
	// Opening links
	// ================================================================================================

	/**
	 * @param string $code A short link's code, without the format character
	 * @return object|null product_id, selections (null once expired)
	 */
	public static function getShortLink($code) {

		if (!preg_match('/^[a-z0-9]{1,32}$/', (string) $code) || ConfigboxUpdateHelper::tableExists('#__configbox_configuration_links') == false) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `product_id`, `selections`, `expires_at` FROM `#__configbox_configuration_links` WHERE `code` = ?", array((string) $code));
		$row = $db->loadObject();

		if (!$row) {
			return null;
		}

		if (strtotime($row->expires_at.' UTC') < time()) {
			$row->selections = null;
		}

		return $row;
	}

	/**
	 * Opens a link's configuration for the visitor, as a new cart position the session then points at.
	 *
	 * @param int    $productId The product of the page the link was opened on
	 * @param string $code      What stands after #cfg-
	 * @return array{status: string, cartPositionId: int, leftOut: string[], leftOutCount: int, leftOutQuestions: array}
	 *         leftOut: titles of the questions whose selection was left out; leftOutCount also counts questions that no
	 *         longer exist; leftOutQuestions: the same questions in detail, see getLeftOutQuestion()
	 */
	public static function open($productId, $code) {

		$productId = (int) $productId;
		$code = (string) $code;
		$result = array('status' => self::STATUS_INVALID, 'cartPositionId' => 0, 'leftOut' => array(), 'leftOutCount' => 0, 'leftOutQuestions' => array());

		if (strpos($code, self::FORMAT_SHORT) === 0) {

			$link = self::getShortLink(substr($code, 1));

			if ($link && $link->selections === null) {
				$result['status'] = self::STATUS_EXPIRED;
				return $result;
			}

			$payload = $link ? self::fromJson($link->selections) : null;
		}
		else {
			$payload = self::decode($code);
		}

		if (!$payload || $payload['p'] !== $productId) {
			return $result;
		}

		$currentId = (int) KenedoModel::getModel('ConfigboxModelConfiguratorpage')->ensureProperCartEnvironment($productId);

		if (self::toJson(self::getPayload($currentId)) === self::toJson($payload)) {
			$result['status'] = self::STATUS_UNCHANGED;
			$result['cartPositionId'] = $currentId;
			return $result;
		}

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$cartId = (int) $positionModel->getPosition($currentId)->cart_id;

		$selections = $payload['s'];
		KenedoObserver::triggerEvent('onConfigboxBeforeOpenConfigurationLink', array(&$selections, $productId));

		$positionId = (int) $positionModel->createEmptyPosition($cartId, $productId);
		$leftOutIds = self::applySelections($positionId, $productId, $selections);

		$questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);

		foreach ($leftOutIds as $questionId) {
			if (isset($questionIds[$questionId])) {
				$question = self::getLeftOutQuestion($questionId, (string) ($selections[$questionId] ?? ''));
				$result['leftOut'][] = $question['title'];
				$result['leftOutQuestions'][] = $question;
			}
		}

		$result['status'] = self::STATUS_OPENED;
		$result['cartPositionId'] = $positionId;
		$result['leftOutCount'] = count($leftOutIds);

		KenedoObserver::triggerEvent('onConfigboxAfterOpenConfigurationLink', array($positionId, $productId, $leftOutIds));

		return $result;
	}

	/**
	 * What to tell about a question whose selection was left out.
	 *
	 * @param int    $questionId
	 * @param string $selection What the link carries for it
	 * @return array{questionId: int, title: string, selection: string, pageId: int, applies: bool, isFile: bool} selection:
	 *         the title of the answer, '' if the store does not offer it any more (anybody can write a link, so it must not
	 *         tell the name of an unpublished answer); applies: whether the customer can answer the question now
	 */
	protected static function getLeftOutQuestion($questionId, $selection) {

		$question = ConfigboxQuestion::getQuestion($questionId);

		return array(
			'questionId' => (int) $questionId,
			'title'      => (string) $question->title,
			'selection'  => isset($question->answers[$selection]) ? (string) $question->answers[$selection]->title : '',
			'pageId'     => (int) ConfigboxAssignmentsHelper::getPageIdForQuestion($questionId),
			'applies'    => (bool) $question->applies(),
			'isFile'     => $question instanceof ConfigboxQuestionUpload,
		);
	}

	/**
	 * Gives an empty position the selections of a link, as far as they are possible now, and the starting answers of the
	 * questions the link does not know.
	 *
	 * Whether a selection is possible depends on the others. So all of them stand in for real ones (simulated selections)
	 * while each is checked, what fails is taken out, and the rest is checked again until nothing fails any more.
	 *
	 * @param int   $positionId
	 * @param int   $productId
	 * @param array $selections question id => selection, null for a question left empty
	 * @return int[] The ids of the link's questions whose selection was left out
	 */
	protected static function applySelections($positionId, $productId, array $selections) {

		$questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);
		$candidates = array();
		$leftOut = array();

		foreach ($selections as $questionId => $selection) {
			if ($selection !== null && !isset($questionIds[$questionId])) {
				$leftOut[] = (int) $questionId;
			}
		}

		foreach ($questionIds as $questionId) {

			$question = ConfigboxQuestion::getQuestion($questionId);

			if (array_key_exists($questionId, $selections) == false) {
				if ($question->takesSelection() && $question->getInitialValue() !== null) {
					$candidates[$questionId] = (string) $question->getInitialValue();
				}
				continue;
			}

			if ($selections[$questionId] === null) {
				continue;
			}

			$selection = $question->takesSelection() ? $question->getSelectionFromLink((string) $selections[$questionId], $positionId) : null;

			if ($selection === null || $selection === '') {
				$leftOut[] = (int) $questionId;
			}
			else {
				$candidates[$questionId] = (string) $selection;
			}

		}

		$configuration = ConfigboxConfiguration::getInstance($positionId);
		$configuration->addSimSelections($candidates);

		do {
			$allPossible = true;

			foreach ($candidates as $questionId => $selection) {

				$question = ConfigboxQuestion::getQuestion($questionId);

				if (self::isPossible($question, $selection)) {
					continue;
				}

				$allPossible = false;
				unset($candidates[$questionId]);
				$configuration->unsetSimSelection($questionId);

				if (isset($selections[$questionId])) {
					$leftOut[] = (int) $questionId;
					// An upload's copy that was made for this position
					$question->onSelectionDiscarded($selection, $positionId);
				}

			}
		}
		while ($allPossible == false);

		foreach ($candidates as $questionId => $selection) {
			$configuration->setSelection($questionId, $selection);
		}

		$configuration->unsetSimSelections();

		foreach (ConfigboxRulesHelper::getAutoSelectItems(true) as $questionId => $autoSelect) {
			$configuration->setSelection($questionId, $autoSelect->selection);
		}

		return $leftOut;
	}

	/**
	 * Whether a customer could make this selection now. The checks of the runtime API's setSelection.
	 *
	 * @param ConfigboxQuestion $question
	 * @param string            $selection
	 * @return bool
	 */
	protected static function isPossible($question, $selection) {
		return $question->applies()
			&& ConfigboxConfiguratorApiHelper::isSelectableValue($question, $selection)
			&& ConfigboxConfiguratorApiHelper::isCurrentlySelectableAnswer($question, $selection) === true
			&& ConfigboxConfiguratorApiHelper::valueMatchesInputRestriction($question, $selection)
			&& ConfigboxConfiguratorApiHelper::valueIsWithinBounds($question, $selection) === true
			&& $question->isValidValue($selection) === true;
	}

	/**
	 * @param string $code A short link's code
	 */
	public static function countOpening($code) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_configuration_links` SET `open_count` = `open_count` + 1 WHERE `code` = ?", array((string) $code));
		$db->query();
	}

	/**
	 * Empties the links whose time is up - which frees their files for the upload sweep - and removes the rows long expired.
	 * The work of the scheduled job `configuration_links_prune` (configbox:configurationlinks:prune, WP-Cron, Magento's
	 * cron) and of the in-request cleanup, recorded as the job's run under the trigger given (ConfigboxScheduledJobsHelper).
	 *
	 * @param string|null $trigger null: console on the command line, manual otherwise; the cleanup passes `maintenance`
	 * @return array{expired: int, removed: int} links emptied now, rows removed (expired more than REMEMBER_EXPIRED_DAYS ago)
	 */
	public static function prune($trigger = null) {

		$report = array('expired' => 0, 'removed' => 0);

		if (ConfigboxUpdateHelper::tableExists('#__configbox_configuration_links') == false) {
			return $report;
		}

		$job = ConfigboxScheduledJobsHelper::JOB_CONFIGURATION_LINKS_PRUNE;
		$startedAt = ConfigboxScheduledJobsHelper::recordStart($job, $trigger, $report);

		try {

			$db = KenedoPlatform::getDb();

			$db->setPreparedQuery("UPDATE `#__configbox_configuration_links` SET `selections` = NULL, `content_hash` = NULL WHERE `expires_at` < ? AND `selections` IS NOT NULL", array(gmdate('Y-m-d H:i:s')));
			$db->query();
			$report['expired'] = (int) $db->getAffectedRows();

			$db->setPreparedQuery("DELETE FROM `#__configbox_configuration_links` WHERE `expires_at` < ?", array(gmdate('Y-m-d H:i:s', time() - self::REMEMBER_EXPIRED_DAYS * 86400)));
			$db->query();
			$report['removed'] = (int) $db->getAffectedRows();

		}
		catch (Throwable $e) {
			ConfigboxScheduledJobsHelper::recordFinish($job, $trigger, $startedAt, 'failed', $report);
			throw $e;
		}

		ConfigboxScheduledJobsHelper::recordFinish($job, $trigger, $startedAt, 'done', $report);

		return $report;
	}

}
