<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use CbSettings;
use ConfigboxApiTokenHelper;
use ConfigboxBomHelper;
use ConfigboxCommerce2Settings;
use ConfigboxComplianceRules;
use ConfigboxHelpHelper;
use ConfigboxOss;
use ConfigboxPrivateFolders;
use ConfigboxScheduledJobsHelper;
use ConfigboxTaxReport;
use ConfigboxUpdateHelper;
use ConfigboxUrlRewritingHelper;
use ConfigboxVatIdValidation;
use DateTime;
use DateTimeZone;
use Exception;
use Imagick;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Files\Files as KenedoFileHelper;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Framework\Platform\HostOrders;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;
use Throwable;

use function array_filter;
use function array_map;
use function array_slice;
use function array_sum;
use function count;
use function ctype_digit;
use function extension_loaded;
use function file_get_contents;
use function floor;
use function function_exists;
use function get_loaded_extensions;
use function implode;
use function in_array;
use function ini_get;
use function intval;
use function is_array;
use function is_dir;
use function is_file;
use function is_writable;
use function method_exists;
use function parse_ini_file;
use function realpath;
use function restore_error_handler;
use function round;
use function set_error_handler;
use function sprintf;
use function str_replace;
use function stream_get_transports;
use function stripos;
use function stristr;
use function strstr;
use function strtotime;
use function substr;
use function trim;
use function version_compare;

