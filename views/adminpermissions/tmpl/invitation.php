<?php
defined('CB_VALID_ENTRY') or die();
/**
 * An invitation that was not accepted yet: send it again, or withdraw it.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
$invitation = $this->invitation;
$titles = array_map(static function($role) { return $role->title; }, $this->roles);
?>
<p class="cb-permissions-back"><a href="<?php echo hsc($this->getUrl('people'));?>"><span aria-hidden="true">‹</span> <?php echo hsc(KText::_('PERMISSIONS_TAB_PEOPLE', 'People'));?></a></p>
<h1 class="cb-permissions-title"><?php echo hsc($invitation->getName());?> <span class="badge <?php echo $invitation->isOpen() ? 'text-bg-secondary' : 'text-bg-warning';?>"><?php echo hsc($this->getInvitationState($invitation));?></span></h1>
<div class="cb-permissions-narrow">
	<dl class="cb-permissions-facts">
		<dt><?php echo hsc(KText::_('PERMISSIONS_EMAIL', 'E-mail'));?></dt><dd><?php echo hsc($invitation->email);?></dd>
		<dt><?php echo hsc(KText::_('PERMISSIONS_TAB_ROLES', 'Roles'));?></dt><dd><?php echo hsc($titles ? implode(', ', $titles) : KText::_('PERMISSIONS_INVITED_NO_ROLES', 'The roles are not there any more'));?></dd>
		<dt><?php echo hsc(KText::_('PERMISSIONS_INVITED_BY', 'Invited by'));?></dt><dd><?php echo hsc($invitation->inviterName.', '.KenedoTimeHelper::getFormatted($invitation->sentAt));?></dd>
		<dt><?php echo hsc(KText::_('PERMISSIONS_INVITED_UNTIL', 'The link works until'));?></dt><dd><?php echo hsc(KenedoTimeHelper::getFormatted($invitation->expiresAt));?></dd>
		<?php if ($invitation->note !== '') { ?><dt><?php echo hsc(KText::_('PERMISSIONS_INVITED_NOTE', 'Note'));?></dt><dd><?php echo nl2br(hsc($invitation->note));?></dd><?php } ?>
	</dl>
	<p class="form-text"><?php echo hsc(KText::_('PERMISSIONS_INVITED_TEXT', 'There is no account yet. It is made when the person accepts the invitation.'));?></p>
	<?php if ($this->mayInvite) { ?>
		<div class="d-flex flex-wrap gap-2">
			<?php foreach (array('resendInvitation' => KText::_('PERMISSIONS_INVITED_AGAIN', 'Send again'), 'withdrawInvitation' => KText::_('PERMISSIONS_INVITED_WITHDRAW', 'Withdraw')) as $task => $label) { ?>
				<form method="post" action="<?php echo hsc($this->getUrl('people'));?>" class="cb-permissions-form" data-task="<?php echo hsc($task);?>">
					<input type="hidden" name="invitation" value="<?php echo (int) $invitation->id;?>" />
					<button type="submit" class="btn <?php echo ($task === 'resendInvitation') ? 'btn-primary' : 'btn-outline-secondary';?> cb-permissions-save" disabled="disabled"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden="hidden"></span><?php echo hsc($label);?></button>
					<div class="alert alert-danger mt-2 cb-permissions-error" role="alert" hidden="hidden"></div>
				</form>
			<?php } ?>
		</div>
	<?php } ?>
</div>
