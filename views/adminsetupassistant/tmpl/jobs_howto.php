<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The jobs step, under the jobs: how the lines get into the server's scheduler, in plain words - a button opens it
 * right here, and the full guide opens in the help panel beside the step (not a link away).
 *
 * Hooks: .cb-sa-jobs-howto-toggle[aria-expanded], .cb-sa-jobs-howto, .cb-help-article-link (the help panel).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$schedulerTexts = ConfigboxScheduledJobsHelper::getSchedulerTexts();
?>
<div class="cb-sa-jobs-howto-box">
	<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-jobs-howto-toggle" aria-expanded="false" aria-controls="cb-sa-jobs-howto">
		<?php echo KText::_('SETUP_JOBS_HOWTO_TOGGLE', 'How to add them to the scheduler');?> <span class="fa fa-chevron-down cb-sa-jobs-howto-chevron" aria-hidden="true"></span>
	</button>
	<div class="cb-sa-jobs-howto" id="cb-sa-jobs-howto" hidden>
		<p><?php echo KText::_('SETUP_JOBS_HOWTO_WHAT', 'Your server has a scheduler (often called “cron”) that starts commands at set times. The lines above tell it what to start and when.');?></p>
		<p><?php echo KText::_('SETUP_JOBS_HOWTO_WHO', 'Whoever looks after your server or hosting adds them once – in the hosting panel under “Cron jobs”, or on the server with crontab -e. Copy each whole line; the shortened folder above is only for reading.');?></p>
		<p><?php echo KText::_('SETUP_JOBS_HOWTO_THEN', 'Then come back and press “Check again”: once a job has run, it shows its time here.');?></p>
		<?php echo str_replace('class="cb-help-article-link"', 'class="btn btn-sm btn-outline-primary cb-help-article-link"', ConfigboxHelpHelper::getArticleLinkHtml(ConfigboxScheduledJobsHelper::HELP_ARTICLE, KText::_('SETUP_JOBS_HOWTO_GUIDE', 'Open the full guide'), $schedulerTexts['helpAnchor']));?>
	</div>
</div>
