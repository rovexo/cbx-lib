<?php
defined('CB_VALID_ENTRY') or die();
/**
 * In place of the list while the store has no carrier: what one is good for, and "Add a carrier".
 * Override alone: templates/admincarrieraccounts/listempty.php.
 *
 * @var $this ConfigboxViewAdmincarrieraccounts
 */
if ($this->listEmptyFiltered) {
	echo KenedoViewHelper::getEmptyListHtml(true, $this->listEmptyResetUrl);
	return;
}
?>
<div class="card cb-carriers-empty">
	<div class="card-body">
		<h2 class="h5"><?php echo hsc(KText::_('CBX_CARRIERS_EMPTY_TITLE', 'Show what shipping really costs'));?></h2>
		<p><?php echo hsc(KText::_('CBX_CARRIERS_EMPTY_TEXT', 'Connect your account with a carrier. Buyers then see its prices for their address, and you see where every parcel is. Your own shipping methods stay.'));?></p>
		<a class="btn btn-primary" href="<?php echo hsc($this->urlAdd);?>"><?php echo hsc(KText::_('CBX_CARRIERS_ADD', 'Add a carrier'));?></a>
	</div>
</div>
