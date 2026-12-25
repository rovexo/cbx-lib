<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The Recommendations screen: the tabs with the open one's list (part `content`, put in place again after a
 * save that changes the list), or the page of one recommendation (part `page`, &rec=). The dialogs of the
 * list stand outside of what is replaced.
 */
?>
<?php // The generated attributes carry the init calls that load configbox/adminChatRecommendations. ?>
<div <?php echo $this->getViewAttributes();?>
	data-cadv-open-rec="<?php echo (int) $this->openRecId;?>"
	data-text-failed="<?php echo hsc(KText::_('RECOMMENDATION_SAVE_FAILED', 'That did not save. Your text is still here. Try again in a moment.'));?>">

	<?php if ($this->detail) { ?>

		<?php $this->renderView('page');?>

	<?php } else { ?>

		<header class="cbr-head">
			<h1 class="cbr-head-title"><?php echo hsc($this->pageTitle);?></h1>
			<?php if ($this->mayCreate) { ?>
				<button type="button" class="btn btn-outline-secondary cbr-button cbr-create-open" data-cbr-create-open data-cbr-dialog="#cbr-create">
					<span class="fa fa-plus" aria-hidden="true"></span> <span class="cbr-create-open-text"><?php echo KText::_('RECOMMENDATIONS_CREATE', 'Add a recommendation');?></span>
				</button>
			<?php } ?>
		</header>

		<?php if ($this->notice !== '') { ?>
			<p class="cbr-note cbr-note--warning" role="status"><?php echo hsc($this->notice);?></p>
		<?php } ?>

		<div class="cbr-message cbr-note cbr-note--success" role="status" data-cbr-message hidden></div>

		<div class="cbr-content" data-cbr-content>
			<?php $this->renderView('content');?>
		</div>

		<?php if ($this->mayCreate) { ?>
			<?php $this->renderView('create');?>
		<?php } ?>

		<?php if ($this->section === 'todo' || $this->section === 'vendor') { ?>
			<?php $this->renderView('filters');?>
			<?php $this->renderView('selectiondialogs');?>
		<?php } ?>

		<?php if ($this->mcpUrl !== '' && $this->section === 'todo') { ?>
			<?php $this->renderView('connect');?>
		<?php } ?>

	<?php } ?>

</div>
