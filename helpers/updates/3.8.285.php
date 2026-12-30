<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.285 - Approvals are decided by user accounts only.
 *
 *   Martin: "I want to see a list in which one can add/remove users. [...] Drop the inputs for plain
 *   emails; let it all be about user accounts."
 *
 *   The recipients of Settings › Approvals (`approval_recipients`) named accounts, website groups and
 *   e-mail addresses of people without an account. Now they name accounts only, and being listed is
 *   what lets an account decide (ConfigboxApprovals::mayDecideStore()):
 *
 *   1. An e-mail address that belongs to an account of the site becomes that account.
 *   2. A website group becomes its members who could decide approvals - exactly who was told before
 *      (not every member: a group like Registered would list every customer).
 *   3. An address of nobody (or of a blocked account) is dropped and logged.
 *   4. Everybody listed is put into the website group for approvers (Store approvers), which shows them
 *      the Approvals menu item.
 *
 *   What was converted and dropped is shown once in Settings › Approvals
 *   (ConfigboxApprovalRecipients::convertToAccountsOnly(), getConversionNotice()).
 *
 * No schema change: the setting lives in the Commerce settings store. Idempotent - a setting without
 * groups and addresses is left alone. A failure is logged and does not freeze the updates; the setting
 * then keeps its old rows, which are read as accounts only.
 */

try {
	if (ConfigboxUpdateHelper::tableExists('#__cbx_commerce2_sysvar')) {
		ConfigboxCommerce2Settings::flushCache();
		ConfigboxApprovalRecipients::flushCache();
		$result = ConfigboxApprovalRecipients::convertToAccountsOnly();
		KLog::log('3.8.285: approval recipients converted to accounts: '.count($result['converted']).', addresses dropped: '.implode(', ', $result['dropped']).'.', 'info');
	}
}
catch (Throwable $e) {
	KLog::log('3.8.285: moving the approval recipients to accounts failed: '.$e->getMessage(), 'upgrade_errors');
}
