<?php
class CbSettings {

	/**
	 * @var CbSettings
	 */
	protected static $instance;
	/**
	 * @var string[] Set values here before first initialization when you do not want the class to load settings from the DB.
	 */
	public static $override;

	/**
	 * Every setting as a key/value pair.
	 *
	 * This used to be one declared property per setting key (~110 of them). That was not worth
	 * maintaining — and on PHP 8.2+ it actively broke: the `#__configbox_config` row's columns vary
	 * by version (and the CB4 rename leaves old column names such as `label_element_custom_1` behind
	 * in un-migrated rows), so a column with no matching declared property triggered a
	 * "Creation of dynamic property CbSettings::$…" deprecation — thrown under Magento's strict dev
	 * error handler, which silently aborted the CB4 rule-JSON migration. A single array holds
	 * whatever the row (or an override) contains, no key list to keep in sync, no dynamic properties.
	 *
	 * @var array<string,mixed>
	 */
	protected $data = array();

	/**
	 * @var bool Whether loadExternalSettings() has already run (or decided not to).
	 */
	protected $externalLoaded = false;

	public static function getInstance() {

		if (empty(self::$instance)) {

			// ASSIGN BEFORE LOADING THE REST. The line below reaches for a Kenedo model, whose
			// property definitions call KText::_() a few hundred times, and KText reads settings.
			// With the instance already published, that re-entrant getInstance() returns this
			// object - carrying the main config row, which is all KText needs - instead of
			// constructing a second one and recursing forever.
			self::$instance = new self;

			self::$instance->loadExternalSettings();

		}

		return self::$instance;

	}

	/**
	 * Forgets the loaded settings, so the next getInstance() reads them again - for a request that stores
	 * settings and then works with them. Settings given through $override stay.
	 *
	 * @return void
	 */
	public static function reload() {
		if (empty(self::$override)) {
			self::$instance = null;
		}
	}

