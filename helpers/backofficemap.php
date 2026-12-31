<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeScreens;

/**
 * The back office as an AI assistant needs to know it: which screens exist, what each is for, which
 * guide article explains it, which records it edits, how its forms are grouped - and the link that
 * opens any of it, down to one record with one group unfolded and one field pointed at.
 *
 * ONE MAP, TWO READERS. The back-office panel moves the administrator's screen with it (show_screen)
 * and puts links in its answers; an MCP client (Claude Cowork, Claude Code) cannot move anybody's
 * screen, so it gives the administrator the same links (cbx_backoffice_link). Both resolve through
 * resolveLink(), so a link the panel follows and a link Cowork hands over are the same link.
 *
 * WHERE THE SCREENS COME FROM. Not a hand-kept list - that is what the panel's first show_screen had,
 * nineteen screens long, and it knew nothing of orders, customers, Commerce or the AI screens.
 *
 *   - the back-office menu (ConfigboxAdminMenuHelper::getMenuSections()): every screen a person
 *     reaches by clicking, with its title, its place in the menu, and the site's own additions -
 *     already gated for the current user, platform and licence;
 *   - the help system's screen map (ConfigboxHelpHelper::getScreenArticleMap()): the screens that are
 *     not in the menu (a page, a question, the lists kept inside Settings), each with the guide
 *     article that explains it.
 *
 * WHOSE PERMISSIONS. With $forCurrentUser the map answers for the back-office user who is signed in -
 * the panel's case: a screen they may not open (ConfigboxBackOfficePermissions, the regional sales
 * manager's allow-list) is not on it. Without it (an MCP connection acts as a key, not a person) every
 * known screen is listed; a link only opens what the administrator who clicks it may open anyway,
 * because the back office checks again.
 *
 * URLS. A link is built unrouted ("index.php?option=com_configbox&controller=..."); the panel routes
 * it for the back office it runs in, and an MCP answer carries the absolute address
 * (ConfigboxApprovals::getBackOfficeUrl(), which knows each platform's back office).
 */
class ConfigboxBackOfficeMap {

	/**
	 * Screens whose `id` is a product to show, not a record to edit.
	 */
	const PRODUCT_SCOPED_SCREENS = array('adminbompreview', 'adminbomcheck');

	/**
	 * Entity names whose model class does not lead to their controller by the naming convention
	 * (see getControllerForEntity()).
	 */
	const ENTITY_CONTROLLERS = array(
		'settings'            => 'adminconfig',
		'store'               => 'adminshopdata',
		'materials-reference' => 'adminbomreferences',
		'company'             => 'companies',
		'party'               => 'parties',
		'party-relationship'  => 'partyrelationships',
		'address'             => 'addresses',
		'quote'               => 'quotes',
		'sales-order'         => 'salesorders',
		'regional-sales-manager' => 'regionalsalesmanagers',
		'sales-partner-territory' => 'salespartnerterritories',
		'sales-partner-product'   => 'salespartnerproducts',
		'product-group-rate'      => 'productgrouprates',
	);

	/**
	 * The names the panel's show_screen has always taken, kept so a conversation from before still
	 * resolves - and because "page" is how anybody says it.
	 */
	const ALIASES = array(
		'product-tree'        => 'adminproducttree',
		'product'             => 'adminproducts',
		'page'                => 'adminpages',
		'question'            => 'adminquestions',
		'answer'              => 'adminanswers',
		'calculation'         => 'admincalculations',
		'product-list'        => 'adminlists',
		'product-detail-pane' => 'adminproductdetailpanes',
		'example'             => 'adminexamples',
		'settings'            => 'adminconfig',
		'dashboard'           => 'admindashboard',
		'part'                => 'adminparts',
		'part-source'         => 'adminpartsources',
		'carrier-account'     => 'admincarrieraccounts',
		'materials-kit'       => 'adminbomkits',
		'materials-group'     => 'adminbomgroups',
		'materials-row'       => 'adminbomitems',
		'materials-reference' => 'adminbomreferences',
		'materials-preview'   => 'adminbompreview',
		'materials-check'     => 'adminbomcheck',
	);

