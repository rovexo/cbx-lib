<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use KenedoObserver;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Throwable;

/**
 * The events a webhook can subscribe to. ONE table: the subscription form's checkboxes, the property's
 * validation, the API's vocabulary, the OpenAPI `webhooks` section and the docs all read it, so an event added
 * here is everywhere at once. The keys are published identifiers - a receiver switches on them - so pick one
 * once and keep it.
 *
 * Events are grouped by the RESOURCE they are about, and every payload carries that resource exactly as its REST
 * GET returns it - never a shape of its own. What the event knows beyond the resource (the limit an order was
 * above, the note of a decision) is `context`; what changed is `changes`.
 * See docs/technical/com_configbox_commerce_api.md, section 4.
 *
 * A store adds events of its own with the observer event `onConfigboxGetWebhookEvents(array &$events)` and fires
 * them with WebhookEmitter::emit(). It replaces this class with `CbxCustom\Api\Webhooks\WebhookEvents`.
 */
class WebhookEvents
{
    // Quotes
    public const QUOTE_REQUESTED = 'quote.requested';
    public const QUOTE_PRICES_RELEASED = 'quote.prices_released';
    public const QUOTE_ACCEPTED = 'quote.accepted';
    public const QUOTE_APPROVAL_REQUESTED = 'quote.approval_requested';
    public const QUOTE_APPROVAL_DECIDED = 'quote.approval_decided';
    public const QUOTE_STORE_APPROVAL_REQUESTED = 'quote.store_approval_requested';
    public const QUOTE_STORE_APPROVAL_DECIDED = 'quote.store_approval_decided';
    public const QUOTE_UPDATED = 'quote.updated';
    public const QUOTE_DECLINED = 'quote.declined';
    public const QUOTE_RETURNED = 'quote.returned';
    // A sales partner's deal on its quote - its sales tracking, not the document's status
    public const QUOTE_DEAL_STAGE_CHANGED = 'quote.deal_stage_changed';
    public const QUOTE_DEAL_WON = 'quote.deal_won';
    public const QUOTE_DEAL_LOST = 'quote.deal_lost';
    public const QUOTE_DEAL_UPDATED = 'quote.deal_updated';

    public const QUOTE_EXPIRED = 'quote.expired';

    // Orders and payments
    public const ORDER_CREATED = 'order.created';
    public const ORDER_STATUS_CHANGED = 'order.status_changed';
    public const ORDER_PAID = 'order.paid';
    public const PAYMENT_STATUS_CHANGED = 'payment.status_changed';

    // Companies and their people
    public const COMPANY_CREATED = 'company.created';
    public const COMPANY_UPDATED = 'company.updated';
    public const COMPANY_STATUS_CHANGED = 'company.status_changed';
    public const MEMBER_ADDED = 'member.added';
    public const MEMBER_CHANGED = 'member.changed';
    public const MEMBER_REMOVED = 'member.removed';

    // Requests and invitations
    public const ACCOUNT_REQUEST_CREATED = 'account_request.created';
    public const ACCOUNT_REQUEST_DECIDED = 'account_request.decided';
    public const AGENT_REQUEST_CREATED = 'agent_request.created';
    public const AGENT_REQUEST_DECIDED = 'agent_request.decided';
    public const INVITATION_SENT = 'invitation.sent';
    public const INVITATION_ACCEPTED = 'invitation.accepted';
    public const INVITATION_WITHDRAWN = 'invitation.withdrawn';

    // Territories
    public const TERRITORY_ASSIGNED = 'territory.assigned';
    public const TERRITORY_UNASSIGNED = 'territory.unassigned';

    // Catalog and materials
    public const PRODUCT_SAVED = 'product.saved';
    public const PRODUCT_DELETED = 'product.deleted';
    public const MATERIALS_IMPORT_FINISHED = 'materials.import_finished';
    public const MATERIALS_PUSHED = 'materials.pushed';

    // The classic checkout (the one in use while Commerce is off)
    public const CHECKOUT_ORDER_STATUS_CHANGED = 'checkout_order.status_changed';
    public const CHECKOUT_ORDER_PAID = 'checkout_order.paid';
    public const CHECKOUT_PAYMENT_STATE_CHANGED = 'checkout_payment.state_changed';
    public const CHECKOUT_CUSTOMER_REGISTERED = 'checkout_customer.registered';

