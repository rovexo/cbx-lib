<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */

/*
 * The conversations. The script swaps the whole view for the server's new one on every change of the filters, and puts
 * the address of what is on show into the address bar (data-cadv-list-url), so that what a filtered list's link looks
 * like stays in getListUrl() alone.
 */
?>
<div <?php echo $this->getViewAttributes();?>>

	<header class="cbc-head">
		<h1 class="cbc-head-title"><?php echo hsc($this->pageTitle);?></h1>
		<?php if ($this->learning['done'] !== '') { ?>
			<span class="cbc-muted" data-cadv-schedule data-state="<?php echo hsc($this->learning['state']);?>"><?php echo hsc($this->learning['done']);?></span>
		<?php } ?>
	</header>

	<?php $this->renderView('tabs');?>

	<div class="cbc-section" data-cadv-list-url="<?php echo hsc($this->getListUrl(array(), $this->limit));?>">

		<?php if ($this->learning['kind'] !== '' || $this->learning['givenUp']) { ?>
			<?php $this->renderView('learning');?>
		<?php } ?>

		<?php if ($this->totalEver === 0) { ?>

			<?php $this->renderView('nothing');?>

		<?php } else { ?>

			<?php if ($this->isAgents()) { ?>
				<p class="cbc-lead"><?php echo KText::_('CHAT_AGENTS_INTRO', 'What your customers\' own AI assistants did in your store. One entry stands for one assistant on one day.');?></p>
			<?php } else { ?>
				<?php $this->renderView('figures');?>
			<?php } ?>

			<?php $this->renderView('filters');?>

			<div class="cbc-results">
				<span class="spinner-border cbc-busy-mark" role="status" aria-label="<?php echo hsc(KText::_('CHAT_JOURNAL_LOADING', 'Loading the conversations'));?>"></span>

				<?php if ($this->chips) { ?>
					<?php $this->renderView('chips');?>
				<?php } ?>

				<?php if ($this->conversations) { ?>
					<?php $this->renderView('list');?>
				<?php } else { ?>
					<?php $this->renderView('nomatch');?>
				<?php } ?>
			</div>

		<?php } ?>

	</div>

</div>