	/** Section ids of the menu, in words. */
	const SECTION_LABELS = array(
		'catalog'        => 'Catalog',
		'shop'           => 'Shop',
		'shopsetup'      => 'Shop setup',
		'commerce2'      => 'Commerce',
		'assistant'      => 'AI',
		'automation'     => 'Automation',
		'system'         => 'System',
		'legacycheckout' => 'Legacy checkout',
	);

	/**
	 * @var array Memo per process, by $forCurrentUser
	 */
	protected static $screens = array();

	/** The controller name getAddressForm() builds its sample address with. */
	const ADDRESS_PROBE = 'cbxaddressprobe';

	/**
	 * How this platform writes a back-office address, so that the browser can read one - the assistant's panel tells a
	 * link into the back office from one out of it, and reads the screen, the record and the field a link points at
	 * (assets/javascript/backofficeaddress.js).
	 *
	 * Learnt from the platform itself rather than written down per platform: a sample link goes through
	 * ConfigboxApprovals::getBackOfficeUrl() - the same call that makes every link of cbx_backoffice_link - and where the
	 * sample's controller lands says the form:
	 *
	 *   query  the parameters are the query string: Joomla's administrator/index.php?option=com_configbox&controller=…,
	 *          WordPress's wp-admin/admin.php?page=…&controller=…
	 *   path   they are pairs of path segments after a base: Magento's admin/configbox/admin/index/controller/…/key/…/
	 *
	 * @return array{style: string, base: string, screenKeys: string[], required: array<string, string>}|null
	 *   base: the address the parameters follow (no query string); screenKeys: the parameters that name the screen, in
	 *   the order read; required: parameters a back-office address carries with this value when it carries them at all.
	 *   Null when the platform builds no back-office address (the browser then reads its own page's address).
	 */
	public static function getAddressForm() {

		$url = (string) ConfigboxApprovals::getBackOfficeUrl('index.php?option=com_configbox&controller='.self::ADDRESS_PROBE);

		$parts = ($url === '') ? false : parse_url($url);

		if (!$parts || empty($parts['path'])) {
			return null;
		}

		$query = array();
		parse_str(isset($parts['query']) ? $parts['query'] : '', $query);

		$origin = (isset($parts['scheme'], $parts['host'])) ? $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '') : '';

		$screenKeys = array();
		$required = array();

		foreach ($query as $key => $value) {
			if (!is_string($value)) {
				continue;
			}
			if ($value === self::ADDRESS_PROBE) {
				$screenKeys[] = (string) $key;
			}
			else {
				$required[(string) $key] = $value;
			}
		}

		if ($screenKeys) {
			return array('style' => 'query', 'base' => $origin.$parts['path'], 'screenKeys' => $screenKeys, 'required' => $required);
		}

		// Path style: the base ends where the first of the sample's parameters begins
		$path = $parts['path'];
		$cut = strpos($path, '/controller/'.self::ADDRESS_PROBE);

		if ($cut === false) {
			return null;
		}

		$optionAt = strpos($path, '/option/com_configbox');
		if ($optionAt !== false && $optionAt < $cut) {
			$cut = $optionAt;
		}

