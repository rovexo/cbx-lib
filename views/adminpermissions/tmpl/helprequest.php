<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What somebody asked for at sign-in, or the reset they have not used yet. Nothing when there is neither.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
if (!$this->helpRequest) {
	return;
}
$facts = $this->getHelpFacts();
?>
<div class="cb-permissions-card cb-permissions-help">
	<p><strong><?php echo hsc($facts['title']);?></strong><br /><?php echo hsc($facts['text']);?></p>
	<?php if ($this->passwordChanged) { ?><p class="alert alert-warning mb-0"><?php echo hsc(KText::_('SIGNIN_HELP_PASSWORD_CHANGED', 'Careful: the password of this account was changed in the last 24 hours.'));?></p><?php } ?>
</div>
