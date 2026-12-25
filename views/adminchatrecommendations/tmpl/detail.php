<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * One recommendation: title, where it stands and what can be done now; what to do, the visitors' words and
 * what happened so far; at the side who has it, what it is worth and its details. Every save answers with
 * this part again (answerWorkflow()), so what shows is what the server kept.
 */
$rec = $this->detail;
$isVendor = ($rec->stakeholder === ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR);
$isCompleted = ($rec->status === ConfigboxRecommendationWorkflow::STATUS_COMPLETED);
$isDismissed = ($rec->status === ConfigboxRecommendationWorkflow::STATUS_DISMISSED);
$editsVendorText = $isVendor && $this->vendorPending && $this->mayManage;
$flags = $this->getFlags($rec);
?>
<article class="cbr-detail" data-cbr-detail-rec="<?php echo (int) $rec->id;?>" data-cbr-detail-status="<?php echo hsc($rec->status);?>">

	<header class="cbr-detail-head">
		<h1 class="cbr-detail-title"><?php echo hsc($rec->title);?></h1>
		<?php if ($flags) { ?>
			<p class="cbr-row-facts">
				<?php foreach ($flags as $flag) {
					// The steps below say it.
					if ($flag['key'] === 'progress') {
						continue;
					} ?>
					<span class="cbr-flag cbr-flag--<?php echo hsc($flag['kind']);?>" data-cbr-flag="<?php echo hsc($flag['key']);?>"><span class="fa <?php echo hsc($flag['icon']);?>" aria-hidden="true"></span> <?php echo hsc($flag['label']);?></span>
				<?php } ?>
			</p>
		<?php } ?>
	</header>

	<?php $this->renderView('track');?>

	<?php $this->renderView('actions');?>

	<div class="cbr-detail-grid">

		<div class="cbr-detail-main">

			<?php if (($isCompleted || $isDismissed) && $rec->status_note) { ?>
				<section class="cbr-block">
					<h2 class="cbr-block-title"><?php echo $isCompleted ? KText::_('RECOMMENDATION_WHAT_WAS_DONE', 'What was done') : KText::_('RECOMMENDATION_WHY_DISMISSED', 'Why it was dismissed');?></h2>
					<div class="cbr-note cbr-note--<?php echo $isCompleted ? 'success' : 'neutral';?>" data-cbr-outcome><?php echo nl2br(hsc($rec->status_note));?></div>
				</section>
			<?php } ?>

			<?php if ($editsVendorText) { ?>
				<?php $this->renderView('vendorform');?>
			<?php } elseif ($rec->body) { ?>
				<section class="cbr-block">
					<h2 class="cbr-block-title"><?php echo ($isCompleted || $isDismissed || $isVendor) ? KText::_('RECOMMENDATION_WHAT_ABOUT', 'What it was about') : KText::_('RECOMMENDATION_WHAT_TO_DO', 'What to do');?></h2>
					<div class="cbr-detail-body"><?php echo ConfigboxChatAdvisorHelper::renderModelText($rec->body);?></div>
				</section>
			<?php } ?>

			<?php if ($rec->evidence_notes) { ?>
				<section class="cbr-block">
					<h2 class="cbr-block-title"><?php echo KText::_('RECOMMENDATION_FIELD_EVIDENCE_NOTES', 'What it is based on');?></h2>
					<p class="cbr-evidence-notes"><?php echo nl2br(hsc($rec->evidence_notes));?></p>
				</section>
			<?php } ?>

			<?php if (count($rec->evidence) && !$editsVendorText) { ?>
				<?php $this->renderView('said');?>
			<?php } ?>

			<?php if ($rec->dev_brief) { ?>
				<?php $this->renderView('brief');?>
			<?php } ?>

			<?php $this->renderView('activity');?>

		</div>

		<aside class="cbr-detail-side" aria-label="<?php echo hsc(KText::_('RECOMMENDATION_ABOUT', 'About this recommendation'));?>">
			<?php $this->renderView('side');?>
		</aside>

	</div>

	<?php $this->renderView('dialogs');?>

</article>
