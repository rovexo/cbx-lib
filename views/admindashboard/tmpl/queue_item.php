<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One row of "Waiting for you" ($this->queueItem, a ConfigboxDashboardQueueKind::newItem() object): a dot for how
 * pressing it is, what kind of thing it is, the sentence, one line more, and its action. A row with a detail opens
 * (chevron, aria-expanded) to the part the item names, drawn with $this->queueDetail.
 *
 * Hooks: .cb-dash-queue-item[data-queue-item][data-queue-kind][data-tab], .cb-dash-queue-item--critical|warning|info,
 * .cb-dash-queue-toggle, .cb-dash-queue-detail, .cb-dash-queue-action.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
$item = $this->queueItem;
$detailId = 'cb-dash-queue-detail-'.preg_replace('/[^a-z0-9_-]/i', '-', $item->key);
$hasDetail = ($item->detailPart !== '');
$tone = in_array($item->tone, array('critical', 'warning', 'info'), true) ? $item->tone : 'info';
?>
<li class="cb-dash-queue-item cb-dash-queue-item--<?php echo $tone;?><?php echo $item->expanded ? ' is-open' : '';?><?php echo $item->cssClass !== '' ? ' '.hsc($item->cssClass) : '';?>" data-queue-item="<?php echo hsc($item->key);?>" data-queue-kind="<?php echo hsc($item->kind);?>" data-tab="<?php echo hsc($item->tab);?>">
	<div class="cb-dash-queue-row">
		<span class="cb-dash-queue-dot" aria-hidden="true"></span>
		<div class="cb-dash-queue-text">
			<p class="cb-dash-queue-meta">
				<span class="cb-dash-queue-label"><?php echo hsc($item->label);?></span><?php if ($item->meta !== '') { ?> · <?php echo hsc($item->meta);?><?php } ?>
			</p>
			<h4 class="cb-dash-queue-item-title">
				<?php if ($hasDetail) { ?>
					<button type="button" class="cb-dash-queue-toggle" aria-expanded="<?php echo $item->expanded ? 'true' : 'false';?>" aria-controls="<?php echo hsc($detailId);?>">
						<span class="fa fa-chevron-right cb-dash-chevron" aria-hidden="true"></span>
						<span class="cb-dash-queue-title-text"><?php echo hsc($item->title);?></span>
						<?php if ($item->count > 1) { ?><span class="badge cb-dash-queue-count"><?php echo (int) $item->count;?></span><?php } ?>
					</button>
				<?php } else { ?>
					<span class="cb-dash-queue-title-text"><?php echo hsc($item->title);?></span>
					<?php if ($item->count > 1 && strpos($item->title, (string) $item->count) === false) { ?><span class="badge cb-dash-queue-count"><?php echo (int) $item->count;?></span><?php } ?>
				<?php } ?>
			</h4>
			<?php if ($item->subtitle !== '') { ?>
				<p class="cb-dash-queue-sub"><?php echo hsc($item->subtitle);?></p>
			<?php } ?>
		</div>
		<?php if ($item->actionLabel !== '' && $item->actionUrl !== '') { ?>
			<a class="btn btn-sm <?php echo $item->actionPrimary ? 'btn-primary' : 'btn-outline-secondary';?> cb-dash-queue-action" href="<?php echo hsc($item->actionUrl);?>"<?php foreach ((array) $item->actionAttributes as $attribute => $value) { echo ' '.hsc($attribute).'="'.hsc($value).'"'; } ?>><?php echo hsc($item->actionLabel);?></a>
		<?php } ?>
	</div>
	<?php if ($hasDetail) { ?>
		<div class="cb-dash-queue-detail" id="<?php echo hsc($detailId);?>"<?php echo $item->expanded ? '' : ' hidden';?>>
			<?php
			$this->queueDetail = $item->detail;
			$this->renderView($item->detailPart);
			?>
		</div>
	<?php } ?>
</li>
