<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\ResetRights;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\SignInHelp;

/**
 * People who cannot sign in any more because their passkey or app is gone, for whoever may reset them.
 */
class ConfigboxDashboardQueueKindSigninhelp extends ConfigboxDashboardQueueKind {

	public function getOrdering() {
		return 15;
	}

	public function getItems() {

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_signin_help')) {
			return array();
		}

		$items = array();

		foreach (Cbx::get(SignInHelp::class)->getForMe() as $request) {
			$item = $this->newItem($request->id);
			$item->tab = self::TAB_ACCOUNTS;
			$item->urgency = self::URGENCY_TODAY;
			$item->tone = $request->isStolen ? 'critical' : 'warning';
			$item->label = KText::_('DASHBOARD_QUEUE_LABEL_SIGNIN_HELP', 'Sign-in');
			$item->meta = self::getAge($request->askedAt);
			$item->title = sprintf(KText::_('SIGNIN_HELP_MAIL_ASKED_SUBJECT', '%s needs help signing in'), Cbx::get(ResetRights::class)->getName($request->accountId));
			$item->subtitle = $request->isStolen ? KText::_('SIGNIN_HELP_STOLEN', 'Device stolen.') : KText::_('SIGNIN_HELP_LOST', 'Device lost, broken or replaced.');
			$item->actionLabel = KText::_('SIGNIN_HELP_ACTION', 'Help');
			$item->actionUrl = Cbx::get(SignInHelp::class)->getResetUrl($request);
			$item->actionPrimary = true;
			$items[] = $item;
		}

		return $items;
	}

}