	/**
	 * Merges in the settings that live in their OWN tables rather than in `#__configbox_config`.
	 *
	 * WHY THIS EXISTS. A growing number of features keep their settings in a side table through
	 * Kenedo's `storeExternally` property option - `#__configbox_config_ai` for the chat advisor,
	 * `#__configbox_config_storefront_mcp` for the agentic storefront. The constructor above reads
	 * one flat `SELECT * FROM #__configbox_config`, a table with none of those columns, so
	 * `CbSettings::get('ai_…')` returned NULL for every one of them and silently ignored everything
	 * an operator had saved. That is a bug factory: each new external group is another set of
	 * settings that look readable here and are not.
	 *
	 * The model is the source of truth, so the model is what is asked - the same property
	 * definitions that build the settings form decide which keys exist and which table each lives
	 * in. Nothing here has to be kept in step with them by hand.
	 *
	 * THREE THINGS THIS MUST SURVIVE, none of them hypothetical:
	 *
	 * - **Re-entry.** See getInstance() above.
	 * - **A schema that does not have the table yet.** Migrations run on init, but this class is
	 *   constructed during bootstrap, and a deploy is briefly code-ahead-of-schema. The record read
	 *   LEFT JOINs every external table, so a missing one is a fatal query. Caught: the settings then
	 *   degrade to exactly what they were before this method existed, which is a working site with
	 *   the external keys unset, rather than a white page. While an update script runs (a fresh install
	 *   replays them all, and some read settings) the missing table is expected, so it is checked for
	 *   first and the read skipped without logging a failed query - see externalTablesMissing().
	 * - **Being run before there is a config row at all** (a fresh install mid-setup), which the
	 *   constructor already logs and returns from.
	 *
	 * Only the external keys are merged, deliberately: the flat row is already loaded and is the
	 * authority for its own columns. And no `CONFIGBOX_*` / `CBCHECKOUT_*` constants are defined for
	 * them - those exist for backwards compatibility with CB2/3 code that predates every one of
	 * these features, and are marked for removal.
	 *
	 * WHAT FAILS IF THIS BREAKS, so the guarantee is not resting on comments. Every external setting
	 * has a default at its call site, so a silent regression here does not throw - it just makes each
	 * one read as if the operator had never changed it. That is the failure mode the whole feature had
	 * before this method existed, and it is invisible from the outside. What catches it is
	 * tests/specs/api/agent-storefront-settings.spec.ts: it flips `agent_enabled`, `agent_may_use_cart`
	 * and `agent_allow_anonymous` in the database and requires the MCP surface to change shape. If
	 * these reads stop working, those switches stop biting and that spec fails. Any future setting
	 * stored this way is worth the same treatment - a switch nothing tests is a switch that can quietly
	 * become decoration.
	 *
	 * @return void
	 */
	protected function loadExternalSettings() {

		// An override IS the settings; going to the database behind it would defeat the point.
		if ($this->externalLoaded || !empty(self::$override)) {
			return;
		}

		// MUTATION-VERIFIED, 2026-08-29: making this method return early fails
		// agent-storefront-settings.spec.ts at "agent_enabled closes the surface" - the switch stops
		// biting because the read falls back to its default. That file is describe.serial, so it stops
		// there rather than showing every switch failing; the one test that still passes is the
		// column-defaults one, which reads information_schema and never touches this path. Worth
		// re-running this way if the method is ever rewritten: the failure mode is silent, so a green
		// suite over a broken read is exactly what has to be ruled out.

		// Set before the work, not after: a re-entrant call must find this done rather than start
		// a second attempt.
		$this->externalLoaded = true;

		if (!count($this->data)) {
			return;
		}

		try {

			$plan = $this->getExternalReadPlan();

			if (!count($plan['names'])) {
				return;
			}

			if ($this->externalTablesMissing($plan['tables'])) {
				return;
			}

			if ($plan['query'] === null) {
				// A property the plan cannot read with a plain column select: the model reads it.
				$record = KenedoModel::getModel('ConfigboxModelConfig')->getRecord(1);
			}
			else {
				$db = KenedoPlatform::getDb();
				$db->setQuery($plan['query']);
				$record = $db->loadObject();
			}

			if (!$record) {
				return;
			}

			foreach ($plan['names'] as $name => $cast) {
				if (isset($record->$name)) {
					$value = $record->$name;
					if ($plan['query'] !== null && $cast !== '') {
						$value = ($cast === 'int') ? (int) $value : (float) $value;
					}
					$this->data[$name] = $value;
				}
			}

		}
		catch (Throwable $e) {
			// Code ahead of schema, or a model that cannot build on this install. Logged rather than
			// thrown: every setting that lives in the main row still works, which is what callers
			// got before this method existed.
			KLog::log('Could not load externally stored settings: '.$e->getMessage(), 'warning');
		}

	}

