<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The EU tax step, above "When VIES cannot be reached": the store's own VAT ID with the last VIES answer for it
 * ($this->euTax). It is asked in "Your business" (Store information where the platform has no such step, businessPlace) - "Change" goes there (businessUrl). VIES gives a check of a customer's VAT ID a reference number only when it goes with it.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$euTax = $this->euTax;
$badges = array(
	'valid' => array('success', KText::_('SETUP_ASSISTANT_VATID_CONFIRMED', 'Confirmed by VIES')),
	'invalid' => array('danger', KText::_('SETUP_ASSISTANT_VATID_INVALID', 'Not confirmed by VIES')),
	'unchecked' => array('secondary', KText::_('SETUP_ASSISTANT_VATID_UNCHECKED', 'Not checked by VIES yet')),
);
?>
<div class="cb-sa-vatid" data-cb-sa-vatid="<?php echo hsc($euTax['vatState']);?>">
	<div class="cb-sa-vatid-label"><?php echo hsc(KText::_('SETUP_ASSISTANT_VATID_LABEL', 'Your VAT ID'));?></div>
	<?php if ($euTax['vatId'] === '') { ?>
		<p class="cb-sa-vatid-line">
			<?php echo hsc(KText::_('SETUP_ASSISTANT_VATID_NONE', 'Not entered yet.'));?>
			<a class="btn btn-sm btn-outline-primary cb-sa-vatid-change" href="<?php echo hsc($euTax['businessUrl']);?>"><?php echo hsc(sprintf(KText::_('SETUP_VATID_ADD_IN', 'Add it in “%s”'), $euTax['businessPlace']));?></a>
		</p>
	<?php } else { $badge = $badges[$euTax['vatState']]; ?>
		<p class="cb-sa-vatid-line">
			<span class="cb-sa-vatid-value"><?php echo hsc($euTax['vatId']);?></span>
			<span class="badge text-bg-<?php echo $badge[0];?> cb-sa-vatid-badge"<?php if ($euTax['vatCheckedAt'] !== '') { ?> title="<?php echo hsc($euTax['vatCheckedAt']);?>"<?php } ?>><?php echo hsc($badge[1]);?></span>
		</p>
		<p class="form-text cb-sa-vatid-from"><?php echo hsc(sprintf(KText::_('SETUP_ASSISTANT_COUNTRY_FROM_PLACE', 'From “%s”.'), $euTax['businessPlace']));?> <a class="cb-sa-vatid-change" href="<?php echo hsc($euTax['businessUrl']);?>"><?php echo KText::_('SETUP_CHANGE', 'Change');?><span class="visually-hidden"> – <?php echo hsc(KText::_('SETUP_ASSISTANT_VATID_LABEL', 'Your VAT ID'));?></span></a></p>
	<?php } ?>
</div>
