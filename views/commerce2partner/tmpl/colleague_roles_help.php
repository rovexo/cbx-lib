<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Partner */
?>
<ul class="c2p-muted c2p-role-help commerce2-partner-role-help">
	<li><strong><?php echo hsc($this->roles[ConfigboxCommerce2PartnerTeam::ROLE_EMPLOYEE]);?></strong> - <?php echo ($this->employeeVisibility === ConfigboxCommerce2PartnerTeam::VISIBILITY_OWN)
		? KText::_('PARTNER_TEAM_ROLE_EMPLOYEE_HELP_OWN', 'raises quotes and orders for the customers of the company and sees the ones they raised themselves.')
		: KText::_('PARTNER_TEAM_ROLE_EMPLOYEE_HELP_ALL', 'raises quotes and orders for the customers of the company and sees all of them.');?></li>
	<li><strong><?php echo hsc($this->roles[ConfigboxCommerce2PartnerTeam::ROLE_SUPERVISOR]);?></strong> - <?php echo KText::_('PARTNER_TEAM_ROLE_SUPERVISOR_HELP', 'sees all quotes and orders of the company, invites colleagues, changes their roles, suspends and removes accounts.');?></li>
</ul>
