<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The sales partners step: the partners whose quotes are priced but who have no order pricing, so they cannot order
 * from the cart - a warning with their names and "Let them order from the cart", which asks first (configbox/
 * setupAssistant, confirmPartnerFix). Each name opens the partner's record in a dialog. After the fix the box follows
 * the answer's plan (updatePartnersFix): the partners still left, or gone when none is.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
if (!$this->partnerFixPlan) {
	return;
}
$count = count($this->partnerFixPlan);
?>
<div class="alert alert-warning cb-sa-partners-fix" role="status" data-text-one="<?php echo hsc(KText::_('SETUP_PARTNER_FIX_HEAD_ONE', '1 sales partner cannot order from the cart'));?>" data-text-many="<?php echo hsc(KText::_('SETUP_PARTNER_FIX_HEAD_MANY', '%d sales partners cannot order from the cart'));?>">
	<p class="cb-sa-partners-fix-title"><?php echo hsc(($count === 1) ? KText::_('SETUP_PARTNER_FIX_HEAD_ONE', '1 sales partner cannot order from the cart') : sprintf(KText::_('SETUP_PARTNER_FIX_HEAD_MANY', '%d sales partners cannot order from the cart'), $count));?></p>
	<p class="cb-sa-partners-fix-text">
		<span class="cb-sa-partners-fix-names"><?php foreach (array_values($this->partnerFixPlan) as $index => $entry) { ?><?php echo ($index > 0) ? ', ' : '';?><button type="button" class="btn btn-link cb-sa-partner-edit" data-partner-id="<?php echo (int) $entry['id'];?>"><?php echo hsc($entry['name']);?></button><?php } ?></span>
		– <?php echo KText::_('SETUP_PARTNER_FIX_WHY', 'their quotes are priced, but they have no order pricing.');?>
	</p>
	<?php if ($this->mayAct && $this->hasFixablePartners()) { ?>
		<button type="button" class="btn btn-outline-secondary btn-sm cb-sa-partner-fix">
			<span class="cb-sa-idle"><?php echo KText::_('SETUP_PARTNER_FIX_BUTTON', 'Let them order from the cart');?></span>
			<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHECK_WORKING_ELLIPSIS', 'Working…');?></span>
		</button>
	<?php } ?>
</div>
