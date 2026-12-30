<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Links\LinkAddresses;
use Rovexo\CbxCore\Configurator\Links\LinkCodec;
use Rovexo\CbxCore\Configurator\Links\LinkOpening;
use Rovexo\CbxCore\Configurator\Links\LinkPayload;
use Rovexo\CbxCore\Configurator\Links\LinkPayloads;
use Rovexo\CbxCore\Configurator\Links\LinkSettings;
use Rovexo\CbxCore\Configurator\Links\OpenedLink;
use Rovexo\CbxCore\Configurator\Links\ShortLinkCodes;
use Rovexo\CbxCore\Configurator\Links\ShortLinks;

/**
 * ConfigboxConfigurationLinks - the name from before the namespaces: links that open the configurator with a
 * configuration in it. Every method forwards to a service; new code asks for that.
 *
 *   the full link    <configurator page>#cfg-1<payload>   holds the selections itself and never expires
 *   the short link   /cbx-api/c/<code>                    a row of #__cbx_configuration_links, works for
 *                                                         `configuration_short_link_days` days; leads to
 *                                                         <configurator page>#cfg-s<code>
 *
 * Rovexo\CbxCore\Configurator\Links:
 *   LinkSettings       what the store decided: address bar, buttons, days (isInUrl(), hasLinkButton(), hasShortLinks(),
 *                      getShortLinkDays(), getUploadGraceSeconds())
 *   LinkPayloads       a configuration as what a link holds (get(), getCodeForPage())
 *   LinkCodec          the payload as the code after #cfg- and back (encode(), decode(), toJson(), fromJson())
 *   LinkAddresses      the configurator page with a code, a short link's address (getPageUrl(), getShortUrl())
 *   ShortLinks         the short links' rows (create(), find(), countOpening(), prune())
 *   ShortLinkCodes     makes a short link's code (make(), isCode())
 *   LinkOpening        opens a link as a new cart position (open())
 *   LinkSelections     gives that position the link's selections, as far as they are possible now (apply())
 *   LinkCartPositions  the visitor's current position and the new one
 *   ProductQuestions   a product's questions, as the links ask for them
 *
 * What callers always passed (ids as text, NULL) is cast here, and what comes back is what always came back: plain
 * arrays, the short link's row as an object, NULL where it was NULL.
 *
 * The protected methods the class had (toJson(), fromJson(), makeCode(), toAbsoluteUrl(), getLeftOutQuestion(),
 * applySelections(), isPossible()) are methods of the services now: a store changes one there.
 *
 * Events (fired by the services, as before):
 * - onConfigboxBeforeOpenConfigurationLink (&$selections, $productId)          question id => selection, e.g. to map
 *                                                                              retired answers to their successors
 * - onConfigboxAfterOpenConfigurationLink ($positionId, $productId, $leftOut)  $leftOut: ids of the questions left out
 * - onConfigboxGetConfigurationShortLinkUrl (&$url, $code)                     an address of the store's own
 *
 * @see docs/customization/com_configbox_configuration_links.md
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxConfigurationLinks {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/** What a link's fragment starts with. A platform's own page fragment (Magento's #page-2) stands before it, with -- between. */
	const FRAGMENT_PREFIX = LinkCodec::FRAGMENT_PREFIX;

	/** The first character of a code: how to read the rest. */
	const FORMAT_FULL = LinkCodec::FORMAT_FULL;
	const FORMAT_SHORT = LinkCodec::FORMAT_SHORT;

	/** Unpacked size limit of a payload, in bytes - a small link must not unpack to something huge. */
	const MAX_PAYLOAD_BYTES = LinkCodec::MAX_PAYLOAD_BYTES;

	const DEFAULT_DAYS = LinkSettings::DEFAULT_DAYS;

	/** An expired link still leads to its product for this many days, then its row goes. */
	const REMEMBER_EXPIRED_DAYS = ShortLinks::REMEMBER_EXPIRED_DAYS;

	/** A short link's code: no characters that are read for one another. */
	const CODE_ALPHABET = ShortLinkCodes::ALPHABET;
	const CODE_LENGTH = ShortLinkCodes::LENGTH;

	const STATUS_OPENED = OpenedLink::STATUS_OPENED;
	const STATUS_UNCHANGED = OpenedLink::STATUS_UNCHANGED;
	const STATUS_EXPIRED = OpenedLink::STATUS_EXPIRED;
	const STATUS_INVALID = OpenedLink::STATUS_INVALID;

	// ================================================================================================
	// Settings
	// ================================================================================================

	/**
	 * @return bool Whether the address bar follows the selections
	 * @see LinkSettings::isInUrl()
	 */
	public static function isInUrl() {
		return Cbx::get(LinkSettings::class)->isInUrl();
	}

	/**
	 * @return bool Whether customers get the button for the full link
	 * @see LinkSettings::hasLinkButton()
	 */
	public static function hasLinkButton() {
		return Cbx::get(LinkSettings::class)->hasLinkButton();
	}

	/**
	 * @return bool Whether short links can be made. Links made before still work when this is off.
	 * @see LinkSettings::hasShortLinks()
	 */
	public static function hasShortLinks() {
		return Cbx::get(LinkSettings::class)->hasShortLinks();
	}

	/**
	 * @return int How many days a short link works
	 * @see LinkSettings::getShortLinkDays()
	 */
	public static function getShortLinkDays() {
		return Cbx::get(LinkSettings::class)->getShortLinkDays();
	}

	/**
	 * How long the cleanup leaves a file alone that no configuration names: a full link may.
	 *
	 * @param int $default
	 * @return int seconds
	 * @see LinkSettings::getUploadGraceSeconds()
	 */
	public static function getUploadGraceSeconds($default) {
		return Cbx::get(LinkSettings::class)->getUploadGraceSeconds((int) $default);
	}

	// ================================================================================================
	// Making links
	// ================================================================================================

	/**
	 * @param int $positionId
	 * @return array{p: int, s: array<int, string|null>} What a link to this configuration holds
	 * @see LinkPayloads::get()
	 */
	public static function getPayload($positionId) {
		// NULL always meant the position the session points at
		$positionId = ($positionId === null) ? KenedoModel::getModel('ConfigboxModelCartposition')->getId() : $positionId;
		return Cbx::get(LinkPayloads::class)->get((int) $positionId)->toRecord();
	}

	/**
	 * @param array $payload getPayload()
	 * @return string The code after #cfg- of a full link
	 * @see LinkCodec::encode()
	 */
	public static function encode(array $payload) {
		// A caller may have left a part out. Selections that are no array are written as the object PHP makes of them,
		// as they always were
		$selections = isset($payload['s']) ? $payload['s'] : null;
		$selections = is_array($selections) ? $selections : (array) (object) $selections;
		return Cbx::get(LinkCodec::class)->encode(new LinkPayload((int) (isset($payload['p']) ? $payload['p'] : 0), $selections));
	}

	/**
	 * @param string $code The code of a full link
	 * @return array|null The payload, null for anything that is not one
	 * @see LinkCodec::decode()
	 */
	public static function decode($code) {
		$payload = Cbx::get(LinkCodec::class)->decode((string) $code);
		return ($payload === null) ? null : $payload->toRecord();
	}

	/**
	 * The code the configurator page keeps in the address bar and puts into the full link.
	 *
	 * @param int $positionId
	 * @return string '' where the store uses no full links
	 * @see LinkPayloads::getCodeForPage()
	 */
	public static function getCodeForPage($positionId) {
		if (!$positionId) {
			return '';
		}
		return Cbx::get(LinkPayloads::class)->getCodeForPage((int) $positionId);
	}

	/**
	 * The code configbox/configurationsession starts the page's configuration anew with (restore()). It is the full
	 * link's code, made whatever the store's link settings are: it never leaves the page.
	 *
	 * @param int $positionId
	 * @return string '' without a position
	 * @see LinkPayloads::getRestoreCode()
	 */
	public static function getRestoreCode($positionId) {
		if (!$positionId) {
			return '';
		}
		return Cbx::get(LinkPayloads::class)->getRestoreCode((int) $positionId);
	}

	/**
	 * @param int    $productId
	 * @param string $code A full or short code, with its format character
	 * @return string The configurator page's absolute address with the code
	 * @see LinkAddresses::getPageUrl()
	 */
	public static function getPageUrl($productId, $code) {
		return Cbx::get(LinkAddresses::class)->getPageUrl((int) $productId, (string) $code);
	}

	/**
	 * Makes a short link. The same configuration gets the same link again, its time starting anew.
	 *
	 * @param int $positionId
	 * @return array{code: string, url: string, expiresAt: string} expiresAt in UTC
	 * @throws Exception
	 * @see ShortLinks::create()
	 */
	public static function createShortLink($positionId) {
		// NULL always meant the position the session points at
		$positionId = ($positionId === null) ? KenedoModel::getModel('ConfigboxModelCartposition')->getId() : $positionId;
		return Cbx::get(ShortLinks::class)->create((int) $positionId)->toRecord();
	}

	/**
	 * A short link's address. A platform with a nicer one of its own gives it with getConfigurationShortLinkUrl($code).
	 *
	 * @param string $code
	 * @return string
	 * @see LinkAddresses::getShortUrl()
	 * @see ConfigboxControllerC
	 */
	public static function getShortUrl($code) {
		return Cbx::get(LinkAddresses::class)->getShortUrl((string) $code);
	}

	// ================================================================================================
	// Opening links
	// ================================================================================================

	/**
	 * @param string $code A short link's code, without the format character
	 * @return object|null product_id, selections (null once expired), expires_at
	 * @see ShortLinks::find()
	 */
	public static function getShortLink($code) {
		$link = Cbx::get(ShortLinks::class)->find((string) $code);
		return ($link === null) ? null : $link->toRecord();
	}

	/**
	 * Opens a link's configuration for the visitor, as a new cart position the session then points at.
	 *
	 * @param int    $productId The product of the page the link was opened on
	 * @param string $code      What stands after #cfg-
	 * @return array{status: string, cartPositionId: int, leftOut: string[], leftOutCount: int, leftOutQuestions: array}
	 *         leftOut: titles of the questions whose selection was left out; leftOutCount also counts questions that no
	 *         longer exist; leftOutQuestions: the same questions in detail (questionId, title, selection, pageId, applies,
	 *         isFile)
	 * @see LinkOpening::open()
	 */
	public static function open($productId, $code) {
		return Cbx::get(LinkOpening::class)->open((int) $productId, (string) $code)->toRecord();
	}

	/**
	 * Starts a configurator page's configuration anew under the visitor's session, with the selections of a restore
	 * code (getRestoreCode()) - always as a new cart position the session then points at.
	 *
	 * @param int    $productId
	 * @param string $code What getRestoreCode() made, '' for none
	 * @return array{status: string, cartPositionId: int, leftOut: string[], leftOutCount: int, leftOutQuestions: array}
	 *         status: opened, or invalid for a code that is not one of this product
	 * @see LinkOpening::restore()
	 */
	public static function restore($productId, $code) {
		return Cbx::get(LinkOpening::class)->restore((int) $productId, (string) $code)->toRecord();
	}

	/**
	 * @param string $code A short link's code
	 * @see ShortLinks::countOpening()
	 */
	public static function countOpening($code) {
		Cbx::get(ShortLinks::class)->countOpening((string) $code);
	}

	/**
	 * Empties the links whose time is up - which frees their files for the upload sweep - and removes the rows long expired.
	 *
	 * The work of the scheduled job `configuration_links_prune` and of the in-request cleanup, recorded as the job's run.
	 *
	 * @param string|null $trigger null: console on the command line, manual otherwise; the cleanup passes `maintenance`
	 * @return array{expired: int, removed: int} links emptied now, rows removed (expired long ago)
	 * @see ShortLinks::prune()
	 */
	public static function prune($trigger = null) {
		return Cbx::get(ShortLinks::class)->prune(($trigger === null) ? null : (string) $trigger);
	}

}
