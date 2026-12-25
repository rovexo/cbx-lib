<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The store's health checks (ConfigboxModelDashboard): critical issues (today, open), warnings (this week) and tips
 * (when you have time), each a row of its own that opens to its problem, solution and who can fix it (part
 * `queue_issue`). For whoever may change the settings - the others cannot fix them.
 */
class ConfigboxDashboardQueueKindHealth extends ConfigboxDashboardQueueKind {

	public function getOrdering() {
		return 60;
	}

	public function getItems() {

		if (!ConfigboxBackOfficePermissions::canEditSettings()) {
			return array();
		}

		/** @var ConfigboxModelDashboard $model */
		$model = KenedoModel::getModel('ConfigboxModelDashboard');

		$items = array();

		$severities = array(
			'critical' => array($model->getCriticalIssues(), self::URGENCY_TODAY, KText::_('Health')),
			'warning'  => array($model->getIssues(), self::URGENCY_WEEK, KText::_('Health')),
			'tip'      => array($model->getPerformanceTips(), self::URGENCY_LATER, KText::_('DASHBOARD_QUEUE_LABEL_TIP', 'Tip')),
		);

		foreach ($severities as $severity => list($issues, $urgency, $label)) {
			foreach ((array) $issues as $i => $issue) {
				$item = $this->newItem($severity.'-'.(!empty($issue->key) ? $issue->key : $i));
				$item->tab = self::TAB_STORE;
				$item->urgency = $urgency;
				$item->tone = ($severity === 'tip') ? 'info' : (($severity === 'critical') ? 'critical' : 'warning');
				$item->label = $label;
				$item->title = (string) $issue->title;
				$item->detailPart = 'queue_issue';
				$item->detail = (object) array('severity' => $severity, 'issue' => $issue);
				$item->expanded = ($severity === 'critical');
				// The hooks the health list always had (the "Is fixed" button removes its .cb-dash-issue)
				$item->cssClass = 'cb-dash-issue cb-dash-issue--'.$severity;
				if (!empty($issue->fixLink)) {
					$item->actionLabel = (string) $issue->fixLabel;
					$item->actionUrl = (string) $issue->fixLink;
				}
				$items[] = $item;
			}
		}

		return $items;
	}

}