    // System accesses - purchasing and ERP systems
    public const MACHINE_ACCESS_REQUESTED = 'machine_access.requested';
    public const MACHINE_ACCESS_DECIDED = 'machine_access.decided';
    public const MACHINE_ACCESS_CREATED = 'machine_access.created';
    public const MACHINE_ACCESS_SECRET_ROTATED = 'machine_access.secret_rotated';
    public const MACHINE_ACCESS_REVOKED = 'machine_access.revoked';

    // Recommendations from the conversations with the AI assistant
    public const RECOMMENDATION_CREATED = 'recommendation.created';
    public const RECOMMENDATION_ASSIGNED = 'recommendation.assigned';
    public const RECOMMENDATION_STATUS_CHANGED = 'recommendation.status_changed';

    public const TEST = 'webhook.test';

    /** The log everything about webhooks goes to */
    public const LOG_CHANNEL = 'custom_webhooks';

    /** While the observers of onConfigboxGetWebhookEvents run: an observer asking for the events gets the stock ones */
    protected bool $collecting = false;

    /**
     * The keys of earlier releases and the key each became - migration 3.8.71 rewrites stored subscriptions with
     * it, and a write naming an old key is told the new one.
     *
     * @return array<string, list<string>> old key => new keys
     */
    #[LegacyName('ConfigboxWebhookEvents::getRenamedKeys')]
    public function getRenamedKeys(): array
    {
        return [
            'order.status_changed' => [self::CHECKOUT_ORDER_STATUS_CHANGED],
            'order.paid' => [self::CHECKOUT_ORDER_PAID],
            'payment.state_changed' => [self::CHECKOUT_PAYMENT_STATE_CHANGED],
            'customer.registered' => [self::CHECKOUT_CUSTOMER_REGISTERED],
            'quote.released' => [self::QUOTE_PRICES_RELEASED],
            'partner.applied' => [self::ACCOUNT_REQUEST_CREATED],
            'partner.decided' => [self::ACCOUNT_REQUEST_DECIDED, self::COMPANY_STATUS_CHANGED],
            'customer.applied' => [self::ACCOUNT_REQUEST_CREATED],
            'customer.decided' => [self::ACCOUNT_REQUEST_DECIDED],
            'agent_access.requested' => [self::AGENT_REQUEST_CREATED],
            'agent_access.decided' => [self::AGENT_REQUEST_DECIDED],
            'agent_order.approval_requested' => [self::QUOTE_STORE_APPROVAL_REQUESTED],
            'agent_order.approval_decided' => [self::QUOTE_STORE_APPROVAL_DECIDED],
        ];
    }

    /**
     * Every event: its group (the resource), label, when it fires and which resource it carries - the stock
     * events, and those a store's customization adds through the observer event
     * onConfigboxGetWebhookEvents(array &$events). An added event carries `origin` => 'customization'; the store
     * fires it with WebhookEmitter::emit(). See docs/customization/com_configbox_events_and_observers.md.
     *
     * @return array<string, array{group: string, label: string, carries: string, resource: ?string, origin?: string}>
     */
    #[LegacyName('ConfigboxWebhookEvents::getEvents')]
    public function getAll(): array
    {
        $events = $this->getStock();

        if ($this->collecting) {
            return $events;
        }

        $this->collecting = true;

        try {
            $added = [];
            KenedoObserver::triggerEvent('onConfigboxGetWebhookEvents', [&$added]);

            foreach ($this->listOf($added) as $key => $event) {
                // A stock key stays as it is; an added one needs a group, a label and a resource type (or null)
                if (isset($events[$key]) || !\is_string($key) || !\is_array($event) || empty($event['group']) || empty($event['label']) || !\array_key_exists('resource', $event)) {
                    continue;
                }

                // What is no text (a list, an object without words) is no group, label or resource type
                if (!$this->isText($event['group']) || !$this->isText($event['label']) || ($event['resource'] !== null && !$this->isText($event['resource']))) {
                    continue;
                }

                $events[$key] = [
                    'group' => $this->text($event['group']),
                    'resource' => ($event['resource'] !== null) ? $this->text($event['resource']) : null,
                    'label' => $this->text($event['label']),
                    'carries' => isset($event['carries']) ? $this->text($event['carries']) : '',
                    'origin' => 'customization',
                ];
            }
        } catch (Throwable $e) {
            KLog::log('Webhooks: onConfigboxGetWebhookEvents failed: ' . $e->getMessage(), self::LOG_CHANNEL);
        } finally {
            $this->collecting = false;
        }

        return $events;
    }

