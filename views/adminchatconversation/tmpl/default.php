<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php $this->renderView('crumbs');?>

	<?php if (!$this->conversation) { ?>

		<div class="cbc-empty"><strong class="cbc-empty-title"><?php echo KText::_('This conversation does not exist (anymore).');?></strong></div>

	<?php } else { ?>

		<?php $this->renderView('head');?>

		<div class="cbc-talk">
			<div class="cbc-talk-main">
				<?php // On its own, so that reading it once more can put it back alone ?>
				<?php $this->renderView('lessons');?>
				<?php if ($this->reports) { ?>
					<?php $this->renderView('reports');?>
				<?php } ?>
				<?php $this->renderView('flow');?>
				<?php $this->renderView('everything');?>
			</div>
			<aside class="cbc-side" aria-label="<?php echo hsc(KText::_('CHAT_TALK_ABOUT', 'About this conversation'));?>">
				<?php $this->renderView($this->isAgentSession ? 'ended' : 'reached');?>
				<?php if ($this->result) { ?>
					<?php $this->renderView('result');?>
				<?php } ?>
				<?php $this->renderView('who');?>
				<?php $this->renderView('details');?>
			</aside>
		</div>

	<?php } ?>

</div>
