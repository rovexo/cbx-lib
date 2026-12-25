<?php
defined('CB_VALID_ENTRY') or die();
/**
 * For somebody who may look but not change the settings: every step can be read, nothing stored.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
if ($this->mayAct) {
	return;
}
?>
<div class="alert alert-info cb-sa-readonly" role="note">
	<span class="fa fa-lock" aria-hidden="true"></span>
	<?php echo KText::_('SETUP_READONLY', 'Only somebody who may change the settings can do this. You can look at every step.');?>
</div>
