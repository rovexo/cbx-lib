<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One conversation backing one recommendation - the plausibility layer of the backlog.
 *
 * The CADV reference and the visitor's quote are captured at reconcile time, so a recommendation
 * stays justified after retention pruning deletes the conversation itself (conversation_id then
 * goes NULL and the journal link stops rendering; the quote and reference remain). A
 * recommendation without evidence cannot exist - the reconciler refuses to open one.
 *
 * MCP entity: `chat-recommendation-evidence` (read-only, like the journal).
 *
 * @see ConfigboxChatReconcilerHelper the writer
 */
class ConfigboxModelChatRecommendationEvidence extends KenedoModel {

	function getEntityName() {
		return 'chat-recommendation-evidence';
	}

	function getTableName() {
		return '#__configbox_chat_recommendation_evidence';
	}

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

		$propDefs['recommendation_id'] = array(
			'name'=>'recommendation_id', 'dataType'=>'int unsigned',
			'label'=>KText::_('Recommendation'),
			'type'=>'join',
			'required'=>1,
			'modelClass'=>'ConfigboxModelChatRecommendations',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'addForeignKey'=>false,
			'positionList'=>20,
			'positionForm'=>200,
			'apiTitle'=>'Recommendation',
			'apiDescription'=>'The recommendation this conversation backs.',
		);

		$propDefs['conversation_ref'] = array(
			'name'=>'conversation_ref', 'dataType'=>'varchar(32)',
			'label'=>KText::_('Conversation reference'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>30,
			'positionForm'=>210,
			'apiTitle'=>'Conversation reference',
			'apiDescription'=>'The CADV-… id - durable even after the conversation is retention-pruned.',
		);

		$propDefs['conversation_id'] = array(
			'name'=>'conversation_id', 'dataType'=>'int unsigned', 'nullable'=>true,
			'label'=>KText::_('Conversation'),
			'type'=>'join',
			'modelClass'=>'ConfigboxModelChatConversations',
			'propNameKey'=>'id',
			'propNameDisplay'=>'reference',
			'addForeignKey'=>false,
			'positionForm'=>220,
			'apiTitle'=>'Conversation',
			'apiDescription'=>'The journal row, while it still exists - NULL once retention pruning deleted it.',
		);

		$propDefs['quote'] = array(
			'name'=>'quote', 'dataType'=>'text', 'nullable'=>true,
			'label'=>KText::_('Visitor quote'),
			'type'=>'string',
			'rows'=>2,
			'positionList'=>40,
			'positionForm'=>230,
			'apiTitle'=>'Visitor quote',
			'apiDescription'=>'What the visitor actually said, captured when the evidence was attached.',
		);

		$propDefs['note'] = array(
			'name'=>'note', 'dataType'=>'text', 'nullable'=>true,
			'label'=>KText::_('Note'),
			'type'=>'string',
			'rows'=>2,
			'positionForm'=>240,
			'apiTitle'=>'Note',
			'apiDescription'=>'What this conversation showed, in the analysis\'s words.',
		);

		$propDefs['created_at'] = array(
			'name'=>'created_at', 'dataType'=>'datetime', 'nullable'=>true,
			'label'=>KText::_('Created'),
			'type'=>'datetime',
			'positionForm'=>250,
			'apiTitle'=>'Created at',
			'apiDescription'=>'When the evidence was attached.',
		);

		return $propDefs;

	}

}
