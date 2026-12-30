<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use Collator;
use ConfigboxCacheHelper;
use ConfigboxCurrencyHelper;
use ConfigboxStaffAudit;
use ConfigboxTracking;
use DateTime;
use DateTimeZone;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\ViewTools as KenedoViewHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function addcslashes;
use function array_fill_keys;
use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function asort;
use function class_exists;
use function count;
use function ctype_digit;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_scalar;
use function json_decode;
use function mb_substr;
use function natcasesort;
use function preg_match;
use function preg_replace;
use function str_replace;
use function trim;

/**
 * The store's own record of conversion events, read-only: written by ConfigboxTracking, listed on the screen
 * "Conversion tracking" (controller admintrackingevents).
 *
 * @see ConfigboxTracking
 */
#[LegacyName('ConfigboxModelTrackingevents')]
class TrackingEventsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'trackingevents';

    public function getEntityName()
    {
        return 'tracking-event';
    }

    /** Not an API entity: the record is read on its screen. */
    public function getApiOperations()
    {
        return [];
    }

    public function getTableName()
    {
        return '#__cbx_tracking_events';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getListingTasks()
    {
        return [
            [
                'title' => KText::_('TRACKING_BUTTON_SETTINGS', 'Settings'),
                'link' => KLink::getRoute('index.php?option=com_configbox&controller=adminconfig&open=tracking_start', false),
            ],
        ];
    }

    public function isRecordReadOnly()
    {
        return true;
    }

    public function store($data)
    {
        throw new KenedoValidationException(KText::_('TRACKING_EVENTS_READ_ONLY', 'Events are a record of what happened and cannot be changed or deleted.'));
    }

    public function delete($ids)
    {
        throw new KenedoValidationException(KText::_('TRACKING_EVENTS_READ_ONLY', 'Events are a record of what happened and cannot be changed or deleted.'));
    }

    /**
     * The filter panel's values, set by the list view for its own reads only
     *
     * @var array<string, string>|null
     */
    public static $listFilters = null;

    /**
     * @return array<string, string> name => value meaning "no filter"; for `period` that is the last 30 days
     */
    public static function getListFilterDefaults()
    {
        return ['period' => '', 'q' => '', 'event' => '', 'product' => '', 'who' => '', 'group' => '', 'channel' => '', 'status' => '', 'from' => '', 'to' => ''];
    }

    /**
     * @param array<array-key, mixed> $input as posted (te[...])
     * @return array<string, string> Known names only, dates as YYYY-MM-DD, ids as digits
     */
    public static function cleanListFilters(array $input)
    {
        $out = self::getListFilterDefaults();
        foreach ($out as $name => $default) {
            $value = (isset($input[$name]) && is_scalar($input[$name])) ? trim((string) $input[$name]) : '';
            if ($name === 'from' || $name === 'to') {
                $value = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
            } elseif ($name === 'product') {
                $value = ctype_digit($value) ? $value : '';
            }
            $out[$name] = mb_substr($value, 0, 64);
        }
        // Days of one's own win over the period beside them
        if ($out['from'] !== '' || $out['to'] !== '') {
            $out['period'] = self::PERIOD_CUSTOM;
        } elseif ($out['period'] === self::PERIOD_CUSTOM || !isset(self::getPeriodLabels()[$out['period']])) {
            $out['period'] = '';
        }
        return $out;
    }

    public const PERIOD_CUSTOM = 'custom';

    /** @return string[] period filter => label; '' is what the list shows by itself */
    public static function getPeriodLabels()
    {
        return [
            ''                  => KText::_('TRACKING_PERIOD_30', 'Last 30 days'),
            '7'                 => KText::_('TRACKING_PERIOD_7', 'Last 7 days'),
            'today'             => KText::_('TRACKING_PERIOD_TODAY', 'Today'),
            'all'               => KText::_('TRACKING_PERIOD_ALL', 'All events'),
            self::PERIOD_CUSTOM => KText::_('TRACKING_PERIOD_CUSTOM', 'From … to …'),
        ];
    }

    /**
     * @param array<string, string> $filters cleanListFilters()
     * @return string[] from, to: YYYY-MM-DD as the reader's calendar has it, '' where open
     */
    public static function getPeriodDays(array $filters)
    {
        if ($filters['period'] === self::PERIOD_CUSTOM) {
            return ['from' => $filters['from'], 'to' => $filters['to']];
        }
        if ($filters['period'] === 'all') {
            return ['from' => '', 'to' => ''];
        }
        $days = ['' => 30, '7' => 7, 'today' => 1];
        $from = new DateTime('now', new DateTimeZone(KenedoTimeHelper::getOutputTimeZoneName() ?: 'UTC'));
        $from->modify('-'.($days[$filters['period']] - 1).' day');
        return ['from' => $from->format('Y-m-d'), 'to' => ''];
    }

    /**
     * @param array<string, string> $filters cleanListFilters()
     * @return int How many filters are set, the period apart
     */
    public static function countActiveListFilters(array $filters)
    {
        unset($filters['period']);
        return count(array_filter($filters, function ($value) {
            return $value !== '';
        }));
    }

    /**
     * @param array<string, string> $filters cleanListFilters()
     * @return string[] SQL conditions, values escaped
     */
    protected function getListFilterConditions(array $filters)
    {

        $db = KenedoPlatform::getDb();
        $table = '`'.$this->getModelName().'`';
        $where = [];

        foreach (['event' => 'event_name', 'group' => 'customer_group', 'channel' => 'sales_channel', 'status' => 'send_status'] as $name => $column) {
            if ($filters[$name] !== '') {
                $where[] = $table.'.`'.$column."` = '".$db->getEscaped($filters[$name])."'";
            }
        }
        if ($filters['product'] !== '') {
            $where[] = $table.'.`product_id` = '.(int) $filters['product'];
        }
        if ($filters['who'] === 'no_consent') {
            $where[] = $table.'.`consent_statistics` = 0';
        } elseif ($filters['who'] !== '') {
            $where[] = $table.'.`consent_statistics` = 1 AND '.$table.".`buyer_role` = '".$db->getEscaped($filters['who'])."'";
        }
        if ($filters['q'] !== '') {
            $like = "'%".addcslashes($db->getEscaped($filters['q']), '%_')."%'";
            $columns = ['event_id', 'transaction_id', 'event_name', 'event_data'];
            $conditions = array_map(function ($column) use ($table, $like) {
                return $table.'.`'.$column.'` LIKE '.$like;
            }, $columns);
            // The record names a quote by its id only
            $conditions[] = '('.$table.".`document_type` = 'quote' AND ".$table.'.`document_id` IN (SELECT `id` FROM `#__cbx_quote` WHERE `quote_number` LIKE '.$like.'))';
            $where[] = '('.implode(' OR ', $conditions).')';
        }
        return array_merge($where, self::getPeriodConditions($filters, $table.'.'));
    }

    /**
     * Days as the reader sees them; the record is in UTC.
     *
     * @param array<string, string> $filters cleanListFilters()
     * @param string $prefix The table's quoted name with a dot, or ''
     * @return string[] SQL conditions
     */
    protected static function getPeriodConditions(array $filters, $prefix = '')
    {
        $where = [];
        $days = self::getPeriodDays($filters);
        foreach (['from' => '>=', 'to' => '<'] as $name => $operator) {
            $utc = ($days[$name] !== '') ? self::getDayStartUtc($days[$name], ($name === 'to') ? 1 : 0) : '';
            if ($utc !== '') {
                $where[] = $prefix.'`created_at` '.$operator." '".KenedoPlatform::getDb()->getEscaped($utc)."'";
            }
        }
        return $where;
    }

    /**
     * The steps the summary counts, first look to order.
     * Event: onConfigboxTrackingSummarySteps(&$steps)
     *
     * @return string[] Event names
     */
    public static function getSummarySteps()
    {
        $steps = ['view_item', 'configure_start', 'add_to_cart', 'generate_lead', 'purchase'];
        KenedoObserver::triggerEvent('onConfigboxTrackingSummarySteps', [&$steps]);
        return $steps;
    }

    /**
     * How often each step happened in the period, by who sold. Other filters do not count: a number is the list one gets
     * for that step and channel.
     *
     * @param array<string, string> $filters cleanListFilters()
     * @return array<string, array{counts: array<string, int>, values: array<string, float>}> By channel: how often each event happened, and by currency the net value of the purchases
     */
    public static function getSummary(array $filters)
    {

        $db = KenedoPlatform::getDb();
        $steps = self::getSummarySteps();
        $summary = [];
        foreach (array_keys(self::getChannelLabels()) as $channel) {
            $summary[$channel] = ['counts' => array_fill_keys($steps, 0), 'values' => []];
        }
        if (!$steps) {
            return [];
        }

        $where = self::getPeriodConditions($filters);
        $where[] = '`event_name` IN (:steps)';
        $db->setPreparedQuery('SELECT `sales_channel`, `event_name`, `currency`, COUNT(*) AS `number`, SUM(`value`) AS `total`
			FROM `#__cbx_tracking_events` WHERE '.implode(' AND ', $where).' GROUP BY `sales_channel`, `event_name`, `currency`', ['steps' => $steps]);

        foreach ((array) $db->loadObjectList() as $row) {
            $channel = (string) $row->sales_channel;
            if (!isset($summary[$channel])) {
                continue;
            }
            $summary[$channel]['counts'][$row->event_name] += (int) $row->number;
            if ($row->event_name === 'purchase' && $row->total !== null) {
                $summary[$channel]['values'][(string) $row->currency] = (float) $row->total;
            }
        }
        return $summary;
    }

    /** @return bool Whether the record holds anything at all */
    public static function hasEvents()
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT 1 FROM `#__cbx_tracking_events` LIMIT 1');
        return (bool) $db->loadResult();
    }

    /**
     * @param string $day YYYY-MM-DD
     * @param int $addDays
     * @return string Y-m-d H:i:s in UTC, '' for no valid day
     */
    protected static function getDayStartUtc($day, $addDays = 0)
    {
        try {
            $time = new DateTime($day.' 00:00:00', new DateTimeZone(KenedoTimeHelper::getOutputTimeZoneName() ?: 'UTC'));
            $time->modify('+'.(int) $addDays.' day');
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
        return ['created_at', 'DESC'];
    }

    /** Events with the same value: the newest first, and in the same order on every page of the list. */
    public function getRecords($filters = [], $pagination = [], $ordering = [], $languageTag = '', $countOnly = false)
    {
        if ($ordering) {
            $ordering = isset($ordering['propertyName']) ? [$ordering] : $ordering;
            $ordering[] = ['propertyName' => 'id', 'direction' => 'DESC'];
        }
        return parent::getRecords($filters, $pagination, $ordering, $languageTag, $countOnly);
    }

    /**
     * @param string[] $labels value => label
     * @param string $column
     * @return string SQL that sorts the column by what the list shows for it (KenedoModel, 'sortExpression')
     */
    protected static function getLabelSortExpression(array $labels, $column = '{column}')
    {
        if (class_exists('Collator')) {
            (new Collator(str_replace('-', '_', KText::getLanguageTag())))->asort($labels);
        } else {
            asort($labels, SORT_FLAG_CASE | SORT_STRING);
        }
        $db = KenedoPlatform::getDb();
        $values = array_map(function ($value) use ($db) {
            return "'".$db->getEscaped((string) $value)."'";
        }, array_keys($labels));
        return $values ? 'NULLIF(FIELD('.$column.', '.implode(', ', $values).'), 0)' : $column;
    }

    /** @return string SQL: the product's title in the reader's language, for a product that is gone the name the event has */
    protected function getProductSortExpression()
    {
        return "COALESCE((SELECT `text` FROM `#__cbx_strings` WHERE `type` = 1 AND `key` = {column} AND `language_tag` = '".KenedoPlatform::getDb()->getEscaped((string) KText::getLanguageTag())."' LIMIT 1),
			IF({column} IS NULL, NULL, JSON_UNQUOTE(JSON_EXTRACT(`".$this->getModelName()."`.`event_data`, '$.items[0].item_name'))))";
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'label' => KText::_('ID'),
            'type' => 'id',
            'default' => 0,
            'canSortBy' => true,
            'listCheckboxes' => false,
            'positionForm' => 100,
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at',
            'label' => KText::_('TRACKING_LABEL_WHEN', 'When'),
            'type' => 'datetime',
            'required' => 0,
            'canSortBy' => true,
            'positionList' => 20,
            'listValue' => ['ConfigboxModelTrackingevents', 'getWhenCellHtml'],
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'admintrackingevents',
            'positionForm' => 200,
            'apiTitle' => 'Created at',
            'apiDescription' => 'When it happened (UTC).',
        ];

        $propDefs['event_name'] = [
            'name' => 'event_name', 'dataType' => 'varchar(40)',
            'label' => KText::_('TRACKING_LABEL_EVENT', 'Event'),
            'type' => 'dropdown',
            'choices' => self::getEventLabels(),
            'listValue' => ['ConfigboxModelTrackingevents', 'getEventCellHtml'],
            'default' => '',
            'required' => 0,
            'canSortBy' => true,
            'sortExpression' => self::getLabelSortExpression(self::getEventLabels()),
            'positionList' => 30,
            'positionForm' => 300,
            'apiTitle' => 'Event name',
            'apiDescription' => 'GA4\'s name of the event, or a store\'s own.',
        ];

        $propDefs['buyer_role'] = [
            'name' => 'buyer_role', 'dataType' => 'varchar(16)', 'nullable' => true,
            'label' => KText::_('TRACKING_LABEL_WHO', 'Who'),
            'type' => 'dropdown',
            'choices' => self::getRoleLabels(),
            'listValue' => ['ConfigboxModelTrackingevents', 'getWhoCellHtml'],
            'default' => '',
            'required' => 0,
            'canSortBy' => true,
            'sortExpression' => self::getLabelSortExpression(self::getRoleLabels() + ['no_consent' => KText::_('TRACKING_NO_CONSENT', 'No consent')], 'IF(`'.$this->getModelName()."`.`consent_statistics` = 1, {column}, 'no_consent')"),
            'positionList' => 40,
            'positionForm' => 400,
            'apiTitle' => 'Buyer role',
            'apiDescription' => '`guest`, `direct` or `sales_partner`.',
        ];

        $propDefs['sales_channel'] = [
            'name' => 'sales_channel', 'dataType' => 'varchar(16)', 'nullable' => true,
            'label' => KText::_('GOOGLE_SETUP_DIM_SALES_CHANNEL', 'Sold by'),
            'type' => 'dropdown',
            'choices' => self::getChannelLabels(),
            'listValue' => ['ConfigboxModelTrackingevents', 'getChannelCellHtml'],
            'default' => '',
            'required' => 0,
            'canSortBy' => true,
            'sortExpression' => self::getLabelSortExpression(self::getChannelLabels()),
            'positionList' => 50,
            'positionForm' => 500,
            'apiTitle' => 'Sales channel',
            'apiDescription' => '`direct` or `sales_partner`: whose sale it is.',
        ];

        $propDefs['product_id'] = [
            'name' => 'product_id', 'dataType' => 'int unsigned', 'nullable' => true,
            'label' => KText::_('Product'),
            'type' => 'number',
            'numberType' => 'integer',
            'listValue' => ['ConfigboxModelTrackingevents', 'getProductCellHtml'],
            'required' => 0,
            'canSortBy' => true,
            'sortExpression' => $this->getProductSortExpression(),
            'positionList' => 60,
            'positionForm' => 600,
            'apiTitle' => 'Product id',
            'apiDescription' => 'The product of the event\'s first item.',
        ];

        $propDefs['document_id'] = [
            'name' => 'document_id', 'dataType' => 'int unsigned', 'nullable' => true,
            'label' => KText::_('TRACKING_LABEL_DOCUMENT', 'Order or quote'),
            'type' => 'number',
            'numberType' => 'integer',
            'listValue' => ['ConfigboxModelTrackingevents', 'getDocumentCellHtml'],
            'required' => 0,
            'canSortBy' => true,
            'sortExpression' => '{column}',
            'positionList' => 70,
            'positionForm' => 700,
            'apiTitle' => 'Document id',
            'apiDescription' => 'The order or quote the event belongs to.',
        ];

        $propDefs['value'] = [
            'name' => 'value', 'dataType' => 'decimal(20,4)', 'nullable' => true,
            'label' => KText::_('TRACKING_LABEL_VALUE', 'Net value'),
            'type' => 'number',
            'listValue' => ['ConfigboxModelTrackingevents', 'getValueCellHtml'],
            'required' => 0,
            'canSortBy' => true,
            'sortExpression' => '{column}',
            'positionList' => 80,
            'positionForm' => 800,
            'apiTitle' => 'Value',
            'apiDescription' => 'Net, without tax and shipping.',
        ];

        // Only a store whose server reports has something to say here
        $propDefs['send_status'] = [
            'name' => 'send_status', 'dataType' => 'varchar(16)',
            'label' => KText::_('TRACKING_COLUMN_SENT', 'Google'),
            'type' => 'dropdown',
            'choices' => self::getStatusLabels(),
            'badges' => self::getStatusBadges(),
            'listValue' => ['ConfigboxModelTrackingevents', 'getStatusCellHtml'],
            'default' => 'none',
            'required' => 0,
            'canSortBy' => true,
            'sortExpression' => self::getLabelSortExpression(self::getStatusLabels()),
            'positionForm' => 900,
            'apiTitle' => 'Send status',
            'apiDescription' => '`none` (the browser reports), `queued`, `sending`, `sent`, `failed` or `skipped`.',
        ];
        if (ConfigboxTracking::getGa4Sender() === ConfigboxTracking::SENDER_SERVER) {
            $propDefs['send_status']['positionList'] = 90;
        }

        return $propDefs;
    }

    /* ---- Words ---- */

    /** @return string[] event name => what a store owner calls it */
    public static function getEventLabels()
    {
        $labels = [
            'view_item_list'     => KText::_('TRACKING_EVENT_VIEW_ITEM_LIST', 'Product list viewed'),
            'select_item'        => KText::_('TRACKING_EVENT_SELECT_ITEM', 'Product chosen in a list'),
            'view_item'          => KText::_('TRACKING_EVENT_VIEW_ITEM', 'Product viewed'),
            'configure_start'    => KText::_('TRACKING_EVENT_CONFIGURE_START', 'Configuration started'),
            'configure_page'     => KText::_('TRACKING_EVENT_CONFIGURE_PAGE', 'Configurator page viewed'),
            'configure_complete' => KText::_('TRACKING_EVENT_CONFIGURE_COMPLETE', 'Configuration completed'),
            'add_to_cart'        => KText::_('TRACKING_EVENT_ADD_TO_CART', 'Added to cart'),
            'remove_from_cart'   => KText::_('TRACKING_EVENT_REMOVE_FROM_CART', 'Removed from cart'),
            'view_cart'          => KText::_('TRACKING_EVENT_VIEW_CART', 'Cart viewed'),
            'save_cart'          => KText::_('TRACKING_EVENT_SAVE_CART', 'Cart saved'),
            'begin_checkout'     => KText::_('TRACKING_EVENT_BEGIN_CHECKOUT', 'Checkout started'),
            'add_shipping_info'  => KText::_('TRACKING_EVENT_ADD_SHIPPING_INFO', 'Delivery details entered'),
            'add_payment_info'   => KText::_('TRACKING_EVENT_ADD_PAYMENT_INFO', 'Payment method chosen'),
            'quote_request_start' => KText::_('TRACKING_EVENT_QUOTE_START', 'Quote request started'),
            'purchase'           => KText::_('TRACKING_EVENT_PURCHASE', 'Purchase'),
            'refund'             => KText::_('TRACKING_EVENT_REFUND', 'Refund'),
            'generate_lead'      => KText::_('GOOGLE_SETUP_KEY_LEAD', 'Quote requested'),
            'quote_accepted'     => KText::_('GOOGLE_SETUP_KEY_ACCEPTED', 'Quote accepted'),
            'sign_up'            => KText::_('TRACKING_EVENT_SIGN_UP', 'Account created'),
            'login'              => KText::_('TRACKING_EVENT_LOGIN', 'Signed in'),
        ];
        KenedoObserver::triggerEvent('onConfigboxTrackingEventLabels', [&$labels]);
        return $labels;
    }

    /**
     * @return array<string, string>
     */
    public static function getRoleLabels()
    {
        return [
            ConfigboxTracking::ROLE_GUEST   => KText::_('TRACKING_ROLE_GUEST', 'Guest'),
            ConfigboxTracking::ROLE_DIRECT  => KText::_('TRACKING_ROLE_DIRECT', 'Customer'),
            ConfigboxTracking::ROLE_PARTNER => KText::_('TRACKING_ROLE_PARTNER', 'Sales partner'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getChannelLabels()
    {
        return [
            'direct'        => KText::_('TRACKING_CHANNEL_DIRECT', 'Direct'),
            'sales_partner' => KText::_('TRACKING_ROLE_PARTNER', 'Sales partner'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getStatusLabels()
    {
        return [
            'none'    => KText::_('TRACKING_STATUS_NONE', 'By the browser'),
            'queued'  => KText::_('TRACKING_STATUS_QUEUED', 'Waiting'),
            'sending' => KText::_('TRACKING_STATUS_QUEUED', 'Waiting'),
            'sent'    => KText::_('TRACKING_STATUS_SENT', 'Sent'),
            'failed'  => KText::_('TRACKING_STATUS_FAILED', 'Failed'),
            'skipped' => KText::_('TRACKING_STATUS_SKIPPED', 'Not sent'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getStatusBadges()
    {
        return ['none' => 'secondary', 'queued' => 'warning', 'sending' => 'warning', 'sent' => 'success', 'failed' => 'danger', 'skipped' => 'secondary'];
    }

    /**
     * @param string|null $message
     * @return string What send_message means; Google's or the network's own words stay as they are
     */
    public static function describeSendMessage($message)
    {
        $texts = [
            'no_consent'     => KText::_('TRACKING_REASON_NO_CONSENT', 'The visitor did not agree to statistics.'),
            'no_client_id'   => KText::_('TRACKING_REASON_NO_CLIENT_ID', 'Google Analytics had not given this visitor an ID yet.'),
            'not_configured' => KText::_('TRACKING_REASON_NOT_CONFIGURED', 'The settings for sending from the server are incomplete.'),
            'too_old'        => KText::_('TRACKING_REASON_TOO_OLD', 'It waited longer than the 72 hours Google accepts.'),
        ];
        return $texts[(string) $message] ?? (string) $message;
    }

    /* ---- Cells ---- */

    /**
     * @param stdClass $record
     * @return string The time, with the year only where it is another one
     */
    public static function getWhenCellHtml($record)
    {
        $format = KText::_('KENEDO_DATEFORMAT_PHP_DATE_AND_TIME', 'Y-m-d H:i');
        if (KenedoTimeHelper::getFormatted($record->created_at, 'Y') === KenedoTimeHelper::getFormatted('NOW', 'Y')) {
            $format = trim((string) preg_replace('~(, |/|-| )?Y(-|/|\. )?~', '', $format));
        }
        return '<span class="text-nowrap">'.hsc(KenedoTimeHelper::getFormatted($record->created_at, $format)).'</span>';
    }

    /** @return string[] The events a store lives on; they stand out in the list */
    protected static function getMainEventNames()
    {
        return ['purchase', 'refund', 'generate_lead', 'quote_accepted'];
    }

    /**
     * @param stdClass $record
     * @return string
     */
    public static function getEventCellHtml($record)
    {
        $labels = self::getEventLabels();
        $name = (string) $record->event_name;
        $text = '<span title="'.hsc($name).'">'.hsc(isset($labels[$name]) ? $labels[$name] : $name).'</span>';
        $text = in_array($name, self::getMainEventNames(), true) ? '<strong>'.$text.'</strong>' : $text;
        $row = self::getRow($record);
        if (empty($row->list_id)) {
            return $text;
        }
        $name = self::getEventParams($record)['item_list_name'] ?? '';
        return $text.'<span class="cb-tracking-second">'.hsc(self::getListTitle((int) $row->list_id, is_scalar($name) ? (string) $name : '')).'</span>';
    }

    /**
     * @param int $id
     * @param string $nameThen What the event calls it
     * @return string The product list's title; for one that is gone its name then, or its number
     */
    public static function getListTitle($id, $nameThen = '')
    {
        $title = trim((string) ConfigboxCacheHelper::getTranslation('#__cbx_strings', 20, (int) $id));
        $title = ($title !== '') ? $title : $nameThen;
        return ($title !== '') ? $title : KText::_('TRACKING_LABEL_LIST', 'Product list').' '.(int) $id;
    }

    /**
     * @param stdClass $record
     * @return string
     */
    public static function getWhoCellHtml($record)
    {
        $parts = explode(' · ', self::getWhoText($record), 2);
        $muted = self::getRow($record)->consent_statistics ? '' : ' class="text-body-secondary"';
        return '<span'.$muted.'>'.hsc($parts[0]).'</span>'.(isset($parts[1]) ? '<span class="cb-tracking-second">'.hsc($parts[1]).'</span>' : '');
    }

    /**
     * @param stdClass $record
     * @return string
     */
    public static function getChannelCellHtml($record)
    {
        return self::getChannelHtml((string) $record->sales_channel);
    }

    /**
     * @param string $channel
     * @return string A sales partner is marked, a direct sale is plain text
     */
    public static function getChannelHtml($channel)
    {
        $labels = self::getChannelLabels();
        $text = hsc(isset($labels[$channel]) ? $labels[$channel] : $channel);
        return ($channel === 'direct' || $channel === '') ? $text : '<span class="cb-tracking-partner">'.$text.'</span>';
    }

    /**
     * @param stdClass $record
     * @return string A badge only where somebody may have to look
     */
    public static function getStatusCellHtml($record)
    {
        $status = (string) $record->send_status;
        $labels = self::getStatusLabels();
        $badges = self::getStatusBadges();
        $text = isset($labels[$status]) ? $labels[$status] : $status;
        if (isset($badges[$status]) && in_array($badges[$status], ['warning', 'danger'], true)) {
            return KenedoViewHelper::getBadgeHtml($badges[$status], $text);
        }
        return '<span class="text-body-secondary text-nowrap">'.(($status === ConfigboxTracking::SEND_SENT) ? '<i class="fa fa-check" aria-hidden="true"></i> ' : '').hsc($text).'</span>';
    }

    /**
     * @param stdClass $record
     * @return string "Customer · Trade customers", "Guest", "No consent"
     */
    public static function getWhoText($record)
    {
        $row = self::getRow($record);
        if (!$row->consent_statistics) {
            return KText::_('TRACKING_NO_CONSENT', 'No consent');
        }
        $labels = self::getRoleLabels();
        $role = isset($labels[$row->buyer_role]) ? $labels[$row->buyer_role] : (string) $row->buyer_role;
        return implode(' · ', array_filter([$role, ($row->buyer_role === ConfigboxTracking::ROLE_GUEST) ? '' : (string) $row->customer_group]));
    }

    /**
     * @param stdClass $record
     * @return string
     */
    public static function getProductCellHtml($record)
    {
        if (!(int) $record->product_id) {
            return '';
        }
        $items = self::getEventParams($record)['items'] ?? null;
        $item = is_array($items) ? ($items[0] ?? null) : null;
        $name = is_array($item) ? ($item['item_name'] ?? '') : '';
        return hsc(self::getProductTitle((int) $record->product_id, is_scalar($name) ? (string) $name : ''));
    }

    /**
     * @param int    $id
     * @param string $nameThen What the event calls it
     * @return string The title; for a product that is gone its name then, or its number
     */
    public static function getProductTitle($id, $nameThen = '')
    {
        $title = trim((string) ConfigboxCacheHelper::getTranslation('#__cbx_strings', 1, (int) $id));
        $title = ($title !== '') ? $title : $nameThen;
        return ($title !== '') ? $title : KText::_('Product').' '.(int) $id;
    }

    /**
     * @param stdClass $record
     * @return string
     */
    public static function getDocumentCellHtml($record)
    {
        $row = self::getRow($record);
        if (!$row->document_id) {
            return '';
        }
        $text = self::getDocumentNumber($row->document_type, $row->document_id, $row->transaction_id);
        $url = self::getDocumentUrl($row->document_type, $row->document_id, $row->transaction_id);
        return ($url !== '') ? '<a href="'.hsc($url).'">'.hsc($text).'</a>' : hsc($text);
    }

    /**
     * @param string $type order, quote, record or refund
     * @param int    $id
     * @param string $transactionId The number the event was sent with; quotes have none
     * @return string What the reader knows the document by; for a quote that is gone its id, '' without a document
     */
    public static function getDocumentNumber($type, $id, $transactionId = '')
    {
        if ((string) $transactionId !== '') {
            return (string) $transactionId;
        }
        $number = '';
        if ($type === 'quote' && $id) {
            $db = KenedoPlatform::getDb();
            $db->setPreparedQuery('SELECT `quote_number` FROM `#__cbx_quote` WHERE `id` = :id', ['id' => (int) $id]);
            $number = (string) $db->loadResult();
        }
        return ($number !== '') ? $number : ($id ? (string) (int) $id : '');
    }

    /**
     * @param string $type order, quote, record or refund
     * @param int|string $id
     * @param string|null $number The number the event was sent with
     * @return string '' for a document without a screen
     */
    public static function getDocumentUrl($type, $id, $number = '')
    {
        // A refund is named by its own id; its order has the screen
        if ($type === 'refund') {
            $db = KenedoPlatform::getDb();
            $db->setPreparedQuery('SELECT `id` FROM `#__cbx_order` WHERE `order_number` = :number', ['number' => (string) $number]);
            $type = 'order';
            $id = (int) $db->loadResult();
        }
        $subjects = ['order' => 'salesorder', 'quote' => 'quote', 'record' => 'order'];
        return isset($subjects[$type]) ? ConfigboxStaffAudit::getSubjectUrl($subjects[$type], (int) $id) : '';
    }

    /**
     * @param stdClass $record
     * @return string
     */
    public static function getValueCellHtml($record)
    {
        $row = self::getRow($record);
        return ($row->value === null) ? '' : '<span class="text-nowrap">'.hsc(self::formatValue($row->value, $row->currency)).'</span>';
    }

    /**
     * @param int|float|string $value
     * @param string $currency
     * @return string In the event's currency, which need not be the store's today
     */
    public static function formatValue($value, $currency)
    {
        return ConfigboxCurrencyHelper::getFormattedIn((float) $value, (string) $currency);
    }

    /** @var stdClass[] */
    protected static $rows = [];

    /**
     * @param stdClass $record
     * @return array<array-key, mixed> What the event was sent with
     */
    protected static function getEventParams($record)
    {
        return (array) json_decode((string) (self::getRow($record)->event_data ?? ''), true);
    }

    /**
     * The list reads its columns only; the cells need more of the row
     *
     * @param stdClass $record
     * @return stdClass
     */
    public static function getRow($record)
    {
        $id = (int) $record->id;
        if (!isset(self::$rows[$id])) {
            $db = KenedoPlatform::getDb();
            $db->setPreparedQuery('SELECT * FROM `#__cbx_tracking_events` WHERE `id` = :id', ['id' => $id]);
            self::$rows[$id] = $db->loadObject() ?: $record;
        }
        return self::$rows[$id];
    }

    /**
     * @return array{product: array<int, string>, group: array<string, string>, event: array<string, string>} What the record holds
     */
    public static function getFilterChoices()
    {

        $db = KenedoPlatform::getDb();
        $choices = ['product' => [], 'group' => [], 'event' => []];

        $db->setQuery('SELECT DISTINCT `product_id` FROM `#__cbx_tracking_events` WHERE `product_id` IS NOT NULL');
        foreach ((array) $db->loadResultList() as $id) {
            $choices['product'][(int) $id] = self::getProductTitle((int) $id);
        }
        $db->setQuery('SELECT DISTINCT `customer_group` FROM `#__cbx_tracking_events` WHERE `customer_group` IS NOT NULL');
        foreach ((array) $db->loadResultList() as $group) {
            $choices['group'][(string) $group] = (string) $group;
        }
        $labels = self::getEventLabels();
        $db->setQuery('SELECT DISTINCT `event_name` FROM `#__cbx_tracking_events`');
        foreach ((array) $db->loadResultList() as $name) {
            $choices['event'][(string) $name] = $labels[(string) $name] ?? (string) $name;
        }
        natcasesort($choices['product']);
        natcasesort($choices['group']);
        natcasesort($choices['event']);

        return $choices;
    }

}
