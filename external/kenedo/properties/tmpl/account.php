<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyAccount
 *
 * One account, searchable over every account of the site (admin.js makes any select with
 * data-picker-search-url a remote Tom Select). The chosen account is rendered as the selected option,
 * so the field shows it before anything is typed.
 */

$name = $this->propertyName;
$value = !empty($this->data->{$name}) ? (int) $this->data->{$name} : 0;
$worksInBackOffice = (bool) $this->getPropertyDefinition('backOfficeHint');
$account = $value ? KenedoPropertyAccount::getPickedAccount($value, $worksInBackOffice) : null;
$searchUrl = $worksInBackOffice ? ConfigboxBackOfficeAccounts::getSearchUrl() : KLink::getRoute('index.php?option=com_configbox&controller=adminpicker&task=accounts&output_mode=view_only', false);
$nobody = $this->getPropertyDefinition('defaultlabel', KText::_('ACCOUNT_PICK_NOBODY', 'Nobody'));
$offeredNote = $worksInBackOffice ? ConfigboxBackOfficeAccounts::getOfferedNote() : '';
?>
<div class="cb-account-pick">
	<select class="form-select cb-account-pick-select" name="<?php echo hsc($name);?>" id="<?php echo hsc($name);?>" data-picker-search-url="<?php echo hsc($searchUrl);?>" data-picker-min-chars="0" placeholder="<?php echo hsc(KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address'));?>">
		<option value="0"<?php echo $value ? '' : ' selected';?>><?php echo hsc($nobody);?></option>
		<?php if ($value) { ?>
			<option value="<?php echo $value;?>" selected><?php echo hsc($account ? ConfigboxApprovalRecipients::getAccountLabel($account) : sprintf(KText::_('ACCOUNT_LIST_GONE', 'Account %s - no longer on the website'), $value));?></option>
		<?php } ?>
	</select>
	<?php if ($account && $account->blocked) { ?>
		<span class="badge text-bg-warning mt-1"><?php echo KText::_('ACCOUNT_LIST_BLOCKED', 'Blocked - gets no e-mail');?></span>
	<?php } elseif ($account && $worksInBackOffice && !ConfigboxBackOfficeAccounts::canOpenBackOffice($account->id)) { ?>
		<span class="badge text-bg-warning mt-1 cb-account-list-no-backoffice" title="<?php echo hsc(KText::_('ACCOUNT_LIST_NO_BACKOFFICE_HINT', 'The e-mails link to the back office, and this account cannot sign in there. Give it back-office access, or pick somebody who has it.'));?>"><?php echo KText::_('ACCOUNT_LIST_NO_BACKOFFICE', 'Cannot open the back office');?></span>
	<?php } ?>
	<?php if ($offeredNote !== '') { ?>
		<p class="form-text"><?php echo hsc($offeredNote);?></p>
	<?php } ?>
</div>
