<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use ConfigboxStaffAudit;
use ConfigboxTracking;
use ConfigboxTrackingIdentifiers;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\TrackingEventsModel as ConfigboxModelTrackingevents;
use Rovexo\CbxCore\Store\Views\Admin\TrackingEventView as ConfigboxViewAdmintrackingevent;
use stdClass;

use function array_column;
use function array_filter;
use function get_object_vars;
use function implode;
use function in_array;
use function json_decode;
use function json_encode;

/**
 * One conversion event: what happened, who, consent, the products, and the event as it was sent.
 * Parts: default, summary (the three boxes), sending (why the server's message did not get through), items, raw; links
 * (to a product or list) in summary and items.
 */
#[LegacyName('ConfigboxViewAdmintrackingevent')]
class TrackingEventView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admintrackingevent';

	public $component = 'com_configbox';
	public $controllerName = 'admintrackingevents';

	/** @var object The row of #__cbx_tracking_events */
	public $event;

	/** @var array The event's parameters */
	public $params = array();

	/** @var array[] The products of the event: id, name, category, quantity, price, urlEdit, urlStore ('' for a product that is gone or not published) */
	public $items = array();

	public $eventTitle = '';
	public $statusLabel = '';
	public $statusBadge = '';

	/** @var string Why the server did not send it, '' when there is nothing to say */
	public $reason = '';

	/** @var bool */
	public $canSendAgain = false;

	/** @var string Until when Google takes it */
	public $sendableUntil = '';

	/** @var string[]|null Product and product list of the event: title, urlEdit, urlStore - part 'summary' */
	public $product = null;
	public $list = null;

	/** @var string[] What part 'links' links to: urlEdit, urlStore; set before it is rendered */
	public $links = array('urlEdit' => '', 'urlStore' => '');

	/** @var string The whole record as JSON - part 'raw' */
	public $rawJson = '';

	public $documentUrl = '';
	public $customerUrl = '';
	public $urlList = '';

	/** @return ConfigboxModelTrackingevents */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTrackingevents');
	}

	function getPageTitle() {
		return $this->eventTitle ?: KText::_('TRACKING_LABEL_EVENT', 'Event');
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/trackingEvents::initOnce';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->urlList = KLink::getRoute('index.php?option=com_configbox&controller=admintrackingevents', false);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_tracking_events` WHERE `id` = :id", array('id' => KRequest::getInt('id', 0)));
		$this->event = $db->loadObject();
		if (!$this->event) {
			return;
		}

		$labels = ConfigboxModelTrackingevents::getEventLabels();
		$this->eventTitle = isset($labels[$this->event->event_name]) ? $labels[$this->event->event_name] : $this->event->event_name;
		$this->params = (array) json_decode((string) $this->event->event_data, true);

		$sentItems = array_filter(isset($this->params['items']) ? (array) $this->params['items'] : array(), 'is_array');
		$products = ConfigboxTrackingIdentifiers::findProducts(array_column($sentItems, 'item_id'));

		foreach ($sentItems as $item) {
			$itemId = isset($item['item_id']) ? (string) $item['item_id'] : '';
			$product = isset($products[$itemId]) ? $products[$itemId] : null;
			$categories = array();
			foreach (array('item_category', 'item_category2', 'item_category3', 'item_category4', 'item_category5') as $key) {
				if (!empty($item[$key])) {
					$categories[] = $item[$key];
				}
			}
			$this->items[] = array(
				'id' => $itemId,
				'name' => isset($item['item_name']) ? (string) $item['item_name'] : '',
				'category' => implode(' > ', $categories),
				'quantity' => isset($item['quantity']) ? (string) $item['quantity'] : '',
				'price' => isset($item['price']) ? ConfigboxModelTrackingevents::formatValue($item['price'], $this->event->currency) : '',
				'urlEdit' => $product ? $this->getEditUrl('adminproducts', $product->id) : '',
				'urlStore' => ($product && $product->published) ? ConfigboxTrackingIdentifiers::getProductPageUrl($product->id) : '',
			);
		}
		$this->prepareSubjects();
		$this->rawJson = $this->getRawJson();

		if ($this->event->send_status !== ConfigboxTracking::SEND_NONE) {
			$statusLabels = ConfigboxModelTrackingevents::getStatusLabels();
			$badges = ConfigboxModelTrackingevents::getStatusBadges();
			$this->statusLabel = $statusLabels[$this->event->send_status];
			$this->statusBadge = $badges[$this->event->send_status];
			$this->reason = ConfigboxModelTrackingevents::describeSendMessage($this->event->send_message);
		}
		$this->canSendAgain = ConfigboxTracking::canSendAgain($this->event);
		$this->sendableUntil = ConfigboxTracking::getSendableUntil($this->event->created_at);
		$this->documentUrl = ConfigboxModelTrackingevents::getDocumentUrl($this->event->document_type, $this->event->document_id, $this->event->transaction_id);
		$this->customerUrl = $this->event->user_id ? ConfigboxStaffAudit::getSubjectUrl('customer', (int) $this->event->user_id) : '';
	}

	protected function getEditUrl($controller, $id) {
		return KLink::getRoute('index.php?option=com_configbox&controller='.$controller.'&task=edit&id='.(int) $id, false);
	}

	/** The product and the list the event is about, as they are today; the event's own names where they are gone */
	protected function prepareSubjects() {

		$db = KenedoPlatform::getDb();

		if ($this->event->product_id) {
			$id = (int) $this->event->product_id;
			$db->setPreparedQuery("SELECT `published` FROM `#__cbx_products` WHERE `id` = :id", array('id' => $id));
			$published = $db->loadResult();
			$title = ConfigboxModelTrackingevents::getProductTitle($id, isset($this->items[0]) ? $this->items[0]['name'] : '');
			$this->product = array(
				'title' => $title,
				'urlEdit' => ($published !== null) ? $this->getEditUrl('adminproducts', $id) : '',
				'urlStore' => $published ? ConfigboxTrackingIdentifiers::getProductPageUrl($id) : '',
			);
		}

		if ($this->event->list_id) {
			$id = (int) $this->event->list_id;
			$db->setPreparedQuery("SELECT `published` FROM `#__cbx_lists` WHERE `id` = :id", array('id' => $id));
			$published = $db->loadResult();
			$this->list = array(
				'title' => ConfigboxModelTrackingevents::getListTitle($id, (string) ($this->params['item_list_name'] ?? '')),
				'urlEdit' => ($published !== null) ? $this->getEditUrl('adminlists', $id) : '',
				'urlStore' => $published ? ConfigboxTrackingIdentifiers::getListPageUrl($id) : '',
			);
		}
	}

	/** @return string Every column of the record, empty ones too: that something is missing is worth knowing */
	protected function getRawJson() {
		$raw = array('event' => $this->event->event_name);
		foreach (get_object_vars($this->event) as $column => $value) {
			if (in_array($column, array('id', 'event_name', 'event_data'), true)) {
				continue;
			}
			if (in_array($column, array('consent_statistics', 'consent_marketing'), true)) {
				$value = (bool) $value;
			}
			$raw[$column] = $value;
		}
		$raw['parameters'] = $this->params ?: new stdClass();
		return (string) json_encode($raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

}
