<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */

/*
 * One session of a customer's AI agent ($this->rowItem): for whom, which agent, how it ended. The whole row opens its page.
 */
$item = $this->rowItem;
?>
<li class="cbc-row" data-item-id="<?php echo (int) $item->id;?>" data-cbc-reference="<?php echo hsc($item->reference);?>">
	<div class="cbc-row-main">
		<a class="cbc-row-title" href="<?php echo hsc($item->url);?>"><?php echo $this->markSearch($item->actor['name']);?></a>
		<?php if ($item->actor['company'] !== '') { ?>
			<span class="cbc-muted"><?php echo hsc($item->actor['company']);?></span>
		<?php } ?>
	</div>
	<span class="cbc-row-agent"><span><?php echo hsc($item->agentName);?></span> <span class="cbc-muted"><?php echo hsc(ConfigboxChatJournalHelper::countSteps($item->turn_count));?></span></span>
	<span class="cbc-row-outcome<?php echo ($item->outcome['kind'] !== '') ? ' cbc-flag cbc-flag--'.hsc($item->outcome['kind']) : '';?>"><?php echo hsc($item->outcome['label']);?></span>
	<span class="cbc-row-when"><span class="cbc-row-time"><?php echo hsc($item->time);?></span></span>
	<span class="cbc-row-open fa fa-chevron-right" aria-hidden="true"></span>
</li>
