<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxOrderData;
use ConfigboxStoreHelper;
use ConfigboxUserData;
use ConfigboxUserHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;
use Rovexo\CbxCore\Sales\Views\EmailInvoiceView as ConfigboxViewEmailinvoice;

#[LegacyName('ConfigboxViewEmailinvoice')]
class EmailInvoiceView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'emailinvoice';

	public $component = 'com_configbox';
	public $controllerName = 'emailinvoice';

	/**
	 * @var ConfigboxOrderData $orderRecord
	 * @see ConfigboxModelOrderrecord::getOrderRecord
	 */
	public $orderRecord;

	/**
	 * @var object $invoiceRecord The invoice's row
	 * @see \Rovexo\CbxCore\Sales\Models\InvoiceModel::getInvoiceData
	 */
	public $invoiceRecord;

	/**
	 * @var object $shopData
	 */
	public $shopData;

	/**
	 * @var ConfigboxUserData $customer
	 */
	public $customer;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {
		$this->shopData = ConfigboxStoreHelper::getStoreRecord();
		$this->customer = ConfigboxUserHelper::getUser();
	}
	
}