<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */

/*
 * One conversation of the list ($this->rowItem): its first message in a bubble, as on its page, and how many followed.
 * The whole row opens its page.
 */
$item = $this->rowItem;
?>
<li class="cbc-row cbc-row--talk" data-item-id="<?php echo (int) $item->id;?>" data-cbc-reference="<?php echo hsc($item->reference);?>">
	<div class="cbc-row-main">
		<a class="cbc-row-title" href="<?php echo hsc($item->url);?>"><?php echo $this->markSearch($item->title);?></a>
		<span class="cbc-row-below">
			<span class="cbc-row-count"><span class="fa fa-comments" aria-hidden="true"></span> <?php echo hsc(ConfigboxChatJournalHelper::countMessages($item->turn_count));?></span>
			<?php if ($item->flags) { ?>
				<?php foreach ($item->flags as $flag) { ?>
					<span class="cbc-flag cbc-flag--<?php echo hsc($flag['kind']);?>" data-cbc-flag="<?php echo hsc($flag['key']);?>"><span class="fa <?php echo hsc($flag['icon']);?>" aria-hidden="true"></span> <?php echo hsc($flag['label']);?></span>
				<?php } ?>
			<?php } ?>
		</span>
	</div>
	<span class="cbc-row-product<?php echo (int) $item->product_id ? '' : ' cbc-muted';?>"><?php echo hsc($item->productTitle);?></span>
	<span class="cbc-row-reach">
		<span class="cbc-reach" aria-hidden="true">
			<?php for ($step = ConfigboxChatOutcomeHelper::STAGE_ASKED; $step <= ConfigboxChatOutcomeHelper::STAGE_ONWARD; $step++) { ?>
				<span class="cbc-reach-step<?php echo ($step <= (int) $item->stage) ? ' cbc-reach-step--on' : '';?>"></span>
			<?php } ?>
		</span>
		<span><?php echo hsc($item->stageLabel);?></span>
	</span>
	<span class="cbc-row-when"><span class="cbc-row-time"><?php echo hsc($item->time);?></span></span>
	<span class="cbc-row-open fa fa-chevron-right" aria-hidden="true"></span>
</li>