	/**
	 * What loadExternalSettings() reads, worked out from the settings model once and then kept in the
	 * ConfigBox cache: the external keys, the side tables, and the query - the same column selects and
	 * LEFT JOINs KenedoModel::getRecord() builds for those properties, nothing else.
	 *
	 * WHY. Asking the model on every request meant building all ~350 property definitions of the settings
	 * form (a few hundred KText lookups and the callbacks that fill its admin-only fields) and then reading
	 * the whole record with them - some 50 ms of CPU on an idle server, several times that on a busy one,
	 * on EVERY request that boots ConfigBox (each configurator page switch, each selection), for 44 plain
	 * values in three side tables. The model stays the source of truth: the plan is derived from it, and
	 * the values are read fresh each request - only the shape is cached.
	 *
	 * The plan is the model's word only for properties that are a plain column (no value callbacks, no
	 * getRecord augmentation of their own). Should a property ever be stored externally that is not, the
	 * plan says so (query NULL) and the model reads the record as before.
	 *
	 * Kept per cache generation (a cache purge and an admin save forget it) and per fingerprint of the
	 * files that define the properties and of the update scripts' directory (migrations do not purge the
	 * cache; a release that adds a setting brings its script), so a changed definition is never read with
	 * a stale plan.
	 *
	 * @return array names (key => 'int'|'float'|'' cast), tables (side tables, #__ prefixed), query (SQL or NULL)
	 * @throws Exception
	 */
	protected function getExternalReadPlan() {

		$cacheKey = 'settings_external_plan_'.md5($this->getExternalPlanFingerprint());

		$plan = ConfigboxCacheHelper::getFromCache($cacheKey);

		if (is_array($plan) && isset($plan['names'], $plan['tables']) && array_key_exists('query', $plan)) {
			return $plan;
		}

		$model = KenedoModel::getModel('ConfigboxModelConfig');
		$properties = $model->getProperties();

		$plan = array('names' => array(), 'tables' => array(), 'query' => null);
		$selects = array();
		$joins = array();
		$plainColumns = true;

		// The definitions that say storeExternally - a store's own settings fields included.
		foreach ($model->getEffectivePropertyDefinitions() as $name => $definition) {

			if (empty($definition['storeExternally'])) {
				continue;
			}

			if (!empty($definition['foreignTableName'])) {
				$plan['tables'][$definition['foreignTableName']] = $definition['foreignTableName'];
			}

			$cast = '';
			$property = isset($properties[$name]) ? $properties[$name] : null;

			if (!$property || $property->usesValueCallbacks() || $property->getStorageKind() !== 'column' || self::augmentsRecord($property)) {
				$plainColumns = false;
			}
			else {
				// As KenedoModel::getCastMap() casts it
				$dataType = (string) $property->getDataType();
				if (preg_match('/^(tinyint|smallint|mediumint|int|bigint)/i', $dataType)) {
					$cast = 'int';
				}
				elseif (preg_match('/^(decimal|float|double)/i', $dataType)) {
					$cast = 'float';
				}
				$selects = array_merge($selects, $property->getSelectsForGetRecord());
				$joins = array_merge($joins, $property->getJoinsForGetRecord());
			}

			$plan['names'][$name] = $cast;
		}

		$plan['tables'] = array_values($plan['tables']);

		if ($plainColumns && count($selects)) {
			$db = KenedoPlatform::getDb();
			$alias = $model->getModelName();
			$plan['query'] = "SELECT ".implode(", ", $selects)
				." FROM ".$db->getQuoted($model->getTableName())." AS ".$alias
				." ".implode(" ", $joins)
				." WHERE ".$db->getQuoted($alias).".".$db->getQuoted($model->getTableKey())." = 1";
		}

		ConfigboxCacheHelper::writeToCache($cacheKey, $plan);

		return $plan;

	}

	/**
	 * Whether a property type adds to the record in getRecord() beyond its column (its own
	 * appendDataForGetRecord()). Such a property cannot be read with a plain select.
	 *
	 * @param KenedoProperty $property
	 * @return bool
	 */
	protected static function augmentsRecord($property) {
		$method = new ReflectionMethod($property, 'appendDataForGetRecord');
		return $method->getDeclaringClass()->getName() !== 'KenedoProperty';
	}

	/**
	 * The files the settings model's property definitions come from, as modification times: the model,
	 * its customization files and the update scripts' directory. Part of the plan's cache key.
	 *
	 * @return string
	 */
	protected function getExternalPlanFingerprint() {

		$files = array(
			KenedoPlatform::p()->getComponentDir('com_configbox').'/models/config.php',
			KenedoPlatform::p()->getComponentDir('com_configbox').'/helpers/updates',
			KenedoPlatform::p()->getDirCustomization().'/model_property_customization',
			KenedoPlatform::p()->getDirCustomization().'/model_property_customization/config.php',
			KenedoPlatform::p()->getDirCustomization().'/model_property_customization/adminconfig.php',
		);

		$parts = array();
		foreach ($files as $file) {
			$parts[] = $file.'='.(file_exists($file) ? filemtime($file) : '-');
		}

		return implode('|', $parts);

	}

	/**
	 * Whether a side table the settings record joins is not there yet - asked only while an update
	 * script runs, so a normal request pays no query for it.
	 *
	 * WHY. Update scripts run in order on a fresh install (and on an upgrade across several versions),
	 * and some of them reach for code that reads settings: 3.8.18 builds the storefront's public user
	 * with ConfigboxUserHelper::initUserRecord(), which reads CbSettings. The settings record LEFT JOINs
	 * every side table, and `#__configbox_config_storefront_mcp` only comes with a later script - so the
	 * query failed, and the failure was logged (configbox_db_errors.log where the connection reports
	 * errors as return values, as on WordPress; the warning in loadExternalSettings() where mysqli
	 * throws, as on Joomla) on every fresh install, for a state that is expected and harmless. The
	 * catch in loadExternalSettings() could not prevent that: the database layer logs before it throws.
	 * Skipping the read gives exactly what the failed query gave - the main row's settings, the external
	 * keys unset - without the alarm.
	 *
	 * Outside an update script this answers false without asking: a missing table there is a real
	 * fault (code ahead of schema), and it should keep showing up in the log.
	 *
	 * @param string[] $tableNames With the #__ prefix
	 * @return bool
	 */
	protected function externalTablesMissing($tableNames) {

		if (!class_exists('ConfigboxUpdateHelper') || ConfigboxUpdateHelper::getScriptInProgress() === null) {
			return false;
		}

		foreach ($tableNames as $tableName) {
			if (ConfigboxUpdateHelper::tableExists($tableName) == false) {
				KLog::log('Settings stored in '.$tableName.' are not read yet: the table comes with a later update script (running: '.ConfigboxUpdateHelper::getScriptInProgress().').', 'debug');
				return true;
			}
		}

		return false;

	}

