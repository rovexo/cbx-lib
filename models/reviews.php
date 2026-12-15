<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordReview|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordReview[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteReview getDataFromRequest()
 */
class ConfigboxModelReviews extends KenedoModel {

	// ------ folded in from the former ConfigboxModelReviews (admin-prefix removal) ------


	/**
	 * @return string
	 */
	function getEntityName() {
		return 'review';
	}

	/**
	 * @return string Table used for storage
	 */
	function getTableName() {
		return '#__configbox_reviews';
	}

	/**
	 * @return string Name of the table's primary key
	 */
	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name'=>'id',
			'type'=>'id',
			'default'=>0,
			'label'=>KText::_('ID'),
			'positionList'=>10,
			'positionForm'=>100,
		);

		$propDefs['name'] = array(
			'name'=>'name',
			'label'=>KText::_('Name'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>20,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminreviews',
			'positionForm'=>200,
			'apiTitle'=>'Reviewer',
			'apiDescription'=>'Name shown with the review.',
		);

		$propDefs['rating'] = array(
			'name'=>'rating', 'dataType' => 'decimal(2,1)',
			'label'=>KText::_('Rating'),
			'type'=>'number',
			'choices'=> array(
				'0'=>KText::_('No rating'),
				'1.0'=>1,
				'2.0'=>2,
				'3.0'=>3,
				'4.0'=>4,
				'5.0'=>5,
			),
			'default'=>'5.0',
			'positionForm'=>300,
			'apiTitle'=>'Rating',
			'apiDescription'=>'Score given, on the store\'s review scale.',
		);

		$propDefs['comment'] = array(
			'name'=>'comment', 'dataType' => 'text',
			'label'=>KText::_('Comment'),
			'type'=>'string',
			'required'=>1,
			'controller'=>'adminreviews',
			'options'=>'USE_TEXTAREA',
			'style'=>'height:200px',
			'positionForm'=>400,
			'apiTitle'=>'Comment',
			'apiDescription'=>'The review text.',
		);

		$propDefs['date_created'] = array(
			'name'=>'date_created',
			'label'=>KText::_('Creation date'),
			'type'=>'datetime',
			'default'=>'',
			'positionForm'=>500,
			'apiTitle'=>'Submitted',
			'apiDescription'=>'When the review was left.',
		);

		$propDefs['product_id'] = array(
			'name'=>'product_id', 'nullable' => true,
			'label'=>KText::_('Product'),
			'defaultlabel'=>KText::_('Select Product'),
			'type'=>'join',

			'propNameKey'=>'id',
			'propNameDisplay'=>'title',

			'modelClass'=>'ConfigboxModelProducts',
			'modelMethod'=>'getFilterSelectData',
			'required'=>0,
			'positionList'=>30,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'positionForm'=>600,
			'apiTitle'=>'Product',
			'apiDescription'=>'The product being reviewed.',
		);

		$propDefs['language_tag'] = array(
			'name'=>'language_tag',
			'label'=>KText::_('Language'),
			'tooltip'=>KText::_('The language of the review. The language is automatically determined by the site language at the time of writing.'),
			'type'=>'pseudojoin', 'dataType'=>'varchar(5)',
			'isPseudoJoin'=>true,

			'required'=>1,
			'propNameKey'=>'tag',
			'propNameDisplay'=>'label',

			'modelClass'=>'ConfigboxModelLanguages',
			'modelMethod'=>'getActiveLanguages',
			'positionForm'=>800,
		);

		$propDefs['published'] = array(
			'name'=>'published',
			'label'=>KText::_('Active'),
			'default'=>1,
			'type'=>'published',
			'positionList'=>140,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'listCellWidth'=>'60px',
			'positionForm'=>000,
		);

		return $propDefs;

	}

	// ------ end of folded-in admin model ------


	function getReviews($productId) {

		if (function_exists('getReviews')) {
			$reviews = getReviews($productId);
			return $reviews;
		}

		$db = KenedoPlatform::getDb();

		$query = "SELECT * FROM `#__configbox_reviews` WHERE `product_id` = ".intval($productId)." AND `published` = '1' ORDER BY `date_created` DESC";
		$db->setQuery($query);
		$reviews = $db->loadObjectList();
		
		return $reviews;
		
	}

	/**
	 * @param int $listId
	 * @return array[] Keys are product ids, value is an array with keys average and count
	 */
	function getRatingInfoList($listId) {

		$productIds = ConfigboxAssignmentsHelper::getListProductIds($listId);

		return $this->getRatingInfoProducts($productIds);

	}

	/**
	 * @param int $productId
	 * @return array with keys average and count
	 */
	function getRatingInfoProduct($productId) {
		$ratingInfo = $this->getRatingInfoProducts(array($productId));
		return $ratingInfo[$productId];
	}

	/**
	 * @param int[] $productIds
	 * @return array[] Keys are product ids, value is an array with keys average and count
	 */
	function getRatingInfoProducts($productIds) {

		if (count($productIds) == 0) {
			return array();
		}

		// Prime the ratings array to return
		$ratings = array();
		foreach ($productIds as $id) {
			$ratings[$id] = array(
				'average' => NULL,
				'count' => 0,
			);
		}

		$query = "
		SELECT AVG(`rating`) AS `average`, COUNT(*) AS `count`, `product_id`
		FROM `#__configbox_reviews`
		WHERE `product_id` IN (".implode(', ', $productIds).") AND `published` = '1'
		GROUP BY `product_id`
		";
		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$infos = $db->loadAssocList('product_id');

		foreach($infos as $productId=>$info) {
			$ratings[$productId] = array(
				'average' => round($info['average'], 1),
				'count' => $info['count'],
			);
		}

		return $ratings;

	}
	
	function storeReview($productId, $name, $comment, $rating, $languageTag = NULL) {
		
		if (function_exists('storeReview')) {
			$result = storeReview($productId, $name, $comment, $rating, $languageTag);
			return $result;
		}
		
		if (!trim($name) or !trim($comment)) {
			return false;
		}
		
		$object = new stdClass();
		$object->name = $name;
		$object->rating = $rating;
		$object->comment = $comment;
		$object->published = 0;
		$object->language_tag = ($languageTag !== NULL) ? $languageTag : KenedoPlatform::p()->getLanguageTag();
		$object->date_created = KenedoTimeHelper::getNormalizedTime('NOW','datetime');
		$object->product_id = $productId;

		$db = KenedoPlatform::getDb();
		$success = $db->insertObject('#__configbox_reviews', $object, 'id');
		
		return $success;
		
	}
	
	function notifyOnReview($id, $kind, $name, $comment, $rating) {
		
		if (constant('CONFIGBOX_REVIEW_NOTIFICATION_EMAIL') == '') {
			return false;
		}
		
		$originalLanguageTag = KText::getLanguageTag();
		
		if (CbSettings::getInstance()->get('language_tag') != KText::getLanguageTag()) {
			KText::setLanguage( CbSettings::getInstance()->get('language_tag') );
		}
		
		$shopData 	= ConfigboxStoreHelper::getStoreRecord();
				
		$email = new stdClass();
		$email->fromEmail = $shopData->shopemailsales;
		$email->fromName = $shopData->shopname;
		$email->to = CbSettings::getInstance()->get('review_notification_email');
		$email->subject = KText::sprintf('New Review from %s',$name);
		$email->body = KText::_('A new review was created. Please review it at Order Management - Reviews.');
		
		if ($rating) {
			$email->body .= "\n\n".KText::sprintf('Rating is %s stars.',$rating);
		}
		
		if ($comment) {
			$email->body .= "\n\n".KText::_('Review comment is');
			$email->body .= "\n".$comment;
		}
		
		$success = KenedoPlatform::p()->sendEmail($email->fromEmail, $email->fromName, $email->to, $email->subject, $email->body);
		
		if ($originalLanguageTag != KText::getLanguageTag()) {
			KText::setLanguage($originalLanguageTag);
		}
		
		return $success;
	}
	
}