<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Api\Keys\KeyReminders;
use Rovexo\CbxCore\Cbx;

/**
 * Keys of the store nobody can be asked about (their contact has left or was never named), for whoever may manage keys.
 */
class ConfigboxDashboardQueueKindKeys extends ConfigboxDashboardQueueKind {

	public function getOrdering() {
		return 80;
	}

	public function getItems() {

		if (!Cbx::get(AccessCheck::class)->may('connections:manage') || !ConfigboxUpdateHelper::tableFieldExists('#__cbx_api_tokens', 'contact_account_id')) {
			return array();
		}

		$list = array();

		foreach (Cbx::get(KeyReminders::class)->getWithoutContact() as $key) {
			$list[] = (object) array(
				'title'     => $key->string('name'),
				'subtitle'  => '',
				'meta'      => '',
				'url'       => KLink::getRoute('index.php?option=com_configbox&controller=adminapitokens&task=edit&id='.$key->int('id')),
				'linkLabel' => KText::_('KEYS_CONTACT_CHOOSE', 'Choose a person'),
			);
		}

		if (!$list) {
			return array();
		}

		$item = $this->newItem('contact');
		$item->label = KText::_('DASHBOARD_QUEUE_LABEL_KEYS', 'Keys');
		$item->title = (count($list) === 1)
			? KText::_('KEYS_DASH_CONTACT_ONE', '1 store key has no contact person')
			: sprintf(KText::_('KEYS_DASH_CONTACT_MANY', '%s store keys have no contact person'), count($list));
		$item->subtitle = implode(', ', array_map(function($row) { return $row->title; }, array_slice($list, 0, 3)));
		$item->count = count($list);
		$item->actionLabel = KText::_('DASHBOARD_QUEUE_ACTION_SEE', 'See them');
		$item->actionUrl = KLink::getRoute('index.php?option=com_configbox&controller=adminapitokens', false);
		$item->detailPart = 'queue_list';
		$item->detail = $list;

		return array($item);
	}

}
