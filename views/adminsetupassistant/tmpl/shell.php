<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A step of the setup assistant: the header with the progress, the phases, the list of steps and the step itself.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<div class="cb-sa">

	<?php $this->renderView('header'); ?>

	<?php $this->renderView('phase_strip'); ?>

	<div class="cb-sa-layout">

		<?php $this->renderView('step_list'); ?>

		<section class="cb-sa-step card" aria-labelledby="cb-sa-step-title" data-step-key="<?php echo hsc($this->currentKey);?>" data-step-state="<?php echo hsc($this->step['state']['state']);?>">
			<div class="card-body">

				<?php $this->renderView('step_header'); ?>

				<?php $this->renderView('step_more'); ?>

				<?php $this->renderView('step_readonly'); ?>

				<?php $this->renderView('step_validation'); ?>

				<?php $this->renderView('step_missing'); ?>

				<form class="cb-sa-body" novalidate>
					<?php $this->renderView('step_body'); ?>
				</form>

				<div class="cb-sa-error alert alert-danger" role="alert" hidden></div>

				<?php if ($this->legalDialogNeeded) { $this->renderView('legaltext_dialog'); } ?>

			</div>

			<?php $this->renderView('step_footer'); ?>
		</section>

	</div>

	<?php $this->renderView('dialog_leave'); ?>

	<div class="cb-sa-toast-region" aria-live="polite"></div>

</div>
