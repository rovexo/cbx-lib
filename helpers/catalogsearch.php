<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One way in to "search the catalog", whatever engine answers.
 *
 * Callers - the chat advisor's find_products, the storefront MCP's cbx_shop_search_products - ask
 * search() and get ranked product ids. Engines plug in as ConfigboxCatalogSearchProvider:
 *
 * - the HOST's search, when the host integration registers one (Joomla: plg_finder_configbox, answering
 *   the host event onConfigboxCollectCatalogSearchProviders; WordPress and Magento: whatever their
 *   integration grows, registering the same way);
 * - a store's own, returned from the observer event onConfigboxGetCatalogSearchProviders();
 * - the built-in scorer (ConfigboxCatalogSearchBuiltinProvider), always last.
 *
 * The first provider with hits answers. One that cannot search (NULL) or finds nothing hands over to
 * the next, so the built-in scorer catches what an exact-word index misses ("bench" in "workbench").
 *
 * NOT a visibility check. Hits come from an index built for everybody; every caller keeps only the ids
 * in its own visible set (the advisor's catalog index, the published products the MCP may project) and
 * applies its own price rules to what it shows.
 */
class ConfigboxCatalogSearchHelper {

	/**
	 * @var ConfigboxCatalogSearchProvider[] Registered by the host integration or a store, name => provider
	 */
	protected static $providers = array();

	/**
	 * @var bool Whether the host integration was asked for its providers in this request
	 */
	protected static $hostAsked = false;

	/**
	 * @param ConfigboxCatalogSearchProvider $provider Replaces a provider registered under the same name
	 * @return void
	 */
	public static function registerProvider(ConfigboxCatalogSearchProvider $provider) {
		self::$providers[$provider->getName()] = $provider;
	}

	/**
	 * Searches the catalog.
	 *
	 * @param string $query
	 * @param string $languageTag Empty for the current language
	 * @param int $limit At most this many hits. Over-fetch when you filter the hits afterwards.
	 * @return array array('searchedBy' => provider name, 'hits' => list of array('productId', 'score'))
	 */
	public static function search($query, $languageTag = '', $limit = 50) {

		$query = trim((string) $query);
		$languageTag = $languageTag ?: KText::getLanguageTag();
		$limit = max(1, (int) $limit);

		$searchedBy = '';

		foreach (self::getProviders() as $provider) {

			try {

				if (!$provider->isAvailable()) {
					continue;
				}

				$hits = $provider->search($query, $languageTag, $limit);

			}
			catch (Throwable $e) {
				KLog::log('Catalog search: provider "'.$provider->getName().'" failed, the next one answers: '.$e->getMessage(), 'error');
				continue;
			}

			if ($hits === null) {
				continue;
			}

			$searchedBy = $provider->getName();

			$hits = self::normalizeHits($hits, $limit);

			if (count($hits)) {
				return array('searchedBy' => $searchedBy, 'hits' => $hits);
			}

		}

		return array('searchedBy' => $searchedBy, 'hits' => array());

	}

	/**
	 * The providers in the order they are asked: host and store providers, then the built-in scorer.
	 *
	 * @return ConfigboxCatalogSearchProvider[]
	 */
	public static function getProviders() {

		self::askHost();

		$providers = self::$providers;

		try {
			$returns = KenedoObserver::triggerEvent('onConfigboxGetCatalogSearchProviders', array());
		}
		catch (Throwable $e) {
			KLog::log('Catalog search: an observer threw in onConfigboxGetCatalogSearchProviders: '.$e->getMessage(), 'error');
			$returns = array();
		}

		foreach ((array) $returns as $className => $returned) {

			$returned = is_array($returned) ? $returned : array($returned);

			foreach ($returned as $provider) {
				if ($provider instanceof ConfigboxCatalogSearchProvider) {
					$providers[$provider->getName()] = $provider;
				}
				elseif ($provider !== null) {
					KLog::log('Catalog search: '.$className.' returned something that is not a ConfigboxCatalogSearchProvider from onConfigboxGetCatalogSearchProviders; ignored.', 'warning');
				}
			}

		}

		// The built-in scorer always exists and always comes last - registering another provider named
		// "builtin" does not move it.
		unset($providers['builtin']);
		$providers['builtin'] = new ConfigboxCatalogSearchBuiltinProvider();

		return array_values($providers);

	}

	/**
	 * Lets the host's integration register its search, once per request.
	 *
	 * Joomla: plg_finder_configbox answers. importPlugin() loads only enabled plugins, so a disabled
	 * Smart Search adapter simply registers nothing.
	 *
	 * @return void
	 */
	protected static function askHost() {

		if (self::$hostAsked) {
			return;
		}

		self::$hostAsked = true;

		try {

			if (KenedoPlatform::getName() == 'joomla') {
				\Joomla\CMS\Plugin\PluginHelper::importPlugin('finder', 'configbox');
				$event = new \Joomla\Event\Event('onConfigboxCollectCatalogSearchProviders', array());
				\Joomla\CMS\Factory::getApplication()->getDispatcher()->dispatch('onConfigboxCollectCatalogSearchProviders', $event);
			}

		}
		catch (Throwable $e) {
			KLog::log('Catalog search: asking the host for its search failed, the built-in search answers: '.$e->getMessage(), 'error');
		}

	}

	/**
	 * @param mixed $hits
	 * @param int $limit
	 * @return array[]
	 */
	protected static function normalizeHits($hits, $limit) {

		$normalized = array();

		foreach ((array) $hits as $hit) {

			$productId = is_array($hit) ? (int) ($hit['productId'] ?? 0) : 0;

			if ($productId < 1 || isset($normalized[$productId])) {
				continue;
			}

			$normalized[$productId] = array('productId' => $productId, 'score' => (float) ($hit['score'] ?? 0));

		}

		return array_slice(array_values($normalized), 0, $limit);

	}

}
