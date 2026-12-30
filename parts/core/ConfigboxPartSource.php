<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A part source: an adapter that reads an ERP's item master into the parts catalogue.
 *
 * One class per adapter under parts/sources/<key>/source.php - in the component for the shipped
 * ones (csv, rest), in the customization layer for a client's own ERP connector - discovered by
 * ConfigboxPartSourceRegistry exactly like the payment providers. An adapter's whole job is to turn
 * whatever the source speaks into ConfigboxPartData objects, one page at a time.
 *
 * PAGE-WISE AND RESUMABLE, NOT A NICETY. Exact Online allows 5,000 calls a day at 60 rows a page;
 * Business Central throttles at 6,000 requests per five minutes; weclapp queues a request for up to
 * 30 s before answering 429. A sync that has to finish in one PHP request, or restart from zero after
 * a 429, does not survive a real catalogue. So fetchPage() returns ONE page plus the state it needs
 * to continue - a next link, an offset, a cursor, a row number - and the sync persists that state
 * between calls.
 *
 * Settings arrive as a KStorage with secrets already decrypted (ConfigboxProviderSettings::readBlob).
 *
 * @see ConfigboxPartSyncHelper for the sync that drives an adapter
 * @see ConfigboxPaymentProvider for the same shape on the payments side
 */
abstract class ConfigboxPartSource {

	/**
	 * The adapter's key - the folder name, and what a part source record stores in `source_key`.
	 * @return string
	 */
	abstract public function getKey();

	/**
	 * What the admin sees in the adapter picker.
	 * @return string
	 */
	abstract public function getTitle();

	/**
	 * The adapter's settings, declared like a payment provider's: each an array with `name`,
	 * `type` (text | select | toggle | secret | info), `label`, and optionally `required`,
	 * `choices`, `default`, `helpText`, `tooltip`.
	 *
	 * @return array[]
	 */
	abstract public function getConfigFields();

	/**
	 * Whether the settings are complete enough to run.
	 *
	 * @param KStorage $settings
	 * @return bool
	 */
	abstract public function isConfigured($settings);

	/**
	 * A sentence for the admin about what is missing or wrong, or '' when all is well.
	 *
	 * @param KStorage $settings
	 * @return string
	 */
	public function getConfigurationProblem($settings) {
		return $this->isConfigured($settings) ? '' : KText::_('The source is not configured yet.');
	}

	/**
	 * The sentence the form shows once the source is configured - what to do next.
	 *
	 * @param KStorage $settings
	 * @param int $sourceId 0 until the record is saved
	 * @return string
	 */
	public function getReadyText($settings, $sourceId) {
		return KText::sprintf('%s is configured. Test it, then import.', $this->getTitle());
	}

	/**
	 * Reaches the source without importing anything and reports what it found - the "Test
	 * connection" button.
	 *
	 * @param KStorage $settings
	 * @return string A sentence: what was reached and how many parts it offers, or what went wrong
	 * @throws Exception when the source cannot be reached
	 */
	abstract public function testConnection($settings);

	/**
	 * Reads ONE page of parts and says how to get the next.
	 *
	 * @param KStorage $settings
	 * @param ConfigboxPartSyncState $state Where to continue from; `since` set on an incremental run
	 * @return ConfigboxPartPage
	 * @throws Exception when the source cannot be read - the sync marks the run failed and keeps
	 *                   the catalogue as it was
	 */
	abstract public function fetchPage($settings, ConfigboxPartSyncState $state);

	/**
	 * Whether the adapter, as configured, honours $state->since and returns only what changed
	 * after it. An incremental run never marks parts obsolete - it cannot see what disappeared.
	 *
	 * @param KStorage $settings
	 * @return bool
	 */
	public function supportsIncremental($settings) {
		return false;
	}

	/**
	 * Ready-made settings for well-known systems, for a setting called `preset`: choosing one fills what is still empty.
	 *
	 * @return array[] Preset => {title, settings: setting => value}
	 */
	public static function getPresets() {
		return array();
	}

	/**
	 * Whether the parts arrive from outside (POST /materials/parts) rather than being fetched. A
	 * pushed source is skipped by the schedule and has nothing to import on demand.
	 *
	 * @return bool
	 */
	public function isPushed() {
		return false;
	}

