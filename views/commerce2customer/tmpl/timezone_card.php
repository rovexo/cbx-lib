<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Your time zone" - the signed-in person's own zone, in the customer area (Addresses) and the partner area
 * (Company). Shared by both views; they set $this->urlSaveTimeZone and $this->ownTimeZone.
 *
 * @var $this ConfigboxViewCommerce2customer|ConfigboxViewCommerce2partner
 */
$effective = KenedoTimeHelper::getOutputTimeZoneName();
?>
<form method="post" action="<?php echo hsc($this->urlSaveTimeZone);?>" class="c2p-card c2p-form commerce2-timezone-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('timezone');?>>
	<h2><?php echo KText::_('TIMEZONE_CARD_TITLE', 'Your time zone');?></h2>
	<p class="c2p-muted c2p-form-intro commerce2-timezone-intro"><?php echo KText::_('TIMEZONE_CARD_INTRO', 'Dates and times in the shop, in e-mails and in documents to you are shown in this time zone.');?></p>

	<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<div class="c2p-grid">
		<div class="c2p-field c2p-col-12 c2p-field-timezone">
			<label for="commerce2-timezone"><?php echo KText::_('TIMEZONE_FIELD_LABEL', 'Time zone');?></label>
			<?php echo ConfigboxTimeZoneHelper::getSelectHtml('timezone', 'commerce2-timezone', ConfigboxTimeZoneHelper::isValid($this->ownTimeZone) ? $this->ownTimeZone : '', 'chosen-dropdown', true);?>
			<div class="c2p-muted commerce2-timezone-now"><?php echo hsc(sprintf(KText::_('TIMEZONE_CARD_NOW', 'Now: %s'), KenedoTimeHelper::getFormattedIn('now', '', $effective, true)));?></div>
		</div>
	</div>
	<div class="c2p-form-actions">
		<button type="submit" class="btn btn-primary commerce2-timezone-save">
			<span class="c2p-spinner" aria-hidden="true"></span>
			<?php echo KText::_('Save');?>
		</button>
	</div>
</form>
