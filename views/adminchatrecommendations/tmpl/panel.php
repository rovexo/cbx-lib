<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The dashboard's panel "Your recommendations" (3.8.290): the counts that ask something of the reader -
 * handed to them by status, past the deadline, ready for their review, new without anybody, waiting
 * for the vendor review - each a link into the filtered list, and the few items that need them first.
 */

$summary = $this->summary;
$counts = array(
	array('open', 'cadv-hue-explain', $summary['mine'][ConfigboxRecommendationWorkflow::STATUS_OPEN], KText::_('RECOMMENDATIONS_PANEL_MINE_OPEN', 'For you, not started'), array('f_assignee' => 'me', 'f_status' => ConfigboxRecommendationWorkflow::STATUS_OPEN)),
	array('in_progress', 'cadv-hue-confirm', $summary['mine'][ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS], KText::_('RECOMMENDATIONS_PANEL_MINE_PROGRESS', 'You are working on'), array('f_assignee' => 'me', 'f_status' => ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS)),
	array('mine_review', 'cadv-hue-neutral', $summary['mine'][ConfigboxRecommendationWorkflow::STATUS_REVIEW], KText::_('RECOMMENDATIONS_PANEL_MINE_REVIEW', 'You handed in for review'), array('f_assignee' => 'me', 'f_status' => ConfigboxRecommendationWorkflow::STATUS_REVIEW)),
	array('overdue', 'cadv-hue-error', max($summary['overdueMine'], $summary['overdueAll']), KText::_('RECOMMENDATIONS_PANEL_OVERDUE', 'Past the deadline'), array('f_overdue' => '1', 'f_assignee' => ($summary['overdueAll'] > 0) ? '' : 'me')),
	array('review', 'cadv-hue-wish', $summary['review'], KText::_('RECOMMENDATIONS_PANEL_REVIEW', 'Ready for your review'), array('f_status' => ConfigboxRecommendationWorkflow::STATUS_REVIEW)),
	array('new', 'cadv-hue-analyzed', $summary['newForSupervisor'] + $summary['audience'], KText::_('RECOMMENDATIONS_PANEL_NEW', 'New, nobody has them'), array('f_status' => ConfigboxRecommendationWorkflow::STATUS_OPEN, 'f_assignee' => 'none')),
);
if ($summary['vendorPending'] > 0 && !$this->relayOn) {
	$counts[] = array('vendor', 'cadv-hue-unfulfilled', $summary['vendorPending'], KText::_('RECOMMENDATIONS_PANEL_VENDOR', 'For the software vendor, to review'), array('f_vendor' => ConfigboxRecommendationWorkflow::VENDOR_PENDING));
}
$base = 'index.php?option=com_configbox&controller=adminchatrecommendations';
$link = function(array $query) use ($base) {
	$out = $base;
	foreach ($query as $key => $value) {
		if ((string) $value !== '') {
			$out .= '&'.rawurlencode($key).'='.rawurlencode((string) $value);
		}
	}
	return KLink::getRoute($out, false);
};
?>
<div class="cb-dash-card cbr-panel" data-cbr-panel>
	<div class="cb-dash-card-header">
		<h2 class="cb-dash-card-title"><?php echo KText::_('RECOMMENDATIONS_PANEL_TITLE', 'Your recommendations');?></h2>
		<a class="cb-dash-card-more" href="<?php echo hsc($link(array()));?>"><?php echo KText::_('RECOMMENDATIONS_PANEL_ALL', 'All recommendations');?></a>
	</div>
	<?php if ($summary['supervisor']) { ?>
		<p class="text-body-secondary small mb-2"><?php echo KText::_('RECOMMENDATIONS_PANEL_SUPERVISOR', 'You are the supervisor: new recommendations come to you first.');?></p>
	<?php } ?>
	<div class="cbr-panel-counts">
		<?php foreach ($counts as $count) {
			if ($count[2] === 0 && in_array($count[0], array('mine_review', 'vendor'), true)) {
				continue;
			} ?>
			<a class="cbr-panel-count <?php echo hsc($count[1]);?><?php echo ($count[2] === 0) ? ' cbr-panel-zero' : '';?>" data-cbr-panel-count="<?php echo hsc($count[0]);?>" href="<?php echo hsc($link($count[4]));?>">
				<span class="cbr-panel-count-number"><?php echo (int) $count[2];?></span>
				<span class="cbr-panel-count-label"><?php echo hsc($count[3]);?></span>
			</a>
		<?php } ?>
	</div>
	<?php if ($this->panelItems) { ?>
		<ul class="cbr-panel-items">
			<?php foreach ($this->panelItems as $item) {
				$overdue = ConfigboxRecommendationWorkflow::isOverdue($item);
				$pill = $this->getStatusPill($item->status);
				?>
				<li class="cbr-panel-item" data-cbr-panel-item="<?php echo (int) $item->id;?>">
					<span class="cadv-chip <?php echo hsc($pill['cssClass']);?>"><?php echo hsc($pill['label']);?></span>
					<a href="<?php echo hsc($link(array('rec' => (int) $item->id, 'f_status' => 'all')));?>"><?php echo hsc($item->title);?></a>
					<?php if (!empty($item->deadline)) { ?>
						<span class="cbr-panel-item-due<?php echo $overdue ? ' cbr-panel-item-due--overdue' : '';?>"><span class="fa fa-calendar" aria-hidden="true"></span> <?php echo hsc($this->formatDate($item->deadline));?></span>
					<?php } ?>
				</li>
			<?php } ?>
		</ul>
	<?php } else { ?>
		<div class="cb-dash-empty"><?php echo KText::_('RECOMMENDATIONS_PANEL_EMPTY', 'Nothing waits for you right now.');?></div>
	<?php } ?>
</div>
