<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The EU tax step, under the One-Stop Shop question: this year's sales to consumers in other EU countries against the
 * EUR 10,000 threshold (ConfigboxOss::thresholdStatus(), prepared in $this->euTax). Nothing while OSS is switched off.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$euTax = $this->euTax;
if (empty($euTax['threshold'])) {
	return;
}
$status = $euTax['threshold'];
$level = $status->exceeded ? 'exceeded' : ($status->warn ? 'near' : 'below');
?>
<div class="cb-sa-threshold cb-sa-threshold--<?php echo $level;?>" data-cb-sa-threshold="<?php echo $level;?>">
	<p class="cb-sa-threshold-figures"><?php echo hsc(sprintf(KText::_('SETUP_ASSISTANT_OSS_SO_FAR', 'This year so far: %1$s of %2$s'), $euTax['current'], $euTax['limit']));?></p>
	<progress class="cb-sa-threshold-bar" max="100" value="<?php echo (int) $euTax['percent'];?>" aria-label="<?php echo hsc(sprintf(KText::_('SETUP_ASSISTANT_OSS_SO_FAR_LABEL_AMOUNT', 'Sales to consumers in other EU countries this year, against the %s threshold'), ConfigboxOss::getThresholdLabel()));?>"><?php echo (int) $euTax['percent'];?> %</progress>
	<p class="cb-sa-threshold-what"><?php echo hsc(KText::_('SETUP_ASSISTANT_OSS_SO_FAR_WHAT', 'to consumers in other EU countries'));?></p>
</div>
