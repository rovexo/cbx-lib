<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The account page's ways on: "Account security" (password, authenticator app, backup codes, passkeys, your data) -
 * "Your account" (password, your data) where the platform has no second step or passkeys - and
 * "AI agents" (what an assistant can do here and how to connect one). Each only where it applies.
 * @var $this ConfigboxViewUser
 */
$user = ConfigboxUserHelper::getUser();
$showSecurity = ($user && (int) $user->is_temporary === 0 && !empty($user->platform_user_id) && ConfigboxAccountSecurity::isAccountPageOffered());
$securityAvailable = ConfigboxAccountSecurity::isAvailable();
$showAgents = ($user && (int) $user->is_temporary === 0 && ConfigboxAgentAccess::isSwitchedOn());
if (!$showSecurity && !$showAgents) {
	return;
}
?>
<ul class="cb-account-links">
	<?php if ($showSecurity) { ?>
		<li class="account-security-link-wrapper">
			<a class="cb-account-link account-security-link" href="<?php echo ConfigboxAccountSecurity::getPageUrl();?>">
				<span class="cb-account-link-text">
					<?php if ($securityAvailable) { ?>
						<span class="cb-account-link-title"><?php echo KText::_('ACCOUNT_SECURITY_TITLE', 'Account security');?></span>
						<span class="cb-account-link-note account-security-link-note"><?php echo KText::_('ACCOUNT_SECURITY_LINK_NOTE', 'Password, authenticator app, backup codes and passkeys.');?></span>
					<?php } else { ?>
						<span class="cb-account-link-title"><?php echo KText::_('ACCOUNT_PLAIN_TITLE', 'Your account');?></span>
						<span class="cb-account-link-note account-security-link-note"><?php echo KText::_('ACCOUNT_PLAIN_LINK_NOTE', 'Your password and a copy of your data.');?></span>
					<?php } ?>
				</span>
				<?php echo ConfigboxStorefrontIconHelper::get('chevron-right');?>
			</a>
		</li>
	<?php } ?>
	<?php if ($showAgents) { ?>
		<li class="agent-access-link-wrapper">
			<a class="cb-account-link agent-access-link" href="<?php echo KLink::getRoute(ConfigboxAgentAccess::getPageLink(), false);?>">
				<span class="cb-account-link-text">
					<span class="cb-account-link-title"><?php echo KText::_('AGENT_ACCOUNT_LINK', 'Use an AI assistant with your account');?></span>
					<span class="cb-account-link-note agent-access-link-note"><?php echo KText::_('AGENT_ACCOUNT_LINK_NOTE', 'How to connect one, and what it may do.');?></span>
				</span>
				<?php echo ConfigboxStorefrontIconHelper::get('chevron-right');?>
			</a>
		</li>
	<?php } ?>
</ul>