    /**
     * The events the component itself fires - what the generated webhook reference documents.
     *
     * @return array<string, array{group: string, label: string, carries: string, resource: ?string}>
     */
    #[LegacyName('ConfigboxWebhookEvents::getStockEvents')]
    public function getStock(): array
    {
        $quotes = KText::_('WEBHOOK_GROUP_QUOTES', 'Quotes');
        $orders = KText::_('WEBHOOK_GROUP_ORDERS', 'Orders and payments');
        $companies = KText::_('WEBHOOK_GROUP_COMPANIES', 'Companies and their people');
        $requests = KText::_('WEBHOOK_GROUP_REQUESTS', 'Requests and invitations');
        $territories = KText::_('WEBHOOK_GROUP_TERRITORIES', 'Territories');
        $catalog = KText::_('WEBHOOK_GROUP_CATALOG', 'Catalog');
        $materials = KText::_('WEBHOOK_GROUP_MATERIALS', 'Materials');
        $checkout = KText::_('WEBHOOK_GROUP_CHECKOUT', 'Classic checkout');
        $systems = KText::_('WEBHOOK_GROUP_SYSTEM_ACCESSES', 'Purchasing and ERP systems');
        $recommendations = KText::_('WEBHOOK_GROUP_RECOMMENDATIONS', 'Recommendations');

        return [

            self::QUOTE_REQUESTED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_REQUESTED', 'A quote was raised'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_REQUESTED_WHEN', 'In the shop, by a sales partner or by an AI agent. Its pricing mode says whether the prices wait for the store.')],
            self::QUOTE_PRICES_RELEASED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_PRICES_RELEASED', 'The prices of a quote were released'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_PRICES_RELEASED_WHEN', 'Somebody at the store released the prices of a quote that was priced on request.')],
            self::QUOTE_ACCEPTED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_ACCEPTED', 'A quote was accepted'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_ACCEPTED_WHEN', 'The quote became an order; the order\'s id is in it.')],
            self::QUOTE_APPROVAL_REQUESTED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_APPROVAL_REQUESTED', 'An order waits for a colleague\'s approval'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_APPROVAL_REQUESTED_WHEN', 'A buyer ordered above their limit; the order waits as a quote until an approver of the company decides.')],
            self::QUOTE_APPROVAL_DECIDED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_APPROVAL_DECIDED', 'A colleague approved or declined an order'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_APPROVAL_DECIDED_WHEN', 'Approved, the quote became an order - or, where the customer pays first, it goes to its checkout and orderId is empty.')],
            self::QUOTE_STORE_APPROVAL_REQUESTED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_STORE_APPROVAL_REQUESTED', 'An AI agent\'s order waits for the store'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_STORE_APPROVAL_REQUESTED_WHEN', 'The store holds what AI agents order until somebody approves it.')],
            self::QUOTE_STORE_APPROVAL_DECIDED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_STORE_APPROVAL_DECIDED', 'The store approved or declined an AI agent\'s order'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_STORE_APPROVAL_DECIDED_WHEN', 'Approved, the quote became an order - or, where the customer pays first, it goes to its checkout and orderId is empty.')],
            self::QUOTE_DECLINED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_DECLINED', 'The store declined a quote request'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_DECLINED_WHEN', 'A quote that waited for prices was declined for good; the store\'s message to the customer is with it.')],
            self::QUOTE_RETURNED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_RETURNED', 'The store returned a quote request for changes'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_RETURNED_WHEN', 'The customer may amend the quote and ask for prices again; the store\'s message to the customer is with it.')],
            self::QUOTE_EXPIRED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_EXPIRED', 'A quote expired'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_EXPIRED_WHEN', 'Its validity ran out before it was accepted; its status is expired now.')],
            self::QUOTE_UPDATED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_UPDATED', 'A quote\'s reference, cost centre, note or prices changed'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_UPDATED_WHEN', 'What changed is listed with the quote.')],
            self::QUOTE_DEAL_STAGE_CHANGED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_STAGE_CHANGED', 'A sales partner moved its deal to another stage'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_STAGE_CHANGED_WHEN', 'The quote with its deal; the stage before and after are listed with it.')],
            self::QUOTE_DEAL_WON => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_WON', 'A sales partner won its deal'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_WON_WHEN', 'The partner marked it won, or the quote became an order.')],
            self::QUOTE_DEAL_LOST => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_LOST', 'A sales partner lost its deal'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_LOST_WHEN', 'With the reason the partner gave.')],
            self::QUOTE_DEAL_UPDATED => ['group' => $quotes, 'resource' => 'quote',
                'label' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_UPDATED', 'A sales partner changed its deal otherwise'),
                'carries' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_UPDATED_WHEN', 'The expected close date or the probability changed, or the deal was reopened - what changed is listed with it.')],

            self::ORDER_CREATED => ['group' => $orders, 'resource' => 'order',
                'label' => KText::_('WEBHOOK_EVT_ORDER_CREATED', 'An order was placed'),
                'carries' => KText::_('WEBHOOK_EVT_ORDER_CREATED_WHEN', 'From the checkout (paid online: once the payment is in) or from an accepted or approved quote, in the shop or by an AI agent. With the materials included, the frozen materials list rides along where the order has one.')],
            self::ORDER_STATUS_CHANGED => ['group' => $orders, 'resource' => 'order',
                'label' => KText::_('WEBHOOK_EVT_ORDER_STATUS_CHANGED', 'An order changed status'),
                'carries' => KText::_('WEBHOOK_EVT_ORDER_STATUS_CHANGED_WHEN', 'Confirmed, shipped, completed or cancelled - the status before and after.')],
            self::ORDER_PAID => ['group' => $orders, 'resource' => 'order',
                'label' => KText::_('WEBHOOK_EVT_ORDER_PAID', 'An order was paid'),
                'carries' => KText::_('WEBHOOK_EVT_ORDER_PAID_WHEN', 'The payment provider reported it, or somebody marked it paid.')],
            self::PAYMENT_STATUS_CHANGED => ['group' => $orders, 'resource' => 'payment',
                'label' => KText::_('WEBHOOK_EVT_PAYMENT_STATUS_CHANGED', 'A payment changed status'),
                'carries' => KText::_('WEBHOOK_EVT_PAYMENT_STATUS_CHANGED_WHEN', 'A payment attempt started, was paid, failed or was cancelled.')],

            self::COMPANY_CREATED => ['group' => $companies, 'resource' => 'company',
                'label' => KText::_('WEBHOOK_EVT_COMPANY_CREATED', 'A company was added'),
                'carries' => KText::_('WEBHOOK_EVT_COMPANY_CREATED_WHEN', 'A sales partner or a company that buys for itself - from an approved request, in the back office or through the API.')],
            self::COMPANY_UPDATED => ['group' => $companies, 'resource' => 'company',
                'label' => KText::_('WEBHOOK_EVT_COMPANY_UPDATED', 'A company\'s details changed'),
                'carries' => KText::_('WEBHOOK_EVT_COMPANY_UPDATED_WHEN', 'What changed is listed with the company.')],
            self::COMPANY_STATUS_CHANGED => ['group' => $companies, 'resource' => 'company',
                'label' => KText::_('WEBHOOK_EVT_COMPANY_STATUS_CHANGED', 'A company was suspended or made active again'),
                'carries' => KText::_('WEBHOOK_EVT_COMPANY_STATUS_CHANGED_WHEN', 'With the store\'s message to the company.')],
            self::MEMBER_ADDED => ['group' => $companies, 'resource' => 'member',
                'label' => KText::_('WEBHOOK_EVT_MEMBER_ADDED', 'Somebody was added to a company'),
                'carries' => KText::_('WEBHOOK_EVT_MEMBER_ADDED_WHEN', 'With their role and what they may order alone.')],
            self::MEMBER_CHANGED => ['group' => $companies, 'resource' => 'member',
                'label' => KText::_('WEBHOOK_EVT_MEMBER_CHANGED', 'A person\'s role or limits in a company changed'),
                'carries' => KText::_('WEBHOOK_EVT_MEMBER_CHANGED_WHEN', 'What changed is listed with the membership.')],
            self::MEMBER_REMOVED => ['group' => $companies, 'resource' => 'member',
                'label' => KText::_('WEBHOOK_EVT_MEMBER_REMOVED', 'Somebody was taken out of a company'),
                'carries' => KText::_('WEBHOOK_EVT_MEMBER_REMOVED_WHEN', 'The membership as it was.')],

            self::ACCOUNT_REQUEST_CREATED => ['group' => $requests, 'resource' => 'account-request',
                'label' => KText::_('WEBHOOK_EVT_ACCOUNT_REQUEST_CREATED', 'Somebody asked for a sales partner or company account'),
                'carries' => KText::_('WEBHOOK_EVT_ACCOUNT_REQUEST_CREATED_WHEN', 'The person and what they say about their company, waiting for a decision.')],
            self::ACCOUNT_REQUEST_DECIDED => ['group' => $requests, 'resource' => 'account-request',
                'label' => KText::_('WEBHOOK_EVT_ACCOUNT_REQUEST_DECIDED', 'A request for an account was approved or declined'),
                'carries' => KText::_('WEBHOOK_EVT_ACCOUNT_REQUEST_DECIDED_WHEN', 'Approved, it names the company the person belongs to now.')],
            self::AGENT_REQUEST_CREATED => ['group' => $requests, 'resource' => 'agent-request',
                'label' => KText::_('WEBHOOK_EVT_AGENT_REQUEST_CREATED', 'A customer asked to use an AI agent'),
                'carries' => KText::_('WEBHOOK_EVT_AGENT_REQUEST_CREATED_WHEN', 'Who asks, which software, what for - waiting for a decision.')],
            self::AGENT_REQUEST_DECIDED => ['group' => $requests, 'resource' => 'agent-request',
                'label' => KText::_('WEBHOOK_EVT_AGENT_REQUEST_DECIDED', 'A request to use an AI agent was approved or declined'),
                'carries' => KText::_('WEBHOOK_EVT_AGENT_REQUEST_DECIDED_WHEN', 'With the store\'s message to the customer.')],
            self::INVITATION_SENT => ['group' => $requests, 'resource' => 'invitation',
                'label' => KText::_('WEBHOOK_EVT_INVITATION_SENT', 'Somebody was invited to an account'),
                'carries' => KText::_('WEBHOOK_EVT_INVITATION_SENT_WHEN', 'Also when an invitation is sent again. Never the link itself.')],
            self::INVITATION_ACCEPTED => ['group' => $requests, 'resource' => 'invitation',
                'label' => KText::_('WEBHOOK_EVT_INVITATION_ACCEPTED', 'An invitation was accepted'),
                'carries' => KText::_('WEBHOOK_EVT_INVITATION_ACCEPTED_WHEN', 'Also when somebody who had an account already was added to a company right away.')],
            self::INVITATION_WITHDRAWN => ['group' => $requests, 'resource' => 'invitation',
                'label' => KText::_('WEBHOOK_EVT_INVITATION_WITHDRAWN', 'An invitation was withdrawn'),
                'carries' => KText::_('WEBHOOK_EVT_INVITATION_WITHDRAWN_WHEN', 'Its link stopped working.')],

            self::TERRITORY_ASSIGNED => ['group' => $territories, 'resource' => 'territory',
                'label' => KText::_('WEBHOOK_EVT_TERRITORY_ASSIGNED', 'A sales partner got a territory'),
                'carries' => KText::_('WEBHOOK_EVT_TERRITORY_ASSIGNED_WHEN', 'A country, or a region of it.')],
            self::TERRITORY_UNASSIGNED => ['group' => $territories, 'resource' => 'territory',
                'label' => KText::_('WEBHOOK_EVT_TERRITORY_UNASSIGNED', 'A territory was taken from a sales partner'),
                'carries' => KText::_('WEBHOOK_EVT_TERRITORY_UNASSIGNED_WHEN', 'The territory as it was.')],

            self::PRODUCT_SAVED => ['group' => $catalog, 'resource' => 'product',
                'label' => KText::_('WEBHOOK_EVT_PRODUCT_SAVED', 'A product was saved'),
                'carries' => KText::_('WEBHOOK_EVT_PRODUCT_SAVED_WHEN', 'The product record as the API reads it.')],
            self::PRODUCT_DELETED => ['group' => $catalog, 'resource' => 'product',
                'label' => KText::_('WEBHOOK_EVT_PRODUCT_DELETED', 'A product was deleted'),
                'carries' => KText::_('WEBHOOK_EVT_PRODUCT_DELETED_WHEN', 'The id of the product that is gone.')],

            self::MATERIALS_IMPORT_FINISHED => ['group' => $materials, 'resource' => 'part-source',
                'label' => KText::_('WEBHOOK_EVT_MATERIALS_IMPORT_FINISHED', 'A parts import finished'),
                'carries' => KText::_('WEBHOOK_EVT_MATERIALS_IMPORT_FINISHED_WHEN', 'The part source, and the run - ok or failed, with the counts.')],
            self::MATERIALS_PUSHED => ['group' => $materials, 'resource' => 'checkout-order',
                'label' => KText::_('WEBHOOK_EVT_MATERIALS_PUSHED', 'An order was handed to the ERP'),
                'carries' => KText::_('WEBHOOK_EVT_MATERIALS_PUSHED_WHEN', 'The order, the part source it went to, and whether the ERP took it.')],

            self::CHECKOUT_ORDER_STATUS_CHANGED => ['group' => $checkout, 'resource' => 'checkout-order',
                'label' => KText::_('WEBHOOK_EVT_CHECKOUT_ORDER_STATUS_CHANGED', 'A classic checkout order changed status'),
                'carries' => KText::_('WEBHOOK_EVT_CHECKOUT_ORDER_STATUS_CHANGED_WHEN', 'At checkout and on every status change after. With the materials included, the frozen materials list rides along.')],
            self::CHECKOUT_ORDER_PAID => ['group' => $checkout, 'resource' => 'checkout-order',
                'label' => KText::_('WEBHOOK_EVT_CHECKOUT_ORDER_PAID', 'A classic checkout order was paid'),
                'carries' => KText::_('WEBHOOK_EVT_CHECKOUT_ORDER_PAID_WHEN', 'With the payment that settled it.')],
            self::CHECKOUT_PAYMENT_STATE_CHANGED => ['group' => $checkout, 'resource' => 'checkout-order',
                'label' => KText::_('WEBHOOK_EVT_CHECKOUT_PAYMENT_STATE_CHANGED', 'A classic checkout payment changed state'),
                'carries' => KText::_('WEBHOOK_EVT_CHECKOUT_PAYMENT_STATE_CHANGED_WHEN', 'The order, with the payment and its state before and after.')],
            self::CHECKOUT_CUSTOMER_REGISTERED => ['group' => $checkout, 'resource' => 'customer',
                'label' => KText::_('WEBHOOK_EVT_CHECKOUT_CUSTOMER_REGISTERED', 'A customer registered'),
                'carries' => KText::_('WEBHOOK_EVT_CHECKOUT_CUSTOMER_REGISTERED_WHEN', 'The customer account as the API reads it.')],

            self::MACHINE_ACCESS_REQUESTED => ['group' => $systems, 'resource' => 'machine-access',
                'label' => KText::_('WEBHOOK_MACHINE_ACCESS_REQUESTED', 'An access for a purchasing or ERP system was requested'),
                'carries' => KText::_('WEBHOOK_EVT_MACHINE_ACCESS_REQUESTED_WHEN', 'Waiting for a decision - which system, for which company, what it may do and its limits. Never a secret.')],
            self::MACHINE_ACCESS_DECIDED => ['group' => $systems, 'resource' => 'machine-access',
                'label' => KText::_('WEBHOOK_MACHINE_ACCESS_DECIDED', 'A request for a system access was approved or declined'),
                'carries' => KText::_('WEBHOOK_EVT_MACHINE_ACCESS_DECIDED_WHEN', 'With the note of the decision.')],
            self::MACHINE_ACCESS_CREATED => ['group' => $systems, 'resource' => 'machine-access',
                'label' => KText::_('WEBHOOK_MACHINE_ACCESS_CREATED', 'A system access got its first secret and can be used'),
                'carries' => KText::_('WEBHOOK_EVT_MACHINE_ACCESS_CREATED_WHEN', 'Never the secret itself.')],
            self::MACHINE_ACCESS_SECRET_ROTATED => ['group' => $systems, 'resource' => 'machine-access',
                'label' => KText::_('WEBHOOK_MACHINE_ACCESS_ROTATED', 'A system access got a new secret'),
                'carries' => KText::_('WEBHOOK_EVT_MACHINE_ACCESS_ROTATED_WHEN', 'Which secret (the access or its PunchOut account) and until when the old one still works. Never the secret itself.')],
            self::MACHINE_ACCESS_REVOKED => ['group' => $systems, 'resource' => 'machine-access',
                'label' => KText::_('WEBHOOK_MACHINE_ACCESS_REVOKED', 'A system access was ended'),
                'carries' => KText::_('WEBHOOK_EVT_MACHINE_ACCESS_REVOKED_WHEN', 'Its secrets and tokens stopped working.')],

            self::RECOMMENDATION_CREATED => ['group' => $recommendations, 'resource' => 'chat-recommendation',
                'label' => KText::_('WEBHOOK_EVT_RECOMMENDATION_CREATED', 'A recommendation was added'),
                'carries' => KText::_('WEBHOOK_EVT_RECOMMENDATION_CREATED_WHEN', 'Written by somebody at the store. Those of the conversation analysis come in its runs and fire no event.')],
            self::RECOMMENDATION_ASSIGNED => ['group' => $recommendations, 'resource' => 'chat-recommendation',
                'label' => KText::_('WEBHOOK_EVT_RECOMMENDATION_ASSIGNED', 'A recommendation was handed to somebody'),
                'carries' => KText::_('WEBHOOK_EVT_RECOMMENDATION_ASSIGNED_WHEN', 'Its assignee changed; who did it is in the context.')],
            self::RECOMMENDATION_STATUS_CHANGED => ['group' => $recommendations, 'resource' => 'chat-recommendation',
                'label' => KText::_('WEBHOOK_EVT_RECOMMENDATION_STATUS_CHANGED', 'The status of a recommendation changed'),
                'carries' => KText::_('WEBHOOK_EVT_RECOMMENDATION_STATUS_CHANGED_WHEN', 'Open, in progress, ready for review, completed or dismissed - the old and the new status are in the changes.')],

            self::TEST => ['group' => KText::_('Testing'), 'resource' => null,
                'label' => KText::_('The test event'),
                'carries' => KText::_('Sent with the button on the webhook, to any URL whatever it subscribed to.')],
        ];
    }

    /**
     * @return list<string> The event keys
     */
    #[LegacyName('ConfigboxWebhookEvents::getKeys')]
    public function getKeys(): array
    {
        return array_keys($this->getAll());
    }

    #[LegacyName('ConfigboxWebhookEvents::isKnown')]
    public function isKnown(string $key): bool
    {
        return \array_key_exists($key, $this->getAll());
    }

    /**
     * @return string|null The resource type an event carries; null for the test event and for a key that is none
     */
    #[LegacyName('ConfigboxWebhookEvents::getResourceType')]
    public function getResourceType(string $key): ?string
    {
        $events = $this->getAll();

        return isset($events[$key]) ? $events[$key]['resource'] : null;
    }

    /**
     * What an observer left as the store's own events.
     *
     * @return array<array-key, mixed> A list as it is, an object's public properties; nothing for anything else
     */
    protected function listOf(mixed $added): array
    {
        if (\is_array($added)) {
            return $added;
        }

        if ($added instanceof \Traversable) {
            return iterator_to_array($added);
        }

        return \is_object($added) ? get_object_vars($added) : [];
    }

    protected function isText(mixed $value): bool
    {
        return \is_scalar($value) || $value instanceof \Stringable;
    }

    /**
     * A value of a store's event as text, as the table keeps it.
     */
    protected function text(mixed $value): string
    {
        return (\is_scalar($value) || $value instanceof \Stringable) ? (string) $value : '';
    }
}
