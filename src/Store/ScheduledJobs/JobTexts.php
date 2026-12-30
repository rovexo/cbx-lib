<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\ScheduledJobs;

use CbSettings;
use KenedoPlatform;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What the back office says about the scheduled jobs, in the admin's words: each job's name, what does not happen
 * without it, and what the setup assistant says about the server's scheduler on each platform.
 */
class JobTexts
{
    /**
     * @return array{name: string, missing: string, without: string} name (what the job is), missing (what does
     *                                                               not happen on a schedule), without (what
     *                                                               happens instead until the job is set up)
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::getJobTexts')]
    public function getOf(string $jobKey): array
    {
        $hours = $this->getMaintenanceIntervalHours();

        switch ($jobKey) {

            case ScheduledJobs::CHAT_ANALYSIS:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_CHAT_ANALYSIS_NAME', 'Review of the assistant conversations'),
                    'missing' => KText::_('SCHEDULED_JOB_CHAT_ANALYSIS_MISSING', 'The conversations with the AI assistant are not being reviewed on a schedule.'),
                    'without' => KText::_('SCHEDULED_JOB_CHAT_ANALYSIS_WITHOUT', 'Until it is set up, conversations are only analysed when you do it by hand, and old conversations are not deleted.'),
                ];

            case ScheduledJobs::VENDOR_RELAY:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_VENDOR_RELAY_NAME', 'Sending recommendations to the software vendor'),
                    'missing' => KText::_('SCHEDULED_JOB_VENDOR_RELAY_MISSING', 'Recommendations are not being sent to the software vendor on a schedule.'),
                    'without' => KText::_('SCHEDULED_JOB_VENDOR_RELAY_WITHOUT', 'They are sent at the end of the review of the assistant conversations, so setting up that job takes care of this one too. Until then they only go out when someone presses Read them now on Conversations.'),
                ];

            case ScheduledJobs::MATERIALS_SYNC:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_MATERIALS_SYNC_NAME', 'Import from the part sources'),
                    'missing' => KText::_('SCHEDULED_JOB_MATERIALS_SYNC_MISSING', 'The part sources are not being imported on a schedule.'),
                    'without' => \sprintf(KText::_('SCHEDULED_JOB_MATERIALS_SYNC_WITHOUT', 'Until it is set up, parts are only imported during the routine cleanup - about every %s hours, and only while people visit the site - or when you import a source by hand.'), $hours),
                ];

            case ScheduledJobs::WEBHOOKS_DELIVER:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_WEBHOOKS_DELIVER_NAME', 'Webhook delivery'),
                    'missing' => KText::_('SCHEDULED_JOB_WEBHOOKS_DELIVER_MISSING', 'Waiting webhooks are not being sent on a schedule.'),
                    'without' => \sprintf(KText::_('SCHEDULED_JOB_WEBHOOKS_DELIVER_WITHOUT', 'Until it is set up, queued webhooks and new attempts after a failed delivery only go out during the routine cleanup - about every %s hours, and only while people visit the site. The first attempt of a webhook set to At once is not affected.'), $hours),
                ];

            case ScheduledJobs::RECOMMENDATION_REMINDERS:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_RECOMMENDATION_REMINDERS_NAME', 'Reminders about recommendations'),
                    'missing' => KText::_('SCHEDULED_JOB_RECOMMENDATION_REMINDERS_MISSING', 'The daily reminders about recommendations are not being sent on a schedule.'),
                    'without' => KText::_('SCHEDULED_JOB_RECOMMENDATION_REMINDERS_WITHOUT', 'Until it is set up, nobody hears about recommendations past their deadline, and the daily list of new ones is not sent - unless the review of the assistant conversations runs, which sends them too.'),
                ];

            case ScheduledJobs::PAYMENTS_POLL:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_PAYMENTS_POLL_NAME', 'Check on open payments'),
                    'missing' => KText::_('SCHEDULED_JOB_PAYMENTS_POLL_MISSING', 'Open payments are not being checked on a schedule.'),
                    'without' => KText::_('SCHEDULED_JOB_PAYMENTS_POLL_WITHOUT', 'Until it is set up, a payment whose confirmation never reached the store stays open - and its order unpaid - until someone settles it by hand in the payments list.'),
                ];

            case ScheduledJobs::VAT_ID_RECHECK:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_VAT_ID_RECHECK_NAME', 'Check of VAT IDs again'),
                    'missing' => KText::_('SCHEDULED_JOB_VAT_ID_RECHECK_MISSING', 'VAT IDs that the EU\'s VIES service did not answer for are not checked again on a schedule.'),
                    'without' => \sprintf(KText::_('SCHEDULED_JOB_VAT_ID_RECHECK_WITHOUT', 'Until it is set up, they are checked again only during the routine cleanup - about every %s hours, and only while people visit the site - or when you press Check the VAT ID again on an order.'), $hours),
                ];

            case ScheduledJobs::TRACKING_SEND:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_TRACKING_SEND_NAME', 'Conversion events'),
                    'missing' => KText::_('SCHEDULED_JOB_TRACKING_SEND_MISSING', 'Conversion events are not being sent to Google Analytics on a schedule.'),
                    'without' => \sprintf(KText::_('SCHEDULED_JOB_TRACKING_SEND_WITHOUT', 'Until it is set up, they are sent only during the routine cleanup - about every %s hours, and only while people visit the site. Google refuses events older than 72 hours.'), $hours),
                ];

            case ScheduledJobs::CONFIGURATION_LINKS_PRUNE:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_CONFIGURATION_LINKS_PRUNE_NAME', 'Expired short links'),
                    'missing' => KText::_('SCHEDULED_JOB_CONFIGURATION_LINKS_PRUNE_MISSING', 'Expired short links to configurations are not being tidied up on a schedule.'),
                    'without' => \sprintf(KText::_('SCHEDULED_JOB_CONFIGURATION_LINKS_PRUNE_WITHOUT', 'Until it is set up, they are tidied up only during the routine cleanup - about every %s hours, and only while people visit the site. Until then an expired short link keeps its configuration and uploaded files, although it no longer opens them.'), $hours),
                ];

            case ScheduledJobs::TRANSLATION:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_TRANSLATION_NAME', 'Translation of the catalogue'),
                    'missing' => KText::_('SCHEDULED_JOB_TRANSLATION_MISSING', 'Translations do not go on by themselves.'),
                    'without' => KText::_('SCHEDULED_JOB_TRANSLATION_WITHOUT', 'Until it is set up, the catalogue is translated only while the page with the progress is open.'),
                ];

            case ScheduledJobs::SHIPMENTS_UPDATE:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_SHIPMENTS_UPDATE_NAME', 'Status of shipments'),
                    'missing' => KText::_('SCHEDULED_JOB_SHIPMENTS_UPDATE_MISSING', 'Carriers are not being asked for the status of shipments on a schedule.'),
                    'without' => \sprintf(KText::_('SCHEDULED_JOB_SHIPMENTS_UPDATE_WITHOUT', 'Until it is set up, they are asked only during the routine cleanup - about every %s hours, and only while people visit the site. Until then customers may see an old status of their parcels.'), $hours),
                ];

            case ScheduledJobs::LICENCE_REFRESH:
                return [
                    'name'    => KText::_('SCHEDULED_JOB_LICENCE_REFRESH_NAME', 'Licence check'),
                    'missing' => KText::_('SCHEDULED_JOB_LICENCE_REFRESH_MISSING', 'The licence is not being checked on a schedule.'),
                    'without' => KText::_('SCHEDULED_JOB_LICENCE_REFRESH_WITHOUT', 'Until it is set up, the licence is checked only while somebody works in the back office. If nobody does for three days, the add-ons pause until the next check. The shop itself keeps running.'),
                ];

        }

        return $this->getTextsOfOtherJob($jobKey);
    }

    /**
     * The texts of a job that is none of the component's: its key as the name. A store's class names its own
     * jobs here.
     *
     * @return array{name: string, missing: string, without: string}
     */
    protected function getTextsOfOtherJob(string $jobKey): array
    {
        return ['name' => $jobKey, 'missing' => '', 'without' => ''];
    }

