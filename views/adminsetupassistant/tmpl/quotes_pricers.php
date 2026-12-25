<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The quotes step: who prices the quotes that wait - set on "Who handles what", named here.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$rolesStep = isset($this->steps['roles']) ? $this->steps['roles'] : null;
if (!$rolesStep || !in_array(ConfigboxSetupAssistant::ROLE_PRICERS, $rolesStep['roles'], true)) {
	return;
}
$value = ConfigboxSetupAssistant::getRoleRowValue(ConfigboxSetupAssistant::ROLE_PRICERS, '');
$names = array();
foreach ($value['users'] as $userId) {
	$account = ConfigboxBackOfficeAccounts::getAccount($userId);
	$names[] = $account ? $account->name : '#'.$userId;
}
?>
<p class="cb-sa-quotes-pricers">
	<span class="fa fa-user" aria-hidden="true"></span>
	<?php echo KText::_('SETUP_QUOTES_WHO_PRICES', 'Who prices them');?> –
	<strong><?php echo $names ? hsc(implode(', ', $names)) : KText::_('SETUP_QUOTES_NOBODY_YET', 'nobody yet');?></strong>
	– <a href="<?php echo hsc($rolesStep['url']);?>" class="cb-sa-goto-step" data-step-key="roles"><?php echo KText::_('SETUP_QUOTES_SET_IN_ROLES', 'set in Who handles what');?></a>
</p>
