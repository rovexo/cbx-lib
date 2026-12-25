<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The figures beside the queue, where Commerce is on and the user may see quotes and orders ($this->figures): the last
 * 30 days against the 30 days before (with a line per day), the open work by stage, and who sells in the last 12
 * months (own sales and sales partners). Nothing where $this->figures is null.
 *
 * Hooks: .cb-dash-figures, .cb-dash-kpi[data-trend], .cb-dash-stage[data-stage], .cb-dash-split.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
$figures = $this->figures;
if (!$figures) {
	return;
}
$arrows = array('up' => '▲', 'down' => '▼', 'same' => '');
?>
<section class="cb-dash-card cb-dash-figures" aria-labelledby="cb-dash-figures-title">
	<div class="cb-dash-card-header">
		<h2 class="cb-dash-card-title" id="cb-dash-figures-title"><?php echo KText::_('DASHBOARD_FIGURES_TITLE', 'Last 30 days');?></h2>
		<?php if ($this->commerceHtml) { ?>
			<a class="cb-dash-card-more cb-dash-open-allfigures" href="#cb-dash-allfigures"><?php echo KText::_('DASHBOARD_FIGURES_ALL', 'All figures');?></a>
		<?php } ?>
	</div>
	<div class="cb-dash-kpis">
		<?php foreach ($figures->kpis as $kpi) { ?>
			<div class="cb-dash-kpi" data-trend="<?php echo hsc($kpi->trend);?>">
				<p class="cb-dash-kpi-label"><?php echo hsc($kpi->label);?></p>
				<p class="cb-dash-kpi-value"><?php echo hsc($kpi->value);?></p>
				<p class="cb-dash-kpi-change">
					<?php if ($kpi->change !== '') { ?><span aria-hidden="true"><?php echo $arrows[$kpi->trend];?></span> <?php echo hsc($kpi->change);?> · <?php } ?><?php echo hsc($kpi->before);?>
				</p>
				<?php if ($kpi->spark !== '') { ?>
					<svg class="cb-dash-kpi-spark" viewBox="0 0 120 28" preserveAspectRatio="none" aria-hidden="true" focusable="false"><polyline points="<?php echo hsc($kpi->spark);?>"></polyline></svg>
				<?php } ?>
			</div>
		<?php } ?>
	</div>
	<p class="cb-dash-figures-basis"><?php echo hsc($figures->valueBasis);?></p>
</section>

<?php if ($figures->stages) { ?>
<section class="cb-dash-card cb-dash-stages" aria-labelledby="cb-dash-stages-title">
	<div class="cb-dash-card-header">
		<h2 class="cb-dash-card-title" id="cb-dash-stages-title"><?php echo KText::_('DASHBOARD_STAGES_TITLE', 'Open work, by stage');?></h2>
	</div>
	<ol class="cb-dash-stage-list">
		<?php foreach ($figures->stages as $stage) { ?>
			<li class="cb-dash-stage cb-dash-stage--<?php echo hsc($stage->tone);?>" data-stage="<?php echo hsc($stage->key);?>">
				<a class="cb-dash-stage-link" href="<?php echo hsc($stage->url);?>">
					<span class="cb-dash-stage-label"><?php echo hsc($stage->label);?></span>
					<span class="cb-dash-stage-count"><?php echo (int) $stage->count;?></span>
					<span class="cb-dash-stage-value"><?php echo hsc($stage->value);?></span>
				</a>
				<span class="cb-dash-stage-track" aria-hidden="true"><span class="cb-dash-stage-bar" style="width:<?php echo (int) $stage->share;?>%"></span></span>
			</li>
		<?php } ?>
	</ol>
</section>
<?php } ?>

<?php if ($figures->split) { $split = $figures->split; ?>
<section class="cb-dash-card cb-dash-split" aria-labelledby="cb-dash-split-title">
	<div class="cb-dash-card-header">
		<h2 class="cb-dash-card-title" id="cb-dash-split-title"><?php echo KText::_('DASHBOARD_SPLIT_TITLE', 'Who sells, last 12 months');?></h2>
		<?php if ($figures->urlTerritoryMap) { ?>
			<a class="cb-dash-card-more" href="<?php echo hsc($figures->urlTerritoryMap);?>"><?php echo KText::_('DASHBOARD_SPLIT_MAP', 'Open the map');?></a>
		<?php } ?>
	</div>
	<span class="cb-dash-split-bar" aria-hidden="true"><span class="cb-dash-split-partner" style="width:<?php echo (int) $split->partnerShare;?>%"></span></span>
	<div class="cb-dash-split-parts">
		<?php foreach (array('partner' => $split->partner, 'own' => $split->own) as $key => $part) { ?>
			<div class="cb-dash-split-part cb-dash-split-part--<?php echo $key;?>" data-trend="<?php echo hsc($part->change->trend);?>">
				<p class="cb-dash-kpi-label"><span class="cb-dash-split-key" aria-hidden="true"></span><?php echo hsc($part->label);?></p>
				<p class="cb-dash-kpi-value"><?php echo hsc($part->value);?></p>
				<p class="cb-dash-kpi-change">
					<?php if ($part->change->percent !== null) { ?><span aria-hidden="true"><?php echo $arrows[$part->change->trend];?></span> <?php echo (int) $part->change->percent;?> % · <?php } ?><?php echo hsc(sprintf(KText::_('DASHBOARD_QUEUE_N_ORDERS', '%d orders'), $part->orders));?>
				</p>
			</div>
		<?php } ?>
	</div>
</section>
<?php } ?>
