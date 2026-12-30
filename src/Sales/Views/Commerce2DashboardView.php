<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxCommerce2Dashboard;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Views\Commerce2DashboardView as ConfigboxViewCommerce2dashboard;

use function json_encode;
use function sprintf;

/**
 * The Commerce panel - quotes and orders by status, the latest of them, and their trend - as a piece
 * the back-office dashboard and a regional sales manager's home both render (getHtml()). The figures
 * are ConfigboxCommerce2Dashboard's, read in the current user's scope; the trend charts are drawn by
 * configbox/commerceDashboard, which the embedding view loads (it adds the init call).
 *
 * Not a screen of its own: no controller opens it.
 */
#[LegacyName('ConfigboxViewCommerce2dashboard')]
class Commerce2DashboardView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2dashboard';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var object @see ConfigboxCommerce2Dashboard::getPanel() */
	public $panel;

	/** @var string The trends of all three ranges, as JSON for the charts */
	public $trendsJson = '';

	/** @var string The texts the charts write, as JSON */
	public $textsJson = '';

	/** @var string What the money figures are, in words (net or gross, in which currency) */
	public $valueBasis = '';

	/**
	 * @return string The init call the embedding view adds to its getJsInitCallsEach()
	 */
	public static function getInitCall() {
		return 'configbox/commerceDashboard::initPanel';
	}

	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		$this->panel = ConfigboxCommerce2Dashboard::getPanelOnce();

		$this->valueBasis = $this->panel->showsNet
			? sprintf(KText::_('DASHBOARD_C2_VALUES_NET', 'Values are net, in %s.'), $this->panel->currency)
			: sprintf(KText::_('DASHBOARD_C2_VALUES_GROSS', 'Values are gross, in %s.'), $this->panel->currency);

		$this->trendsJson = json_encode($this->panel->trends);

		$this->textsJson = json_encode(array(
			'orderValue'      => KText::_('DASHBOARD_C2_KPI_ORDER_VALUE', 'Order value'),
			'orders'          => KText::_('DASHBOARD_C2_KPI_ORDERS', 'Orders'),
			'quotes'          => KText::_('DASHBOARD_C2_KPI_QUOTES', 'Quotes'),
			'conversion'      => KText::_('DASHBOARD_C2_KPI_CONVERSION', 'Conversions'),
			'own'             => KText::_('DASHBOARD_C2_SERIES_OWN', 'Own sales'),
			'partners'        => KText::_('DASHBOARD_C2_SERIES_PARTNERS', 'Through sales partners'),
			'converted'       => KText::_('DASHBOARD_C2_SERIES_CONVERTED', 'Converted'),
			'notConverted'    => KText::_('DASHBOARD_C2_SERIES_NOT_CONVERTED', 'Not an order yet'),
			'vsDays'          => KText::_('DASHBOARD_C2_VS_DAYS', 'vs. the 30 days before'),
			'vsWeeks'         => KText::_('DASHBOARD_C2_VS_WEEKS', 'vs. the 12 weeks before'),
			'vsMonths'        => KText::_('DASHBOARD_C2_VS_MONTHS', 'vs. the 12 months before'),
			'previous'        => KText::_('DASHBOARD_C2_PREVIOUS', 'before: %s'),
			'noChange'        => KText::_('DASHBOARD_C2_NO_CHANGE', 'no change'),
			'points'          => KText::_('DASHBOARD_C2_POINTS', '%s points'),
			'newFigure'       => KText::_('DASHBOARD_C2_NEW', 'new'),
			'week'            => KText::_('DASHBOARD_C2_WEEK', 'Week %s'),
			'weekShort'       => KText::_('DASHBOARD_WEEK_SHORT', 'W%s'),
			'period'          => KText::_('DASHBOARD_C2_TABLE_PERIOD', 'Period'),
			'total'           => KText::_('DASHBOARD_C2_TABLE_TOTAL', 'Total'),
			'chartValue'      => KText::_('DASHBOARD_C2_CHART_VALUE', 'Order value per period'),
			'chartQuotes'     => KText::_('DASHBOARD_C2_CHART_QUOTES', 'Quotes per period, and their conversions'),
			'conversionShort' => KText::_('DASHBOARD_C2_TABLE_CONVERSION', 'Conversion'),
			'empty'           => KText::_('DASHBOARD_C2_EMPTY_RANGE', 'No quotes or orders in this period.'),
			// The dialog a latest quote or order opens in
			'modalOpenFull'   => KText::_('DASHBOARD_C2_MODAL_OPEN_FULL', 'Open the full record'),
			'modalClose'      => KText::_('DASHBOARD_C2_MODAL_CLOSE', 'Close'),
			'modalLoading'    => KText::_('DASHBOARD_C2_MODAL_LOADING', 'Loading...'),
		));
	}

}
