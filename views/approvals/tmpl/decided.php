<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The tab Decided: what was decided lately (ConfigboxApprovals::getHistory()).
 *
 * @var $this ConfigboxViewApprovals
 */
if (!$this->history) { ?>
	<section class="cb-approvals-card cb-approvals-empty">
		<h2><?php echo KText::_('APPROVALS_NOTHING_DECIDED', 'Nothing decided yet');?></h2>
	</section>
	<?php return;
} ?>
<section class="cb-approvals-card cb-approvals-history">
	<table class="cb-approvals-table">
		<thead>
			<tr>
				<th scope="col"><?php echo KText::_('APPROVALS_HISTORY_WHAT', 'What');?></th>
				<th scope="col"><?php echo KText::_('APPROVALS_HISTORY_OUTCOME', 'Decision');?></th>
				<th scope="col"><?php echo KText::_('APPROVALS_HISTORY_BY', 'By');?></th>
				<th scope="col"><?php echo KText::_('APPROVALS_HISTORY_WHEN', 'When');?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($this->history as $entry) {
				$backOfficeUrl = ($entry->link === '' && $entry->backOfficeLink !== '') ? ConfigboxApprovals::getBackOfficeUrl($entry->backOfficeLink) : '';
				?>
				<tr class="cb-approvals-history-row" data-kind="<?php echo hsc($entry->type);?>" data-outcome="<?php echo hsc($entry->outcome);?>">
					<td>
						<?php if ($entry->link !== '') { ?>
							<a class="cb-link cb-approvals-history-link" href="<?php echo hsc($this->linkTo($entry->link));?>"><?php echo hsc($entry->title);?></a>
						<?php } elseif ($backOfficeUrl !== '') { ?>
							<a class="cb-link cb-approvals-history-link cb-approvals-history-backoffice" href="<?php echo hsc($backOfficeUrl);?>" target="_blank" rel="noopener" title="<?php echo hsc(KText::_('APPROVALS_OPENS_BACK_OFFICE', 'Opens in the back office, in a new tab'));?>"><?php echo hsc($entry->title);?></a>
						<?php } else { ?>
							<?php echo hsc($entry->title);?>
						<?php } ?>
						<span class="cb-approvals-muted cb-approvals-history-sub"><?php echo hsc($this->getHistorySub($entry));?></span>
					</td>
					<td class="cb-approvals-history-outcome"><?php echo hsc($this->getOutcomeLabel($entry));?></td>
					<td><?php echo hsc($entry->decidedBy);?></td>
					<td class="cb-approvals-muted"><?php echo hsc($entry->decidedAt !== '' ? KenedoTimeHelper::getFormatted($entry->decidedAt) : '');?></td>
				</tr>
			<?php } ?>
		</tbody>
	</table>
</section>
