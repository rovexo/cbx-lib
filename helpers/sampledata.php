<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The sample data seeder - one for Joomla, WordPress and Magento.
 * ===============================================================
 *
 * Reads `sampledata/definition.php` and makes a site look like it says: the demo catalogue, customer
 * groups, sales partners with territories, regional sales managers, companies with people, a dated
 * history of quotes and orders in every state, invitations and agent activity - and, as a second
 * layer, the small marked set the E2E suites rely on. `configbox:sampledata:seed` runs it; the
 * reference is docs/testing/sample-data.md.
 *
 * WHAT IT PROMISES
 *
 *   Idempotent.     Every record is found again by a natural key (see the definition's header). A
 *                   second run reports everything as left alone and writes nothing.
 *   Re-runnable.    A run that was interrupted is finished by the next one: each record is checked
 *                   on its own, and the two bulk parts (a product, the generated history) are one
 *                   transaction each.
 *   Platform-neutral. No host code in here. What only a host can do goes through OPTIONAL methods on
 *                   the platform object, looked up with method_exists() - see HOOKS below.
 *   No host users.  An account is somebody the host already knows. It is found by its e-mail address
 *                   through the platform and tied to a company; one the host does not know is
 *                   skipped and reported. No password is read, set or printed anywhere in here.
 *   Not on a live store. seed() refuses unless the install says it is a dev or demo site - see
 *                   checkGuard().
 *
 * HOW IT WRITES
 *
 * Through the component's own code where that code does the write without telling anybody:
 * the customer group and product list models, the product-transfer importer, the entity API (the
 * builders), ConfigboxCommerce2Company::create(), ::setManager(), ::addPersonParty(), the territory
 * helper, the party model, Commerce2CommissionService. Where the component's service ALSO sends
 * mail or webhooks (a partner application, releasing or accepting a quote, an approval, an
 * invitation) the rows are written directly, in the state the service would leave them in: the people
 * of a demo do not exist, and a seeder that mails them on every run is worse than one that does not
 * exercise the mailer. The two-year history is written directly for a second reason: it is over a
 * thousand documents.
 *
 * HOOKS - optional methods on KenedoPlatform::p(), every one checked with method_exists():
 *
 *   sampleDataIsDemoSite(): bool                      the host knows this is a dev/demo site
 *   sampleDataFindPlatformUserId($email): int         the host user with that e-mail address
 *                                                     (default: getUserIdByUsername($email))
 *   sampleDataAfterProduct($productId, $sku, $entry, $isNew)
 *                                                     a product of the catalogue exists - map it to a
 *                                                     host product, make its URL rewrites
 *   sampleDataAfterCatalog(array $productIdsBySku, array $listIdsByKey, $layer)
 *                                                     the catalogue is complete - menu items, pages
 *   sampleDataAfterSeed(array $report)                everything is done - caches, search index
 *
 * @see ConfigboxCliHelper::seedSampleData() the console's way in
 */
class ConfigboxSampleDataHelper {

	/** The environment variable that marks a dev or demo site ('1'). */
	const ENV_SWITCH = 'CB_SAMPLE_DATA';

	const LAYER_DEMO = 'demo';
	const LAYER_SUITE = 'suite';

	/** String types in #__configbox_strings this file looks up by. */
	const STR_PRODUCT_TITLE = 1;
	const STR_PRODUCT_DESCRIPTION = 11;
	const STR_QUESTION_TITLE = 4;
	const STR_ANSWER_TITLE = 5;
	const STR_LIST_TITLE = 20;

	/** @var array|null The run in progress: options, counters, lines, ids. */
	protected static $run = null;

	// ================================================================================================
	// What there is
	// ================================================================================================

	/** @return string The directory of the definition, the packages and the builders. */
	public static function getDataDir() {
		return dirname(__DIR__).'/sampledata';
	}

	/** What seed() answers where the sampledata folder is not there. */
	const UNAVAILABLE_MESSAGE = 'Sample data isn\'t part of release packages; it\'s available in development checkouts (the component repository).';

	/**
	 * Whether the sample data is on this install. Release packages leave the sampledata folder out
	 * (since 4.0.1); development checkouts have it. This file ships either way so the command can say
	 * so instead of failing on the require of a missing definition.
	 *
	 * @return bool
	 */
	public static function isAvailable() {
		return is_file(self::getDataDir().'/definition.php');
	}

	/** @return array The definition, as sampledata/definition.php returns it. */
	public static function getDefinition() {
		return require self::getDataDir().'/definition.php';
	}

	/** @return string[] layer => what it is */
	public static function getLayers() {
		return array(
			self::LAYER_DEMO  => 'What a person clicking through the site finds.',
			self::LAYER_SUITE => 'The marked fixtures the E2E suites rely on.',
		);
	}

	/**
	 * The sections, in the order they run. A later one may need what an earlier one made.
	 *
	 * @return string[] section => what it makes
	 */
	public static function getSections() {
		return array(
			'logo'        => 'The store\'s logo alone (the store section includes it)',
			'store'       => 'The demo store: logo and company details (Store information), each only where the store has none of its own',
			'settings'    => 'Commerce switched on, sales territories on, the store-wide percentages',
			'groups'      => 'Customer groups',
			'materials'   => 'The parts, kits and part source the products\' materials lists point at',
			'catalog'     => 'Product lists and products',
			'managers'    => 'Regional sales managers',
			'companies'   => 'Sales partners with territories and percentages, companies that buy for themselves',
			'people'      => 'Employees with roles and limits, the partners\' customers, single customers, addresses',
			'requests'    => 'People waiting for a sales partner account',
			'history'     => 'Two years of generated quotes and orders',
			'documents'   => 'One quote or order for every state',
			'invitations' => 'Invitations in every state',
			'activity'    => 'Agent activity entries',
			'accounts'    => 'The shared accounts tied to their companies',
		);
	}

	// ================================================================================================
	// The guard
	// ================================================================================================

	/**
	 * Whether this install may be seeded. Sample data on a live store is hundreds of made-up orders
	 * in the figures, so the answer is no unless the install says it is a dev or demo site: the
	 * environment variable CB_SAMPLE_DATA=1 (or the test automation switch CB_TESTAUTOMATION_CLI=1)
	 * in the process, or a platform that answers sampleDataIsDemoSite(). A store with Commerce live
	 * is refused even then. `force` overrides both.
	 *
	 * @param bool $force
	 * @return array{allowed:bool, reason:string}
	 */
	public static function checkGuard($force = false) {

		if ($force) {
			return array('allowed' => true, 'reason' => '');
		}

		if (class_exists('ConfigboxCommerce2Settings') && ConfigboxCommerce2Settings::isLive()) {
			return array('allowed' => false, 'reason' => 'Commerce is live on this store. Sample data does not belong on a live store; use the force option if this really is a test site.');
		}

		if (self::isMarkedDemoSite()) {
			return array('allowed' => true, 'reason' => '');
		}

		return array('allowed' => false, 'reason' => 'This site is not marked as a dev or demo site. Set '.self::ENV_SWITCH.'=1 in the environment of the command, or use the force option.');
	}

	/**
	 * Whether the install SAYS it is a dev or demo site - the environment variable CB_SAMPLE_DATA=1 (or
	 * the test automation switch), or a platform that answers sampleDataIsDemoSite() - and Commerce is not
	 * live. The force option does not make a site marked: what only a marked site gets (the demo store's
	 * identity written over the store's own details) never happens on a site that was merely forced.
	 *
	 * @return bool
	 */
	public static function isMarkedDemoSite() {

		if (class_exists('ConfigboxCommerce2Settings') && ConfigboxCommerce2Settings::isLive()) {
			return false;
		}

		$platform = KenedoPlatform::p();

		return (getenv(self::ENV_SWITCH) === '1' || getenv('CB_TESTAUTOMATION_CLI') === '1'
			|| (method_exists($platform, 'sampleDataIsDemoSite') && $platform->sampleDataIsDemoSite()));
	}

	/**
	 * Whether the host shop runs checkout (Magento): there a ConfigBox order without a host order is
	 * wrong, so the seeder makes orders only through the platform's optional hook
	 * createHostOrderForSeed() and leaves them out where the platform has none.
	 *
	 * THE HOOK, on the platform object (KenedoPlatform::p()), looked up with method_exists():
	 *
	 *   public function createHostOrderForSeed(int $quoteId, string $status, bool $paid, string $date)
	 *
	 *   $quoteId  a quote the seeder froze for the order (status 'accepted', the customer's addresses,
	 *             currency and prices) - the host places its order from it, as for an agent's order
	 *   $status   pending | confirmed | shipped | completed | cancelled - the state the order shows
	 *   $paid     whether it is paid
	 *   $date     when it was placed, 'Y-m-d H:i:s' UTC
	 *   returns   the id of the cbx_order mirroring the host order (int), or null where none could be
	 *             placed. The seeder then gives that order its number and dates, as it does its own.
	 *
	 * @return bool
	 */
	protected static function hostOwnsCheckout() {
		return (bool) ConfigboxCommerce2Settings::hostOwnsCheckout();
	}

	// ================================================================================================
	// The run
	// ================================================================================================

	/**
	 * Seeds the sample data.
	 *
	 * @param array $options layer ('demo'|'suite'|'all', default 'demo'), sections (string[], empty =
	 *                       all), dryRun (bool), reset (bool: remove the Commerce data the seeder
	 *                       owns in the chosen sections first), force (bool), report (bool: add the
	 *                       inventory), onLine (callable(string $level, string $text): progress)
	 * @return array ok (bool), dryRun, layers, sections, lines[] (level, text), counts[layer][section]
	 *               [created|updated|unchanged|removed|skipped], totals, inventory (with report),
	 *               errors[]
	 */
	public static function seed(array $options = array()) {

		$layer = isset($options['layer']) ? (string) $options['layer'] : self::LAYER_DEMO;
		$layers = ($layer === 'all') ? array_keys(self::getLayers()) : array($layer);
		$sections = !empty($options['sections']) ? array_values((array) $options['sections']) : array_keys(self::getSections());

		// A release install: no folder, nothing to seed. Answered before the guard and the option checks,
		// so the reason is the first thing said - and before anything requires the missing definition
		// (a fatal no wrapper's catch would see).
		if (!self::isAvailable()) {
			return array(
				'ok'          => false,
				'unavailable' => true,
				'dryRun'      => !empty($options['dryRun']),
				'layers'      => $layers,
				'sections'    => $sections,
				'lines'       => array(),
				'counts'      => array(),
				'errors'      => array(self::UNAVAILABLE_MESSAGE),
				'languages'   => array(),
				'totals'      => self::getTotals(array()),
			);
		}

		self::$run = array(
			'dryRun'  => !empty($options['dryRun']),
			'reset'   => !empty($options['reset']),
			'onLine'  => isset($options['onLine']) && is_callable($options['onLine']) ? $options['onLine'] : null,
			'lines'   => array(),
			'counts'  => array(),
			'errors'  => array(),
			'ids'     => array(),
			'layer'   => '',
			'section' => '',
			'languages' => array(),
			'managerChanged' => false,
			'sections' => array(),
			'now'     => KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
		);

		$report = array('ok' => false, 'dryRun' => self::$run['dryRun'], 'layers' => $layers, 'sections' => $sections);

		try {

			foreach ($layers as $name) {
				if (!isset(self::getLayers()[$name])) {
					throw new KenedoValidationException('"'.$name.'" is not a layer. Use demo, suite or all.');
				}
			}

			foreach ($sections as $name) {
				if (!isset(self::getSections()[$name])) {
					throw new KenedoValidationException('"'.$name.'" is not a section. Use one of: '.implode(', ', array_keys(self::getSections())).'.');
				}
			}

			$guard = self::checkGuard(!empty($options['force']));

			if (!$guard['allowed']) {
				throw new KenedoValidationException('Refused: '.$guard['reason']);
			}

			$definition = self::getDefinition();

			self::resolveLanguages($definition['languages']);

			// Removing the people takes the documents raised by them along - they are made again.
			if (self::$run['reset'] && in_array('people', $sections, true) && !in_array('documents', $sections, true)) {
				$sections[] = 'documents';
				self::line('note', 'Resetting the people also resets the documents they raised.');
			}

			// In the order the sections are declared, whatever order they were named in.
			$sections = array_values(array_intersect(array_keys(self::getSections()), $sections));
			$report['sections'] = $sections;
			self::$run['sections'] = $sections;

			foreach ($layers as $name) {

				self::$run['layer'] = $name;
				$data = $definition[$name];
				$data['taxRate'] = $definition['taxRate'];

				self::line('title', ucfirst($name).' layer'.(self::$run['dryRun'] ? ' (dry run - nothing is written)' : ''));

				// The lists that are there already, for the sections that run without the catalogue.
				foreach ($data['lists'] as $listKey => $list) {
					$listId = self::findListId(reset($list['title']));
					if ($listId) {
						self::remember('list', $listKey, $listId);
					}
				}

				if (self::$run['reset']) {
					self::reset($data, $sections);
				}

				foreach ($sections as $section) {

					self::$run['section'] = $section;
					$method = 'seed'.ucfirst($section);

					try {
						self::$method($data);
					}
					catch (Throwable $e) {
						$message = ($e instanceof KenedoException) ? $e->getContextualMessage() : $e->getMessage();
						self::$run['errors'][] = $name.' / '.$section.': '.$message;
						self::line('error', $section.': '.$message);
					}

					self::line('section', self::describeSection($name, $section));
				}
			}

			if (!self::$run['dryRun']) {
				self::flushCaches();
			}

			$report['ok'] = (count(self::$run['errors']) === 0);
		}
		catch (Throwable $e) {
			self::$run['errors'][] = $e->getMessage();
			self::line('error', $e->getMessage());
		}

		$report['lines'] = self::$run['lines'];
		$report['counts'] = self::$run['counts'];
		$report['errors'] = self::$run['errors'];
		$report['languages'] = self::$run['languages'];
		$report['totals'] = self::getTotals(self::$run['counts']);

		if (!empty($options['report'])) {
			try {
				$report['inventory'] = self::getInventory($layers);
			}
			catch (Throwable $e) {
				$report['inventory'] = array();
			}
		}

		$platform = KenedoPlatform::p();

		if ($report['ok'] && !self::$run['dryRun'] && method_exists($platform, 'sampleDataAfterSeed')) {
			$platform->sampleDataAfterSeed($report);
		}

		self::$run = null;

		return $report;
	}

	/** Forget what the component looked up before the seeder wrote behind its back. */
	protected static function flushCaches() {

		ConfigboxCommerce2Settings::flushCache();
		ConfigboxCommerce2Company::flushCache();
		ConfigboxCommerce2Partner::flushCache();
		ConfigboxCommerce2Mandate::flushCache();
		ConfigboxCommerce2Territory::flushCache();

		// What the storefront reads of the catalogue is cached; a new product is invisible without this.
		if (!empty(self::$run['catalogChanged'])) {
			ConfigboxCacheHelper::purgeCache();
		}
	}

	// ================================================================================================
	// Reporting
	// ================================================================================================

	/**
	 * @param string $level title | section | line | note | warning | error
	 * @param string $text
	 */
	protected static function line($level, $text) {

		self::$run['lines'][] = array('level' => $level, 'text' => $text);

		if (self::$run['onLine']) {
			call_user_func(self::$run['onLine'], $level, $text);
		}
	}

	/**
	 * Counts one record of the section in progress.
	 *
	 * @param string $what   created | updated | unchanged | removed | skipped
	 * @param string $detail Said for everything but 'unchanged' - a second run stays quiet.
	 * @param int    $number
	 */
	protected static function count($what, $detail = '', $number = 1) {

		$layer = self::$run['layer'];
		$section = self::$run['section'];

		if (!isset(self::$run['counts'][$layer][$section])) {
			self::$run['counts'][$layer][$section] = array('created' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0, 'skipped' => 0);
		}

		self::$run['counts'][$layer][$section][$what] += $number;

		if ($detail !== '' && $what !== 'unchanged') {
			$words = array('created' => self::$run['dryRun'] ? 'would create' : 'made', 'updated' => self::$run['dryRun'] ? 'would update' : 'updated',
				'removed' => self::$run['dryRun'] ? 'would remove' : 'removed', 'skipped' => 'skipped');
			self::line($what === 'skipped' ? 'warning' : 'line', '  '.$words[$what].': '.$detail);
		}
	}

	/** @return string One line for a section: its name and what happened, zero counts left out. */
	protected static function describeSection($layer, $section) {

		$counts = isset(self::$run['counts'][$layer][$section]) ? self::$run['counts'][$layer][$section] : array();

		return str_pad($section, 12).self::describeCounts($counts);
	}

	/**
	 * Counts in words. Zeroes are left out, and the words are chosen so that a run that changed
	 * nothing says so and nothing else.
	 *
	 * @param array $counts
	 * @return string
	 */
	public static function describeCounts(array $counts) {

		$words = array('created' => 'new', 'updated' => 'updated', 'removed' => 'removed', 'skipped' => 'skipped', 'unchanged' => 'left alone');
		$bits = array();

		foreach ($words as $key => $word) {
			if (!empty($counts[$key])) {
				$bits[] = $counts[$key].' '.$word;
			}
		}

		return $bits ? implode(', ', $bits) : 'nothing to do';
	}

	/** @return array created, updated, unchanged, removed, skipped - over all layers and sections */
	public static function getTotals(array $counts) {

		$totals = array('created' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0, 'skipped' => 0);

		foreach ($counts as $sections) {
			foreach ($sections as $section) {
				foreach ($section as $what => $number) {
					$totals[$what] += $number;
				}
			}
		}

		return $totals;
	}

	// ================================================================================================
	// Languages
	// ================================================================================================

	/**
	 * Decides which language of the site each language of the definition is written in, and makes
	 * sure ConfigBox has those active - BEFORE anything is saved: a translatable field saved for a
	 * language that is not active is dropped without a word.
	 *
	 * A site that has the definition's tag uses it. One that has the same language under another
	 * region (en-US for en-GB, de-AT for de-DE) uses that. A site without the first language at all
	 * is refused; without a further one, its texts are left out and the run says so.
	 *
	 * @param string[] $wanted The definition's language tags; the first is the fallback
	 */
	protected static function resolveLanguages(array $wanted) {

		$db = KenedoPlatform::getDb();
		$hostTags = array_keys((array) KenedoPlatform::p()->getLanguages());

		$db->setQuery("SELECT `tag` FROM `#__configbox_active_languages`");
		$active = (array) $db->loadResultList();

		$map = array();

		foreach ($wanted as $index => $tag) {

			$target = null;

			foreach (array_merge($active, $hostTags) as $candidate) {
				if ($candidate === $tag) {
					$target = $candidate;
					break;
				}
			}

			if ($target === null) {
				foreach (array_merge($active, $hostTags) as $candidate) {
					if (strtolower(substr($candidate, 0, 2)) === strtolower(substr($tag, 0, 2))) {
						$target = $candidate;
						break;
					}
				}
			}

			if ($target === null) {

				if ($index === 0) {
					throw new KenedoValidationException('The site has no language for '.$tag.' (found: '.implode(', ', $hostTags).'). Add the language on the host first, then seed.');
				}

				self::line('warning', 'The site has no language for '.$tag.' - its texts are left out. Add the language on the host and run again to get them.');
				continue;
			}

			$map[$tag] = $target;

			if (!in_array($target, $active, true)) {

				if (!self::$run['dryRun']) {
					$db->setPreparedQuery("INSERT INTO `#__configbox_active_languages` (`tag`) VALUES (:tag)", array('tag' => $target));
					$db->query();
					ConfigboxCacheHelper::purgeCache();
				}

				$active[] = $target;
				self::line('note', ($target === $tag ? $tag : $tag.' (as '.$target.')').' '.(self::$run['dryRun'] ? 'would be' : 'was').' added to ConfigBox\'s active languages.');
			}
			elseif ($target !== $tag) {
				self::line('note', 'Texts in '.$tag.' are written as '.$target.' on this site.');
			}
		}

		self::$run['languages'] = $map;
	}

	/**
	 * A translatable field's values, keyed the way a Kenedo model and the entity API read them
	 * (`title_en_GB`), in the languages this site has.
	 *
	 * @param string   $field
	 * @param string[] $byLanguage definition tag => text
	 * @return array
	 */
	public static function texts($field, array $byLanguage) {

		$out = array();
		$fallback = reset($byLanguage);

		foreach (self::$run['languages'] as $tag => $target) {
			$out[KenedoLanguageHelper::getTranslationKey($field, $target)] = isset($byLanguage[$tag]) ? $byLanguage[$tag] : $fallback;
		}

		return $out;
	}

	/** @return string The site's tag for the definition's first language - what titles are looked up in. */
	protected static function primaryLanguage() {
		return (string) reset(self::$run['languages']);
	}

	// ================================================================================================
	// Small tools
	// ================================================================================================

	/**
	 * A record ready to hand to a Kenedo model: the existing row, or a fresh object built from the
	 * table's own column defaults (a model does not fall back to them by itself).
	 *
	 * @param string   $table
	 * @param int|null $id
	 * @return object
	 */
	protected static function recordBase($table, $id) {

		$db = KenedoPlatform::getDb();

		if ($id) {
			$db->setQuery("SELECT * FROM `".$table."` WHERE `id` = ".(int) $id);
			return $db->loadObject();
		}

		$data = new stdClass();

		$db->setQuery("SHOW COLUMNS FROM `".$table."`");

		foreach ((array) $db->loadObjectList() as $column) {

			if ($column->Field === 'id') {
				$data->id = null;
				continue;
			}

			$value = $column->Default;

			if ($value === null && $column->Null !== 'YES') {
				$value = preg_match('/int|decimal|float|double/i', $column->Type) ? 0 : '';
			}

			$data->{$column->Field} = $value;
		}

		return $data;
	}

	/**
	 * Which of the wanted values a row does not have yet. Numbers compare as numbers, so 5 and
	 * '5.0000' are the same.
	 *
	 * @param object|null $row
	 * @param array       $wanted column => value
	 * @return array The columns that differ, with the wanted value
	 */
	protected static function diff($row, array $wanted) {

		$changes = array();

		foreach ($wanted as $column => $value) {

			$current = ($row && property_exists($row, $column)) ? $row->$column : null;

			if ($value === null || $current === null) {
				$same = ($value === null && $current === null);
			}
			elseif (is_numeric($value) && is_numeric($current)) {
				$same = (abs((float) $value - (float) $current) < 0.00005);
			}
			else {
				$same = ((string) $value === (string) $current);
			}

			if (!$same) {
				$changes[$column] = $value;
			}
		}

		return $changes;
	}

	/**
	 * Writes columns of one row, NULLs included (updateObject() leaves those out).
	 *
	 * @param string $table
	 * @param int    $id
	 * @param array  $changes column => value
	 */
	protected static function updateColumns($table, $id, array $changes) {

		if (!$changes) {
			return;
		}

		$sets = array();
		$params = array('row_id' => (int) $id);

		foreach ($changes as $column => $value) {
			if ($value === null) {
				$sets[] = "`".$column."` = NULL";
			}
			else {
				$sets[] = "`".$column."` = :c_".$column;
				$params['c_'.$column] = $value;
			}
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".$table."` SET ".implode(', ', $sets)." WHERE `id` = :row_id", $params);
		$db->query();
	}

	/** @return string A date and time so many seconds before the run started, in UTC. */
	protected static function ago($seconds) {
		return gmdate('Y-m-d H:i:s', strtotime(self::$run['now'].' UTC') - (int) $seconds);
	}

	/** @return int The id of the record remembered under a key, 0 when there is none */
	protected static function id($kind, $key) {
		$layer = self::$run['layer'];
		return isset(self::$run['ids'][$layer][$kind][$key]) ? (int) self::$run['ids'][$layer][$kind][$key] : 0;
	}

	protected static function remember($kind, $key, $id) {
		self::$run['ids'][self::$run['layer']][$kind][$key] = (int) $id;
	}

	/** @return int */
	protected static function findCompanyId($name) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_company` WHERE `company_name` = :name ORDER BY `id` LIMIT 1", array('name' => $name));
		return (int) $db->loadResult();
	}

	/** @return int The company a key of the definition stands for - made in this run, or found by name. */
	protected static function companyId(array $data, $key) {

		$id = self::id('company', $key);

		if (!$id && isset($data['companies'][$key])) {
			$id = self::findCompanyId($data['companies'][$key]['name']);
			if ($id) {
				self::remember('company', $key, $id);
			}
		}

		return $id;
	}

	/** @return object|null The cbx_company row */
	protected static function companyRow($id) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_company` WHERE `id` = ".(int) $id);
		return $db->loadObject();
	}

	/** @return int */
	protected static function findPartyId($email) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_party` WHERE `email` = :email ORDER BY `id` LIMIT 1", array('email' => $email));
		return (int) $db->loadResult();
	}

	/** @return int */
	protected static function findGroupId($title) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_groups` WHERE `title` = :title ORDER BY `id` LIMIT 1", array('title' => $title));
		return (int) $db->loadResult();
	}

	/** @return int */
	protected static function groupId(array $data, $key) {

		$id = self::id('group', $key);

		if (!$id && isset($data['groups'][$key])) {
			$id = self::findGroupId($data['groups'][$key]['title']);
		}

		return $id;
	}

	/** @return int The first product with that SKU, 0 when there is none */
	protected static function findProductId($sku) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_products` WHERE `sku` = :sku ORDER BY `id` LIMIT 1", array('sku' => $sku));
		return (int) $db->loadResult();
	}

	/** @return int A product that has no SKU and that title (in any language), 0 when there is none */
	protected static function findProductWithoutSku($title) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT p.`id` FROM `#__configbox_products` AS p JOIN `#__configbox_strings` AS s ON s.`key` = p.`id` AND s.`type` = ".self::STR_PRODUCT_TITLE."
			WHERE (p.`sku` = '' OR p.`sku` IS NULL) AND s.`text` = :title ORDER BY p.`id` LIMIT 1", array('title' => $title));
		return (int) $db->loadResult();
	}

	/** @return int A product list by its title in any language, 0 when there is none */
	protected static function findListId($title) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT s.`key` FROM `#__configbox_strings` AS s JOIN `#__configbox_lists` AS l ON l.`id` = s.`key`
			WHERE s.`type` = ".self::STR_LIST_TITLE." AND s.`text` = :title ORDER BY s.`key` LIMIT 1", array('title' => $title));
		return (int) $db->loadResult();
	}

	// ================================================================================================
	// Reset - the Commerce data the seeder owns, and nothing else
	// ================================================================================================

	/**
	 * Removes what the seeder made of the things that pile up or go stale: the generated history,
	 * the fixed documents, the people, requests, invitations and activity entries. Never a company,
	 * a manager, a customer group or a product - those are found by name and kept.
	 *
	 * @param array    $data     The layer's definition
	 * @param string[] $sections
	 */
	protected static function reset(array $data, array $sections) {

		$db = KenedoPlatform::getDb();
		$dry = self::$run['dryRun'];
		$domain = '%@'.$data['domain'];

		$remove = function($section, $what, $countSql, $deleteSql, array $params = array()) use ($db, $dry) {

			self::$run['section'] = $section;

			$db->setPreparedQuery($countSql, $params);
			$number = (int) $db->loadResult();

			if (!$number) {
				return;
			}

			if (!$dry) {
				$db->setPreparedQuery($deleteSql, $params);
				$db->query();
			}

			self::count('removed', $number.' '.$what, $number);
		};

		if (in_array('activity', $sections, true)) {
			$remove('activity', 'agent activity entries', "SELECT COUNT(*) FROM `#__configbox_agent_log` WHERE `connection_key` = :k",
				"DELETE FROM `#__configbox_agent_log` WHERE `connection_key` = :k", array('k' => self::activityKey()));
		}

		if (in_array('invitations', $sections, true)) {
			$remove('invitations', 'invitations', "SELECT COUNT(*) FROM `#__cbx_invitation` WHERE `email` LIKE :d",
				"DELETE FROM `#__cbx_invitation` WHERE `email` LIKE :d", array('d' => $domain));
		}

		if (in_array('documents', $sections, true) && !empty($data['documents'])) {
			$remove('documents', 'orders', "SELECT COUNT(*) FROM `#__cbx_order` WHERE `order_number` LIKE :p",
				"DELETE FROM `#__cbx_order` WHERE `order_number` LIKE :p", array('p' => $data['documents']['orderPrefix'].'%'));
			$remove('documents', 'quotes', "SELECT COUNT(*) FROM `#__cbx_quote` WHERE `quote_number` LIKE :p",
				"DELETE FROM `#__cbx_quote` WHERE `quote_number` LIKE :p", array('p' => $data['documents']['quotePrefix'].'%'));
		}

		if (in_array('history', $sections, true) && !empty($data['history'])) {
			self::$run['section'] = 'history';
			self::removeHistory($data['history']);
		}

		if (in_array('requests', $sections, true)) {
			foreach ($data['requests'] as $request) {
				$remove('requests', 'request of '.$request['email'], "SELECT COUNT(*) FROM `#__cbx_party` WHERE `email` = :e",
					"DELETE FROM `#__cbx_party` WHERE `email` = :e", array('e' => $request['email']));
			}
		}

		if (in_array('people', $sections, true)) {

			// Everybody at the layer's domain but the history's buyers (they go with the history), the
			// people waiting for an account (the requests section's) and a company's own party.
			$buyers = !empty($data['history']) ? str_replace('%d', '%', $data['history']['buyerEmail']) : '';
			$keep = array_merge(array(''), array_column($data['requests'], 'email'));
			$params = array('d' => $domain, 'b' => $buyers);
			$marks = array();

			foreach ($keep as $n => $email) {
				$marks[] = ':k'.$n;
				$params['k'.$n] = $email;
			}

			$where = "`email` LIKE :d AND `email` NOT LIKE :b AND `email` NOT IN (".implode(', ', $marks).") AND `id` NOT IN (SELECT `party_id` FROM `#__cbx_company`)";

			$remove('people', 'people and customers', "SELECT COUNT(*) FROM `#__cbx_party` WHERE ".$where, "DELETE FROM `#__cbx_party` WHERE ".$where, $params);
		}

		if (!$dry) {
			self::flushCaches();
		}
	}

	// ================================================================================================
	// settings
	// ================================================================================================

	protected static function seedSettings(array $data) {

		$settings = $data['settings'];
		$dry = self::$run['dryRun'];

		// Store settings of the settings table (#__configbox_config), written on every run.
		if (!empty($data['config'])) {

			$db = KenedoPlatform::getDb();
			$columns = ConfigboxUpdateHelper::getColumnNames('#__configbox_config');

			foreach ($data['config'] as $key => $value) {

				if (!isset($columns[$key])) {
					self::line('note', 'The setting '.$key.' does not exist on this install - skipped.');
					continue;
				}

				$db->setQuery("SELECT ".$db->getQuoted($key)." FROM `#__configbox_config` WHERE `id` = 1");
				$current = $db->loadResult();

				if ((string) $current === (string) $value) {
					self::count('unchanged');
					continue;
				}

				if (!$dry) {
					$db->setPreparedQuery("UPDATE `#__configbox_config` SET ".$db->getQuoted($key)." = :value WHERE `id` = 1", array('value' => (string) $value));
					$db->query();
				}

				self::count('updated', 'setting '.$key.' = '.$value);
			}
		}

		if (!empty($data['currencies'])) {
			self::seedCurrencies($data['currencies']);
		}

		if (!empty($settings['mode']) && ConfigboxCommerce2Settings::get('mode', 'off') === 'off') {
			if (!$dry) {
				ConfigboxCommerce2Settings::setMode($settings['mode']);
			}
			self::count('updated', 'Commerce switched to '.$settings['mode']);
		}
		else {
			self::count('unchanged');
		}

		foreach ($settings['always'] as $key => $value) {
			if ((string) ConfigboxCommerce2Settings::get($key, '') !== (string) $value) {
				if (!$dry) {
					ConfigboxCommerce2Settings::set($key, (string) $value);
				}
				self::count('updated', 'setting '.$key.' = '.$value);
			}
			else {
				self::count('unchanged');
			}
		}

		if ($settings['ifUnset']) {

			$allUnset = true;

			foreach ($settings['ifUnset'] as $key => $value) {
				if ((float) ConfigboxCommerce2Settings::get($key, 0) != 0.0) {
					$allUnset = false;
				}
			}

			foreach ($settings['ifUnset'] as $key => $value) {
				if ($allUnset) {
					if (!$dry) {
						ConfigboxCommerce2Settings::set($key, (string) $value);
					}
					self::count('updated', 'setting '.$key.' = '.$value);
				}
				else {
					self::count('unchanged');
				}
			}
		}

		if (!$dry) {
			ConfigboxCommerce2Settings::flushCache();
		}
	}

	/**
	 * The currencies the demo's documents are written in, made through the currency model where the
	 * store has no currency of that code. A currency the store has - its rate, its symbol, whether it is
	 * active - is left as the store keeps it.
	 *
	 * @param array[] $currencies code, symbol, rate, title (definition tag => text)
	 */
	protected static function seedCurrencies(array $currencies) {

		$db = KenedoPlatform::getDb();

		foreach ($currencies as $currency) {

			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_currencies` WHERE `code` = :code LIMIT 1", array('code' => $currency['code']));

			if ((int) $db->loadResult()) {
				self::count('unchanged');
				continue;
			}

			if (!self::$run['dryRun']) {

				$db->setQuery("SELECT COALESCE(MAX(`ordering`), 0) + 1 FROM `#__configbox_currencies`");
				$ordering = (int) $db->loadResult();

				$row = self::recordBase('#__configbox_currencies', null);
				$row->code = $currency['code'];
				$row->symbol = $currency['symbol'];
				$row->multiplicator = $currency['rate'];
				$row->base = 0;
				$row->default = 0;
				$row->published = 1;
				$row->ordering = $ordering;

				foreach (self::texts('title', $currency['title']) as $field => $text) {
					$row->$field = $text;
				}

				$model = KenedoModel::getModel('ConfigboxModelCurrencies');

				if (!$model->store($row)) {
					throw new Exception('The currency '.$currency['code'].' could not be saved: '.implode(' / ', (array) $model->getErrors()));
				}

				self::$run['catalogChanged'] = true;
			}

			self::count('created', 'currency '.$currency['code'].' at '.$currency['rate'].' to the base currency');
		}
	}

	/**
	 * An enabled currency of the store by its ISO code.
	 *
	 * @param string $code
	 * @return int 0 when the store has none of that code, or it is not active
	 */
	protected static function currencyId($code) {

		if ((string) $code === '') {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_currencies` WHERE `code` = :code AND `published` = 1 LIMIT 1", array('code' => (string) $code));

		return (int) $db->loadResult();
	}

	// ================================================================================================
	// logo
	// ================================================================================================

	/**
	 * Puts the demo logo in place as the store's logo - the file in the data folder where an upload
	 * in Store information puts it, and its name in the store record.
	 *
	 * The file is named `<store id>-demo-<content hash>.<ext>`, which an upload never produces (uploads
	 * are `<id>-<number>.<ext>`). That is how a later run tells its own logo from the store's: its own
	 * is replaced when the shipped file changed, the store's own is never touched.
	 *
	 * @param array $data The layer's definition
	 */
	protected static function seedLogo(array $data) {

		if (empty($data['logo'])) {
			return;
		}

		$source = self::getDataDir().'/'.$data['logo'];

		if (!is_file($source)) {
			throw new KenedoValidationException('The logo file sampledata/'.$data['logo'].' is missing.');
		}

		$storeId = (int) ConfigboxStoreHelper::getStoreId();
		$fileName = $storeId.'-demo-'.substr(md5_file($source), 0, 10).'.'.strtolower(pathinfo($source, PATHINFO_EXTENSION));
		$folder = KenedoPlatform::p()->getDirDataStore().'/public/shoplogos';

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `shoplogo` FROM `#__configbox_shopdata` WHERE `id` = :id", array('id' => $storeId));
		$current = (string) $db->loadResult();
		$currentExists = ($current !== '' && is_file($folder.'/'.$current));

		if ($current === $fileName && $currentExists) {
			self::count('unchanged');
			return;
		}

		// A logo of the store's own stays - except on a site marked as a dev or demo site, where the demo
		// identity (the definition's `identity`) includes the logo. The store's file stays in the folder.
		$ownLogo = ($currentExists && strpos($current, $storeId.'-demo-') !== 0);

		if ($ownLogo && (empty($data['identity']) || !self::isMarkedDemoSite())) {
			self::line('note', 'The store has a logo of its own ('.$current.') - left as it is.');
			self::count('unchanged');
			return;
		}

		if (!self::$run['dryRun']) {

			if (!is_dir($folder) && !mkdir($folder, 0777, true) && !is_dir($folder)) {
				throw new KenedoValidationException('Could not make the folder '.$folder.'.');
			}

			if (!copy($source, $folder.'/'.$fileName)) {
				throw new KenedoValidationException('Could not copy the logo to '.$folder.'.');
			}

			$db->setPreparedQuery("UPDATE `#__configbox_shopdata` SET `shoplogo` = :logo WHERE `id` = :id", array('logo' => $fileName, 'id' => $storeId));
			$db->query();

			// The earlier version of the demo logo goes (a logo of the store's own stays in the folder).
			if ($currentExists && !$ownLogo) {
				unlink($folder.'/'.$current);
			}

			ConfigboxStoreHelper::forgetStoreRecords();
		}

		self::count($currentExists ? 'updated' : 'created', 'store logo '.$fileName);
	}

	// ================================================================================================
	// store
	// ================================================================================================

	/**
	 * The demo store: its logo (seedLogo(), unless the logo section runs too) and its company details
	 * (Store information).
	 *
	 * Fills in the store's company details - name, address, contact, VAT ID,
	 * commercial register, managing director, legal venue, bank - field by field, where the field is
	 * empty. On a site that is MARKED as a dev or demo site (isMarkedDemoSite() - not merely forced) the
	 * fields of the definition's `identity` are written over what they hold: the demo store is the same
	 * Fjordholm on every platform. What it writes is what the letterhead and the footer of every mail and
	 * PDF print.
	 *
	 * The definition names the country by ISO code (`country`), found in the store's country list.
	 *
	 * @param array $data The layer's definition
	 */
	protected static function seedStore(array $data) {

		// The demo store is its logo and its details: one section a platform runs to get both. The
		// logo section alone stays for a run that wants just the logo.
		if (!in_array('logo', isset(self::$run['sections']) ? self::$run['sections'] : array(), true)) {
			self::seedLogo($data);
		}

		if (empty($data['store'])) {
			return;
		}

		$storeId = (int) ConfigboxStoreHelper::getStoreId();
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT * FROM `#__configbox_shopdata` WHERE `id` = :id", array('id' => $storeId));
		$row = $db->loadAssoc();

		if (!$row) {
			throw new KenedoValidationException('There is no store record '.$storeId.' to fill in.');
		}

		$wanted = $data['store'];

		if (isset($wanted['country'])) {
			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_countries` WHERE `country_2_code` = :code LIMIT 1", array('code' => (string) $wanted['country']));
			$countryId = (int) $db->loadResult();
			unset($wanted['country']);
			if ($countryId) {
				$wanted['country_id'] = $countryId;
			}
			else {
				self::line('note', 'The country '.$data['store']['country'].' is not in the store\'s country list - left out.');
			}
		}

		$changes = array();

		// On a site that says it is a dev or demo site, the demo identity is written over what is there
		// (the same store on every platform); elsewhere only empty fields are filled.
		$identity = array();

		if (!empty($data['identity']) && self::isMarkedDemoSite()) {
			foreach ($data['identity'] as $field) {
				$identity[] = ($field === 'country') ? 'country_id' : $field;
			}
		}

		foreach ($wanted as $field => $value) {

			if (!array_key_exists($field, $row)) {
				self::line('note', 'Store information has no field '.$field.' on this install - skipped.');
				continue;
			}

			$current = trim((string) $row[$field]);
			$empty = ($field === 'country_id') ? ((int) $current === 0) : ($current === '');

			if ($empty || (in_array($field, $identity, true) && $current !== trim((string) $value))) {
				$changes[$field] = $value;
			}
		}

		// What an earlier demo wrote and the demo no longer has: cleared where the field holds exactly the
		// old demo value. The legal venue is a real town's name, so only together with the demo's own
		// register entry or in the demo store itself.
		$retired = isset($data['retired']) ? (array) $data['retired'] : array();
		$isDemoStore = (isset($row['shopname']) && isset($data['store']['shopname']) && trim((string) $row['shopname']) === $data['store']['shopname']);
		$demoRegister = isset($retired['shopcomreg']) && isset($row['shopcomreg']) && trim((string) $row['shopcomreg']) === $retired['shopcomreg'];

		foreach ($retired as $field => $oldValue) {
			if (!array_key_exists($field, $row) || trim((string) $row[$field]) !== $oldValue) {
				continue;
			}
			if ($field === 'shoplegalvenue' && !$demoRegister && !$isDemoStore) {
				continue;
			}
			// An empty string, not NULL: updates skip NULL columns.
			$changes[$field] = '';
		}

		if (!$changes) {
			self::count('unchanged');
			return;
		}

		if (!self::$run['dryRun']) {
			self::updateColumns('#__configbox_shopdata', $storeId, $changes);
			ConfigboxStoreHelper::forgetStoreRecords();
		}

		self::count('updated', 'store information: '.implode(', ', array_keys($changes)));
	}

	// ================================================================================================
	// groups
	// ================================================================================================

	protected static function seedGroups(array $data) {

		foreach ($data['groups'] as $key => $group) {

			$id = self::findGroupId($group['title']);
			$existed = (bool) $id;
			$wanted = array_merge(array('title' => $group['title']), $group['fields']);
			$row = self::recordBase('#__configbox_groups', $id ?: null);
			$changes = self::diff($row, $wanted);

			if ($id && !$changes) {
				self::remember('group', $key, $id);
				self::count('unchanged');
				continue;
			}

			if (!self::$run['dryRun']) {

				foreach ($wanted as $column => $value) {
					$row->$column = $value;
				}

				$model = KenedoModel::getModel('ConfigboxModelCustomerGroups');

				if (!$model->store($row)) {
					throw new Exception('The customer group "'.$group['title'].'" could not be saved: '.implode(' / ', (array) $model->getErrors()));
				}

				$id = (int) $row->id;
			}

			self::remember('group', $key, $id);
			self::count($existed ? 'updated' : 'created', 'customer group "'.$group['title'].'"');
		}
	}

	// ================================================================================================
	// catalog
	// ================================================================================================

	protected static function seedCatalog(array $data) {

		$dry = self::$run['dryRun'];
		$db = KenedoPlatform::getDb();
		$platform = KenedoPlatform::p();

		// Lists first: a product names the lists it is in.
		foreach ($data['lists'] as $key => $list) {

			$title = reset($list['title']);
			$id = self::findListId($title);

			if ($id) {
				self::remember('list', $key, $id);
				self::count('unchanged');
				continue;
			}

			if (!$dry) {

				$row = self::recordBase('#__configbox_lists', null);
				$row->published = 1;

				foreach (self::texts('title', $list['title']) as $field => $text) {
					$row->$field = $text;
				}

				$model = KenedoModel::getModel('ConfigboxModelLists');

				if (!$model->store($row)) {
					throw new Exception('The product list "'.$title.'" could not be saved: '.implode(' / ', (array) $model->getErrors()));
				}

				$id = (int) $row->id;
				self::$run['catalogChanged'] = true;
			}

			self::remember('list', $key, $id);
			self::count('created', 'product list "'.$title.'"');
		}

		$productIds = array();

		foreach ($data['products'] as $entry) {

			try {

			$sku = $entry['sku'];
			$id = self::findProductId($sku);
			$isNew = false;

			if ($id) {
				// Found, so left alone - except for what it LACKS and the definition's corrections.
				if (!self::completeProduct($id, $entry)) {
					self::count('unchanged');
				}
			}
			elseif (($id = self::findProductWithoutSku($entry['title']))) {

				// Made before the catalogue had SKUs: the same product, so it gets its SKU instead of a twin.
				if (!$dry) {
					$db->setPreparedQuery("UPDATE `#__configbox_products` SET `sku` = :sku WHERE `id` = :id", array('sku' => $sku, 'id' => $id));
					$db->query();
					self::$run['catalogChanged'] = true;
				}

				self::count('updated', 'product "'.$entry['title'].'" (id '.$id.') gets the SKU '.$sku);

				self::completeProduct($id, $entry);
			}
			elseif ($dry) {
				self::count('created', 'product '.$sku.' "'.$entry['title'].'"');
			}
			else {

				if (!empty($entry['package'])) {
					$id = self::importPackage($entry);
				}
				else {

					// A builder makes a product in many steps: all of them, or none.
					$db->startTransaction();

					try {
						$id = (int) self::runBuilder($entry['builder'], $entry);
						$db->commitTransaction();
					}
					catch (Throwable $e) {
						$db->rollbackTransaction();
						throw $e;
					}
				}

				if (!$id) {
					throw new Exception('The product '.$sku.' was not made.');
				}

				$isNew = true;
				self::$run['catalogChanged'] = true;

				// Its picture: the one the definition names, over what a package or builder brought.
				if (!empty($entry['image'])) {
					self::applyDefinitionImage((int) $id, $entry);
				}
				self::count('created', 'product '.$sku.' "'.$entry['title'].'" (id '.$id.')');
			}

			if (!$id) {
				continue;
			}

			$productIds[$sku] = $id;

			// Its media gallery, when the definition names one and the product has none yet.
			if (!empty($entry['gallery'])) {
				self::seedProductMedia($id, $entry, $isNew);
			}

			// The lists it is in. A list it is in besides these stays.
			foreach ($entry['lists'] as $listKey) {

				$listId = self::id('list', $listKey);

				if (!$listId) {
					continue;
				}

				$db->setQuery("SELECT COUNT(*) FROM `#__configbox_xref_list_product` WHERE `list_id` = ".$listId." AND `product_id` = ".$id);

				if ((int) $db->loadResult() === 0) {

					if (!$dry) {

						$db->setQuery("SELECT COALESCE(MAX(`ordering`), 0) + 10 FROM `#__configbox_xref_list_product` WHERE `list_id` = ".$listId);
						$ordering = (int) $db->loadResult();

						$db->setQuery("INSERT INTO `#__configbox_xref_list_product` (`list_id`, `product_id`, `ordering`) VALUES (".$listId.", ".$id.", ".$ordering.")");
						$db->query();

						self::$run['catalogChanged'] = true;
					}

					if (!$isNew) {
						self::count('updated', 'product '.$sku.' put into the list "'.reset($data['lists'][$listKey]['title']).'"');
					}
				}
			}

			if (!$dry && method_exists($platform, 'sampleDataAfterProduct')) {
				$platform->sampleDataAfterProduct($id, $sku, $entry, $isNew);
			}

			}
			catch (Throwable $e) {
				$message = ($e instanceof KenedoException) ? $e->getContextualMessage() : $e->getMessage();
				self::$run['errors'][] = self::$run['layer'].' / catalog / '.$entry['sku'].': '.$message;
				self::line('error', '  '.$entry['sku'].': '.$message);
			}
		}

		if (!$dry && method_exists($platform, 'sampleDataAfterCatalog')) {
			$listIds = isset(self::$run['ids'][self::$run['layer']]['list']) ? self::$run['ids'][self::$run['layer']]['list'] : array();
			$platform->sampleDataAfterCatalog($productIds, $listIds, self::$run['layer']);
		}
	}

	/**
	 * Imports a product-transfer package as a NEW product (every record gets this install's own ids).
	 *
	 * Not through ConfigboxProductTransferValidationHelper::validatePackage(): that matches the tax
	 * class and the product lists by the names the SOURCE site had, and a tax class called something
	 * else here is a refusal. The seeder knows better - the product goes into the lists the
	 * definition names, and gets the tax class of that name or else the store's first one.
	 *
	 * @param array $entry A product of the definition
	 * @return int The new product's id
	 */
	protected static function importPackage(array $entry) {

		$zip = self::getDataDir().'/catalog/'.$entry['package'];

		if (!is_file($zip)) {
			throw new Exception('The package '.$entry['package'].' is missing from sampledata/catalog.');
		}

		$manifest = ConfigboxProductTransferHelper::readManifest($zip);

		if ((int) $manifest['formatVersion'] > ConfigboxProductTransferHelper::FORMAT_VERSION) {
			throw new Exception('The package '.$entry['package'].' was written by a newer ConfigBox than this one.');
		}

		if (count($manifest['products']) !== 1 || (string) $manifest['products'][0]['sku'] !== (string) $entry['sku']) {
			throw new Exception('The package '.$entry['package'].' does not hold exactly the product '.$entry['sku'].'.');
		}

		$filesDir = rtrim(sys_get_temp_dir(), '/').'/cbx-sample-data-'.getmypid().'-'.preg_replace('/[^a-z0-9]+/i', '-', $entry['sku']);
		$keepDir = $filesDir.'-keep';

		try {

			ConfigboxProductTransferHelper::extractFiles($zip, $filesDir);

			$package = ConfigboxProductTransferHelper::readProductPackage($zip, $manifest['products'][0]['id']);
			$package = self::translatePackage($package);

			$references = self::resolvePackageReferences($package);
			$kept = self::keepStoreFiles($filesDir, $keepDir);

			try {
				$result = ConfigboxProductTransferImportHelper::importProduct($package, $filesDir, ConfigboxProductTransferImportHelper::MODE_NEW, $references, array());
			}
			finally {
				self::restoreStoreFiles($kept, $keepDir);
			}

			$productId = (int) $result['productId'];

			// A package exported from a product WITHOUT a tax class carries no reference to resolve, so
			// the fallback above never runs - and an untaxed product shows net = gross in a store that
			// charges VAT. Every product of the set is taxed as the store taxes.
			$taxClassId = self::firstTaxClassId();

			if ($productId && $taxClassId) {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("UPDATE `#__configbox_products` SET `taxclass_id` = :taxClassId WHERE `id` = :id AND `taxclass_id` IS NULL",
					array('taxClassId' => $taxClassId, 'id' => $productId));
				$db->query();
			}

			return $productId;
		}
		finally {
			self::removeDirectory($filesDir);
			self::removeDirectory($keepDir);
		}
	}

	/**
	 * Fills in what a product of the set that is already on the site LACKS, and applies the
	 * definition's corrections. Nothing the store wrote itself is replaced: a value is written only
	 * where there is none, and a correction only where the stored text still holds the exact wrong
	 * words it names.
	 *
	 * What it fills: the tax class (the store's first one), and for a product from a package the
	 * description in each language and the product image the package carries; for a product from a
	 * builder, whatever the builder's `complete` phase fills (see runBuilder()).
	 *
	 * Why: a product is found by its SKU and otherwise left alone, so a package or builder that is
	 * fixed later never reaches the sites that seeded the old one. Gaps are the safe part of that to
	 * close - a site has nothing to lose there.
	 *
	 * @param int   $productId
	 * @param array $entry The product's entry in the definition
	 * @return bool Whether anything was (or, on a dry run, would be) filled in or corrected
	 */
	protected static function completeProduct($productId, array $entry) {

		$dry = self::$run['dryRun'];
		$db = KenedoPlatform::getDb();
		$done = array();

		$db->setPreparedQuery("SELECT `taxclass_id`, `prod_image` FROM `#__configbox_products` WHERE `id` = :id", array('id' => (int) $productId));
		$row = $db->loadAssoc();

		if (!$row) {
			return false;
		}

		// The tax class.
		$taxClassId = self::firstTaxClassId();

		if (empty($row['taxclass_id']) && $taxClassId) {

			if (!$dry) {
				$db->setPreparedQuery("UPDATE `#__configbox_products` SET `taxclass_id` = :taxClassId WHERE `id` = :id", array('taxClassId' => $taxClassId, 'id' => (int) $productId));
				$db->query();
			}

			$done[] = 'the store\'s tax class';
		}

		// What the package carries: the description in each language, the product image.
		if (!empty($entry['package'])) {

			$zipPath = self::getDataDir().'/catalog/'.$entry['package'];
			$manifest = ConfigboxProductTransferHelper::readManifest($zipPath);
			$package = self::translatePackage(ConfigboxProductTransferHelper::readProductPackage($zipPath, $manifest['products'][0]['id']));
			$record = isset($package['tree']['record']) ? (array) $package['tree']['record'] : array();

			foreach (self::$run['languages'] as $target) {

				$field = 'description_'.str_replace('-', '_', $target);
				$text = isset($record[$field]) ? trim((string) $record[$field]) : '';

				if ($text === '' || trim(strip_tags(self::productText(self::STR_PRODUCT_DESCRIPTION, $productId, $target))) !== '') {
					continue;
				}

				if (!$dry) {
					self::writeProductText(self::STR_PRODUCT_DESCRIPTION, $productId, $target, $text);
				}

				$done[] = 'the '.$target.' description';
			}

			$image = isset($record['prod_image']) ? basename((string) $record['prod_image']) : '';

			// A product whose definition names its picture gets that one (below), not the package's.
			if ((string) $row['prod_image'] === '' && $image !== '' && empty($entry['image'])) {

				if (!$dry) {
					$image = self::copyPackageProductImage($zipPath, $image, (int) $productId);
				}

				if ($image !== '') {

					if (!$dry) {
						$db->setPreparedQuery("UPDATE `#__configbox_products` SET `prod_image` = :image WHERE `id` = :id", array('image' => $image, 'id' => (int) $productId));
						$db->query();
					}

					$done[] = 'the product image';
				}
			}
		}

		// The picture the definition names - where the product has none, or still has one the seeder put
		// there (applyDefinitionImage()).
		if (!empty($entry['image']) && self::applyDefinitionImage((int) $productId, $entry)) {
			$done[] = 'the product image';
		}

		// Corrections: words that were wrong in an earlier package or builder, replaced where they
		// still stand. Each: field (description), language (a tag of the definition), from, to.
		$fields = array('description' => self::STR_PRODUCT_DESCRIPTION);

		foreach ((array) (isset($entry['corrections']) ? $entry['corrections'] : array()) as $correction) {

			$type = isset($fields[$correction['field']]) ? $fields[$correction['field']] : 0;
			$target = isset(self::$run['languages'][$correction['language']]) ? self::$run['languages'][$correction['language']] : '';

			if (!$type || $target === '' || (string) $correction['from'] === '') {
				continue;
			}

			$current = self::productText($type, $productId, $target);

			if (strpos($current, (string) $correction['from']) === false) {
				continue;
			}

			if (!$dry) {
				self::writeProductText($type, $productId, $target, str_replace((string) $correction['from'], (string) $correction['to'], $current));
			}

			$done[] = 'a correction of the '.$target.' '.$correction['field'];
		}

		// What the builder fills in, in one transaction like the build itself.
		if (!empty($entry['builder'])) {

			$db->startTransaction();

			try {
				$filled = self::runBuilder($entry['builder'], $entry, 'complete', (int) $productId);
				$db->commitTransaction();
			}
			catch (Throwable $e) {
				$db->rollbackTransaction();
				throw $e;
			}

			foreach ((array) $filled as $what) {
				$done[] = (string) $what;
			}
		}

		if (!$done) {
			return false;
		}

		if (!$dry) {
			self::$run['catalogChanged'] = true;
		}

		self::count('updated', 'product '.$entry['sku'].' (id '.$productId.') gets '.implode(', ', $done));

		return true;
	}

	/**
	 * Gives a product the media gallery its definition entry names (`gallery`), through the
	 * product-media builder - only when it has no media item yet.
	 *
	 * @param int   $productId
	 * @param array $entry A product of the definition
	 * @param bool  $isNew Made in this run (then its creation was counted already)
	 * @return void
	 */
	protected static function seedProductMedia($productId, array $entry, $isNew) {

		$filled = (array) self::runBuilder('product-media', $entry, 'complete', (int) $productId);

		if (!$filled) {
			return;
		}

		if (!self::$run['dryRun']) {
			self::$run['catalogChanged'] = true;
		}

		self::count($isNew ? 'created' : 'updated', 'product '.$entry['sku'].' (id '.(int) $productId.') gets '.implode(', ', $filled));
	}

	/**
	 * Makes the picture the definition names (`image`, a file under sampledata/images) the product's
	 * image - where the product has none, or still has a picture the seeder put there earlier: one of its
	 * own drawings or names (`<sku>.png`, `<sku>-<hash>.jpg`, with or without the product id in front)
	 * or the picture its package carries (by name or by content). A picture the store chose itself is
	 * kept.
	 *
	 * The file is stored as `<sku>-<first 8 of its md5>.<ext>`, so a later run finds it again by name and
	 * a changed picture in the component replaces it.
	 *
	 * @param int   $productId
	 * @param array $entry The product's entry in the definition
	 * @return bool Whether the picture was (or, on a dry run, would be) put in place
	 */
	protected static function applyDefinitionImage($productId, array $entry) {

		$source = self::getDataDir().'/images/'.basename((string) $entry['image']);

		if (!is_file($source)) {
			throw new Exception('The picture images/'.$entry['image'].' is missing from sampledata.');
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `prod_image` FROM `#__configbox_products` WHERE `id` = :id", array('id' => (int) $productId));
		$current = basename((string) $db->loadResult());

		$fileName = strtolower((string) $entry['sku']).'-'.substr(md5_file($source), 0, 8).'.'.strtolower(pathinfo($source, PATHINFO_EXTENSION));
		$dir = rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/public/product_images';

		if ($current === $fileName && is_file($dir.'/'.$fileName)) {
			return false;
		}

		if ($current !== '' && $current !== $fileName && !self::isSeededImage((int) $productId, $entry, $current, $dir)) {
			return false;
		}

		if (self::$run['dryRun']) {
			return true;
		}

		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
		}

		if (!copy($source, $dir.'/'.$fileName)) {
			throw new Exception('Could not copy the picture '.$entry['image'].' to '.$dir.'.');
		}

		$db->setPreparedQuery("UPDATE `#__configbox_products` SET `prod_image` = :image WHERE `id` = :id", array('image' => $fileName, 'id' => (int) $productId));
		$db->query();

		self::$run['catalogChanged'] = true;

		return true;
	}

	/**
	 * Whether a product's image file is one the seeder put there (see applyDefinitionImage()).
	 *
	 * @param int    $productId
	 * @param array  $entry
	 * @param string $name The file name the product names
	 * @param string $dir  The product image folder
	 * @return bool
	 */
	protected static function isSeededImage($productId, array $entry, $name, $dir) {

		$sku = preg_quote(strtolower((string) $entry['sku']), '/');

		if (preg_match('/^(\d+-)?'.$sku.'(-[0-9a-f]{8})?\.(png|jpe?g)$/', $name)) {
			return true;
		}

		if (empty($entry['package'])) {
			return false;
		}

		$zipPath = self::getDataDir().'/catalog/'.$entry['package'];
		$zip = new ZipArchive();

		if (!is_file($zipPath) || $zip->open($zipPath) !== true) {
			return false;
		}

		$packageName = '';
		$packageBytes = false;

		try {
			$manifest = ConfigboxProductTransferHelper::readManifest($zipPath);
			$package = ConfigboxProductTransferHelper::readProductPackage($zipPath, $manifest['products'][0]['id']);
			$record = isset($package['tree']['record']) ? (array) $package['tree']['record'] : array();
			$packageName = isset($record['prod_image']) ? basename((string) $record['prod_image']) : '';
			$packageBytes = ($packageName !== '') ? $zip->getFromName('files/public/product_images/'.$packageName) : false;
		}
		finally {
			$zip->close();
		}

		if ($packageName !== '' && ($name === $packageName || $name === (int) $productId.'-'.$packageName)) {
			return true;
		}

		// Imported under a name of the importer's own: the same picture, by content.
		return ($packageBytes !== false && is_file($dir.'/'.$name) && md5_file($dir.'/'.$name) === md5($packageBytes));
	}

	/** @return string A product's translated text in one language, '' when there is none */
	protected static function productText($type, $productId, $languageTag) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `text` FROM `#__configbox_strings` WHERE `type` = :type AND `key` = :id AND `language_tag` = :tag",
			array('type' => (int) $type, 'id' => (int) $productId, 'tag' => (string) $languageTag));
		return (string) $db->loadResult();
	}

	/** Writes a product's translated text in one language, replacing what is there. */
	protected static function writeProductText($type, $productId, $languageTag, $text) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("INSERT INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`) VALUES (:type, :id, :tag, :text)
			ON DUPLICATE KEY UPDATE `text` = VALUES(`text`)",
			array('type' => (int) $type, 'id' => (int) $productId, 'tag' => (string) $languageTag, 'text' => (string) $text));
		$db->query();
	}

	/**
	 * Puts a package's product image into the data store for a product that has none. Under the
	 * package's file name, unless the store holds another file of that name - then under
	 * `<product id>-<name>`, so no other product's image is overwritten.
	 *
	 * @param string $zipPath
	 * @param string $name      The file name the package's record carries
	 * @param int    $productId
	 * @return string The file name written, '' when the package does not hold the file
	 */
	protected static function copyPackageProductImage($zipPath, $name, $productId) {

		$zip = new ZipArchive();

		if ($zip->open($zipPath) !== true) {
			return '';
		}

		$bytes = $zip->getFromName('files/public/product_images/'.$name);
		$zip->close();

		if ($bytes === false) {
			return '';
		}

		$dir = rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/public/product_images';

		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
		}

		if (is_file($dir.'/'.$name) && md5_file($dir.'/'.$name) !== md5($bytes)) {
			$name = (int) $productId.'-'.$name;
		}

		return (file_put_contents($dir.'/'.$name, $bytes) === false) ? '' : $name;
	}

	/**
	 * Copies aside the files of the data store that carry the same name as a file of the package.
	 *
	 * Why: a product imported as a NEW one gets its files under new names (`<id>-<serial>.png`), and
	 * the file property then removes "the previous file" - the name the package carried, which on a
	 * site that already has a file of that name is ANOTHER product's image (KenedoPropertyFile, "If
	 * the file name changed ... remove the old file"). The seeder imports onto sites that may hold
	 * such files - an older copy of the product under another SKU, say - and must not take them away.
	 *
	 * @param string $filesDir The package's files, extracted (paths relative to the data store)
	 * @param string $keepDir  Where the copies go
	 * @return string[] The relative paths that were copied
	 */
	protected static function keepStoreFiles($filesDir, $keepDir) {

		$kept = array();

		if (!is_dir($filesDir)) {
			return $kept;
		}

		$store = rtrim(KenedoPlatform::p()->getDirDataStore(), '/');
		$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($filesDir, FilesystemIterator::SKIP_DOTS));

		foreach ($items as $item) {

			if (!$item->isFile()) {
				continue;
			}

			$relative = ltrim(substr($item->getPathname(), strlen($filesDir)), '/');

			if (!is_file($store.'/'.$relative)) {
				continue;
			}

			if (!is_dir(dirname($keepDir.'/'.$relative))) {
				mkdir(dirname($keepDir.'/'.$relative), 0755, true);
			}

			if (copy($store.'/'.$relative, $keepDir.'/'.$relative)) {
				$kept[] = $relative;
			}
		}

		return $kept;
	}

	/** Puts back what keepStoreFiles() copied aside and the import removed. */
	protected static function restoreStoreFiles(array $kept, $keepDir) {

		$store = rtrim(KenedoPlatform::p()->getDirDataStore(), '/');

		clearstatcache();

		foreach ($kept as $relative) {
			if (!is_file($store.'/'.$relative) && is_file($keepDir.'/'.$relative)) {
				copy($keepDir.'/'.$relative, $store.'/'.$relative);
			}
		}
	}

	/**
	 * Rewrites a package's language tags to the ones this site writes the definition's languages in
	 * (en-GB to en-US, say). Both spellings: the tag itself and the field suffix (`title_en_GB`).
	 *
	 * @param array $package
	 * @return array
	 */
	protected static function translatePackage(array $package) {

		$search = array();
		$replace = array();

		foreach (self::$run['languages'] as $tag => $target) {
			if ($tag !== $target) {
				$search[] = $tag;
				$replace[] = $target;
				$search[] = '_'.str_replace('-', '_', $tag);
				$replace[] = '_'.str_replace('-', '_', $target);
			}
		}

		if (!$search) {
			return $package;
		}

		$translated = json_decode(str_replace($search, $replace, json_encode($package)), true);

		return is_array($translated) ? $translated : $package;
	}

	/**
	 * Where the references a package holds to things OUTSIDE it point on this install. Each is found
	 * by the name it was exported under: a part by its number, a kit by its name, a customer group or
	 * tax class by its title. A tax class that is not here by name becomes the store's first one. A
	 * part or kit that is not here is an error (the materials section makes them, and runs first);
	 * anything else that cannot be found is left as the importer leaves it. Product lists are not
	 * resolved at all - the definition says which lists a product is in.
	 *
	 * @param array $package
	 * @return array [model][source id] => id here
	 */
	protected static function resolvePackageReferences(array $package) {

		$db = KenedoPlatform::getDb();
		$resolved = array();

		foreach ((array) ($package['externalReferences'] ?? array()) as $reference) {

			if (!empty($reference['isPseudo'])) {
				continue;
			}

			$model = strtolower((string) $reference['model']);
			$title = (string) ($reference['displayValue'] ?? '');
			$target = 0;

			if (strpos($model, 'modellists') !== false) {
				// The definition says which lists a product is in, not the site the package came from.
				continue;
			}

			if ($title !== '') {
				$target = self::findByDisplayValue($reference);
			}

			if (!$target && strpos($model, 'taxclass') !== false) {
				$target = (int) self::firstTaxClassId();
			}

			if ($target) {
				$resolved[$reference['model']][$reference['id']] = $target;
			}
			elseif (strpos($model, 'modelparts') !== false || strpos($model, 'bomkits') !== false) {
				// A materials row without its part is a broken list, and the importer would keep the id the
				// part had on the site the package came from.
				throw new Exception('The package refers to the '.(strpos($model, 'bomkits') !== false ? 'kit' : 'part').' "'.$title.'", which is not on this site. Run the materials section first.');
			}
		}

		return $resolved;
	}

	/**
	 * The record on this site that carries the name an outward reference of a package was exported
	 * under (a part by its number, a kit by its name, a tax class or customer group by its title).
	 *
	 * @param array $reference model, displayKey, displayValue
	 * @return int 0 when there is none, or when the name is not a column of the model's table
	 */
	protected static function findByDisplayValue(array $reference) {

		try {
			$model = KenedoModel::getModel($reference['model']);
		}
		catch (Throwable $e) {
			return 0;
		}

		$column = !empty($reference['displayKey']) ? (string) $reference['displayKey'] : 'title';

		if (!preg_match('/^[a-z0-9_]+$/i', $column)) {
			return 0;
		}

		$db = KenedoPlatform::getDb();

		// (SHOW takes no placeholder; the name was checked above.)
		$db->setQuery("SHOW COLUMNS FROM `".$model->getTableName()."` LIKE '".$column."'");

		if (!$db->loadResult()) {
			return 0;
		}

		$db->setPreparedQuery("SELECT `".$model->getTableKey()."` FROM `".$model->getTableName()."` WHERE `".$column."` = :value ORDER BY `".$model->getTableKey()."` LIMIT 1",
			array('value' => (string) $reference['displayValue']));

		return (int) $db->loadResult();
	}

	/**
	 * Runs a builder: a file in sampledata/builders that returns a function making one thing through
	 * the entity API - or an array with that function under `build` and, under `complete`, one that
	 * fills in what a product the builder made earlier lacks (see completeProduct()).
	 *
	 * @param string $name
	 * @param array  $entry What the definition says about it (a product: sku, title, lists)
	 * @param string $phase build | complete
	 * @param int    $productId For `complete`: the product the builder made earlier
	 * @return mixed What the builder returns - a product id for a product builder; for `complete`, the
	 *               list of what it filled in (empty when there was nothing to do or no `complete`)
	 */
	protected static function runBuilder($name, array $entry = array(), $phase = 'build', $productId = 0) {

		$file = self::getDataDir().'/builders/'.preg_replace('/[^a-z0-9-]/', '', $name).'.php';

		if (!is_file($file)) {
			throw new Exception('The builder '.$name.' is missing from sampledata/builders.');
		}

		$loaded = require $file;

		if (is_array($loaded)) {
			$builder = isset($loaded[$phase]) ? $loaded[$phase] : null;
		}
		else {
			$builder = ($phase === 'build') ? $loaded : null;
		}

		if (!is_callable($builder)) {
			return ($phase === 'build') ? null : array();
		}

		$layer = self::$run['layer'];

		return $builder(array(
			// For `complete`: the product the builder made earlier.
			'existingId' => (int) $productId,
			'entry'     => $entry,
			'languages' => self::$run['languages'],
			'dryRun'    => self::$run['dryRun'],
			'listIds'   => isset(self::$run['ids'][$layer]['list']) ? self::$run['ids'][$layer]['list'] : array(),
			// A translatable field in every language of the site: $t('title', 'English', 'Deutsch').
			'texts'     => function($field, $english, $german = null) {
				return self::texts($field, array('en-GB' => $english, 'de-DE' => ($german === null ? $english : $german)));
			},
			'say'       => function($text) { self::line('line', '  '.$text); },
			'count'     => function($what, $detail = '', $number = 1) { self::count($what, $detail, $number); },
			'productId' => function($sku) { return self::findProductId($sku); },
			'taxClassId' => self::firstTaxClassId(),
		));
	}

	/** @return int|null The store's first tax class - what a product made by a builder is taxed as. */
	protected static function firstTaxClassId() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT MIN(`id`) FROM `#__configbox_tax_classes`");
		$id = (int) $db->loadResult();
		return $id ? $id : null;
	}

	protected static function removeDirectory($dir) {

		if (!is_dir($dir)) {
			return;
		}

		$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

		foreach ($items as $item) {
			$item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
		}

		@rmdir($dir);
	}

	// ================================================================================================
	// materials
	// ================================================================================================

	protected static function seedMaterials(array $data) {

		foreach ($data['materials'] as $name) {
			self::runBuilder($name);
		}

		if (!empty(self::$run['counts'][self::$run['layer']]['materials']['created']) && !self::$run['dryRun']) {
			self::$run['catalogChanged'] = true;
		}
	}

	// ================================================================================================
	// managers
	// ================================================================================================

	protected static function seedManagers(array $data) {

		$db = KenedoPlatform::getDb();

		foreach ($data['managers'] as $key => $manager) {
			$id = self::ensureManager($manager['email'], $manager['first'], $manager['last'], $manager['phone'], $manager['notes'], null);
			self::remember('manager', $key, $id);
		}
	}

	/**
	 * A regional sales manager's record, found by e-mail address.
	 *
	 * @param int|null $platformUserId The back-office user it is linked to; null leaves the link alone
	 * @param bool     $quiet          Count nothing - the caller reports (it reads self::$run['managerChanged'])
	 * @return int The record's id (0 in a dry run that would make it)
	 */
	protected static function ensureManager($email, $first, $last, $phone, $notes, $platformUserId, $quiet = false) {

		self::$run['managerChanged'] = false;

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT * FROM `#__cbx_regional_sales_manager` WHERE `email` = :email ORDER BY `id` LIMIT 1", array('email' => $email));
		$row = $db->loadObject();

		$wanted = array('first_name' => $first, 'last_name' => $last, 'display_name' => $first.' '.$last, 'notes' => $notes, 'published' => 1);

		if ($phone !== null && $phone !== '') {
			$wanted['phone'] = $phone;
		}

		if ($platformUserId !== null) {
			$wanted['platform_user_id'] = (int) $platformUserId;
		}

		if ($row) {

			$changes = self::diff($row, $wanted);

			if (!$changes) {
				if (!$quiet) {
					self::count('unchanged');
				}
				return (int) $row->id;
			}

			if (!self::$run['dryRun']) {

				// A back-office user is linked to one record - not to one a test linked it to meanwhile.
				if (isset($changes['platform_user_id'])) {
					$db->setQuery("UPDATE `#__cbx_regional_sales_manager` SET `platform_user_id` = NULL WHERE `platform_user_id` = ".(int) $platformUserId." AND `id` != ".(int) $row->id);
					$db->query();
				}

				$changes['updated_at'] = self::$run['now'];
				self::updateColumns('#__cbx_regional_sales_manager', (int) $row->id, $changes);
			}

			self::$run['managerChanged'] = true;

			if (!$quiet) {
				self::count('updated', 'regional sales manager '.$first.' '.$last);
			}

			return (int) $row->id;
		}

		$id = 0;

		if (!self::$run['dryRun']) {

			if ($platformUserId !== null) {
				$db->setQuery("UPDATE `#__cbx_regional_sales_manager` SET `platform_user_id` = NULL WHERE `platform_user_id` = ".(int) $platformUserId);
				$db->query();
			}

			$new = (object) $wanted;
			$new->id = null;
			$new->email = $email;
			$new->created_at = self::$run['now'];
			$new->updated_at = self::$run['now'];
			$db->insertObject('#__cbx_regional_sales_manager', $new, 'id');
			$id = (int) $new->id;
		}

		self::$run['managerChanged'] = true;

		if (!$quiet) {
			self::count('created', 'regional sales manager '.$first.' '.$last);
		}

		return $id;
	}

	// ================================================================================================
	// companies
	// ================================================================================================

	protected static function seedCompanies(array $data) {

		foreach (array_keys($data['companies']) as $key) {
			self::ensureCompany($data, $key);
		}

		self::seedRates($data);
	}

	/**
	 * One company of the definition: made where it is missing, and put back to what the definition
	 * says where it differs - its type and place, status, whether it may order, customer group,
	 * percentages, who looks after it and its territories. Once per run and layer.
	 *
	 * @param array  $data The layer
	 * @param string $key  The company's key in the definition
	 */
	protected static function ensureCompany(array $data, $key) {

		if (self::id('companyDone', $key)) {
			return;
		}

		self::remember('companyDone', $key, 1);

		$db = KenedoPlatform::getDb();
		$dry = self::$run['dryRun'];
		$company = $data['companies'][$key];

		$id = self::findCompanyId($company['name']);
		$isPartner = ($company['type'] === ConfigboxCommerce2Company::TYPE_SALES_PARTNER);
		$made = false;

		if (!$id) {

			if ($dry) {
				self::count('created', 'company "'.$company['name'].'"');
				return;
			}

			$profile = new stdClass();
			$profile->company_name = $company['name'];
			$profile->company_email = 'office@'.$key.'.'.$data['domain'];
			$profile->city = $company['city'];
			$profile->country_code = $company['country'];
			$profile->contact_first_name = $company['contact'][0];
			$profile->contact_last_name = $company['contact'][1];

			$id = (int) ConfigboxCommerce2Company::create($company['type'], $profile)->id;
			$made = true;
		}

		self::remember('company', $key, $id);

		$row = self::companyRow($id);

		$wanted = array(
			'company_type'       => $company['type'],
			'city'               => $company['city'],
			'country_code'       => $company['country'],
			'country_id'         => ConfigboxCommerce2Company::getCountryIdForCode($company['country']) ?: null,
			'contact_first_name' => $company['contact'][0],
			'contact_last_name'  => $company['contact'][1],
			'status'             => isset($company['status']) ? $company['status'] : 'approved',
			'may_place_orders'   => (isset($company['mayPlaceOrders']) && !$company['mayPlaceOrders']) ? 0 : 1,
			'pricing_mode'       => isset($company['pricing']) ? $company['pricing'] : 'inherit',
			'override_commission' => isset($company['commission']) ? 1 : 0,
			'commission_percent' => isset($company['commission']) ? $company['commission'] : null,
			'override_overage'   => isset($company['overage']) ? 1 : 0,
			'overage_percent'    => isset($company['overage']) ? $company['overage'] : null,
		);

		if (isset($company['code'])) {
			$wanted['partner_code'] = $company['code'];
		}

		if (isset($company['statusNote'])) {
			$wanted['decision_note'] = $company['statusNote'];
		}

		// What the partner's employees see (ConfigboxCommerce2PartnerTeam): own | all | inherit.
		if (isset($company['employeeVisibility']) && $isPartner) {
			$wanted['employee_visibility'] = $company['employeeVisibility'];
		}

		if (isset($company['vatId'])) {
			$wanted['tax_id'] = $company['vatId'];
		}

		// Its documents' currency - where the store has (and the settings section made) that currency.
		if (!empty($company['currency'])) {
			$currencyId = self::currencyId($company['currency']);
			if ($currencyId) {
				$wanted['preferred_currency_id'] = $currencyId;
			}
			elseif (!$dry) {
				self::line('note', '  The store has no active currency '.$company['currency'].' - "'.$company['name'].'" stays at the store\'s default.');
			}
		}

		if (!empty($company['group'])) {
			$groupId = self::groupId($data, $company['group']);
			if ($groupId) {
				$wanted['customer_group_id'] = $groupId;
			}
		}

		if (!$isPartner) {
			unset($wanted['pricing_mode'], $wanted['override_commission'], $wanted['commission_percent'], $wanted['override_overage'], $wanted['overage_percent']);
		}

		$changes = self::diff($row, $wanted);

		if ($made) {
			$changes['decided_at'] = self::$run['now'];
		}

		$changed = (bool) $changes;

		if ($changes && !$dry) {
			$changes['updated_at'] = self::$run['now'];
			self::updateColumns('#__cbx_company', $id, $changes);
		}

		// Who looks after it.
		if ($isPartner && array_key_exists('manager', $company) && $company['manager'] !== null && !self::isManagedByAccount($data, $key)) {

			$managerId = ($company['manager'] !== '') ? self::managerId($data, $company['manager']) : 0;

			if ((int) $row->regional_sales_manager_id !== $managerId && ($managerId || $company['manager'] === '')) {
				if (!$dry) {
					ConfigboxCommerce2Partner::setManager($id, $managerId);
				}
				$changed = true;
			}
		}

		// Its territories: exactly the ones named.
		if ($isPartner && isset($company['territories'])) {

			$have = array();

			foreach (ConfigboxCommerce2Territory::getTerritories($id) as $territory) {
				$have[] = $territory->country_code.'/'.$territory->region_code;
			}

			$want = array();

			foreach ($company['territories'] as $territory) {
				$want[] = $territory[0].'/'.$territory[1];
			}

			sort($have);
			sort($want);

			if ($have !== $want) {

				if (!$dry) {

					$db->setQuery("DELETE FROM `#__cbx_sales_partner_territory` WHERE `sales_partner_id` = ".$id);
					$db->query();

					foreach ($company['territories'] as $territory) {
						ConfigboxCommerce2Territory::assign($id, $territory[0], $territory[1]);
					}
				}

				$changed = true;
			}
		}

		if ($changed && !$dry) {
			ConfigboxCommerce2Partner::syncOrganizationParty($id);
			ConfigboxCommerce2Company::flushCache();
			ConfigboxCommerce2Partner::flushCache();
		}

		if ($made) {
			self::count('created', 'company "'.$company['name'].'"');
		}
		elseif ($changed) {
			self::count('updated', 'company "'.$company['name'].'"'.($changes ? ' ('.implode(', ', array_diff(array_keys($changes), array('updated_at'))).')' : ''));
		}
		else {
			self::count('unchanged');
		}
	}

	/**
	 * Whether a shared account that exists on this host looks after the company. Then the accounts
	 * section decides its manager, and the contact record the definition names stays the fallback for
	 * a host without that account - otherwise the two sections would hand the company back and forth
	 * on every run.
	 *
	 * @return bool
	 */
	protected static function isManagedByAccount(array $data, $companyKey) {

		foreach ($data['accounts'] as $account) {
			if (isset($account['manages']) && in_array($companyKey, $account['manages'], true) && self::findPlatformUserId($account['email'])) {
				return true;
			}
		}

		return false;
	}

	/** @return int A manager a key of the definition stands for - made in this run, or found by e-mail. */
	protected static function managerId(array $data, $key) {

		$id = self::id('manager', $key);

		if (!$id && isset($data['managers'][$key])) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_regional_sales_manager` WHERE `email` = :email ORDER BY `id` LIMIT 1", array('email' => $data['managers'][$key]['email']));
			$id = (int) $db->loadResult();
		}

		return $id;
	}

	/** The percentages per product and sales partner, and per product and customer group. */
	protected static function seedRates(array $data) {

		$db = KenedoPlatform::getDb();

		foreach ($data['rates'] as $rate) {

			$productId = self::findProductId($rate['product']);

			if (isset($rate['company'])) {
				$table = '#__cbx_sales_partner_product';
				$column = 'sales_partner_id';
				$ownerId = self::companyId($data, $rate['company']);
				$what = $rate['product'].' for '.$data['companies'][$rate['company']]['name'];
			}
			else {
				$table = '#__cbx_product_group_rate';
				$column = 'group_id';
				$ownerId = self::groupId($data, $rate['group']);
				$what = $rate['product'].' for the group '.$data['groups'][$rate['group']]['title'];
			}

			// On a dry run the product or the company may be missing only because the sections before
			// would have made them (nothing is written): what this run would do is make the percentages
			// too - the way the companies, people and documents count it.
			if (!$productId || !$ownerId) {
				if (self::$run['dryRun']) {
					self::count('created', 'percentages of '.$what);
				}
				else {
					self::count('skipped', 'percentages of '.$what.' - the product or its owner is not there yet');
				}
				continue;
			}

			$db->setQuery("SELECT * FROM `".$table."` WHERE `product_id` = ".$productId." AND `".$column."` = ".$ownerId." ORDER BY `id` LIMIT 1");
			$row = $db->loadObject();

			$wanted = array('commission_percent' => $rate['commission'], 'overage_percent' => $rate['overage']);
			$changes = self::diff($row, $wanted);

			if ($row && !$changes) {
				self::count('unchanged');
				continue;
			}

			if (!self::$run['dryRun']) {

				if ($row) {
					$changes['updated_at'] = self::$run['now'];
					self::updateColumns($table, (int) $row->id, $changes);
				}
				else {
					$new = new stdClass();
					$new->id = null;
					$new->product_id = $productId;
					$new->$column = $ownerId;
					$new->commission_percent = $rate['commission'];
					$new->overage_percent = $rate['overage'];
					$new->created_at = self::$run['now'];
					$new->updated_at = self::$run['now'];
					$db->insertObject($table, $new, 'id');
				}
			}

			self::count($row ? 'updated' : 'created', 'percentages of '.$what);
		}
	}

	// ================================================================================================
	// people
	// ================================================================================================

	protected static function seedPeople(array $data) {

		$db = KenedoPlatform::getDb();
		$dry = self::$run['dryRun'];

		foreach ($data['companies'] as $key => $company) {

			$companyId = self::companyId($data, $key);
			$companyRow = $companyId ? self::companyRow($companyId) : null;

			// The company's own address, on its party - what its people's documents are billed to.
			if (!empty($company['address'])) {

				if (!$companyRow) {
					self::count($dry ? 'created' : 'skipped', $dry ? 'address of "'.$company['name'].'"' : 'address of "'.$company['name'].'" - the company is not there');
				}
				else {
					self::ensureAddress((int) $companyRow->party_id, array(
						'recipient' => $company['contact'][0].' '.$company['contact'][1], 'organization' => $company['name'], 'email' => (string) $companyRow->company_email,
						'street' => $company['address']['street'], 'postal' => $company['address']['postal'], 'city' => $company['city'],
						'country' => $company['country'], 'region' => $company['address']['region'],
						'taxId' => isset($company['vatId']) ? $company['vatId'] : '',
					), 'address of "'.$company['name'].'"');
				}
			}

			foreach ((array) ($company['people'] ?? array()) as $person) {

				if (!$companyRow) {
					self::count($dry ? 'created' : 'skipped', $person['first'].' '.$person['last'].($dry ? '' : ' - the company "'.$company['name'].'" is not there'));
					continue;
				}

				// An account of the host, its party tied to it (ensurePersonAccount()).
				$hadParty = (bool) self::findPartyId($person['email']);
				$account = self::ensurePersonAccount($person['email'], $person['first'], $person['last']);
				$partyId = (int) $account['partyId'];
				$made = !$hadParty;
				$changed = $account['made'] || $account['linked'];

				if ($dry && $made) {
					self::count('created', $person['first'].' '.$person['last'].' of "'.$company['name'].'"');
					continue;
				}

				if (!$partyId) {
					self::count($dry ? 'created' : 'skipped', $person['first'].' '.$person['last'].' of "'.$company['name'].'"'.($dry ? '' : ' - no party for the account'));
					continue;
				}

				self::remember('party', $person['email'], $partyId);

				$db->setQuery("SELECT * FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = ".$partyId." AND `to_party_id` = ".(int) $companyRow->party_id);
				$relation = $db->loadObject();

				if (!$relation) {

					if ($dry) {
						self::count('updated', $person['first'].' '.$person['last'].' joins "'.$company['name'].'"');
						continue;
					}

					ConfigboxCommerce2Partner::addPersonParty($companyId, $partyId);

					$db->setQuery("SELECT * FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = ".$partyId." AND `to_party_id` = ".(int) $companyRow->party_id);
					$relation = $db->loadObject();
					$changed = true;
				}

				// Role and limits - in a company that buys for itself.
				if ($company['type'] !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER && $relation) {

					$changes = self::diff($relation, array(
						'role'                  => isset($person['role']) ? $person['role'] : ConfigboxCommerce2Mandate::ROLE_BUYER,
						'order_limit_net'       => isset($person['limit']) ? $person['limit'] : null,
						'order_limit_month_net' => isset($person['limitMonth']) ? $person['limitMonth'] : null,
					));

					if ($changes) {
						if (!$dry) {
							$changes['updated_at'] = self::$run['now'];
							self::updateColumns('#__cbx_party_relationship', (int) $relation->id, $changes);
						}
						$changed = true;
					}
				}

				if ($changed) {
					$accountsChanged = true;
				}

				self::count($made ? 'created' : ($changed ? 'updated' : 'unchanged'), $person['first'].' '.$person['last'].' of "'.$company['name'].'"'
					.($account['made'] ? ' (a new account)' : ($account['linked'] ? ' (tied to an account)' : '')));
			}

			// A sales partner's people sign in into its customer group (what an approval does).
			if (!empty($accountsChanged) && !$dry && $companyRow && $company['type'] === ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
				ConfigboxCommerce2Partner::applyCustomerGroup($companyId);
			}

			$accountsChanged = false;

			// The currency the partner's customers buy in: their own, else the partner's.
			$customerCurrency = !empty($company['currency']) ? self::currencyId($company['currency']) : 0;

			// Customers the sales partner keeps.
			foreach ((array) ($company['customers'] ?? array()) as $customerKey => $customer) {

				if (!$companyRow) {
					self::count($dry ? 'created' : 'skipped', 'customer "'.$customer['name'].'"'.($dry ? '' : ' - the company "'.$company['name'].'" is not there'));
					continue;
				}

				$partyId = self::findPartyId($customer['email']);

				if (!$partyId) {

					if ($dry) {
						self::count('created', 'customer "'.$customer['name'].'" of "'.$company['name'].'"');
						continue;
					}

					$partyId = self::createParty('organization', $customer['name'], $customer['email'], '', '', (int) $companyRow->party_id);
					self::count('created', 'customer "'.$customer['name'].'" of "'.$company['name'].'"');
				}
				else {
					self::count('unchanged');
				}

				self::remember('party', $key.'/'.$customerKey, $partyId);

				// The person the documents are addressed to; the company's name where the definition names nobody.
				$recipient = !empty($customer['contact']) ? $customer['contact'][0].' '.$customer['contact'][1] : $customer['name'];

				self::ensureAddress($partyId, array(
					'recipient' => $recipient, 'organization' => $customer['name'], 'email' => $customer['email'], 'street' => $customer['street'],
					'postal' => $customer['postal'], 'city' => $customer['city'], 'country' => $customer['country'], 'region' => $customer['region'],
				), '');

				// An earlier version addressed them to the company's name: the contact person instead, on the
				// address and on the addresses the set's own documents froze (not on a document of anybody else).
				if ($recipient !== $customer['name'] && !empty($data['documents'])) {

					$documents = array();
					foreach (array('quotePrefix' => '#__cbx_quote', 'orderPrefix' => '#__cbx_order') as $prefixKey => $table) {
						if (!empty($data['documents'][$prefixKey])) {
							$numberColumn = ($table === '#__cbx_quote') ? 'quote_number' : 'order_number';
							$documents[] = array('table' => $table, 'where' => '`'.$numberColumn.'` LIKE :scope', 'scope' => $data['documents'][$prefixKey].'%');
						}
					}

					$changed = self::replacePlaceholders($partyId, array(), array('recipient_name' => array($customer['name'], $recipient)), $documents);

					if ($changed) {
						self::count('updated', 'customer "'.$customer['name'].'" is addressed to '.$recipient.' ('.$changed.' records)');
					}
				}

				$currencyId = !empty($customer['currency']) ? self::currencyId($customer['currency']) : $customerCurrency;
				self::ensurePreferredCurrency($partyId, $currencyId, 'customer "'.$customer['name'].'"');
			}
		}

		// People who buy for themselves - accounts of the host, like the employees.
		foreach ($data['persons'] as $person) {

			$hadParty = (bool) self::findPartyId($person['email']);
			$account = self::ensurePersonAccount($person['email'], $person['first'], $person['last']);
			$partyId = (int) $account['partyId'];

			if (!$partyId) {
				self::count($dry ? 'created' : 'skipped', $person['first'].' '.$person['last'].($dry ? '' : ' - no party for the account'));
				continue;
			}

			if (!$hadParty) {
				self::count('created', $person['first'].' '.$person['last'].($account['made'] ? ' (a new account)' : ''));
			}
			elseif ($account['made'] || $account['linked']) {
				self::count('updated', $person['first'].' '.$person['last'].($account['made'] ? ' (a new account)' : ' (tied to an account)'));
			}
			else {
				self::count('unchanged');
			}

			self::remember('party', $person['email'], $partyId);

			if (!empty($person['currency'])) {
				self::ensurePreferredCurrency($partyId, self::currencyId($person['currency']), $person['first'].' '.$person['last']);
			}

			self::ensureAddress($partyId, array(
				'recipient' => $person['first'].' '.$person['last'], 'organization' => '', 'email' => $person['email'], 'street' => $person['street'],
				'postal' => $person['postal'], 'city' => $person['city'], 'country' => $person['country'], 'region' => $person['region'],
			), '');
		}

		if (!$dry) {
			ConfigboxCommerce2Partner::flushCache();
			ConfigboxCommerce2Mandate::flushCache();
		}
	}

	/**
	 * A party without a login, stored through the party model.
	 *
	 * @return int The party's id
	 */
	protected static function createParty($kind, $displayName, $email, $first = '', $last = '', $ownerAgentPartyId = 0) {

		$model = KenedoModel::getModel('ConfigboxModelParty');

		$party = ConfigboxCommerce2Party::emptyPartyRecord($model);
		$party->kind = $kind;
		$party->is_anonymous = 0;
		$party->platform_user_id = null;
		$party->display_name = $displayName;
		$party->email = $email;

		if ($kind === 'person') {
			$party->first_name = $first;
			$party->last_name = $last;
		}

		// A partner's customer is one the partner keeps: its people find it in the partner area.
		$party->owner_agent_party_id = $ownerAgentPartyId ? (int) $ownerAgentPartyId : null;

		$model->prepareForStorage($party);

		if ($model->store($party) === false || empty($party->id)) {
			throw new Exception('The party '.$email.' could not be saved: '.implode(' / ', (array) $model->getErrors()));
		}

		return (int) $party->id;
	}

	/**
	 * A fictional phone number in the country's format for a seeded address: the 555-01xx range
	 * reserved for fiction, varied by the party so two addresses don't share one. Stable per party.
	 *
	 * @param string $country ISO 3166-1 alpha-2
	 * @param int    $partyId
	 * @return string
	 */
	protected static function demoPhone($country, $partyId) {
		$prefixes = array('AT' => '+43 1', 'DE' => '+49 30', 'CH' => '+41 44', 'FR' => '+33 1', 'IT' => '+39 02', 'NL' => '+31 20',
			'BE' => '+32 2', 'SE' => '+46 8', 'NO' => '+47 22', 'DK' => '+45 33', 'CZ' => '+420 2', 'GB' => '+44 20',
			'US' => '+1 212', 'CA' => '+1 416', 'ES' => '+34 91', 'PL' => '+48 22', 'FI' => '+358 9', 'LU' => '+352 2', 'AU' => '+61 2', 'JP' => '+81 3');
		$prefix = isset($prefixes[$country]) ? $prefixes[$country] : '+43 1';
		return $prefix.' 555 01'.sprintf('%02d', ((int) $partyId) % 100);
	}

	/**
	 * A party's billing address (label "Billing"), made its default for billing and shipping.
	 *
	 * @param int    $partyId
	 * @param array  $address recipient, organization, email, street, postal, city, country, region
	 * @param string $what    Counted under this name; '' = not counted (it belongs to a party that was)
	 * @return int The address id
	 */
	protected static function ensureAddress($partyId, array $address, $what) {

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id`, `tax_id`, `phone` FROM `#__cbx_address` WHERE `party_id` = ".(int) $partyId." AND `label` = 'Billing' ORDER BY `id` LIMIT 1");
		$existing = $db->loadObject();
		$id = $existing ? (int) $existing->id : 0;
		$taxId = isset($address['taxId']) ? (string) $address['taxId'] : '';
		$phone = (isset($address['phone']) && $address['phone'] !== '') ? (string) $address['phone'] : self::demoPhone($address['country'], (int) $partyId);

		if ($id) {

			// A phone number where the address has none: hosts that require one (Magento's checkout and
			// orders) refuse an address without it.
			if (trim((string) $existing->phone) === '' && !self::$run['dryRun']) {
				self::updateColumns('#__cbx_address', $id, array('phone' => $phone, 'updated_at' => self::$run['now']));
			}

			// A VAT ID the definition names is filled in where the address has none (one of the
			// store's own stays).
			if ($taxId !== '' && trim((string) $existing->tax_id) === '') {
				if (!self::$run['dryRun']) {
					self::updateColumns('#__cbx_address', $id, array('tax_id' => $taxId, 'tax_id_type' => self::taxIdType($address['country']), 'updated_at' => self::$run['now']));
				}
				if ($what !== '') {
					self::count('updated', $what.' gets the VAT ID '.$taxId);
				}
				return $id;
			}

			if ($what !== '') {
				self::count('unchanged');
			}
			return $id;
		}

		if (self::$run['dryRun']) {
			if ($what !== '') {
				self::count('created', $what);
			}
			return 0;
		}

		$row = new stdClass();
		$row->id = null;
		$row->party_id = (int) $partyId;
		$row->label = 'Billing';
		$row->recipient_name = $address['recipient'];
		$row->organization = $address['organization'];
		$row->phone = $phone;
		$row->email = $address['email'];
		$row->line1 = $address['street'];
		$row->line2 = '';
		$row->city = $address['city'];
		$row->postal_code = $address['postal'];
		$row->country_code = $address['country'];
		$row->subdivision_code = $address['region'];
		$row->tax_id = $taxId;
		$row->tax_id_type = ($taxId !== '') ? self::taxIdType($address['country']) : '';
		$row->created_at = self::$run['now'];
		$row->updated_at = self::$run['now'];
		$db->insertObject('#__cbx_address', $row, 'id');

		$db->setQuery("UPDATE `#__cbx_party` SET `default_billing_address_id` = ".(int) $row->id.", `default_shipping_address_id` = ".(int) $row->id." WHERE `id` = ".(int) $partyId);
		$db->query();

		if ($what !== '') {
			self::count('created', $what);
		}

		return (int) $row->id;
	}

	/**
	 * A party's preferred currency - the currency documents for it are written in. Written where the
	 * party has none; one it has is kept.
	 *
	 * @param int    $partyId
	 * @param int    $currencyId 0: nothing to do
	 * @param string $what       Counted under this name
	 */
	protected static function ensurePreferredCurrency($partyId, $currencyId, $what) {

		if (!$partyId || !$currencyId) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `preferred_currency_id` FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $partyId));

		if ((int) $db->loadResult()) {
			return;
		}

		if (!self::$run['dryRun']) {
			self::updateColumns('#__cbx_party', (int) $partyId, array('preferred_currency_id' => (int) $currencyId));
		}

		$db->setPreparedQuery("SELECT `code` FROM `#__configbox_currencies` WHERE `id` = :id", array('id' => (int) $currencyId));
		self::count('updated', $what.' buys in '.$db->loadResult());
	}

	/** @return string The kind of VAT ID a country's companies carry (ConfigboxCommerceEnums::taxIdType()) */
	protected static function taxIdType($countryCode) {
		$map = array('CH' => 'ch_vat', 'LI' => 'ch_vat', 'GB' => 'gb_vat', 'AU' => 'au_abn', 'CA' => 'ca_gst', 'US' => 'us_ein');
		return isset($map[$countryCode]) ? $map[$countryCode] : 'eu_vat';
	}

	/**
	 * A person of the demo as an account of the host: the host user (a Joomla user, a WordPress user, a
	 * Magento customer), the ConfigBox account tied to it, and the person's party tied to both.
	 *
	 * An address the host knows is taken as it is (the shared accounts, or a person seeded before).
	 * Otherwise the account is registered through ConfigboxUserHelper::registerPlatformUser() - the
	 * platform's own registration seam, without the welcome mail ConfigboxModelCustomers sends - with a
	 * random password nobody is told: a person who wants to sign in uses "Forgot your password?".
	 *
	 * A party made before people were accounts (found by e-mail, without a host user) is tied to the
	 * account here, BEFORE anything asks for the account's party - otherwise the component would make a
	 * second party for the same person.
	 *
	 * @param string $email
	 * @param string $first
	 * @param string $last
	 * @return array partyId, cbUserId, made (bool: the account was registered now), linked (bool: an
	 *               existing party was tied to the account now). partyId 0 on a dry run that would make it.
	 */
	protected static function ensurePersonAccount($email, $first, $last) {

		$db = KenedoPlatform::getDb();
		$out = array('partyId' => self::findPartyId($email), 'cbUserId' => 0, 'made' => false, 'linked' => false);

		$platformUserId = self::findPlatformUserId($email);

		if (!$platformUserId) {

			if (self::$run['dryRun']) {
				$out['made'] = true;
				return $out;
			}

			$cbUserId = (int) ConfigboxUserHelper::createNewUser();

			if (!$cbUserId) {
				throw new Exception('Could not make a shop account for '.$email.'.');
			}

			// A registered account, not a guest's record: registration reads these off the record.
			$db->setPreparedQuery("UPDATE `#__configbox_users` SET `billing_email` = :email, `billing_first_name` = :first, `billing_last_name` = :last, `is_temporary` = 0 WHERE `id` = :id",
				array('email' => $email, 'first' => $first, 'last' => $last, 'id' => $cbUserId));
			$db->query();
			ConfigboxUserHelper::resetUserCache($cbUserId);

			$registration = ConfigboxUserHelper::registerPlatformUser(ConfigboxUserHelper::getUser($cbUserId, null, false));

			if (!$registration) {
				throw new Exception('The host did not register '.$email.': '.ConfigboxUserHelper::getError());
			}

			$platformUserId = (int) $registration->platformUserId;

			$db->setPreparedQuery("UPDATE `#__configbox_users` SET `platform_user_id` = :platform, `is_temporary` = 0 WHERE `id` = :id",
				array('platform' => $platformUserId, 'id' => $cbUserId));
			$db->query();
			ConfigboxUserHelper::resetUserCache($cbUserId);

			$out['made'] = true;
		}
		else {
			$cbUserId = (int) ConfigboxUserHelper::getUserIdByPlatformUserId($platformUserId);
		}

		if (!$cbUserId && !self::$run['dryRun']) {
			// A host user who never signed in to the shop: its ConfigBox account is made and tied here.
			$cbUserId = (int) self::findShopAccount($email);
		}

		$out['cbUserId'] = max(0, (int) $cbUserId);

		// The party: the one the account already has, else the one seeded before by e-mail - tied to the
		// account - else a new one for the account.
		$accountPartyId = (int) ConfigboxCommerce2Party::getPartyIdByPlatformUserId($platformUserId);

		if ($accountPartyId) {
			$out['partyId'] = $accountPartyId;
		}
		elseif ($out['partyId']) {
			if (!self::$run['dryRun']) {
				$db->setPreparedQuery("UPDATE `#__cbx_party` SET `platform_user_id` = :platform, `first_name` = COALESCE(`first_name`, :first), `last_name` = COALESCE(`last_name`, :last) WHERE `id` = :id",
					array('platform' => (string) $platformUserId, 'first' => $first, 'last' => $last, 'id' => (int) $out['partyId']));
				$db->query();
			}
			$out['linked'] = true;
		}
		elseif (!self::$run['dryRun'] && $out['cbUserId']) {
			$out['partyId'] = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($out['cbUserId']);
		}

		return $out;
	}

	// ================================================================================================
	// requests
	// ================================================================================================

	/**
	 * People waiting for a sales partner account. Written as rows, not filed through
	 * ConfigboxCommerce2Partner::apply() - that would e-mail the store about people who do not exist.
	 */
	protected static function seedRequests(array $data) {

		$db = KenedoPlatform::getDb();

		foreach ($data['requests'] as $request) {

			$name = $request['first'].' '.$request['last'];

			// Somebody who asks for a sales partner account has an account of the host already.
			$account = self::ensurePersonAccount($request['email'], $request['first'], $request['last']);
			$partyId = (int) $account['partyId'];

			if ($partyId) {

				$db->setQuery("SELECT COUNT(*) FROM `#__cbx_company_user` WHERE `party_id` = ".$partyId);

				if ((int) $db->loadResult() > 0) {
					self::count(($account['made'] || $account['linked']) ? 'updated' : 'unchanged', $name.($account['made'] ? ' gets an account' : ' is tied to an account'));
					continue;
				}
			}

			if (self::$run['dryRun']) {
				self::count('created', 'request of '.$name.' for "'.$request['company'].'"');
				continue;
			}

			if (!$partyId) {
				$partyId = self::createParty('person', $name, $request['email'], $request['first'], $request['last']);
			}

			self::insertRequest($partyId, $request['company'], $request['info']);
			self::count('created', 'request of '.$name.' for "'.$request['company'].'"');
		}

		if (!self::$run['dryRun']) {
			ConfigboxCommerce2Partner::flushCache();
		}
	}

	/** A person's request for a sales partner account, waiting - put back to waiting when it was decided. */
	protected static function insertRequest($partyId, $companyName, array $info) {

		$db = KenedoPlatform::getDb();
		$now = self::$run['now'];

		$db->setPreparedQuery("INSERT INTO `#__cbx_company_user`
				(`party_id`, `company_id`, `status`, `company_name`, `company_info`, `requested_at`, `created_at`, `updated_at`)
			VALUES (:party, NULL, 'pending', :name, :info, :now, :now2, :now3)
			ON DUPLICATE KEY UPDATE `company_id` = NULL, `status` = 'pending', `company_name` = VALUES(`company_name`), `company_info` = VALUES(`company_info`),
				`decision_note` = NULL, `decided_at` = NULL, `decided_by_user_id` = NULL, `welcome_sent_at` = NULL, `updated_at` = VALUES(`updated_at`)", array(
			'party' => (int) $partyId,
			'name'  => $companyName,
			'info'  => json_encode($info, JSON_UNESCAPED_UNICODE),
			'now'   => $now,
			'now2'  => $now,
			'now3'  => $now,
		));
		$db->query();
	}

	// ================================================================================================
	// Documents - what both the history and the fixed set are made of
	// ================================================================================================

	/**
	 * A product as a document line needs it: title, SKU, base price and its questions with their
	 * answers (title and price), in the store's language.
	 *
	 * @param int $productId
	 * @return array|null id, title, sku, image, taxclassId, basePrice, questions[] (id, title, type, answers[] (id, title, price))
	 */
	protected static function loadProduct($productId) {

		$db = KenedoPlatform::getDb();
		$language = self::primaryLanguage();

		$db->setQuery("SELECT `id`, `sku`, `baseprice`, `taxclass_id`, `prod_image` FROM `#__configbox_products` WHERE `id` = ".(int) $productId);
		$row = $db->loadObject();

		if (!$row) {
			return null;
		}

		$title = trim((string) ConfigboxCacheHelper::getTranslation('#__configbox_strings', self::STR_PRODUCT_TITLE, (int) $row->id, $language));

		if ($title === '') {
			return null;
		}

		$product = array(
			'id' => (int) $row->id, 'title' => $title, 'sku' => (string) $row->sku, 'image' => (string) $row->prod_image,
			'taxclassId' => $row->taxclass_id, 'basePrice' => (float) $row->baseprice, 'questions' => array(),
		);

		$db->setQuery("SELECT q.`id`, q.`question_type`
			FROM `#__configbox_questions` AS q
			JOIN `#__configbox_pages` AS g ON g.`id` = q.`page_id`
			WHERE g.`product_id` = ".(int) $row->id." AND g.`published` = '1' AND q.`published` = '1'
			ORDER BY g.`ordering`, q.`ordering`, q.`id`
			LIMIT 6");

		foreach ((array) $db->loadObjectList() as $question) {

			$questionTitle = trim((string) ConfigboxCacheHelper::getTranslation('#__configbox_strings', self::STR_QUESTION_TITLE, (int) $question->id, $language));

			$db->setQuery("SELECT `id`, `price` FROM `#__configbox_answers` WHERE `question_id` = ".(int) $question->id." AND `published` = '1' ORDER BY `ordering`, `id` LIMIT 6");
			$answers = array();

			foreach ((array) $db->loadObjectList() as $answer) {
				$answerTitle = trim((string) ConfigboxCacheHelper::getTranslation('#__configbox_strings', self::STR_ANSWER_TITLE, (int) $answer->id, $language));
				if ($answerTitle !== '') {
					$answers[] = array('id' => (int) $answer->id, 'title' => $answerTitle, 'price' => (float) $answer->price);
				}
			}

			if ($questionTitle !== '' && $answers) {
				$product['questions'][] = array('id' => (int) $question->id, 'title' => $questionTitle, 'type' => (string) $question->question_type, 'answers' => $answers);
			}
		}

		return $product;
	}

	/**
	 * The products the generated history is made of: published, priced, and in a published product
	 * list - what a visitor of the store can actually configure. Never a suite fixture.
	 *
	 * @return array[] loadProduct()
	 */
	protected static function loadStoreProducts() {

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT p.`id`
			FROM `#__configbox_products` AS p
			JOIN `#__configbox_xref_list_product` AS x ON x.`product_id` = p.`id`
			JOIN `#__configbox_lists` AS l ON l.`id` = x.`list_id` AND l.`published` = '1'
			WHERE p.`published` = '1' AND p.`baseprice` > 0 AND p.`sku` NOT LIKE '%E2E%'
			GROUP BY p.`id`
			ORDER BY MIN(l.`id`), MIN(x.`ordering`), p.`id`
			LIMIT 8");

		$products = array();

		foreach ((array) $db->loadResultList() as $productId) {
			$product = self::loadProduct((int) $productId);
			if ($product) {
				$products[] = $product;
			}
		}

		return $products;
	}

	/**
	 * The configuration code of a generated line: the product's code pattern filled from the picked
	 * answers, as Commerce 2 freezes it with a real line. null when the product has no pattern, or the
	 * pattern names a question the line has no answer for.
	 *
	 * @param array $item makeLine()
	 * @return string|null
	 */
	protected static function configurationCode(array $item) {

		$productId = (int) $item['product']['id'];

		if (!$productId) {
			return null;
		}

		$selections = array();
		foreach ($item['selections'] as $selection) {
			$selections[(int) $selection['question']['id']] = (string) $selection['answer']['id'];
		}

		$position = (object) array('id' => 0, 'prod_id' => $productId, 'selections' => array());
		foreach ($selections as $questionId => $answerId) {
			$position->selections[] = (object) array('questionId' => $questionId, 'selection' => $answerId);
		}

		return ConfigboxBomHelper::configurationCodeOfCartPosition($position);
	}

	/**
	 * One line: a product with the answers a fixed pattern picks, and what it costs. The unit price
	 * is the base price plus the prices of the chosen answers (calculations and rules are not run).
	 *
	 * @param array $product  loadProduct()
	 * @param int   $pick     Decides the answers
	 * @param int   $quantity
	 * @param float $taxRate
	 * @return array product, selections[] (question, answer), quantity, unitNet, lineNet, lineTax
	 */
	protected static function makeLine(array $product, $pick, $quantity, $taxRate) {

		$unit = $product['basePrice'];
		$selections = array();

		foreach ($product['questions'] as $q => $question) {
			$answer = $question['answers'][($pick + $q * 7) % count($question['answers'])];
			$unit += $answer['price'];
			$selections[] = array('question' => $question, 'answer' => $answer);
		}

		$unit = round($unit, 2);
		$lineNet = round($unit * $quantity, 2);

		return array('product' => $product, 'selections' => $selections, 'quantity' => (int) $quantity, 'unitNet' => $unit, 'lineNet' => $lineNet, 'lineTax' => round($lineNet * $taxRate / 100, 2));
	}

	/**
	 * The lines of one generated document: one to three products, each configured by a fixed pattern
	 * (so every run makes the same documents) and in a quantity that brings the document close to
	 * what it should be worth.
	 *
	 * @param array[] $products loadStoreProducts()
	 * @param float   $target   What the document should be worth net, roughly
	 * @param int     $seed     Decides products, answers and the number of lines
	 * @param float   $taxRate
	 * @return array[] makeLine()
	 */
	protected static function generateLines(array $products, $target, $seed, $taxRate) {

		// A store with nothing to configure: one line that says what the amount is.
		if (!$products) {
			$net = round($target, 2);
			return array(array(
				'product' => array('id' => 0, 'title' => 'Demo item', 'sku' => 'DEMO', 'image' => '', 'taxclassId' => null, 'basePrice' => $net),
				'selections' => array(), 'quantity' => 1, 'unitNet' => $net, 'lineNet' => $net, 'lineTax' => round($net * $taxRate / 100, 2),
			));
		}

		$count = min(count($products), 1 + ($seed % 3));
		$lines = array();

		for ($n = 0; $n < $count; $n++) {

			// The product the pattern lands on - or, where that one alone costs more than this line's
			// share of the document, the next one that does not (the cheapest, if they all do).
			$share = $target / $count;
			$product = null;

			for ($k = 0; $k < count($products); $k++) {
				$candidate = $products[($seed + $n * 5 + $k) % count($products)];
				if ($candidate['basePrice'] <= $share * 1.25) {
					$product = $candidate;
					break;
				}
				if ($product === null || $candidate['basePrice'] < $product['basePrice']) {
					$product = $candidate;
				}
			}

			$line = self::makeLine($product, $seed + $n, 1, $taxRate);

			// Its share of the document's worth, in whole pieces - at least one, at most a pallet.
			$quantity = (int) max(1, min(24, round($share / max($line['unitNet'], 0.01))));

			$lines[] = self::makeLine($product, $seed + $n, $quantity, $taxRate);
		}

		return $lines;
	}

	/** @return float[] net, tax - a document's totals are the sums of its lines, nothing else. */
	protected static function totals(array $lines) {
		return array('net' => round(array_sum(array_column($lines, 'lineNet')), 2), 'tax' => round(array_sum(array_column($lines, 'lineTax')), 2));
	}

	/** The address as a document freezes it (Commerce2FreezeService::addressSnapshot()). */
	protected static function addressSnapshot($addressId) {

		if (!$addressId) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_address` WHERE `id` = ".(int) $addressId);
		$address = $db->loadObject();

		if (!$address) {
			return null;
		}

		return json_encode(array(
			'address_id' => (int) $address->id, 'recipient_name' => $address->recipient_name, 'organization' => $address->organization,
			'phone' => $address->phone, 'email' => $address->email, 'line1' => $address->line1, 'line2' => $address->line2,
			'city' => $address->city, 'postal_code' => $address->postal_code, 'country_code' => $address->country_code,
			'subdivision_code' => $address->subdivision_code, 'tax_id' => $address->tax_id, 'tax_id_type' => $address->tax_id_type,
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	/**
	 * Writes a quote or an order with its lines, the way Commerce2FreezeService leaves one: the
	 * document, each line with its product snapshot, one configuration row per answered question,
	 * the line's tax rate - and, for a sales partner's document, what the partner earns on it.
	 *
	 * @param string  $type    quote | order
	 * @param array   $fields  The document's columns but the totals
	 * @param array[] $lines   makeLine()
	 * @param string  $country The jurisdiction of the tax rows
	 * @param float   $taxRate
	 * @return int The document's id
	 */
	protected static function insertDocument($type, array $fields, array $lines, $country, $taxRate) {

		$db = KenedoPlatform::getDb();
		$totals = self::totals($lines);
		$created = $fields['created_at'];

		$doc = (object) $fields;
		$doc->id = null;
		$doc->total_net = $totals['net'];
		$doc->total_tax = $totals['tax'];
		$doc->total_gross = $totals['net'] + $totals['tax'];
		$doc->total_discount = 0;
		$doc->tax_breakdown = json_encode(array(array('jurisdiction' => $country, 'name' => 'VAT', 'rate' => round((float) $taxRate, 2), 'taxable' => round($totals['net'], 4), 'amount' => round($totals['tax'], 4))), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$doc->source = 'native';
		// Last changed: the latest thing that happened to it (released, approval asked or decided, paid) -
		// so a seeded document is not older than its own history.
		$doc->updated_at = isset($fields['updated_at']) ? $fields['updated_at'] : $created;
		foreach (array('released_at', 'approval_requested_at', 'approval_decided_at', 'store_approval_requested_at', 'store_approval_decided_at', 'agent_accepted_at', 'paid_on') as $eventColumn) {
			if (!empty($fields[$eventColumn]) && $fields[$eventColumn] > $doc->updated_at) {
				$doc->updated_at = $fields[$eventColumn];
			}
		}

		$db->insertObject('#__cbx_'.$type, $doc, 'id');
		$docId = (int) $doc->id;
		$fk = $type.'_id';

		foreach ($lines as $ordering => $item) {

			$line = new stdClass();
			$line->id = null;
			$line->{$fk} = $docId;
			$line->ordering = $ordering;
			$line->product_id = $item['product']['id'] ?: null;
			$line->product_snapshot = json_encode(array(
				'product_id' => $item['product']['id'], 'title' => $item['product']['title'], 'sku' => $item['product']['sku'],
				'image' => $item['product']['image'], 'base_price_net' => $item['product']['basePrice'],
				'taxclass_id' => $item['product']['taxclassId'], 'weight' => 0,
			), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
			$line->quantity = $item['quantity'];
			$line->unit_price_net = $item['unitNet'];
			$line->line_total_net = $item['lineNet'];
			$line->tax_category = ($item['product']['taxclassId'] !== null) ? (string) $item['product']['taxclassId'] : null;
			$line->tax_status = 'taxable';
			$line->taxable_amount = $item['lineNet'];
			$line->tax_rate = $taxRate;
			$line->tax_amount = $item['lineTax'];
			$line->tax_behavior = 'exclusive';
			$line->configuration_code = self::configurationCode($item);
			$line->created_at = $created;
			$line->updated_at = $created;
			$db->insertObject('#__cbx_'.$type.'_line', $line, 'id');

			foreach ($item['selections'] as $position => $selection) {

				$config = new stdClass();
				$config->id = null;
				$config->line_id = (int) $line->id;
				$config->ordering = $position;
				$config->question_id = $selection['question']['id'];
				$config->answer_id = $selection['answer']['id'];
				$config->question_snapshot = json_encode(array(
					'question_id' => $selection['question']['id'], 'question_type' => $selection['question']['type'], 'question_title' => $selection['question']['title'],
				), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
				$config->value = (string) $selection['answer']['id'];
				$config->output_value = $selection['answer']['title'];
				$config->price_net = $selection['answer']['price'];
				$config->weight = 0;
				$config->show_in_overviews = 1;
				$config->created_at = $created;
				$config->updated_at = $created;
				$db->insertObject('#__cbx_'.$type.'_line_config', $config, 'id');
			}

			if ($item['lineTax'] != 0.0) {
				$rate = new stdClass();
				$rate->id = null;
				$rate->{$fk} = $docId;
				$rate->line_id = (int) $line->id;
				$rate->jurisdiction = $country;
				$rate->tax_name = 'VAT';
				$rate->rate = $taxRate;
				$rate->taxable_amount = $item['lineNet'];
				$rate->tax_amount = $item['lineTax'];
				$db->insertObject('#__cbx_'.$type.'_tax_rate', $rate, 'id');
			}
		}

		if (!empty($fields['sales_partner_id'])) {
			Commerce2CommissionService::applyToDocument($type, $docId);
		}

		return $docId;
	}

	// ================================================================================================
	// history
	// ================================================================================================

	/** @return int How many orders the history holds when it is complete. */
	protected static function expectedHistoryOrders(array $history) {

		$orders = 0;

		foreach ($history['places'] as $place) {
			$orders += $place[4] * 2;
		}

		return $orders;
	}

	/** Removes the generated history: its orders, its quotes and its buyers. */
	protected static function removeHistory(array $history) {

		$db = KenedoPlatform::getDb();
		$dry = self::$run['dryRun'];
		$buyers = str_replace('%d', '%', $history['buyerEmail']);

		$counts = array();

		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_order` WHERE `import_batch_id` = :batch", array('batch' => $history['batch']));
		$counts['orders'] = (int) $db->loadResult();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `quote_number` LIKE :prefix", array('prefix' => $history['numberPrefix'].'%'));
		$counts['quotes'] = (int) $db->loadResult();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_party` WHERE `email` LIKE :buyers", array('buyers' => $buyers));
		$counts['buyers'] = (int) $db->loadResult();

		if (!$dry) {
			$db->setPreparedQuery("DELETE FROM `#__cbx_order` WHERE `import_batch_id` = :batch", array('batch' => $history['batch']));
			$db->query();
			$db->setPreparedQuery("DELETE FROM `#__cbx_quote` WHERE `quote_number` LIKE :prefix", array('prefix' => $history['numberPrefix'].'%'));
			$db->query();
			$db->setPreparedQuery("DELETE FROM `#__cbx_party` WHERE `email` LIKE :buyers", array('buyers' => $buyers));
			$db->query();
		}

		foreach ($counts as $what => $number) {
			if ($number) {
				self::count('removed', $number.' generated '.$what, $number);
			}
		}
	}

	/**
	 * The buyer of one place of the history (history > buyers in the definition, by city).
	 *
	 * @param array  $history
	 * @param string $city
	 * @return array name, first, last, street, postal, phone
	 * @throws Exception When the definition has no buyer for the place
	 */
	protected static function historyBuyer(array $history, $city) {

		if (empty($history['buyers'][$city])) {
			throw new Exception('The history place "'.$city.'" has no buyer in the definition (history > buyers).');
		}

		return $history['buyers'][$city];
	}

	/**
	 * Buyers of a history an earlier version wrote - "Demo buyer <city>" at "Demo street 1", postcode
	 * 00000, no phone - get the definition's company, contact, address and phone: on the buyer, on its
	 * address and on the addresses frozen into the history's quotes and orders. A value is replaced
	 * only where it is still exactly the placeholder; anything somebody changed stays. Numbers, dates
	 * and totals of the documents are not touched, so the statistics stay what they are.
	 */
	protected static function repairHistoryBuyers(array $history) {

		$db = KenedoPlatform::getDb();
		$dry = self::$run['dryRun'];
		$repaired = 0;

		$db->startTransaction();

		try {

			foreach ($history['places'] as $index => $place) {

				$city = $place[2];
				$buyer = self::historyBuyer($history, $city);
				$partyId = self::findPartyId(sprintf($history['buyerEmail'], $index + 1));

				if (!$partyId) {
					continue;
				}

				$changed = self::replacePlaceholders($partyId,
					array('display_name' => array('Demo buyer '.$city, $buyer['name'])),
					array(
						'recipient_name' => array('Demo buyer', $buyer['first'].' '.$buyer['last']),
						'organization'   => array('Demo buyer '.$city, $buyer['name']),
						'line1'          => array('Demo street 1', $buyer['street']),
						'postal_code'    => array('00000', $buyer['postal']),
						'phone'          => array('', $buyer['phone']),
					),
					array(
						array('table' => '#__cbx_order', 'where' => '`import_batch_id` = :scope', 'scope' => $history['batch']),
						array('table' => '#__cbx_quote', 'where' => '`quote_number` LIKE :scope', 'scope' => $history['numberPrefix'].'%'),
					)
				);

				if ($changed) {
					$repaired++;
					self::count('updated', 'the buyer in '.$city.' is now "'.$buyer['name'].'" ('.$changed.' records: the buyer, its address, its quotes and orders)');
				}
			}

			$db->commitTransaction();
		}
		catch (Throwable $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		if ($repaired && !$dry) {
			self::line('line', '  '.$repaired.' buyers of the history got real names and addresses; numbers, dates and totals stay.');
		}
	}

	/**
	 * Replaces values an earlier version of the seeder wrote with the definition's: on a party, on its
	 * billing address and on the addresses frozen into its documents (billing and shipping snapshot).
	 * Each value only where it is still exactly the old one, so a second run changes nothing and
	 * whatever somebody edited stays.
	 *
	 * @param int     $partyId
	 * @param array   $partyFixes   party column => array(old, new)
	 * @param array   $addressFixes address column (= snapshot key) => array(old, new); an old '' also
	 *                              matches NULL
	 * @param array[] $documents    table, where (an SQL condition with the placeholder :scope), scope -
	 *                              the documents of the party that may be changed
	 * @return int How many records changed (or would, in a dry run)
	 */
	protected static function replacePlaceholders($partyId, array $partyFixes, array $addressFixes, array $documents) {

		$db = KenedoPlatform::getDb();
		$dry = self::$run['dryRun'];
		$changed = 0;
		$now = self::$run['now'];

		$patch = function ($row) use ($addressFixes) {
			$changes = array();
			foreach ($addressFixes as $column => $fix) {
				$current = is_array($row) ? (array_key_exists($column, $row) ? $row[$column] : false) : (property_exists($row, $column) ? $row->$column : false);
				if ($current === false) {
					continue;
				}
				if ((string) $current === $fix[0] && $fix[0] !== $fix[1]) {
					$changes[$column] = $fix[1];
				}
			}
			return $changes;
		};

		// The party.
		$db->setPreparedQuery("SELECT * FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $partyId));
		$party = $db->loadObject();

		$changes = array();
		foreach ($partyFixes as $column => $fix) {
			if ($party && (string) $party->$column === $fix[0]) {
				$changes[$column] = $fix[1];
			}
		}

		if ($changes) {
			if (!$dry) {
				$changes['updated_at'] = $now;
				self::updateColumns('#__cbx_party', (int) $partyId, $changes);
			}
			$changed++;
		}

		// Its addresses.
		$db->setPreparedQuery("SELECT * FROM `#__cbx_address` WHERE `party_id` = :id", array('id' => (int) $partyId));
		$addresses = (array) $db->loadObjectList();

		foreach ($addresses as $address) {
			$changes = $patch($address);
			if ($changes) {
				if (!$dry) {
					$changes['updated_at'] = $now;
					self::updateColumns('#__cbx_address', (int) $address->id, $changes);
				}
				$changed++;
			}
		}

		// The addresses its documents froze. All documents of one buyer usually carry the same snapshot,
		// so each distinct one is patched once and written to every document that has it. The documents'
		// own dates stay (a changed address is no change to the document).
		foreach ($documents as $scope) {

			// Documents, not snapshots: billing and shipping address of one document count once.
			$documentsChanged = array();

			foreach (array('billing_address_snapshot', 'shipping_address_snapshot') as $column) {

				$documentsChanged[$column] = 0;

				$db->setPreparedQuery("SELECT `".$column."` AS `snapshot`, COUNT(*) AS `documents` FROM `".$scope['table']."`
					WHERE `customer_party_id` = :party AND ".$scope['where']." AND `".$column."` IS NOT NULL GROUP BY `".$column."`",
					array('party' => (int) $partyId, 'scope' => $scope['scope']));
				$snapshots = (array) $db->loadObjectList();

				foreach ($snapshots as $snapshot) {

					$decoded = json_decode((string) $snapshot->snapshot, true);

					if (!is_array($decoded)) {
						continue;
					}

					$changes = $patch($decoded);

					if (!$changes) {
						continue;
					}

					$documentsChanged[$column] += (int) $snapshot->documents;

					if ($dry) {
						continue;
					}

					$new = json_encode(array_merge($decoded, $changes), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
					$db->setPreparedQuery("UPDATE `".$scope['table']."` SET `".$column."` = :new
						WHERE `customer_party_id` = :party AND ".$scope['where']." AND `".$column."` = :old",
						array('new' => $new, 'old' => (string) $snapshot->snapshot, 'party' => (int) $partyId, 'scope' => $scope['scope']));
					$db->query();
				}
			}

			$changed += max($documentsChanged);
		}

		return $changed;
	}

	/**
	 * Two years of orders and quotes, some through sales partners and some direct, growing in some
	 * places and shrinking in others. Left alone when it is complete; a history that is not (an
	 * interrupted run, a Commerce reset) is removed and written again, in one transaction.
	 */
	protected static function seedHistory(array $data) {

		if (empty($data['history'])) {
			return;
		}

		// Hundreds of orders written directly are ConfigBox orders without host orders - wrong where the
		// host runs checkout. There the history is left out (a note, not a skip: nothing is missing).
		if (self::hostOwnsCheckout()) {
			self::line('note', '  The shop runs checkout itself: the generated history (orders without host orders) is left out.');
			return;
		}

		$history = $data['history'];
		$db = KenedoPlatform::getDb();
		$dry = self::$run['dryRun'];
		$taxRate = (float) $data['taxRate'];
		$expected = self::expectedHistoryOrders($history);

		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_order` WHERE `import_batch_id` = :batch", array('batch' => $history['batch']));
		$have = (int) $db->loadResult();

		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_party` WHERE `email` LIKE :buyers", array('buyers' => str_replace('%d', '%', $history['buyerEmail'])));
		$buyers = (int) $db->loadResult();

		if ($have === $expected && $buyers === count($history['places'])) {

			// Buyers an earlier version made with placeholder names and addresses get the definition's.
			self::repairHistoryBuyers($history);

			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `quote_number` LIKE :prefix", array('prefix' => $history['numberPrefix'].'%'));
			self::count('unchanged', '', $have + (int) $db->loadResult());

			$db->setPreparedQuery("SELECT DATEDIFF(UTC_TIMESTAMP(), MAX(`created_at`)) FROM `#__cbx_order` WHERE `import_batch_id` = :batch", array('batch' => $history['batch']));
			$age = (int) $db->loadResult();

			if ($age > 45) {
				self::line('note', '  The generated history ends '.$age.' days ago. Run with the reset option and the history section to move it up to today.');
			}

			return;
		}

		if ($dry) {
			self::count('created', $expected.' generated orders and their quotes', $expected);
			return;
		}

		$products = self::loadStoreProducts();
		$currency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;
		$now = self::$run['now'];
		$model = KenedoModel::getModel('ConfigboxModelParty');

		// Thousands of rows: one transaction instead of one per insert - and all or nothing.
		$db->startTransaction();

		try {

			if ($have || $buyers) {
				self::removeHistory($history);
			}

			$sequence = 0;
			$orderCount = 0;
			$quoteCount = 0;

			foreach ($history['places'] as $index => $place) {

				list($country, $region, $city, $companyKey, $orders, $average, $growth) = $place;

				// Two years, so every period has one before it to compare with.
				$orders = $orders * 2;

				$partnerId = ($companyKey !== '') ? self::companyId($data, $companyKey) : 0;
				$authorPartyId = 0;

				if ($partnerId) {
					$authorPartyId = (int) self::companyRow($partnerId)->party_id;
				}

				$buyer = self::historyBuyer($history, $city);
				$partyId = self::createParty('organization', $buyer['name'], sprintf($history['buyerEmail'], $index + 1), '', '', $authorPartyId);

				$addressId = self::ensureAddress($partyId, array(
					'recipient' => $buyer['first'].' '.$buyer['last'], 'organization' => $buyer['name'], 'email' => sprintf($history['buyerEmail'], $index + 1),
					'street' => $buyer['street'], 'postal' => $buyer['postal'], 'city' => $city, 'country' => $country, 'region' => $region, 'phone' => $buyer['phone'],
				), '');

				// Somebody who buys directly raised the document themselves.
				$authorPartyId = $authorPartyId ?: $partyId;
				$snapshot = self::addressSnapshot($addressId);

				for ($i = 0; $i < $orders; $i++) {

					$sequence++;

					// The same figures on every run: spread around the average by a fixed pattern. The
					// figure is what the document should be worth, roughly - its lines are made to come
					// close to it, and what the document then says is the sum of those lines.
					$target = round($average * (0.55 + (($sequence * 37) % 90) / 100), 2);

					// The share `growth` of a place's orders falls into the last twelve months, the rest
					// into the twelve before; within its year each order sits on a fixed, scattered day.
					$recent = ($i < (int) round($orders * $growth));
					$daysAgo = (($sequence * 37) % 360) + ($recent ? 0 : 365);
					$created = self::ago($daysAgo * 86400);

					$lines = self::generateLines($products, $target, $sequence, $taxRate);
					$number = $history['numberPrefix'].str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);

					$base = array(
						'author_party_id' => $authorPartyId, 'customer_party_id' => $partyId,
						'billing_address_id' => $addressId, 'shipping_address_id' => $addressId,
						'billing_address_snapshot' => $snapshot, 'shipping_address_snapshot' => $snapshot,
						'currency' => $currency,
					);

					if ($partnerId) {
						$base['sales_partner_id'] = $partnerId;
					}

					$orderId = self::insertDocument('order', array_merge($base, array(
						'order_number' => $number, 'status' => 'confirmed', 'paid' => '1', 'import_batch_id' => $history['batch'], 'created_at' => $created,
					)), $lines, $country, $taxRate);
					$orderCount++;

					// Roughly three quotes for every two orders: every order had one, and some came to nothing.
					foreach (($sequence % 2 === 0) ? array(0, 9) : array(0) as $n => $earlier) {

						// The quote that became the order has the order's lines; the one that came to
						// nothing asked for a little more.
						$quoteLines = ($n === 0) ? $lines : self::generateLines($products, $target * 1.2, $sequence + 3, $taxRate);
						$quoteTime = strtotime($created.' UTC') - ($earlier + 5) * 86400;
						$quoteCreated = gmdate('Y-m-d H:i:s', $quoteTime);

						// The one that became the order is closed. The other was sent and never answered -
						// or, where it is recent enough to still be valid, is a draft the partner is still
						// putting together.
						$status = ($n === 0) ? 'converted' : (($quoteTime + 30 * 86400 >= strtotime($now.' UTC')) ? 'draft' : 'sent');

						$quoteId = self::insertDocument('quote', array_merge($base, array(
							'quote_number' => $number.'-'.($n + 1), 'status' => $status, 'converted_order_id' => ($n === 0) ? $orderId : null,
							'pricing_mode' => 'auto', 'created_at' => $quoteCreated, 'valid_until' => gmdate('Y-m-d', $quoteTime + 30 * 86400),
						)), $quoteLines, $country, $taxRate);
						$quoteCount++;

						if ($n === 0) {
							$db->setQuery("UPDATE `#__cbx_order` SET `origin_quote_id` = ".$quoteId." WHERE `id` = ".$orderId);
							$db->query();
						}
					}
				}
			}

			$db->commitTransaction();
		}
		catch (Throwable $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		self::count('created', $orderCount.' orders and '.$quoteCount.' quotes in '.count($history['places']).' places, over two years, made of '
			.($products ? count($products).' products of the store' : 'a placeholder item - the store has no priced product in a product list'), $orderCount + $quoteCount);
	}

	// ================================================================================================
	// documents
	// ================================================================================================

	/**
	 * Who raised a document and who it is for, as parties and an address.
	 *
	 * @param array $data
	 * @param array $doc A quote or order of the definition
	 * @return array|null author, customer, createdBy, addressId, partnerId, country, undisclosed -
	 *                    null when somebody it names is not there
	 */
	protected static function resolveDocumentParties(array $data, array $doc) {

		$db = KenedoPlatform::getDb();
		list($byKind, $byKey) = explode(':', $doc['by'], 2);

		$out = array('author' => 0, 'customer' => 0, 'createdBy' => null, 'addressId' => 0, 'partnerId' => 0, 'country' => '', 'undisclosed' => 0, 'limit' => null);

		if ($byKind === 'company') {

			$companyId = self::companyId($data, $byKey);

			if (!$companyId) {
				return null;
			}

			$company = self::companyRow($companyId);
			$out['author'] = (int) $company->party_id;
			$out['customer'] = (int) $company->party_id;
			$out['country'] = (string) $company->country_code;

			if ($company->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
				$out['partnerId'] = $companyId;
			}
		}
		else {

			$partyId = self::findPartyId($byKey);

			if (!$partyId) {
				return null;
			}

			$out['author'] = $partyId;
			$out['customer'] = $partyId;
			$out['createdBy'] = $partyId;

			// Their own address, or their company's.
			$db->setQuery("SELECT r.`to_party_id`, r.`order_limit_net` FROM `#__cbx_party_relationship` AS r WHERE r.`relation` = 'works_at' AND r.`from_party_id` = ".$partyId." LIMIT 1");
			$membership = $db->loadObject();

			if ($membership) {
				$out['limit'] = $membership->order_limit_net;
			}

			$addressOf = array($partyId);

			if ($membership) {
				$addressOf[] = (int) $membership->to_party_id;
			}
		}

		if (strpos($doc['for'], 'customer:') === 0) {

			$customerId = self::id('party', substr($doc['for'], 9));

			if (!$customerId) {
				list($companyKey, $customerKey) = explode('/', substr($doc['for'], 9), 2);
				$customerId = isset($data['companies'][$companyKey]['customers'][$customerKey])
					? self::findPartyId($data['companies'][$companyKey]['customers'][$customerKey]['email']) : 0;
			}

			if (!$customerId) {
				return null;
			}

			$out['customer'] = $customerId;
			$addressOf = array($customerId);
		}
		elseif ($doc['for'] === 'undisclosed') {
			$out['undisclosed'] = 1;
		}

		if (!isset($addressOf)) {
			$addressOf = array($out['customer']);
		}

		foreach ($addressOf as $ownerId) {

			$db->setQuery("SELECT `id`, `country_code` FROM `#__cbx_address` WHERE `party_id` = ".(int) $ownerId." ORDER BY `id` LIMIT 1");
			$address = $db->loadObject();

			if ($address) {
				$out['addressId'] = (int) $address->id;
				$out['country'] = (string) $address->country_code;
				break;
			}
		}

		if ($out['country'] === '') {
			$out['country'] = 'AT';
		}

		return $out;
	}

	/**
	 * The documents of the fixed set: one for every state. Each is found again by its number and
	 * then left alone, so a document a person changed while clicking through stays changed until a
	 * reset.
	 */
	protected static function seedDocuments(array $data) {

		if (empty($data['documents'])) {
			return;
		}

		// The demo's documents are made the way the store makes them; the suite's are written directly.
		if (isset($data['documents']['via']) && $data['documents']['via'] === 'freeze') {
			self::seedFrozenDocuments($data);
			self::seedDeals($data);
			return;
		}

		$db = KenedoPlatform::getDb();
		$dry = self::$run['dryRun'];
		$taxRate = (float) $data['taxRate'];
		$currency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;
		$validity = Commerce2QuoteService::DEFAULT_VALIDITY_DAYS;

		$linesOf = function(array $doc) use ($taxRate) {

			$lines = array();

			foreach ($doc['lines'] as $line) {

				$productId = self::findProductId($line['sku']);
				$product = $productId ? self::loadProduct($productId) : null;

				if (!$product) {
					return null;
				}

				$lines[] = self::makeLine($product, (int) $line['pick'], (int) $line['quantity'], $taxRate);
			}

			return $lines;
		};

		$number = 0;

		foreach ($data['documents']['quotes'] as $quote) {

			$number++;

			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_quote` WHERE `quote_number` = :number LIMIT 1", array('number' => $quote['number']));

			if ((int) $db->loadResult()) {
				self::count('unchanged', '', isset($quote['order']) ? 2 : 1);
				continue;
			}

			$parties = self::resolveDocumentParties($data, $quote);
			$lines = $linesOf($quote);

			if ($dry && (!$parties || !$lines)) {
				self::count('created', 'quote '.$quote['number'].' ('.$quote['status'].')');
				continue;
			}

			if (!$parties || !$lines) {
				self::count('skipped', 'quote '.$quote['number'].' - '.(!$lines ? 'a product it names is not in the store' : 'somebody it names is not there'));
				continue;
			}

			if ($dry) {
				self::count('created', 'quote '.$quote['number'].' ('.$quote['status'].')', isset($quote['order']) ? 2 : 1);
				continue;
			}

			// A few minutes apart, so the lists sort the same way on every site.
			$created = self::ago($quote['daysAgo'] * 86400 + $number * 420);
			$snapshot = self::addressSnapshot($parties['addressId']);
			$pricing = isset($quote['pricing']) ? $quote['pricing'] : 'auto';

			$fields = array(
				'quote_number' => $quote['number'], 'author_party_id' => $parties['author'], 'customer_party_id' => $parties['customer'],
				'created_by_party_id' => $parties['createdBy'], 'billing_address_id' => $parties['addressId'] ?: null, 'shipping_address_id' => $parties['addressId'] ?: null,
				'billing_address_snapshot' => $snapshot, 'shipping_address_snapshot' => $snapshot,
				'status' => $quote['status'], 'pricing_mode' => $pricing, 'customer_undisclosed' => $parties['undisclosed'],
				'customer_reference' => isset($quote['reference']) ? $quote['reference'] : null, 'buyer_note' => isset($quote['note']) ? $quote['note'] : null,
				'cost_center' => isset($quote['costCenter']) ? $quote['costCenter'] : null,
				'currency' => $currency, 'created_at' => $created,
				// A request has no validity yet: the clock starts when the store names its prices.
				'valid_until' => ($quote['status'] === 'requested') ? null : gmdate('Y-m-d', strtotime($created.' UTC') + $validity * 86400),
			);

			if ($pricing === 'on_request' && isset($quote['releasedDaysAgo'])) {
				$fields['released_at'] = self::ago($quote['releasedDaysAgo'] * 86400);
				$fields['valid_until'] = gmdate('Y-m-d', strtotime($fields['released_at'].' UTC') + $validity * 86400);
				$fields['updated_at'] = $fields['released_at'];
			}

			if ($parties['partnerId']) {
				$fields['sales_partner_id'] = $parties['partnerId'];
			}

			$approverId = 0;

			if (isset($quote['approval'])) {

				$approval = $quote['approval'];
				$totals = self::totals($lines);

				$fields['approval_status'] = $approval['status'];
				$fields['approval_reason'] = 'company_limit';
				$fields['approval_limit_net'] = ($parties['limit'] !== null) ? $parties['limit'] : round($totals['net'] / 2, 2);
				$fields['approval_requested_by_party_id'] = $parties['author'];
				$fields['approval_requested_at'] = gmdate('Y-m-d H:i:s', strtotime($created.' UTC') + 600);
				$fields['approval_note'] = isset($approval['note']) ? $approval['note'] : null;

				if ($approval['status'] !== ConfigboxCommerce2Mandate::APPROVAL_PENDING) {
					$approverId = isset($approval['by']) ? self::findPartyId($approval['by']) : 0;
					$fields['approval_decided_by_party_id'] = $approverId ?: null;
					$fields['approval_decided_at'] = gmdate('Y-m-d H:i:s', strtotime($created.' UTC') + 86400);
					$fields['approval_decision_note'] = isset($approval['decisionNote']) ? $approval['decisionNote'] : null;
					$fields['updated_at'] = $fields['approval_decided_at'];
				}
			}

			$db->startTransaction();

			try {

				$quoteId = self::insertDocument('quote', $fields, $lines, $parties['country'], $taxRate);

				if (isset($quote['order'])) {

					$order = $quote['order'];
					$orderCreated = self::ago($order['daysAgo'] * 86400 + $number * 420);

					$orderFields = array(
						'order_number' => $order['number'], 'author_party_id' => $parties['author'], 'customer_party_id' => $parties['customer'],
						'created_by_party_id' => $parties['createdBy'], 'billing_address_id' => $fields['billing_address_id'], 'shipping_address_id' => $fields['shipping_address_id'],
						'billing_address_snapshot' => $snapshot, 'shipping_address_snapshot' => $snapshot,
						'status' => $order['status'], 'paid' => $order['paid'] ? '1' : '0', 'paid_on' => $order['paid'] ? $orderCreated : null,
						'customer_reference' => $fields['customer_reference'], 'cost_center' => $fields['cost_center'],
						'customer_undisclosed' => $parties['undisclosed'], 'origin_quote_id' => $quoteId, 'currency' => $currency, 'created_at' => $orderCreated,
						'approved_by_party_id' => $approverId ?: null,
					);

					if ($parties['partnerId']) {
						$orderFields['sales_partner_id'] = $parties['partnerId'];
					}

					$orderId = self::insertDocument('order', $orderFields, $lines, $parties['country'], $taxRate);

					$db->setQuery("UPDATE `#__cbx_quote` SET `converted_order_id` = ".$orderId." WHERE `id` = ".$quoteId);
					$db->query();
				}

				$db->commitTransaction();
			}
			catch (Throwable $e) {
				$db->rollbackTransaction();
				throw $e;
			}

			self::count('created', 'quote '.$quote['number'].' ('.$quote['status'].(isset($quote['approval']) ? ', approval '.$quote['approval']['status'] : '').')'
				.(isset($quote['order']) ? ' and order '.$quote['order']['number'] : ''), isset($quote['order']) ? 2 : 1);
		}

		foreach ($data['documents']['orders'] as $order) {

			$number++;

			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_order` WHERE `order_number` = :number LIMIT 1", array('number' => $order['number']));

			if ((int) $db->loadResult()) {
				self::count('unchanged');
				continue;
			}

			$parties = self::resolveDocumentParties($data, $order);
			$lines = $linesOf($order);

			if ($dry) {
				self::count('created', 'order '.$order['number'].' ('.$order['status'].')');
				continue;
			}

			if (!$parties || !$lines) {
				self::count('skipped', 'order '.$order['number'].' - '.(!$lines ? 'a product it names is not in the store' : 'somebody it names is not there'));
				continue;
			}

			$created = self::ago($order['daysAgo'] * 86400 + $number * 420);
			$snapshot = self::addressSnapshot($parties['addressId']);

			$fields = array(
				'order_number' => $order['number'], 'author_party_id' => $parties['author'], 'customer_party_id' => $parties['customer'],
				'created_by_party_id' => $parties['createdBy'], 'billing_address_id' => $parties['addressId'] ?: null, 'shipping_address_id' => $parties['addressId'] ?: null,
				'billing_address_snapshot' => $snapshot, 'shipping_address_snapshot' => $snapshot,
				'status' => $order['status'], 'paid' => $order['paid'] ? '1' : '0', 'paid_on' => $order['paid'] ? $created : null,
				'cost_center' => isset($order['costCenter']) ? $order['costCenter'] : null,
				'customer_undisclosed' => $parties['undisclosed'], 'currency' => $currency, 'created_at' => $created,
			);

			if ($parties['partnerId']) {
				$fields['sales_partner_id'] = $parties['partnerId'];
			}

			$db->startTransaction();

			try {
				self::insertDocument('order', $fields, $lines, $parties['country'], $taxRate);
				$db->commitTransaction();
			}
			catch (Throwable $e) {
				$db->rollbackTransaction();
				throw $e;
			}

			self::count('created', 'order '.$order['number'].' ('.$order['status'].', '.($order['paid'] ? 'paid' : 'not paid').')');
		}
	}

	// ================================================================================================
	// documents, made the way the store makes them
	// ================================================================================================

	/**
	 * The demo's documents through the component's own services: each configured in a cart, frozen
	 * (Commerce2FreezeService), priced by the store and the partner where the definition says so
	 * (ConfigboxLinePrices::setStorePrices(), Commerce2CommissionService::setCustomerPrices()) and, for
	 * an order of a quote, converted (Commerce2ConvertService). None of them mails anybody; a webhook only
	 * goes out where the store has subscribers. Afterwards the document gets its number, state and dates
	 * - the services that would change those (release, decline, accept) also tell the buyer, so they are
	 * not run. Each document is found again by its number and then left alone.
	 *
	 * Where the host runs checkout (Magento) an order is made only through the platform's optional
	 * createHostOrderForSeed() (see hostOwnsCheckout()); without it the orders are left out, a quote that
	 * became an order there stays accepted, and the run says so.
	 *
	 * @param array $data The layer
	 */
	/**
	 * The sales partners' deals on their demo quotes (Commerce2DealService): a spread over the stages, a
	 * few won and lost, expected close dates - so the partner area's deal column, its filters and the
	 * deal panel have something to show. Written straight onto the quotes (no webhook, nobody told), also
	 * onto quotes an earlier run made. Dates count from the quote's creation, so a second run on another
	 * day changes nothing. A quote that became an order is won when its order was made.
	 *
	 * Per quote of the definition, `deal`: stage (a stage key), status (open | won | lost, default open),
	 * closeAfter (days after the quote was made: the expected close date), closedAfter (days after it was
	 * made: when it was won or lost), lostReason.
	 *
	 * @param array $data
	 */
	protected static function seedDeals(array $data) {

		if (self::$run['dryRun'] || !ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', 'deal_status')) {
			return;
		}

		$db = KenedoPlatform::getDb();

		foreach ($data['documents']['quotes'] as $doc) {

			if (empty($doc['deal']) && empty($doc['order'])) {
				continue;
			}

			$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `quote_number` = :number AND `sales_partner_id` IS NOT NULL", array('number' => $doc['number']));
			$quote = $db->loadObject();

			if (!$quote) {
				continue;
			}

			$deal = !empty($doc['deal']) ? $doc['deal'] : array();
			$created = substr((string) $quote->created_at, 0, 10);
			$at = function($days) use ($quote) {
				return date('Y-m-d H:i:s', strtotime((string) $quote->created_at) + (int) $days * 86400);
			};

			$status = isset($deal['status']) ? $deal['status'] : (!empty($doc['order']) ? Commerce2DealService::STATUS_WON : Commerce2DealService::STATUS_OPEN);
			$stage = isset($deal['stage']) ? Commerce2DealService::getStageByKey($deal['stage']) : null;
			if (!$stage) {
				$stage = Commerce2DealService::getStage((int) $quote->deal_stage_id);
			}

			$wanted = array(
				'deal_status'              => $status,
				'deal_stage_id'            => $stage ? $stage->id : null,
				'deal_probability'         => ($status === Commerce2DealService::STATUS_WON) ? 100 : (($status === Commerce2DealService::STATUS_LOST) ? 0 : ($stage ? $stage->probability : null)),
				'deal_expected_close_date' => isset($deal['closeAfter']) ? date('Y-m-d', strtotime($created) + (int) $deal['closeAfter'] * 86400) : null,
				'deal_stage_changed_at'    => $at(isset($deal['stageAfter']) ? $deal['stageAfter'] : 1),
				'deal_lost_reason'         => ($status === Commerce2DealService::STATUS_LOST && isset($deal['lostReason'])) ? $deal['lostReason'] : null,
				'deal_won_at'              => null,
				'deal_lost_at'             => null,
				'deal_closed_at'           => null,
			);

			if ($status !== Commerce2DealService::STATUS_OPEN) {

				$closed = $at(isset($deal['closedAfter']) ? $deal['closedAfter'] : 5);

				// Won with an order: when the order was made.
				if (!empty($quote->converted_order_id)) {
					$db->setPreparedQuery("SELECT `created_at` FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $quote->converted_order_id));
					$orderMade = (string) $db->loadResult();
					$closed = ($orderMade !== '') ? $orderMade : $closed;
				}

				$wanted[($status === Commerce2DealService::STATUS_WON) ? 'deal_won_at' : 'deal_lost_at'] = $closed;
				$wanted['deal_closed_at'] = $closed;
			}

			$changes = array();
			foreach ($wanted as $column => $value) {
				$old = $quote->$column;
				if (($old === null) !== ($value === null) || (string) $old !== (string) $value) {
					$changes[$column] = $value;
				}
			}

			if (!$changes) {
				self::count('unchanged');
				continue;
			}

			$sets = array();
			foreach (array_keys($changes) as $column) {
				$sets[] = "`".$column."` = :".$column;
			}

			$db->setPreparedQuery("UPDATE `#__cbx_quote` SET ".implode(', ', $sets)." WHERE `id` = :id", $changes + array('id' => (int) $quote->id));
			$db->query();

			self::count('updated', 'deal of quote '.$doc['number'].' ('.$status.($stage && $status === Commerce2DealService::STATUS_OPEN ? ', '.$stage->stage_key : '').')');
		}
	}

	protected static function seedFrozenDocuments(array $data) {

		$db = KenedoPlatform::getDb();
		$dry = self::$run['dryRun'];
		$platform = KenedoPlatform::p();
		$hostCheckout = self::hostOwnsCheckout();
		$hook = $hostCheckout && method_exists($platform, 'createHostOrderForSeed');
		$documents = $data['documents'];

		if ($hostCheckout && !$hook) {
			self::line('note', '  The shop runs checkout itself and this platform cannot place its orders for the seeder (no createHostOrderForSeed()): orders are left out, quotes that became orders stay accepted.');
		}

		$number = 0;

		$work = array();
		foreach ($documents['quotes'] as $quote) {
			$work[] = array('quote', $quote);
		}
		foreach ($documents['orders'] as $order) {
			$work[] = array('order', $order);
		}

		foreach ($work as $item) {

			list($kind, $doc) = $item;
			$number++;

			$table = ($kind === 'quote') ? '#__cbx_quote' : '#__cbx_order';
			$column = ($kind === 'quote') ? 'quote_number' : 'order_number';
			$size = ($kind === 'quote' && isset($doc['order'])) ? 2 : 1;
			$what = $kind.' '.$doc['number'].' ('.$doc['status'].')'.(isset($doc['order']) ? ' and order '.$doc['order']['number'] : '');

			$db->setPreparedQuery("SELECT `id` FROM `".$table."` WHERE `".$column."` = :number LIMIT 1", array('number' => $doc['number']));

			if ((int) $db->loadResult()) {
				self::count('unchanged', '', $size);
				continue;
			}

			// An order the platform cannot place for the seeder.
			if ($kind === 'order' && $hostCheckout && !$hook) {
				self::line('note', '  left out: order '.$doc['number'].' - the shop runs checkout');
				continue;
			}

			$parties = self::resolveFrozenParties($data, $doc);
			$missing = self::missingProducts($doc);

			if ($dry) {
				self::count('created', $what, $size);
				continue;
			}

			if (!$parties || $missing) {
				self::count('skipped', $kind.' '.$doc['number'].' - '.($missing ? 'the store has no product '.implode(', ', $missing) : 'somebody it names is not there'));
				continue;
			}

			// A document freezes its item names, questions and answers in the language it is made in - in
			// the store, the language of the person raising it. The console runs in the store's default
			// language, so the seeder makes each document in its customer's language instead (a German
			// customer's quote names its items in German), and comes back afterwards.
			// The process cache and the question instances hold the texts of the language they were read in:
			// forgotten at each switch, or the next document takes the last one's names.
			$languageBefore = (string) KText::getLanguageTag();
			$languageNow = self::documentLanguage($doc, $parties);
			if ($languageNow !== $languageBefore) {
				KText::setLanguage($languageNow);
				ConfigboxCacheHelper::forgetProcessCache();
			}

			try {

				if ($kind === 'quote') {
					$made = self::makeFrozenQuote($doc, $parties, $number, $hostCheckout, $hook);
				}
				else {
					$made = self::makeFrozenOrder($documents, $doc, $parties, $number, $hostCheckout);
				}

				self::count('created', $what.$made, $size);
			}
			catch (Throwable $e) {
				$message = ($e instanceof KenedoException) ? $e->getContextualMessage() : $e->getMessage();
				self::count('skipped', $kind.' '.$doc['number'].' - '.$message);
			}
			finally {
				ConfigboxUserHelper::setUserId(0);
				if ($languageNow !== $languageBefore) {
					KText::setLanguage($languageBefore);
					ConfigboxCacheHelper::forgetProcessCache();
				}
			}
		}
	}

	/**
	 * The language a document of the demo is made in: the definition's `language`, else the language of
	 * the customer's country where the store has it (German for Austria, Germany and Switzerland, ...),
	 * else the definition's first language.
	 *
	 * @param array $doc
	 * @param array $parties resolveFrozenParties() - its `country` is the customer's
	 * @return string A language tag the store has
	 */
	protected static function documentLanguage(array $doc, array $parties) {

		$byCountry = array(
			'AT' => 'de', 'DE' => 'de', 'CH' => 'de', 'LI' => 'de', 'FR' => 'fr', 'IT' => 'it', 'ES' => 'es',
			'SE' => 'sv', 'NO' => 'nb', 'DK' => 'da', 'FI' => 'fi', 'NL' => 'nl', 'PL' => 'pl', 'CZ' => 'cs',
			'SK' => 'sk', 'HU' => 'hu', 'RO' => 'ro', 'PT' => 'pt', 'TR' => 'tr',
		);

		$wanted = !empty($doc['language']) ? (string) $doc['language'] : '';
		$country = isset($parties['country']) ? strtoupper((string) $parties['country']) : '';
		$active = KenedoLanguageHelper::getActiveLanguageTags();

		if ($wanted !== '' && in_array($wanted, $active, true)) {
			return $wanted;
		}

		$prefix = ($wanted !== '') ? strtolower(substr($wanted, 0, 2)) : (isset($byCountry[$country]) ? $byCountry[$country] : '');

		foreach ($prefix !== '' ? $active : array() as $tag) {
			if (strtolower(substr($tag, 0, 2)) === $prefix) {
				return $tag;
			}
		}

		return !empty(self::$run['languages']) ? self::primaryLanguage() : (string) KText::getLanguageTag();
	}

	/**
	 * Who raises a document of the demo and who it is for: resolveDocumentParties(), with a sales
	 * partner's document raised by its first employee (as in the partner area) where it has people, and
	 * the customer group it is priced in - the group of the author's company, else the store's default.
	 *
	 * @param array $data
	 * @param array $doc
	 * @return array|null resolveDocumentParties() + groupId, currencyId
	 */
	protected static function resolveFrozenParties(array $data, array $doc) {

		list($byKind, $byKey) = explode(':', $doc['by'], 2);

		if ($byKind === 'company' && !empty($data['companies'][$byKey]['people'][0]['email'])) {
			$company = $data['companies'][$byKey];
			$doc['by'] = 'person:'.$company['people'][0]['email'];
			// A partner's own quote ("self") is the company's, not its employee's.
			if ($doc['for'] === 'self') {
				$doc['for'] = 'company-self:'.$byKey;
			}
		}

		$forCompany = '';
		if (strpos($doc['for'], 'company-self:') === 0) {
			$forCompany = substr($doc['for'], 13);
			$doc['for'] = 'self';
		}

		$parties = self::resolveDocumentParties($data, $doc);

		if (!$parties) {
			return null;
		}

		$db = KenedoPlatform::getDb();

		if ($forCompany !== '') {
			$companyId = self::companyId($data, $forCompany);
			if ($companyId) {
				$parties['customer'] = (int) self::companyRow($companyId)->party_id;
			}
		}

		$company = ConfigboxCommerce2Company::getCompanyForParty((int) $parties['author']);

		if (!$company) {
			// The author is the company itself.
			$db->setPreparedQuery("SELECT * FROM `#__cbx_company` WHERE `party_id` = :party LIMIT 1", array('party' => (int) $parties['author']));
			$company = $db->loadObject();
		}

		$parties['groupId'] = ($company && !empty($company->customer_group_id)) ? (int) $company->customer_group_id : 0;

		// The currency: the definition's, else the customer's preferred one, else the author's, else the
		// store's base currency - decided here, so a console run does not depend on a session.
		$currencyId = !empty($doc['currency']) ? self::currencyId($doc['currency']) : 0;

		if (!$currencyId) {
			$preferred = ConfigboxDocumentCurrency::getPreferredForParty((int) $parties['customer']) ?: ConfigboxDocumentCurrency::getPreferredForParty((int) $parties['author']);
			$currencyId = $preferred ? (int) $preferred->id : (int) ConfigboxCurrencyHelper::getBaseCurrency()->id;
		}

		$parties['currencyId'] = $currencyId;

		return $parties;
	}

	/** @return string[] The SKUs a document names that the store does not have */
	protected static function missingProducts(array $doc) {

		$missing = array();

		foreach ($doc['lines'] as $line) {
			if (!self::findProductId($line['sku'])) {
				$missing[] = $line['sku'];
			}
		}

		return array_values(array_unique($missing));
	}

	/**
	 * A cart with the document's lines, configured as a visitor would: the product's preset answers,
	 * then - for `pick` above 0 - other answers by a fixed pattern, each through the configurator's rules
	 * (an answer a rule rules out is not taken). Owned by a ConfigBox account of its own in the customer
	 * group the document is priced in - the group decides the quantity discount the cart carries.
	 *
	 * @param array $doc
	 * @param int   $groupId 0 for the store's default group
	 * @return int The cart's id
	 */
	protected static function buildCart(array $doc, $groupId) {

		$db = KenedoPlatform::getDb();

		$cbUserId = (int) ConfigboxUserHelper::createNewUser();

		if ($groupId) {
			$db->setPreparedQuery("UPDATE `#__configbox_users` SET `group_id` = :group WHERE `id` = :id", array('group' => (int) $groupId, 'id' => $cbUserId));
			$db->query();
		}

		ConfigboxUserHelper::resetUserCache($cbUserId);
		ConfigboxUserHelper::setUserId($cbUserId);

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$cartModel->forgetMemoizedData();
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		$cartId = (int) $cartModel->createCart();

		foreach ($doc['lines'] as $line) {

			$productId = self::findProductId($line['sku']);
			$positionId = (int) $positionModel->createPosition($cartId, $productId, null, self::lineSelections($productId, (int) $line['pick'], isset($line['answers']) ? (array) $line['answers'] : array(), (int) $line['quantity']));
			$positionModel->editPosition($positionId, array('finished' => 1, 'quantity' => max(1, (int) $line['quantity'])));
		}

		$cartModel->forgetMemoizedData();

		return $cartId;
	}

	/**
	 * The answers of one line: the product's presets, and for `pick` above 0 the answers a fixed pattern
	 * picks (as makeLine() picks them), then the line's own `answers` (question internal name => answer
	 * SKU, or a text box's value). A text box that is the basket's quantity (drives_cart_quantity) says
	 * the line's quantity - else a line of 12 would read "Number of cabinets: 1".
	 *
	 * @param int   $productId
	 * @param int   $pick
	 * @param array $answers  question internal name => answer SKU or value
	 * @param int   $quantity The line's quantity
	 * @return array question id => answer id or value
	 */
	protected static function lineSelections($productId, $pick, array $answers = array(), $quantity = 1) {

		$selections = array();

		foreach ((array) ConfigboxAssignmentsHelper::getProductQuestionIds($productId) as $questionId) {
			$question = ConfigboxQuestion::getQuestion($questionId);
			if ($question && $question->getInitialValue() !== null) {
				$selections[(int) $questionId] = $question->getInitialValue();
			}
		}

		if ($pick > 0) {
			$product = self::loadProduct($productId);
			foreach ($product ? $product['questions'] : array() as $q => $question) {
				$selections[(int) $question['id']] = (string) $question['answers'][($pick + $q * 7) % count($question['answers'])]['id'];
			}
		}

		$db = KenedoPlatform::getDb();
		$questionIds = array_map('intval', (array) ConfigboxAssignmentsHelper::getProductQuestionIds($productId));

		if ($questionIds) {
			$db->setQuery("SELECT `id`, `internal_name`, `question_type`, `drives_cart_quantity` FROM `#__configbox_questions` WHERE `id` IN (".implode(',', $questionIds).")");
			foreach ((array) $db->loadObjectList() as $question) {

				$key = (string) $question->internal_name;

				if ($key !== '' && isset($answers[$key])) {
					if ($question->question_type === 'textbox' || $question->question_type === 'textarea') {
						$selections[(int) $question->id] = (string) $answers[$key];
						continue;
					}
					$db->setPreparedQuery("SELECT `id` FROM `#__configbox_answers` WHERE `question_id` = :question AND `sku` = :sku ORDER BY `ordering`, `id` LIMIT 1", array('question' => (int) $question->id, 'sku' => (string) $answers[$key]));
					$answerId = (int) $db->loadResult();
					if ($answerId) {
						$selections[(int) $question->id] = (string) $answerId;
					}
					continue;
				}

				if (!empty($question->drives_cart_quantity)) {
					$selections[(int) $question->id] = (string) max(1, (int) $quantity);
				}
			}
		}

		return $selections;
	}

	/**
	 * One quote of the demo, and its order. See seedFrozenDocuments().
	 *
	 * @param array $quote        The definition's entry
	 * @param array $parties      resolveFrozenParties()
	 * @param int   $sequence     Its place in the set: documents of one day are minutes apart
	 * @param bool  $hostCheckout
	 * @param bool  $hook         The platform can place a host order (createHostOrderForSeed())
	 * @return string What else is worth saying about it ('' for nothing)
	 */
	protected static function makeFrozenQuote(array $quote, array $parties, $sequence, $hostCheckout, $hook) {

		$db = KenedoPlatform::getDb();
		$validity = Commerce2QuoteService::DEFAULT_VALIDITY_DAYS;
		$pricing = isset($quote['pricing']) ? $quote['pricing'] : 'auto';
		$said = array();

		$quoteId = (int) Commerce2FreezeService::freeze((object) array(
			'cartId' => self::buildCart($quote, $parties['groupId']),
			'targetType' => 'quote',
			'authorPartyId' => (int) $parties['author'],
			'customerPartyId' => (int) $parties['customer'],
			'createdByPartyId' => $parties['createdBy'] ? (int) $parties['createdBy'] : (int) $parties['author'],
			'billingAddressId' => $parties['addressId'] ?: null,
			'shippingAddressId' => $parties['addressId'] ?: null,
			'status' => ($pricing === 'on_request') ? 'requested' : 'sent',
			'validUntil' => null,
			'pricingMode' => $pricing,
			'customerReference' => isset($quote['reference']) ? $quote['reference'] : null,
			'buyerNote' => isset($quote['note']) ? $quote['note'] : null,
			'costCenter' => isset($quote['costCenter']) ? $quote['costCenter'] : null,
			'currencyId' => $parties['currencyId'],
		));

		// The store's own prices (the approver layer) and its discount on the quote.
		if (!empty($quote['storePrice']) || !empty($quote['discountPct'])) {

			$prices = array();

			if (!empty($quote['storePrice'])) {
				$db->setQuery("SELECT `id`, `unit_price_net` FROM `#__cbx_quote_line` WHERE `quote_id` = ".$quoteId." ORDER BY `ordering`, `id`");
				foreach ((array) $db->loadObjectList() as $line) {
					$prices[(int) $line->id] = round((float) $line->unit_price_net * (float) $quote['storePrice'], 2);
				}
				$said[] = 'own prices';
			}

			ConfigboxLinePrices::setStorePrices($quoteId, $prices, 0, !empty($quote['discountPct']) ? $quote['discountPct'] : false, 'Project price');

			if (!empty($quote['discountPct'])) {
				$said[] = $quote['discountPct'].' % discount';
			}
		}

		$created = self::ago($quote['daysAgo'] * 86400 + $sequence * 420);
		$fields = array('quote_number' => $quote['number'], 'created_at' => $created, 'updated_at' => $created);

		if ($pricing === 'on_request') {
			$fields['requested_at'] = $created;
		}

		// Prices released: an automatic quote at once, a requested one when the store named them.
		$released = null;

		if ($pricing === 'on_request' && (isset($quote['releasedDaysAgo']) || in_array($quote['status'], array('sent', 'accepted', 'converted', 'expired'), true))) {
			$released = isset($quote['releasedDaysAgo']) ? self::ago($quote['releasedDaysAgo'] * 86400) : gmdate('Y-m-d H:i:s', strtotime($created.' UTC') + 86400);
			$fields['released_at'] = $released;
			$fields['updated_at'] = $released;
		}

		$clockStarts = $released ?: $created;
		$fields['valid_until'] = ($quote['status'] === 'requested' || ($pricing === 'on_request' && !$released)) ? null : gmdate('Y-m-d', strtotime($clockStarts.' UTC') + $validity * 86400);

		// The partner's own prices to its customer (the partner layer) - once the store's are out.
		if (!empty($quote['partnerMarkup'])) {

			if ($released) {
				$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `status` = 'sent', `released_at` = :at WHERE `id` = :id", array('at' => $released, 'id' => $quoteId));
				$db->query();
			}

			$db->setQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = ".$quoteId." ORDER BY `ordering`, `id`");
			$prices = array();

			foreach ((array) $db->loadObjectList() as $line) {
				$prices[(int) $line->id] = round(Commerce2QuoteService::effectiveUnitNet($line) * (1 + (float) $quote['partnerMarkup'] / 100), 2);
			}

			Commerce2CommissionService::setCustomerPrices($quoteId, (int) $parties['author'], $prices);
			$said[] = 'partner prices +'.$quote['partnerMarkup'].' %';
		}

		// Declined or sent back by the store: its message to the buyer.
		if (!empty($quote['storeMessage'])) {
			$fields['store_message'] = $quote['storeMessage'];
			$fields['declined_at'] = gmdate('Y-m-d H:i:s', strtotime($created.' UTC') + 2 * 86400);
			$fields['updated_at'] = $fields['declined_at'];
		}

		// An approval the company's limit asked for: waiting, or decided by an approver.
		if (isset($quote['approval'])) {

			$approval = $quote['approval'];
			$db->setQuery("SELECT `total_net` FROM `#__cbx_quote` WHERE `id` = ".$quoteId);
			$net = (float) $db->loadResult();

			$fields['approval_status'] = $approval['status'];
			$fields['approval_reason'] = 'company_limit';
			$fields['approval_limit_net'] = ($parties['limit'] !== null) ? $parties['limit'] : round($net / 2, 2);
			$fields['approval_requested_by_party_id'] = (int) $parties['author'];
			$fields['approval_requested_at'] = gmdate('Y-m-d H:i:s', strtotime($created.' UTC') + 600);
			$fields['approval_note'] = isset($approval['note']) ? $approval['note'] : null;
			$fields['updated_at'] = max($fields['updated_at'], $fields['approval_requested_at']);

			if ($approval['status'] !== ConfigboxCommerce2Mandate::APPROVAL_PENDING) {
				$fields['approval_decided_by_party_id'] = isset($approval['by']) ? (self::findPartyId($approval['by']) ?: null) : null;
				$fields['approval_decided_at'] = gmdate('Y-m-d H:i:s', strtotime($created.' UTC') + 86400);
				$fields['approval_decision_note'] = isset($approval['decisionNote']) ? $approval['decisionNote'] : null;
				$fields['updated_at'] = $fields['approval_decided_at'];
			}
		}

		// The order it became - converted as the store converts it, or placed by the host shop.
		$orderId = 0;
		$status = $quote['status'];

		if (isset($quote['order'])) {

			$order = $quote['order'];
			$orderCreated = self::ago($order['daysAgo'] * 86400 + $sequence * 420);

			if (!$hostCheckout) {
				self::updateColumns('#__cbx_quote', $quoteId, array('status' => 'accepted'));
				$orderId = (int) Commerce2ConvertService::convert($quoteId);
			}
			elseif ($hook) {
				self::updateColumns('#__cbx_quote', $quoteId, array('status' => 'accepted'));
				$orderId = (int) KenedoPlatform::p()->createHostOrderForSeed($quoteId, (string) $order['status'], !empty($order['paid']), $orderCreated);
				if (!$orderId) {
					$status = 'accepted';
					$said[] = 'the shop placed no order';
				}
			}
			else {
				$status = 'accepted';
				$said[] = 'no order - the shop runs checkout';
			}

			if ($orderId) {
				$db->setQuery("UPDATE `#__cbx_quote` SET `converted_order_id` = ".$orderId." WHERE `id` = ".$quoteId);
				$db->query();
				$approverId = (isset($quote['approval']['by']) && $quote['approval']['status'] === 'approved') ? self::findPartyId($quote['approval']['by']) : 0;
				self::finishOrder($orderId, $order, $orderCreated, $approverId);
				$fields['updated_at'] = max($fields['updated_at'], $orderCreated);
			}
		}

		$fields['status'] = $status;

		self::updateColumns('#__cbx_quote', $quoteId, $fields);
		self::dateLines('quote', $quoteId, $created);

		return $said ? ' - '.implode(', ', $said) : '';
	}

	/**
	 * One order of the demo that came without a quote: frozen from its cart as the checkout freezes it -
	 * or, where the host runs checkout, a quote handed to the platform's createHostOrderForSeed().
	 *
	 * @param array $documents    The definition's documents (for the number prefixes)
	 * @param array $order        The definition's entry
	 * @param array $parties      resolveFrozenParties()
	 * @param int   $sequence
	 * @param bool  $hostCheckout (the hook exists - seedFrozenDocuments() checked)
	 * @return string
	 */
	protected static function makeFrozenOrder(array $documents, array $order, array $parties, $sequence, $hostCheckout) {

		$created = self::ago($order['daysAgo'] * 86400 + $sequence * 420);

		$quoteNumber = $documents['quotePrefix'].'O'.substr($order['number'], strlen($documents['orderPrefix']));

		// A run before this one froze the quote and the host placed no order from it: tried again from that
		// quote, not from a second one.
		$quoteId = 0;
		if ($hostCheckout) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_quote` WHERE `quote_number` = :number LIMIT 1", array('number' => $quoteNumber));
			$quoteId = (int) $db->loadResult();
		}

		$spec = $quoteId ? array() : array(
			'cartId' => self::buildCart($order, $parties['groupId']),
			'authorPartyId' => (int) $parties['author'],
			'customerPartyId' => (int) $parties['customer'],
			'createdByPartyId' => $parties['createdBy'] ? (int) $parties['createdBy'] : (int) $parties['author'],
			'billingAddressId' => $parties['addressId'] ?: null,
			'shippingAddressId' => $parties['addressId'] ?: null,
			'costCenter' => isset($order['costCenter']) ? $order['costCenter'] : null,
			'currencyId' => $parties['currencyId'],
		);

		if ($hostCheckout) {

			// The host places it from a quote: one of its own, numbered after the order.
			if (!$quoteId) {
				$spec['targetType'] = 'quote';
				$spec['status'] = 'accepted';
				$quoteId = (int) Commerce2FreezeService::freeze((object) $spec);
				self::updateColumns('#__cbx_quote', $quoteId, array('quote_number' => $quoteNumber, 'created_at' => $created, 'updated_at' => $created,
					'valid_until' => gmdate('Y-m-d', strtotime($created.' UTC') + Commerce2QuoteService::DEFAULT_VALIDITY_DAYS * 86400)));
			}

			$orderId = (int) KenedoPlatform::p()->createHostOrderForSeed($quoteId, (string) $order['status'], !empty($order['paid']), $created);

			if (!$orderId) {
				throw new Exception('the shop placed no order for it.');
			}

			self::updateColumns('#__cbx_quote', $quoteId, array('status' => 'converted', 'converted_order_id' => $orderId));
			self::dateLines('quote', $quoteId, $created);
		}
		else {
			$spec['targetType'] = 'order';
			$spec['status'] = $order['status'];
			$orderId = (int) Commerce2FreezeService::freeze((object) $spec);
		}

		self::finishOrder($orderId, $order, $created, 0);

		return ', '.(!empty($order['paid']) ? 'paid' : 'not paid');
	}

	/**
	 * An order's number, state, payment and dates as the definition says.
	 *
	 * @param int    $orderId
	 * @param array  $order      The definition's order entry
	 * @param string $created    'Y-m-d H:i:s' UTC
	 * @param int    $approverId The person who approved the quote it came from, 0 for none
	 */
	protected static function finishOrder($orderId, array $order, $created, $approverId) {

		$paidOn = !empty($order['paid']) ? gmdate('Y-m-d H:i:s', strtotime($created.' UTC') + 3600) : null;

		$fields = array(
			'order_number' => $order['number'], 'status' => $order['status'], 'paid' => !empty($order['paid']) ? '1' : '0', 'paid_on' => $paidOn,
			'created_at' => $created, 'updated_at' => $paidOn ?: $created,
		);

		if ($approverId) {
			$fields['approved_by_party_id'] = (int) $approverId;
		}

		self::updateColumns('#__cbx_order', (int) $orderId, $fields);
		self::dateLines('order', (int) $orderId, $created);
	}

	/** Gives a document's lines the document's date (they were written now). */
	protected static function dateLines($docType, $docId, $created) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_".$docType."_line` SET `created_at` = :c, `updated_at` = :u WHERE `".$docType."_id` = :id",
			array('c' => $created, 'u' => $created, 'id' => (int) $docId));
		$db->query();
	}

	// ================================================================================================
	// invitations
	// ================================================================================================

	/**
	 * Invitations in every state. Rows, not ConfigboxInvitationHelper::invite(): that sends the
	 * e-mail. The token is thrown away, so none of the links can be opened.
	 */
	protected static function seedInvitations(array $data) {

		$db = KenedoPlatform::getDb();
		$validity = ConfigboxInvitationHelper::getValidityDays();

		foreach ($data['invitations'] as $invitation) {

			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_invitation` WHERE `email` = :email LIMIT 1", array('email' => $invitation['email']));

			if ((int) $db->loadResult()) {
				self::count('unchanged');
				continue;
			}

			$what = 'invitation of '.$invitation['email'].' ('.$invitation['state'].')';
			$companyId = self::companyId($data, $invitation['company']);

			if (self::$run['dryRun']) {
				self::count('created', $what);
				continue;
			}

			if (!$companyId) {
				self::count('skipped', $what.' - the company is not there');
				continue;
			}

			$state = $invitation['state'];
			$sent = self::ago($invitation['daysAgo'] * 86400 + 3600);
			$sentTime = strtotime($sent.' UTC');
			$later = gmdate('Y-m-d H:i:s', $sentTime + 5400);

			$row = new stdClass();
			$row->id = null;
			$row->email = $invitation['email'];
			$row->first_name = $invitation['first'];
			$row->last_name = $invitation['last'];
			$row->language_tag = isset(self::$run['languages'][$invitation['language']]) ? self::$run['languages'][$invitation['language']] : self::primaryLanguage();
			$row->kind = $invitation['kind'];
			$row->company_id = $companyId;
			$row->role = isset($invitation['role']) ? $invitation['role'] : null;
			$row->note = isset($invitation['note']) ? $invitation['note'] : null;
			$row->invited_by_name = 'Sample data';
			// An expired one is a sent one whose time ran out - which is how the component reads it.
			$row->status = ($state === ConfigboxInvitationHelper::STATUS_EXPIRED) ? ConfigboxInvitationHelper::STATUS_SENT : $state;
			$row->token_hash = hash('sha256', random_bytes(32));
			$row->expires_at = gmdate('Y-m-d H:i:s', $sentTime + $validity * 86400);
			$row->sent_at = $sent;
			$row->opened_at = in_array($state, array(ConfigboxInvitationHelper::STATUS_OPENED, ConfigboxInvitationHelper::STATUS_ACCEPTED), true) ? $later : null;
			$row->accepted_at = ($state === ConfigboxInvitationHelper::STATUS_ACCEPTED) ? gmdate('Y-m-d H:i:s', $sentTime + 7200) : null;
			$row->withdrawn_at = ($state === ConfigboxInvitationHelper::STATUS_WITHDRAWN) ? $later : null;
			$row->resend_count = 0;
			$row->existing_account = 0;
			$row->password_by_host = 0;
			$row->created_at = $sent;
			$row->updated_at = $sent;

			$db->insertObject('#__cbx_invitation', $row, 'id');

			self::count('created', $what);
		}
	}

	// ================================================================================================
	// activity
	// ================================================================================================

	/** @return string What marks the layer's agent activity entries as the seeder's. */
	protected static function activityKey() {
		return 'sample-data:'.self::$run['layer'];
	}

	/**
	 * Agent activity entries. Rows: the log is written by a tool call of a signed-in assistant, and
	 * there is none here. They are the layer's as a whole - all there, or written again.
	 */
	protected static function seedActivity(array $data) {

		$db = KenedoPlatform::getDb();
		$entries = $data['activity']['entries'];
		$key = self::activityKey();

		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_agent_log` WHERE `connection_key` = :k", array('k' => $key));
		$have = (int) $db->loadResult();

		if ($have === count($entries)) {
			self::count('unchanged', '', $have);
			return;
		}

		if (self::$run['dryRun']) {
			self::count('created', count($entries).' agent activity entries', count($entries));
			return;
		}

		$db->setPreparedQuery("DELETE FROM `#__configbox_agent_log` WHERE `connection_key` = :k", array('k' => $key));
		$db->query();

		$currency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;

		foreach ($entries as $index => $entry) {

			$partyId = self::findPartyId($entry['person']);

			$db->setQuery("SELECT p.`display_name`, c.`id` AS company_id, c.`company_name`
				FROM `#__cbx_party` AS p
				LEFT JOIN `#__cbx_party_relationship` AS r ON r.`from_party_id` = p.`id` AND r.`relation` = 'works_at'
				LEFT JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id`
				WHERE p.`id` = ".$partyId." LIMIT 1");
			$person = $db->loadObject();

			$row = new stdClass();
			$row->id = null;
			$row->occurred = self::ago($entry['hoursAgo'] * 3600 + $index * 37);
			$row->party_id = $partyId ?: null;
			$row->user_name = $person ? $person->display_name : $entry['person'];
			$row->company_id = ($person && $person->company_id) ? (int) $person->company_id : null;
			$row->company_name = ($person && $person->company_name) ? $person->company_name : null;
			$row->connection_key = $key;
			$row->connection_name = $data['activity']['connection'];
			$row->surface = ConfigboxAgentLogHelper::SURFACE_STOREFRONT;
			$row->tool = $entry['tool'];
			$row->kind = $entry['kind'];
			$row->level = (int) $entry['level'];
			$row->outcome = $entry['outcome'];
			$row->summary = $entry['summary'];
			$row->reason = isset($entry['reason']) ? $entry['reason'] : null;
			$row->duration_ms = 180 + ($index * 53) % 900;
			$row->request_id = 'sample-data-'.self::$run['layer'].'-'.($index + 1);

			if (isset($entry['subject'])) {

				list($type, $number) = explode(':', $entry['subject'], 2);

				$db->setPreparedQuery("SELECT `id`, `total_net` FROM `#__cbx_".$type."` WHERE `".$type."_number` = :number LIMIT 1", array('number' => $number));
				$doc = $db->loadObject();

				$row->subject_type = $type;
				$row->subject_label = $number;

				if ($doc) {
					$row->subject_id = (int) $doc->id;
					$row->amount = $doc->total_net;
					$row->currency = $currency;
				}
			}
			elseif (isset($entry['subjectLabel'])) {
				$row->subject_type = 'product';
				$row->subject_label = $entry['subjectLabel'];
			}

			$db->insertObject('#__configbox_agent_log', $row, 'id');
		}

		self::count($have ? 'updated' : 'created', count($entries).' agent activity entries', count($entries));
	}

	// ================================================================================================
	// accounts
	// ================================================================================================

	/**
	 * @param string $email
	 * @return int The host's user with that e-mail address, 0 when it has none
	 */
	public static function findPlatformUserId($email) {

		$platform = KenedoPlatform::p();

		if (method_exists($platform, 'sampleDataFindPlatformUserId')) {
			return (int) $platform->sampleDataFindPlatformUserId($email);
		}

		return (int) $platform->getUserIdByUsername($email);
	}

	/**
	 * The shop account of somebody the host knows: e-mail address, host user, ConfigBox user. A host
	 * user who never signed in to the shop has no ConfigBox user yet (it is made at the first
	 * sign-in) - one is made and linked here, which is why this cannot be a lookup by billing
	 * e-mail.
	 *
	 * @param string $email
	 * @return int The ConfigBox user id, 0 when the host has nobody with that address
	 */
	protected static function findShopAccount($email) {

		$platformUserId = self::findPlatformUserId($email);

		if (!$platformUserId) {
			return 0;
		}

		$cbUserId = (int) ConfigboxUserHelper::getUserIdByPlatformUserId($platformUserId);

		if ($cbUserId || self::$run['dryRun']) {
			return $cbUserId ?: -1;
		}

		$cbUserId = (int) ConfigboxUserHelper::createNewUser();

		if (!$cbUserId) {
			return 0;
		}

		$platform = KenedoPlatform::p();
		$name = ConfigboxCommerce2Partner::splitName((string) $platform->getUserFullName($platformUserId));

		ConfigboxUserHelper::linkUserToPlatformUser($cbUserId, $platformUserId, isset($name[0]) ? (string) $name[0] : '', isset($name[1]) ? (string) $name[1] : '',
			$email, (string) $platform->getUserPasswordEncoded($platformUserId));
		ConfigboxUserHelper::resetUserCache($cbUserId);

		return $cbUserId;
	}

	/**
	 * Ties the shared accounts (docs/testing/accounts.md) to their companies: an employee of a sales
	 * partner, the administrator of a company that buys for itself, an applicant whose request waits,
	 * a back-office user who is a regional sales manager. Runs last: a manager who signs in takes
	 * over the companies named for them from the contact record the companies section put there.
	 */
	protected static function seedAccounts(array $data) {

		$db = KenedoPlatform::getDb();
		$dry = self::$run['dryRun'];

		// One line per account, changed or not: what it is tied to is what one runs this to learn.
		$tell = function($what, $email, $text) {
			self::count($what);
			self::line($what === 'skipped' ? 'warning' : 'line', '  '.str_pad($email, 46).' '.$text.($what === 'updated' ? (self::$run['dryRun'] ? ' - would be put right' : ' - put right') : ''));
		};

		foreach ($data['accounts'] as $account) {

			$email = $account['email'];

			// The companies it hangs off - made here on a site that has not seeded the companies section.
			foreach (array_merge(isset($account['company']) ? array($account['company']) : array(), isset($account['manages']) ? $account['manages'] : array()) as $companyKey) {
				self::ensureCompany($data, $companyKey);
			}

			// A back-office user: no shop account, a manager's record linked to the host user.
			if (isset($account['manages'])) {

				$platformUserId = self::findPlatformUserId($email);

				if (!$platformUserId) {
					$tell('skipped', $email, 'skipped - the host has no user with that address');
					continue;
				}

				$managerId = self::ensureManager($email, $account['manager']['first'], $account['manager']['last'], null, $account['manager']['notes'], $platformUserId, true);
				$changed = false;
				$names = array();

				foreach ($account['manages'] as $companyKey) {

					$companyId = self::companyId($data, $companyKey);
					$names[] = '"'.$data['companies'][$companyKey]['name'].'"';

					if (!$companyId || !$managerId) {
						$changed = true;
						continue;
					}

					if ((int) self::companyRow($companyId)->regional_sales_manager_id !== $managerId) {
						if (!$dry) {
							ConfigboxCommerce2Partner::setManager($companyId, $managerId);
						}
						$changed = true;
					}
				}

				$tell(($changed || self::$run['managerChanged']) ? 'updated' : 'unchanged', $email, 'regional sales manager, looks after '.implode(', ', $names));
				continue;
			}

			// Somebody who acts for the store on the website: a website group, and who is told.
			if (isset($account['group'])) {
				$platformUserId = self::findPlatformUserId($email);
				if (!$platformUserId) {
					$tell('skipped', $email, 'skipped - the host has no user with that address');
					continue;
				}
				$result = self::seedStaffAccount($platformUserId, $account);
				$tell($result['what'], $email, $result['text']);
				continue;
			}

			$cbUserId = self::findShopAccount($email);

			if (!$cbUserId) {
				$tell('skipped', $email, 'skipped - the host has no user with that address');
				continue;
			}

			if ($cbUserId < 0) {
				$tell('updated', $email, 'gets a shop account');
				continue;
			}

			$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, !$dry);
			$changed = false;

			if (isset($account['company'])) {

				$companyId = self::companyId($data, $account['company']);
				$companyName = $data['companies'][$account['company']]['name'];
				$what = (isset($account['role']) ? $account['role'] : 'employee').' of "'.$companyName.'"';

				if (!$companyId) {
					$tell($dry ? 'updated' : 'skipped', $email, $dry ? $what : 'skipped - the company "'.$companyName.'" is not there');
					continue;
				}

				$company = self::companyRow($companyId);
				$relation = null;
				$approved = false;

				if ($partyId) {
					$db->setQuery("SELECT * FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = ".$partyId." AND `to_party_id` = ".(int) $company->party_id);
					$relation = $db->loadObject();

					$db->setQuery("SELECT `status` FROM `#__cbx_company_user` WHERE `party_id` = ".$partyId." AND `company_id` = ".$companyId);
					$approved = ((string) $db->loadResult() === 'approved');
				}

				if (!$relation || !$approved) {

					if (!$dry) {

						ConfigboxCommerce2Partner::addPersonByCbUser($companyId, $cbUserId);
						$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId);

						$db->setQuery("SELECT * FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = ".$partyId." AND `to_party_id` = ".(int) $company->party_id);
						$relation = $db->loadObject();
					}

					$changed = true;
				}

				if (isset($account['role']) && $relation && (string) $relation->role !== (string) $account['role']) {
					if (!$dry) {
						self::updateColumns('#__cbx_party_relationship', (int) $relation->id, array('role' => $account['role'], 'updated_at' => self::$run['now']));
					}
					$changed = true;
				}

				// A sales partner's employee or supervisor (ConfigboxCommerce2PartnerTeam); a suspension a
				// test left behind is lifted.
				if (isset($account['partnerRole']) && $relation) {
					$partnerRole = ($account['partnerRole'] === ConfigboxCommerce2PartnerTeam::ROLE_SUPERVISOR) ? ConfigboxCommerce2PartnerTeam::ROLE_SUPERVISOR : null;
					$what = $account['partnerRole'].' of "'.$companyName.'"';
					if ((string) $relation->partner_role !== (string) $partnerRole || !empty($relation->suspended_at)) {
						if (!$dry) {
							$db->setPreparedQuery("UPDATE `#__cbx_party_relationship` SET `partner_role` = :role, `suspended_at` = NULL, `suspended_by_party_id` = NULL, `updated_at` = :now WHERE `id` = :id",
								array('role' => $partnerRole, 'now' => self::$run['now'], 'id' => (int) $relation->id));
							$db->query();
						}
						$changed = true;
					}
				}

				// Documents of their own: the company's newest documents that name no person as their maker
				// become theirs, up to the number asked for - so the account shows what an employee who
				// sees only their own documents sees.
				if (isset($account['ownDocuments']) && $partyId && $relation) {
					foreach (array('quotes' => '#__cbx_quote', 'orders' => '#__cbx_order') as $kind => $table) {
						$want = isset($account['ownDocuments'][$kind]) ? (int) $account['ownDocuments'][$kind] : 0;
						$db->setPreparedQuery("SELECT COUNT(*) FROM `".$table."` WHERE `author_party_id` = :person", array('person' => $partyId));
						$missing = $want - (int) $db->loadResult();
						if ($missing > 0) {
							if (!$dry) {
								$db->setPreparedQuery("SELECT `id` FROM `".$table."` WHERE `author_party_id` = :company AND `sales_partner_id` = :partner ORDER BY `created_at` DESC, `id` DESC LIMIT ".$missing,
									array('company' => (int) $company->party_id, 'partner' => $companyId));
								$ids = array_map('intval', (array) $db->loadResultList());
								if ($ids) {
									$db->setPreparedQuery("UPDATE `".$table."` SET `author_party_id` = :person, `created_by_party_id` = :person2 WHERE `id` IN (:ids)",
										array('person' => $partyId, 'person2' => $partyId, 'ids' => $ids));
									$db->query();
								}
							}
							$changed = true;
						}
					}
				}

				$tell($changed ? 'updated' : 'unchanged', $email, $what);
				continue;
			}

			if (isset($account['request'])) {

				$waiting = false;
				$what = 'waits for a sales partner account ("'.$account['request']['company'].'")';

				if ($partyId) {
					$db->setQuery("SELECT COUNT(*) FROM `#__cbx_company_user` WHERE `party_id` = ".$partyId." AND `status` = 'pending' AND `company_id` IS NULL");
					$waiting = ((int) $db->loadResult() === 1);

					$db->setQuery("SELECT COUNT(*) FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = ".$partyId);
					$waiting = $waiting && ((int) $db->loadResult() === 0);
				}

				if (!$waiting && !$dry) {
					$db->setQuery("DELETE FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = ".$partyId);
					$db->query();
					self::insertRequest($partyId, $account['request']['company'], $account['request']['info']);
				}

				$tell($waiting ? 'unchanged' : 'updated', $email, $what);
				continue;
			}

			$tell('unchanged', $email, 'shop customer, no company');
		}

		if (!$dry) {
			ConfigboxCommerce2Company::flushCache();
			ConfigboxCommerce2Partner::flushCache();
			ConfigboxCommerce2Mandate::flushCache();
		}
	}

	/**
	 * A website account that acts for the store: into the website group of its role (Joomla group,
	 * WordPress role cbx_store_approver / cbx_quote_pricer), and - as the account says - the store's
	 * default approvals recipient or the one who prices requested quotes. Never takes anything away
	 * but the settings' own value: the default row's people and the chosen pricers become this account.
	 *
	 * @param int|string $platformUserId
	 * @param array      $account A row of 'accounts'
	 * @return array what (updated | unchanged | skipped), text
	 */
	protected static function seedStaffAccount($platformUserId, array $account) {

		$dry = self::$run['dryRun'];
		$roles = is_array($account['group']) ? $account['group'] : array($account['group']);
		$changed = false;
		$said = array();

		foreach ($roles as $role) {
			$result = self::seedStaffGroup($platformUserId, (string) $role, $said);
			if ($result === null) {
				continue;
			}
			if ($result['what'] === 'skipped') {
				return $result;
			}
			$changed = $changed || ($result['what'] === 'updated');
		}

		if (!empty($account['approvalsDefault'])) {
			$said[] = 'a default approvals recipient';
			$config = ConfigboxApprovalRecipients::getConfig();
			$row = isset($config[ConfigboxApprovalRecipients::DEFAULT_ROW]) ? $config[ConfigboxApprovalRecipients::DEFAULT_ROW] : array('users' => array());
			if (!in_array((string) $platformUserId, array_map('strval', $row['users']), true)) {
				if (!$dry) {
					$row['users'][] = is_numeric($platformUserId) ? (int) $platformUserId : $platformUserId;
					ConfigboxApprovalRecipients::setRow(ConfigboxApprovalRecipients::DEFAULT_ROW, $row);
				}
				$changed = true;
			}
		}

		if (!empty($account['quotePricer'])) {
			$said[] = 'prices requested quotes';
			$ids = ConfigboxQuotePricing::getAccountIds();
			if (ConfigboxQuotePricing::getMode() !== ConfigboxQuotePricing::MODE_ACCOUNTS || !in_array((int) $platformUserId, $ids, true)) {
				if (!$dry) {
					ConfigboxCommerce2Settings::set(ConfigboxQuotePricing::SETTING_MODE, ConfigboxQuotePricing::MODE_ACCOUNTS);
					$ids[] = (int) $platformUserId;
					ConfigboxQuotePricing::setAccountIds(array_values(array_unique($ids)));
					ConfigboxCommerce2Settings::flushCache();
				}
				$changed = true;
			}
		}

		return array('what' => $changed ? 'updated' : 'unchanged', 'text' => implode(', ', $said));
	}

	/**
	 * Puts a staff account into the website group of one ConfigBox role.
	 *
	 * @param int|string $platformUserId
	 * @param string     $role A role of ConfigboxSetupGroups::ROLES
	 * @param string[]   $said What the report says about the account; extended here
	 * @return array|null what (updated | unchanged | skipped), text - null on a platform without groups
	 */
	protected static function seedStaffGroup($platformUserId, $role, array &$said) {

		$dry = self::$run['dryRun'];
		$platform = KenedoPlatform::p();
		$changed = false;

		// A platform without website groups (Magento): its permissions are its own ACL; the settings
		// below still apply.
		$hasGroups = ConfigboxSetupGroups::isAvailable();
		$groupId = $hasGroups ? ConfigboxSetupGroups::getGroupId($role) : 0;

		if ($hasGroups && !$groupId && !$dry) {
			ConfigboxSetupGroups::ensureAll();
			ConfigboxSetupGroups::flushCache();
			$groupId = ConfigboxSetupGroups::getGroupId($role);
		}

		$title = $groupId ? (string) $platform->getPlatformGroupTitle($groupId) : '';
		$said[] = 'website group "'.($title !== '' ? $title : ConfigboxSetupGroups::getTitle($role)).'"';

		if (!$hasGroups) {
			$said[count($said) - 1] = 'no website groups on this platform';
		}
		elseif (!$groupId) {
			if (!$dry) {
				return array('what' => 'skipped', 'text' => 'skipped - this platform has no website group for "'.ConfigboxSetupGroups::getTitle($role).'"');
			}
			$changed = true;
		}
		elseif (!$platform->isUserInPlatformGroup($platformUserId, $groupId)) {
			if (!$dry && !$platform->addUserToPlatformGroup($platformUserId, $groupId)) {
				return array('what' => 'skipped', 'text' => 'skipped - could not be put into the website group "'.$title.'"');
			}
			$changed = true;
		}

		return array('what' => $changed ? 'updated' : 'unchanged', 'text' => implode(', ', $said));
	}

	// ================================================================================================
	// The inventory
	// ================================================================================================

	/**
	 * What of the definition is on the site right now, counted per kind - for the report option and
	 * for a look at a site without seeding it.
	 *
	 * @param string[] $layers
	 * @return array layer => kind => number (or a breakdown: state => number)
	 */
	public static function getInventory(array $layers = array()) {

		$db = KenedoPlatform::getDb();
		$definition = self::getDefinition();
		$layers = $layers ? $layers : array_keys(self::getLayers());
		$inventory = array();

		$in = function(array $values) use ($db) {
			$quoted = array();
			foreach ($values as $value) {
				$quoted[] = "'".$db->getEscaped((string) $value)."'";
			}
			return $quoted ? implode(', ', $quoted) : "''";
		};

		$one = function($sql) use ($db) {
			$db->setQuery($sql);
			return (int) $db->loadResult();
		};

		$grouped = function($sql) use ($db) {
			$db->setQuery($sql);
			$out = array();
			foreach ((array) $db->loadObjectList() as $row) {
				$out[(string) $row->k] = (int) $row->n;
			}
			ksort($out);
			return $out;
		};

		foreach ($layers as $layer) {

			$data = $definition[$layer];
			$domain = "'%@".$db->getEscaped($data['domain'])."'";
			$names = $in(array_column($data['companies'], 'name'));
			$quotePrefix = !empty($data['documents']) ? $db->getEscaped($data['documents']['quotePrefix']) : '-';
			$orderPrefix = !empty($data['documents']) ? $db->getEscaped($data['documents']['orderPrefix']) : '-';
			$historyPrefix = !empty($data['history']) ? $db->getEscaped($data['history']['numberPrefix']) : '';
			$buyers = !empty($data['history']) ? "'".$db->getEscaped(str_replace('%d', '%', $data['history']['buyerEmail']))."'" : "''";

			$counts = array(
				'customer groups'  => $one("SELECT COUNT(*) FROM `#__configbox_groups` WHERE `title` IN (".$in(array_column($data['groups'], 'title')).")"),
				'products'         => $one("SELECT COUNT(DISTINCT `sku`) FROM `#__configbox_products` WHERE `sku` IN (".$in(array_column($data['products'], 'sku')).")"),
				'product lists'    => 0,
				'products with a materials list' => $one("SELECT COUNT(DISTINCT p.`sku`) FROM `#__configbox_products` AS p JOIN `#__configbox_bom_items` AS b ON b.`product_id` = p.`id` WHERE p.`sku` IN (".$in(array_column($data['products'], 'sku')).")"),
				'regional sales managers' => $one("SELECT COUNT(*) FROM `#__cbx_regional_sales_manager` WHERE `email` IN (".$in(array_merge(array_column($data['managers'], 'email'), array_column(array_filter($data['accounts'], function($a) { return isset($a['manages']); }), 'email'))).")"),
				'sales partners'   => $grouped("SELECT CONCAT(`status`, IF(`may_place_orders` = 1, '', ', may not order')) AS k, COUNT(*) AS n FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND `company_name` IN (".$names.") GROUP BY k"),
				'territories'      => $one("SELECT COUNT(*) FROM `#__cbx_sales_partner_territory` AS t JOIN `#__cbx_company` AS c ON c.`id` = t.`sales_partner_id` WHERE c.`company_name` IN (".$names.")"),
				'companies that buy for themselves' => $one("SELECT COUNT(*) FROM `#__cbx_company` WHERE `company_type` = 'direct_customer' AND `company_name` IN (".$names.")"),
				'employees'        => $grouped("SELECT IFNULL(r.`role`, 'sales partner employee') AS k, COUNT(*) AS n FROM `#__cbx_party_relationship` AS r JOIN `#__cbx_party` AS p ON p.`id` = r.`from_party_id` WHERE r.`relation` = 'works_at' AND p.`email` LIKE ".$domain." GROUP BY k"),
				'partner customers' => $one("SELECT COUNT(*) FROM `#__cbx_party` WHERE `kind` = 'organization' AND `owner_agent_party_id` IS NOT NULL AND `email` LIKE ".$domain." AND `email` NOT LIKE ".$buyers),
				'single customers' => $one("SELECT COUNT(*) FROM `#__cbx_party` WHERE `email` IN (".$in(array_column($data['persons'], 'email')).")"),
				'addresses'        => $one("SELECT COUNT(*) FROM `#__cbx_address` AS a JOIN `#__cbx_party` AS p ON p.`id` = a.`party_id` WHERE p.`email` LIKE ".$domain." OR p.`id` IN (SELECT `party_id` FROM `#__cbx_company` WHERE `company_name` IN (".$names."))"),
				'account requests waiting' => $one("SELECT COUNT(*) FROM `#__cbx_company_user` AS e JOIN `#__cbx_party` AS p ON p.`id` = e.`party_id` WHERE e.`status` = 'pending' AND p.`email` LIKE ".$domain),
				'quotes'           => $grouped("SELECT CONCAT(`status`, IF(`approval_status` IS NULL, '', CONCAT(', approval ', `approval_status`))) AS k, COUNT(*) AS n FROM `#__cbx_quote` WHERE `quote_number` LIKE '".$quotePrefix."%' GROUP BY k"),
				'orders'           => $grouped("SELECT CONCAT(`status`, IF(`paid` = '1', ', paid', ', not paid')) AS k, COUNT(*) AS n FROM `#__cbx_order` WHERE `order_number` LIKE '".$orderPrefix."%' GROUP BY k"),
				'people with an account' => $one("SELECT COUNT(*) FROM `#__cbx_party` WHERE `kind` = 'person' AND `email` LIKE ".$domain." AND `platform_user_id` IS NOT NULL AND `platform_user_id` != ''"),
				'documents by currency' => $grouped("SELECT `currency` AS k, COUNT(*) AS n FROM (SELECT `currency` FROM `#__cbx_quote` WHERE `quote_number` LIKE '".$quotePrefix."%'
					UNION ALL SELECT `currency` FROM `#__cbx_order` WHERE `order_number` LIKE '".$orderPrefix."%') AS d GROUP BY k"),
				'invitations'      => $grouped("SELECT IF(`status` IN ('sent', 'opened') AND `expires_at` < UTC_TIMESTAMP(), 'expired', `status`) AS k, COUNT(*) AS n FROM `#__cbx_invitation` WHERE `email` LIKE ".$domain." GROUP BY k"),
				'agent activity entries' => $one("SELECT COUNT(*) FROM `#__configbox_agent_log` WHERE `connection_key` = 'sample-data:".$db->getEscaped($layer)."'"),
			);

			foreach ($data['lists'] as $list) {
				$counts['product lists'] += $one("SELECT COUNT(*) FROM `#__configbox_strings` WHERE `type` = ".self::STR_LIST_TITLE." AND `text` = '".$db->getEscaped(reset($list['title']))."'") ? 1 : 0;
			}

			if (!empty($data['history'])) {
				$counts['generated history'] = array(
					'orders' => $one("SELECT COUNT(*) FROM `#__cbx_order` WHERE `import_batch_id` = '".$db->getEscaped($data['history']['batch'])."'"),
					'quotes' => $one("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `quote_number` LIKE '".$historyPrefix."%'"),
					'buyers' => $one("SELECT COUNT(*) FROM `#__cbx_party` WHERE `email` LIKE ".$buyers),
				);
			}

			$inventory[$layer] = $counts;
		}

		return $inventory;
	}

}