	protected function __construct() {

		if (empty(self::$override)) {
			$db = KenedoPlatform::getDb();
			$query = "SELECT * FROM `#__configbox_config` WHERE `id` = 1";
			$db->setQuery($query);
			$settings = $db->loadObject();

			if (!$settings) {
				KLog::log('There is no config row in configbox_config table', 'warning');
				return;
			}

			if (KenedoPlatform::getName() == 'magento2') {
                $objectManager = \Magento\Framework\App\ObjectManager::getInstance();
                $scopeConfig = $objectManager->get('Magento\Framework\App\Config\ScopeConfigInterface');
                $isTaxInclusive = $scopeConfig->getValue('tax/calculation/price_includes_tax', \Magento\Store\Model\ScopeInterface::SCOPE_STORE);
                $settings->enter_net = $isTaxInclusive ? false : true;
            } else {
				$settings->enter_net = true;
			}

            if (KenedoPlatform::getName() == 'magento2') {
				$settings->weightunits = '';
			}

		}
		else {
			$settings = self::$override;
		}

		foreach ($settings as $key=>$value) {
			$this->data[$key] = $value;

			// Legacy configuration constants - REMOVE WITH CB 4.0
			if (!defined('CONFIGBOX_'.strtoupper($key))) {
				define('CONFIGBOX_'.strtoupper($key),$value);
			}
			if (!defined('CBCHECKOUT_'.strtoupper($key))) {
				define('CBCHECKOUT_'.strtoupper($key),$value);
			}

		}

	}

	/**
	 * Read a setting directly as a property (e.g. $settings->enter_net). Backed by the data array,
	 * so it never creates a real (dynamic) property. Prefer get() in new code.
	 * @param string $key
	 * @return mixed NULL if unset
	 */
	public function __get($key) {
		return isset($this->data[$key]) ? $this->data[$key] : NULL;
	}

	public function __set($key, $value) {
		$this->data[$key] = $value;
	}

	public function __isset($key) {
		return isset($this->data[$key]);
	}

	public function __unset($key) {
		unset($this->data[$key]);
	}

	/**
	 * @param string $key
	 * @param mixed  $fallBackValue Optional - Fallback value in case the field is empty
	 *
	 * @return string
	 * @throws Exception If $key is empty or setting does not exist
	 */
	public function get($key, $fallBackValue = NULL) {

		if (empty($key) || !is_string($key)) {
			KLog::log('Setting requested with empty key.', 'error');
			throw new Exception('Setting requested with empty key.');
		}

		// A missing key returns the fallback (NULL by default) rather than throwing. Formerly there
		// was a declared property per key and get() threw for anything undeclared; now that the keys
		// are just whatever the config row carries, "unknown" and "not set on this install" are no
		// longer distinguishable — and throwing broke callers that read a setting the row doesn't
		// have yet (e.g. mid-migration, when 3.5.2 asks for the renamed label_question_custom_1 while
		// the row still has label_element_custom_1). Behaviour for keys that DO exist is unchanged.
		return isset($this->data[$key]) ? $this->data[$key] : $fallBackValue;
	}

	/**
	 * Gets you all settings as key/value pairs
	 * @return mixed[]
	 */
	public function getAll() {
		$settings = array();
		foreach ($this->data as $key=>$value) {
			if (is_scalar($value)) {
				$settings[$key] = $value;
			}
		}
		return $settings;
	}

	public function override($key, $value) {
		$this->data[$key] = $value;
	}

}