	/**
	 * Why a run would have nothing to read right now, or '' when there is something. A source
	 * fed by files dropped into a folder has nothing between drops; the schedule ticks anyway, and
	 * a tick that finds nothing is not a run - no log row, no change to the catalogue, and above
	 * all no obsoleting of everything because "the file" was empty.
	 *
	 * @param KStorage $settings
	 * @return string
	 */
	public function getNothingToImportReason($settings) {
		return '';
	}

	/**
	 * Whether a complete run has seen the source's WHOLE catalogue, so that a part it did not see
	 * is gone. False for a source whose deliveries are partial by nature (a file of the day's
	 * changes): its runs are recorded as incremental and never obsolete anything.
	 *
	 * @param KStorage $settings
	 * @return bool
	 */
	public function deliversWholeCatalogue($settings) {
		return true;
	}

	/**
	 * Called once when a run of this source has finished - status ok or failed - with the log row
	 * (its `state` JSON holds the last cursor). The place to move a processed file out of the
	 * way, or to acknowledge a delivery to the sender. Must not throw for a failed run.
	 *
	 * @param KStorage $settings
	 * @param array $run The log row
	 * @return void
	 */
	public function afterRun($settings, array $run) {
	}

	/**
	 * Whether the adapter, as configured, can hand an order's frozen materials to the ERP.
	 *
	 * @param KStorage $settings
	 * @return bool
	 */
	public function supportsPushingOrders($settings) {
		return false;
	}

	/**
	 * Hands an order's materials document to the ERP and returns the ERP's document id, or ''.
	 *
	 * @param KStorage $settings
	 * @param array $document The order materials document (see ConfigboxBomPushHelper)
	 * @return string
	 * @throws Exception when the ERP did not take it - recorded on the order as a failed push
	 */
	public function pushOrderMaterials($settings, array $document) {
		throw new Exception(KText::_('This source cannot take orders.'));
	}

	/**
	 * An `info` field for the top of the settings, the way the payment providers introduce
	 * themselves.
	 *
	 * @param string $text
	 * @param string $name A source with several notes gives each a name of its own
	 * @return array
	 */
	protected function infoField($text, $name = '_about') {
		return array('name' => $name, 'type' => 'info', 'label' => '', 'helpText' => $text);
	}

}

/**
 * A part as an adapter delivers it: normalised, source-agnostic.
 */
class ConfigboxPartData {

	/** @var string The source system's own key for the record */
	public $externalId = '';

	/** @var string The part number, the one key everything matches on */
	public $partNumber = '';

	/** @var string */
	public $title = '';

	/** @var string */
	public $description = '';

	/** @var string pc, m, m2, kg, l, … as the source names it */
	public $unit = 'pc';

	/** @var float|null */
	public $packSize = null;

	/** @var float|null */
	public $weight = null;

	/** @var float|null */
	public $unitCost = null;

	/** @var string */
	public $revision = '';

	/** @var bool false when the source marks the item blocked, inactive or ended */
	public $isActive = true;

	/** @var array The source record as read, kept on the part for anyone who needs a field the mapping dropped */
	public $raw = array();

	/**
	 * @param array $values Any of the public properties by name
	 */
	public function __construct(array $values = array()) {
		foreach ($values as $key => $value) {
			if (property_exists($this, $key)) {
				$this->{$key} = $value;
			}
		}
	}

}

/**
 * One page from an adapter: the parts, and where to continue.
 */
class ConfigboxPartPage {

	/** @var ConfigboxPartData[] */
	public $parts = array();

	/** @var bool Whether this was the last page */
	public $done = true;

	/** @var array The adapter's own resume data for the next call - a next link, an offset, a cursor */
	public $next = array();

	/**
	 * @param ConfigboxPartData[] $parts
	 * @param bool $done
	 * @param array $next
	 */
	public function __construct(array $parts, $done = true, array $next = array()) {
		$this->parts = $parts;
		$this->done = $done;
		$this->next = $next;
	}

}

/**
 * Where a sync continues from, handed to the adapter with every page.
 */
class ConfigboxPartSyncState {

	/** @var array The adapter's own resume data from the previous page, empty on the first call */
	public $cursor = array();

	/** @var string|null 'Y-m-d H:i:s' UTC on an incremental run: only parts changed after this; null on a full run */
	public $since = null;

	/** @var int Pages fetched so far in this run */
	public $pages = 0;

	/**
	 * @param array $cursor
	 * @param string|null $since
	 * @param int $pages
	 */
	public function __construct(array $cursor = array(), $since = null, $pages = 0) {
		$this->cursor = $cursor;
		$this->since = $since;
		$this->pages = (int) $pages;
	}

}
