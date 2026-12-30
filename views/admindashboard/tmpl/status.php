<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Your store" at the foot of the dashboard: the state of things in one line - setup and health (for who may change the
 * settings; their work is in the queue), the licence, the fullest server meter, the catalog - then whether an update
 * is out (filled by configbox/dashboard), and, folded, the server meters and the news.
 *
 * Hooks: .cb-dash-store, .cb-dash-store-chip[data-status], .cb-dash-update, .cb-dash-system, .cb-dash-news.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
$healthCount = count($this->criticalIssues) + count($this->issues) + count($this->performanceTips);
$topStat = null;
foreach ($this->currentStats as $stat) {
	if ($topStat === null || $stat->percentageUsed > $topStat->percentageUsed) {
		$topStat = $stat;
	}
}
$level = function($percent) {
	return ($percent >= 90) ? 'warning' : (($percent >= 70) ? 'info' : 'ok');
};
?>
<footer class="cb-dash-store" aria-labelledby="cb-dash-store-title">
	<h2 class="cb-dash-store-title" id="cb-dash-store-title"><?php echo KText::_('DASHBOARD_STATUS_TITLE', 'Your store');?></h2>
	<ul class="cb-dash-store-chips">
		<?php if ($this->setupMayAct) { ?>
			<li><a class="cb-dash-store-chip cb-dash-store-chip--<?php echo $this->setupProgress['readyToSell'] ? 'ok' : 'warning';?>" data-status="setup" href="<?php echo hsc($this->urlSetupContinue);?>">
				<span class="cb-dash-store-dot" aria-hidden="true"></span><?php echo KText::_('SETUP_CHECKS_TITLE', 'Store setup');?> · <?php echo hsc(sprintf(KText::_('SETUP_HEADER_DONE', '%1$d of %2$d done'), $this->setupProgress['done'], $this->setupProgress['total']));?>
			</a></li>
			<li><a class="cb-dash-store-chip cb-dash-store-chip--<?php echo count($this->criticalIssues) ? 'critical' : ($healthCount ? 'info' : 'ok');?>" data-status="health" href="#cb-dash-queue-title">
				<span class="cb-dash-store-dot" aria-hidden="true"></span><?php echo KText::_('Health');?> · <?php echo $healthCount ? hsc(sprintf(KText::_('DASHBOARD_STATUS_HEALTH', '%d to look at'), $healthCount)) : KText::_('All checks passed.');?>
			</a></li>
		<?php } ?>
		<?php if ($this->licenseKey || ConfigboxLicense::isEnforced()) { ?>
			<li><a class="cb-dash-store-chip cb-dash-license" data-status="licence" <?php if (ConfigboxBackOfficePermissions::mayOpenController('adminlicense')) { ?>href="<?php echo hsc(ConfigboxLicense::getLicenceScreenLink());?>"<?php } ?>>
				<?php echo KText::_('DASHBOARD_STATUS_LICENCE', 'Licence');?>
				<span class="badge <?php echo hsc(ConfigboxViewAdminLicense::getStateBadge(ConfigboxLicense::getState()));?> cb-dash-license-state"><?php echo hsc(ConfigboxViewAdminLicense::getStateLabel(ConfigboxLicense::getState()));?></span>
				<span class="badge text-bg-secondary cb-dash-license-role"><?php echo hsc(ConfigboxViewAdminLicense::getDomainRoleLabel(ConfigboxLicense::getDomainRole()));?></span>
			</a></li>
		<?php } ?>
		<?php if ($topStat) { ?>
			<li><span class="cb-dash-store-chip cb-dash-store-chip--<?php echo $level($topStat->percentageUsed);?>" data-status="server">
				<span class="cb-dash-store-dot" aria-hidden="true"></span><?php echo hsc($topStat->title);?> · <?php echo (int) round($topStat->percentageUsed);?> %
			</span></li>
		<?php } ?>
		<?php if ($this->mayOpenCatalog) { ?>
		<li><a class="cb-dash-store-chip" data-status="catalog" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminproducts');?>">
			<?php echo (int) $this->catalogCounts->products;?> <?php echo KText::_('Products');?> · <?php echo (int) $this->catalogCounts->questions;?> <?php echo KText::_('Questions');?> · <?php echo (int) $this->catalogCounts->calculations;?> <?php echo KText::_('Calculations');?>
		</a></li>
		<?php } ?>
	</ul>

	<div class="cb-dash-update">
		<p class="cb-dash-update-checking"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> <span class="text"><?php echo KText::_('Checking for updates');?></span></p>
		<p class="cb-dash-update-patchlevel"><span class="fa fa-exclamation-triangle" aria-hidden="true"></span> <?php echo KText::sprintf('A minor update to version %s was released. Currently installed version is %s.','<span class="cb-dash-version-patchlevel"></span>', hsc($this->configboxVersion));?> <a class="kenedo-new-tab cb-dash-update-link"><?php echo KText::_('Update');?></a></p>
		<p class="cb-dash-update-major"><span class="fa fa-exclamation-triangle" aria-hidden="true"></span> <?php echo KText::sprintf('A major update to version %s was released. Currently installed version is %s.','<span class="cb-dash-version-major"></span>', hsc($this->configboxVersion))?> <a class="kenedo-new-tab cb-dash-update-link"><?php echo KText::_('Update');?></a></p>
		<p class="cb-dash-update-none"><span class="fa fa-check-circle" aria-hidden="true"></span> <?php echo KText::sprintf('You are using the latest version of CBX');?> (<?php echo hsc($this->configboxVersion);?>).</p>
	</div>

	<div class="cb-dash-folds">
		<?php if (count($this->currentStats)) { ?>
			<details class="cb-dash-fold cb-dash-system">
				<summary><span class="fa fa-chevron-right cb-dash-chevron" aria-hidden="true"></span> <?php echo KText::_('System');?></summary>
				<div class="cb-dash-meters">
					<?php foreach ($this->currentStats as $stat) {
						$meterLevel = ($stat->percentageUsed >= 90) ? 'high' : (($stat->percentageUsed >= 70) ? 'mid' : 'low');
						?>
						<div class="cb-dash-meter">
							<div class="cb-dash-meter-header">
								<span class="cb-dash-meter-title"><?php echo hsc($stat->title);?></span>
								<span class="cb-dash-meter-figures"><?php echo KText::sprintf('%s%s of %s%s (%s%%)', $stat->used, $stat->unit, $stat->total, $stat->unit, $stat->percentageUsed);?></span>
							</div>
							<div class="cb-dash-meter-track">
								<div class="cb-dash-meter-fill cb-dash-meter-fill--<?php echo $meterLevel;?>" style="width:<?php echo min(100, max(0, (float)$stat->percentageUsed));?>%"></div>
							</div>
						</div>
					<?php } ?>
				</div>
				<p class="cb-dash-system-links"><a class="kenedo-new-tab" href="https://docs.cbx-configurator.com"><span class="fa fa-book" aria-hidden="true"></span> <?php echo KText::_('Online Manual');?></a></p>
			</details>
		<?php } ?>
		<details class="cb-dash-fold cb-dash-news" data-text-failed="<?php echo hsc(KText::_('DASHBOARD_NEWS_FAILED', 'The news cannot be loaded right now.'));?>" data-text-more="<?php echo hsc(KText::_('DASHBOARD_NEWS_SHOW_OLDER'));?>" data-text-less="<?php echo hsc(KText::_('DASHBOARD_NEWS_SHOW_FEWER'));?>">
			<summary><span class="fa fa-chevron-right cb-dash-chevron" aria-hidden="true"></span> <?php echo KText::_('News');?></summary>
			<div class="cb-dash-news-target"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> <?php echo KText::_('Loading');?></div>
		</details>
	</div>
</footer>
