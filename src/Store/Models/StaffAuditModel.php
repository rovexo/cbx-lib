<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use ConfigboxStaffAudit;
use ConfigboxUpdateHelper;
use DateTime;
use DateTimeZone;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function array_merge;
use function ctype_digit;
use function in_array;
use function is_array;
use function is_scalar;
use function mb_substr;
use function preg_match;
use function trim;

/**
 * The staff activity log: who in the back office opened, changed, downloaded or anonymised a customer's data, and
 * when. Written by ConfigboxStaffAudit, read-only everywhere: listed on the screen "Staff activity" (controller
 * adminstaffaudit) with filters, never edited.
 *
 * @see ConfigboxStaffAudit
 */
#[LegacyName('ConfigboxModelStaffaudit')]
class StaffAuditModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'staffaudit';

    public function getEntityName()
    {
        return 'staff-activity';
    }

    /**
     * Not an API entity: the log is read on its screen. (The property definitions carry apiTitle/apiDescription all
     * the same, so opening it later is one line.)
     * @return string[]
     */
    public function getApiOperations()
    {
        return [];
    }

    public function getTableName()
    {
        return '#__cbx_staff_audit';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * A log: nothing to add, remove or copy by hand.
     *
     * @return list<array<string, mixed>>
     */
    public function getListingTasks()
    {
        return [];
    }

    public function isRecordReadOnly()
    {
        return true;
    }

    /**
     * Entries are written by ConfigboxStaffAudit::record() only, and leave by the store's retention setting only
     * (ConfigboxStaffAudit::prune()). Nobody stores, changes or deletes one by hand - not through the screen, a
     * task or any other caller of the model.
     *
     * @param stdClass $data
     * @throws KenedoValidationException always
     */
    public function store($data)
    {
        throw new KenedoValidationException(KText::_('STAFF_AUDIT_READ_ONLY', 'Staff activity is a record of what happened and cannot be changed or deleted.'));
    }

    /**
     * @see store()
     * @param int[] $ids
     * @throws KenedoValidationException always
     */
    public function delete($ids)
    {
        throw new KenedoValidationException(KText::_('STAFF_AUDIT_READ_ONLY', 'Staff activity is a record of what happened and cannot be changed or deleted.'));
    }

    /**
     * @var array<string, string>|null The values of the list's filter panel (getListFilterDefaults()), set by the list view for its
     *                 own reads only - opening an entry is never filtered away.
     */
    public static $listFilters = null;

    /**
     * The filter panel of the list: who, what, which kind of record, which record, and the days from and to (in
     * the reader's time zone, both included).
     *
     * @return array<string, string> name => value meaning "no filter"
     */
    public static function getListFilterDefaults()
    {
        return [
            'who'        => '',
            'action'     => '',
            'subject'    => '',
            'subject_id' => '',
            'from'       => '',
            'to'         => '',
        ];
    }

    /**
     * The panel's values as posted (sa[...]), cleaned: only known names, dates as YYYY-MM-DD, ids as digits.
     *
     * @param array<array-key, mixed> $input
     * @return array<string, string>
     */
    public static function cleanListFilters(array $input)
    {

        $out = self::getListFilterDefaults();

        foreach ($out as $name => $default) {
            $value = (isset($input[$name]) && is_scalar($input[$name])) ? trim((string) $input[$name]) : '';
            if (in_array($name, ['from', 'to'], true)) {
                $out[$name] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
            } elseif (in_array($name, ['who', 'subject_id'], true)) {
                $out[$name] = ctype_digit($value) ? $value : '';
            } else {
                $out[$name] = mb_substr($value, 0, 24);
            }
        }

        return $out;
    }

    /**
     * @param array<string, string> $filters cleanListFilters()
     * @return int How many filters are set
     */
    public static function countActiveListFilters(array $filters)
    {
        $count = 0;
        foreach (self::getListFilterDefaults() as $name => $default) {
            if (isset($filters[$name]) && $filters[$name] !== $default) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * The panel's filters as conditions of the list's query.
     *
     * @param array<string, string> $filters cleanListFilters()
     * @return string[] SQL conditions, values escaped
     */
    protected function getListFilterConditions(array $filters)
    {

        $db = KenedoPlatform::getDb();
        $table = '`'.$this->getModelName().'`';
        $where = [];

        if ($filters['who'] !== '') {
            $where[] = $table.'.`staff_user_id` = '.(int) $filters['who'];
        }
        if ($filters['action'] !== '') {
            $where[] = $table.".`action` = '".$db->getEscaped($filters['action'])."'";
        }
        if ($filters['subject'] !== '') {
            $where[] = $table.".`subject_type` = '".$db->getEscaped($filters['subject'])."'";
        }
        if ($filters['subject_id'] !== '') {
            $where[] = $table.'.`subject_id` = '.(int) $filters['subject_id'];
        }

        // Days as the reader sees them; the log is in UTC
        foreach (['from' => '>=', 'to' => '<'] as $name => $operator) {
            if ($filters[$name] === '') {
                continue;
            }
            $utc = self::getDayStartUtc($filters[$name], ($name === 'to') ? 1 : 0);
            if ($utc !== '') {
                $where[] = $table.'.`created_at` '.$operator." '".$db->getEscaped($utc)."'";
            }
        }

        return $where;
    }

    /**
     * @param string $day YYYY-MM-DD in the reader's time zone
     * @param int $addDays 1 for the start of the day after
     * @return string Y-m-d H:i:s in UTC, empty for no valid day
     */
    protected static function getDayStartUtc($day, $addDays = 0)
    {
        try {
            $time = new DateTime($day.' 00:00:00', new DateTimeZone(KenedoTimeHelper::getOutputTimeZoneName() ?: 'UTC'));
            if ($addDays) {
                $time->modify('+'.(int) $addDays.' day');
            }
            $time->setTimezone(new DateTimeZone('UTC'));
            return $time->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return '';
        }
    }

    protected function getAccessWheres()
    {
        $wheres = parent::getAccessWheres();
        if (is_array(self::$listFilters)) {
            $wheres = array_merge($wheres, $this->getListFilterConditions(self::$listFilters));
        }
        return $wheres;
    }

    public function getDefaultListSort()
    {
        return ['id', 'DESC'];
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'label' => KText::_('ID'),
            'type' => 'id',
            'default' => 0,
            // Not a column: the list reads by time, and the record column names what was opened
            'canSortBy' => true,
            // No row checkboxes and no "select all": a log has no bulk action (KenedoPropertyId)
            'listCheckboxes' => false,
            'positionForm' => 100,
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at',
            'label' => KText::_('STAFF_AUDIT_LABEL_WHEN', 'When'),
            'type' => 'datetime',
            'required' => 0,
            'positionList' => 20,
            'canSortBy' => true,
            // Only the date has a set width: fixed widths on every column pushed Note off a 1280 px screen
            'listCellWidth' => '150px',
            'positionForm' => 200,
            'apiTitle' => 'Created at',
            'apiDescription' => 'When it happened (UTC).',
        ];

        $propDefs['staff_name'] = [
            'name' => 'staff_name', 'dataType' => 'varchar(190)', 'nullable' => true,
            'label' => KText::_('STAFF_AUDIT_LABEL_WHO', 'Who'),
            'type' => 'string',
            'required' => 0,
            'positionList' => 30,
            'canSortBy' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminstaffaudit',
            'positionForm' => 300,
            'apiTitle' => 'Staff name',
            'apiDescription' => 'The name of the back-office user at the time, or empty for the command line and the website\'s own privacy tool.',
        ];

        $propDefs['staff_user_id'] = [
            'name' => 'staff_user_id', 'dataType' => 'int unsigned', 'nullable' => true,
            'label' => KText::_('STAFF_AUDIT_LABEL_WHO_ACCOUNT', 'Account'),
            'type' => 'dropdown',
            'choices' => self::getStaffChoices(),
            // This site's staff accounts: the committed artifacts get no value set for them
            'choicesAreSiteData' => true,
            'required' => 0,
            // Filtered in the list's own panel ("Who", a searchable picker - views/adminstaffaudit/tmpl/filters.php)
            'positionForm' => 350,
            'apiTitle' => 'Staff user id',
            'apiDescription' => 'The website account id of the back-office user.',
        ];

        $propDefs['action'] = [
            'name' => 'action', 'dataType' => 'varchar(24)',
            'label' => KText::_('STAFF_AUDIT_LABEL_ACTION', 'What'),
            'type' => 'dropdown',
            'choices' => ConfigboxStaffAudit::getActionLabels(),
            'badges' => [
                ConfigboxStaffAudit::ACTION_VIEW => 'secondary',
                ConfigboxStaffAudit::ACTION_EDIT => 'info',
                ConfigboxStaffAudit::ACTION_DOWNLOAD => 'secondary',
                ConfigboxStaffAudit::ACTION_DELETE => 'warning',
                ConfigboxStaffAudit::ACTION_EXPORT => 'primary',
                ConfigboxStaffAudit::ACTION_ANONYMISE => 'danger',
            ],
            'default' => '',
            'required' => 0,
            'positionList' => 40,
            'canSortBy' => true,
            // Filtered in the list's own panel ("What")
            'positionForm' => 400,
            'apiTitle' => 'Action',
            'apiDescription' => '`view` (opened), `edit` (saved), `delete`, `download` (a document), `export` (all data downloaded), `anonymise`, or a store\'s own word.',
        ];

        $propDefs['subject_type'] = [
            'name' => 'subject_type', 'dataType' => 'varchar(24)',
            'label' => KText::_('STAFF_AUDIT_LABEL_SUBJECT', 'Record'),
            'type' => 'dropdown',
            'choices' => ConfigboxStaffAudit::getSubjectLabels(),
            // One linked cell for the kind and the id: "Customer (Commerce) 837" (ConfigboxStaffAudit::getRecordCellHtml())
            'listValue' => ['ConfigboxStaffAudit', 'getRecordCellHtml'],
            'default' => '',
            'required' => 0,
            'positionList' => 50,
            'canSortBy' => true,
            // Filtered in the list's own panel ("Record")
            'positionForm' => 500,
            'apiTitle' => 'Subject type',
            'apiDescription' => 'What kind of record: `customer`, `party`, `company`, `order`, `salesorder`, `quote` or a store\'s own.',
        ];

        $propDefs['subject_id'] = [
            'name' => 'subject_id', 'dataType' => 'int unsigned', 'nullable' => true,
            'label' => KText::_('STAFF_AUDIT_LABEL_SUBJECT_ID', 'Record ID'),
            'type' => 'number',
            'numberType' => 'integer',
            'required' => 0,
            // Shown in the record column (subject_type); filtered in the list's own panel ("Record ID")
            'canSortBy' => true,
            'positionForm' => 600,
            'apiTitle' => 'Subject id',
            'apiDescription' => 'The id of the record. The log names records by id only, so it holds no customer data itself.',
        ];

        $propDefs['surface'] = [
            'name' => 'surface', 'dataType' => 'varchar(24)', 'nullable' => true,
            'label' => KText::_('STAFF_AUDIT_LABEL_SURFACE', 'Where'),
            'type' => 'dropdown',
            'choices' => ConfigboxStaffAudit::getSurfaceLabels(),
            'default' => '',
            'required' => 0,
            'positionList' => 70,
            'positionForm' => 700,
            'apiTitle' => 'Surface',
            'apiDescription' => '`backoffice`, `joomla-privacy` (the website\'s privacy tool), `cli` or a store\'s own.',
        ];

        $propDefs['note'] = [
            'name' => 'note', 'dataType' => 'varchar(500)', 'nullable' => true,
            'label' => KText::_('STAFF_AUDIT_LABEL_NOTE', 'Note'),
            'type' => 'string',
            'required' => 0,
            'positionList' => 80,
            'positionForm' => 800,
            'apiTitle' => 'Note',
            'apiDescription' => 'A word on what happened, e.g. the number of the data protection request. Never customer data.',
        ];

        return $propDefs;
    }

    /**
     * The people who appear in the log, for the filter.
     *
     * @return string[] user id => name
     */
    public static function getStaffChoices()
    {

        if (ConfigboxUpdateHelper::tableExists('#__cbx_staff_audit') == false) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT `staff_user_id`, MAX(`staff_name`) FROM `#__cbx_staff_audit` WHERE `staff_user_id` IS NOT NULL GROUP BY `staff_user_id` ORDER BY MAX(`staff_name`)');
        $choices = [];
        foreach ((array) $db->loadRowList() as $row) {
            $choices[(string) $row[0]] = (string) $row[1];
        }

        return $choices;
    }

}
