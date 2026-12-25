<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */

/*
 * How far visitors got. Each figure shows its conversations; pressed again, all of them. They count the period and the
 * product chosen, not what is ticked or searched for below.
 */
?>
<div class="cbc-figures" role="group" aria-label="<?php echo hsc(KText::_('CHAT_JOURNAL_FIGURES', 'How far visitors got'));?>">
	<?php foreach ($this->figures as $figure) { ?>
		<a class="cbc-figure<?php echo $figure['active'] ? ' cbc-figure--active' : '';?>" href="<?php echo hsc($figure['url']);?>" data-cbc-load data-cbc-stage="<?php echo (int) $figure['stage'];?>"<?php echo $figure['active'] ? ' aria-current="true"' : '';?>>
			<span class="cbc-figure-number"><strong><?php echo (int) $figure['number'];?></strong>
				<?php if ($figure['stage'] !== ConfigboxChatOutcomeHelper::STAGE_ASKED) { ?>
					<span class="cbc-muted cbc-figure-share"><?php echo (int) $figure['percent'];?>%</span>
				<?php } ?>
			</span>
			<span class="cbc-figure-label"><span class="cbc-long"><?php echo hsc($figure['label']);?></span><span class="cbc-short" aria-hidden="true"><?php echo hsc($figure['short']);?></span></span>
			<progress class="cbc-figure-bar" max="100" value="<?php echo (int) $figure['percent'];?>" aria-hidden="true"></progress>
		</a>
	<?php } ?>
</div>
