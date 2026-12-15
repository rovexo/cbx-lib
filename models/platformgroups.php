<?php
class ConfigboxModelPlatformGroups extends KenedoModel {

	function getGroups() {

		$platformGroups = array();

		if (KenedoPlatform::getName() == 'joomla') {
			$query = "SELECT * FROM `#__usergroups`";
			$db = KenedoPlatform::getDb();
			$db->setQuery($query);
			$platformGroups = $db->loadObjectList();
		}

		// Magento: customer groups. Group 0 ("NOT LOGGED IN") is left out: it is no group a customer
		// account can be in, and 0 is this field's "none selected".
		if (KenedoPlatform::getName() == 'magento2') {
			$query = "SELECT `customer_group_id` AS `id`, `customer_group_code` AS `title` FROM `customer_group` WHERE `customer_group_id` > 0 ORDER BY `customer_group_id`";
			$db = KenedoPlatform::getDb();
			$db->setQuery($query);
			$platformGroups = $db->loadObjectList();
		}

		return $platformGroups;

	}

}