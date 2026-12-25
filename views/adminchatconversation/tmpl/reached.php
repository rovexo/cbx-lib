<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */
?>
<section class="cbc-box">
	<h2 class="cbc-box-title"><?php echo KText::_('CHAT_JOURNAL_COLUMN_REACHED', 'How far they got');?></h2>
	<ol class="cbc-steps">
		<?php foreach ($this->reached as $stage => $step) { ?>
			<li class="cbc-step<?php echo $step['reached'] ? ' cbc-step--reached' : '';?>" data-cbc-reached="<?php echo $step['reached'] ? (int) $stage : 0;?>">
				<span class="cbc-step-mark" aria-hidden="true"><?php if ($step['reached']) { ?><span class="fa fa-check"></span><?php } ?></span>
				<span class="cbc-step-text">
					<span class="cbc-step-name"><?php echo hsc($step['name']);?><?php if (!$step['reached']) { ?><span class="visually-hidden"> (<?php echo KText::_('CHAT_TALK_NOT_REACHED', 'not reached');?>)</span><?php } ?></span>
					<?php if ($step['note'] !== '') { ?><span class="cbc-muted"><?php echo hsc($step['note']);?></span><?php } ?>
					<?php foreach ($step['documents'] as $document) { ?>
						<?php if ($document['url'] !== '') { ?>
							<a href="<?php echo hsc($document['url']);?>" target="_blank" rel="noopener" data-cbc-document="<?php echo hsc($document['type']);?>"><?php echo hsc($document['label']);?><span class="visually-hidden"> <?php echo KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)');?></span></a>
						<?php } else { ?>
							<span data-cbc-document="<?php echo hsc($document['type']);?>"><?php echo hsc($document['label']);?></span>
						<?php } ?>
					<?php } ?>
				</span>
			</li>
		<?php } ?>
	</ol>
</section>
