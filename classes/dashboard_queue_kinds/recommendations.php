<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The recommendations from the conversations with the AI assistant that need the signed-in user: assigned to them,
 * handed in for their review, new for the supervisor (ConfigboxRecommendationWorkflow::getPanelItems() and
 * getSummary() - both already personal). The row opens to the recommendations panel itself.
 */
class ConfigboxDashboardQueueKindRecommendations extends ConfigboxDashboardQueueKind {

	public function getOrdering() {
		return 40;
	}

	public function getItems() {

		if (!ConfigboxRecommendationWorkflow::maySeeList()) {
			return array();
		}

		$panelItems = ConfigboxRecommendationWorkflow::getPanelItems(null, 50);

		if (!$panelItems) {
			return array();
		}

		// How many need the user: the panel's own count (the list above is capped)
		$summary = ConfigboxRecommendationWorkflow::getSummary();
		$total = max(count($panelItems), (int) $summary['total']);
		$overdue = array_filter($panelItems, function($rec) { return ConfigboxRecommendationWorkflow::isOverdue($rec); });
		$first = $overdue ? reset($overdue) : reset($panelItems);

		$item = $this->newItem('mine');
		$item->tab = self::TAB_STORE;
		$item->urgency = $overdue ? self::URGENCY_TODAY : self::URGENCY_WEEK;
		$item->tone = $overdue ? 'critical' : 'warning';
		$item->label = KText::_('DASHBOARD_QUEUE_LABEL_RECOMMENDATIONS', 'Recommendations');
		$item->meta = $overdue
			? sprintf(KText::_('DASHBOARD_QUEUE_RECS_OVERDUE', '%d past the deadline'), count($overdue))
			: '';
		$item->title = (string) $first->title;
		$item->subtitle = ($total === 1)
			? KText::_('DASHBOARD_QUEUE_RECS_ONE', '1 recommendation needs you')
			: sprintf(KText::_('DASHBOARD_QUEUE_RECS_MANY', '%d recommendations need you'), $total);
		$item->count = $total;
		$item->actionLabel = KText::_('DASHBOARD_QUEUE_ACTION_REVIEW', 'Review');
		$item->actionUrl = KLink::getRoute('index.php?option=com_configbox&controller=adminchatrecommendations', false);
		$item->detailPart = 'queue_recommendations';
		$item->detail = KenedoView::getView('ConfigboxViewAdminchatrecommendations')->renderPanel();

		return array($item);
	}

}
