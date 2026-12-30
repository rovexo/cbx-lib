<?php

namespace Rovexo\CbxCore\Agents\Views;

use ConfigboxAgentLogHelper;
use ConfigboxPeriodPickerHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Agents\Controllers\AccountAgentActivityController as ConfigboxControllerAccountagentactivity;
use Rovexo\CbxCore\Agents\Views\AccountAgentActivityView as ConfigboxViewAccountagentactivity;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

use function array_intersect;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function end;
use function is_array;
use function max;
use function sprintf;

/**
 * ConfigboxViewAccountagentactivity — a customer's own agent activity: what the AI assistants they
 * connected did in the store as them. The same list the back office reads, narrowed to the signed-in
 * customer's own entries, with the filters a customer asks with: when, how much detail, how it
 * ended, which connection.
 *
 * A BLOCK, NOT A PAGE OF ITS OWN ONLY. It renders standing alone (`view=accountagentactivity`) and
 * inside another page: `echo ConfigboxViewAccountagentactivity::getPanelHtml();` puts it wherever an
 * account page wants it (the account page and the partner area do exactly that).
 *
 * NOBODY ELSE'S ENTRIES. The customer is the signed-in one, read from the session here and nowhere
 * taken from the request; ConfigboxAgentLogHelper::findForUser() puts that id into the query.
 *
 * @see ConfigboxAgentLogHelper
 * @see ConfigboxControllerAccountagentactivity  the list again, for a changed filter
 */
