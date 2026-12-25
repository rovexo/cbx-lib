<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The dashboard's panel "Your recommendations": what asks something of the reader - each number a link into
 * the filtered list - and the few that need them first. A zero is no news and is left out.
 */
$summary = $this->summary;
$counts = array(
	array('review', $summary['review'], KText::_('RECOMMENDATIONS_DASH_REVIEW', 'ready for your review'), array('f_status' => ConfigboxRecommendationWorkflow::STATUS_REVIEW)),
	array('overdue', max($summary['overdueMine'], $summary['overdueAll']), KText::_('RECOMMENDATIONS_DASH_OVERDUE', 'past the deadline'), array('f_overdue' => '1', 'f_assignee' => ($summary['overdueAll'] > 0) ? '' : 'me')),
	array('open', $summary['mine'][ConfigboxRecommendationWorkflow::STATUS_OPEN], KText::_('RECOMMENDATIONS_DASH_MINE_OPEN', 'for you, not started'), array('f_assignee' => 'me', 'f_status' => ConfigboxRecommendationWorkflow::STATUS_OPEN)),
	array('in_progress', $summary['mine'][ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS], KText::_('RECOMMENDATIONS_DASH_MINE_PROGRESS', 'you are working on'), array('f_assignee' => 'me', 'f_status' => ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS)),
	array('mine_review', $summary['mine'][ConfigboxRecommendationWorkflow::STATUS_REVIEW], KText::_('RECOMMENDATIONS_DASH_MINE_REVIEW', 'you handed in for review'), array('f_assignee' => 'me', 'f_status' => ConfigboxRecommendationWorkflow::STATUS_REVIEW)),
	array('new', $summary['newForSupervisor'] + $summary['audience'], KText::_('RECOMMENDATIONS_DASH_NEW', 'nobody has yet'), array('f_status' => ConfigboxRecommendationWorkflow::STATUS_OPEN, 'f_assignee' => 'none')),
	array('vendor', $this->relayOn ? 0 : $summary['vendorPending'], KText::_('RECOMMENDATIONS_DASH_VENDOR', 'for the software vendor'), array('section' => 'vendor')),
);
?>
<div class="cb-dash-card cbr-panel" data-cbr-panel>
	<div class="cb-dash-card-header">
		<h2 class="cb-dash-card-title"><?php echo KText::_('RECOMMENDATIONS_PANEL_TITLE', 'Your recommendations');?></h2>
		<a class="cb-dash-card-more" href="<?php echo hsc($this->getScreenUrl(array(), ''));?>"><?php echo KText::_('RECOMMENDATIONS_PANEL_ALL', 'All recommendations');?></a>
	</div>
	<div class="cbr-panel-counts">
		<?php foreach ($counts as $count) {
			if (!$count[1]) {
				continue;
			} ?>
			<a class="cbr-panel-count cbr-panel-count--<?php echo hsc($count[0]);?>" data-cbr-panel-count="<?php echo hsc($count[0]);?>" href="<?php echo hsc($this->getScreenUrl($count[3], ''));?>">
				<span class="cbr-panel-count-number"><?php echo (int) $count[1];?></span>
				<span class="cbr-panel-count-label"><?php echo hsc($count[2]);?></span>
			</a>
		<?php } ?>
	</div>
	<?php if ($this->panelItems) { ?>
		<ul class="cbr-panel-items">
			<?php foreach ($this->panelItems as $item) {
				$overdue = ConfigboxRecommendationWorkflow::isOverdue($item);
				if ($overdue) {
					$state = sprintf(KText::_('RECOMMENDATION_WAS_DUE', 'Was due %s'), $this->formatDate($item->deadline));
				}
				elseif ($item->status === ConfigboxRecommendationWorkflow::STATUS_REVIEW) {
					$state = $this->statusLabels[$item->status];
				}
				else {
					$state = !empty($item->deadline) ? sprintf(KText::_('RECOMMENDATION_BY_DATE', 'by %s'), $this->formatDate($item->deadline)) : $this->statusLabels[$item->status];
				}
				?>
				<li class="cbr-panel-item" data-cbr-panel-item="<?php echo (int) $item->id;?>">
					<a href="<?php echo hsc($this->getScreenUrl(array('rec' => (int) $item->id), ''));?>"><?php echo hsc($item->title);?></a>
					<span class="cbr-panel-item-state<?php echo $overdue ? ' cbr-bad' : '';?>"><?php echo hsc($state);?></span>
				</li>
			<?php } ?>
		</ul>
	<?php } else { ?>
		<div class="cb-dash-empty"><?php echo KText::_('RECOMMENDATIONS_PANEL_EMPTY', 'Nothing waits for you right now.');?></div>
	<?php } ?>
</div>
