<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A list of user accounts with Add (a searchable picker of the site's accounts) and Remove - the lists
 * of Settings › Approvals (approvalrecipients) and People who price quotes (quotepricers).
 *
 * Included by those templates with:
 *   $accountListIds       int[]|string[] the accounts listed now
 *   $accountListInput     string         the name each listed account posts as (`...[]`)
 *   $accountListLabel     string         what the list is (for the picker's label)
 *   $accountListEmpty     string         what an empty list says
 *   $accountListDomId     string         a unique id
 *   $accountListBackOfficeHint bool       optional: the people work in the back office (the recommendations'):
 *                                        its users are offered (ConfigboxBackOfficeAccounts), and accounts
 *                                        that cannot open it are marked
 *
 * Adding and removing change the form only (assets/javascript/properties/accountList.js); Save writes.
 */

$accountListPickerId = $accountListDomId.'-add';
$accountListRemove = KText::_('ACCOUNT_LIST_REMOVE', 'Remove');
$accountListBackOfficeHint = !empty($accountListBackOfficeHint);
// Where the back office has users of its own (Magento), only those can be named
$accountListStaffOnly = ConfigboxBackOfficeAccounts::areSeparate();
$accountListSearchUrl = ($accountListBackOfficeHint || $accountListStaffOnly) ? ConfigboxBackOfficeAccounts::getSearchUrl() : KLink::getRoute('index.php?option=com_configbox&controller=adminpicker&task=accounts&output_mode=view_only', false);
?>
<div class="cb-account-list" id="<?php echo hsc($accountListDomId);?>" data-input-name="<?php echo hsc($accountListInput);?>" data-text-remove="<?php echo hsc($accountListRemove);?>">

	<ul class="list-group cb-account-list-items" aria-label="<?php echo hsc($accountListLabel);?>">
		<?php foreach ($accountListIds as $accountListUserId) {
			$accountListAccount = ($accountListBackOfficeHint || $accountListStaffOnly) ? ConfigboxBackOfficeAccounts::getAccount($accountListUserId) : ConfigboxApprovalRecipients::getAccount($accountListUserId);
			$accountListName = $accountListAccount ? ($accountListAccount->name !== '' ? $accountListAccount->name : $accountListAccount->email) : sprintf(KText::_('ACCOUNT_LIST_GONE', 'Account %s - no longer on the website'), $accountListUserId);
			?>
			<li class="list-group-item cb-account-list-item" data-id="<?php echo hsc($accountListUserId);?>">
				<input type="hidden" name="<?php echo hsc($accountListInput);?>" value="<?php echo hsc($accountListUserId);?>" />
				<span class="cb-account-list-who">
					<span class="cb-account-list-name"><?php echo hsc($accountListName);?></span>
					<?php if ($accountListAccount && $accountListAccount->email !== '' && $accountListAccount->name !== '') { ?>
						<span class="cb-account-list-email"><?php echo hsc($accountListAccount->email);?></span>
					<?php } ?>
					<?php if (($accountListBackOfficeHint || $accountListStaffOnly) && $accountListAccount && !$accountListAccount->blocked && !ConfigboxBackOfficeAccounts::canOpenBackOffice($accountListAccount->id)) { ?>
						<span class="badge text-bg-warning cb-account-list-no-backoffice" title="<?php echo hsc(KText::_('ACCOUNT_LIST_NO_BACKOFFICE_HINT', 'The e-mails link to the back office, and this account cannot sign in there. Give it back-office access, or pick somebody who has it.'));?>"><?php echo KText::_('ACCOUNT_LIST_NO_BACKOFFICE', 'Cannot open the back office');?></span>
					<?php } ?>
					<?php if ($accountListAccount && $accountListAccount->blocked) { ?>
						<span class="badge text-bg-warning cb-account-list-blocked"><?php echo KText::_('ACCOUNT_LIST_BLOCKED', 'Blocked - gets no e-mail');?></span>
					<?php } ?>
				</span>
				<button type="button" class="btn btn-sm btn-outline-danger cb-account-list-remove" aria-label="<?php echo hsc($accountListRemove.': '.$accountListName);?>">
					<span class="fa fa-times" aria-hidden="true"></span> <?php echo hsc($accountListRemove);?>
				</button>
			</li>
		<?php } ?>
	</ul>

	<p class="form-text cb-account-list-empty"<?php echo $accountListIds ? ' hidden' : '';?>><?php echo hsc($accountListEmpty);?></p>

	<div class="input-group input-group-sm cb-account-list-add">
		<label class="input-group-text" for="<?php echo hsc($accountListPickerId);?>"><span class="fa fa-user-plus me-1" aria-hidden="true"></span><?php echo KText::_('ACCOUNT_LIST_ADD', 'Add');?></label>
		<select class="form-select cb-account-list-picker" id="<?php echo hsc($accountListPickerId);?>" data-picker-search-url="<?php echo hsc($accountListSearchUrl);?>" data-picker-min-chars="0" placeholder="<?php echo hsc(KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address'));?>">
			<option value=""><?php echo KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address');?></option>
		</select>
	</div>

	<?php if ($accountListStaffOnly && !$accountListBackOfficeHint) { ?>
		<p class="form-text"><?php echo hsc(ConfigboxBackOfficeAccounts::getOfferedNote());?></p>
	<?php } ?>

</div>
