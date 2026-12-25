<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */

/*
 * One item of the talk ($this->flowItem): a change of place, a message, an answer, or something that was done.
 */
$item = $this->flowItem;
$icons = array('ok' => 'fa-check', 'visitor' => 'fa-user', 'quiet' => 'fa-crosshairs', 'cart' => 'fa-shopping-cart', 'no' => 'fa-ban', 'wish' => 'fa-star', 'error' => 'fa-exclamation-triangle');
?>
<?php if ($item['type'] === 'place') { ?>

	<div class="cbc-place" role="separator"><span><?php echo hsc($item['label']);?></span></div>

<?php } elseif ($item['type'] === 'visitor') { ?>

	<div class="cbc-visitor">
		<p class="cbc-bubble"><span class="visually-hidden"><?php echo KText::_('CHAT_TALK_VISITOR', 'Visitor:');?></span><?php echo hsc($item['text']);?></p>
		<span class="cbc-time"><?php echo hsc($item['time']);?></span>
	</div>

<?php } elseif ($item['type'] === 'assistant') { ?>

	<div class="cbc-assistant">
		<div class="cbc-bubble"><span class="visually-hidden"><?php echo KText::_('CHAT_TALK_ASSISTANT', 'Assistant:');?></span><?php echo ConfigboxChatAdvisorHelper::renderModelText($item['text']);?></div>
		<span class="cbc-avatar" aria-hidden="true"><span class="fa fa-magic"></span></span>
	</div>

<?php } else { ?>

	<div class="cbc-did cbc-did--<?php echo hsc($item['kind']);?>" data-cbc-did="<?php echo hsc($item['kind']);?>">
		<span class="cbc-did-icon fa <?php echo hsc(isset($icons[$item['kind']]) ? $icons[$item['kind']] : $icons['ok']);?>" aria-hidden="true"></span>
		<div class="cbc-did-body">
			<span class="cbc-did-title"><?php echo hsc($item['title']);?><?php if ($item['strong'] !== '') { ?> <strong><?php echo hsc($item['strong']);?></strong><?php } ?></span>
			<?php if ($item['values']) { ?>
				<ul class="cbc-values">
					<?php foreach ($item['values'] as $value) { ?>
						<li class="cbc-value"><span class="cbc-value-name"><?php echo hsc($value['name']);?></span> <strong><?php echo hsc($value['value']);?></strong></li>
					<?php } ?>
				</ul>
			<?php } ?>
			<?php if ($item['note'] !== '') { ?>
				<span class="cbc-muted"><?php echo hsc($item['note']);?></span>
			<?php } ?>
		</div>
	</div>

<?php } ?>
