<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One visitor turn of a chat advisor conversation - the message, the reply, the selections
 * before/after, tokens, duration and any error. What HAPPENED inside the turn (reasoning, tool
 * calls, selections, wishes, unfulfilled requests, dropped confirmations) is one row per event in
 * #__configbox_chat_events, so it can be queried rather than JSON-walked.
 *
 * @see ConfigboxModelChatConversations for the journal's architecture notes
 *
 * @method ConfigboxRecordChatTurn|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordChatTurn[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteChatTurn getDataFromRequest()
 */
class ConfigboxModelChatTurns extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'chat-turn';
	}

	/**
	 * @return string Table used for storage
	 */
	function getTableName() {
		return '#__configbox_chat_turns';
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

		$propDefs['conversation_id'] = array(
			'name'=>'conversation_id', 'dataType'=>'int unsigned',
			'label'=>KText::_('Conversation'),
			'type'=>'join',
			'required'=>1,
			'modelClass'=>'ConfigboxModelChatConversations',
			'propNameKey'=>'id',
			'propNameDisplay'=>'reference',
			'positionList'=>20,
			'positionForm'=>200,
			'apiTitle'=>'Conversation',
			'apiDescription'=>'The conversation this exchange belongs to.',
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering', 'dataType'=>'int unsigned',
			'label'=>KText::_('Ordering'),
			'type'=>'number',
			'default'=>0,
			'positionList'=>30,
			'positionForm'=>210,
		);

		$propDefs['surface'] = array(
			'name'=>'surface', 'dataType'=>'varchar(16)', 'nullable'=>true,
			'label'=>KText::_('Surface'),
			'type'=>'string',
			'positionList'=>35,
			'positionForm'=>290,
			'tooltip'=>KText::_('Where the visitor was when they wrote - the configurator or the cart. It decides which tools the assistant had at all, so it is the first thing to check when a turn did nothing.'),
			'apiTitle'=>'Surface',
			'apiDescription'=>'Where the customer was: the configurator, or the cart.',
		);

		$propDefs['prompt_note'] = array(
			'name'=>'prompt_note', 'dataType'=>'mediumtext', 'nullable'=>true,
			'label'=>KText::_('State note'),
			'type'=>'string',
			'rows'=>6,
			'positionForm'=>295,
			'tooltip'=>KText::_('The state note the server assembled for this turn and appended to the customer message - the cart lines with their ids, what is pending, which line their words named.'),
			'apiTitle'=>'State note',
			'apiDescription'=>'The state note the server put in front of the model for this turn.',
		);

		$propDefs['visitor_message'] = array(
			'name'=>'visitor_message', 'dataType'=>'mediumtext', 'nullable'=>true,
			'label'=>KText::_('Visitor Message'),
			'type'=>'string',
			'rows'=>4,
			'positionList'=>40,
			'positionForm'=>300,
			'apiTitle'=>'Customer message',
			'apiDescription'=>'What the customer wrote.',
		);

		$propDefs['reply'] = array(
			'name'=>'reply', 'dataType'=>'mediumtext', 'nullable'=>true,
			'label'=>KText::_('Reply'),
			'type'=>'string',
			'rows'=>6,
			'positionForm'=>310,
			'apiTitle'=>'Advisor reply',
			'apiDescription'=>'What the advisor answered.',
		);

		$propDefs['selections_before'] = array(
			'name'=>'selections_before', 'dataType'=>'mediumtext', 'nullable'=>true,
			'label'=>KText::_('Selections Before'),
			'type'=>'string',
			'rows'=>5,
			'positionForm'=>350,
			'apiTitle'=>'Selections before',
			'apiDescription'=>'Configuration state before this exchange, as JSON.',
		);

		$propDefs['selections_after'] = array(
			'name'=>'selections_after', 'dataType'=>'mediumtext', 'nullable'=>true,
			'label'=>KText::_('Selections After'),
			'type'=>'string',
			'rows'=>5,
			'positionForm'=>360,
			'apiTitle'=>'Selections after',
			'apiDescription'=>'Configuration state after this exchange, as JSON.',
		);

		$propDefs['tokens_in'] = array(
			'name'=>'tokens_in', 'dataType'=>'int unsigned',
			'label'=>KText::_('Tokens In'),
			'type'=>'number',
			'default'=>0,
			'positionForm'=>400,
			'apiTitle'=>'Input tokens',
			'apiDescription'=>'Tokens sent to the model for this exchange.',
		);

		$propDefs['tokens_out'] = array(
			'name'=>'tokens_out', 'dataType'=>'int unsigned',
			'label'=>KText::_('Tokens Out'),
			'type'=>'number',
			'default'=>0,
			'positionForm'=>410,
			'apiTitle'=>'Output tokens',
			'apiDescription'=>'Tokens returned by the model for this exchange.',
		);

		$propDefs['duration_ms'] = array(
			'name'=>'duration_ms', 'dataType'=>'int unsigned',
			'label'=>KText::_('Duration (ms)'),
			'type'=>'number',
			'default'=>0,
			'positionForm'=>420,
			'apiTitle'=>'Duration',
			'apiDescription'=>'Time taken to answer, in milliseconds.',
		);

		$propDefs['error'] = array(
			'name'=>'error', 'dataType'=>'text', 'nullable'=>true,
			'label'=>KText::_('Error'),
			'type'=>'string',
			'rows'=>3,
			'positionForm'=>430,
			'apiTitle'=>'Error',
			'apiDescription'=>'Failure raised while answering, when one was.',
		);

		$propDefs['created_at'] = array(
			'name'=>'created_at', 'nullable'=>true,
			'label'=>KText::_('Time'),
			'type'=>'datetime',
			'positionList'=>50,
			'positionForm'=>440,
		);

		return $propDefs;

	}

}