    /**
     * What the setup assistant's jobs step says about the server's scheduler on a platform - the platforms differ
     * in what runs the jobs:
     *
     *   joomla     nothing of its own: every job needs a line in the server's scheduler (cron).
     *   wordpress  WP-Cron, WordPress's own scheduler, runs them (the plugin's configbox_scheduled_jobs_tick event
     *              calls JobRunner::runDue('wp-cron') every minute) - as long as the site gets visits and the host
     *              has not switched WP-Cron off.
     *   magento2   Magento's own cron runs them: the module's etc/crontab.xml registers one job in the `default`
     *              group (rovexo_cbx_run_due_jobs, every minute, Cron/RunDueJobs.php) that calls
     *              runDue('magento-cron'). A store runs Magento's cron anyway (bin/magento cron:run in the system
     *              crontab), so the lines are only for one that does not.
     *
     * The vendor relay rides on the conversation review on every platform (it has no line of its own).
     *
     * @param string|null $platform joomla | wordpress | magento2; null = the platform this runs on
     * @return array{intro: string, fallback: string, helpAnchor: string} intro (the step's first paragraph),
     *                fallback (the sentence above the lines where they are only a fallback, else ''), helpAnchor
     *                (the guide's section for this platform)
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::getSchedulerTexts')]
    public function getOfScheduler(?string $platform = null): array
    {
        $platform ??= $this->getPlatformName();

        switch ($platform) {

            case 'magento2':
                return [
                    'intro'      => KText::_('SCHEDULED_JOBS_INTRO_MAGENTO', 'A few things should happen at fixed times, whether or not anybody visits the site. On Magento, Magento\'s own cron takes care of that: ConfigBox adds one job to it that runs each of the jobs below when it is due. Every Magento store runs that cron anyway - bin/magento cron:run in the server\'s crontab - so there is nothing to add here.'),
                    'fallback'   => KText::_('SCHEDULED_JOBS_FALLBACK_MAGENTO', 'Only if your store does not run Magento\'s cron: add these lines to the server\'s scheduler instead. Whoever administers the server adds them.'),
                    'helpAnchor' => 'magento-2',
                ];

            case 'wordpress':
                return [
                    'intro'      => KText::_('SCHEDULED_JOBS_INTRO_WORDPRESS', 'A few things should happen at fixed times, whether or not anybody visits the site. On WordPress, WP-Cron - WordPress\'s own scheduler - runs ConfigBox\'s jobs, so in most cases there is nothing to add. WP-Cron only runs while the site gets visits, though.'),
                    'fallback'   => KText::_('SCHEDULED_JOBS_FALLBACK_WORDPRESS', 'Only if your site is quiet or your host switched WP-Cron off: add these lines to the server\'s scheduler instead. Whoever administers the server adds them.'),
                    'helpAnchor' => 'wordpress',
                ];

        }

        return [
            'intro'      => KText::_('SETUP_ASSISTANT_STEP_JOBS_INTRO', 'A few things should happen at fixed times, whether or not anybody visits the site. That needs lines in the server\'s scheduler (cron) - here are the ones your store needs, ready to copy. Whoever administers the server adds them.'),
            'fallback'   => '',
            'helpAnchor' => 'set-it-up',
        ];
    }

    /**
     * @return int The hours between two rounds of the in-request cleanup (Settings, Maintenance Intervals)
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::getMaintenanceIntervalHours')]
    public function getMaintenanceIntervalHours(): int
    {
        $hours = CbSettings::getInstance()->get('intervals', 24);

        return \max(1, \is_scalar($hours) ? (int) $hours : 0);
    }

    /**
     * @return string "12 Dec 2026 08:10", in the site's time zone
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::formatTime')]
    public function formatTime(int $timestamp): string
    {
        return \date('j M Y H:i', $timestamp);
    }

    /**
     * @return string The name of the platform this runs on: the texts name its scheduler
     */
    protected function getPlatformName(): string
    {
        $name = KenedoPlatform::getName();

        return \is_string($name) ? $name : '';
    }
}