#[LegacyName('ConfigboxModelDashboard')]
class DashboardModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'dashboard';

    /**
     * @var string|null The last message PHP gave while a language file was read
     */
    protected static $error;

    /** @var stdClass[]|null What getIssues() found, for this request */
    protected $issues = null;

    /**
     * The database server's variables by name.
     *
     * @return array<string, float|int|string>
     */
    public function getDbSettings()
    {
        $db = KenedoPlatform::getDb();
        $query = 'SHOW VARIABLES';
        $db->setQuery($query);
        $vars = $db->loadResultList('Variable_name', 'Value');
        return $vars;
    }

    /**
     * The database server's counters by name.
     *
     * @return array<string, float|int|string>
     */
    public function getDbStats()
    {
        $db = KenedoPlatform::getDb();
        $query = 'SHOW STATUS';
        $db->setQuery($query);
        $vars = $db->loadResultList('Variable_name', 'Value');
        return $vars;
    }

    /**
     * The names of PHP's loaded extensions.
     *
     * @return string[]
     */
    public function getPhpExtensions()
    {
        $extensions = get_loaded_extensions();
        return $extensions;
    }

    /**
     * How full the server's caches are.
     *
     * @return array<string, stdClass> By key: title, unit, total, used, free, percentageFree, percentageUsed
     */
    public function getCurrentStats()
    {

        $dbSettings = $this->getDbSettings();
        $dbStats = $this->getDbStats();

        $stats = [];

        // Buffer pool size
        $totalSize = (float) $dbSettings['innodb_buffer_pool_size'];
        $totalPages = (float) $dbStats['Innodb_buffer_pool_pages_total'];
        $freePages = (float) $dbStats['Innodb_buffer_pool_pages_free'];
        $usedPages = $totalPages - $freePages;

        $pageSize = ($totalPages) ? $totalSize / $totalPages : 0;
        $usedSize = $pageSize * $usedPages;

        $stat = new stdClass();
        $stat->title = KText::_('InnoDB Buffer Pool');
        $stat->unit = 'MB';
        $stat->total = $this->getInMb($totalSize);
        $stat->used = $this->getInMb($usedSize);
        $stat->free = $stat->total - $stat->used;
        $stat->percentageFree = $this->getPercentage($stat->free, $stat->total);
        $stat->percentageUsed = round(100 - $stat->percentageFree, 1);
        $stats['bufferpoolsize'] = $stat;

        if (isset($dbSettings['query_cache_size']) && $dbSettings['query_cache_size']) {
            // Query cache size
            $stat = new stdClass();
            $stat->title = KText::_('DB Query cache');
            $stat->unit = 'MB';
            $stat->total = $this->getInMb($dbSettings['query_cache_size'], 2);
            $stat->free = $this->getInMb($dbStats['Qcache_free_memory'], 2);
            $stat->used = $stat->total - $stat->free;
            $stat->percentageFree = $this->getPercentage($stat->free, $stat->total);
            $stat->percentageUsed = round(100 - $stat->percentageFree, 1);
            $stats['querycachesize'] = $stat;
        }

        if (extension_loaded('apcu') && ini_get('apc.enabled') == true) {
            if (function_exists('apcu_sma_info')) {

                // apc.enabled says the extension is on for the WEB sapi; it says nothing about CLI,
                // which has its own apc.enable_cli (off by default). With APCu loaded but inactive
                // apcu_sma_info() returns FALSE, seg_size/num_seg read as NULL, and the segment size
                // works out to 0 - which used to reach the percentage below and fatal the whole
                // dashboard with a DivisionByZeroError under PHP 8. That is how `wp configbox
                // run-task admindashboard display` died while the browser rendered it fine.
                // Report the stat only when the extension actually hands over a segment.
                $info = apcu_sma_info(true);

                $totalInBytes = (is_array($info)) ? (int) $info['seg_size'] * (int) $info['num_seg'] : 0;

                if ($totalInBytes > 0) {

                    $stat = new stdClass();
                    $stat->title = KText::_('DASHBOARD_STAT_APCU_TITLE');
                    $stat->unit = 'MB';
                    $stat->total = $this->getInMb($totalInBytes, 0);
                    $stat->free = $this->getInMb($info['avail_mem'], 0);
                    $stat->used = $stat->total - $stat->free;
                    $stat->percentageFree = $this->getPercentage($stat->free, $stat->total);
                    $stat->percentageUsed = round(100 - $stat->percentageFree, 1);
                    $stats['apcu'] = $stat;

                }

            }
        }

        return $stats;
    }

    /**
     * What would make the store faster, or is good to know.
     *
     * @return stdClass[] Properties key, title, prospect, solution, access
     */
    public function getPerformanceTips()
    {

        $dbSettings = $this->getDbSettings();
        $dbStats = $this->getDbStats();

        $tips = [];

        $totalSize = (float) $dbSettings['innodb_buffer_pool_size'];
        $totalPages = (float) $dbStats['Innodb_buffer_pool_pages_total'];
        $freePages = (float) $dbStats['Innodb_buffer_pool_pages_free'];
        $usedPages = $totalPages - $freePages;
        // Zero used pages is not hypothetical: it is what a buffer pool that has not been read from
        // since the server started reports, and the tip below is meaningless in that state anyway.
        $percentageFree = ($usedPages) ? round($freePages / $usedPages * 100, 2) : 100;
        $recommendedTotal = $this->getInMb($totalSize * 1.25);

        if ($recommendedTotal < 32) {
            $recommendedTotal = 128;
        }

        if ($percentageFree < 15) {
            $tip = new stdClass();
            $tip->key = 'innodb-buffer-pool';
            $tip->title = KText::sprintf('Raise InnoDB Buffer Pool Size to %sMB.', $recommendedTotal);
            $tip->prospect = KText::sprintf('The database server has only %s%% free space in the InnoDB buffer pool of a total %sMB. When buffer space runs out, the database will be much slower.', $percentageFree, $this->getInMb($totalSize));
            $tip->solution = KText::sprintf('Raise the database server variable innodb_buffer_pool_size to %sMB.', $recommendedTotal);
            $tip->access = KText::_('You normally need a VPS or root server to be able to change database server settings. If you are on a shared host or are not familiar with database server administration, consult your hosting provider, server administrator or a service partner.');
            $tips[] = $tip;
        }

        $hasApcu = extension_loaded('apcu') && ini_get('apc.enabled');
        if ($hasApcu == false) {
            $tip = new stdClass();
            $tip->key = 'apcu';
            $tip->title = KText::_('DASHBOARD_TIP_GET_APCU_TITLE');
            $tip->prospect = KText::_('DASHBOARD_TIP_GET_APCU_PROSPECT');
            $tip->solution = KText::_('DASHBOARD_TIP_GET_APCU_SOLUTION');
            $tip->access = KText::_('DASHBOARD_TIP_GET_APCU_ACCESS');
            $tips[] = $tip;
        }

        // The private folders on a development host: information, not an alarm (ConfigboxPrivateFolders).
        $privateFolders = ConfigboxPrivateFolders::getDashboardItem();
        if ($privateFolders && !$privateFolders->isWarning) {
            $tips[] = $privateFolders;
        }

        // Tables with an old-style name that are not the component's: information for whoever keeps the store's own code
        foreach ($this->getTableNamesItems(true) as $tip) {
            $tips[] = $tip;
        }

        return $tips;
    }

    /**
     * @var array{generation: string, old: string[], new: string[], both: string[], unlisted: string[], views: string[], views_not_read: string[], triggers: string[], trigger_tables: string[]}|null What the look at the table names found, kept for the request (warnings and tips both ask)
     * @see \Rovexo\CbxCore\Framework\Database\Schema\TableNamesFinding::toRecord()
     * @see \Rovexo\CbxCore\Framework\Database\Schema\ViewsAndTriggersFinding::toRecord()
     */
    protected $tableNames;

    /**
     * What the dashboard says about the names of the component's tables. Since 4.1 they begin cbx_ and no longer
     * configbox_ or cbcheckout_ (the list: compat/table-names.php; the look: Framework\Database\Schema\TableNamesCheck,
     * which a store replaces with CbxCustom\Framework\Database\Schema\TableNamesCheck).
     *
     * Warnings (keys `table-names-both`, `table-names-mixed`): tables that are in the database under both names -
     * what a backup from before the rename leaves when it is restored on top - and a rename that broke off.
     * Warnings (keys `table-names-views`, `table-names-triggers`): views and triggers of the store that still name
     * a renamed table by its old name. The update makes such views again; one it could not make again, and every
     * such trigger, stays a warning until somebody has made it again (the look:
     * Framework\Database\Schema\ViewsAndTriggersCheck, which a store replaces the same way).
     * Tip (key `table-names-unlisted`), on a renamed database only: tables under an old family's name that are not
     * in the list. They are the store's own, or made by a newer version, and nothing is wrong with them.
     *
     * @param bool $tips TRUE for the tips, FALSE for the warnings
     * @return stdClass[]
     */
    protected function getTableNamesItems($tips)
    {

        if ($this->tableNames === null) {
            $noViewsAndTriggers = ['views' => [], 'views_not_read' => [], 'triggers' => [], 'trigger_tables' => []];
            try {
                $tables = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Database\Schema\TableNamesCheck::class)->look();
                $names = $tables->toRecord();
                try {
                    $names += \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Database\Schema\ViewsAndTriggersCheck::class)->look($tables)->toRecord();
                } catch (Throwable $e) {
                    KLog::logException($e);
                    $names += $noViewsAndTriggers;
                }
            } catch (Throwable $e) {
                // A database user who may not read the list of tables: the dashboard goes on without this check
                KLog::logException($e);
                $names = ['generation' => 'none', 'old' => [], 'new' => [], 'both' => [], 'unlisted' => []] + $noViewsAndTriggers;
            }
            /** @var array{generation: string, old: string[], new: string[], both: string[], unlisted: string[], views: string[], views_not_read: string[], triggers: string[], trigger_tables: string[]} $names */
            $this->tableNames = $names;
        }

        $found = $this->tableNames;
        $items = [];

        if ($tips) {

            if ($found['generation'] === 'new' && count($found['unlisted'])) {
                $tip = new stdClass();
                $tip->key = 'table-names-unlisted';
                $tip->title = sprintf(KText::_('TABLE_NAMES_UNLISTED_TITLE', '%s tables with an old-style name were not renamed'), count($found['unlisted']));
                $tip->prospect = KText::_('TABLE_NAMES_UNLISTED_PROSPECT', 'Their names begin with configbox_ or cbcheckout_, but they are not tables of ConfigBox itself. They belong to the customization of this store, or were made by a newer version. They keep their names and work as before. Nothing is wrong.').' '.$this->listTableNames($found['unlisted']);
                $tip->solution = KText::_('TABLE_NAMES_UNLISTED_SOLUTION', 'Nothing has to be done. If you want cbx_ names for the store\'s own tables too, list them in the file database/table_names.php of the customization folder and rename them in an update script of the store.');
                $tip->access = KText::_('TABLE_NAMES_ACCESS', 'Whoever administers the database of the website.');
                $items[] = $tip;
            }

            return $items;

        }

        if (count($found['both'])) {
            $warning = new stdClass();
            $warning->key = 'table-names-both';
            $warning->title = sprintf(KText::_('TABLE_NAMES_BOTH_TITLE', '%s database tables exist twice, under their old name and under their new one'), count($found['both']));
            $warning->problem = KText::_('TABLE_NAMES_BOTH_PROBLEM', 'The tables of ConfigBox now begin with cbx_ instead of configbox_ or cbcheckout_. This database holds both for the same data, which is what a backup from before the upgrade leaves when it is restored on top of the current database. The store works with the cbx_ tables. What is in the old ones is not read.').' '.$this->listTableNames($found['both']);
            $warning->solution = KText::_('TABLE_NAMES_BOTH_SOLUTION', 'Decide which set holds the current data and remove the other one. To go back to a backup, empty the database first and restore the backup into it: the next update then renames its tables. The console command configbox:migrate --status lists the tables.');
            $warning->access = KText::_('TABLE_NAMES_ACCESS', 'Whoever administers the database of the website.');
            $items[] = $warning;
        }

        if ($found['generation'] === 'mixed') {
            $warning = new stdClass();
            $warning->key = 'table-names-mixed';
            $warning->title = KText::_('TABLE_NAMES_MIXED_TITLE', 'The renaming of the database tables is not finished');
            $warning->problem = sprintf(KText::_('TABLE_NAMES_MIXED_PROBLEM', '%s tables of ConfigBox still have their old name, which begins with configbox_ or cbcheckout_, and %s have the new one, which begins with cbx_. That is left when the update that renames them was interrupted. Until it is finished, parts of the store fail.'), count($found['old']), count($found['new']) + count($found['both'])).' '.$this->listTableNames($found['old']);
            $warning->solution = KText::_('TABLE_NAMES_MIXED_SOLUTION', 'Run the updates again. The update renames the tables that are left and can run more than once. On the console: configbox:migrate. If the updates are stopped after a failure, the upgrade log says why.');
            $warning->access = KText::_('TABLE_NAMES_ACCESS', 'Whoever administers the database of the website.');
            $items[] = $warning;
        }

        if (count($found['views'])) {
            $warning = new stdClass();
            $warning->key = 'table-names-views';
            $warning->title = sprintf(KText::_('TABLE_NAMES_VIEWS_TITLE', '%s database views still use old table names and no longer work'), count($found['views']));
            $warning->problem = KText::_('TABLE_NAMES_VIEWS_PROBLEM', 'The tables of ConfigBox now begin with cbx_ instead of configbox_ or cbcheckout_. A database view keeps the table names it was made with. The update makes such views again with the new names. These views still name an old table, because the database refused to make them again or because they were made after the update. Whatever reads them fails, for example a report or an export.').' '.$this->listTableNames($found['views']);
            $warning->solution = KText::_('TABLE_NAMES_VIEWS_SOLUTION', 'Make each view again with the cbx_ table names. For a view that the update could not make again, the upgrade log holds the answer of the database and the finished statement. Often the view belongs to another database account, and that account has to run the statement. The console command configbox:migrate --status lists the views.');
            $warning->access = KText::_('TABLE_NAMES_ACCESS', 'Whoever administers the database of the website.');
            $items[] = $warning;
        }

        if (count($found['triggers'])) {
            $warning = new stdClass();
            $warning->key = 'table-names-triggers';
            $warning->title = sprintf(KText::_('TABLE_NAMES_TRIGGERS_TITLE', '%s database triggers still use old table names and fail when they run'), count($found['triggers']));
            $warning->problem = KText::_('TABLE_NAMES_TRIGGERS_PROBLEM', 'The tables of ConfigBox now begin with cbx_ instead of configbox_ or cbcheckout_. A database trigger moves with its table, but its statements keep the table names they were written with. These triggers name a renamed table by its old name. When such a trigger runs, it fails, and the change that started it is not saved either. That can stop orders or other records from being saved.').' '.$this->listTableNames($found['triggers']);
            $warning->solution = KText::_('TABLE_NAMES_TRIGGERS_SOLUTION', 'Make each trigger again with the cbx_ table names. The database command SHOW CREATE TRIGGER gives its statement. Drop the trigger and create it again with the new names. ConfigBox does not change triggers itself. The console command configbox:migrate --status lists them with their tables.');
            $warning->access = KText::_('TABLE_NAMES_ACCESS', 'Whoever administers the database of the website.');
            $items[] = $warning;
        }

        return $items;

    }

    /**
     * @param string[] $tables
     * @return string The first eight names, and how many more there are
     */
    protected function listTableNames($tables)
    {

        $shown = array_slice($tables, 0, 8);
        $more = count($tables) - count($shown);

        return hsc(implode(', ', $shown).(($more > 0) ? ' (+'.$more.')' : ''));

    }

    /**
     * What keeps the store from working.
     *
     * @return stdClass[] Properties key, title, problem, solution, access
     */
    public function getCriticalIssues()
    {

        $items = [];

        if ($this->memoryLimitIsSufficient() == false) {

            $warning = new stdClass();
            $warning->key = 'memory-limit';
            $warning->title = KText::_('DASHBOARD_WARNING_MEMORY_LIMIT_LOW_TITLE');
            $warning->problem = KText::_('DASHBOARD_WARNING_MEMORY_LIMIT_LOW_PROBLEM');
            $warning->solution = KText::_('DASHBOARD_WARNING_MEMORY_LIMIT_LOW_SOLUTION');
            $warning->access = KText::_('DASHBOARD_WARNING_MEMORY_LIMIT_LOW_ACCESS');
            $items[] = $warning;

        }

        if (!Cbx::get(HostCommerce::class)->hostOwnsCheckout() && $this->shopCountryIsMissing()) {
            $warning = new stdClass();
            $warning->key = 'shop-country';
            $warning->title = KText::_('WARNING_NO_SHOP_COUNTRY_TITLE');
            $warning->problem = KText::_('WARNING_NO_SHOP_COUNTRY_PROBLEM');
            $warning->solution = KText::_('WARNING_NO_SHOP_COUNTRY_SOLUTION');
            $warning->access = KText::_('WARNING_NO_SHOP_COUNTRY_ACCESS');
            $items[] = $warning;
        }

        if ($this->isLicenseKeyEntered() == false) {
            $warning = new stdClass();
            $warning->key = 'licence-key';
            $warning->title = KText::_('WARNING_NO_LICENSE_KEY_ENTERED_TITLE');
            $warning->problem = KText::_('WARNING_NO_LICENSE_KEY_ENTERED_PROBLEM');
            $warning->solution = KText::_('WARNING_NO_LICENSE_KEY_ENTERED_SOLUTION');
            $warning->access = KText::_('WARNING_NO_LICENSE_KEY_ENTERED_ACCESS');
            $items[] = $warning;
        }

        if ($this->oldIonCubeVersionDetected()) {

            if (function_exists('ioncube_loader_version')) {
                $version = ioncube_loader_version();
            } else {
                $version = '(unknown)';
            }

            $warning = new stdClass();
            $warning->key = 'ioncube-version';
            $warning->title = KText::_('WARNING_IONCUBE_VERSION_TITLE');
            $warning->problem = KText::sprintf('WARNING_IONCUBE_VERSION_PROBLEM', $version);
            $warning->solution = KText::_('WARNING_IONCUBE_VERSION_SOLUTION');
            $warning->access = KText::_('WARNING_IONCUBE_VERSION_ACCESS');
            $items[] = $warning;
        }

        if ($this->userCanCreateConstraints() == false) {
            $warning = new stdClass();
            $warning->key = 'db-constraints';
            $warning->title = KText::_('DASHBOARD_PROBLEM_TITLE_CANNOT_MAKE_CONSTRAINTS');
            $warning->problem = KText::_('DASHBOARD_PROBLEM_PROBLEM_CANNOT_MAKE_CONSTRAINTS');
            $warning->solution = KText::_('DASHBOARD_PROBLEM_SOLUTION_CANNOT_MAKE_CONSTRAINTS');
            $warning->access = KText::_('Developer, server administrator or hosting provider.');
            $items[] = $warning;
        }

        if ($this->upgradeFailureDetected()) {
            $warning = new stdClass();
            $warning->key = 'upgrade-failure';
            $warning->title = KText::_('Failure in software upgrade or installation detected.');
            $logPath = '<span class="force-wrap">'.KenedoPlatform::p()->getLogPath().'/configbox/configbox_upgrade_errors.php'.'</span>';
            $warning->problem = KText::_('An error occurred during a ConfigBox software upgrade or installation. This is critical even if you do not notice any problems and you should not continue running the software until this issue is resolved.');
            $warning->solution = KText::sprintf('CRITICAL_ISSUE_UPDATE_FAILURE_SOLUTION', $logPath);
            $warning->access = KText::_('Software service provider, server administrator or hosting provider.');
            $items[] = $warning;
        }

        if (!$this->allDataItemsWritable()) {
            $warning = new stdClass();
            $warning->key = 'data-not-writable';
            $warning->title = KText::_('Data folders and their content are not writable.');
            $warning->problem = KText::_('Not all files and folders in the data folders are writable. This can lead to errors since data cannot be cached or files like images cannot be uploaded.');
            $warning->solution = KText::sprintf('Make sure the folders %s and their subfolders and files are writable. Best solution is to change file ownership to the web server. You can also use FTP and make files and folders writable to all users.', '/components/com_configbox/data');
            $warning->access = KText::_('Developer, server administrator or hosting provider.');
            $items[] = $warning;
        }

        if ($text = $this->getFolderStructureFailInfo()) {
            $warning = new stdClass();
            $warning->key = 'folder-structure';
            $warning->title = KText::_('Automatic folder structure change failed.');
            $warning->problem = KText::_('With version 3.1 the folder structure for images and similar has changed. The automated change has failed. See log file for details. You need to rename and move these folders manually.');
            $warning->solution = $text;
            $warning->access = KText::_('Software service provider, server administrator or hosting provider.');
            $warning->isStructureFail = true;
            $items[] = $warning;
        }

        $extensions = $this->getPhpExtensions();
        if (in_array('mbstring', $extensions) == false) {
            $warning = new stdClass();
            $warning->key = 'php-mbstring';
            $warning->title = KText::_('PHP extension mbstring not installed.');
            $warning->problem = KText::_('mbstring is a standard PHP extension that is disabled on some hosting providers. It handles proper handling of UTF8 text.');
            $warning->solution = KText::_('Ask your server administrator or hosting provider to install or enable mbstring.');
            $warning->access = KText::_('Server administrator or hosting provider.');
            $items[] = $warning;
        }

        if (!is_dir(KenedoPlatform::p()->getLogPath())) {
            $warning = new stdClass();
            $warning->key = 'log-folder-missing';
            $warning->title = KText::_('Log folder does not exist.');
            $warning->problem = KText::sprintf('The log folder %s does not exist. The system cannot write any logs about system errors this way.', realpath(KenedoPlatform::p()->getLogPath()));
            $warning->solution = KText::_('Go to the Joomla configuration to tab system and set the correct folder at Path to Log folder.');
            $warning->access = KText::_('Anybody with administrator privileges in the Joomla backend.');
            $items[] = $warning;
        }

        // (Until 3.8.385 the VAT ID check needed PHP's SOAP extension. It asks VIES's REST API over curl now -
        // its problems are in getIssues(): 'vat-id-service' and 'vat-id-unverified'.)

        if (is_dir(KenedoPlatform::p()->getLogPath()) && is_writable(KenedoPlatform::p()->getLogPath()) == false) {
            $warning = new stdClass();
            $warning->key = 'log-folder-not-writable';
            $warning->title = KText::_('Log folder is not writable.');
            $warning->problem = KText::sprintf('The log folder %s is not writable. The system cannot write any logs about system errors this way.', realpath(KenedoPlatform::p()->getLogPath()));
            $warning->solution = KText::_('Change the write permissions on the folder or go to the Joomla configuration to tab System and set a different folder at Path to Log folder.');
            $warning->access = KText::_('Developer, server administrator or hosting provider.');
            $items[] = $warning;
        }

        if (!is_dir(KenedoPlatform::p()->getTmpPath())) {
            $warning = new stdClass();
            $warning->key = 'tmp-folder-missing';
            $warning->title = KText::_('Temp folder does not exist.');
            $warning->problem = KText::sprintf('The Temp folder %s does not exist. You will not be able to update ConfigBox or any other extension in this situation.', KenedoPlatform::p()->getTmpPath());
            $warning->solution = KText::_('Go to the Joomla configuration to tab Server and set the correct folder at Path to Temp folder.');

            $warning->title = KText::_('WARNING_TMP_FOLDER_MISSING_TITLE');
            $warning->problem = KText::sprintf('WARNING_TMP_FOLDER_MISSING_PROBLEM', KenedoPlatform::p()->getTmpPath());
            $warning->solution = KText::_('WARNING_TMP_FOLDER_MISSING_SOLUTION');

            $warning->access = KText::_('Developer, server administrator or hosting provider.');
            $items[] = $warning;
        }

        if (is_dir(KenedoPlatform::p()->getTmpPath()) && is_writable(KenedoPlatform::p()->getTmpPath()) == false) {
            $warning = new stdClass();
            $warning->key = 'tmp-folder-not-writable';
            $warning->title = KText::_('WARNING_TMP_FOLDER_NOT_WRITABLE_TITLE');
            $warning->problem = KText::sprintf('WARNING_TMP_FOLDER_NOT_WRITABLE_PROBLEM', realpath(KenedoPlatform::p()->getTmpPath()));
            $warning->solution = KText::_('WARNING_TMP_FOLDER_NOT_WRITABLE_SOLUTION');
            $warning->access = KText::_('Developer, server administrator or hosting provider.');
            $items[] = $warning;
        }

        if (function_exists('mime_content_type') == false && function_exists('finfo_open') == false) {
            $warning = new stdClass();
            $warning->key = 'php-mime';
            $warning->title = KText::_('DASHBOARD_TITLE_MISSING_MIME_TYPE_FUNCTIONS');
            $warning->problem = KText::_('DASHBOARD_PROBLEM_MISSING_MIME_TYPE_FUNCTIONS');
            $warning->solution = KText::_('DASHBOARD_SOLUTION_MISSING_MIME_TYPE_FUNCTIONS');
            $warning->access = KText::_('Server administrator or hosting provider.');
            $items[] = $warning;
        }

        if (!ini_get('allow_url_fopen')) {
            $warning = new stdClass();
            $warning->key = 'url-fopen';
            $warning->title = KText::_('TITLE_URL_FOPEN');
            $warning->problem = KText::_('WARNING_URL_FOPEN');
            $warning->solution = KText::_('SOLUTION_URL_FOPEN');
            $warning->access = KText::_('Developer, server administrator or hosting provider.');
            $items[] = $warning;
        }

        // Parse active languages override files
        $languages = KenedoLanguageHelper::getActiveLanguages();
        $dir = KenedoPlatform::p()->getDirCustomization().'/language_overrides/';

        foreach ($languages as $languageTag => $languageObject) {

            $filename = $dir.$languageTag.'/overrides.ini';

            if (!is_file($filename)) {
                continue;
            }

            set_error_handler(function ($errorNo, $errorStr, $errorFile, $errorLine) {
                static::storeErrorMessage($errorNo, $errorStr, $errorFile, $errorLine);
                return true;
            });

            $result = parse_ini_file($filename);

            restore_error_handler();

            if ($result === false) {

                $warning = new stdClass();
                $warning->key = 'language-override-'.$languageTag;
                $warning->title = sprintf(KText::_('TITLE_LANGUAGE_FILE_ISSUE'), $languageTag);
                $warning->problem = str_replace($filename, 'file', $this->getErrorMessage());
                $warning->solution = KText::_('SOLUTION_LANGUAGE_FILE');
                $warning->access = KText::_('Developer, server administrator or hosting provider.');
                $items[] = $warning;

            }

        }

        if (extension_loaded('imagick')) {

            $missingFormats = $this->getMissingImagickFormats();

            if (count($missingFormats)) {
                $warning = new stdClass();
                $warning->key = 'imagick-formats';
                $warning->title = KText::_('DASHBOARD_ISSUE_MISSING_IMAGICK_FORMATS_TITLE');
                $warning->problem = KText::sprintf('DASHBOARD_ISSUE_MISSING_IMAGICK_FORMATS_PROBLEM', implode(', ', $missingFormats));
                $warning->solution = KText::_('DASHBOARD_ISSUE_MISSING_IMAGICK_FORMATS_SOLUTION');
                $warning->access = KText::_('DASHBOARD_ISSUE_MISSING_IMAGICK_FORMATS_ACCESS');
                $items[] = $warning;
            }

        }

        return $items;

    }

    /**
     * The picture formats Imagick should have and does not.
     *
     * @return string[] Empty also without Imagick
     */
    protected function getMissingImagickFormats()
    {

        $loaded = extension_loaded('imagick');

        if (!$loaded) {
            return [];
        }

        $supportedFormats = Imagick::queryFormats();

        $requiredFormats = ['JPEG', 'PJPEG', 'PNG', 'GIF', 'BMP'];

        $missingFormats = [];
        foreach ($requiredFormats as $format) {
            if (!in_array($format, $supportedFormats)) {
                $missingFormats[] = $format;
            }
        }

        return $missingFormats;
    }

    /**
     * Error handler while a language file is read: keeps the message.
     *
     * @param int $errorNo
     * @param string $errorStr
     * @param string $errorFile
     * @param int $errorLine
     * @return void
     */
    public static function storeErrorMessage($errorNo, $errorStr, $errorFile, $errorLine)
    {
        self::$error = $errorStr;
    }

    /**
     * The kept message; it is given once.
     *
     * @return string
     */
    protected function getErrorMessage()
    {
        $error = (string) self::$error;
        self::$error = '';
        return $error;
    }

    /**
     * The problems of the installation, looked for once per request.
     *
     * @return stdClass[] Properties key, title, problem, solution, access, some with fixLink and fixLabel
     */
    public function getIssues()
    {

        // The dashboard and its list "Waiting for you" both ask, and the answer takes some eighty statements
        if ($this->issues === null) {
            $this->issues = $this->findIssues();
        }

        return $this->issues;

    }

    /**
     * @return stdClass[] Every problem of the installation, as getIssues() gives them, looked for now
     */
    protected function findIssues()
    {

        $warnings = [];

        // Readable addresses do not reach the shop: everything under /cbx-api/ answers 404.
        $rewriting = ConfigboxUrlRewritingHelper::getStatus();
        if (!$rewriting['ok']) {
            $warning = new stdClass();
            $warning->key = 'url-rewriting';
            $warning->title = KText::_('URL_REWRITING_TITLE', 'URL rewriting is switched off - purchasing systems, the advisor and the API cannot reach the shop');
            $warning->problem = ConfigboxUrlRewritingHelper::getProblemText($rewriting);
            $warning->solution = ConfigboxUrlRewritingHelper::getFixText();
            $warning->access = KText::_('URL_REWRITING_ACCESS', 'Whoever administers the website and its web server.');
            $warning->fixLink = hsc(ConfigboxUrlRewritingHelper::getHelpUrl());
            $warning->fixLabel = KText::_('URL_REWRITING_HOW', 'How to switch it on');
            if ($warning->fixLink === '') {
                unset($warning->fixLink);
            }
            $warnings[] = $warning;
        }

        // The private folders (invoices, credit notes, the store's files) answer visitors: the web server ignores the
        // .htaccess that should keep them out (nginx, Caddy, IIS). On a development host it is a tip instead (getPerformanceTips()).
        $privateFolders = ConfigboxPrivateFolders::getDashboardItem();
        if ($privateFolders && $privateFolders->isWarning) {
            $warnings[] = $privateFolders;
        }

        $nonConforming = ConfigboxUpdateHelper::getNonConformingCharsetTables();
        if (count($nonConforming)) {
            $warning = new stdClass();
            $warning->key = 'charset';
            $warning->title = KText::sprintf('%s ConfigBox tables are not on the recommended character set.', count($nonConforming));
            $warning->problem = KText::sprintf('These tables use an older or mixed character set / collation instead of %s. utf8mb3 tables cannot store 4-byte characters (emoji, some scripts), and a mix of collations can cause "illegal mix of collations" errors in queries that join ConfigBox tables.', ConfigboxUpdateHelper::TARGET_COLLATION);
            $warning->solution = KText::_('Open the character set fixer and run the conversion. It converts the tables one at a time and is safe to re-run.');
            $warning->access = KText::_('Anybody with administrator privileges in the Joomla backend.');
            $warning->fixLink = KLink::getRoute('index.php?option=com_configbox&controller=admincharsetfixer');
            $warning->fixLabel = KText::_('Open the character set fixer');
            $warnings[] = $warning;
        }

        // The two generations of table names (configbox_... and cbx_...): tables that are there under both, and a
        // rename that broke off half way
        foreach ($this->getTableNamesItems(false) as $warning) {
            $warnings[] = $warning;
        }

        // The VAT ID check (ConfigboxVatIdValidation): VIES failing the last checks, and quotes and orders made with a
        // VAT ID it did not confirm - VAT was charged on them (or left out, under the policy "accept and flag").
        // Not while "VAT-free sales to businesses in other EU countries" is switched off (Settings, Legal and tax).
        if (ConfigboxUpdateHelper::tableExists('#__cbx_vat_id_check') && ConfigboxComplianceRules::isFeatureOn('eu_b2b_exemption')) {

            if (ConfigboxVatIdValidation::serviceLooksUnreachable()) {
                $warning = new stdClass();
                $warning->key = 'vat-id-service';
                $warning->title = KText::_('VAT_ID_DASHBOARD_SERVICE_TITLE', 'The EU\'s VAT ID service VIES did not answer the last checks');
                $warning->problem = KText::_('VAT_ID_DASHBOARD_SERVICE_PROBLEM', 'Customers\' VAT IDs cannot be confirmed at the moment. Orders that would be VAT-free deliveries to another EU country are charged VAT and marked "VAT ID not verified" until VIES answers again.');
                $warning->solution = KText::_('VAT_ID_DASHBOARD_SERVICE_SOLUTION', 'Usually VIES or a member state\'s service is down for a while; the checks are repeated by the scheduled job. If it lasts, ask whoever runs the server whether it may connect to ec.europa.eu over HTTPS.');
                $warning->access = KText::_('VAT_ID_DASHBOARD_SERVICE_ACCESS', 'Server administrator or hosting provider.');
                $warnings[] = $warning;
            }

            $unverified = ConfigboxVatIdValidation::countUnverifiedDocuments();
            $unverifiedTotal = array_sum($unverified);
            if ($unverifiedTotal > 0) {
                $warning = new stdClass();
                $warning->key = 'vat-id-unverified';
                $warning->title = sprintf(KText::_('VAT_ID_DASHBOARD_UNVERIFIED_TITLE', '%s quotes or orders of the last 30 days have a VAT ID that is not verified'), $unverifiedTotal);
                $warning->problem = sprintf(KText::_('VAT_ID_DASHBOARD_UNVERIFIED_PROBLEM', 'They would be VAT-free deliveries to another EU country, but VIES did not confirm the customer\'s VAT ID when they were made: %s orders, %s quotes, %s classic orders.'), $unverified['order'], $unverified['quote'], $unverified['classic']);
                $warning->solution = KText::_('VAT_ID_DASHBOARD_UNVERIFIED_SOLUTION', 'Open the order and press "Check the VAT ID again". If VIES confirms it later, decide whether to correct the invoice; if it stays invalid, VAT was charged rightly.');
                $warning->access = KText::_('Anybody with administrator privileges in the Joomla backend.');
                if (ConfigboxCommerce2Settings::isEnabled() && $unverified['order'] > 0) {
                    $warning->fixLink = KLink::getRoute('index.php?option=com_configbox&controller=salesorders');
                    $warning->fixLabel = KText::_('VAT_ID_DASHBOARD_UNVERIFIED_OPEN', 'Open the orders');
                }
                $warnings[] = $warning;
            }

        }

        // The EUR 10,000 threshold for sales to consumers in other EU countries (ConfigboxOss): near it, or passed while
        // the store is not registered for the One-Stop Shop - the VAT of the customer's country applies from then on.
        if (ConfigboxTaxReport::isOffered() && ConfigboxUpdateHelper::tableFieldExists('#__cbx_config', 'oss_mode') && ConfigboxOss::getMode() !== ConfigboxOss::MODE_REGISTERED) {
            $threshold = ConfigboxOss::thresholdStatus();
            if ($threshold->exceeded || $threshold->warn) {
                $warning = new stdClass();
                $warning->key = $threshold->exceeded ? 'oss-threshold-exceeded' : 'oss-threshold-near';
                $warning->title = $threshold->exceeded
                    ? sprintf(KText::_('OSS_DASHBOARD_EXCEEDED_TITLE_AMOUNT', 'Your sales to consumers in other EU countries passed %s'), ConfigboxOss::getThresholdLabel())
                    : sprintf(KText::_('OSS_DASHBOARD_NEAR_TITLE_AMOUNT', 'Your sales to consumers in other EU countries reached %1$s %% of %2$s'), (int) floor($threshold->share * 100), ConfigboxOss::getThresholdLabel());
                $warning->problem = sprintf(
                    KText::_('OSS_DASHBOARD_PROBLEM', 'This year %1$s, last year %2$s. Once the threshold is passed, such sales are taxed at the VAT rate of the customer\'s country, and you declare them in the One-Stop Shop or register in that country.'),
                    ConfigboxOss::formatEuro($threshold->current),
                    ConfigboxOss::formatEuro($threshold->previous)
                );
                $warning->solution = ($threshold->exceeded && ConfigboxOss::getMode() === ConfigboxOss::MODE_THRESHOLD)
                    ? KText::_('OSS_DASHBOARD_SOLUTION_THRESHOLD', 'The shop charges the customer\'s VAT already (setting "Not registered"). Register for the One-Stop Shop with your tax office and set "Registered for the One-Stop Shop" in Settings.')
                    : KText::_('OSS_DASHBOARD_SOLUTION', 'Register for the One-Stop Shop with your tax office, then set "VAT on sales to consumers in other EU countries" in Settings - Quotes and prices. The VAT reports give you the figures for the quarterly return.');
                $warning->access = KText::_('Anybody with administrator privileges in the Joomla backend.');
                $warning->fixLink = KLink::getRoute('index.php?option=com_configbox&controller=adminossreport');
                $warning->fixLabel = KText::_('OSS_DASHBOARD_OPEN_REPORT', 'Open the VAT reports');
                $warnings[] = $warning;
            }
        }

        // Tax exemption certificates that expire soon or have expired: the dashboard's own cards (part taxexemptions,
        // ConfigboxViewAdmindashboard::$taxExemptions), no longer issues here

        // Materials lists whose reference configurations no longer pass, or whose rows point at
        // obsolete parts: what an order would get has changed, and nobody may have looked yet.
        $materialsInTrouble = ConfigboxBomHelper::isAvailable() ? ConfigboxBomHelper::countProductsInTrouble() : 0;

        if ($materialsInTrouble) {
            $warning = new stdClass();
            $warning->key = 'materials-lists';
            $warning->title = KText::sprintf('%s materials lists need attention.', $materialsInTrouble);
            $warning->problem = KText::_('A reference configuration no longer gives the materials it is supposed to, or a row points at a part that is obsolete. Orders of these products may get a wrong parts list.');
            $warning->solution = KText::_('Open the materials check, read the findings per product, and either fix the list or accept the new result.');
            $warning->access = KText::_('Anybody with administrator privileges in the Joomla backend.');
            $warning->fixLink = KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck');
            $warning->fixLabel = KText::_('Open the materials check');
            $warnings[] = $warning;
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery("SELECT `id`, `title`, `last_sync_message` FROM `#__cbx_part_sources` WHERE `is_active` = 1 AND `last_sync_status` = 'failed'");
        $failedSources = $db->loadAssocList() ?: [];

        if (count($failedSources)) {
            $warning = new stdClass();
            $warning->key = 'part-sources-failed';
            $warning->title = KText::sprintf('%s part sources failed their last import.', count($failedSources));
            $warning->problem = KText::_('The parts catalogue no longer follows the ERP for these sources, so materials lists may point at parts that changed or disappeared.').' '.implode(' ', array_map(function ($s) {
                return $s['title'].': '.$s['last_sync_message'];
            }, $failedSources));
            $warning->solution = KText::_('Open the source, test the connection, fix what it names, and import again.');
            $warning->access = KText::_('Anybody with administrator privileges in the Joomla backend.');
            $warning->fixLink = KLink::getRoute('index.php?option=com_configbox&controller=adminpartsources');
            $warning->fixLabel = KText::_('Open the part sources');
            $warnings[] = $warning;
        }

        // The jobs the server is meant to run on a schedule: the ones that matter on this site and
        // have never run, or have stopped. One item for all of them, naming each.
        $jobsMissing = ConfigboxScheduledJobsHelper::getJobsNeedingAttention();

        if (count($jobsMissing)) {
            $warning = new stdClass();
            $warning->key = 'scheduled-jobs';
            $warning->title = (count($jobsMissing) === 1)
                ? KText::_('SCHEDULED_JOBS_ISSUE_TITLE_ONE', 'Scheduled jobs - one is not running.')
                : sprintf(KText::_('SCHEDULED_JOBS_ISSUE_TITLE_MANY', 'Scheduled jobs - %s are not running.'), count($jobsMissing));
            $warning->problem = KText::_('SCHEDULED_JOBS_ISSUE_PROBLEM', 'The server is meant to run these jobs regularly, and it does not:');
            // One line per job under the problem: its name, then what is not happening.
            $warning->problemItems = [];
            foreach ($jobsMissing as $jobKey => $job) {
                $warning->problemItems[$jobKey] = ['label' => $job['name'], 'text' => $job['text']];
            }
            $warning->solution = KText::_('SCHEDULED_JOBS_ISSUE_SOLUTION', 'Add the jobs to the scheduler of the server. The guide has the line to add for each job and tells how to check that it runs.');
            $warning->access = KText::_('SCHEDULED_JOBS_ISSUE_ACCESS', 'Whoever administers the server, or the support of your hosting provider.');
            $warning->fixLink = ConfigboxHelpHelper::getHelpUrl(ConfigboxScheduledJobsHelper::HELP_ARTICLE);
            $warning->fixLabel = KText::_('SCHEDULED_JOB_HELP_LINK_SETUP', 'How to set it up');
            $warnings[] = $warning;
        }

        if (in_array('tls', stream_get_transports()) == false) {
            $warning = new stdClass();
            $warning->key = 'php-tls';
            $warning->title = KText::_('WARNING_TLS_TITLE');
            $warning->problem = KText::_('WARNING_TLS_PROBLEM');
            $warning->solution = KText::_('WARNING_TLS_SOLUTION');
            $warning->access = KText::_('WARNING_TLS_ACCESS');
            $warnings[] = $warning;
        }

        if (ini_get('display_errors')) {
            $warning = new stdClass();
            $warning->key = 'display-errors';
            $warning->title = KText::_('PHP setting display_errors is activated.');
            $warning->problem = KText::_('PHP is set to display messages like notices, warnings and errors on the screen. In rare cases ConfigBox can generate PHP warnings or notices that can deface the website and would also expose file paths of your system.');
            $warning->solution = KText::_('At the Joomla configuration - tab server - turn Error Reporting to None.');
            $warning->access = KText::_('Anybody with administrator privileges in the Joomla backend.');
            $warnings[] = $warning;
        }

        $confTemplate = KenedoPlatform::p()->getDirCustomization() .'/templates/confirmation/default.php';

        if (is_file($confTemplate)) {
            $content = file_get_contents($confTemplate);

            if (strstr((string) $content, '(\'#tcconfirmed\').attr(\'checked\')')) {
                $warning = new stdClass();
                $warning->key = 'confirmation-template';
                $warning->title = KText::_('You need to update your custom order confirmation page template.');
                $warning->problem = KText::_('An API change in jQuery requires a change in a JavaScript function located in the order confirmation template.');
                $warning->solution = KText::sprintf('Open the file %s, search for the text var tcConfirmed and rpConfirmed and change attr into prop on these lines.', $confTemplate);
                $warning->access = KText::_('Developer');
                $warnings[] = $warning;
            }
        }

        return $warnings;

    }

    /**
     * Whether the store's address has no country yet.
     *
     * @return bool
     */
    public function shopCountryIsMissing()
    {
        $db = KenedoPlatform::getDb();
        $query = 'SELECT `country_id` FROM `#__cbx_shopdata` WHERE `id` = 1';
        $db->setQuery($query);
        $id = $db->loadResult();
        return ($id == null);
    }

    /**
     * What an update wrote down about folders it could not move.
     *
     * @return string|false The text, false when there is none
     */
    public function getFolderStructureFailInfo()
    {

        $query = "SELECT `value` FROM `#__cbx_system_vars` WHERE `key` = 'folder_movings'";
        $db = KenedoPlatform::getDb();
        $db->setQuery($query);
        $text = $db->loadResult();

        if ($text) {
            return $text;
        } else {
            return false;
        }

    }

    /**
     * Whether PHP may use 256 MB or more.
     *
     * @return bool
     */
    public function memoryLimitIsSufficient()
    {
        $bytes = $this->getMemoryLimitInBytes();
        if ($bytes <= 0) {
            return true;
        }
        $minBytes = 256 * 1024 * 1024;
        return ($bytes >= $minBytes);
    }

    /**
     * Returns the memory limit for the process in bytes (or 0 if the limit is disabled or nothing is set in ini config)
     * @return int
     */
    public function getMemoryLimitInBytes()
    {

        $configValue = ini_get('memory_limit');

        if ($configValue == '-1' || $configValue == '') {
            return 0;
        }

        $lastCharacter = substr($configValue, -1);

        if (ctype_digit($lastCharacter)) {
            $bytes = (int) $configValue;
        } else {

            switch ($lastCharacter) {
                case 'G':
                    $multiplier = 1024 * 1024 * 1024;
                    break;

                case 'M':
                    $multiplier = 1024 * 1024;
                    break;

                case 'K':
                    $multiplier = 1024;
                    break;
                default:
                    $multiplier = 1;

            }

            $bytes = (int)$configValue * $multiplier;

        }

        return $bytes;

    }

    /**
     * Whether the database user may create foreign keys.
     *
     * @return bool
     */
    public function userCanCreateConstraints()
    {

        $db = KenedoPlatform::getDb();
        $query = 'SHOW GRANTS FOR CURRENT_USER()';
        $db->setQuery($query);
        $grants = $db->loadResultList();

        $hasRight = false;

        // This does not check if the grant is for the right table, host or anything - but we feel it's gonna be good enough
        foreach ($grants as $grant) {
            $grant = (string) $grant;
            if (stristr($grant, 'REFERENCES') != '' || stristr($grant, 'ALL PRIVILEGES') != '') {
                $hasRight = true;
            }
        }

        return $hasRight;

    }

    /**
     * Whether the ionCube loader is older than the encoded engine needs.
     *
     * @return bool
     */
    public function oldIonCubeVersionDetected()
    {

        $minVersion = '10.2';

        // Running the PLAINTEXT engine sources (a dev box on xdebug instead of ionCube)? Then the
        // loader is irrelevant and there is nothing to warn about.
        //
        // Ask the engine's resolver rather than testing a path. This used to be a hardcoded
        // developer path, which was true on exactly one machine on earth and silently false for
        // every other developer and every customer - so every other dev box running plaintext
        // sources got a spurious "upgrade your ionCube Loader" warning on its dashboard.
        if (function_exists('cbResolveProtectedHelperDir') && cbResolveProtectedHelperDir() !== null) {
            return false;
        }

        if (function_exists('ioncube_loader_version')) {
            $version = ioncube_loader_version();
            if (version_compare($version, $minVersion) <= -1) {
                return true;
            }
        }

        return false;

    }

    /**
     * Whether an update script failed and the updates wait.
     *
     * @return bool
     */
    public function upgradeFailureDetected()
    {
        $db = KenedoPlatform::getDb();
        $query = "SELECT `value` FROM `#__cbx_system_vars` WHERE `key` = 'failed_update_detected'";
        $db->setQuery($query);
        $value = $db->loadResult();
        if ($value == 1) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * Whether PHP can write in all folders of the store's data and the cache.
     *
     * @return bool
     */
    public function allDataItemsWritable()
    {

        $allWritable = true;

        $dirs = [
            KenedoPlatform::p()->getDirDataCustomer(),
            KenedoPlatform::p()->getDirDataStore(),
            KenedoPlatform::p()->getDirCache(),
        ];

        $ignoredSubDirs = ['.svn','.git'];

        foreach ($dirs as $dir) {

            $subDirs = KenedoFileHelper::getFolders($dir, '', true, true, $ignoredSubDirs);

            foreach ($subDirs as $item) {
                $writable = is_writable($item);
                if (!$writable) {
                    $allWritable = false;
                }
            }

            //			$files = KenedoFileHelper::getFiles($dir, '', true, true, $ignoredSubDirs);
            //			foreach ($files as $item) {
            //				$writable = is_writable($item);
            //				if ($writable == false)	{
            //					$allWritable = false;
            //				}
            //			}

        }

        return $allWritable;

    }

    /**
     * Kept for code of a store that asks.
     *
     * @return bool Always true: getCriticalIssues() reads the files
     */
    public function parseLanguageOverrides()
    {
        return true;
    }

    /**
     * Bytes as megabytes.
     *
     * @param int|float|string $bytes
     * @param int $precision
     * @return float
     */
    protected function getInMb($bytes, $precision = 0)
    {
        return round((float) $bytes / 1048576, $precision);
    }

    /**
     * $part as a percentage of $total, answering 0 rather than fataling when there is no total.
     *
     * Every figure on this screen is read from the server at runtime - SHOW STATUS counters, APCu's
     * segment info, ini settings - so any of these denominators can legitimately be zero on some
     * host or sapi, and under PHP 8 a division by zero is a fatal Error, not a warning. One
     * unavailable statistic must not take the whole dashboard down with it.
     *
     * @param float $part
     * @param float $total
     * @return float
     */
    protected function getPercentage($part, $total)
    {

        if (!$total) {
            return 0;
        }

        return round($part / $total * 100, 1);

    }

    /**
     * A size as PHP's settings write it (128M), in bytes.
     *
     * @param string $text
     * @return int|string
     */
    protected function getInBytes($text)
    {

        if (stripos($text, 'm')) {
            $text = intval($text) * 1048576;
        } elseif (stripos($text, 'k')) {
            $text = intval($text) * 1024;
        } elseif (stripos($text, 'g')) {
            $text = intval($text) * 1048576 * 1024;
        }

        return $text;

    }

    /**
     * Tells if there's a license key entered in the CB settings
     * @return bool
     * @throws Exception
     */
    public function isLicenseKeyEntered()
    {
        $licenseKey = CbSettings::getInstance()->get('product_key');
        return !empty($licenseKey);
    }

    /**
     * Store KPIs for the dashboard pulse band. Order values are net position sums (product prices
     * excl. tax, shipping and coupons) - labelled as net in the template.
     * @return stdClass Properties ordersLast30, ordersPrev30, netValueLast30, netValuePrev30,
     *                customersTotal, productsPublished
     */
    public function getStoreKpis()
    {

        $db = KenedoPlatform::getDb();
        $kpis = new stdClass();

        $since30 = KenedoTimeHelper::nowUtc('Y-m-d H:i:s', strtotime('-30 days'));
        $since60 = KenedoTimeHelper::nowUtc('Y-m-d H:i:s', strtotime('-60 days'));

        /** @var stdClass|null $hostKpis */
        $hostKpis = $this->getHostOrderSource() ? Cbx::get(HostOrders::class)->getHostOrderKpis($since30, $since60) : null;
        if ($hostKpis) {
            $kpis->ordersLast30 = (int) $hostKpis->ordersLast30;
            $kpis->ordersPrev30 = (int) $hostKpis->ordersPrev30;
            $kpis->netValueLast30 = (float) $hostKpis->netValueLast30;
            $kpis->netValuePrev30 = (float) $hostKpis->netValuePrev30;
            $this->addCustomerAndProductKpis($kpis);
            return $kpis;
        }

        $query = "SELECT COUNT(*) FROM `#__cbx_classic_order_records` WHERE `created_on` >= '".$db->getEscaped($since30)."'";
        $db->setQuery($query);
        $kpis->ordersLast30 = (int)$db->loadResult();

        $query = "SELECT COUNT(*) FROM `#__cbx_classic_order_records`
					WHERE `created_on` >= '".$db->getEscaped($since60)."' AND `created_on` < '".$db->getEscaped($since30)."'";
        $db->setQuery($query);
        $kpis->ordersPrev30 = (int)$db->loadResult();

        // price_net is a position's total, its quantity included
        $query = "SELECT COALESCE(SUM(op.`price_net`), 0)
					FROM `#__cbx_classic_order_positions` AS op
					INNER JOIN `#__cbx_classic_order_records` AS o ON o.`id` = op.`order_id`
					WHERE o.`created_on` >= '".$db->getEscaped($since30)."'";
        $db->setQuery($query);
        $kpis->netValueLast30 = (float)$db->loadResult();

        $query = "SELECT COALESCE(SUM(op.`price_net`), 0)
					FROM `#__cbx_classic_order_positions` AS op
					INNER JOIN `#__cbx_classic_order_records` AS o ON o.`id` = op.`order_id`
					WHERE o.`created_on` >= '".$db->getEscaped($since60)."' AND o.`created_on` < '".$db->getEscaped($since30)."'";
        $db->setQuery($query);
        $kpis->netValuePrev30 = (float)$db->loadResult();

        $this->addCustomerAndProductKpis($kpis);
        return $kpis;

    }

    /**
     * Where the host shop runs checkout (Magento), its orders are the store's orders and ConfigBox's
     * own order tables stay empty: the platform counts them (orders that carry a configured item).
     * @return bool Whether the dashboard reads its order figures from the platform
     */
    protected function getHostOrderSource()
    {
        $platform = KenedoPlatform::p();
        return ConfigboxCommerce2Settings::hostOwnsCheckout()
            && method_exists($platform, 'getHostOrderKpis')
            && method_exists($platform, 'getHostOrderWeeklyCounts')
            && method_exists($platform, 'getHostRecentOrders');
    }

    /**
     * @param stdClass $kpis Gets customersTotal and productsPublished
     * @return void
     */
    protected function addCustomerAndProductKpis($kpis)
    {

        $db = KenedoPlatform::getDb();

        // The users table also holds anonymous configurator sessions; a billing email is what makes
        // a record a customer (same picture as the customers list). The anonymous storefront tier's
        // shared public user has one too, and is nobody - an empty store showed 2 customers.
        $query = "SELECT COUNT(*) FROM `#__cbx_users` WHERE `billing_email` != '' AND `id` != ".(int) ConfigboxApiTokenHelper::getPublicUserId();
        $db->setQuery($query);
        $kpis->customersTotal = (int)$db->loadResult();

        $query = 'SELECT COUNT(*) FROM `#__cbx_products` WHERE `published` = 1';
        $db->setQuery($query);
        $kpis->productsPublished = (int)$db->loadResult();

    }

    /**
     * Store activity per ISO week for the pulse chart, oldest first, with empty weeks filled in.
     * One shared unit (counts), so the three series share one scale: carts created (top of the
     * funnel), quotations created and orders placed.
     * @param int $weeks Number of weeks to cover (incl. the current one)
     * @return stdClass[] Properties isoWeek (e.g. '2026-W29'), weekLabel (e.g. 'W29'),
     *                  carts, quotations, orders
     */
    public function getWeeklyActivity($weeks = 12)
    {

        $db = KenedoPlatform::getDb();

        // Weeks in UTC, like the times they count (PHP's own zone is the server's, not UTC)
        $utc = new DateTimeZone('UTC');
        $monday = new DateTime('monday this week', $utc);
        $first = clone $monday;
        $first->modify('-'.($weeks - 1).' weeks');
        $since = $first->format('Y-m-d');

        $series = [
            'carts'      => ['table' => '#__cbx_carts',              'dateField' => 'created_time'],
            'quotations' => ['table' => '#__cbx_classic_order_quotations',  'dateField' => 'created_on'],
            'orders'     => ['table' => '#__cbx_classic_order_records',     'dateField' => 'created_on'],
        ];

        $counts = [];
        foreach ($series as $key => $source) {
            $query = 'SELECT YEARWEEK(`'.$source['dateField'].'`, 3) AS `yearweek`, COUNT(*) AS `count`
						FROM `'.$source['table'].'`
						WHERE `'.$source['dateField']."` >= '".$db->getEscaped($since)."'
						GROUP BY YEARWEEK(`".$source['dateField'].'`, 3)';
            $db->setQuery($query);
            $counts[$key] = $db->loadResultList('yearweek', 'count');
        }

        if ($this->getHostOrderSource()) {
            $counts['orders'] = Cbx::get(HostOrders::class)->getHostOrderWeeklyCounts($since);
        }

        $buckets = [];
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $week = clone $monday;
            $week->modify('-'.$i.' weeks');
            $yearweek = $week->format('oW');

            $bucket = new stdClass();
            $bucket->isoWeek = $week->format('o').'-W'.$week->format('W');
            $bucket->weekLabel = sprintf(KText::_('DASHBOARD_WEEK_SHORT', 'W%s'), $week->format('W'));
            $bucket->carts = isset($counts['carts'][$yearweek]) ? (int)$counts['carts'][$yearweek] : 0;
            $bucket->quotations = isset($counts['quotations'][$yearweek]) ? (int)$counts['quotations'][$yearweek] : 0;
            $bucket->orders = isset($counts['orders'][$yearweek]) ? (int)$counts['orders'][$yearweek] : 0;
            $buckets[] = $bucket;
        }

        return $buckets;

    }

    /**
     * The latest orders for the dashboard list, with customer display name, status label and the
     * net position sum.
     *
     * @param int $limit
     * @return object[]
     */
    public function getRecentOrders($limit = 6)
    {

        // id, number, url, created_on, statusCodeString, customerDisplayName, netTotal
        if ($this->getHostOrderSource()) {
            return Cbx::get(HostOrders::class)->getHostRecentOrders((int) $limit);
        }

        $db = KenedoPlatform::getDb();

        $query = 'SELECT o.`id`, o.`created_on`, o.`status`,
							a.`billing_first_name`, a.`billing_last_name`, a.`billing_company_name`,
							(SELECT COALESCE(SUM(op.`price_net`), 0)
								FROM `#__cbx_classic_order_positions` AS op
								WHERE op.`order_id` = o.`id`) AS `netTotal`
					FROM `#__cbx_classic_order_records` AS o
					LEFT JOIN `#__cbx_classic_order_users` AS a ON a.`order_id` = o.`id`
					ORDER BY o.`created_on` DESC
					LIMIT '.intval($limit);
        $db->setQuery($query);
        $orders = $db->loadObjectList();

        /** @var array<int, string> $statusCodes */
        $statusCodes = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodes', [], true);

        foreach ($orders as $order) {
            $order->statusCodeString = isset($statusCodes[$order->status]) ? $statusCodes[$order->status] : $statusCodes[0];

            $nameParts = array_filter([trim($order->billing_first_name.' '.$order->billing_last_name), $order->billing_company_name]);
            $order->customerDisplayName = ($nameParts) ? implode(' - ', $nameParts) : KText::_('No customer data');
        }

        return $orders;

    }

    /**
     * Catalog entity counts for the dashboard's catalog card.
     * @return stdClass Properties products, productsPublished, pages, questions, answers, calculations
     */
    public function getCatalogCounts()
    {

        $db = KenedoPlatform::getDb();
        $counts = new stdClass();

        $queries = [
            'products'          => 'SELECT COUNT(*) FROM `#__cbx_products`',
            'productsPublished' => 'SELECT COUNT(*) FROM `#__cbx_products` WHERE `published` = 1',
            'pages'             => 'SELECT COUNT(*) FROM `#__cbx_pages`',
            'questions'         => 'SELECT COUNT(*) FROM `#__cbx_questions`',
            'answers'           => 'SELECT COUNT(*) FROM `#__cbx_answers`',
            'calculations'      => 'SELECT COUNT(*) FROM `#__cbx_calculations`',
        ];

        foreach ($queries as $key => $query) {
            $db->setQuery($query);
            $counts->$key = (int)$db->loadResult();
        }

        return $counts;

    }

}