		return array('style' => 'path', 'base' => $origin.substr($path, 0, $cut).'/', 'screenKeys' => array('controller'), 'required' => array('option' => 'com_configbox'));

	}

	/**
	 * Every screen, keyed by its id (the controller name, or the menu item's id for a menu entry that
	 * is a link of its own).
	 *
	 * @param bool $forCurrentUser Gate by the signed-in back-office user's permissions
	 * @return array<string, array{screen: string, title: string, area: string, menu: string, inMenu: bool, controller: string, link: string, guide: string, entity: string}>
	 */
	public static function getScreens($forCurrentUser) {

		$key = $forCurrentUser ? 'user' : 'all';

		if (isset(self::$screens[$key])) {
			return self::$screens[$key];
		}

		$screens = array();

		try {
			$sections = ConfigboxAdminMenuHelper::getMenuSections();
		}
		catch (Throwable $e) {
			KLog::log('Back-office map: the menu could not be read, so only the screens of the help map are listed. '.$e->getMessage(), 'error');
			$sections = array();
		}

		foreach ($sections as $sectionId => $section) {
			$area = isset(self::SECTION_LABELS[$sectionId]) ? self::SECTION_LABELS[$sectionId] : ucfirst((string) $sectionId);
			self::collectMenuItems($section['items'], $area, array(), $screens);
		}

		$entityByController = array_flip(self::getEntityControllers());

		// The screens behind the menu: a page, a question, the lists kept inside Settings ...
		foreach (ConfigboxHelpHelper::getScreenArticleMap() as $controller => $article) {

			if (isset($screens[$controller]) || !self::controllerExists($controller)) {
				continue;
			}

			$info = ConfigboxHelpHelper::getArticleInfo($article);

			$screens[$controller] = array(
				'screen'     => $controller,
				'title'      => self::titleForController($controller, $entityByController, $info),
				'area'       => '',
				'menu'       => '',
				'inMenu'     => false,
				'controller' => $controller,
				'link'       => 'index.php?option=com_configbox&controller='.$controller,
				'guide'      => '',
				'entity'     => '',
			);

		}

		foreach ($screens as $id => &$screen) {

			if ($screen['controller'] !== '') {
				$article = ConfigboxHelpHelper::getArticleForScreen($screen['controller']);
				$screen['guide'] = $article ? 'guide/'.$article : '';
				$screen['entity'] = isset($entityByController[$screen['controller']]) ? $entityByController[$screen['controller']] : '';
			}

		}
		unset($screen);

		if ($forCurrentUser) {
			$screens = array_filter($screens, function ($screen) {
				return self::currentUserMayOpen($screen['controller']);
			});
		}

		self::$screens[$key] = $screens;

		return $screens;

	}

	/**
	 * One screen in detail: what getScreens() says, plus how its record form is grouped.
	 *
	 * @param string $screen A screen id, entity name or alias
	 * @param bool   $forCurrentUser
	 * @return array
	 * @throws KenedoNotFoundException
	 */
	public static function describeScreen($screen, $forCurrentUser) {

		$found = self::findScreen($screen, $forCurrentUser);
		$model = self::getModelForScreen($found);

		$found['groups'] = $model ? self::getFormGroups($model) : array();
		$found['recordScreen'] = ($model !== null);
		$found['idMeans'] = in_array($found['controller'], self::PRODUCT_SCOPED_SCREENS, true)
			? 'the product whose list to show'
			: ($model ? 'the record to open in its edit form' : 'nothing - this screen has no records');

		return $found;

	}

	/**
	 * A link to a screen, a record, a group of its form, a field.
	 *
	 * @param array $args screen, id, open (string[]), focus (field name), article (for the help screen)
	 * @param bool  $forCurrentUser
	 * @return array{screen: string, link: string, url: string, label: string, opens: string[], focus: string}
	 * @throws KenedoNotFoundException|KenedoValidationException
	 */
	public static function resolveLink(array $args, $forCurrentUser) {

		$screen = self::findScreen(isset($args['screen']) ? (string) $args['screen'] : '', $forCurrentUser);
		$id = isset($args['id']) ? (int) $args['id'] : 0;

		$open = isset($args['open']) ? $args['open'] : array();
		if (is_string($open)) {
			$open = array_filter(array_map('trim', explode(',', $open)));
		}
		$open = array_values(array_filter((array) $open, 'is_string'));

		$focus = isset($args['focus']) ? trim((string) $args['focus']) : '';

		$link = $screen['link'];

		if ($id > 0) {
			if (in_array($screen['controller'], self::PRODUCT_SCOPED_SCREENS, true)) {
				$link .= '&product_id='.$id;
			}
			elseif ($screen['controller'] !== '') {
				$link .= '&task=edit&id='.$id;
			}
		}

		$label = self::getLinkLabel($screen, $id, self::opensRecord($screen, $id) ? self::getRecordTitle($screen, $id) : '');

		if ($screen['controller'] === 'adminhelp' && !empty($args['article'])) {
			$article = preg_replace('#^guide/#', '', (string) $args['article']);
			if (ConfigboxHelpHelper::getArticleInfo($article) === null) {
				throw new KenedoNotFoundException('There is no admin guide article "'.$article.'". cbx_search_docs finds them.');
			}
			$link .= '&article='.rawurlencode($article);
		}

		if ($open || $focus !== '') {

			$model = self::getModelForScreen($screen);

			if ($model === null) {
				throw new KenedoValidationException('The screen "'.$screen['screen'].'" has no form, so there is no group to open or field to point at.');
			}

			$groups = self::getFormGroups($model);
			$groupNames = array_column($groups, 'group');

			foreach ($open as $group) {
				if (!in_array($group, $groupNames, true)) {
					throw new KenedoValidationException('The form of "'.$screen['screen'].'" has no group "'.$group.'". Its groups: '.($groupNames ? implode(', ', $groupNames) : 'none').'.');
				}
			}

			if ($focus !== '') {

				$fieldGroup = null;
				$fieldExists = false;

				foreach ($groups as $group) {
					if (in_array($focus, $group['fields'], true)) {
						$fieldGroup = $group['group'];
						$fieldExists = true;
						break;
					}
				}

				if (!$fieldExists) {
					$definitions = $model->getEffectivePropertyDefinitions();
					$fieldExists = isset($definitions[$focus]);
				}

				if (!$fieldExists) {
					throw new KenedoValidationException('The form of "'.$screen['screen'].'" has no field "'.$focus.'". cbx_describe_backoffice with this screen lists its groups and their fields.');
				}

				// Pointing at a field inside a folded group would point at nothing.
				if ($fieldGroup !== null && !in_array($fieldGroup, $open, true)) {
					$open[] = $fieldGroup;
				}

				$link .= '&focus='.rawurlencode($focus);

			}

			if ($open) {
				$link .= '&open='.rawurlencode(implode(',', $open));
			}

		}

		return array(
			'screen' => $screen['screen'],
			'link'   => $link,
			'url'    => ConfigboxApprovals::getBackOfficeUrl($link),
			'label'  => $label,
			'opens'  => $open,
			'focus'  => $focus,
		);

	}

	/**
	 * The groups of a record form, in the order they show, each with the fields inside it.
	 *
	 * @param KenedoModel $model
	 * @return array<int, array{group: string, title: string, section: string, folded: bool, fields: string[]}>
	 */
	public static function getFormGroups(KenedoModel $model) {

		$definitions = $model->getEffectivePropertyDefinitions();

		uasort($definitions, function ($a, $b) {
			$pa = isset($a['positionForm']) ? (float) $a['positionForm'] : 0;
			$pb = isset($b['positionForm']) ? (float) $b['positionForm'] : 0;
			return ($pa < $pb) ? -1 : (($pa > $pb) ? 1 : 0);
		});

		$groups = array();
		$current = null;
		$onlyWhere = Cbx::get(OnlyWhere::class);
		// A group the platform does not have is left out with everything in it (the form hides it
		// the same way: KenedoProperty::isVisible()).
		$skipping = false;

		foreach ($definitions as $name => $definition) {

			$type = isset($definition['type']) ? $definition['type'] : '';
			$onThisPlatform = empty($definition['platforms']) || $onlyWhere->fits($definition['platforms']);

			if ($type === 'groupstart' && !$onThisPlatform) {
				if ($current !== null) {
					$groups[] = $current;
					$current = null;
				}
				$skipping = true;
				continue;
			}

			if ($skipping) {
				if ($type === 'groupend') {
					$skipping = false;
				}
				continue;
			}

			if (!$onThisPlatform || !empty($definition['invisible'])) {
				continue;
			}

			if ($type === 'groupstart') {

				if ($current !== null) {
					$groups[] = $current;
				}

				$current = array(
					'group'   => (string) $name,
					'title'   => isset($definition['title']) ? (string) $definition['title'] : '',
					'section' => isset($definition['sectionTitle']) ? (string) $definition['sectionTitle'] : '',
					'folded'  => !empty($definition['toggle']) && (isset($definition['defaultState']) ? $definition['defaultState'] : 'closed') !== 'opened',
					'fields'  => array(),
				);

				continue;
			}

			if ($type === 'groupend') {
				if ($current !== null) {
					$groups[] = $current;
					$current = null;
				}
				continue;
			}

			if ($current !== null && !in_array($type, array('id', 'ordering'), true)) {
				$current['fields'][] = (string) $name;
			}

		}

		if ($current !== null) {
			$groups[] = $current;
		}

		return $groups;

	}

	/**
	 * The admin controller that edits an entity's records, or '' if there is none.
	 *
	 * @param string $entity
	 * @return string
	 */
	public static function getControllerForEntity($entity) {
		$controllers = self::getEntityControllers();
		return isset($controllers[$entity]) ? $controllers[$entity] : '';
	}

	/**
	 * Whether the screen of an entity exists on this platform (KenedoController::isOfferedHere()). An entity without a
	 * screen of its own is offered.
	 *
	 * @param string $entity
	 * @return bool
	 */
	public static function isEntityOfferedHere($entity) {
		return self::isControllerOfferedHere(self::getControllerForEntity($entity));
	}

	/**
	 * Whether a screen exists on this platform (KenedoController::isOfferedHere()). '' and a name that is no controller
	 * are offered: there is nothing that says no.
	 *
	 * @param string $controller The short name, such as admintaxexemptions
	 * @return bool
	 */
	public static function isControllerOfferedHere($controller) {
		if ($controller === '') {
			return true;
		}
		$class = KenedoController::getControllerClass('com_configbox', $controller);
		return !class_exists($class) || !method_exists($class, 'isOfferedHere') || (bool) $class::isOfferedHere();
	}

	/**
	 * A screen by id, entity name or alias - or a refusal that says what there is.
	 *
	 * @param string $screen
	 * @param bool   $forCurrentUser
	 * @return array
	 * @throws KenedoNotFoundException
	 */
	public static function findScreen($screen, $forCurrentUser) {

		$screens = self::getScreens($forCurrentUser);
		$wanted = strtolower(trim((string) $screen));

		if (isset(self::ALIASES[$wanted])) {
			$wanted = self::ALIASES[$wanted];
		}

		if (!isset($screens[$wanted])) {
			$byEntity = self::getControllerForEntity($wanted);
			if ($byEntity !== '') {
				$wanted = $byEntity;
			}
		}

		// The product tree is a part of the menu, not a screen of its own; as a link it is the
		// product listing.
		if ($wanted === 'adminproducttree' && !isset($screens[$wanted]) && isset($screens['adminproducts'])) {
			$wanted = 'adminproducts';
		}

		if (isset($screens[$wanted])) {
			return $screens[$wanted];
		}

		$suggestions = array();
		foreach ($screens as $id => $candidate) {
			if ($wanted !== '' && (strpos($id, $wanted) !== false || stripos($candidate['title'], $wanted) !== false)) {
				$suggestions[] = $id;
			}
		}

		$message = 'There is no back-office screen "'.$screen.'"'.($forCurrentUser ? ' that this administrator may open' : '').'.';
		$message .= $suggestions ? ' Did you mean: '.implode(', ', array_slice($suggestions, 0, 8)).'?' : ' cbx_describe_backoffice lists the screens.';

		throw new KenedoNotFoundException($message);

	}

	/**
	 * @param array    $items
	 * @param string   $area
	 * @param string[] $path Titles of the groups above
	 * @param array    $screens By reference
	 */
	protected static function collectMenuItems(array $items, $area, array $path, array &$screens) {

		foreach ($items as $id => $item) {

			if ($item['type'] === 'group') {
				// A group named like its section ("Commerce" in Commerce) adds nothing to the path.
				$groupPath = (strcasecmp((string) $item['title'], $area) === 0) ? $path : array_merge($path, array($item['title']));
				self::collectMenuItems($item['children'], $area, $groupPath, $screens);
				continue;
			}

			$controller = (string) $item['controller'];
			$link = '';

			if ($controller !== '' && strpos((string) $item['url'], 'controller='.$controller) !== false) {
				$link = 'index.php?option=com_configbox&controller='.$controller;
			}
			elseif (preg_match('/[?&](option=com_configbox[^#]*)/', html_entity_decode((string) $item['url'], ENT_QUOTES, 'UTF-8'), $matches)) {
				// A menu entry that is a link of its own (agent orders, account requests): its query,
				// which is the same wherever the back office lives.
				$link = 'index.php?'.$matches[1];
				if (preg_match('/[?&]controller=([a-z0-9_]+)/i', $link, $controllerMatch)) {
					$controller = strtolower($controllerMatch[1]);
				}
			}
			elseif ($controller !== '') {
				$link = 'index.php?option=com_configbox&controller='.$controller;
			}

			if ($link === '') {
				continue;
			}

			// The product tree's menu entry is the product listing as a link.
			$screenId = ($item['type'] === 'producttree') ? 'adminproducttree' : (($controller !== '' && $link === 'index.php?option=com_configbox&controller='.$controller) ? $controller : (string) $id);

			if (isset($screens[$screenId])) {
				continue;
			}

			$screens[$screenId] = array(
				'screen'     => $screenId,
				'title'      => (string) $item['title'],
				'area'       => $area,
				'menu'       => implode(' > ', array_merge(array($area), $path, array((string) $item['title']))),
				'inMenu'     => true,
				'controller' => $controller,
				'link'       => $link,
				'guide'      => '',
				'entity'     => '',
			);

			// The product tree stands for the product screens too.
			if ($screenId === 'adminproducttree' && !isset($screens['adminproducts'])) {
				$screens['adminproducts'] = array_merge($screens[$screenId], array('screen' => 'adminproducts', 'controller' => 'adminproducts', 'link' => 'index.php?option=com_configbox&controller=adminproducts'));
			}

		}

	}

	/**
	 * Entity name => the admin controller that edits it, for the entities the MCP server knows.
	 *
	 * @return array<string, string>
	 */
	protected static function getEntityControllers() {

		static $map = null;

		if ($map !== null) {
			return $map;
		}

		$map = array();

		foreach (ConfigboxMcpHelper::getAllEntities() as $entity => $info) {

			if (isset(self::ENTITY_CONTROLLERS[$entity])) {
				$map[$entity] = self::ENTITY_CONTROLLERS[$entity];
				continue;
			}

			// A namespaced model says its short name itself; an old name loses its prefix, as it always did
			$base = (strpos($info['model'], '\\') !== false) ? \Rovexo\CbxCore\Framework\Mvc\ClassNames::slugOf($info['model'], 'Model') : strtolower(preg_replace('/^ConfigboxModel/', '', $info['model']));

			foreach (array('admin'.$base, $base, 'admin'.$base.'s', $base.'s') as $candidate) {
				if (self::controllerExists($candidate)) {
					$map[$entity] = $candidate;
					break;
				}
			}

		}

		return $map;

	}

	/**
	 * What a link to a screen is called: the record's title where it opens one, the screen's name
	 * otherwise. Also what the steps of an assistant are re-worded with when they are read
	 * (ConfigboxAdminAssistantHelper::describeEvents()), in the reader's language.
	 *
	 * @param array  $screen As findScreen() returns it
	 * @param int    $id
	 * @param string $title  The record's title, where opensRecord(); '' for none
	 * @return string
	 */
	public static function getLinkLabel(array $screen, $id, $title) {

		$id = (int) $id;

		if ($id > 0 && in_array($screen['controller'], self::PRODUCT_SCOPED_SCREENS, true)) {
			return $screen['title'].' - '.KText::sprintf('for product %s', $id);
		}

		if (self::opensRecord($screen, $id)) {
			return ($title !== '') ? $title : $screen['title'].' #'.$id;
		}

		return $screen['title'];
	}

	/**
	 * @param array $screen As findScreen() returns it
	 * @param int   $id
	 * @return bool Whether a link to it opens a record's form, which the link is then named after
	 */
	public static function opensRecord(array $screen, $id) {
		return (int) $id > 0 && $screen['controller'] !== '' && !in_array($screen['controller'], self::PRODUCT_SCOPED_SCREENS, true);
	}

	/**
	 * @param array $screen As findScreen() returns it
	 * @return KenedoModel|null The model the screen's record form edits
	 */
	public static function getModelForScreen(array $screen) {

		if ($screen['controller'] === '' || in_array($screen['controller'], self::PRODUCT_SCOPED_SCREENS, true)) {
			return null;
		}

		if ($screen['entity'] !== '') {
			$entities = ConfigboxMcpHelper::getEntities();
			if (isset($entities[$screen['entity']])) {
				return KenedoModel::getModel($entities[$screen['entity']]['model']);
			}
		}

		// A screen of no entity (customer groups, deal stages ...): its controller says which model.
		try {
			$controller = KenedoController::getController('ConfigboxController'.ucfirst($screen['controller']));
			$method = new ReflectionMethod($controller, 'getDefaultModel');
			$model = $method->invoke($controller);
			return ($model instanceof KenedoModel) ? $model : null;
		}
		catch (Throwable $e) {
			return null;
		}

	}

	/**
	 * What a record is called, for a link's text - its title or name, '' when it has neither (or
	 * cannot be read; a link is still a link without it).
	 *
	 * @param array $screen
	 * @param int   $id
	 * @return string
	 */
	protected static function getRecordTitle(array $screen, $id) {

		try {
			$model = self::getModelForScreen($screen);
			$record = $model ? $model->getRecord($id) : null;
		}
		catch (Throwable $e) {
			return '';
		}

		if (!is_object($record)) {
			return '';
		}

		foreach (array('title', 'name', 'company_name', 'label') as $field) {
			if (isset($record->$field) && is_scalar($record->$field) && trim((string) $record->$field) !== '') {
				return trim((string) $record->$field);
			}
		}

		return '';

	}

	/**
	 * @param string $controller
	 * @return bool
	 */
	protected static function controllerExists($controller) {
		return preg_match('/^[a-z0-9_]+$/', $controller) && Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->hasCoreClass('controller', $controller);
	}

	/**
	 * @param string $controller
	 * @return bool Whether the signed-in back-office user may open it
	 */
	protected static function currentUserMayOpen($controller) {

		if ($controller === '') {
			return true;
		}

		if (!ConfigboxBackOfficePermissions::mayOpenController($controller)) {
			return false;
		}

		// The screens a regional sales manager has are the service's to say: a store's own class adds its own
		if (ConfigboxCommerce2ManagerScope::isRestricted() && Cbx::get(ScopeScreens::class)->get($controller) === null) {
			return false;
		}

		return true;

	}

	/**
	 * A title for a screen that is not in the menu.
	 *
	 * @param string     $controller
	 * @param array      $entityByController
	 * @param array|null $article
	 * @return string
	 */
	protected static function titleForController($controller, array $entityByController, $article) {

		if (isset($entityByController[$controller])) {
			$entities = ConfigboxMcpHelper::getEntities();
			$entity = $entityByController[$controller];
			if (isset($entities[$entity]['label'])) {
				return $entities[$entity]['label'].'s';
			}
		}

		if ($article && !empty($article['title'])) {
			return ucfirst(preg_replace('/^admin/', '', $controller)).' ('.$article['title'].')';
		}

		return ucfirst(preg_replace('/^admin/', '', $controller));

	}

}
