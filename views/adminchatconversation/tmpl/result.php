<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */

/*
 * What was chosen when the conversation ended. A small person marks what the visitor chose themselves.
 */
$hasOwn = in_array(true, array_column($this->result, 'byVisitor'), true);
?>
<section class="cbc-box">
	<h2 class="cbc-box-title"><?php echo $this->isAgentSession ? KText::_('CHAT_SESSION_RESULT', 'What it ended up with') : KText::_('CHAT_TALK_RESULT', 'What they ended up with');?></h2>
	<dl class="cbc-facts">
		<?php foreach ($this->result as $fact) { ?>
			<dt><?php echo hsc($fact['name']);?></dt>
			<dd><?php echo hsc($fact['value']);?><?php if ($fact['byVisitor']) { ?> <span class="fa fa-user cbc-by-visitor" role="img" aria-label="<?php echo hsc(KText::_('CHAT_TALK_BY_VISITOR', 'chosen by the visitor'));?>"></span><?php } ?></dd>
		<?php } ?>
	</dl>
	<?php if ($hasOwn) { ?>
		<span class="cbc-muted" aria-hidden="true"><span class="fa fa-user cbc-by-visitor"></span> <?php echo KText::_('CHAT_TALK_BY_VISITOR', 'chosen by the visitor');?></span>
	<?php } ?>
</section>
