<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxModelOption {

	function getAnswer($answerId = NULL) {

		$query = "	SELECT  answer.*,
							answer.price AS basePriceStatic,
							answer.price_recurring AS basePriceRecurringStatic

							FROM `#__configbox_answers` AS answer
							";

		if ($answerId) {
			$query .= " WHERE answer.id = ".(int)$answerId;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$answer = $db->loadObject();

		if ($answer) {
			$answer->title 			= ConfigboxCacheHelper::getTranslation('#__configbox_strings',  5, $answer->id);
			$answer->description 	= ConfigboxCacheHelper::getTranslation('#__configbox_strings', 15, $answer->id);
		}

		return $answer;
	}

}
