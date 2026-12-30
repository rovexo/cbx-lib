<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.162 - Approvals: one model, recipients are accounts, a permission, groups and access levels.
 *
 *   1. The website groups of the store's setup (Sales partners, Direct customers, Approvers, Store
 *      approvers, Store staff, Regional sales managers) where they are missing, their access levels,
 *      and the approvals permission (configbox.approvals on Joomla) for the groups that decide -
 *      ConfigboxSetupGroups::ensureAll(). A group whose parent is missing is left out and the setup
 *      checklist says so.
 *   2. The e-mail lists of the settings (partner_notify_emails, company_request_notify_emails,
 *      agent_notify_emails) become recipients: accounts where an address belongs to one that may
 *      decide, e-mail-only addresses otherwise (ConfigboxApprovalRecipients::importLegacyLists()).
 *   3. The site's accounts go into their groups where it is certain (ConfigboxGroupBackfill).
 *
 * No schema change: everything is kept in the Commerce settings store and the system variables. Every
 * step is idempotent and none of them may freeze the updates - a step that fails is logged and the
 * setup checklist offers it again.
 */

$db = KenedoPlatform::getDb();

$steps = array(
	'groups and access levels' => function() {
		$result = ConfigboxSetupGroups::ensureAll();
		KLog::log('3.8.162: groups made: '.implode(', ', $result['created']).'; parent missing: '.implode(', ', $result['missingParent']).'; levels: '.implode(', ', $result['levels']).'; approvals permission for: '.implode(', ', $result['granted']).'.', 'info');
	},
	'recipients from the e-mail lists' => function() {
		ConfigboxApprovalRecipients::importLegacyLists();
	},
	'accounts into their groups' => function() {
		$report = ConfigboxGroupBackfill::run(false);
		KLog::log('3.8.162: group backfill added '.json_encode($report['added']).', uncertain accounts: '.count($report['uncertain']).'.', 'info');
	},
);

foreach ($steps as $label => $step) {
	try {
		$step();
	}
	catch (Throwable $e) {
		KLog::log('3.8.162: the step "'.$label.'" failed and is left for the setup checklist: '.$e->getMessage(), 'upgrade_errors');
	}
}