#[LegacyName('ConfigboxViewAccountagentactivity')]
class AccountAgentActivityView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'accountagentactivity';

	public $component = 'com_configbox';
	public $controllerName = 'accountagentactivity';

	/** @var int The signed-in customer; 0 for a visitor */
	public $customerId = 0;

	/** @var array The filters in effect */
	public $filters = array();

	/** @var object[] */
	public $rows = array();

	/** @var int */
	public $total = 0;

	/** @var int */
	public $offset = 0;

	/** @var string */
	public $entriesHtml = '';

	/** @var string */
	public $lastDay = '';

	/** @var string The first and the last day of a chosen range (Y-m-d); empty without one */
	public $dayFrom = '';
	public $dayTo = '';

	/** @var string The "Show" menu (the categories) */
	public $showMenuHtml = '';

	/** @var string The "Agents" menu; empty with fewer than two agents */
	public $agentsMenuHtml = '';

	/** @var bool Whether "Clear filters" has something to undo */
	public $isFiltered = false;

	/** @var string[] */
	public $outcomeChoices = array();

	/** @var string[] connection key => name */
	public $connectionChoices = array();

	/** @var string The chip of a "what led to this quote / order" link; empty without one */
	public $ledToText = '';

	/** @var bool Whether the heading is shown (a page that has its own leaves it out) */
	public $showHeading = true;

	public $urlEntries = '';

	/** @var bool Whether the list was opened by a link about one thing - its choices are not remembered */
	public $isLink = false;

	/**
	 * The block, for another view's template. Empty for a visitor.
	 *
	 * @param bool $showHeading Whether the block brings its own "Agent activity" heading.
	 * @return string HTML
	 */
	public static function getPanelHtml($showHeading = true) {

		$user = ConfigboxUserHelper::getUser();

		if (!$user || (int) $user->is_temporary === 1) {
			return '';
		}

		/** @var ConfigboxViewAccountagentactivity $view */
		$view = KenedoView::getView('ConfigboxViewAccountagentactivity');
		$view->showHeading = (bool) $showHeading;

		return $view->getViewOutputPrepared();
	}

	/** @return string The view's default template, prepared and rendered. */
	public function getViewOutputPrepared() {
		$this->prepareTemplateVars();
		return $this->getViewOutput('default');
	}

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('AGENTLOG_TITLE', 'Agent activity');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/agent-activity.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/agentActivity::initEach';
		return $calls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cb-agentlog-account-view';
		return $classes;
	}

	/** @return string "12 of 240 entries" */
	function getCountText() {

		$shown = $this->offset + count($this->rows);

		if ($this->total === 0) {
			return '';
		}

		if ($this->total === 1) {
			return KText::_('AGENTLOG_COUNT_ONE', 'One entry');
		}

		if ($shown >= $this->total) {
			return sprintf(KText::_('AGENTLOG_COUNT_ALL', '%s entries'), $this->total);
		}

		return sprintf(KText::_('AGENTLOG_COUNT_SOME', '%1$s of %2$s entries'), $shown, $this->total);
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		$user = ConfigboxUserHelper::getUser();
		$this->customerId = ($user && (int) $user->is_temporary === 0) ? (int) ConfigboxUserHelper::getUserId() : 0;

		$choices = ConfigboxAgentLogHelper::resolveChoices('accountagentactivity', 'customer');

		// Only what a customer narrows by. Anything else in the request is not a filter here.
		$this->isLink = $choices['isLink'] || KRequest::getString('transient', '') === '1';

		$this->filters = ConfigboxAgentLogHelper::cleanFilters(array(
			'period'     => KRequest::getString('period', ''),
			'show'       => ConfigboxAgentLogHelper::encodeCategories($choices['show']),
			'notable'    => $choices['notable'],
			'agents'     => $choices['agents'],
			'outcome'    => KRequest::getString('outcome', ''),
			'connection' => KRequest::getString('connection', ''),
			'ledto'      => KRequest::getString('ledto', ''),
		));

		$this->ledToText = ($this->filters['ledto'] !== '') ? ConfigboxAgentLogHelper::getLedToChipText($this->filters['ledto'], $this->customerId ? $this->customerId : -1) : '';

		if ($this->filters['connection'] !== '') {
			$this->filters['agents'] = array($this->filters['connection']);
			$this->filters['connection'] = '';
		}

		$range = ConfigboxPeriodPickerHelper::parseRange($this->filters['period']);

		if ($range) {
			$this->dayFrom = $range[0];
			$this->dayTo = $range[1];
		}

		$this->offset = max(0, KRequest::getInt('offset', 0));

		$found = ConfigboxAgentLogHelper::findForUser($this->customerId, $this->filters, ConfigboxAgentLogHelper::PAGE_SIZE, $this->offset);

		$this->rows = $found['rows'];
		$this->total = $found['total'];

		if ($this->rows) {
			$last = end($this->rows);
			$this->lastDay = KenedoTimeHelper::getFormatted($last->occurred, 'Y-m-d');
		}

		$this->isFiltered = ConfigboxAgentLogHelper::isFiltered($this->filters, 'customer');
		$isFiltered = $this->isFiltered;

		$this->entriesHtml = ConfigboxAgentLogHelper::renderEntries($this->rows, array(
			'audience'  => 'customer',
			'lastDay'   => KRequest::getString('after_day', ''),
			'emptyText' => $isFiltered
				? KText::_('AGENTLOG_EMPTY_FILTERED', 'Nothing matches these filters.')
				: KText::_('AGENTLOG_EMPTY_CUSTOMER', 'Your assistants have not done anything yet. What they do in this store as you shows up here.'),
		));

		$this->outcomeChoices = array('problems' => KText::_('AGENTLOG_OUTCOME_PROBLEMS', 'Refused or failed')) + ConfigboxAgentLogHelper::getOutcomeLabels();
		$this->connectionChoices = $this->customerId ? ConfigboxAgentLogHelper::getConnections($this->customerId, (array) $this->filters['agents']) : array();

		// Only the customer's own agents can be ticked - a link naming another one shows nothing.
		if (is_array($this->filters['agents'])) {
			$this->filters['agents'] = array_values(array_intersect($this->filters['agents'], array_map('strval', array_keys($this->connectionChoices))));
		}

		$this->showMenuHtml = ConfigboxAgentLogHelper::renderShowMenu($this->filters['show'], 'customer');
		$this->agentsMenuHtml = (count($this->connectionChoices) > 1 || is_array($this->filters['agents']))
			? ConfigboxAgentLogHelper::renderAgentsMenu($this->connectionChoices, $this->filters['agents'], 'customer')
			: '';

		$this->urlEntries = KLink::getRoute('index.php?option=com_configbox&controller=accountagentactivity&task=entries&output_mode=view_only&format=raw', false);

	}

}
