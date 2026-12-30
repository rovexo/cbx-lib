<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use ConfigboxModelOrderrecord;
use ConfigboxModelQuotation;
use ConfigboxOrderData;
use ConfigboxSavedCarts;
use ConfigboxStoreHelper;
use ConfigboxUserHelper;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Html\Html as KenedoHtml;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\Records\SortDirection;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function array_keys;
use function array_merge;
use function clearstatcache;
use function count;
use function explode;
use function implode;
use function in_array;
use function intval;
use function is_array;
use function is_file;
use function is_int;
use function is_writable;
use function mb_strtolower;
use function strlen;
use function unlink;

#[LegacyName('ConfigboxModelOrders')]
class OrdersModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'orders';

    /** Carts nobody has ordered: Not ordered, In Checkout */
    public const STATUSES_UNFINISHED = [0, 1];

    /** Saved carts */
    public const STATUSES_SAVED = [8];

    /** Quotation sent, Quotation requested */
    public const STATUSES_QUOTATION = [11, 14];

    /**
     * Memo-caches getOrders results
     * @var stdClass[]
     */
    public $memoOrders = [];

    public function getListingTasks()
    {
        $tasks = [
                ['title' => KText::_('Remove'), 		'task' => 'remove'],
// 				array('title'=>KText::_('Download'), 	'task'=>'getData', 'non-ajax'=>true),
        ];
        return $tasks;
    }

    public function getDetailsTasks()
    {
        $tasks = [
                ['title' => KText::_('Save'), 	'task' => 'store', 'primary' => true],
                ['title' => KText::_('Apply'), 	'task' => 'apply'],
                ['title' => KText::_('Cancel'), 	'task' => 'cancel'],
        ];
        return $tasks;
    }

    /**
     * @param int[] $orderIds
     * @return bool
     * @throws Exception
     */
    public function delete($orderIds)
    {

        if (is_int($orderIds)) {
            $orderIds = [$orderIds];
        }

        if ($orderIds && is_array($orderIds)) {
            foreach ($orderIds as &$id) {
                $id = intval($id);
            }
        } else {
            return true;
        }
        unset($id);

        $db = KenedoPlatform::getDb();

        clearstatcache();

        foreach ($orderIds as $orderId) {

            try {

                $db->startTransaction();

                $query = 'DELETE FROM `#__cbx_classic_order_tax_class_rates` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_cities` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_counties` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_states` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_countries` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_payment_trackings` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_invoices` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'SELECT `id`,`product_image` FROM `#__cbx_classic_order_positions` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $positions = $db->loadAssocList('id');

                if ($positions) {

                    // Remove configuration entries
                    $positionIds = array_keys($positions);
                    $query = 'DELETE FROM `#__cbx_classic_order_configurations` WHERE `position_id` IN (' . implode(',', $positionIds) . ')';
                    $db->setQuery($query);
                    $db->query();

                    // Delete position images, if there are any
                    foreach ($positions as $position) {
                        if ($position['product_image']) {
                            $path = KenedoPlatform::p()->getDirDataCustomer().'/public/position_images/' . $position['product_image'];
                            if (is_file($path) && is_writable($path) && is_writable(KenedoPlatform::p()->getDirDataCustomer().'/public/position_images')) {
                                $succ = unlink($path);
                                // If deleting failed, log it, but continue
                                if (!$succ) {
                                    KLog::log('Could not remove position image in "' . $path . '" for order id "' . $orderId . '"', 'error');
                                }
                            }
                        }
                    }

                }

                $query = 'DELETE FROM `#__cbx_classic_order_positions` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_shipping_methods` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_payment_methods` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_currencies` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_users` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_user_groups` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_salutations` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                $query = 'DELETE FROM `#__cbx_classic_order_strings` WHERE `order_id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

                /** @var ConfigboxModelQuotation $quoteModel It reads files only and is no KenedoModel */
                $quoteModel = KenedoModel::getModel('ConfigboxModelQuotation');
                $quotation = $quoteModel->getQuotation($orderId);

                if ($quotation) {

                    if ($quoteModel->isQuotationFileRemovable($orderId) == false) {
                        $msg = KText::sprintf('The quotation file for order id %s is write-protected and cannot be removed. Order was not deleted. Please check file permissions of the quotation folder and its files.', $orderId);
                        throw new Exception($msg);
                    }

                    $success = $quoteModel->removeQuotation($orderId);
                    if ($success == false) {
                        throw new Exception('Quotation for order id "' . $orderId . '" could not be removed.');
                    }

                }

                $query = 'DELETE FROM `#__cbx_classic_order_records` WHERE `id` = ' . intval($orderId);
                $db->setQuery($query);
                $db->query();

            } catch (KenedoException $e) {
                $db->rollbackTransaction();
                throw $e;
            } catch (Exception $e) {
                $db->rollbackTransaction();
                throw KenedoSystemException::fromException($e, 'SQL error during order deletion');
            }

            $db->commitTransaction();

            // A saved cart's lines stand in a cart of their own, which nobody reaches without this record
            ConfigboxSavedCarts::deleteCopyOf((int) $orderId);

        }

        return true;

    }

    /**
     * The classic orders of the list, each with the text and the badge of its status.
     *
     * @param array<string, int|string|null> $filters As the list view collects them (filter_status, filter_nameorder …)
     * @param array<string, int> $paginationInfo start and limit
     * @param array<int, array<string, string>> $orderingInfo propertyName and direction each
     * @return stdClass[]
     */
    public function getOrders($filters = [], $paginationInfo = [], $orderingInfo = [])
    {

        $selectQuery = $this->_buildQuery();

        $queryWhere = $this->_buildQueryWhere($filters);

        $orderBys = [];
        $sortable = ['o.user_id', 'o.created_on', 'a.shipping_last_name', 'a.billing_last_name', 'o.status', 'o.id'];

        foreach ($orderingInfo as $orderingInfoItem) {
            $column = in_array($orderingInfoItem['propertyName'], $sortable, true) ? $orderingInfoItem['propertyName'] : 'o.created_on';
            $orderBys[] = $column.' '.Cbx::get(SortDirection::class)->of($orderingInfoItem['direction']);
        }

        if (count($orderBys)) {
            $queryOrder = ' ORDER BY '.implode(', ', $orderBys);
        } else {
            $queryOrder = '';
        }

        $db = KenedoPlatform::getDb();
        $query = $selectQuery.$queryWhere.$queryOrder;
        $db->setQuery($query, $paginationInfo['start'], $paginationInfo['limit']);
        $orders = $db->loadObjectList();

        $statusCodes = $this->getStatusCodes();

        foreach ($orders as $order) {
            $order->statusBadgeKind = $this->getStatusBadgeKind($order->status);
            $order->statusCodeString = $statusCodes[$order->status] ?? $statusCodes[0] ?? null;
        }
        return $orders;
    }

    /**
     * @return string
     */
    public function _buildQuery()
    {

        $query = '	SELECT 	o.*,
							a.billing_first_name,
							a.billing_last_name,
							a.billing_company_name
					FROM `#__cbx_classic_order_records` AS o
					LEFT JOIN `#__cbx_classic_order_users` AS a ON a.order_id = o.id';

        return $query;
    }

    /**
     * @return array<int, string> Status => its text, as the observers name them
     */
    protected function getStatusCodes()
    {
        $codes = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodes', [], true);

        /** @var array<int, string> $texts */
        $texts = is_array($codes) ? $codes : [];

        return $texts;
    }

    /**
     * The classic orders list's quick row: what kind of record to show. The list holds carts, quotations
     * and orders alike - only the status tells them apart. '' is everything, the one place that also shows
     * carts nobody has ordered (Not ordered, In Checkout).
     *
     * @return string[] kind => label
     */
    public function getOrderKinds()
    {
        return [
            ''           => KText::_('ORDERS_KIND_ALL', 'Everything'),
            'quotations' => KText::_('Quotations'),
            'saved'      => KText::_('ORDERS_KIND_SAVED', 'Saved carts'),
            'orders'     => KText::_('Orders'),
        ];
    }

    /**
     * Whether a status belongs to a kind of the quick row. Orders are whatever is neither a cart nor a
     * quotation, so a status a customization adds counts as one.
     *
     * @param int    $status
     * @param string $kind See getOrderKinds()
     * @return bool
     */
    public function isStatusOfKind($status, $kind)
    {

        $status = (int) $status;

        if ($kind === 'quotations') {
            return in_array($status, self::STATUSES_QUOTATION, true);
        }
        if ($kind === 'saved') {
            return in_array($status, self::STATUSES_SAVED, true);
        }
        if ($kind === 'orders') {
            return (in_array($status, array_merge(self::STATUSES_UNFINISHED, self::STATUSES_SAVED, self::STATUSES_QUOTATION), true) === false);
        }

        return true;

    }

    /**
     * The colour of a status' badge: what kind of state it is, not a colour per status.
     *
     * @param int $status
     * @return string See KenedoViewHelper::getBadgeHtml()
     */
    public function getStatusBadgeKind($status)
    {

        $kinds = [
            0 => 'warning', 1 => 'warning', 2 => 'warning', 15 => 'warning',
            3 => 'success', 4 => 'success', 5 => 'success',
            6 => 'danger', 7 => 'danger', 9 => 'danger', 10 => 'danger',
            11 => 'info', 14 => 'info',
        ];

        return $kinds[(int) $status] ?? 'secondary';

    }

    /**
     * @param array<string, int|string|null> $filters
     * @return string '' for no condition
     */
    public function _buildQueryWhere($filters)
    {

        $db = KenedoPlatform::getDb();

        // prepare the WHERE clause
        $where = [];

        if ($filters['filter_status'] != '' && $filters['filter_status'] != -1) {
            $where[] = 'o.status = '.intval($filters['filter_status']);
        }

        // The quick row's kind - the status above narrows within it
        $kind = $filters['filter_kind'] ?? '';
        if ($kind === 'quotations') {
            $where[] = 'o.status IN ('.implode(',', self::STATUSES_QUOTATION).')';
        } elseif ($kind === 'saved') {
            $where[] = 'o.status IN ('.implode(',', self::STATUSES_SAVED).')';
        } elseif ($kind === 'orders') {
            $where[] = 'o.status NOT IN ('.implode(',', array_merge(self::STATUSES_UNFINISHED, self::STATUSES_SAVED, self::STATUSES_QUOTATION)).')';
        }

        if ($filters['filter_nameorder']) {

            $filterValue = mb_strtolower((string) $filters['filter_nameorder']);
            $filterWords = explode(' ', $filterValue);
            $orWheres = [];
            foreach ($filterWords as $filterWord) {
                $orWheres[] = "LOWER(CONCAT_WS(' ', a.shipping_first_name, a.shipping_last_name, a.shipping_company_name, a.shipping_email)) LIKE '%".$db->getEscaped($filterWord)."%'";
                $orWheres[] = "LOWER(CONCAT_WS(' ', a.billing_first_name, a.billing_last_name, a.billing_company_name, a.billing_email)) LIKE '%".$db->getEscaped($filterWord)."%'";
            }
            if (count($orWheres)) {
                $where[] = '('.implode(" OR \n", $orWheres).')';
            }

        }

        if ($filters['filter_startdate']) {
            $filterStartDate = KenedoTimeHelper::getNormalizedTime((string) $filters['filter_startdate'], 'datetime');
            $where[] = "o.created_on > '".$db->getEscaped($filterStartDate)."'";
        }

        if ($filters['filter_enddate']) {
            $filterEndDate = (string) $filters['filter_enddate'];
            if (strlen($filterEndDate) <= 10) {
                $filterEndDate .= ' 23:59';
            }
            $filterEndDate = KenedoTimeHelper::getNormalizedTime($filterEndDate, 'datetime');

            $where[] = "o.created_on <= '".$db->getEscaped($filterEndDate)."'";
        }

        if ($filters['filter_user_id']) {
            $where[] = 'o.user_id = '.intval($filters['filter_user_id']);
        }

        $storeId = ConfigboxStoreHelper::getStoreId();
        if ($storeId != 1) {
            $where[] = 'o.store_id = '.intval($storeId);
        }

        // return the WHERE clause
        return (count($where)) ? ' WHERE '.implode(" AND \n", $where) : '';

    }

    /**
     * @param array<string, int|string|null> $filters
     * @return int
     */
    public function getTotalRecords($filters)
    {
        $query = $this->_buildQuery();
        $query .= $this->_buildQueryWhere($filters);

        $db = KenedoPlatform::getDb();
        $db->setQuery($query);
        $db->query();

        $total = $db->getReturnedRows();
        return $total;
    }

    /**
     * @param array<string, int|string|null> $filters The list's filters; only statuses of the chosen kind are offered
     * @return string HTML of the select
     */
    public function getStatusDropdown($filters)
    {

        $options = [];
        $options[-1] = KText::_('QUOTE_FILTER_ANY', 'All');

        foreach ($this->getStatusCodes() as $key => $code) {
            if ($this->isStatusOfKind($key, (string) ($filters['filter_kind'] ?? ''))) {
                $options[$key] = $code;
            }
        }

        $selected = ($filters['filter_status'] === '' || $filters['filter_status'] === null) ? -1 : (int) $filters['filter_status'];

        // The list goes by the applied value until the Filter button is pressed (kenedo.js, getListFilters)
        return KenedoHtml::getSelectField('filter_status', $options, (string) $selected, '-1', false, 'cb-list-filter form-select', null, ['data-applied-value' => (string) $selected]);

    }

    /**
     * The signed-in customer's classic orders, the newest first.
     *
     * @return array<int, ConfigboxOrderData|null>
     */
    public function getUserOrders()
    {

        $userId = ConfigboxUserHelper::getUserId();
        if (!$userId) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $query = 'SELECT `id` FROM `#__cbx_classic_order_records` WHERE `user_id` = '.(int)$userId.' ORDER BY `created_on` DESC';
        $db->setQuery($query);
        $orders = $db->loadAssocList();

        $orderModel = KenedoModel::getModel(ConfigboxModelOrderrecord::class);
        $cbOrders = [];

        foreach ($orders as $order) {
            $cbOrders[] = $orderModel->getOrderRecord($order['id']);
        }

        return $cbOrders;

    }

}
