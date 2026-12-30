<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dashboard's tile for the EUR 10,000 threshold of sales to consumers in other EU countries (ConfigboxOss): this
 * year's sales, the share of the threshold as a bar (a styled <progress>: below 80 % blue, from 80 % yellow, passed red) and what that
 * means, with the way to the One-Stop Shop settings and the VAT reports. Shown for an EU store that has such sales or
 * chose an OSS setting; a store registered for the One-Stop Shop has no use for it, so the tile goes then.
 *
 * Uses $this->ossThreshold (with passedOn / previousPassedOn: the day of the sale that crossed it), $this->ossMode.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
if (!$this->ossThreshold || $this->ossMode === ConfigboxOss::MODE_REGISTERED) {
	return;
}
$status = $this->ossThreshold;
$level = $status->exceeded ? 'danger' : ($status->warn ? 'warning' : 'ok');
$percent = (int) round(min(1, $status->share) * 100);
$money = function($amount) {
	return '€ '.ConfigboxCurrencyHelper::getFormattedInteger(round($amount));
};
$settingsUrl = KLink::getRoute('index.php?option=com_configbox&controller=adminconfig&open=oss_start');
$mayOpenSettings = ConfigboxBackOfficePermissions::canEditSettings();
$previousExceeded = ($status->previous > $status->threshold);
?>
<div class="cb-dash-card cb-dash-oss cb-dash-oss-<?php echo $level;?>" data-cb-dash-oss data-level="<?php echo $level;?>">
	<div class="cb-dash-card-header">
		<h2 class="cb-dash-card-title"><?php echo hsc(sprintf(KText::_('OSS_DASHBOARD_TILE_TITLE', 'EU cross-border sales %s'), $status->year));?></h2>
		<a class="cb-dash-card-more" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminossreport');?>"><?php echo hsc(KText::_('OSS_DASHBOARD_OPEN_REPORT', 'Open the VAT reports'));?></a>
	</div>
	<div class="cb-dash-oss-body">
		<p class="cb-dash-oss-figures">
			<span class="cb-dash-oss-amount"><?php echo hsc($money($status->current));?></span>
			<span class="cb-dash-oss-of text-body-secondary">
				<?php if ($status->exceeded && $status->passedOn !== '') { ?>
					· <span class="cb-dash-oss-passed-on"><?php echo hsc(sprintf(KText::_('OSS_DASHBOARD_PASSED_ON', 'passed on %s'), KenedoTimeHelper::getFormatted($status->passedOn, 'date')));?></span>
				<?php } elseif ($status->exceeded) { ?>
					· <?php echo hsc(KText::_('OSS_DASHBOARD_PASSED', 'threshold passed'));?>
				<?php } else { ?>
					<?php echo hsc(sprintf(KText::_('OSS_DASHBOARD_OF_THRESHOLD', 'of %1$s · %2$s %%'), $money($status->threshold), $percent));?>
				<?php } ?>
			</span>
		</p>
		<progress class="cb-dash-oss-progress" max="100" value="<?php echo $percent;?>" aria-label="<?php echo hsc(sprintf(KText::_('OSS_DASHBOARD_BAR_LABEL_AMOUNT', 'Share of the %s threshold'), ConfigboxOss::getThresholdLabel()));?>"><?php echo $percent;?> %</progress>
		<p class="cb-dash-oss-state">
			<?php if ($status->exceeded) { ?>
				<strong class="cb-dash-oss-state-title"><?php echo hsc(KText::_('OSS_DASHBOARD_THRESHOLD_PASSED', 'Threshold passed.'));?></strong>
				<?php echo hsc(KText::_('OSS_DASHBOARD_EXCEEDED_TEXT', 'From the sale that crossed it, charge the customer\'s country VAT.'));?>
				<?php if ($mayOpenSettings) { ?><a href="<?php echo $settingsUrl;?>"><?php echo hsc(KText::_('OSS_DASHBOARD_TURN_ON', 'Turn on OSS.'));?></a><?php } ?>
			<?php } elseif ($status->warn) { ?>
				<?php echo hsc(KText::_('OSS_DASHBOARD_NEAR_TEXT', 'You are close to the threshold. Once you pass it, the customer\'s country VAT applies -'));?>
				<?php if ($mayOpenSettings) { ?><a href="<?php echo $settingsUrl;?>"><?php } ?><?php echo hsc(KText::_('OSS_DASHBOARD_REGISTER', 'register for OSS.'));?><?php if ($mayOpenSettings) { ?></a><?php } ?>
			<?php } else { ?>
				<?php echo hsc(sprintf(KText::_('OSS_DASHBOARD_BELOW_TEXT', 'Sales to consumers in other EU countries this year. Below %s you may charge your own country\'s VAT.'), $money($status->threshold)));?>
			<?php } ?>
		</p>
		<?php if ($previousExceeded) { ?>
			<?php if ($status->previousPassedOn !== '') { ?>
				<p class="cb-dash-oss-previous text-body-secondary"><?php echo hsc(sprintf(KText::_('OSS_DASHBOARD_PREVIOUS_YEAR_PASSED_ON', 'Last year: %1$s, passed on %2$s - that counts for this year too.'), $money($status->previous), KenedoTimeHelper::getFormatted($status->previousPassedOn, 'date')));?></p>
			<?php } else { ?>
				<p class="cb-dash-oss-previous text-body-secondary"><?php echo hsc(sprintf(KText::_('OSS_DASHBOARD_PREVIOUS_YEAR', 'Last year: %s - passing it then counts for this year too.'), $money($status->previous)));?></p>
			<?php } ?>
		<?php } ?>
	</div>
</div>
