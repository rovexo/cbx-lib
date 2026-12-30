<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2SettingsFields;
use ConfigboxCommerce2Territory;
use ConfigboxPeriodPickerHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Views\SalesPartnerMapView as ConfigboxViewSalesPartnerMap;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * ConfigboxViewSalesPartnerMap — the world map of sales territories: who sells where, where partners
 * overlap, and what was sold where (through partners, and by the store itself).
 *
 * The page carries the data (ConfigboxCommerce2Territory::getMapData(), and getFigures() for the period
 * it opens with) and every word the map says;
 * assets/javascript/salesPartnerMap.js draws it. The same assignments are below the map as a table,
 * for whoever cannot or would rather not read a map.
 */
#[LegacyName('ConfigboxViewSalesPartnerMap')]
class SalesPartnerMapView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'salespartnermap';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'salespartnermap';

	/** @var bool Whether the store works with territories at all */
	public $territoriesEnabled = false;

	/** @var array ConfigboxCommerce2Territory::getMapData() plus `texts` and `countryNames` */
	public $mapData = array();

	/** @var array[] The assignments as rows: label, partners (name => url), overlap, figures */
	public $rows = array();

	/** @var string[] The periods figures can be read for: key => label */
	public $periods = array();

	/** @var string[] The same periods as the picker's buttons name them: key => short label */
	public $periodShortcuts = array();

	/** @var string The period the page opens with */
	public $period = '';

	public $urlWorld = '';
	public $urlRegions = '';
	public $urlFigures = '';
	public $urlPartners = '';

	/**
	 * @var bool Whether the map is part of another screen (the dashboard): no title of its own and no table of
	 * the assigned territories - the full screen has them. Set before getHtml().
	 */
	public $embedded = false;

	/**
	 * @var string What the map shows first: territories | partner | direct | trend. Trend needs a period with
	 * one before it to compare (the default period has); without one the map shows the territories.
	 */
	public $initialMode = 'territories';

	/** @var bool Whether the map is shown on its own in a dialog (opened from a company's record) */
	public $inDialog = false;
	public $urlSettings = '';

	/** @var string Who sells where, as JSON (task data) */
	public $urlData = '';
	/** @var string The task that assigns a territory to a company */
	public $urlAssign = '';

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_SALES_PARTNER_MAP', 'Sales territories');
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cb-sales-partner-map-view';
		if ($this->embedded) {
			$classes[] = 'cb-sales-partner-map-view--embedded';
		}
		return $classes;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = ConfigboxPeriodPickerHelper::getStyleSheetUrl();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/sales-partner-map.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/salesPartnerMap::initMapEach';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->territoriesEnabled = ConfigboxCommerce2Territory::isEnabled();

		$this->urlPartners = KLink::getRoute('index.php?option=com_configbox&controller=companies', false);
		// On its own, for the dialog it opens in.
		$this->urlSettings = ConfigboxCommerce2SettingsFields::getSettingsLink('sales_partners_start');

		$assets = KenedoPlatform::p()->getUrlAssets();
		$this->urlWorld = $assets.'/geo/world.json';
		$this->urlRegions = $assets.'/geo/regions/__CODE__.json';

		$this->urlFigures = KLink::getRoute('index.php?option=com_configbox&controller=salespartnermap&task=figures&output_mode=view_only&format=raw&period=__PERIOD__', false);

		$this->urlData = KLink::getRoute('index.php?option=com_configbox&controller=salespartnermap&task=data&output_mode=view_only&format=raw', false);
		// Nothing to assign while the store does not work with territories.
		$this->urlAssign = ($this->territoriesEnabled && ConfigboxCommerce2ManagerScope::may('territories'))
			? KLink::getRoute('index.php?option=com_configbox&controller=companies&task=addTerritory&ajax=1&output_mode=view_only&format=raw', false)
			: '';

		$this->periods = ConfigboxCommerce2Territory::getPeriods();
		$this->periodShortcuts = ConfigboxCommerce2Territory::getPeriodShortcuts();
		$this->period = ConfigboxCommerce2Territory::DEFAULT_PERIOD;

		$data = ConfigboxCommerce2Territory::getMapData();
		$data['countryNames'] = ConfigboxCommerce2Territory::getCountries();

		// A company's record opens the map on that partner (`partner=<id>`), in a dialog.
		$this->inDialog = (KenedoPlatform::p()->getOutputMode() == 'in_html_doc');
		$partnerId = KRequest::getInt('partner', 0);
		$data['selectPartner'] = isset($data['partners'][$partnerId]) ? $partnerId : 0;
		$data['inDialog'] = $this->inDialog;
		// The figures of the period the page opens with travel with it; another period is fetched.
		$data['figures'] = ConfigboxCommerce2Territory::getFigures($this->period);

		$data['texts'] = array(
			'loadFailed'      => KText::_('COMMERCE2_MAP_LOAD_FAILED', 'The map could not be loaded. Reload the page to try again.'),
			'figuresFailed'   => KText::_('COMMERCE2_MAP_FIGURES_FAILED', 'The figures for that period could not be loaded. The map still shows the period before.'),
			'order'           => KText::_('COMMERCE2_MAP_ORDER', 'order'),
			'orders'          => KText::_('COMMERCE2_MAP_ORDERS', 'orders'),
			'quote'           => KText::_('COMMERCE2_MAP_QUOTE', 'quote'),
			'quotes'          => KText::_('COMMERCE2_MAP_QUOTES', 'quotes'),
			'unassigned'      => KText::_('COMMERCE2_MAP_UNASSIGNED', 'No sales partner assigned'),
			'partlyAssigned'  => KText::_('COMMERCE2_MAP_ASSIGNED_BY_STATE', 'Assigned state by state - choose State under Select by to see who sells where'),
			'showStates'      => KText::_('COMMERCE2_MAP_SHOW_STATES', 'Click to show its states'),
			'otherPartners'   => KText::_('COMMERCE2_MAP_OTHER_PARTNERS', '%s more partners'),
			'overlapLegend'   => KText::_('COMMERCE2_MAP_OVERLAP_LEGEND', 'More than one partner'),
			'noTerritories'   => KText::_('COMMERCE2_MAP_NO_TERRITORIES', 'No territory is assigned yet.'),
			'noFigures'       => KText::_('COMMERCE2_MAP_NO_FIGURES', 'Nothing in this period.'),
			'noComparison'    => KText::_('COMMERCE2_MAP_NO_COMPARISON', 'All time has no earlier period to compare with. Choose another period to see a trend.'),
			'ordersPartner'   => KText::_('COMMERCE2_MAP_ORDERS_PARTNER', 'Orders through partners, net'),
			'ordersDirect'    => KText::_('COMMERCE2_MAP_ORDERS_OWN', 'Own orders, net'),
			'quotesPartner'   => KText::_('COMMERCE2_MAP_QUOTES_PARTNER', 'Quotes through partners, net'),
			'quotesDirect'    => KText::_('COMMERCE2_MAP_QUOTES_OWN', 'Own quotes, net'),
			'trendOrders'     => KText::_('COMMERCE2_MAP_TREND_ORDERS', 'Order value against'),
			'trendQuotes'     => KText::_('COMMERCE2_MAP_TREND_QUOTES', 'Quote value against'),
			'trendDown2'      => KText::_('COMMERCE2_MAP_TREND_DOWN_2', 'down more than 25 %'),
			'trendDown1'      => KText::_('COMMERCE2_MAP_TREND_DOWN_1', 'down'),
			'trendFlat'       => KText::_('COMMERCE2_MAP_TREND_FLAT', 'about the same'),
			'trendUp1'        => KText::_('COMMERCE2_MAP_TREND_UP_1', 'up'),
			'trendUp2'        => KText::_('COMMERCE2_MAP_TREND_UP_2', 'up more than 25 %'),
			'upTo'            => KText::_('COMMERCE2_MAP_UP_TO', 'up to'),
			'manager'         => KText::_('COMMERCE2_MAP_MANAGER', 'Regional sales manager'),
			'noManager'       => KText::_('COMMERCE2_MAP_NO_MANAGER', 'No regional sales manager assigned'),
			'throughPartners' => KText::_('COMMERCE2_MAP_THROUGH_PARTNERS', 'Through partners'),
			'direct'          => KText::_('COMMERCE2_MAP_OWN_SALES', 'Own sales'),
			'byCountry'       => KText::_('COMMERCE2_MAP_BY_COUNTRY', 'by country'),
			'byState'         => KText::_('COMMERCE2_MAP_BY_STATE', 'by state'),
			'byPartner'       => KText::_('COMMERCE2_MAP_BY_PARTNER', 'by sales partner'),
			'partnerNoSales'  => KText::_('COMMERCE2_MAP_PARTNER_NO_SALES', 'Sales partner, nothing in this period'),
			'noPartnerLegend' => KText::_('COMMERCE2_MAP_NO_PARTNER', 'No sales partner'),
			'ordersWord'      => KText::_('COMMERCE2_MAP_ORDERS_WORD', 'Orders'),
			'quotesWord'      => KText::_('COMMERCE2_MAP_QUOTES_WORD', 'Quotes'),
			'overview'        => KText::_('COMMERCE2_MAP_OVERVIEW', 'All territories'),
			'assigned'        => KText::_('COMMERCE2_MAP_ASSIGNED', 'Sales partner'),
			'overlapHere'     => KText::_('COMMERCE2_MAP_OVERLAP_HERE', 'More than one sales partner is assigned here.'),
			'viaCountry'      => KText::_('COMMERCE2_MAP_VIA_COUNTRY', 'Assigned to the whole country'),
			'regionsAssigned' => KText::_('COMMERCE2_MAP_REGIONS_ASSIGNED', 'Regions with partners of their own'),
			'fromHere'        => KText::_('COMMERCE2_MAP_FROM_HERE', 'from here'),
			'everywhere'      => KText::_('COMMERCE2_MAP_EVERYWHERE', 'all countries'),
			'ofPartner'       => KText::_('COMMERCE2_MAP_OF_PARTNER', 'through this partner'),
			'overlaps'        => KText::_('COMMERCE2_MAP_OVERLAPS', 'Overlapping territories'),
			'partners'        => KText::_('COMMERCE2_TITLE_SALES_PARTNERS', 'Sales partners'),
			'partnersCount'   => KText::_('COMMERCE2_MAP_PARTNERS_COUNT', '%s sales partners'),
			'filterPartners'  => KText::_('COMMERCE2_MAP_FILTER_PARTNERS', 'Find a sales partner'),
			'noMatch'         => KText::_('COMMERCE2_MAP_NO_MATCH', 'No sales partner with that name.'),
			'highlight'       => KText::_('COMMERCE2_MAP_HIGHLIGHT', 'Keep its territory highlighted'),
			'clearHighlight'  => KText::_('COMMERCE2_MAP_CLEAR_HIGHLIGHT', 'Clear highlighting'),
			'showTerritory'   => KText::_('COMMERCE2_MAP_SHOW_TERRITORY', 'Show its territory'),
			'openRecord'      => KText::_('COMMERCE2_MAP_EDIT_COMPANY', 'Edit the company'),
			'assignHere'      => KText::_('COMMERCE2_MAP_ASSIGN_HERE', 'Assign a sales partner'),
			'detailsBelow'    => KText::_('COMMERCE2_MAP_DETAILS_ARE_BELOW', 'Details are below the map'),
			'detailsBeside'   => KText::_('COMMERCE2_MAP_DETAILS_ARE_BESIDE', 'Details are next to the map'),
			'overlapBadge'    => KText::_('COMMERCE2_MAP_OVERLAP_BADGE', 'Overlap'),
			'assignTo'        => KText::_('COMMERCE2_MAP_ASSIGN_TO', 'Sales partner for %s'),
			'assignChoose'    => KText::_('COMMERCE2_MAP_ASSIGN_CHOOSE', 'Choose a sales partner'),
			'assignGo'        => KText::_('COMMERCE2_MAP_ASSIGN_GO', 'Assign'),
			'assignNobody'    => KText::_('COMMERCE2_MAP_ASSIGN_NOBODY', 'Every sales partner is assigned here already.'),
			'assignFailed'    => KText::_('COMMERCE2_MAP_ASSIGN_FAILED', 'That did not work - the server did not answer as expected. Reload the page and try again.'),
			'cancel'          => KText::_('Cancel'),
			'partnerCode'     => KText::_('COMMERCE2_PARTNER_LABEL_CODE', 'Partner code'),
			'basedIn'         => KText::_('COMMERCE2_MAP_BASED_IN', 'Based in'),
			'nobodyYet'       => KText::_('COMMERCE2_PARTNER_MANAGER_NONE', 'Nobody yet'),
			'showAllPlaces'   => KText::_('COMMERCE2_MAP_SHOW_ALL_PLACES', 'Show all %s'),
			'showFewerPlaces' => KText::_('COMMERCE2_MAP_SHOW_FEWER_PLACES', 'Show fewer'),
			'territory'       => KText::_('COMMERCE2_MAP_TERRITORY_OF', 'Territory'),
			'noTerritoryYet'  => KText::_('COMMERCE2_MAP_NO_TERRITORY_YET', 'No territory assigned to this partner yet.'),
			'showAll'         => KText::_('COMMERCE2_MAP_SHOW_ALL', 'Show all %s'),
			'noPartners'      => KText::_('COMMERCE2_MAP_NO_PARTNERS', 'There are no sales partners yet.'),
			'against'         => KText::_('COMMERCE2_MAP_AGAINST', 'against'),
			'isNew'           => KText::_('COMMERCE2_MAP_IS_NEW', 'new'),
			'trendLine'       => KText::_('COMMERCE2_MAP_TREND_LINE', 'Value over the period'),
			'hintCountry'     => KText::_('COMMERCE2_MAP_HINT', 'Click a country to see who sells there and what was ordered. Scroll or use the buttons to zoom, drag to move the map.'),
			'hintRegion'      => KText::_('COMMERCE2_MAP_HINT_REGION', 'Click a state or province. A country shows its states on the first click.'),
			'hintPartner'     => KText::_('COMMERCE2_MAP_HINT_PARTNER', 'Click anywhere in a territory to see the whole territory of the partner it belongs to.'),
		);

		$this->mapData = $data;

		$this->addViewCssClasses();
	}

}
