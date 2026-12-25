<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Where the store stands against the EUR 10,000 threshold for sales to consumers in other EU countries
 * (ConfigboxOss::thresholdStatus()).
 *
 * @var $this ConfigboxViewAdminossreport
 */
$status = $this->threshold;
$modes = ConfigboxOss::getModeChoices();
$level = $status->exceeded ? 'danger' : ($status->warn ? 'warning' : 'ok');
?>
<section class="card cb-ossreport-card cb-ossreport-threshold cb-ossreport-threshold-<?php echo $level;?>" data-cb-oss-threshold data-level="<?php echo $level;?>">
	<div class="card-body">
	<h2 class="cb-ossreport-heading"><?php echo hsc(sprintf(KText::_('OSS_THRESHOLD_TITLE_AMOUNT', '%s threshold'), ConfigboxOss::getThresholdLabel()));?></h2>
	<p class="cb-ossreport-mode">
		<?php echo hsc(sprintf(KText::_('OSS_THRESHOLD_MODE', 'Your setting: %s.'), isset($modes[$this->ossMode]) ? $modes[$this->ossMode] : $this->ossMode));?>
		<a href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminconfig&open=oss_start', false));?>"><?php echo hsc(KText::_('OSS_THRESHOLD_CHANGE_SETTING', 'Change it in Settings'));?></a>
	</p>
	<progress class="cb-ossreport-progress" max="100" value="<?php echo (int) round(min(1, $status->share) * 100);?>" aria-label="<?php echo hsc(sprintf(KText::_('OSS_THRESHOLD_TITLE_AMOUNT', '%s threshold'), ConfigboxOss::getThresholdLabel()));?>"><?php echo (int) round($status->share * 100);?> %</progress>
	<p class="cb-ossreport-threshold-figures">
		<?php echo hsc(sprintf(KText::_('OSS_THRESHOLD_FIGURES', 'Sales to consumers in other EU countries: %1$s this year, %2$s last year (threshold %3$s).'),
			$this->eur($status->current), $this->eur($status->previous), $this->eur($status->threshold)));?>
	</p>
	<?php if ($status->exceeded) { ?>
		<p class="cb-ossreport-threshold-message"><?php echo hsc(KText::_('OSS_THRESHOLD_EXCEEDED', 'The threshold is passed: sales to consumers in other EU countries are taxed at the VAT rate of their country, and you need to declare them in the One-Stop Shop – or register in each country.'));?></p>
	<?php } elseif ($status->warn) { ?>
		<p class="cb-ossreport-threshold-message"><?php echo hsc(KText::_('OSS_THRESHOLD_NEAR', 'You are close to the threshold. Once it is passed, the VAT of the customer\'s country applies – consider registering for the One-Stop Shop now.'));?></p>
	<?php } ?>
	</div>
</section>
