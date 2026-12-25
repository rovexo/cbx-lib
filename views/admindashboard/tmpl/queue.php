<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Waiting for you": the work the signed-in user may decide or fix, by urgency (ConfigboxDashboardQueue). What somebody
 * else decides is not here - the kinds only give what the user may act on. Each row is the part `queue_item`.
 *
 * The tabs filter the rows by their tab (data-tab) in the page; they show when the rows belong to more than one.
 *
 * Hooks: .cb-dash-queue, .cb-dash-queue-tab[data-tab][aria-pressed], .cb-dash-queue-group[data-urgency],
 * .cb-dash-queue-empty. Event: cbx:dashboard-queue-filter (detail: {tab}) on .cb-dash-queue after a tab was chosen.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
?>
<section class="cb-dash-card cb-dash-queue" aria-labelledby="cb-dash-queue-title">
	<header class="cb-dash-queue-header">
		<div class="cb-dash-queue-heading">
			<h2 class="cb-dash-card-title" id="cb-dash-queue-title"><?php echo KText::_('DASHBOARD_QUEUE_TITLE', 'Waiting for you');?></h2>
			<p class="cb-dash-queue-scope"><?php echo KText::_('DASHBOARD_QUEUE_SCOPE', 'Only what you may decide or fix');?></p>
		</div>
		<?php if (count($this->queueTabs) > 2) { ?>
			<div class="cb-dash-queue-tabs" role="group" aria-label="<?php echo hsc(KText::_('DASHBOARD_QUEUE_TABS', 'Show'));?>">
				<?php foreach ($this->queueTabs as $key => $tab) { ?>
					<button type="button" class="cb-dash-queue-tab" data-tab="<?php echo hsc($key);?>" aria-pressed="<?php echo ($key === 'all') ? 'true' : 'false';?>">
						<?php echo hsc($tab['label']);?> <span class="cb-dash-queue-tab-count"><?php echo (int) $tab['count'];?></span>
					</button>
				<?php } ?>
			</div>
		<?php } ?>
	</header>

	<?php if (!$this->queueGroups) { ?>
		<p class="cb-dash-queue-empty"><span class="fa fa-check-circle" aria-hidden="true"></span> <?php echo KText::_('DASHBOARD_QUEUE_EMPTY', 'Nothing waits for you. Well done.');?></p>
	<?php } ?>

	<?php foreach ($this->queueGroups as $urgency => $group) { ?>
		<div class="cb-dash-queue-group" data-urgency="<?php echo hsc($urgency);?>">
			<h3 class="cb-dash-queue-group-title"><?php echo hsc($group['title']);?> <span class="cb-dash-queue-group-count"><?php echo count($group['items']);?></span></h3>
			<ul class="cb-dash-queue-list">
				<?php foreach ($group['items'] as $item) {
					$this->queueItem = $item;
					$this->renderView('queue_item');
				} ?>
			</ul>
		</div>
	<?php } ?>
</section>
