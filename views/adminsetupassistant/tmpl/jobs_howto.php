<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;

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
		<?php if (Cbx::get(OnlyWhere::class)->is(OnlyWhere::SHOP_ADDRESS_IS_ASKED)) { ?>
			<div class="cb-sa-jobs-address mt-3">
				<p><strong><?php echo KText::_('CBX_SITE_ADDRESS_GROUP', 'Address of your shop');?></strong><br><?php echo KText::_('CBX_SITE_ADDRESS_GROUP_NOTE', 'Your server sends some e-mails by itself, such as reminders. It does this with scheduled jobs (cron jobs), which run without anybody opening a page of your shop. Such a job cannot see which domain your shop runs on, so tell it here: the links in these e-mails then lead to your shop.');?></p>
				<?php if (ConfigboxBackOfficePermissions::mayOpenController('adminconfig')) { ?>
					<a class="btn btn-sm btn-outline-primary" href="<?php echo hsc(ConfigboxCommerce2SettingsFields::getSettingsLink('site_address_start'));?>"><?php echo KText::_('SETUP_CHECK_OPEN_SETTING', 'Open the setting');?></a>
				<?php } ?>
			</div>
		<?php } ?>
	</div>
</div>
