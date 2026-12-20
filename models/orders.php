<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxModelOrders extends KenedoModel {

	/** Carts nobody has ordered: Not ordered, In Checkout */
	const STATUSES_UNFINISHED = array(0, 1);

	/** Saved carts */
	const STATUSES_SAVED = array(8);

	/** Quotation sent, Quotation requested */
	const STATUSES_QUOTATION = array(11, 14);

	/**
	 * Memo-caches getOrders results
	 * @var object[]
	 */
	var $memoOrders = array();

	function getListingTasks() {
		$tasks = array(
				array('title'=>KText::_('Remove'), 		'task'=>'remove'),
// 				array('title'=>KText::_('Download'), 	'task'=>'getData', 'non-ajax'=>true),
		);
		return $tasks;
	}
	
	function getDetailsTasks() {
		$tasks = array(
				array('title'=>KText::_('Save'), 	'task'=>'store', 'primary' => true),
				array('title'=>KText::_('Apply'), 	'task'=>'apply'),
				array('title'=>KText::_('Cancel'), 	'task'=>'cancel'),
		);
		return $tasks;
	}

	/**
	 * @param int[] $orderIds
	 * @return bool
	 * @throws Exception
	 */
	function delete($orderIds) {

		if (is_int($orderIds)) {
			$orderIds = array($orderIds);
		}

		if ($orderIds && is_array($orderIds)) {
			foreach ($orderIds as &$id) {
				$id = intval($id);
			}
		}
		else {
			return true;
		}
		unset($id);
		
		$db = KenedoPlatform::getDb();
		
		clearstatcache();
		
		foreach ($orderIds as $orderId) {

			try {

				$db->startTransaction();

				$query = "DELETE FROM `#__cbcheckout_order_tax_class_rates` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();


				$query = "DELETE FROM `#__cbcheckout_order_cities` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_counties` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_states` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_countries` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_payment_trackings` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_invoices` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "SELECT `id`,`product_image` FROM `#__cbcheckout_order_positions` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$positions = $db->loadAssocList('id');

				if ($positions) {

					// Remove configuration entries
					$positionIds = array_keys($positions);
					$query = "DELETE FROM `#__cbcheckout_order_configurations` WHERE `position_id` IN (" . implode(',', $positionIds) . ")";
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

				$query = "DELETE FROM `#__cbcheckout_order_positions` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_shipping_methods` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_payment_methods` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_currencies` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_users` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_user_groups` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_salutations` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

				$query = "DELETE FROM `#__cbcheckout_order_strings` WHERE `order_id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();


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

				$query = "DELETE FROM `#__cbcheckout_order_records` WHERE `id` = " . intval($orderId);
				$db->setQuery($query);
				$db->query();

			}
			catch (KenedoException $e) {
				$db->rollbackTransaction();
				throw $e;
			}
			catch (Exception $e) {
				$db->rollbackTransaction();
				throw KenedoSystemException::fromException($e, 'SQL error during order deletion');
			}

			$db->commitTransaction();

			// A saved cart's lines stand in a cart of their own, which nobody reaches without this record
			ConfigboxSavedCarts::deleteCopyOf((int) $orderId);

		}
		
		return true;
		
	}
	
	function getOrders($filters = array(), $paginationInfo = array(), $orderingInfo = array()) {
		
		$selectQuery = $this->_buildQuery();

		$queryWhere = $this->_buildQueryWhere($filters);

		$orderBys = array();
		$allowedCustomColRefs = array('o.user_id','o.created_on','o.status');

		foreach ($orderingInfo as $orderingInfoItem) {

			$columnReference = $orderingInfoItem['propertyName'];

			if ($columnReference == 'o.user_id') {
				$orderBys[] 	= 'o.user_id '.$orderingInfoItem['direction'];
			}
			elseif ($columnReference == 'o.created_on') {
				$orderBys[] 	= 'o.created_on '.$orderingInfoItem['direction'];
			}
			elseif ($columnReference == 'a.shipping_last_name') {
				$orderBys[] 	= 'a.shipping_last_name '.$orderingInfoItem['direction'];
			}
			elseif ($columnReference == 'a.billing_last_name') {
				$orderBys[] 	= 'a.billing_last_name '.$orderingInfoItem['direction'];
			}
			elseif ($columnReference == 'o.status') {
				$orderBys[] 	= 'o.status '.$orderingInfoItem['direction'];
			}
			elseif ($columnReference == 'o.id') {
				$orderBys[] 	= 'o.id '.$orderingInfoItem['direction'];
			}
			elseif (in_array($columnReference, $allowedCustomColRefs)) {
				$orderBys[] 	= $columnReference.' '.$orderingInfoItem['direction'];
			}
			else {
				$orderBys[] 	= 'o.created_on '.$orderingInfoItem['direction'];
			}

		}

		if (count($orderBys)) {
			$queryOrder = ' ORDER BY '.implode(', ', $orderBys);
		}
		else {
			$queryOrder = '';
		}

		$db = KenedoPlatform::getDb();
		$query = $selectQuery.$queryWhere.$queryOrder;
		$db->setQuery($query, $paginationInfo['start'], $paginationInfo['limit']);
		$query = $db->getQuery();
		$orders = $db->loadObjectList();

		$statusCodes = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodes', array(), true);

		foreach ($orders as $order) {
			$order->statusBadgeKind = $this->getStatusBadgeKind($order->status);
			if (isset($statusCodes[$order->status])) {
				$order->statusCodeString = $statusCodes[$order->status];
			}
			else {
				$order->statusCodeString = $statusCodes[0];
			}
		}
		return $orders;
	}
	
	function _buildQuery() {
		
		$query = "	SELECT 	o.*,
							a.billing_first_name,
							a.billing_last_name,
							a.billing_company_name
					FROM `#__cbcheckout_order_records` AS o
					LEFT JOIN `#__cbcheckout_order_users` AS a ON a.order_id = o.id";

		return $query;
	}

	/**
	 * The classic orders list's quick row: what kind of record to show. The list holds carts, quotations
	 * and orders alike - only the status tells them apart. '' is everything, the one place that also shows
	 * carts nobody has ordered (Not ordered, In Checkout).
	 *
	 * @return string[] kind => label
	 */
	function getOrderKinds() {
		return array(
			''           => KText::_('ORDERS_KIND_ALL', 'Everything'),
			'quotations' => KText::_('Quotations'),
			'saved'      => KText::_('ORDERS_KIND_SAVED', 'Saved carts'),
			'orders'     => KText::_('Orders'),
		);
	}

	/**
	 * Whether a status belongs to a kind of the quick row. Orders are whatever is neither a cart nor a
	 * quotation, so a status a customization adds counts as one.
	 *
	 * @param int    $status
	 * @param string $kind See getOrderKinds()
	 * @return bool
	 */
	function isStatusOfKind($status, $kind) {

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
	function getStatusBadgeKind($status) {

		$kinds = array(
			0 => 'warning', 1 => 'warning', 2 => 'warning', 15 => 'warning',
			3 => 'success', 4 => 'success', 5 => 'success',
			6 => 'danger', 7 => 'danger', 9 => 'danger', 10 => 'danger',
			11 => 'info', 14 => 'info',
		);

		return $kinds[(int) $status] ?? 'secondary';

	}

	function _buildQueryWhere($filters) {
	    
		$db = KenedoPlatform::getDb();
	    
	    // prepare the WHERE clause 
		$where = array();

		if ($filters['filter_status'] != '' && $filters['filter_status'] != -1) {
			$where[] = 'o.status = '.intval($filters['filter_status']);
		}

		// The quick row's kind - the status above narrows within it
		$kind = $filters['filter_kind'] ?? '';
		if ($kind === 'quotations') {
			$where[] = 'o.status IN ('.implode(',', self::STATUSES_QUOTATION).')';
		}
		elseif ($kind === 'saved') {
			$where[] = 'o.status IN ('.implode(',', self::STATUSES_SAVED).')';
		}
		elseif ($kind === 'orders') {
			$where[] = 'o.status NOT IN ('.implode(',', array_merge(self::STATUSES_UNFINISHED, self::STATUSES_SAVED, self::STATUSES_QUOTATION)).')';
		}

		if ($filters['filter_nameorder']) {

			$filterValue = mb_strtolower($filters['filter_nameorder']);
			$filterWords = explode(' ', $filterValue);
			$orWheres = [];
			foreach ($filterWords as $filterWord) {
				$orWheres[] = "LOWER(CONCAT_WS(' ', a.shipping_first_name, a.shipping_last_name, a.shipping_company_name, a.shipping_email)) LIKE '%".$db->getEscaped($filterWord)."%'";
				$orWheres[] = "LOWER(CONCAT_WS(' ', a.billing_first_name, a.billing_last_name, a.billing_company_name, a.billing_email)) LIKE '%".$db->getEscaped($filterWord)."%'";
			}
			if (count($orWheres)) {
				$where[] = "(".implode(" OR \n", $orWheres).")";
			}

		}

		if ($filters['filter_startdate']) {
			$filterStartDate = KenedoTimeHelper::getNormalizedTime($filters['filter_startdate'],'datetime');
			$where[] = "o.created_on > '".$db->getEscaped($filterStartDate)."'";
		}

		if ($filters['filter_enddate']) {
			$filterEndDate = $filters['filter_enddate'];
			if (strlen($filterEndDate) <= 10) {
				$filterEndDate .= ' 23:59';
			}
			$filterEndDate = KenedoTimeHelper::getNormalizedTime($filterEndDate,'datetime');

			$where[] = "o.created_on <= '".$db->getEscaped($filterEndDate)."'";
		}

		if ($filters['filter_user_id']) {
			$where[] = "o.user_id = ".intval($filters['filter_user_id']);
		}

		$storeId = ConfigboxStoreHelper::getStoreId();
		if ($storeId != 1) {
			$where[] = "o.store_id = ".intval($storeId);
		}

		// return the WHERE clause
		return (count($where)) ? ' WHERE '.implode(" AND \n", $where) : '';

	}

	function getTotalRecords($filters) {
		$query = $this->_buildQuery();
		$query.= $this->_buildQueryWhere($filters);

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$db->query();

		$total = $db->getReturnedRows();
		return $total;
	}

	/**
	 * @param array $filters The list's filters; only statuses of the chosen kind are offered
	 * @return string HTML of the select
	 */
	function getStatusDropdown($filters) {

		$statusCodes = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodes', array(), true);

		$options = array();
		$options[-1] = KText::_('QUOTE_FILTER_ANY', 'All');

		foreach ($statusCodes as $key=>$code) {
			if ($this->isStatusOfKind($key, $filters['filter_kind'] ?? '')) {
				$options[$key] = $code;
			}
		}

		$selected = ($filters['filter_status'] === '' || $filters['filter_status'] === null) ? -1 : (int) $filters['filter_status'];

		// The list goes by the applied value until the Filter button is pressed (kenedo.js, getListFilters)
		return KenedoHtml::getSelectField('filter_status', $options, $selected, -1, false, 'cb-list-filter form-select', null, array('data-applied-value' => $selected));

	}

	function getUserOrders() {
		
		$userId = ConfigboxUserHelper::getUserId();
		if (!$userId) {
			return array();
		}
			
		$db = KenedoPlatform::getDb();
		$query = "SELECT `id` FROM `#__cbcheckout_order_records` WHERE `user_id` = ".(int)$userId." ORDER BY `created_on` DESC";
		$db->setQuery($query);
		$orders = $db->loadAssocList();
			
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$cbOrders = array();
			
		foreach ($orders as $order) {
			$cbOrders[] = $orderModel->getOrderRecord($order['id']);
		}
			
		return $cbOrders;
		
	}

}
