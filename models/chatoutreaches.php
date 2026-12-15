<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One email sent about recommendations: recipient, the exact approved text, and when. The
 * recommendations it covered are in the join table (their status flips to `sent` on dispatch).
 *
 * This is the audit trail outreach never had - "what did we tell the catalog contact, and when"
 * is a query, not a log grep. MCP entity: `chat-outreach` (read-only).
 *
 * @see ConfigboxChatOutreachHelper::sendToContact() the writer
 */
class ConfigboxModelChatOutreaches extends KenedoModel {

	function getEntityName() {
		return 'chat-outreach';
	}

	function getTableName() {
		return '#__configbox_chat_outreach';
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

		$propDefs['stakeholder'] = array(
			'name'=>'stakeholder', 'dataType'=>'varchar(32)',
			'label'=>KText::_('Stakeholder'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>20,
			'positionForm'=>200,
			'apiTitle'=>'Stakeholder',
			'apiDescription'=>'Which audience the email addressed.',
		);

		$propDefs['sent_to'] = array(
			'name'=>'sent_to', 'dataType'=>'varchar(255)',
			'label'=>KText::_('Sent to'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>30,
			'positionForm'=>210,
			'apiTitle'=>'Sent to',
			'apiDescription'=>'The recipient address, as configured at send time.',
		);

		$propDefs['sent_to_name'] = array(
			'name'=>'sent_to_name', 'dataType'=>'varchar(255)',
			'label'=>KText::_('Recipient name'),
			'type'=>'string',
			'default'=>'',
			'positionForm'=>220,
			'apiTitle'=>'Recipient name',
			'apiDescription'=>'The contact name, as configured at send time.',
		);

		$propDefs['subject'] = array(
			'name'=>'subject', 'dataType'=>'varchar(255)',
			'label'=>KText::_('Subject'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>40,
			'positionForm'=>230,
			'apiTitle'=>'Subject',
			'apiDescription'=>'The subject line as approved by the sender.',
		);

		$propDefs['body'] = array(
			'name'=>'body', 'dataType'=>'mediumtext', 'nullable'=>true,
			'label'=>KText::_('Body'),
			'type'=>'string',
			'rows'=>8,
			'positionForm'=>240,
			'apiTitle'=>'Body',
			'apiDescription'=>'The message exactly as it went out - edits included.',
		);

		$propDefs['sent_at'] = array(
			'name'=>'sent_at', 'dataType'=>'datetime', 'nullable'=>true,
			'label'=>KText::_('Sent'),
			'type'=>'datetime',
			'positionList'=>50,
			'positionForm'=>250,
			'apiTitle'=>'Sent at',
			'apiDescription'=>'When the email was dispatched.',
		);

		return $propDefs;

	}

}
