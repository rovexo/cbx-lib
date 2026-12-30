<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Models;

use ConfigboxChatReconcilerHelper;
use ConfigboxRecommendationWorkflow;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function array_diff_key;
use function array_filter;
use function array_intersect_key;
use function in_array;
use function property_exists;
use function trim;

/**
 * One durable recommendation from the journal analysis: a distinct problem or opportunity, owned
 * by one stakeholder, with a status lifecycle - the backlog the Recommendations screen shows and
 * the reconciler maintains.
 *
 * This replaced re-derived snapshot report items on purpose: a recommendation has IDENTITY, so it
 * can be marked done or dismissed, accumulate evidence across time, and regress when fresh
 * evidence contradicts a fix. An analysis agent reads these through the MCP server as the
 * `chat-recommendation` entity.
 *
 * @see ConfigboxChatReconcilerHelper the writer
 * @see docs/internal/specs/com_configbox_chat_recommendation_backlog_proposal.md
 */
#[LegacyName('ConfigboxModelChatRecommendations')]
class ChatRecommendationsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'chatrecommendations';

    public function getEntityName()
    {
        return 'chat-recommendation';
    }

    public function getTableName()
    {
        return '#__cbx_chat_recommendations';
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

        $propDefs['stakeholder'] = [
            'name' => 'stakeholder', 'dataType' => 'varchar(32)',
            'label' => KText::_('Stakeholder'),
            'type' => 'dropdown',
            'required' => 1,
            'choices' => [
                'catalog'       => KText::_('Catalog & marketing'),
                'product-owner' => KText::_('Product owner'),
                'developers'    => KText::_('Developers'),
                'vendor'        => KText::_('Software vendor'),
                'team'          => KText::_('The whole team'),
            ],
            'positionList' => 20,
            'positionForm' => 200,
            'apiTitle' => 'Stakeholder',
            'apiDescription' => 'Who can act on this recommendation - each value maps to a configured contact.',
        ];

        $propDefs['root_cause'] = [
            'name' => 'root_cause', 'dataType' => 'varchar(64)', 'nullable' => true,
            'label' => KText::_('Root cause'),
            'type' => 'string',
            'positionForm' => 210,
            'tooltip' => KText::_('Recommendations sharing this slug stem from the same underlying cause - fixing one closes the others.'),
            'apiTitle' => 'Root cause',
            'apiDescription' => 'Slug shared by recommendations that stem from the same underlying cause.',
        ];

        $propDefs['title'] = [
            'name' => 'title', 'dataType' => 'varchar(255)',
            'label' => KText::_('Title'),
            'type' => 'string',
            'required' => 1,
            'positionList' => 30,
            'positionForm' => 220,
            'apiTitle' => 'Title',
            'apiDescription' => 'One actionable line naming the problem or opportunity.',
        ];

        $propDefs['body'] = [
            'name' => 'body', 'dataType' => 'mediumtext', 'nullable' => true,
            'label' => KText::_('Body'),
            'type' => 'string',
            'rows' => 5,
            'positionForm' => 230,
            'apiTitle' => 'Body',
            'apiDescription' => 'What is wrong or missing, why it matters, and what acting on it looks like.',
        ];

        $propDefs['customer_question'] = [
            'name' => 'customer_question', 'dataType' => 'varchar(500)', 'nullable' => true,
            'label' => KText::_('Customer question'),
            'type' => 'string',
            'positionForm' => 240,
            'apiTitle' => 'Customer question',
            'apiDescription' => 'A representative visitor ask, near-verbatim.',
        ];

        $propDefs['dev_brief'] = [
            'name' => 'dev_brief', 'dataType' => 'mediumtext', 'nullable' => true,
            'label' => KText::_('Developer brief'),
            'type' => 'string',
            'rows' => 5,
            'positionForm' => 250,
            'apiTitle' => 'Developer brief',
            'apiDescription' => 'Self-contained brief for a developer or AI coding agent, where the recommendation is a defect.',
        ];

        $propDefs['tag'] = [
            'name' => 'tag', 'dataType' => 'varchar(32)', 'nullable' => true,
            'label' => KText::_('Area'),
            'type' => 'string',
            'positionForm' => 260,
            'apiTitle' => 'Area',
            'apiDescription' => 'Subsystem the fix lands in: prompt, tools, api, ui or catalog.',
        ];

        $propDefs['severity'] = [
            'name' => 'severity', 'dataType' => 'varchar(20)', 'nullable' => true,
            'label' => KText::_('Severity'),
            'type' => 'string',
            'positionForm' => 270,
            'apiTitle' => 'Severity',
            'apiDescription' => 'low, medium or high - set for defects.',
        ];

        $propDefs['fix_complexity'] = [
            'name' => 'fix_complexity', 'dataType' => 'varchar(32)', 'nullable' => true,
            'label' => KText::_('Fix complexity'),
            'type' => 'string',
            'positionForm' => 280,
            'apiTitle' => 'Fix complexity',
            'apiDescription' => 'What fixing takes: config, catalog-content, prompt, tool, api or major.',
        ];

        $propDefs['effect'] = [
            'name' => 'effect', 'dataType' => 'tinyint unsigned',
            'label' => KText::_('Effect'),
            'type' => 'number',
            'default' => 0,
            'positionForm' => 290,
            'apiTitle' => 'Effect',
            'apiDescription' => 'How much fixing this helps visitors, 1-5.',
        ];

        $propDefs['effort'] = [
            'name' => 'effort', 'dataType' => 'tinyint unsigned',
            'label' => KText::_('Effort'),
            'type' => 'number',
            'default' => 0,
            'positionForm' => 300,
            'apiTitle' => 'Effort',
            'apiDescription' => 'How much work it looks like, 1-5.',
        ];

        $propDefs['ratio'] = [
            'name' => 'ratio', 'dataType' => 'decimal(5,2)',
            'label' => KText::_('Payoff'),
            'type' => 'number',
            'default' => 0,
            'positionList' => 40,
            'positionForm' => 310,
            'apiTitle' => 'Payoff',
            'apiDescription' => 'Effect divided by effort - the ranking key. Higher = do first.',
        ];

        $propDefs['blocks_purchase'] = [
            'name' => 'blocks_purchase', 'dataType' => 'varchar(1)',
            'label' => KText::_('Blocks purchases'),
            'type' => 'boolean',
            'default' => '0',
            'positionForm' => 320,
            'apiTitle' => 'Blocks purchases',
            'apiDescription' => 'Whether the evidence shows a visitor failing to buy because of this.',
        ];

        $propDefs['status'] = [
            'name' => 'status', 'dataType' => 'varchar(20)',
            'label' => KText::_('Status'),
            'type' => 'dropdown',
            'default' => 'open',
            'choices' => ConfigboxRecommendationWorkflow::getStatusLabels(),
            'positionList' => 50,
            'positionForm' => 330,
            'apiTitle' => 'Status',
            'apiDescription' => 'The workflow (3.8.290): open, in_progress, ready_for_review, completed, dismissed. Writing it runs the workflow like the back office does: who may set which status is checked against the token\'s user (assignee, supervisor, audience recipients), dismissing needs a `status_note`, the history gets a row, the people concerned are e-mailed and the webhook recommendation.status_changed fires. Before 3.8.290: done (now completed), sent and regressed (now open).',
        ];

        $propDefs['status_note'] = [
            'name' => 'status_note', 'dataType' => 'text', 'nullable' => true,
            'label' => KText::_('Status note'),
            'type' => 'string',
            'rows' => 2,
            'positionForm' => 340,
            'apiTitle' => 'Status note',
            'apiDescription' => 'Why the status changed - the resolution or dismissal reason.',
        ];

        $propDefs['status_changed_at'] = [
            'name' => 'status_changed_at', 'dataType' => 'datetime', 'nullable' => true,
            'label' => KText::_('Status changed'),
            'type' => 'datetime',
            'positionForm' => 350,
            'apiTitle' => 'Status changed at',
            'apiDescription' => 'When the status last changed.',
        ];

        $propDefs['status_source'] = [
            'name' => 'status_source', 'dataType' => 'varchar(20)', 'nullable' => true,
            'label' => KText::_('Status source'),
            'type' => 'string',
            'positionForm' => 360,
            'apiTitle' => 'Status source',
            'apiDescription' => 'Who changed the status last: admin, agent or reconciler.',
        ];

        $propDefs['assigned_to_id'] = [
            'name' => 'assigned_to_id', 'dataType' => 'int unsigned', 'nullable' => true,
            'label' => KText::_('Assigned to'),
            'type' => 'number',
            'positionForm' => 362,
            'apiTitle' => 'Assigned to (user id)',
            'apiDescription' => 'Platform user id of the account working on it - NULL while unassigned. Writing it hands the recommendation over like the back office does: the assignee is e-mailed and sees it in their dashboard, and the history gets a row. The assignee may set it in progress, ready for review and add notes.',
        ];

        $propDefs['assigned_to_name'] = [
            'name' => 'assigned_to_name', 'dataType' => 'varchar(255)',
            'label' => KText::_('Assignee name'),
            'type' => 'string',
            'default' => '',
            'positionForm' => 364,
            'apiTitle' => 'Assignee name',
            'apiDescription' => 'Display name of the assignee, denormalized so it survives account deletion.',
        ];

        $propDefs['occurrences'] = [
            'name' => 'occurrences', 'dataType' => 'int unsigned',
            'label' => KText::_('Occurrences'),
            'type' => 'number',
            'default' => 1,
            'positionList' => 60,
            'positionForm' => 370,
            'apiTitle' => 'Occurrences',
            'apiDescription' => 'How many conversations evidence this recommendation.',
        ];

        $propDefs['first_seen_at'] = [
            'name' => 'first_seen_at', 'dataType' => 'datetime', 'nullable' => true,
            'label' => KText::_('First seen'),
            'type' => 'datetime',
            'positionForm' => 380,
            'apiTitle' => 'First seen at',
            'apiDescription' => 'When evidence first raised this recommendation.',
        ];

        $propDefs['last_evidenced_at'] = [
            'name' => 'last_evidenced_at', 'dataType' => 'datetime', 'nullable' => true,
            'label' => KText::_('Last evidenced'),
            'type' => 'datetime',
            'positionList' => 70,
            'positionForm' => 390,
            'apiTitle' => 'Last evidenced at',
            'apiDescription' => 'When evidence last arrived - fresh evidence on a completed recommendation reopens it (see reopened_at).',
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at', 'dataType' => 'datetime', 'nullable' => true,
            'label' => KText::_('Created'),
            'type' => 'datetime',
            'positionForm' => 400,
            'apiTitle' => 'Created at',
            'apiDescription' => 'When the recommendation was opened.',
        ];

        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'dataType' => 'datetime', 'nullable' => true,
            'label' => KText::_('Updated'),
            'type' => 'datetime',
            'positionForm' => 410,
            'apiTitle' => 'Updated at',
            'apiDescription' => 'When the row last changed.',
        ];

        // The workflow (3.8.290) - ConfigboxRecommendationWorkflow.

        $propDefs['deadline'] = [
            'name' => 'deadline', 'dataType' => 'date', 'nullable' => true,
            'label' => KText::_('RECOMMENDATION_FIELD_DEADLINE', 'Deadline'),
            'type' => 'string',
            'positionList' => 55,
            'positionForm' => 366,
            'apiTitle' => 'Deadline',
            'apiDescription' => 'The day it should be done by (YYYY-MM-DD, the store\'s calendar), NULL for none. Past it while still open, in progress or ready for review, it is overdue: the assignee and the supervisor get a daily reminder.',
        ];

        $propDefs['created_by_id'] = [
            'name' => 'created_by_id', 'dataType' => 'int unsigned', 'nullable' => true,
            'label' => KText::_('RECOMMENDATION_FIELD_CREATED_BY', 'Created by'),
            'type' => 'number',
            'positionForm' => 367,
            'apiTitle' => 'Created by (user id)',
            'apiDescription' => 'The platform user id of the person who wrote it by hand; NULL for one the conversation analysis wrote. Either kind behaves the same in the workflow.',
        ];

        $propDefs['created_by_name'] = [
            'name' => 'created_by_name', 'dataType' => 'varchar(255)',
            'label' => KText::_('RECOMMENDATION_FIELD_CREATED_BY_NAME', 'Created by (name)'),
            'type' => 'string',
            'default' => '',
            'positionForm' => 368,
            'apiTitle' => 'Created by (name)',
            'apiDescription' => 'The display name of who wrote it by hand, kept when the account is deleted. Empty for the analysis.',
        ];

        $propDefs['evidence_notes'] = [
            'name' => 'evidence_notes', 'dataType' => 'text', 'nullable' => true,
            'label' => KText::_('RECOMMENDATION_FIELD_EVIDENCE_NOTES', 'What it is based on'),
            'type' => 'string',
            'options' => 'USE_TEXTAREA',
            'positionForm' => 369,
            'apiTitle' => 'Evidence notes',
            'apiDescription' => 'For one written by hand: what it is based on, in the author\'s words (a phone call, a support ticket). The analysis\' evidence - the visitors\' quotes - is the chat-recommendation-evidence entity.',
        ];

        $propDefs['reopened_at'] = [
            'name' => 'reopened_at', 'dataType' => 'datetime', 'nullable' => true,
            'label' => KText::_('RECOMMENDATION_FIELD_REOPENED', 'Came back'),
            'type' => 'datetime',
            'positionForm' => 392,
            'apiTitle' => 'Reopened at',
            'apiDescription' => 'When visitors hit it again after it was completed, which put it back to open. NULL when that never happened.',
        ];

        $propDefs['last_reminded_at'] = [
            'name' => 'last_reminded_at', 'dataType' => 'datetime', 'nullable' => true,
            'label' => KText::_('RECOMMENDATION_FIELD_REMINDED', 'Last reminder'),
            'type' => 'datetime',
            'positionForm' => 394,
            'apiTitle' => 'Last reminded at',
            'apiDescription' => 'When the assignee was last reminded of the passed deadline (at most once a day). Read-only in practice; written by the reminders.',
        ];

        $propDefs['vendor_review'] = [
            'name' => 'vendor_review', 'dataType' => 'varchar(16)', 'nullable' => true,
            'label' => KText::_('RECOMMENDATION_FIELD_VENDOR_REVIEW', 'Software vendor'),
            'type' => 'dropdown',
            'choices' => [
                ''          => KText::_('RECOMMENDATION_VENDOR_REVIEW_NONE', 'Sent automatically, or not for the vendor'),
                'pending'   => KText::_('RECOMMENDATION_VENDOR_REVIEW_PENDING', 'Waits for review'),
                'sent'      => KText::_('RECOMMENDATION_VENDOR_REVIEW_SENT', 'Sent after review'),
                'dismissed' => KText::_('RECOMMENDATION_VENDOR_REVIEW_DISMISSED', 'Kept from the vendor'),
            ],
            'positionForm' => 396,
            'apiTitle' => 'Vendor review',
            'apiDescription' => 'For the software vendor\'s recommendations while the automatic relay (`ai_vendor_relay`) is off: pending (waits for the supervisor or the vendor reviewer to read, edit and send it), sent (sent by hand after review), dismissed (kept from the vendor). NULL: not reviewed - sent by the automatic relay, or not addressed to the vendor. Sending is the back office\'s task, not an API write.',
        ];

        $propDefs['vendor_reviewed_by_name'] = [
            'name' => 'vendor_reviewed_by_name', 'dataType' => 'varchar(255)',
            'label' => KText::_('RECOMMENDATION_FIELD_VENDOR_REVIEWED_BY', 'Reviewed for the vendor by'),
            'type' => 'string',
            'default' => '',
            'positionForm' => 397,
            'apiTitle' => 'Vendor reviewed by',
            'apiDescription' => 'Who sent it to the software vendor or kept it from them, by name.',
        ];

        $propDefs['vendor_reviewed_at'] = [
            'name' => 'vendor_reviewed_at', 'dataType' => 'datetime', 'nullable' => true,
            'label' => KText::_('RECOMMENDATION_FIELD_VENDOR_REVIEWED_AT', 'Reviewed for the vendor at'),
            'type' => 'datetime',
            'positionForm' => 398,
            'apiTitle' => 'Vendor reviewed at',
            'apiDescription' => 'When it was sent to the software vendor or kept from them (UTC).',
        ];

        return $propDefs;

    }

    /**
     * The fields a store has added (model_property_customization/chatrecommendations.php): the Recommendations
     * screen shows them among a recommendation's details and has them in Add a recommendation.
     *
     * @return KenedoProperty[] Keys are the fields' names
     */
    public function getStoreProperties()
    {

        $names = array_diff_key($this->getCustomPropertyDefinitions(), $this->getPropertyDefinitions());

        return array_filter($names ? array_intersect_key($this->getProperties(), $names) : [], function ($property) {
            return $property->getStorageKind() !== 'layout';
        });
    }

    /**
     * A write through the entity API runs the workflow on top: the change is checked against who may
     * make it, then stored, then told (history, e-mails, webhook) - as the back office does.
     *
     * @param stdClass $data
     * @return bool
     * @throws KenedoValidationException
     */
    public function store($data)
    {

        // Nobody signed in: a token wrote (the entity API over HTTP or MCP - the back office and the
        // storefront never store this model without a person). Its scope was checked on the way in.
        ConfigboxRecommendationWorkflow::setViaApiToken(ConfigboxRecommendationWorkflow::getCurrentUserId() === 0 && !Cbx::get(Runtime::class)->isTrusted());

        try {
            return $this->storeChecked($data);
        } finally {
            ConfigboxRecommendationWorkflow::setViaApiToken(false);
        }
    }

    /**
     * @param stdClass $data
     * @return bool
     * @throws KenedoValidationException
     */
    protected function storeChecked($data)
    {

        $id = isset($data->id) ? (int) $data->id : 0;
        $before = $id ? ConfigboxRecommendationWorkflow::getRecommendation($id) : null;

        if ($before) {

            if (!ConfigboxRecommendationWorkflow::maySee($before)) {
                throw new KenedoValidationException(KText::_('RECOMMENDATION_NOT_YOURS', 'This recommendation is not yours to see.'));
            }

            if (isset($data->status) && (string) $data->status !== (string) $before->status) {
                if (!in_array((string) $data->status, ConfigboxRecommendationWorkflow::getAllowedStatuses($before), true)) {
                    throw new KenedoValidationException(KText::_('RECOMMENDATION_STATUS_NOT_YOURS', 'You cannot set this status on this recommendation.'));
                }
                if ((string) $data->status === ConfigboxRecommendationWorkflow::STATUS_DISMISSED && trim((string) (isset($data->status_note) ? $data->status_note : '')) === '') {
                    throw new KenedoValidationException(KText::_('RECOMMENDATION_DISMISS_NEEDS_REASON', 'Say why it is dismissed.'));
                }
                $data->status_changed_at = KenedoTimeHelper::nowUtc();
                $data->status_source = 'api';
            }

            $assigneeChanges = property_exists($data, 'assigned_to_id') && (int) $data->assigned_to_id !== (int) $before->assigned_to_id;
            $deadlineChanges = property_exists($data, 'deadline') && (string) $data->deadline !== (string) $before->deadline;

            if (($assigneeChanges || $deadlineChanges) && !ConfigboxRecommendationWorkflow::mayManage($before)) {
                // Taking it yourself is allowed to whoever may work on it.
                $selfTake = $assigneeChanges && !$deadlineChanges && (int) $data->assigned_to_id === ConfigboxRecommendationWorkflow::getCurrentUserId() && ConfigboxRecommendationWorkflow::mayWork($before);
                if (!$selfTake) {
                    throw new KenedoValidationException(KText::_('RECOMMENDATION_ASSIGN_NOT_YOURS', 'You cannot hand out this recommendation.'));
                }
            }
        } elseif (!ConfigboxRecommendationWorkflow::mayCreate()) {
            throw new KenedoValidationException(KText::_('RECOMMENDATION_CREATE_NOT_YOURS', 'You cannot add recommendations.'));
        }

        $result = parent::store($data);

        $storedId = isset($data->id) ? (int) $data->id : 0;

        if ($storedId) {
            ConfigboxRecommendationWorkflow::afterApiStore($before, $storedId);
        }

        return $result;

    }

}
