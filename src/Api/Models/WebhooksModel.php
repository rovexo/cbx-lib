<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Models;

use ConfigboxApiTokenHelper;
use ConfigboxRecordWebhook;
use ConfigboxSecretStore;
use ConfigboxWebhookEvents;
use ConfigboxWebhookHelper;
use ConfigboxWriteWebhook;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

use function array_diff;
use function implode;
use function intval;
use function is_object;
use function preg_match;
use function trim;

/**
 * A webhook subscription: a URL, a secret, the events it wants, and the bookkeeping of its
 * deliveries. Written by the admin form and the entity API (entity `webhook`, the store area);
 * the secret is accepted on writes and never returned by any API read.
 *
 * @see ConfigboxWebhookHelper
 * @see ConfigboxWebhookEvents
 *
 * @method ConfigboxRecordWebhook|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordWebhook[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteWebhook getDataFromRequest()
 */
#[LegacyName('ConfigboxModelWebhooks')]
class WebhooksModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'webhooks';

    public function getEntityName()
    {
        return 'webhook';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_CONNECTIONS;
    }

    public function getTableName()
    {
        return '#__cbx_webhooks';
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
            'label' => KText::_('ID'),
            'type' => 'id',
            'default' => 0,
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 100,
        ];

        $propDefs['title'] = [
            'name' => 'title', 'dataType' => 'varchar(255)',
            'label' => KText::_('Title'),
            'tooltip' => KText::_('What this webhook feeds - the system on the other end, in your words.'),
            'type' => 'string',
            'required' => 1,
            'maxLength' => 255,
            'positionList' => 20,
            'canSortBy' => true,
            'addSearchBox' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminwebhooks',
            'positionForm' => 200,
            'apiTitle' => 'Title',
            'apiDescription' => 'A name for the receiving system, for people.',
        ];

        $propDefs['url'] = [
            'name' => 'url', 'dataType' => 'varchar(2000)',
            'label' => KText::_('URL'),
            'tooltip' => KText::_('Where the events are POSTed as JSON. https, unless the receiver is on this network and you have switched the certificate check off.'),
            'type' => 'string',
            'required' => 1,
            'maxLength' => 2000,
            'positionList' => 30,
            'addSearchBox' => true,
            'positionForm' => 300,
            'apiTitle' => 'URL',
            'apiDescription' => 'The endpoint every delivery is POSTed to.',
        ];

        $propDefs['secret'] = [
            'name' => 'secret', 'dataType' => 'varchar(500)',
            'label' => KText::_('Signing secret'),
            'tooltip' => KText::_('The receiver checks every delivery with it: X-CBX-Signature is HMAC-SHA256 with this secret over the timestamp, a dot and the body. A new webhook gets one generated - paste it into the receiver. Empty on save keeps the stored one.'),
            'type' => 'secret',
            'encrypted' => true,
            'showOnNew' => true,
            'removable' => false,
            'required' => 0,
            'maxLength' => 500,
            'positionForm' => 400,
            'apiSensitive' => true,
            'apiTitle' => 'Signing secret',
            'apiDescription' => 'The HMAC-SHA256 secret the receiver verifies deliveries with. Accepted on writes, never returned; empty on an update keeps the stored one; empty on a create gets one generated.',
        ];

        $propDefs['events'] = [
            'name' => 'events', 'dataType' => 'varchar(1000)',
            'label' => KText::_('Events'),
            'tooltip' => KText::_('What this webhook is told about. The test event goes to every webhook, from the button below.'),
            'type' => 'webhookevents',
            'required' => 1,
            'positionList' => 40,
            'addDropdownFilter' => true,
            'positionForm' => 500,
            'apiTitle' => 'Events',
            // Built from the one event table, so it cannot fall behind it again (it once listed 8 of 23).
            'apiDescription' => 'Comma-separated event keys this webhook receives, from: '.implode(', ', array_diff(ConfigboxWebhookEvents::getKeys(), [ConfigboxWebhookEvents::TEST])).'. Each delivery carries the resource the event is about exactly as its REST GET returns it.',
        ];

        $propDefs['include_materials'] = [
            'name' => 'include_materials',
            'label' => KText::_('Include the order\'s materials'),
            'tooltip' => KText::_('On every order event, the frozen materials list of the order rides along under materials - the same document the ERP hand-over sends. Only for orders that carry one.'),
            'type' => 'boolean',
            'default' => 0,
            'required' => 0,
            'positionForm' => 600,
            'apiTitle' => 'Include materials',
            'apiDescription' => 'Whether order events carry the order-materials document.',
        ];

        $propDefs['delivery_mode'] = [
            'name' => 'delivery_mode', 'dataType' => 'varchar(20)',
            'label' => KText::_('WEBHOOK_DELIVERY_LABEL', 'Delivery'),
            'tooltip' => KText::_('At once: the event is sent while it happens, within a few seconds - a slow receiver delays a checkout by that much. Queued: deliveries wait for the next delivery pass - the maintenance job, or configbox:webhooks:deliver on a cron.'),
            'type' => 'dropdown',
            'choices' => [ConfigboxWebhookHelper::MODE_IMMEDIATE => KText::_('At once'), ConfigboxWebhookHelper::MODE_QUEUED => KText::_('Queued')],
            'default' => ConfigboxWebhookHelper::MODE_IMMEDIATE,
            'required' => 1,
            'positionForm' => 700,
            'apiTitle' => 'Delivery mode',
            'apiDescription' => '`immediate` (sent as the event happens) or `queued` (sent by the next delivery pass).',
        ];

        // Not `format`: on Joomla the system plugin sets the request's `format` to `raw` for every
        // admin form post (output_mode=view_only), so a property of that name never saves from the form.
        $propDefs['payload_format'] = [
            'name' => 'payload_format', 'dataType' => 'varchar(16)',
            'label' => KText::_('WEBHOOK_FORMAT_LABEL', 'Format'),
            'tooltip' => KText::_('WEBHOOK_FORMAT_TOOLTIP', 'ConfigBox: the store\'s own events, signed with X-CBX-Signature. ACP and UCP: the order events an AI agent platform expects for orders placed through that protocol (ACP order_create / order_update signed with Merchant-Signature; UCP the full order signed with the store\'s UCP key) - other events and orders are not sent.'),
            'type' => 'dropdown',
            'choices' => [
                'cbx' => KText::_('WEBHOOK_FORMAT_CBX', 'ConfigBox'),
                'acp' => KText::_('WEBHOOK_FORMAT_ACP', 'Agentic Commerce Protocol (ACP)'),
                'ucp' => KText::_('WEBHOOK_FORMAT_UCP', 'Universal Commerce Protocol (UCP)'),
            ],
            'default' => 'cbx',
            'positionForm' => 750,
            'apiTitle' => 'Format',
            'apiDescription' => '`cbx` (the store\'s own envelope, X-CBX-Signature), `acp` (ACP order webhooks: order_create / order_update with Merchant-Signature) or `ucp` (UCP order webhooks, RFC 9421 signed with the store\'s UCP key). The protocol formats send only order events of orders placed through that protocol.',
        ];

        $propDefs['headers'] = [
            'readNullable' => true,
            'name' => 'headers', 'dataType' => 'text',
            'label' => KText::_('Extra headers'),
            'tooltip' => KText::_('One per line, Name: value - an API key the receiver wants, for instance. The signature headers are always sent.'),
            'type' => 'secret',
            'encrypted' => true,
            'options' => 'USE_TEXTAREA',
            'rows' => 3,
            'required' => 0,
            'positionForm' => 800,
            'apiSensitive' => true,
            'apiTitle' => 'Extra headers',
            'apiDescription' => 'Headers added to every delivery, one `Name: value` per line. Accepted on writes, never returned.',
        ];

        $propDefs['verify_ssl'] = [
            'name' => 'verify_ssl',
            'label' => KText::_('Verify the receiver\'s certificate'),
            'tooltip' => KText::_('Off only for a receiver on your own network with a self-signed certificate.'),
            'type' => 'boolean',
            'default' => 1,
            'required' => 0,
            'positionForm' => 900,
            'apiTitle' => 'Verify SSL',
            'apiDescription' => 'Whether the receiver\'s TLS certificate is checked.',
        ];

        $propDefs['is_active'] = [
            'name' => 'is_active',
            'label' => KText::_('Active'),
            'tooltip' => KText::_('An inactive webhook gets nothing. A webhook that fails ten deliveries in a row is switched off by itself - switch it back on once the receiver is fixed, and retry the deliveries that failed below.'),
            'type' => 'boolean',
            'default' => 1,
            'required' => 0,
            'positionList' => 50,
            'listCellWidth' => '60px',
            'positionForm' => 1000,
            'apiTitle' => 'Active',
            'apiDescription' => 'Whether events are delivered. Set to 0 by the system after ten consecutive failures.',
        ];

        $propDefs['note'] = [
            'readNullable' => true,
            'name' => 'note', 'dataType' => 'text',
            'label' => KText::_('Note'),
            'type' => 'string',
            'options' => 'USE_TEXTAREA',
            'rows' => 3,
            'required' => 0,
            'positionForm' => 1100,
            'apiTitle' => 'Note',
            'apiDescription' => 'A remark for the people maintaining the webhook.',
        ];

        $propDefs['last_delivery_at'] = [
            'name' => 'last_delivery_at',
            'label' => KText::_('Last delivery'),
            'type' => 'datetime',
            'required' => 0,
            'positionList' => 60,
            'canSortBy' => true,
            'invisible' => true,
            'positionForm' => 1200,
            'apiTitle' => 'Last delivery at',
            'apiDescription' => 'When the last delivery attempt was made, whatever its outcome.',
        ];

        $propDefs['last_delivery_status'] = [
            'name' => 'last_delivery_status', 'dataType' => 'varchar(20)',
            'label' => KText::_('Last outcome'),
            'type' => 'string',
            'required' => 0,
            'maxLength' => 20,
            'positionList' => 70,
            'invisible' => true,
            'positionForm' => 1300,
            'apiTitle' => 'Last delivery status',
            'apiDescription' => '`ok`, `failed`, or empty before the first delivery.',
        ];

        $propDefs['consecutive_failures'] = [
            'name' => 'consecutive_failures', 'dataType' => 'int',
            'label' => KText::_('Failures in a row'),
            'type' => 'number',
            'numberType' => 'integer',
            'required' => 0,
            'default' => 0,
            'positionList' => 80,
            'listHideBelow' => 'xl',
            'invisible' => true,
            'positionForm' => 1400,
            'apiTitle' => 'Consecutive failures',
            'apiDescription' => 'Failed deliveries since the last successful one; ten pause the webhook.',
        ];

        $propDefs['paused_at'] = [
            'name' => 'paused_at',
            'label' => KText::_('Paused'),
            'type' => 'datetime',
            'required' => 0,
            'invisible' => true,
            'positionForm' => 1500,
            'apiTitle' => 'Paused at',
            'apiDescription' => 'When the system switched the webhook off after repeated failures, or empty.',
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at',
            'label' => KText::_('Created'),
            'type' => 'datetime',
            'required' => 0,
            'invisible' => true,
            'positionForm' => 1600,
            'apiTitle' => 'Created at',
            'apiDescription' => 'When the webhook was made.',
        ];

        // A customer's or sales partner's own webhook (ConfigboxCustomerWebhooks, 3.8.260). This model
        // never reads, lists or writes one (getAccessWheres, prepareForStorage) - the store's webhooks
        // always have these empty; the back office's Customer webhooks screen shows the others.
        $propDefs['owner_cb_user_id'] = [
            'name' => 'owner_cb_user_id', 'dataType' => 'int unsigned', 'nullable' => true,
            'label' => KText::_('CWH_ADMIN_OWNER', 'Belongs to'),
            'type' => 'number',
            'numberType' => 'integer',
            'required' => 0,
            'invisible' => true,
            'positionForm' => 1610,
            'apiTitle' => 'Owner',
            'apiDescription' => 'Empty on every store webhook. A webhook a customer or sales partner made for themselves carries their customer id here and is not part of this entity - it is managed under /cbx-api/v1/my/webhooks and on the back office\'s Customer webhooks screen. Ignored on writes.',
        ];

        $propDefs['with_partner'] = [
            'name' => 'with_partner', 'dataType' => 'tinyint unsigned', 'nullable' => true,
            'label' => KText::_('CWH_ADMIN_WITH_PARTNER', 'Includes the sales partner\'s customers'),
            'type' => 'boolean',
            'required' => 0,
            'invisible' => true,
            'positionForm' => 1620,
            'apiTitle' => 'Includes partner customers',
            'apiDescription' => 'Customer webhooks only: whether it also hears about the documents of the sales partner\'s customers. Empty on store webhooks. Ignored on writes.',
        ];

        $propDefs['paused_by'] = [
            'name' => 'paused_by', 'dataType' => 'varchar(16)', 'nullable' => true,
            'label' => KText::_('CWH_ADMIN_PAUSED_BY', 'Paused by'),
            'type' => 'string',
            'maxLength' => 16,
            'required' => 0,
            'invisible' => true,
            'positionForm' => 1630,
            'apiTitle' => 'Paused by',
            'apiDescription' => 'Customer webhooks only: who paused it - `auto` (ten failed attempts in a row), `owner` or `store`. Empty on store webhooks. Ignored on writes.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'canSortBy' => true,
            'positionList' => 15,
            'positionForm' => 1700,
        ];

        // The test button: a layout row that posts the form's id.
        $propDefs['actions'] = [
            'name' => 'actions',
            'label' => KText::_('Try it'),
            'type' => 'webhookactions',
            'positionForm' => 1800,
        ];

        $propDefs['deliveries'] = [
            'name' => 'deliveries',
            'label' => KText::_('Deliveries'),
            'tooltip' => KText::_('Every delivery to this webhook, newest first: what was sent, how many attempts, what came back. A failed one can be retried from its row.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminwebhookdeliveries',
            'viewFilters' => [
                ['filterName' => 'webhookdeliveries.webhook_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'webhook_id',
            'parentKeyField' => 'id',
            'copyWithParent' => false,
            'positionForm' => 1900,
        ];

        return $propDefs;

    }

    /**
     * A new webhook gets its secret generated; the form shows it so it can be pasted into the
     * receiver. The API's create leaves it empty and gets one too (and never sees it - it is
     * apiSensitive; read it off the form, or set your own on the create).
     */
    public function initData()
    {
        $data = parent::initData();
        if (empty($data->id) && empty($data->secret)) {
            $data->secret = ConfigboxWebhookHelper::generateSecret();
        }
        return $data;
    }

    /**
     * The store's webhooks only: a customer's own (ConfigboxCustomerWebhooks) is answered like one that
     * does not exist - in the list, the form and the `webhook` entity of the API.
     *
     * @return string[]
     */
    protected function getAccessWheres()
    {
        $wheres = parent::getAccessWheres();
        $wheres[] = KenedoPlatform::getDb()->getQuoted($this->getModelName()).'.`owner_cb_user_id` IS NULL';
        return $wheres;
    }

    /**
     * @param int $id
     * @return bool
     */
    protected function isCustomerWebhook($id)
    {
        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('SELECT `owner_cb_user_id` FROM `#__cbx_webhooks` WHERE `id` = :id', ['id' => (int) $id]);
        return ((int) $db->loadResult() > 0);
    }

    public function canDelete($id)
    {
        if ($this->isCustomerWebhook($id)) {
            throw new KenedoValidationException(KText::_('CWH_ADMIN_NOT_HERE', 'This webhook belongs to a customer. Pause or delete it under Customer webhooks.'));
        }
        return parent::canDelete($id);
    }

    public function prepareForStorage($data)
    {

        if (!empty($data->id) && $this->isCustomerWebhook((int) $data->id)) {
            throw new KenedoValidationException(KText::_('CWH_ADMIN_NOT_HERE', 'This webhook belongs to a customer. Pause or delete it under Customer webhooks.'));
        }

        // Never made into a customer's webhook from here (updateObject skips the NULLs on an update).
        $data->owner_cb_user_id = null;
        $data->with_partner = null;
        $data->paused_by = null;

        parent::prepareForStorage($data);

        $url = trim((string) $data->url);

        if (!preg_match('#^https?://[^\s]+$#i', $url)) {
            throw $this->refuse('url', KText::_('The URL must start with http:// or https://.'));
        }

        $data->url = $url;

        // A create that leaves the format out (the record API) gets the default, not an empty
        // value the form would refuse on its next save. NULL on an update keeps the stored one.
        if (isset($data->payload_format) && $data->payload_format === '') {
            $data->payload_format = 'cbx';
        } elseif (!isset($data->payload_format) && empty($data->id)) {
            $data->payload_format = 'cbx';
        }

        // The secret: a posted one is stored encrypted; an empty one keeps what is stored, or on
        // a new record gets generated. Never stored in plain text.
        $secret = trim((string) $data->secret);

        if ($secret === '') {
            if (!empty($data->id)) {
                $db = KenedoPlatform::getDb();
                $db->setQuery('SELECT `secret` FROM `'.$this->getTableName().'` WHERE `id` = '.intval($data->id));
                $data->secret = (string) $db->loadResult();
            } else {
                $data->secret = ConfigboxSecretStore::encrypt(ConfigboxWebhookHelper::generateSecret());
            }
        } else {
            $data->secret = ConfigboxSecretStore::encrypt($secret);
        }

        if (empty($data->id)) {
            $data->created_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
        }

        // Switching a paused webhook back on by hand clears the failure run.
        if (!empty($data->id) && !empty($data->is_active)) {
            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT `is_active` FROM `'.$this->getTableName().'` WHERE `id` = '.intval($data->id));
            if ((int) $db->loadResult() === 0) {
                $data->consecutive_failures = 0;
                $data->paused_at = null;
            }
        }

        return true;

    }

    public function describeRecord($id)
    {
        $record = is_object($id) ? $id : $this->getRecord($id);
        $id = is_object($id) ? (int) $id->id : (int) $id;
        return $record ? KText::sprintf('webhook %s', $record->title) : KText::sprintf('webhook ID %s', intval($id));
    }

}
