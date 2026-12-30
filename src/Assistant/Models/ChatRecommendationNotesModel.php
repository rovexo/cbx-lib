<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Models;

use ConfigboxChatOutreachHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * One team note on one recommendation - the discussion thread of the backlog.
 *
 * Where the humans working the backlog talk to each other about an item ("waiting on the
 * factory", "duplicate of the spec-sheet work"), on the record and next to the evidence, instead
 * of in a chat channel where the context dies. Written from the Recommendations screen; the
 * author's name is denormalized so the thread stays readable after an account is deleted.
 *
 * Distinct from `status_note` on the recommendation itself, which is the reason attached to one
 * status CHANGE. An analysis agent reading the backlog through MCP should read these before
 * re-raising or expanding an item - a note often says why it sits.
 *
 * MCP entity: `chat-recommendation-note`.
 *
 * @see ConfigboxChatOutreachHelper::addNote() the writer
 */
#[LegacyName('ConfigboxModelChatRecommendationNotes')]
class ChatRecommendationNotesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'chatrecommendationnotes';

    public function getEntityName()
    {
        return 'chat-recommendation-note';
    }

    public function getTableName()
    {
        return '#__cbx_chat_recommendation_notes';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'positionList' => 10,
            'positionForm' => 100,
        ];

        $propDefs['recommendation_id'] = [
            'name' => 'recommendation_id', 'dataType' => 'int unsigned',
            'label' => KText::_('Recommendation'),
            'type' => 'join',
            'required' => 1,
            'modelClass' => 'ConfigboxModelChatRecommendations',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'addForeignKey' => false,
            'positionList' => 20,
            'positionForm' => 200,
            'apiTitle' => 'Recommendation',
            'apiDescription' => 'The recommendation this note discusses.',
        ];

        $propDefs['user_id'] = [
            'name' => 'user_id', 'dataType' => 'int unsigned',
            'label' => KText::_('User'),
            'type' => 'number',
            'default' => 0,
            'positionForm' => 210,
            'apiTitle' => 'Author user id',
            'apiDescription' => 'Platform user id of the author; 0 when the platform had none to give.',
        ];

        $propDefs['user_name'] = [
            'name' => 'user_name', 'dataType' => 'varchar(255)',
            'label' => KText::_('Author'),
            'type' => 'string',
            'default' => '',
            'positionList' => 30,
            'positionForm' => 220,
            'apiTitle' => 'Author name',
            'apiDescription' => 'Display name of the author, denormalized so the thread survives account deletion.',
        ];

        $propDefs['note'] = [
            'name' => 'note', 'dataType' => 'text', 'nullable' => true,
            'label' => KText::_('Note'),
            'type' => 'string',
            'rows' => 3,
            'positionList' => 40,
            'positionForm' => 230,
            'apiTitle' => 'Note',
            'apiDescription' => 'The note text, as the team member wrote it.',
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at', 'dataType' => 'datetime', 'nullable' => true,
            'label' => KText::_('Created'),
            'type' => 'datetime',
            'positionList' => 50,
            'positionForm' => 240,
            'apiTitle' => 'Created at',
            'apiDescription' => 'When the note was written.',
        ];

        return $propDefs;

    }

}
