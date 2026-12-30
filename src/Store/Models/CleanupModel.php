<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use CbSettings;
use Commerce2QuoteService;
use ConfigboxAdminAssistantHelper;
use ConfigboxAgentLogHelper;
use ConfigboxBomHelper;
use ConfigboxCommerce2Provisional;
use ConfigboxConfiguration;
use ConfigboxConfigurationLinks;
use ConfigboxModelOrders;
use ConfigboxOauthHelper;
use ConfigboxPartSyncHelper;
use ConfigboxPhoneUpgradeHelper;
use ConfigboxQuestion;
use ConfigboxQuestionUpload;
use ConfigboxScheduledJobsHelper;
use ConfigboxStaffAudit;
use ConfigboxTaxTreatment;
use ConfigboxTracking;
use ConfigboxUpdateHelper;
use ConfigboxVatIdValidation;
use ConfigboxVisualization;
use ConfigboxWebhookHelper;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Api\Keys\KeyReminders;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Updates\Updates;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelKeeping;
use Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentUpdates;
use Rovexo\CbxCore\Store\ScheduledJobs\JobNeeds;
use Rovexo\CbxCore\Store\ScheduledJobs\ScheduledJobs;

use function array_splice;
use function count;
use function implode;
use function intval;

#[LegacyName('ConfigboxModelCleanup')]
class CleanupModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'cleanup';

    /**
     * When this clean-up began (UTC)
     *
     * @var int
     */
    protected $tsNow;

    /**
     * Everything the store no longer keeps goes, when the interval of the settings has passed.
     *
     * @return void
     */
    public function cleanUp()
    {

        $this->tsNow = (int) KenedoTimeHelper::getFormattedOnly('NOW', 'timestamp');

        if ($this->isTimeForCleanup()) {

            // Not while an update is at work or stopped half way: what the clean-up looks things up in may be missing then,
            // and it would delete what is still needed. A later request does it.
            if ($this->isUpdateUnfinished()) {
                KLog::log('An update of the database is not finished. The cleanup waits for it.', 'cleanup');
                return;
            }

            KLog::log('Current time is '. KenedoTimeHelper::getFormattedOnly((string) $this->tsNow, 'datetime').'. All times UTC.', 'cleanup');

            try {

                $this->setLastCleanupTs($this->tsNow);
                $this->cleanupTemporaryUsers();
                $this->cleanupUnorderedOrderRecords();
                $this->markExpiredQuotes();
                $this->settleProvisionalOrders();
                $this->deleteExpiredLabels();
                $this->pruneConfigurationLinks();
                $this->updateShipments();
                $this->pruneShippingLabels();
                $this->remindOfEndingKeys();
                $this->sweepOrphanedUploads();
                $this->deleteExpiredAssistantConversations();
                $this->pruneAgentLog();
                $this->pruneStaffAudit();
                $this->pruneTrackingEvents();
                $this->prunePhoneAssumptions();
                $this->pruneLogFiles();
                $this->pruneVisualizations();
                $this->pruneOauth();
                $this->syncPartSources();
                $this->deliverWebhooks();
                $this->recheckVatIds();

            } catch (Exception $e) {

                $msg = 'Cleanup failed. Exception message was "'.$e->getMessage().'", on line '.$e->getLine();
                KLog::log($msg, 'cleanup');
                KLog::log($msg, 'error');

            }

        }
    }

    /**
     * Generated product images nobody has needed since (ConfigboxVisualization::KEEP_DAYS). Orders have their own copies.
     *
     * @return void
     */
    protected function pruneVisualizations()
    {
        ConfigboxVisualization::prune();
    }

    /**
     * Labels of parcels that left long ago, and files whose order is gone (Dispatch\LabelKeeping).
     *
     * @return void
     */
    protected function pruneShippingLabels()
    {
        if (ConfigboxUpdateHelper::tableExists('#__cbx_packages') == false) {
            return;
        }
        try {
            $deleted = Cbx::get(LabelKeeping::class)->prune();
            if ($deleted) {
                KLog::log('Dispatch: '.$deleted.' shipping label(s) deleted.', 'cleanup');
            }
        } catch (Exception $e) {
            KLog::log('Deleting old shipping labels failed: '.$e->getMessage(), 'error');
        }
    }

    /**
     * Quotes past their validity get the status expired (Commerce2QuoteService::markExpiredQuotes()).
     *
     * @return void
     */
    protected function markExpiredQuotes()
    {
        if (ConfigboxUpdateHelper::tableExists('#__cbx_quote') == false) {
            return;
        }
        try {
            $marked = Commerce2QuoteService::markExpiredQuotes(true);
            if ($marked) {
                KLog::log('Quotes: '.$marked.' past their validity marked expired.', 'cleanup');
            }
        } catch (Exception $e) {
            KLog::log('Marking expired quotes failed: '.$e->getMessage(), 'error');
        }
    }

    /**
     * Orders that wait for their online payment (ConfigboxCommerce2Provisional): open payments are asked about at
     * the provider - one paid while no webhook reached us becomes its order now -, and provisional orders older than
     * the retention that never saw money are dropped.
     *
     * @return void
     */
    protected function settleProvisionalOrders()
    {
        if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'awaiting_payment') == false) {
            return;
        }
        try {
            $report = ConfigboxCommerce2Provisional::housekeeping();
            if ($report['settled'] || $report['dropped']) {
                KLog::log('Commerce: '.$report['settled'].' waiting order(s) paid meanwhile became orders; '.$report['dropped'].' never-paid one(s) dropped.', 'cleanup');
            }
        } catch (Exception $e) {
            KLog::log('Settling the orders that wait for their payment failed: '.$e->getMessage(), 'error');
        }
    }

    /**
     * VAT IDs VIES did not answer for when a quote or order was made are asked about again - the floor under the
     * scheduled job configbox:vatids:recheck (ConfigboxVatIdValidation::recheckPending()).
     *
     * @return void
     */
    protected function recheckVatIds()
    {
        if (ConfigboxUpdateHelper::tableExists('#__cbx_vat_id_check') == false || !ConfigboxTaxTreatment::storeAppliesEuRules()) {
            return;
        }
        try {
            $report = ConfigboxVatIdValidation::recheckPending(20, ConfigboxScheduledJobsHelper::TRIGGER_MAINTENANCE);
            if ($report['checked']) {
                KLog::log('VAT IDs: '.$report['checked'].' asked about again for '.$report['documents'].' document(s): '.$report['valid'].' valid, '.$report['invalid'].' invalid, '.$report['unavailable'].' still without an answer.', 'cleanup');
            }
        } catch (Exception $e) {
            KLog::log('Checking VAT IDs again failed: '.$e->getMessage(), 'error');
        }
    }

    /**
     * Sends the webhook deliveries that are due - queued ones, and failed ones whose retry is now -
     * and drops the delivery log's old rows. A cron running configbox:webhooks:deliver does the same
     * more often; this is the floor - recorded as a maintenance run, which the back office does not
     * take for the scheduled job (ConfigboxScheduledJobsHelper).
     *
     * @return void
     * @see ConfigboxWebhookHelper::deliverDue()
     */
    protected function deliverWebhooks()
    {

        $report = ConfigboxWebhookHelper::deliverDue(200, false, ConfigboxScheduledJobsHelper::TRIGGER_MAINTENANCE);
        $pruned = ConfigboxWebhookHelper::pruneDeliveries(30);

        if ($report['attempted'] || $pruned) {
            KLog::log('Webhooks: '.$report['attempted'].' attempted, '.$report['delivered'].' delivered, '.$report['failed'].' failed, '.$report['dead'].' given up; '.$pruned.' old deliveries removed.', 'cleanup');
        }

    }

    /**
     * Removes the registered OAuth clients nobody uses (registration is open to the internet) and the
     * authorization codes past their expiry.
     *
     * @return void
     * @see ConfigboxOauthHelper::prune()
     */
    protected function pruneOauth()
    {

        $report = ConfigboxOauthHelper::prune();

        if ($report['clients'] || $report['codes'] || $report['refreshTokens']) {
            KLog::log('OAuth: '.$report['clients'].' unused registered clients, '.$report['refreshTokens'].' of their refresh tokens and '.$report['codes'].' expired authorization codes removed.', 'cleanup');
        }

    }

    /**
     * Imports from every active part source: what changed, and once a day everything - so the parts
     * catalogue follows the ERP without anyone pressing a button. A source that fails is a log line
     * and a red status on the source, never a reason to stop the rest of the cleanup.
     *
     * @return void
     * @see ConfigboxPartSyncHelper::runScheduled()
     */
    protected function syncPartSources()
    {

        // Part sources are the bill of materials add-on.
        if (!ConfigboxBomHelper::isAvailable()) {
            return;
        }

        foreach (ConfigboxPartSyncHelper::runScheduled(ConfigboxScheduledJobsHelper::TRIGGER_MAINTENANCE) as $result) {
            KLog::log('Part source "'.$result['title'].'" ('.$result['id'].'): '.$result['status'].' - '.$result['message'], 'cleanup');
        }

    }

    /**
     * Short links whose time is up let go of their selections. Before the upload sweep, so that their files go with it.
     * The floor under the scheduled job configbox:configurationlinks:prune (ConfigboxConfigurationLinks::prune()).
     *
     * @return void
     */
    protected function pruneConfigurationLinks()
    {
        $report = ConfigboxConfigurationLinks::prune(ConfigboxScheduledJobsHelper::TRIGGER_MAINTENANCE);
        if ($report['expired'] || $report['removed']) {
            KLog::log('Configuration links: '.$report['expired'].' short link(s) expired, '.$report['removed'].' long-expired one(s) removed.', 'cleanup');
        }
    }

    /**
     * Asks the carriers where the orders' parcels are. The floor under the scheduled job configbox:shipments:update;
     * an unreachable carrier must not stop the clean-up.
     *
     * @return void
     */
    protected function updateShipments()
    {
        if (!Cbx::get(JobNeeds::class)->isNeeded(ScheduledJobs::SHIPMENTS_UPDATE)) {
            return;
        }
        try {
            $report = Cbx::get(ShipmentUpdates::class)->run(ConfigboxScheduledJobsHelper::TRIGGER_MAINTENANCE, 50);
            if ($report['asked']) {
                KLog::log('Shipments: '.$report['asked'].' asked about, '.$report['changed'].' with a new status.', 'cleanup');
            }
        } catch (\Throwable $e) {
            KLog::logException($e);
        }
    }

    /**
     * The owner of a personal key hears two weeks ahead that it ends. A mail server that fails must not stop the clean-up.
     *
     * @return void
     */
    protected function remindOfEndingKeys()
    {
        try {
            $sent = Cbx::get(KeyReminders::class)->send();
            if ($sent) {
                KLog::log('Keys: '.$sent.' owner(s) told that a personal key ends soon.', 'cleanup');
            }
        } catch (\Throwable $e) {
            KLog::logException($e);
        }
    }

    /**
     * Removes the upload files no stored selection names any more - the ones the position hooks could
     * not reach (a configuration never finished keeps its selections in the session only, which
     * expires), and everything older installs accumulated before the hooks existed. Runs AFTER the
     * carts and orders above are gone, so their files count as unreferenced in the same round.
     *
     * @return void
     * @see ConfigboxQuestionUpload::sweepOrphanedFiles()
     */
    protected function sweepOrphanedUploads()
    {

        // The question type classes load lazily, by type name, through the question class
        $uploadType = ConfigboxQuestion::getTypeClassName('upload');

        if ($uploadType === null) {
            return;
        }

        $report = $uploadType::sweepOrphanedFiles(ConfigboxConfigurationLinks::getUploadGraceSeconds($uploadType::SWEEP_MIN_AGE_SECONDS));

        KLog::log('Upload sweep of '.$report['dir'].': '.$report['scanned'].' file(s), '.$report['referenced'].' referenced, '
            .$report['removed'].' orphan(s) removed ('.$report['bytes'].' bytes), '.$report['kept_young'].' younger than the grace period left alone.', 'cleanup');

    }

    /**
     * The authoring assistant's conversations 60 days after their last message, with the images
     * uploaded into them. Last, so a failure here cannot stop the order cleanup above.
     *
     * @return void
     * @see ConfigboxAdminAssistantHelper::pruneExpiredConversations()
     */
    protected function deleteExpiredAssistantConversations()
    {

        $report = ConfigboxAdminAssistantHelper::pruneExpiredConversations();

        KLog::log('Authoring assistant: deleted '.$report['conversations'].' conversation(s) and '.$report['uploads']
            .' uploaded file(s) older than '.ConfigboxAdminAssistantHelper::CONVERSATION_RETENTION_DAYS.' days.', 'cleanup');

    }

    /**
     * Removes the agent activity entries the store no longer keeps - "Keep agent activity for this
     * many days" in the settings, and the shorter time for the finest entries.
     *
     * @return void
     * @see ConfigboxAgentLogHelper::prune()
     */
    protected function pruneAgentLog()
    {

        $report = ConfigboxAgentLogHelper::prune();

        if ($report['removed']) {
            KLog::log('Agent activity: removed '.$report['removed'].' entr'.(($report['removed'] === 1) ? 'y' : 'ies').' ('.$report['expired'].' older than '.$report['days'].' days, '
                .$report['expiredDetail'].' of the finest level older than '.$report['detailDays'].' days); '.$report['remaining'].' kept.', 'cleanup');
        }

    }

    /**
     * Removes put-aside log files older than "Keep log files for (days)" (Settings, Data protection). The file
     * being written is never removed; a file is put aside when it reaches the size limit (KLog::rotateIfTooBig()).
     *
     * @return void
     */
    protected function pruneLogFiles()
    {
        $removed = KLog::removeRotatedFiles();
        if ($removed) {
            KLog::log('Log files: removed '.count($removed).' put-aside file(s) older than '.KLog::getLimits()['retentionDays'].' days: '.implode(', ', $removed).'.', 'cleanup');
        }
    }

    /**
     * Removes staff activity entries older than "Keep staff activity for (days)" (Settings, Data protection). Nothing
     * while it is 0, the default.
     *
     * @return void
     * @see ConfigboxStaffAudit::prune()
     */
    protected function pruneStaffAudit()
    {
        $removed = ConfigboxStaffAudit::prune();
        if ($removed) {
            KLog::log('Staff activity: removed '.$removed.' entries older than '.(int) CbSettings::getInstance()->get('staff_audit_retention_days', 0).' days.', 'cleanup');
        }
    }

    /**
     * Sends the tracking events that still wait (the floor under the scheduled job) and removes the ones older than the
     * store keeps them.
     *
     * @return void
     */
    protected function pruneTrackingEvents()
    {
        if (ConfigboxTracking::isEnabled() && ConfigboxTracking::getGa4Sender() === 'server') {
            ConfigboxTracking::sendQueued(200, ConfigboxScheduledJobsHelper::TRIGGER_MAINTENANCE);
        }
        $removed = ConfigboxTracking::prune();
        if ($removed) {
            KLog::log('Conversion tracking: removed '.$removed.' events.', 'cleanup');
        }
    }

    /**
     * What phone numbers looked like before their country code was assumed is kept for a while only.
     *
     * @return void
     */
    protected function prunePhoneAssumptions()
    {
        $removed = ConfigboxPhoneUpgradeHelper::prune();
        if ($removed) {
            KLog::log('Phone numbers: removed the text from before of '.$removed.' numbers whose country code was assumed more than '.ConfigboxPhoneUpgradeHelper::KEEP_DAYS.' days ago.', 'cleanup');
        }
    }

    /**
     * @return bool Whether the database is in between two versions
     */
    protected function isUpdateUnfinished()
    {
        return Cbx::get(Updates::class)->isUnfinished();
    }

    /**
     * @return string|null UTC timestamp; null when there was none yet
     */
    public function getLastCleanupTs()
    {
        $db = KenedoPlatform::getDb();
        $query = "SELECT `value` FROM `#__cbx_system_vars` WHERE `key` = 'last_cleanup'";
        $db->setQuery($query);
        $lastCleanup = $db->loadResult();
        return $lastCleanup;
    }

    /**
     * @param int $timestamp
     * @return void
     */
    protected function setLastCleanupTs($timestamp)
    {

        KLog::log('Setting last clean up time to '.KenedoTimeHelper::getFormattedOnly((string) $timestamp, 'datetime'), 'cleanup');

        $db = KenedoPlatform::getDb();
        $query = "REPLACE INTO `#__cbx_system_vars` SET `key` = 'last_cleanup', `value` = '".intval($timestamp)."'";
        $db->setQuery($query);
        $db->query();
    }

    /**
     * @return bool
     */
    protected function isTimeForCleanup()
    {

        $lastCleanup = $this->getLastCleanupTs();
        if ($lastCleanup === null) {
            $logMessage = 'No previous cleanups recorded, assuming it is time for cleanup.';
            KLog::log($logMessage, 'cleanup');
            return true;
        }

        $tsNextCleanup = intval($lastCleanup) + (CbSettings::getInstance()->get('intervals', 0) * 3600);
        if ($this->tsNow > $tsNextCleanup) {
            $logMessage  = 'Time for cleanup. ';
            $logMessage .= 'Last cleanup was '.KenedoTimeHelper::getFormattedOnly((string) $lastCleanup, 'datetime').'. ';
            $logMessage .= 'Interval is '.CbSettings::getInstance()->get('intervals', 0).' hours. All times GMT.';
            KLog::log($logMessage, 'cleanup');
            return true;
        } else {
            $logMessage  = 'Too early for cleanup. Next time will be '. KenedoTimeHelper::getFormattedOnly((string) $tsNextCleanup, 'datetime').'. ';
            $logMessage .= 'Last cleanup was '.KenedoTimeHelper::getFormattedOnly((string) $lastCleanup, 'datetime').'. ';
            $logMessage .= 'Interval is '.CbSettings::getInstance()->get('intervals', 0).' hours. All times GMT.';
            KLog::log($logMessage, 'debug');
            return false;
        }
    }

    /**
     * Removes the classic order records nobody ordered, once they are older than the settings keep them.
     *
     * @return bool False when some could not be deleted
     */
    protected function cleanupUnorderedOrderRecords()
    {

        $minimumTimestamp = $this->tsNow - (CbSettings::getInstance()->get('unorderedtime', 0) * 3600);

        $logMessage  = 'Unorderedtime says '. CbSettings::getInstance()->get('unorderedtime', 0).' hours.';
        KLog::log($logMessage, 'cleanup');

        $logMessage  = 'Searching for order records with status 0 or 1 older than '. KenedoTimeHelper::getFormattedOnly((string) $minimumTimestamp, 'datetime').'. That would be '.CbSettings::getInstance()->get('unorderedtime', 0).' hours old.';
        KLog::log($logMessage, 'cleanup');

        $db = KenedoPlatform::getDb();
        $query = 'SELECT `id` FROM #__cbx_classic_order_records WHERE `status` IN (0, 1) AND UNIX_TIMESTAMP(`created_on`) < '.intval($minimumTimestamp);
        $db->setQuery($query);
        $orderIdsToDelete = $db->loadResultList();

        if (count($orderIdsToDelete) == 0) {
            KLog::log('No order records to delete.', 'cleanup');
            return true;
        }

        KLog::log('Deleting '.intval(count($orderIdsToDelete)).' order records with status 0 or 1 (Unordered and in Checkout).', 'cleanup');

        $success = $this->deleteOrders($orderIdsToDelete);

        if (!$success) {
            KLog::log('Deleting order in checkout failed.', 'cleanup');
            return false;
        }

        return true;

    }

    /**
     * Removes all temporary users (along with their carts, orders and connected data)
     * @return bool true if no errors occurred, false otherwise
     */
    protected function cleanupTemporaryUsers()
    {

        $minimumTimestampUser = $this->tsNow - (CbSettings::getInstance()->get('usertime', 0) * 3600);

        $logMessage  = 'Usertime says '. CbSettings::getInstance()->get('usertime', 0). ' hours.';
        KLog::log($logMessage, 'cleanup');

        $logMessage  = 'Searching for temporary users older than '. KenedoTimeHelper::getFormattedOnly((string) $minimumTimestampUser, 'datetime').'. That would be '.CbSettings::getInstance()->get('usertime', 0).' hours old.';
        KLog::log($logMessage, 'cleanup');

        $db = KenedoPlatform::getDb();

        while (count($this->getOldTemporaryUsers($minimumTimestampUser))) {

            $userIdsToDelete = $this->getOldTemporaryUsers($minimumTimestampUser);

            if (count($userIdsToDelete) == 0) {
                KLog::log('No old users to delete.', 'cleanup');
                return true;
            }

            KLog::log('Starting to delete '.intval(count($userIdsToDelete)).' temporary users.', 'cleanup');

            KLog::log('Checking those users\' carts. Dealing with 100 user carts at a time.', 'cleanup');
            $query = 'SELECT `id` FROM `#__cbx_carts` WHERE `user_id` IN ('.implode(',', $userIdsToDelete).')';
            $db->setQuery($query);
            $cartIds = $db->loadResultList();

            KLog::log('Got '.intval(count($cartIds)).' carts to delete for this user delete portion.', 'cleanup');

            $success = $this->deleteCarts($cartIds);
            if (!$success) {
                KLog::log('Deleting carts failed.', 'cleanup');
                return false;
            }

            $query = 'SELECT `id` FROM `#__cbx_classic_order_records` WHERE `user_id` IN ('.implode(',', $userIdsToDelete).')';
            $db->setQuery($query);
            $orderIdsToDelete = $db->loadResultList();
            KLog::log('Got '.intval(count($orderIdsToDelete)).' order records to delete for this user delete portion.', 'cleanup');
            $success = $this->deleteOrders($orderIdsToDelete);

            if (!$success) {
                KLog::log('Deleting orders failed.', 'cleanup');
                return false;
            }

            KLog::log('Got '.intval(count($userIdsToDelete)).' users to delete for this user delete portion.', 'cleanup');

            $query = 'DELETE FROM `#__cbx_users` WHERE `id` IN ('.implode(',', $userIdsToDelete).')';
            $db->setQuery($query);
            $success = $db->query();
            if (!$success) {
                KLog::log('Deleting users failed.', 'cleanup');
                return false;
            }

        }

        return true;

    }

    /**
     * @param int $minimumTimestampUser
     * @return int[]
     */
    protected function getOldTemporaryUsers($minimumTimestampUser)
    {
        $db = KenedoPlatform::getDb();
        $query = "
			SELECT `id` 
			FROM `#__cbx_users` 
			WHERE `is_temporary` = '1' AND UNIX_TIMESTAMP(`created`) < ".intval($minimumTimestampUser).'
			LIMIT 0, 200';
        $db->setQuery($query);

        return array_map('intval', $db->loadResultList());
    }

    /**
     * @param array<array-key, int|float|string|null> $orderIds
     * @return bool
     */
    protected function deleteOrders($orderIds)
    {

        // delete() THROWS on refusal since the exceptions conversion. The cleanup treats a refusal
        // as "not deleted this round" and carries on - a scheduled cleanup must not die (and leave
        // the rest of its batch undone) because one order refuses.
        $model = KenedoModel::getModel(ConfigboxModelOrders::class);

        try {
            $model->delete(array_map('intval', $orderIds));
            return true;
        } catch (KenedoException $e) {
            KLog::log('Order cleanup could not delete orders '.implode(',', $orderIds).': '.$e->getMessage(), 'warning');
            return false;
        }
    }

    /**
     * Removes carts with their positions and what the positions' selections own.
     *
     * @param array<array-key, int|float|string|null> $cartIds
     * @return bool
     */
    protected function deleteCarts($cartIds)
    {

        while (count($cartIds)) {
            $cartIdsToDelete = array_splice($cartIds, 0, 100);

            $db = KenedoPlatform::getDb();
            $query = 'SELECT `id` FROM `#__cbx_cart_positions` WHERE `cart_id` IN ('.implode(',', $cartIdsToDelete).')';
            $db->setQuery($query);
            $positionIds = $db->loadResultList();

            // Each question releases what its selection owns before the rows go (the upload type
            // deletes its file). Per position through the same path the cart's remove takes; the bulk
            // DELETE below stays as the safety net for anything the hooks left.
            foreach ($positionIds as $positionId) {
                try {
                    ConfigboxConfiguration::getInstance((int) $positionId)->discardSelections();
                } catch (Exception $e) {
                    KLog::log('Discarding the selections of position '.$positionId.' failed, its rows are deleted anyway: '.$e->getMessage(), 'cleanup');
                }
            }

            if (count($positionIds)) {
                $query = 'DELETE FROM `#__cbx_cart_position_configurations` WHERE `cart_position_id` IN ('.implode(', ', $positionIds).')';
                $db->setQuery($query);
                $success = $db->query();

                if (!$success) {
                    KLog::log('Removing cart position configurations failed.', 'cleanup');
                    return false;
                }
            }

            $query = 'DELETE FROM `#__cbx_cart_positions` WHERE `cart_id` IN ('.implode(',', $cartIdsToDelete).')';
            $db->setQuery($query);
            $success = $db->query();

            if (!$success) {
                KLog::log('Removing cart positions failed.', 'cleanup');
                return false;
            }

            $query = 'DELETE FROM `#__cbx_carts` WHERE `id` IN ('.implode(',', $cartIdsToDelete).')';
            $db->setQuery($query);
            $success = $db->query();

            if (!$success) {
                KLog::log('Removing carts failed.', 'cleanup');
                return false;
            }

        }

        return true;

    }

    /**
     * Forgets the words addresses had, once they are older than the settings keep them.
     *
     * @return void
     */
    protected function deleteExpiredLabels()
    {

        $mimimumTimestamp = $this->tsNow - (CbSettings::getInstance()->get('labelexpiry', 0) * 86400);

        $db = KenedoPlatform::getDb();
        $query = 'DELETE FROM `#__cbx_oldlabels` WHERE `created` < '.$mimimumTimestamp;
        $db->setQuery($query);
        $db->query();

    }

}
