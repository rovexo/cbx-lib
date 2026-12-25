<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Tax exemption certificates that ran out in the last 30 days (today - tax is charged again) or run out within 30 days
 * (this week), for whoever may open the certificates.
 */
class ConfigboxDashboardQueueKindTaxexemptions extends ConfigboxDashboardQueueKind {

	public function getOrdering() {
		return 70;
	}

	public function getItems() {

		if (!ConfigboxTaxReport::isOffered() || !ConfigboxUpdateHelper::tableExists('#__cbx_tax_exemption') || !ConfigboxBackOfficePermissions::mayOpenController('admintaxexemptions')) {
			return array();
		}

		$rows = array('expired' => array(), 'expiring' => array());

		foreach (ConfigboxTaxExemption::getExpiring() as $exemption) {
			if ($exemption->customer_name !== null && trim($exemption->customer_name) !== '') {
				$holder = trim($exemption->customer_name);
			}
			elseif (!empty($exemption->customer_id)) {
				$holder = sprintf(KText::_('TAX_EXEMPTION_DASHBOARD_CUSTOMER_ID', 'Customer %s'), (int) $exemption->customer_id);
			}
			else {
				$holder = sprintf(KText::_('TAX_EXEMPTION_DASHBOARD_GROUP', 'Group: %s'), (string) $exemption->group_name);
			}
			$rows[$exemption->expired ? 'expired' : 'expiring'][] = (object) array(
				'title'     => $holder,
				'subtitle'  => (string) $exemption->certificate_number,
				'meta'      => KenedoTimeHelper::getFormattedOnly($exemption->expires_on, 'date'),
				'url'       => KLink::getRoute('index.php?option=com_configbox&controller=admintaxexemptions&task=edit&id='.(int) $exemption->id),
				'linkLabel' => KText::_('DASHBOARD_QUEUE_ACTION_OPEN', 'Open'),
			);
		}

		$items = array();
		$listUrl = KLink::getRoute('index.php?option=com_configbox&controller=admintaxexemptions', false);

		foreach ($rows as $state => $list) {

			if (!$list) {
				continue;
			}

			$item = $this->newItem($state);
			$item->tab = self::TAB_SALES;
			$item->urgency = ($state === 'expired') ? self::URGENCY_TODAY : self::URGENCY_WEEK;
			$item->tone = ($state === 'expired') ? 'critical' : 'warning';
			$item->label = KText::_('DASHBOARD_QUEUE_LABEL_TAX_EXEMPTIONS', 'Tax exemptions');
			if ($state === 'expired') {
				$item->title = (count($list) === 1)
					? KText::_('TAX_EXEMPTION_DASH_EXPIRED_HEADING_ONE', '1 tax exemption has expired')
					: sprintf(KText::_('TAX_EXEMPTION_DASH_EXPIRED_HEADING_MANY', '%s tax exemptions have expired'), count($list));
			}
			else {
				$item->title = (count($list) === 1)
					? KText::_('TAX_EXEMPTION_DASH_EXPIRING_ONE', '1 tax exemption expires within 30 days')
					: sprintf(KText::_('TAX_EXEMPTION_DASH_EXPIRING_MANY', '%s tax exemptions expire within 30 days'), count($list));
			}
			$item->subtitle = implode(', ', array_map(function($row) { return $row->title; }, array_slice($list, 0, 3)));
			$item->count = count($list);
			$item->actionLabel = KText::_('DASHBOARD_QUEUE_ACTION_SEE', 'See them');
			$item->actionUrl = $listUrl;
			$item->detailPart = 'queue_list';
			$item->detail = $list;
			$items[] = $item;
		}

		return $items;
	}

}
