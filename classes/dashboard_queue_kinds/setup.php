<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The store's setup: what is left before the store can sell (today) and what can wait (when you have time), for
 * whoever may change the settings. The row opens to the Store setup card (part `setup`, with its one-click fixes and
 * "Ignore"), which the dashboard view prepares.
 */
class ConfigboxDashboardQueueKindSetup extends ConfigboxDashboardQueueKind {

	public function getOrdering() {
		return 50;
	}

	public function getItems() {

		if (!ConfigboxBackOfficePermissions::canEditSettings()) {
			return array();
		}

		$progress = ConfigboxSetupAssistant::getProgress();
		$requiredLeft = count($progress['requiredLeft']);
		$canWait = count($progress['open']);
		$openChecks = count(array_filter(ConfigboxSetupChecks::getItems(), function($check) { return !$check->ignored; }));

		if ($requiredLeft === 0 && $canWait === 0 && $openChecks === 0) {
			return array();
		}

		$item = $this->newItem('store');
		$item->tab = self::TAB_STORE;
		$item->label = KText::_('SETUP_CHECKS_TITLE', 'Store setup');
		$item->meta = sprintf(KText::_('SETUP_HEADER_DONE', '%1$d of %2$d done'), $progress['done'], $progress['total']);
		$item->count = max(1, $requiredLeft);
		$item->detailPart = 'setup';
		// Open: the checklist's items and their fixes are the work.
		$item->expanded = true;

		$openSteps = array_merge($progress['requiredLeft'], $progress['open']);
		$item->actionLabel = KText::_('SETUP_CARD_CONTINUE', 'Continue setup');
		$item->actionUrl = $openSteps
			? ConfigboxViewAdminsetupassistant::getStepUrl($openSteps[0])
			: KLink::getRoute('index.php?option=com_configbox&controller=adminsetupassistant', false);

		if ($requiredLeft || !$progress['readyToSell']) {
			$item->urgency = self::URGENCY_TODAY;
			$item->tone = 'critical';
			$item->actionPrimary = true;
			if ($requiredLeft === 1) {
				$item->title = KText::_('SETUP_CARD_ONE_BEFORE', '1 thing before you can sell');
			}
			elseif ($requiredLeft > 1) {
				$item->title = sprintf(KText::_('SETUP_CARD_MANY_BEFORE', '%d things before you can sell'), $requiredLeft);
			}
			else {
				$item->title = KText::_('SETUP_CARD_NOT_STARTED', 'Not set up yet');
			}
			// Only the licence left: orders work without one, only the add-ons wait for it
			$item->subtitle = ($requiredLeft && !array_diff($progress['requiredLeft'], array('licence')))
				? KText::_('DASHBOARD_QUEUE_SETUP_SUB_LICENCE', 'Orders work without it – the add-ons (sales partner portal, AI, bill of materials) need the licence')
				: KText::_('DASHBOARD_QUEUE_SETUP_SUB', 'Customers cannot order until this is done');
		}
		else {
			$item->urgency = self::URGENCY_LATER;
			$item->tone = 'info';
			$item->meta = '';
			$item->title = sprintf(KText::_('SETUP_CARD_READY', 'Ready to sell · %1$d of %2$d done · %3$d can wait'), $progress['done'], $progress['total'], $canWait);
			$item->subtitle = ($openChecks === 1)
				? KText::_('DASHBOARD_QUEUE_SETUP_ONE_CHECK', '1 thing is worth a look')
				: sprintf(KText::_('DASHBOARD_QUEUE_SETUP_CHECKS', '%d things are worth a look'), $openChecks);
		}

		return array($item);
	}

}
