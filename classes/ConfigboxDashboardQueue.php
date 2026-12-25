<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxDashboardQueue - the dashboard's "Waiting for you": the work of every kind (ConfigboxDashboardQueueKind) that
 * the signed-in user may decide or fix, sorted by urgency (today, this week, when you have time).
 *
 * Kinds come from two folders, once per request:
 *
 *   classes/dashboard_queue_kinds/<key>.php                   ConfigboxDashboardQueueKind<Key>   the component
 *   <getDirCustomization()>/dashboard_queue_kinds/<key>.php   CustomDashboardQueueKind<Key>      a store
 *
 * The file name is the key (lowercase letters, digits, underscores, starting with a letter; `stock_alerts` ->
 * CustomDashboardQueueKindStockAlerts). A store's file with a key the component ships is skipped with a log line - to
 * change a shipped kind, extend its class under a key of your own and remove the original with the event.
 *
 * Events:
 *   onConfigboxDashboardQueueKinds (&$kinds)   key => kind, after both folders were read: remove, reorder or add kinds
 *   onConfigboxDashboardQueueItems (&$items)   the items for the signed-in user, before they are sorted into groups
 *
 * A kind that throws is logged and left out - one broken kind never takes the dashboard down.
 *
 * @see ConfigboxDashboardQueueKind
 * @see docs/customization/com_configbox_dashboard.md
 */
class ConfigboxDashboardQueue {

	/** @var ConfigboxDashboardQueueKind[]|null */
	protected static $kinds = null;

	/** @var object[]|null */
	protected static $items = null;

	/**
	 * @return ConfigboxDashboardQueueKind[] key => kind, in their order
	 */
	public static function getKinds() {

		if (self::$kinds !== null) {
			return self::$kinds;
		}

		$kinds = array();

		$dirs = array(
			'ConfigboxDashboardQueueKind' => KenedoPlatform::p()->getComponentDir('com_configbox').'/classes/dashboard_queue_kinds',
			'CustomDashboardQueueKind'    => KenedoPlatform::p()->getDirCustomization().'/dashboard_queue_kinds',
		);

		foreach ($dirs as $classPrefix => $dir) {

			if (!is_dir($dir)) {
				continue;
			}

			foreach (glob($dir.'/*.php') ?: array() as $file) {

				$key = basename($file, '.php');

				if (!preg_match('/^[a-z][a-z0-9_]*$/', $key)) {
					KLog::log('Dashboard queue kind file '.$file.' is skipped: its name is not a valid key.', 'warning');
					continue;
				}

				if (isset($kinds[$key])) {
					KLog::log('Dashboard queue kind file '.$file.' is skipped: the component ships a kind with that key.', 'warning');
					continue;
				}

				$className = $classPrefix.str_replace('_', '', ucwords($key, '_'));

				if (!class_exists($className, false)) {
					require_once($file);
				}

				if (!class_exists($className, false) || !is_subclass_of($className, 'ConfigboxDashboardQueueKind')) {
					KLog::log('Dashboard queue kind file '.$file.' does not define '.$className.' extending ConfigboxDashboardQueueKind.', 'warning');
					continue;
				}

				$kind = new $className();
				$kind->key = $key;
				$kinds[$key] = $kind;
			}
		}

		KenedoObserver::triggerEvent('onConfigboxDashboardQueueKinds', array(&$kinds));

		$kinds = array_filter($kinds, function($kind) { return ($kind instanceof ConfigboxDashboardQueueKind); });
		uasort($kinds, function($a, $b) { return $a->getOrdering() <=> $b->getOrdering(); });

		self::$kinds = $kinds;

		return self::$kinds;
	}

	/**
	 * Every item for the signed-in user, in kind order.
	 *
	 * @return object[]
	 */
	public static function getItems() {

		if (self::$items !== null) {
			return self::$items;
		}

		$items = array();

		foreach (self::getKinds() as $key => $kind) {
			try {
				foreach ((array) $kind->getItems() as $item) {
					if (is_object($item) && !empty($item->title)) {
						$items[] = $item;
					}
				}
			}
			catch (Throwable $e) {
				KLog::log('Dashboard queue kind '.$key.' failed and is left out: '.$e->getMessage(), 'error');
			}
		}

		KenedoObserver::triggerEvent('onConfigboxDashboardQueueItems', array(&$items));

		self::$items = array_values($items);

		return self::$items;
	}

	/**
	 * The items by urgency.
	 *
	 * @return array[] urgency => array(title, items), in the order today, week, later; empty groups are left out
	 */
	public static function getGroups() {

		$titles = array(
			ConfigboxDashboardQueueKind::URGENCY_TODAY => KText::_('DASHBOARD_QUEUE_TODAY', 'Today'),
			ConfigboxDashboardQueueKind::URGENCY_WEEK  => KText::_('DASHBOARD_QUEUE_WEEK', 'This week'),
			ConfigboxDashboardQueueKind::URGENCY_LATER => KText::_('DASHBOARD_QUEUE_LATER', 'When you have time'),
		);

		$groups = array();

		foreach ($titles as $urgency => $title) {
			$groups[$urgency] = array('title' => $title, 'items' => array());
		}

		foreach (self::getItems() as $item) {
			$urgency = isset($groups[$item->urgency]) ? $item->urgency : ConfigboxDashboardQueueKind::URGENCY_WEEK;
			$groups[$urgency]['items'][] = $item;
		}

		return array_filter($groups, function($group) { return count($group['items']) > 0; });
	}

	/**
	 * The filter tabs with their counts: All and every tab an item belongs to.
	 *
	 * @return array[] key => array(label, count)
	 */
	public static function getTabs() {

		$labels = array(
			ConfigboxDashboardQueueKind::TAB_SALES    => KText::_('DASHBOARD_QUEUE_TAB_SALES', 'Sales'),
			ConfigboxDashboardQueueKind::TAB_ACCOUNTS => KText::_('DASHBOARD_QUEUE_TAB_ACCOUNTS', 'Accounts'),
			ConfigboxDashboardQueueKind::TAB_STORE    => KText::_('DASHBOARD_QUEUE_TAB_STORE', 'Store'),
		);

		$tabs = array('all' => array('label' => KText::_('DASHBOARD_QUEUE_TAB_ALL', 'All'), 'count' => 0));

		foreach (self::getItems() as $item) {
			$tabs['all']['count']++;
			$tab = (string) $item->tab;
			if (!isset($tabs[$tab])) {
				// A store's own tab is named by its text DASHBOARD_QUEUE_TAB_<TAB> (overrides.ini), else by its key
				$label = isset($labels[$tab]) ? $labels[$tab] : KText::_('DASHBOARD_QUEUE_TAB_'.strtoupper($tab), ucfirst(str_replace('_', ' ', $tab)));
				$tabs[$tab] = array('label' => $label, 'count' => 0);
			}
			$tabs[$tab]['count']++;
		}

		return $tabs;
	}

	/**
	 * @param string $urgency '' for every urgency
	 * @return int How many rows wait
	 */
	public static function countItems($urgency = '') {
		return count(array_filter(self::getItems(), function($item) use ($urgency) {
			return $urgency === '' || $item->urgency === $urgency;
		}));
	}

	/**
	 * Forgets what was read (tests, and after a change in the same request).
	 */
	public static function forget() {
		self::$kinds = null;
		self::$items = null;
	}

}
