<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The overview: a ring with the progress, and every phase with its steps - each with its state and Set up or Finish.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$progress = $this->progress;
?>
<div class="cb-sa cb-sa-overview">

	<header class="cb-sa-overview-head">
		<?php echo ConfigboxSetupAssistant::getRingHtml($progress['done'], $progress['total'], $progress['readyToSell']);?>
		<div class="cb-sa-overview-text">
			<h1 class="cb-sa-header-title"><?php echo KText::_('SETUP_ASSISTANT_TITLE', 'Setup assistant');?></h1>
			<p class="cb-sa-header-count">
				<?php echo hsc(sprintf(KText::_('SETUP_HEADER_DONE', '%1$d of %2$d done'), $progress['done'], $progress['total']));?>
				· <?php echo $progress['readyToSell'] ? KText::_('SETUP_HEADER_READY', 'ready to sell') : hsc(sprintf(KText::_('SETUP_HEADER_REQUIRED_LEFT', '%d required left'), count($progress['requiredLeft'])));?>
				<?php if ($progress['open']) { ?> · <?php echo hsc(sprintf(KText::_('SETUP_OVERVIEW_OPTIONAL', '%d optional things open'), count($progress['open'])));?><?php } ?>
			</p>
		</div>
		<div class="cb-sa-header-actions">
			<a class="btn btn-outline-secondary cb-sa-close" href="<?php echo hsc($this->urlDashboard);?>"><?php echo KText::_('SETUP_ASSISTANT_CLOSE', 'Close');?></a>
			<a class="btn btn-primary cb-sa-start" href="<?php echo hsc($this->firstOpenUrl);?>"><?php echo KText::_('SETUP_OVERVIEW_CONTINUE', 'Continue with the next open step');?> <span class="fa fa-arrow-right" aria-hidden="true"></span></a>
		</div>
	</header>

	<div class="cb-sa-overview-phases">
		<?php foreach ($this->phases as $phaseKey => $phase) { ?>
			<section class="card cb-sa-card cb-sa-overview-phase" data-phase="<?php echo hsc($phaseKey);?>">
				<div class="card-body">
					<h2 class="cb-sa-card-title"><span class="fa <?php echo hsc($phase['icon']);?>" aria-hidden="true"></span> <?php echo hsc($phase['title']);?> <span class="cb-sa-list-phase-count"><?php echo (int) $phase['done'];?>/<?php echo (int) $phase['total'];?></span></h2>
					<ul class="cb-sa-overview-steps">
						<?php foreach (array_merge($phase['steps'], ($phase['endStep'] !== '') ? array($phase['endStep']) : array()) as $stepKey) { $listStep = $this->steps[$stepKey]; $isDone = ($listStep['state']['state'] === ConfigboxSetupAssistant::STEP_DONE); ?>
							<li data-step-key="<?php echo hsc($stepKey);?>" data-step-state="<?php echo hsc($listStep['state']['state']);?>">
								<span class="cb-sa-steps-mark cb-sa-steps-mark--<?php echo hsc($listStep['state']['badgeType']);?>" aria-hidden="true"><?php if ($isDone) { ?><span class="fa fa-check"></span><?php } ?></span>
								<span class="cb-sa-steps-text">
									<span class="cb-sa-overview-step-title"><?php echo hsc($listStep['title']);?><?php if ($listStep['state']['isNew']) { ?> <span class="badge cb-sa-badge cb-sa-badge--new"><?php echo KText::_('SETUP_STATE_NEW', 'New');?></span><?php } ?></span>
									<span class="cb-sa-steps-state cb-sa-steps-state--<?php echo hsc($listStep['state']['badgeType']);?>"><?php echo hsc($listStep['state']['badge']);?></span>
								</span>
								<a class="btn btn-sm <?php echo $isDone ? 'btn-link' : 'btn-outline-primary';?>" href="<?php echo hsc($listStep['url']);?>"><?php echo $isDone ? KText::_('SETUP_OPEN', 'Open') : (($listStep['state']['state'] === ConfigboxSetupAssistant::STEP_TODO) ? KText::_('SETUP_FINISH', 'Finish') : KText::_('SETUP_SET_UP', 'Set up'));?><span class="visually-hidden"> – <?php echo hsc($listStep['title']);?></span></a>
							</li>
						<?php } ?>
					</ul>
				</div>
			</section>
		<?php } ?>
	</div>

</div>
