<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The scheduled jobs: each with its state, when it runs in words, its command with the site's folder shortened, and
 * the whole line for the server's scheduler to copy; how to add them opens under the list (part jobs_howto); Check
 * again asks once more.
 *
 * Hooks: .cb-sa-job[data-job], .cb-sa-job-command, .cb-sa-job-full, .cb-sa-copy[data-copy-target].
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$step = $this->step;
$state = $step['state'];
?>
<?php if (!$state['jobs']) { ?>
	<p class="cb-sa-allclear"><span class="fa fa-check-circle" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_NO_JOBS', 'Nothing needs to run on a schedule for what your store uses right now.');?></p>
<?php } else { ?>
	<?php $schedulerTexts = ConfigboxScheduledJobsHelper::getSchedulerTexts(); ?>
	<?php if ($schedulerTexts['fallback'] !== '') { ?>
		<p class="cb-sa-jobs-fallback"><?php echo hsc($schedulerTexts['fallback']);?></p>
	<?php } ?>
	<ul class="cb-sa-jobs">
		<?php foreach ($state['jobs'] as $job) { ?>
			<li class="cb-sa-job" data-job="<?php echo hsc($job['key']);?>" data-job-state="<?php echo hsc($job['state']);?>">
				<div class="cb-sa-job-head">
					<span class="fa <?php echo $job['warning'] ? 'fa-exclamation-circle cb-sa-job-icon--todo' : 'fa-check-circle cb-sa-job-icon--done';?>" aria-hidden="true"></span>
					<strong><?php echo hsc($job['name']);?></strong>
				</div>
				<?php
				// The state line starts with the job's name ("Check on open payments - last ran …"), which the heading says
				$jobText = (string) $job['text'];
				if ($job['name'] !== '' && strpos($jobText, $job['name']) === 0) {
					$jobText = ltrim(substr($jobText, strlen($job['name'])), " -–:");
					$jobText = mb_strtoupper(mb_substr($jobText, 0, 1)).mb_substr($jobText, 1);
				}
				?>
				<?php if ($jobText !== '') { ?><p class="cb-sa-job-text"><?php echo hsc($jobText);?></p><?php } ?>
				<?php if ($job['line'] !== '') { $reading = ConfigboxSetupAssistant::getCronLineForReading($job['key']); ?>
					<div class="cb-sa-job-line">
						<p class="cb-sa-job-when"><?php echo hsc(sprintf(KText::_('SETUP_JOBS_RUNS', 'Runs %s:'), $reading['when']));?></p>
						<div class="cb-sa-job-copy">
							<code class="cb-sa-job-command" title="<?php echo hsc($job['line']);?>"><?php echo hsc($reading['command']);?></code>
							<code class="cb-sa-job-full" id="cb-sa-job-line-<?php echo hsc($job['key']);?>" hidden><?php echo hsc($job['line']);?></code>
							<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-copy" data-copy-target="cb-sa-job-line-<?php echo hsc($job['key']);?>">
								<span class="fa fa-copy" aria-hidden="true"></span> <span class="cb-sa-copy-text"><?php echo KText::_('SETUP_JOBS_COPY_LINE', 'Copy the whole line');?></span>
							</button>
						</div>
					</div>
				<?php } ?>
			</li>
		<?php } ?>
	</ul>
	<?php $this->renderView('jobs_howto'); ?>
	<button type="button" class="btn btn-outline-primary cb-sa-check-again">
		<span class="cb-sa-idle"><span class="fa fa-sync" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_CHECK_AGAIN', 'Check again');?></span>
		<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_CHECKING', 'Checking…');?></span>
	</button>
<?php } ?>
