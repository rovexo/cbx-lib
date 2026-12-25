<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The deliveries of a webhook, one row each, written by ConfigboxWebhookHelper. Read-only
 * everywhere: listed under the webhook, readable over the API (entity `webhook-delivery`),
 * retried by a task, never edited.
 *
 * @method ConfigboxRecordWebhookDelivery|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordWebhookDelivery[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 */
class ConfigboxModelWebhookDeliveries extends KenedoModel {

	function getEntityName() {
		return 'webhook-delivery';
	}

	function getApiArea() {
		return ConfigboxApiTokenHelper::AREA_STORE;
	}

	function getApiOperations() {
		return array('list', 'read');
	}

	function getTableName() {
		return '#__configbox_webhook_deliveries';
	}

	function getTableKey() {
		return 'id';
	}

	/**
	 * A log: nothing to add, remove or copy by hand.
	 * @return array
	 */
	function getListingTasks() {
		return array();
	}

	function isRecordReadOnly() {
		return true;
	}

	function getDefaultListSort() {
		return array('id', 'DESC');
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name'=>'id',
			'label'=>KText::_('ID'),
			'type'=>'id',
			'default'=>0,
			'positionList'=>10,
			'canSortBy'=>true,
			'positionForm'=>100,
		);

		$propDefs['webhook_id'] = array(
			'name'=>'webhook_id',
			'label'=>KText::_('Webhook'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'defaultlabel'=>KText::_('Select a webhook'),
			'modelClass'=>'ConfigboxModelWebhooks',
			'modelMethod'=>'getRecords',
			'required'=>1,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'positionForm'=>200,
			'apiTitle'=>'Webhook',
			'apiDescription'=>'The webhook this delivery went to.',
		);

		$propDefs['created_at'] = array(
			'name'=>'created_at',
			'label'=>KText::_('When'),
			'type'=>'datetime',
			'required'=>0,
			'positionList'=>20,
			'canSortBy'=>true,
			'listCellWidth'=>'150px',
			'positionForm'=>300,
			'apiTitle'=>'Created at',
			'apiDescription'=>'When the event happened.',
		);

		$propDefs['event'] = array(
			'name'=>'event', 'dataType' => 'varchar(60)',
			'label'=>KText::_('Event'),
			'type'=>'dropdown',
			'choices'=>self::eventChoices(),
			'default'=>'',
			'required'=>0,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminwebhookdeliveries',
			'positionList'=>30,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'positionForm'=>400,
			'apiTitle'=>'Event',
			'apiDescription'=>'The event key.',
		);

		$propDefs['status'] = array(
			'name'=>'status', 'dataType' => 'varchar(20)',
			'label'=>KText::_('Outcome'),
			'type'=>'dropdown',
			'choices'=>array(
				ConfigboxWebhookHelper::STATUS_PENDING => KText::_('Waiting'),
				ConfigboxWebhookHelper::STATUS_OK => KText::_('Delivered'),
				ConfigboxWebhookHelper::STATUS_FAILED => KText::_('Failed, retrying'),
				ConfigboxWebhookHelper::STATUS_DEAD => KText::_('Given up'),
			),
			'badges'=>array(
				ConfigboxWebhookHelper::STATUS_PENDING => 'secondary',
				ConfigboxWebhookHelper::STATUS_OK => 'success',
				ConfigboxWebhookHelper::STATUS_FAILED => 'warning',
				ConfigboxWebhookHelper::STATUS_DEAD => 'danger',
			),
			'default'=>ConfigboxWebhookHelper::STATUS_PENDING,
			'required'=>0,
			'positionList'=>40,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'listCellWidth'=>'120px',
			'positionForm'=>500,
			'apiTitle'=>'Status',
			'apiDescription'=>'`pending` (not yet attempted), `ok` (the receiver answered 2xx), `failed` (a retry is scheduled), `dead` (every retry failed).',
		);

		$propDefs['attempts'] = array(
			'name'=>'attempts', 'dataType' => 'int',
			'label'=>KText::_('Attempts'),
			'type'=>'number',
			'numberType'=>'integer',
			'required'=>0,
			'default'=>0,
			'positionList'=>50,
			'listCellWidth'=>'80px',
			'positionForm'=>600,
			'apiTitle'=>'Attempts',
			'apiDescription'=>'How many times delivery was tried.',
		);

		$propDefs['response_status'] = array(
			'name'=>'response_status', 'dataType' => 'int', 'nullable' => true,
			'label'=>KText::_('Answer'),
			'type'=>'number',
			'numberType'=>'integer',
			'required'=>0,
			'positionList'=>60,
			'listCellWidth'=>'80px',
			'positionForm'=>700,
			'apiTitle'=>'Response status',
			'apiDescription'=>'The HTTP status the receiver answered on the last attempt, or empty when it did not answer.',
		);

		$propDefs['response_excerpt'] = array(
			'name'=>'response_excerpt', 'dataType' => 'varchar(500)',
			'label'=>KText::_('What came back'),
			'type'=>'string',
			'required'=>0,
			'maxLength'=>500,
			'positionList'=>70,
			'positionForm'=>800,
			'apiTitle'=>'Response excerpt',
			'apiDescription'=>'The start of the receiver\'s answer, or the transport error.',
		);

		$propDefs['next_attempt_at'] = array(
			'name'=>'next_attempt_at',
			'label'=>KText::_('Next attempt'),
			'type'=>'datetime',
			'required'=>0,
			'positionList'=>80,
			'listCellWidth'=>'150px',
			'positionForm'=>900,
			'apiTitle'=>'Next attempt at',
			'apiDescription'=>'When the next retry is due, or empty.',
		);

		$propDefs['last_attempt_at'] = array(
			'name'=>'last_attempt_at',
			'label'=>KText::_('Last attempt'),
			'type'=>'datetime',
			'required'=>0,
			'positionForm'=>1000,
			'apiTitle'=>'Last attempt at',
			'apiDescription'=>'When delivery was last tried.',
		);

		$propDefs['delivered_at'] = array(
			'name'=>'delivered_at',
			'label'=>KText::_('Delivered'),
			'type'=>'datetime',
			'required'=>0,
			'positionForm'=>1100,
			'apiTitle'=>'Delivered at',
			'apiDescription'=>'When the receiver answered 2xx, or empty.',
		);

		$propDefs['event_key'] = array(
			'name'=>'event_key', 'dataType' => 'varchar(190)',
			'label'=>KText::_('Idempotency key'),
			'type'=>'string',
			'required'=>0,
			'maxLength'=>190,
			'positionForm'=>1200,
			'apiTitle'=>'Idempotency key',
			'apiDescription'=>'The `key` in the envelope - the same on every attempt of one event.',
		);

		$propDefs['payload'] = array(
			'readNullable' => true,
			'name'=>'payload', 'dataType' => 'mediumtext',
			'label'=>KText::_('Payload'),
			'type'=>'json',
			'required'=>0,
			'positionForm'=>1300,
			'apiTitle'=>'Payload',
			'apiDescription'=>'The JSON envelope as it was sent.',
		);

		// The retry button, on the record screen.
		$propDefs['actions'] = array(
			'name'=>'actions',
			'label'=>KText::_('Try again'),
			'type'=>'webhookactions',
			'actionKind'=>'retry',
			'positionForm'=>1400,
		);

		return $propDefs;

	}

	/**
	 * @return array key => label
	 */
	protected static function eventChoices() {
		$choices = array();
		foreach (ConfigboxWebhookEvents::getEvents() as $key => $event) {
			$choices[$key] = $event['label'];
		}
		return $choices;
	}

	/**
	 * Nothing stores here.
	 * @inheritDoc
	 */
	function store($data = NULL) {
		throw new KenedoValidationException(KText::_('Deliveries are written by the system and cannot be edited.'));
	}

}
