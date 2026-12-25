<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One event inside a chat advisor turn: a reasoning line, a tool call, a selection or cart action,
 * a capability wish, an unfulfilled visitor request, a dropped confirmation flag, or an error.
 *
 * This is the journal's queryable layer - the reason the diagnostic data lives in the database
 * rather than only in a log file. "Every refused selection", "which tool errors most", "all
 * unfulfilled requests by category" are SQL here, and the analysis agent reads them through the
 * MCP server as the `chat-event` entity.
 *
 * @see ConfigboxChatAdvisorHelper::persistEvents() the writer
 * @see ConfigboxModelChatConversations for the journal's architecture notes
 *
 * @method ConfigboxRecordChatEvent|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordChatEvent[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteChatEvent getDataFromRequest()
 */
class ConfigboxModelChatEvents extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'chat-event';
	}

	/**
	 * @return string Table used for storage
	 */
	function getTableName() {
		return '#__configbox_chat_events';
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

		$propDefs['turn_id'] = array(
			'name'=>'turn_id', 'dataType'=>'int unsigned',
			'label'=>KText::_('Turn'),
			'type'=>'join',
			'required'=>1,
			'modelClass'=>'ConfigboxModelChatTurns',
			'propNameKey'=>'id',
			'propNameDisplay'=>'visitor_message',
			'positionList'=>20,
			'positionForm'=>200,
			'apiTitle'=>'Turn',
			'apiDescription'=>'The exchange this event was raised during.',
		);

		$propDefs['conversation_id'] = array(
			'name'=>'conversation_id', 'dataType'=>'int unsigned',
			'label'=>KText::_('Conversation'),
			'type'=>'join',
			'required'=>1,
			'modelClass'=>'ConfigboxModelChatConversations',
			'propNameKey'=>'id',
			'propNameDisplay'=>'reference',
			'addForeignKey'=>false,
			'positionList'=>30,
			'positionForm'=>210,
			'apiTitle'=>'Conversation',
			'apiDescription'=>'The conversation this event belongs to.',
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering', 'dataType'=>'int unsigned',
			'label'=>KText::_('Ordering'),
			'type'=>'number',
			'default'=>0,
			'positionForm'=>220,
		);

		$propDefs['round'] = array(
			'name'=>'round', 'dataType'=>'int unsigned',
			'label'=>KText::_('Round'),
			'type'=>'number',
			'default'=>0,
			'positionForm'=>230,
			'tooltip'=>KText::_('Which tool-use round of the turn produced this event (0 for events outside the loop).'),
			'apiTitle'=>'Round',
			'apiDescription'=>'Which model round within the turn raised this event.',
		);

		$propDefs['event_type'] = array(
			'name'=>'event_type', 'dataType'=>'varchar(32)',
			'label'=>KText::_('Event Type'),
			'type'=>'dropdown',
			'required'=>1,
			// The choices are the advisor's events the admin filter offers. The agent journal and the
			// back-office assistant write more (agent_call, agent_failure, navigate, snapshot, ...) into
			// the same column, so the read schema lists these as known values, not as an enum.
			'openChoices'=>true,
			'choices'=>array(
				'reasoning'            => KText::_('Reasoning'),
				'tool_call'            => KText::_('Tool call'),
				'set_selection'        => KText::_('Selection'),
				'show_page'            => KText::_('Show page'),
				'scroll_to_question'   => KText::_('Scroll to question'),
				'cart'                 => KText::_('Add to cart'),
				'wish'                 => KText::_('Capability wish'),
				'unfulfilled'          => KText::_('Unfulfilled request'),
				'dropped_confirmation' => KText::_('Dropped confirmation'),
				'error'                => KText::_('Error'),
			),
			'positionList'=>40,
			'positionForm'=>300,
			'apiTitle'=>'Event type',
			'apiDescription'=>'What happened - a tool call, a refusal, a selection, an error.',
		);

		$propDefs['tool_name'] = array(
			'name'=>'tool_name', 'dataType'=>'varchar(64)', 'nullable'=>true,
			'label'=>KText::_('Tool'),
			'type'=>'string',
			'positionList'=>50,
			'positionForm'=>310,
			'apiTitle'=>'Tool',
			'apiDescription'=>'Which advisor tool ran, for tool-call events.',
		);

		$propDefs['question_id'] = array(
			'name'=>'question_id', 'dataType'=>'int unsigned', 'nullable'=>true,
			'label'=>KText::_('Question'),
			'type'=>'join',
			'modelClass'=>'ConfigboxModelQuestions',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'addForeignKey'=>false,
			'positionForm'=>320,
			'apiTitle'=>'Question',
			'apiDescription'=>'The question involved, where the event concerns one.',
		);

		$propDefs['selection'] = array(
			'name'=>'selection', 'dataType'=>'varchar(255)', 'nullable'=>true,
			'label'=>KText::_('Selection'),
			'type'=>'string',
			'positionForm'=>330,
			'apiTitle'=>'Selection',
			'apiDescription'=>'The value the advisor tried to set.',
		);

		$propDefs['previous_selection'] = array(
			'name'=>'previous_selection', 'dataType'=>'varchar(255)', 'nullable'=>true,
			'label'=>KText::_('Previous Selection'),
			'type'=>'string',
			'positionForm'=>340,
			'apiTitle'=>'Previous selection',
			'apiDescription'=>'The value that was set before.',
		);

		$propDefs['previous_output_value'] = array(
			'name'=>'previous_output_value', 'dataType'=>'varchar(255)', 'nullable'=>true,
			'label'=>KText::_('Previous Value'),
			'type'=>'string',
			'positionForm'=>345,
			'tooltip'=>KText::_('What the previous selection READ as - the label, where "Previous Selection" holds the machine value behind it.'),
			'apiTitle'=>'Previous value',
			'apiDescription'=>'The readable form of the value that was set before.',
		);

		$propDefs['accepted'] = array(
			'name'=>'accepted', 'dataType'=>'varchar(1)', 'nullable'=>true,
			'label'=>KText::_('Accepted'),
			'type'=>'boolean',
			'positionList'=>60,
			'positionForm'=>350,
			'apiTitle'=>'Accepted',
			'apiDescription'=>'Whether the engine accepted the change.',
		);

		$propDefs['outcome'] = array(
			'name'=>'outcome', 'dataType'=>'varchar(255)', 'nullable'=>true,
			'label'=>KText::_('Outcome'),
			'type'=>'string',
			'positionList'=>70,
			'positionForm'=>360,
			'apiTitle'=>'Outcome',
			'apiDescription'=>'How the event resolved.',
		);

		$propDefs['category'] = array(
			'name'=>'category', 'dataType'=>'varchar(64)', 'nullable'=>true,
			'label'=>KText::_('Category'),
			'type'=>'string',
			'positionForm'=>370,
			'tooltip'=>KText::_('For unfulfilled requests: the kind of gap (product-knowledge, configurator-action, navigation, ...).'),
			'apiTitle'=>'Category',
			'apiDescription'=>'Grouping used when the journal is analysed.',
		);

		$propDefs['detail'] = array(
			'name'=>'detail', 'dataType'=>'mediumtext', 'nullable'=>true,
			'label'=>KText::_('Detail'),
			'type'=>'string',
			'rows'=>4,
			'positionForm'=>380,
			'apiTitle'=>'Detail',
			'apiDescription'=>'Free-text detail, for diagnosis.',
		);

		$propDefs['payload'] = array(
			'name'=>'payload', 'dataType'=>'mediumtext', 'nullable'=>true,
			'label'=>KText::_('Payload'),
			'type'=>'string',
			'rows'=>3,
			'positionForm'=>390,
			'tooltip'=>KText::_('The tool call\'s input, as JSON.'),
			'apiTitle'=>'Payload',
			'apiDescription'=>'Raw event data, as JSON.',
		);

		return $propDefs;

	}

}
