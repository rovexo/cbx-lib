<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What the webhook reference says about every event, beyond the one line of the catalogue
 * (ConfigboxWebhookEvents): exactly when it fires and when not, what it is good for, its `changes` and
 * `context` keys, the events that come with it, and the made-up values of its example body.
 * ConfigboxDocsReferenceHelper renders it into docs/technical/reference/webhooks/.
 *
 * TRUE TO THE CODE. Every line here was read off the code that fires the event (the emit() calls); when
 * an emit site changes, change its entry and regenerate (`configbox:docs:reference`). An event of the
 * catalogue without an entry here is reported by the generator.
 *
 * English only, like the reference. Not shown in the back office: the form keeps the catalogue's
 * translated label and text.
 *
 * Per event:
 *   summary   string    what happened, in a sentence or two
 *   fires     string[]  the actions, screens, API and MCP calls, jobs that send it
 *   notFired  string[]  what does not send it, though a reader might expect it
 *   uses      string    what a receiver does with it
 *   notes     string    good to know (quirks of the payload)
 *   changes   array     key => [type, meaning]
 *   context   array     key => [type, meaning]
 *   related   array     event key => how it relates
 *   removed   bool      the record is gone: resource null, context.before
 *   example   array     key (idempotency suffix) or id, resource (values over the sample record), changes (key => [from, to]), context, before
 *
 * @see ConfigboxWebhookEvents
 * @see ConfigboxDocsReferenceHelper::buildWebhookPages()
 */
class ConfigboxWebhookEventDocs {

	/** @var array[]|null */
	protected static $docs = null;

	/**
	 * @param string $key An event key
	 * @return array|null The event's entry
	 */
	public static function get($key) {
		$docs = self::getEventDocs();
		return isset($docs[$key]) ? $docs[$key] : null;
	}

	/**
	 * @return array[] event key => entry
	 */
	public static function getEventDocs() {
		if (self::$docs === null) {
			self::$docs = array_merge(
				self::quoteDocs(),
				self::orderDocs(),
				self::companyDocs(),
				self::requestDocs(),
				self::territoryDocs(),
				self::catalogDocs(),
				self::checkoutDocs(),
				self::systemAccessDocs(),
				self::recommendationDocs(),
				self::testDocs()
			);
		}
		return self::$docs;
	}

	/**
	 * @return array[] Quotes
	 */
	protected static function quoteDocs() {

		$now = '2026-11-24 09:15:02';
		$crm = 'A CRM that follows the sales pipeline (HubSpot, Pipedrive, Salesforce), a sales team\'s chat channel, or a Make, n8n or Zapier scenario that turns it into a task.';
		$converted = array('status' => 'converted', 'acceptable' => false, 'orderId' => 2051);
		$partner = array('salesPartnerId' => 33,
			'partner' => array('commission' => array('net' => '280.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'), 'overage' => array('net' => '0.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'),
				'deducted' => array('net' => '0.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'),
				'partnerTotalNet' => '2520.00', 'partnerTotalTax' => '504.00', 'partnerTotalGross' => '3024.00'));
		$deal = array('status' => 'open', 'isWon' => false, 'isClosed' => false, 'stageId' => 3, 'stageKey' => 'negotiation', 'stageName' => 'Negotiation',
			'stagePosition' => 3, 'probability' => 60, 'value' => '2800.00', 'currency' => 'EUR', 'expectedCloseDate' => '2026-12-15', 'lostReason' => null,
			'stageChangedAt' => '2026-11-24T09:15:02Z', 'wonAt' => null, 'lostAt' => null, 'closedAt' => null);
		$orderTrio = 'An accepted quote sends `order.created`, then `quote.deal_won` (a sales partner\'s quote whose deal was not won yet), then `quote.accepted`.';

		return array(

			'quote.requested' => array(
				'summary' => 'A quote was raised: a customer asked for one, a sales partner raised one for their customer, an AI agent asked for one, or a quote returned for changes was sent again. Its `pricingMode` says whether the prices are there (`auto`) or wait for the store (`on_request`, status `requested`).',
				'fires' => array(
					'The storefront: *Request a quote* at the end of the configurator or in the cart, also as a guest.',
					'A sales partner: a quote for their customer from the cart, or a configuration put into a new quote in the partner area.',
					'The storefront MCP: `cbx_shop_request_quote`.',
					'A purchasing system returning a PunchOut cart, where the store turns requisitions into quotes.',
					'An order placed by a buyer with an order limit, or by an AI agent while the store holds agent orders - such an order is made through a quote, so this event comes first.',
					'A quote returned for changes, amended and sent again (customer area or `cbx_shop_amend_quote`); `context.revision` is then the new revision.',
				),
				'notFired' => array(
					'Adding a configuration to a quote that exists already.',
					'Filling a cart from a quote (`cbx_shop_revise_quote`, *copy to cart*).',
					'A second request from a cart that was already turned into a quote.',
				),
				'uses' => 'Open a lead or a deal in the CRM, tell the sales desk that a request waits for prices (`pricingMode` `on_request`), or log quote requests in a spreadsheet. '.$crm,
				'context' => array('revision' => array('integer', 'Only for an amended quote sent again: its new revision (the first is 1).')),
				'related' => array(
					'quote.prices_released' => 'Follows when the store prices a quote that waits for prices.',
					'quote.approval_requested' => 'Follows at once when the quote is the vehicle of an order above the buyer\'s limit.',
					'quote.store_approval_requested' => 'Follows at once for an AI agent\'s order the store holds.',
					'order.created' => 'Follows at once for an order placed through a quote that needs no approval.',
				),
				'example' => array('key' => 'requested', 'resource' => array('status' => 'requested', 'pricesReleased' => false, 'acceptable' => false, 'releasedAt' => null, 'releasedById' => null, 'releasedBy' => null, 'updatedAt' => '2026-11-24T09:15:02Z', 'createdAt' => '2026-11-24T09:15:02Z', 'requestedAt' => '2026-11-24T09:15:02Z')),
			),

			'quote.prices_released' => array(
				'summary' => 'Somebody at the store released the prices of a quote that waited for them (`pricingMode` `on_request`). The quote now has its prices and can be accepted.',
				'fires' => array(
					'The back office: *Release prices* on the quote.',
					'The storefront pricing page or the **Approvals** page, by somebody at the store who may release prices.',
					'The REST API: `POST /cbx-api/v1/commerce/quotes/{id}/release`.',
					'The back-office MCP: `cbx_change_commerce_record` with `change` `release`.',
				),
				'notFired' => array(
					'Saving prices without releasing them - that sends `quote.updated`.',
					'A quote priced automatically: it never waits for the store.',
					'A quote that is not waiting for prices (status other than `requested`), or a second answer to one already answered.',
				),
				'uses' => 'Tell the sales rep or the customer\'s account manager that the offer is out, move the CRM deal to *proposal sent*, or start a follow-up reminder.',
				'context' => array('reason' => array('string or null', 'Where it was released: `admin`, `pricing_page`, `approvals_page`, `approvals`, or for the REST API and MCP the `reason` given there (`api` when none was).')),
				'related' => array(
					'quote.updated' => 'Comes first when a discount is set together with the release.',
					'quote.declined' => 'The other answer to a quote that waits for prices.',
					'quote.returned' => 'The third answer: back to the customer for changes.',
				),
				'example' => array('key' => $now, 'context' => array('reason' => 'admin')),
			),

			'quote.accepted' => array(
				'summary' => 'A quote became an order. The order\'s id is in `context.orderId`; the quote\'s status is now `converted`.',
				'fires' => array(
					'The customer accepts the quote and places the order without paying online (customer area, quote checkout, `cbx_shop_accept_quote`).',
					'The customer pays the quote online: the event comes when the payment is in (the provider\'s report, the return from the payment page, the maintenance job, or *Mark paid* in the back office).',
					'An order placed through a quote (a buyer with an order limit, an AI agent\'s order) that needs no approval.',
					'A purchasing system sends a PunchOut order for a quote.',
					'An approver approves an order above a buyer\'s limit, or the store approves an AI agent\'s order.',
				),
				'notFired' => array(
					'While the order waits for an approval, or while the customer still has to pay.',
					'For a quote that is out of date, or that became an order already.',
					'When the sample data makes orders.',
				),
				'uses' => 'Close the CRM deal as won and link it to the order, stop follow-up reminders. To hand the order itself to an ERP, use `order.created`.',
				'context' => array('orderId' => array('integer', 'The order the quote became - `GET /cbx-api/v1/commerce/orders/{orderId}`.')),
				'related' => array(
					'order.created' => 'Comes just before, with the order. '.$orderTrio,
					'quote.deal_won' => 'Comes just before for a sales partner\'s quote.',
					'quote.approval_decided' => 'Comes after, when an approver\'s decision made the order.',
					'quote.store_approval_decided' => 'Comes after, when the store\'s approval made the order.',
				),
				'example' => array('key' => 'accepted', 'resource' => $converted, 'context' => array('orderId' => 2051)),
			),

			'quote.approval_requested' => array(
				'summary' => 'A buyer ordered above a limit, and the order waits as a quote for an approval: of the company\'s approver for a company limit, or of the customer (or the sales partner\'s deciders) for an AI agent\'s or system\'s own limit. The quote\'s `approval` holds the details.',
				'fires' => array(
					'Any way of ordering - checkout, accepting a quote, `cbx_shop_place_order`, `cbx_shop_accept_quote`, a PunchOut order the purchasing system has not approved itself - when the order is above the buyer\'s per-order or monthly limit, or above the limit of the AI agent or system that places it.',
				),
				'notFired' => array(
					'While an approval of the quote is pending already, or after it was approved.',
					'For an approver ordering themselves within their limit, or a PunchOut order the purchasing system approved.',
				),
				'uses' => 'Remind the approver in their own tools (Teams, Slack, e-mail), or track approval times. For customers\' own systems, the customer webhook of the same name is often the better fit.',
				'context' => array(
					'reason' => array('string', 'Which limit: `company_limit` or `company_month_limit` (the buyer\'s in the company), `connection_limit` or `connection_month_limit` (the AI agent\'s or system\'s).'),
					'limitNet' => array('string (decimal)', 'The limit that was exceeded, net, in the store\'s base currency.'),
				),
				'related' => array(
					'quote.requested' => 'Comes first when the order was placed from a cart.',
					'quote.approval_decided' => 'Follows with the decision.',
				),
				'example' => array('key' => $now, 'resource' => array('acceptable' => false,
					'approval' => array('status' => 'pending', 'reason' => 'company_limit', 'limit' => array('net' => '2000.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'), 'note' => 'For the new workshop.',
						'requestedAt' => '2026-11-24T09:15:02Z', 'requestedBy' => self::buyer(), 'decidedAt' => null, 'decidedBy' => null, 'decisionNote' => null)),
					'context' => array('reason' => 'company_limit', 'limitNet' => '2000.00')),
			),

			'quote.approval_decided' => array(
				'summary' => 'An order waiting for approval was approved or declined. Approved, the quote became an order - unless the requester pays first: then it goes to their checkout and `orderId` is `null`.',
				'fires' => array(
					'The customer area or the storefront **Approvals** page: the approver decides.',
					'The storefront MCP: `cbx_shop_decide_approval`.',
					'The approver accepts the waiting quote themselves.',
				),
				'notFired' => array(
					'A decision on an approval somebody else decided a moment before.',
					'An approval whose order could not be made (it goes back to pending).',
					'An approval of an AI agent\'s order the store holds as well: the approval is stored, but this event is not sent - `quote.store_approval_requested` comes instead.',
				),
				'uses' => 'Tell the buyer, log the decision for the company\'s purchasing records.',
				'context' => array(
					'approved' => array('boolean', 'Approved or declined.'),
					'note' => array('string or null', 'The approver\'s note.'),
					'orderId' => array('integer or null', 'The order it became; `null` when declined, or when the requester pays first.'),
				),
				'related' => array(
					'order.created' => 'Approved on account: '.$orderTrio.' This event comes last.',
				),
				'example' => array('key' => $now, 'resource' => $converted + array('approval' => array('status' => 'approved', 'reason' => 'company_limit', 'limit' => array('net' => '2000.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'), 'note' => 'For the new workshop.',
					'requestedAt' => '2026-11-24T08:40:00Z', 'requestedBy' => self::buyer(), 'decidedAt' => '2026-11-24T09:15:02Z',
					'decidedBy' => array('id' => 312, 'kind' => 'person', 'name' => 'Robin Sample', 'email' => 'robin@buyer.example.com', 'phone' => null, 'taxId' => null, 'companyId' => 58),
					'decisionNote' => 'Fine for the new workshop.')),
					'context' => array('approved' => true, 'note' => 'Fine for the new workshop.', 'orderId' => 2051)),
			),

			'quote.store_approval_requested' => array(
				'summary' => 'An AI agent ordered for a customer, and the store holds such orders until somebody at the store approves them. The quote\'s `storeApproval` and `placedByAgent` hold the details.',
				'fires' => array(
					'`cbx_shop_place_order`, `cbx_shop_accept_quote` or a checkout an AI agent drives, while the store holds agent orders.',
					'An approver approving an AI agent\'s order above a limit: the store\'s approval comes next.',
				),
				'notFired' => array(
					'When the store approved it already, or the customer orders it themselves.',
					'Above a buyer\'s limit: `quote.approval_requested` comes first, and this one once that is approved.',
				),
				'uses' => 'Put it in the order desk\'s queue or chat so somebody approves it quickly.',
				'related' => array(
					'quote.requested' => 'Comes first for `cbx_shop_place_order`.',
					'quote.store_approval_decided' => 'Follows with the store\'s decision.',
				),
				'example' => array('key' => $now, 'resource' => array('placedByAgent' => 'Purchasing assistant', 'acceptable' => false,
					'storeApproval' => array('status' => 'pending', 'requestedAt' => '2026-11-24T09:15:02Z', 'decidedAt' => null, 'decidedById' => null, 'note' => null))),
			),

			'quote.store_approval_decided' => array(
				'summary' => 'The store approved or declined an AI agent\'s order. Approved, the quote became an order - unless the customer pays first: then it goes to their checkout and `orderId` is `null`.',
				'fires' => array(
					'The back office: the order queue under Orders.',
					'The storefront **Approvals** page.',
					'The REST API: `POST /cbx-api/v1/commerce/quotes/{id}/store-approval`.',
					'The back-office MCP: `cbx_change_commerce_record` with `change` `store-approval`.',
				),
				'notFired' => array(
					'A decision on one somebody else decided a moment before, or one whose order could not be made.',
				),
				'uses' => 'Tell the customer\'s contact, log the decision.',
				'context' => array(
					'approved' => array('boolean', 'Approved or declined.'),
					'orderId' => array('integer or null', 'The order it became; `null` when declined, or when the customer pays first.'),
				),
				'related' => array(
					'order.created' => 'Approved on account: '.$orderTrio.' This event comes last.',
				),
				'example' => array('key' => $now, 'resource' => $converted + array('placedByAgent' => 'Purchasing assistant',
					'storeApproval' => array('status' => 'approved', 'requestedAt' => '2026-11-24T08:40:00Z', 'decidedAt' => '2026-11-24T09:15:02Z', 'decidedById' => 4, 'note' => 'Thank you, we are on it.')),
					'context' => array('approved' => true, 'orderId' => 2051)),
			),

			'quote.declined' => array(
				'summary' => 'The store declined a quote that waited for prices, for good. Its message to the customer is in `context.message`.',
				'fires' => array(
					'The back office: *Decline* on the quote; the storefront pricing or **Approvals** page.',
					'The REST API: `POST /cbx-api/v1/commerce/quotes/{id}/decline` with `outcome` `declined`.',
					'The back-office MCP: `cbx_change_commerce_record` with `change` `decline`.',
				),
				'notFired' => array(
					'For a quote that is not waiting for prices, or without a message.',
				),
				'uses' => 'Close the CRM deal as lost, with the reason.',
				'context' => array('message' => array('string', 'The store\'s message to the customer.')),
				'related' => array(
					'quote.returned' => 'The same action with `outcome` `returned`.',
				),
				'example' => array('key' => $now, 'resource' => array('status' => 'declined', 'pricesReleased' => false, 'acceptable' => false, 'releasedAt' => null, 'releasedById' => null, 'releasedBy' => null,
					'storeMessage' => 'We cannot build this width with a steel frame. Please ask us for the 1,600 mm version.', 'declinedAt' => '2026-11-24T09:15:02Z', 'declinedById' => 4),
					'context' => array('message' => 'We cannot build this width with a steel frame. Please ask us for the 1,600 mm version.')),
			),

			'quote.returned' => array(
				'summary' => 'The store sent a quote that waited for prices back to the customer for changes. The customer may amend it and ask again; the store\'s message is in `context.message`.',
				'fires' => array(
					'The back office: *Return for changes* on the quote; the storefront pricing or **Approvals** page.',
					'The REST API: `POST /cbx-api/v1/commerce/quotes/{id}/decline` with `outcome` `returned`.',
					'The back-office MCP: `cbx_change_commerce_record` with `change` `decline` and `outcome` `returned`.',
				),
				'notFired' => array(
					'For a quote that is not waiting for prices, or without a message.',
				),
				'uses' => 'Create a follow-up task for the sales rep: the customer has to change something.',
				'context' => array('message' => array('string', 'The store\'s message to the customer.')),
				'related' => array(
					'quote.requested' => 'Comes again, with `context.revision`, when the customer sends the amended quote.',
					'quote.declined' => 'The same action with `outcome` `declined`.',
				),
				'example' => array('key' => $now, 'resource' => array('status' => 'returned', 'pricesReleased' => false, 'acceptable' => false, 'releasedAt' => null, 'releasedById' => null, 'releasedBy' => null,
					'storeMessage' => 'Please add the delivery address of your second site.', 'declinedAt' => '2026-11-24T09:15:02Z', 'declinedById' => 4),
					'context' => array('message' => 'Please add the delivery address of your second site.')),
			),

			'quote.expired' => array(
				'summary' => 'A quote\'s validity ran out before it was accepted; its status is `expired` now.',
				'fires' => array(
					'When the store notices: the maintenance pass that runs with the site\'s traffic, or the first listing of quotes after the date (back office, customer area, `GET /cbx-api/v1/commerce/quotes`, `cbx_shop_list_quotes`). So it can come hours after midnight.',
					'Only for quotes in status `draft` or `sent` whose valid-until date has passed.',
				),
				'notFired' => array(
					'For quotes that wait for prices, were returned or declined.',
					'For a quote whose approval was requested before the date.',
					'For an out-of-date quote somebody tries to accept: it is marked expired then, without this event.',
				),
				'uses' => 'Close the CRM deal or start a "your quote ran out" follow-up.',
				'changes' => array('status' => array('string', 'From `draft` or `sent` to `expired`.')),
				'example' => array('key' => 'expired', 'resource' => array('status' => 'expired', 'expired' => true, 'acceptable' => false, 'validUntil' => '2026-11-23'),
					'changes' => array('status' => array('sent', 'expired'))),
			),

			'quote.updated' => array(
				'summary' => 'Somebody at the store changed a quote: its reference, cost centre or buyer\'s note, its currency, or its prices. `changes` lists every field of the quote that differs, before and after.',
				'fires' => array(
					'The back office: saving the quote form.',
					'The back office, the pricing page or the **Approvals** page: saving prices or a discount (also when a discount is set with the release).',
					'The REST API: `PATCH /cbx-api/v1/commerce/quotes/{id}`, and `POST /cbx-api/v1/commerce/quotes/{id}/line-prices`.',
					'The back-office MCP: `cbx_change_commerce_record` with `change` `update` or `line-prices`.',
				),
				'notFired' => array(
					'A save that changes nothing.',
					'Changes by the customer or a sales partner: their reference, cost centre or note, the customer of a partner\'s quote, a partner\'s own customer prices, added configurations.',
					'The store\'s internal note.',
					'Status changes the quote goes through on its way (requested, released, accepted, expired) - those have events of their own.',
				),
				'uses' => 'Keep the copy of the quote in a CRM or ERP up to date.',
				'changes' => array('any field of the quote' => array('as in the quote', 'Every top-level field whose value differs, whole (a changed line sends all of `lines`); `updatedAt` is left out. Typical: `customerReference`, `costCenter`, `buyerNote`, `lines`, `total`, `discount`, `discountPercent`, `taxes`; a back-office save can also change `status`, `validUntil` or the addresses.')),
				'related' => array(
					'quote.prices_released' => 'Comes after it when a discount is set with the release.',
				),
				'example' => array('resource' => array('customerReference' => 'PO-4471-B'),
					'changes' => array('customerReference' => array('PO-4471', 'PO-4471-B'))),
			),

			'quote.deal_stage_changed' => array(
				'summary' => 'The deal of a sales partner\'s quote - the partner\'s sales tracking, not the document\'s status - moved to another stage.',
				'fires' => array(
					'The partner area: a stage button on the quote.',
					'The REST API: `POST /cbx-api/v1/commerce/quotes/{id}/deal`; the back-office MCP: `cbx_change_commerce_record` with `change` `deal`.',
					'Also a closed deal reopened onto another stage.',
				),
				'notFired' => array(
					'The deal opened when the quote is raised.',
					'A quote without a sales partner, or a request that changes nothing.',
				),
				'uses' => 'Mirror the partner\'s pipeline in the store\'s CRM, or report pipeline value by stage.',
				'changes' => array(
					'deal.stageId' => array('integer or null', 'The stage before and after.'),
					'deal.stageKey' => array('string or null', 'The stage\'s key before and after.'),
					'deal.probability' => array('integer or null', 'Set to the new stage\'s default probability, when that differs.'),
					'deal.status' => array('string', 'Only when a closed deal was reopened: `won` or `lost` to `open`.'),
				),
				'related' => array(
					'quote.deal_won' => 'One action sends exactly one deal event: won, else lost, else stage changed, else updated.',
				),
				'example' => array('key' => 'stage-2026-11-24 09:15:02--0915021234', 'resource' => $partner + array('deal' => $deal),
					'changes' => array('deal.stageId' => array(2, 3), 'deal.stageKey' => array('proposal', 'negotiation'), 'deal.probability' => array(40, 60))),
			),

			'quote.deal_won' => array(
				'summary' => 'A sales partner\'s deal was won: marked won, or the quote became an order.',
				'fires' => array(
					'The partner area: *Won* on the quote; the REST API `POST /cbx-api/v1/commerce/quotes/{id}/deal` or `cbx_change_commerce_record` with `status` `won`.',
					'Any acceptance that makes the quote an order, for a deal not won yet.',
				),
				'notFired' => array('A deal that is won already.', 'A quote without a sales partner.'),
				'uses' => 'Book the partner\'s commission in accounting, update the CRM.',
				'changes' => array(
					'deal.status' => array('string', 'To `won`.'),
					'deal.probability' => array('integer', 'To 100.'),
					'deal.lostReason' => array('string or null', 'Only when the deal was lost before: its reason, to `null`.'),
				),
				'related' => array(
					'order.created' => 'On acceptance: '.$orderTrio,
				),
				'example' => array('key' => 'won-2026-11-24 09:15:02-2026-11-24 09:15:02-0915021234', 'resource' => $converted + $partner + array('deal' => array('status' => 'won', 'isWon' => true, 'isClosed' => true, 'probability' => 100, 'wonAt' => '2026-11-24T09:15:02Z', 'closedAt' => '2026-11-24T09:15:02Z') + $deal),
					'changes' => array('deal.status' => array('open', 'won'), 'deal.probability' => array(60, 100))),
			),

			'quote.deal_lost' => array(
				'summary' => 'A sales partner\'s deal was lost, with the reason the partner gave, if any.',
				'fires' => array(
					'The partner area: *Lost* on the quote; the REST API `POST /cbx-api/v1/commerce/quotes/{id}/deal` or `cbx_change_commerce_record` with `status` `lost`.',
				),
				'notFired' => array('A deal that is lost already (a new reason for it sends `quote.deal_updated`).', 'A quote without a sales partner.'),
				'uses' => 'Report lost deals and their reasons; close the CRM deal.',
				'changes' => array(
					'deal.status' => array('string', 'To `lost`.'),
					'deal.probability' => array('integer', 'To 0.'),
					'deal.lostReason' => array('string or null', 'The reason, when one was given.'),
				),
				'example' => array('key' => 'lost-2026-11-24 09:15:02-2026-11-24 09:15:02-0915021234', 'resource' => $partner + array('acceptable' => true, 'deal' => array('status' => 'lost', 'isClosed' => true, 'probability' => 0, 'lostReason' => 'Customer chose a cheaper bench.', 'lostAt' => '2026-11-24T09:15:02Z', 'closedAt' => '2026-11-24T09:15:02Z') + $deal),
					'changes' => array('deal.status' => array('open', 'lost'), 'deal.probability' => array(60, 0), 'deal.lostReason' => array(null, 'Customer chose a cheaper bench.'))),
			),

			'quote.deal_updated' => array(
				'summary' => 'A sales partner\'s deal changed otherwise: the expected close date or the probability, a reopened deal staying on its stage, or a new reason for a lost deal.',
				'fires' => array(
					'The partner area: the expected close date, or *Reopen*.',
					'The REST API `POST /cbx-api/v1/commerce/quotes/{id}/deal` or `cbx_change_commerce_record` with `change` `deal`.',
				),
				'notFired' => array('A request that changes nothing.'),
				'uses' => 'Keep forecast fields in the CRM in step.',
				'changes' => array(
					'deal.expectedCloseDate' => array('string (date) or null', 'Before and after, `YYYY-MM-DD`.'),
					'deal.probability' => array('integer or null', 'Before and after, 0-100.'),
					'deal.status' => array('string', 'A reopened deal: to `open`.'),
					'deal.lostReason' => array('string or null', 'A changed or cleared reason.'),
				),
				'example' => array('key' => 'updated-2026-11-24 09:15:02--0915021234', 'resource' => $partner + array('deal' => array('expectedCloseDate' => '2026-12-22') + $deal),
					'changes' => array('deal.expectedCloseDate' => array('2026-12-15', '2026-12-22'))),
			),
		);
	}

	/**
	 * @return array[] Orders and payments (Commerce)
	 */
	protected static function orderDocs() {

		$erp = 'Hand the order to an ERP or an accounting tool (Business Central, SAP Business One, DATEV, Xero), a shipping tool, or a Make, n8n or Zapier scenario';
		$settle = 'A payment that settles an order sends `payment.status_changed` (to `paid`), then `order.paid`, then `order.status_changed` (`pending` to `confirmed`, when the order was pending). For an order paid online, `order.created` comes between the first two (for a quote, `quote.accepted` with it).';
		$paid = array('status' => 'confirmed', 'paid' => true, 'paidAt' => '2026-11-24T09:15:02Z', 'payment' => array('providerKey' => 'stripe', 'transactionId' => 'pi_3QexampleA1b2C3'));

		return array(

			'order.created' => array(
				'summary' => 'An order was placed - once per order, however it came about: from the cart in the checkout (on account, by an offline method, or paid online once the payment is in), by an AI agent, or from a quote that was accepted or approved. `context.quoteId` names the quote it was made from, `null` for an order straight from the cart.',
				'fires' => array(
					'The checkout from the cart, on account or with a method that does not pay online (invoice, bank transfer): when the order is placed. The order is `pending` and unpaid.',
					'The checkout from the cart with a method that pays online: when the payment is in, just before `order.paid` - the order exists only from then on. It arrives paid and `confirmed`.',
					'The storefront MCP: `cbx_shop_place_order`.',
					'Accepting a quote without paying online: customer area, quote checkout on account, `cbx_shop_accept_quote`.',
					'Paying a quote online: when the payment is in.',
					'An order placed from the cart by a buyer with an order limit, or by an AI agent while the store holds agent orders - such orders are made through a quote.',
					'Approving an order above a limit, or the store approving an AI agent\'s order (back office, **Approvals** page, `POST /cbx-api/v1/commerce/quotes/{id}/store-approval`, `cbx_shop_decide_approval`).',
					'A purchasing system sending a PunchOut order.',
					'On Magento, where Magento runs the checkout: the store\'s order made for a quote.',
				),
				'notFired' => array(
					'While an order waits for an approval: it is a quote until then (`quote.approval_requested` or `quote.store_approval_requested` is sent when it is placed); `order.created` follows the approval.',
					'While an order waits for its online payment, and when that payment is cancelled or fails: no order is made.',
					'A second time for the same order - not when it is paid, confirmed or changed later, and not for a second payment message from the provider.',
				),
				'uses' => $erp.'. For orders that are paid online, wait for `order.paid` before shipping.',
				'notes' => 'The order\'s materials list is not attached to this event: only the events about a classic checkout order (`checkout-order`) carry `materials`.',
				'context' => array('quoteId' => array('integer or null', 'The quote the order was made from - `GET /cbx-api/v1/commerce/quotes/{quoteId}`; `null` for an order placed straight from the cart.')),
				'related' => array(
					'quote.accepted' => 'Comes just after, for the same quote; `quote.deal_won` comes between them for a sales partner\'s quote.',
					'order.paid' => 'Follows when the order is paid - at once for an order paid online, from the cart or from a quote. '.$settle,
				),
				'example' => array('key' => 'created', 'context' => array('quoteId' => 1042)),
			),

			'order.status_changed' => array(
				'summary' => 'An order\'s status changed: `pending`, `confirmed`, `partly_shipped` (some of its parcels have left), `shipped`, `completed` or `cancelled`. `changes.status` has the status before and after.',
				'fires' => array(
					'The back office: saving the order with a new status.',
					'The REST API: `PATCH /cbx-api/v1/commerce/orders/{id}` with `status`; the back-office MCP `cbx_change_commerce_record`.',
					'An order being paid: `pending` to `confirmed`.',
					'A purchasing system cancelling a PunchOut order.',
					'On Magento, where Magento runs the checkout: the Magento order moving on (processing, shipped, complete, cancelled). A step it skips is sent too: `pending` to `shipped` arrives as two events, to `confirmed` and then to `shipped`.',
				),
				'notFired' => array(
					'A save with the same status.',
					'Paying an order that is not pending.',
				),
				'uses' => 'Start production when an order is confirmed, tell a shipping tool or the customer\'s ERP when it shipped, cancel it elsewhere. Any status can follow any other from the back office or the API, also back to `pending`.',
				'changes' => array('status' => array('string', 'Before and after: `pending`, `confirmed`, `partly_shipped`, `shipped`, `completed` or `cancelled`.')),
				'related' => array(
					'order.paid' => $settle,
				),
				'example' => array('key' => 'shipped:1795511702', 'resource' => array('status' => 'shipped', 'paid' => true, 'paidAt' => '2026-11-24T08:02:10Z', 'payment' => array('providerKey' => 'stripe', 'transactionId' => 'pi_3QexampleA1b2C3')),
					'changes' => array('status' => array('confirmed', 'shipped'))),
			),

			'order.paid' => array(
				'summary' => 'An order was paid: the payment provider reported it, or somebody at the store marked it paid.',
				'fires' => array(
					'The payment provider: its notification, the customer\'s return from the payment page, the page asking for the result, or a payment settled at once.',
					'The check on open payments: the scheduled job, `configbox:payments:poll`, the MCP tool `cbx_poll_payments`, or the maintenance pass.',
					'By hand: *Mark paid* on the order, the order form\'s Paid box, `PATCH /cbx-api/v1/commerce/orders/{id}` with `paid: true`, `cbx_change_commerce_record`.',
					'An AI agent\'s delegated payment being charged.',
					'On Magento, where Magento runs the checkout: the Magento order being fully invoiced.',
				),
				'notFired' => array(
					'An order that is paid already.',
					'A payment whose amount or currency does not match the order (it is marked failed).',
					'A refund in the back office.',
				),
				'uses' => 'Release the order for production or shipping, book the payment in accounting, send the invoice from another system.',
				'changes' => array(
					'paid' => array('boolean', '`false` to `true`.'),
					'status' => array('string', '`pending` to `confirmed`, when the order was pending.'),
				),
				'context' => array(
					'providerKey' => array('string', 'The payment method\'s provider, e.g. `stripe`, `paypal`, `invoice`.'),
					'transactionId' => array('string or null', 'The provider\'s reference; `manual-<order id>` when marked paid by hand. Missing on Magento.'),
					'markedByHand' => array('boolean', '`true` when somebody marked it paid. Only then.'),
				),
				'related' => array(
					'payment.status_changed' => $settle,
					'order.status_changed' => 'Follows with `pending` to `confirmed`.',
				),
				'example' => array('key' => 'paid', 'resource' => $paid,
					'changes' => array('paid' => array(false, true), 'status' => array('pending', 'confirmed')),
					'context' => array('providerKey' => 'stripe', 'transactionId' => 'pi_3QexampleA1b2C3')),
			),

			'payment.status_changed' => array(
				'summary' => 'A payment attempt on an order changed status: `initiated`, `pending`, `paid`, `failed`, `cancelled` or `refunded`. The record is the payment; `resource.orderId` names the order.',
				'fires' => array(
					'A payment is started (to `initiated`), the provider reports progress, success or failure, the customer cancels, or an attempt is given up because the cart was ordered in another window.',
					'An AI agent\'s delegated payment is charged, refunded or cancelled (also with `configbox:agentpay:refund`).',
				),
				'notFired' => array(
					'The attempts of a checkout that is paid online, while its order waits for the payment: only the attempt that pays it sends this event.',
					'A refund in the back office.',
				),
				'uses' => 'Follow payments in accounting or a fraud tool; act on failed payments (remind the customer).',
				'changes' => array('status' => array('string or null', 'Before and after: `initiated`, `pending`, `paid`, `failed`, `cancelled`, `refunded`; `from` is `null` for a new attempt.')),
				'related' => array(
					'order.paid' => $settle,
				),
				'example' => array('key' => 'paid', 'changes' => array('status' => array('initiated', 'paid'))),
			),
		);
	}

	/**
	 * @return array[] Catalog and materials
	 */
	protected static function catalogDocs() {

		return array(

			'product.saved' => array(
				'summary' => 'A product was saved - added or changed. The record is the product as the entity API reads it.',
				'fires' => array(
					'The back office: saving the product form.',
					'The REST API: `POST /cbx-api/v1/product`, `PATCH /cbx-api/v1/product/{id}`; the MCP tools `cbx_create_entity`, `cbx_update_entity`.',
					'A product import: the back office\'s product transfer, `configbox:product:import`, `cbx_import_product_package`, `cbx_restore_product_snapshot`.',
				),
				'notFired' => array(
					'Copying a product, publishing or unpublishing it.',
					'Changes to its pages, questions, answers, rules or prices of answers.',
				),
				'notes' => 'Every save sends it, also one that changes nothing.',
				'uses' => 'Keep a PIM, a marketplace feed, a search index or a price list in another system up to date.',
				'related' => array('product.deleted' => 'When the product is deleted.'),
				'example' => array('key' => '1795511702'),
			),

			'product.deleted' => array(
				'summary' => 'A product was deleted. `resource` is `null`; `context.before` holds only its id.',
				'fires' => array(
					'The back office: deleting the product.',
					'The REST API: `DELETE /cbx-api/v1/product/{id}`; the MCP tools `cbx_delete_entity` and `cbx_delete_product_deep`.',
				),
				'uses' => 'Take the product out of a PIM, a feed or a search index.',
				'removed' => true,
				'context' => array('before' => array('object', '`{"id": <product id>}` - the record itself is gone.')),
				'example' => array('key' => 'deleted', 'before' => array('id' => 7)),
			),

			'materials.import_finished' => array(
				'summary' => 'A parts import of a part source finished, successfully or not. The record is the part source; `context.run` is the run with its counts.',
				'fires' => array(
					'The back office: *Sync* on a part source.',
					'The console: `configbox:materials:sync`; the scheduled job; the maintenance pass; the MCP tool `cbx_run_part_source`.',
				),
				'notFired' => array(
					'Parts pushed in through `POST /cbx-api/v1/materials/parts`.',
					'A run with nothing to import, or one that is not finished yet (a long run goes on in the next pass).',
				),
				'uses' => 'Alert somebody when an import failed; log import statistics.',
				'context' => array(
					'run.id' => array('integer', 'The run.'),
					'run.mode' => array('string', '`full` or `incremental`.'),
					'run.status' => array('string', '`ok` or `failed`.'),
					'run.message' => array('string', 'What the run reported - the counts, or the error.'),
					'run.startedAt' => array('string (date-time)', 'When it started, ISO 8601.'),
					'run.finishedAt' => array('string (date-time)', 'When it finished, ISO 8601.'),
					'run.seen' => array('integer', 'Parts read.'),
					'run.created' => array('integer', 'Parts added.'),
					'run.updated' => array('integer', 'Parts changed.'),
					'run.adopted' => array('integer', 'Parts that existed and are now kept by this source.'),
					'run.obsoleted' => array('integer', 'Parts no longer in the source.'),
				),
				'example' => array('key' => '2214', 'context' => array('run' => array('id' => 2214, 'mode' => 'incremental', 'status' => 'ok',
					'message' => '1,240 parts seen, 3 created, 18 updated, 0 adopted, 1 obsoleted', 'startedAt' => '2026-11-24T09:14:31Z', 'finishedAt' => '2026-11-24T09:15:02Z',
					'seen' => 1240, 'created' => 3, 'updated' => 18, 'adopted' => 0, 'obsoleted' => 1))),
			),

			'materials.pushed' => array(
				'summary' => 'A classic checkout order\'s materials were handed to an ERP part source, successfully or not. The record is the order; `context.push` says where it went and whether the ERP took it.',
				'fires' => array(
					'The back office: *Push materials* on the order.',
					'The REST API: `POST /cbx-api/v1/materials/order/{orderId}/push`.',
					'Automatically, when the order reaches the status set for the push.',
					'Once per part source and attempt.',
				),
				'notFired' => array(
					'Commerce orders - only classic checkout orders are pushed.',
					'An order without materials, or no part source that takes pushes.',
				),
				'uses' => 'Confirm in a ticket or chat that production has the order; alert on a failed push.',
				'context' => array(
					'push.id' => array('integer', 'The push record.'),
					'push.status' => array('string', '`ok` (the ERP took it) or `failed`.'),
					'push.erpDocumentId' => array('string', 'The ERP\'s document number; empty when it failed.'),
					'push.message' => array('string', 'What the ERP answered, or the error.'),
					'push.sourceId' => array('integer', 'The part source it went to - `GET /cbx-api/v1/part-source/{sourceId}`.'),
					'push.sourceTitle' => array('string', 'Its title.'),
					'push.trigger' => array('string', '`manual`, `status` (the order status) or `api`.'),
					'push.idempotencyKey' => array('string', 'The key the ERP got with the document.'),
				),
				'related' => array(
					'checkout_order.status_changed' => 'The status change that pushes automatically sends that event in the same request; which comes first is not fixed.',
				),
				'example' => array('key' => '581', 'resource' => array('status' => 4),
					'context' => array('push' => array('id' => 581, 'status' => 'ok', 'erpDocumentId' => 'SO-104233', 'message' => 'Sales order created.',
						'sourceId' => 3, 'sourceTitle' => 'ERP item master (CSV)', 'trigger' => 'status', 'idempotencyKey' => 'cbx-order-1188-push-3'))),
			),
		);
	}

	/**
	 * @return array[] Classic checkout
	 */
	protected static function checkoutDocs() {

		$statuses = 'The classic order statuses are numbers: 1 In checkout, 2 Ordered, 3 Paid, 4 Confirmed, 5 Shipped, 6 Cancelled, 7 Refunded, 8 Saved, 9 Incorrect amount paid, 10 Paid in unsupported currency, 11 Quotation sent, 14 Quotation requested, 15 Awaiting payment; a store\'s connectors can add more.';
		$payment = array('object', 'The payment: `id`, `orderId`, `provider`, `providerRef`, `state`, `amountMinor` (in cents), `currency`, `createdAt`, `updatedAt`.');
		$paymentExample = array('id' => 640, 'orderId' => 1188, 'provider' => 'stripe', 'providerRef' => 'pi_3QexampleA1b2C3', 'state' => 'settled',
			'amountMinor' => 336000, 'currency' => 'EUR', 'createdAt' => '2026-11-24T09:12:40Z', 'updatedAt' => '2026-11-24T09:15:02Z');

		return array(

			'checkout_order.status_changed' => array(
				'summary' => 'An order of the classic checkout (the one in use while Commerce is off) changed status. The new status is in `context`; the previous one is not sent.',
				'fires' => array(
					'The customer goes to the checkout (1 In checkout) and places the order (15 Awaiting payment, or another status the payment method sets).',
					'The payment settles (3 Paid) or the amount is wrong (9).',
					'The back office: a new status on the order; the MCP tool `cbx_set_order_status`.',
					'A quotation is requested or sent (14, 11).',
					'Older payment connectors reporting.',
				),
				'notFired' => array(
					'Setting the same status again in the back office.',
				),
				'notes' => $statuses.' The MCP tool and a revisited quotation can send the same status again.',
				'uses' => 'Hand the order to an ERP or a shipping tool; with *Include the order\'s materials* the body carries the frozen materials list for production.',
				'context' => array(
					'status' => array('integer', 'The new status.'),
					'statusTitle' => array('string', 'Its name in the store\'s language; empty for an unknown status.'),
				),
				'related' => array(
					'checkout_order.paid' => 'A settled payment sends `checkout_payment.state_changed`, this event (3 Paid) and `checkout_order.paid`.',
					'materials.pushed' => 'Comes in the same request when the status pushes the materials.',
				),
				'example' => array('key' => '2:1795511702', 'context' => array('status' => 2, 'statusTitle' => 'Ordered')),
			),

			'checkout_order.paid' => array(
				'summary' => 'An order of the classic checkout was paid. The payment that settled it is in `context.payment`.',
				'fires' => array(
					'The payment provider: the return from the payment page or its notification.',
					'The back office: *Mark settled* or *Ask the provider* on the payment; the MCP tool `cbx_change_payment` (`settle`).',
					'The check on open payments: `configbox:payments:poll`, the scheduled job, `cbx_poll_payments`.',
				),
				'notFired' => array(
					'Older payment connectors, and setting the status Paid by hand - those send `checkout_order.status_changed` only.',
				),
				'notes' => 'In this body `resource.paid` and `resource.paidAt` can still read `false` and `null`: rely on the event and `context.payment`.',
				'uses' => 'Book the payment in accounting; release the order for production.',
				'context' => array('payment' => $payment),
				'related' => array(
					'checkout_payment.state_changed' => 'Comes first, with the payment\'s state `settled`.',
					'checkout_order.status_changed' => 'Comes before it, with status 3 Paid.',
				),
				'example' => array('key' => '640', 'resource' => array('status' => 3), 'context' => array('payment' => $paymentExample)),
			),

			'checkout_payment.state_changed' => array(
				'summary' => 'A payment of the classic checkout changed state: `pending`, `settled`, `failed`, `canceled`, `expired` or `refunded`. The record is the order; the payment and its states are in `context`.',
				'fires' => array(
					'The payment is started (`created` to `pending`, or `failed`), the provider reports, the customer cancels on the payment page.',
					'The back office: *Mark settled*, *Mark failed*, *Ask the provider*; the MCP tool `cbx_change_payment`; the check on open payments.',
				),
				'notFired' => array(
					'Creating the payment (state `created`).',
					'A change to the same state, or a change the payment\'s life does not allow.',
				),
				'uses' => 'Follow payments in accounting; act on failed ones.',
				'context' => array(
					'payment' => $payment,
					'fromState' => array('string', 'The state before.'),
					'toState' => array('string', 'The state after.'),
				),
				'related' => array('checkout_order.paid' => 'Follows for `settled`.'),
				'example' => array('key' => '640:settled:1795511702', 'context' => array('payment' => $paymentExample, 'fromState' => 'pending', 'toState' => 'settled')),
			),

			'checkout_customer.registered' => array(
				'summary' => 'A customer account was made in a checkout or a quote request. The record is the customer as the entity API reads it.',
				'fires' => array(
					'The classic checkout\'s address step, or a classic quotation request.',
					'Commerce: ordering as a guest, a guest\'s quote request, saving a cart as a guest.',
				),
				'notFired' => array(
					'The storefront\'s own registration form.',
					'Applying as a sales partner or for a company account.',
				),
				'uses' => 'Create the contact in a CRM or a newsletter tool (with the customer\'s consent).',
				'example' => array('key' => 'registered'),
			),
		);
	}

	/**
	 * @return array[] Companies and their people
	 */
	protected static function companyDocs() {

		$crm = 'Create or update the account in a CRM (HubSpot, Pipedrive, Salesforce) or the customer master of an ERP';
		$byParty = array('integer', 'Who did it: the party id of the company\'s person, or 0 for somebody at the store. Missing when the change came with an approved request or an invitation.');
		$approval = 'Approving an account request sends `company.created` (when a new company is made), `member.added` and then `account_request.decided`.';

		return array(

			'company.created' => array(
				'summary' => 'A company was added: a sales partner, or a company that buys for itself (`type` `direct_customer`).',
				'fires' => array(
					'The back office: **Companies**, add one and save; or *Create company and assign* on a customer\'s record.',
					'Approving an account request with a new company (back office, **Approvals** page, `POST /cbx-api/v1/commerce/account-requests/{id}/decision` without `companyId`, the back-office MCP).',
					'The customer area: a customer sets up their company themselves, where company accounts need no approval; the storefront MCP `cbx_shop_request_company_account` likewise.',
					'The REST API: `POST /cbx-api/v1/commerce/companies` or `POST /cbx-api/v1/company`; the back-office MCP `cbx_change_commerce_record` or `cbx_create_entity`.',
				),
				'notFired' => array(
					'Approving a request into a company that exists already.',
				),
				'uses' => $crm.'; give a new sales partner access to the partner tools; welcome a new business customer.',
				'context' => array('accountRequestId' => array('integer', 'Only when an approved sales partner request made the company: the request - `GET /cbx-api/v1/commerce/account-requests/{accountRequestId}`.')),
				'related' => array(
					'account_request.decided' => $approval,
					'company.status_changed' => 'A company added in the back office as suspended sends `company.status_changed` first.',
					'member.added' => 'Comes after it when a request is approved. A customer setting up their own company gets no `member.added` for themselves.',
				),
				'example' => array('key' => 'created', 'resource' => array('memberCount' => 0, 'updatedAt' => '2026-11-21T08:30:00Z')),
			),

			'company.updated' => array(
				'summary' => 'A company\'s details changed. `changes` lists every field that differs, before and after.',
				'fires' => array(
					'The back office: saving the company form (also with a change request the partner asked for applied there); setting the customer group for several companies in the list.',
					'The REST API: `PATCH /cbx-api/v1/commerce/companies/{id}` or `PATCH /cbx-api/v1/company/{id}`; the back-office MCP.',
					'Fixing partner pricing from the store health check.',
				),
				'notFired' => array(
					'A save that changes nothing, or changes only the status and its note (that is `company.status_changed`).',
					'A partner\'s change request approved on the **Approvals** page, a company administrator\'s currency preference, a new regional manager, the logo.',
				),
				'uses' => $crm.' up to date.',
				'changes' => array('any field of the company' => array('as in the company', 'Every top-level field that differs, whole (a new street sends all of `address`): e.g. `name`, `email`, `phone`, `taxId`, `address`, `contact`, `customerGroupId`, `pricingMode`, `mayPlaceOrders`, `territoryIds`. Not `status`, `decidedAt`, `decisionNote`, `updatedAt`.')),
				'example' => array('resource' => array('phone' => '+43 1 2345699'), 'changes' => array('phone' => array('+43 1 2345670', '+43 1 2345699'))),
			),

			'company.status_changed' => array(
				'summary' => 'A company was suspended or made active again (`approved`). A suspended company\'s people cannot order.',
				'fires' => array(
					'The back office: a new status on the company form.',
					'The REST API: `POST /cbx-api/v1/commerce/companies/{id}/status`, or the `status` of `PATCH /cbx-api/v1/company/{id}`; the back-office MCP.',
				),
				'notFired' => array(
					'Approving or declining an account request - a new company starts active, and only `company.created` is sent.',
					'Saving the status it has already.',
				),
				'uses' => 'Block or unblock the customer in the ERP or the shipping tool; tell the account manager.',
				'changes' => array('status' => array('string', '`approved` (active) or `suspended`, before and after.')),
				'context' => array('note' => array('string or null', 'The store\'s message to the company. From the back office only when suspending.')),
				'example' => array('key' => 'suspended:2026-11-24 10:15:02', 'resource' => array('status' => 'suspended', 'decisionNote' => 'Paused until the open invoices are settled.', 'decidedAt' => '2026-11-24T09:15:02Z'),
					'changes' => array('status' => array('approved', 'suspended')), 'context' => array('note' => 'Paused until the open invoices are settled.')),
			),

			'member.added' => array(
				'summary' => 'A person was added to a company - a buyer, approver or administrator of a company that buys for itself, or an employee or supervisor of a sales partner.',
				'fires' => array(
					'Approving an account request (back office, **Approvals** page, REST API, back-office MCP).',
					'An invitation accepted; or the store inviting somebody who has an account already (they are added at once).',
					'The back office: adding a person to a company.',
					'The customer area: a company administrator adds a person by e-mail.',
					'A system access for a company or a sales partner is activated: its service account joins the company.',
				),
				'notFired' => array(
					'For somebody who is a member already.',
					'For the customer who sets up their own company.',
				),
				'uses' => 'Create the contact in the CRM under its company, give the person access in other tools.',
				'context' => array('byPartyId' => $byParty),
				'notes' => 'When the person joins as approver, administrator or supervisor through an invitation or an approved request, the role is set just after this event: `resource.role` / `partnerRole` may still show the default (`buyer`, `employee`), and no `member.changed` follows. Read the member again to be sure.',
				'related' => array(
					'account_request.decided' => $approval,
					'invitation.accepted' => 'Comes after it when an invitation is accepted.',
				),
				'example' => array('key' => 'added', 'resource' => array('createdAt' => '2026-11-24T09:15:02Z', 'validFrom' => '2026-11-24T09:15:02Z'), 'context' => array('byPartyId' => 290)),
			),

			'member.changed' => array(
				'summary' => 'A person\'s role, order limits or partner role in a company changed, or they were suspended or reactivated. `changes` lists what differs.',
				'fires' => array(
					'The customer area: a company administrator edits, suspends or reactivates a person.',
					'The partner area: a supervisor changes a colleague\'s role, suspends or reactivates them.',
					'The back office: the person\'s limits and role, lifting a suspension, a partner role.',
				),
				'notFired' => array(
					'A save that changes nothing, or changes only whether the person may set up AI agents.',
					'Roles set right after an invitation or an approved request, or changed because the company\'s type changed.',
					'The REST API: members have no write.',
				),
				'uses' => 'Keep roles and spending limits in step in a procurement or CRM system.',
				'changes' => array('any field of the member' => array('as in the member', 'Typically `role`, `partnerRole`, `orderLimitNet`, `orderLimitMonthNet` (decimal strings or null), `suspendedAt` (null when active).')),
				'context' => array('byPartyId' => array('integer', 'Who did it: the party id of the company\'s person, or 0 for somebody at the store.')),
				'example' => array('resource' => array('orderLimitNet' => '5000.00'), 'changes' => array('orderLimitNet' => array('2000.00', '5000.00')), 'context' => array('byPartyId' => 290)),
			),

			'member.removed' => array(
				'summary' => 'A person was taken out of a company. `resource` is `null`; `context.before` is the membership as it was.',
				'fires' => array(
					'The customer area: a company administrator removes a person.',
					'The partner area: a supervisor removes a colleague.',
					'The back office: deleting the person in the company\'s people list.',
					'A person joins another company and leaves this one.',
				),
				'notFired' => array(
					'Some removals by the store are silent: deleting the last supervisor of a sales partner, and a person leaving a company because their request to become a sales partner was approved.',
				),
				'uses' => 'Remove the contact or their access in other tools.',
				'removed' => true,
				'context' => array(
					'byPartyId' => $byParty,
					'before' => array('object', 'The member as `GET /cbx-api/v1/commerce/members/{id}` returned it before.'),
				),
				'related' => array(
					'machine_access.revoked' => 'The person\'s own system accesses end with them.',
				),
				'example' => array('key' => 'removed', 'context' => array('byPartyId' => 290)),
			),
		);
	}

	/**
	 * @return array[] Requests and invitations
	 */
	protected static function requestDocs() {

		$decide = 'the back office (**Account requests**), the storefront **Approvals** page';

		return array(

			'account_request.created' => array(
				'summary' => 'Somebody asked for an account: to become a sales partner (`requestType` `sales_partner`) or for a company account to buy with (`direct_customer`). It waits for a decision.',
				'fires' => array(
					'The storefront: the sales partner application, or a company account requested in the customer area.',
					'The storefront MCP: `cbx_shop_apply_as_sales_partner`, or `cbx_shop_request_company_account` where company accounts need approval.',
					'A sales partner\'s supervisor invites somebody, where the store approves new partner people: accepting the invitation makes the request.',
				),
				'notFired' => array(
					'Asking again while a request is pending.',
					'People added directly (by the store, by an invitation that needs no approval) - their request record is made approved, without this event.',
				),
				'uses' => 'Put the application in a CRM as a lead, or in the sales team\'s queue; check the company in a credit tool.',
				'notes' => 'A person has one request record: applying again after a decline reuses its id and sends this event again.',
				'related' => array('account_request.decided' => 'Follows with the decision.'),
				'example' => array('key' => '2026-11-24 10:15:02'),
			),

			'account_request.decided' => array(
				'summary' => 'An account request was approved or declined. The store\'s note is in `resource.decisionNote`; approved, `resource.companyId` names the person\'s company.',
				'fires' => array(
					'A decision in '.$decide.', `POST /cbx-api/v1/commerce/account-requests/{id}/decision` or the back-office MCP.',
				),
				'notFired' => array(
					'A second decision on a request that was decided already.',
				),
				'uses' => 'Tell the sales team or the applicant\'s contact; close the lead in the CRM; on approval, set the customer up in the ERP.',
				'notes' => 'Declining the partner application of somebody who buys with a company keeps them there: `companyId` can be set on a declined request.',
				'changes' => array('status' => array('string', 'From `pending` to `approved` or `rejected`.')),
				'related' => array(
					'company.created' => 'Approved with a new company: `company.created`, then `member.added`, then this event.',
					'member.added' => 'Approved: comes before this event.',
				),
				'example' => array('key' => 'approved:2026-11-24 10:15:02', 'resource' => array('status' => 'approved', 'companyId' => 58, 'decisionNote' => 'Welcome!', 'decidedById' => 4, 'decidedAt' => '2026-11-24T09:15:02Z'),
					'changes' => array('status' => array('pending', 'approved'))),
			),

			'agent_request.created' => array(
				'summary' => 'A customer asked to use an AI agent in the store - who asks, which software, what for - and waits for a decision.',
				'fires' => array(
					'The storefront **AI agents** page or the partner area, where the store decides each request.',
				),
				'notFired' => array(
					'Where agents are allowed for everybody, or not at all, or for a blocked customer - there is nothing to ask.',
				),
				'notes' => 'Sending the request again while it is pending updates it and sends this event again with the same `id`: a receiver that drops repeats by `id` misses the update.',
				'uses' => 'Put the request in the support queue or a chat channel.',
				'related' => array('agent_request.decided' => 'Follows with the decision.'),
				'example' => array('key' => 'created'),
			),

			'agent_request.decided' => array(
				'summary' => 'A request to use an AI agent was approved or declined. The store\'s message is `resource.decisionNote`.',
				'fires' => array(
					'A decision in '.$decide.', `POST /cbx-api/v1/commerce/agent-requests/{id}/decision` or the back-office MCP.',
				),
				'notFired' => array('A second decision on a request that was decided already.'),
				'uses' => 'Tell the customer\'s contact; log who may use agents.',
				'changes' => array('status' => array('string', 'From `pending` to `approved` or `rejected`.')),
				'context' => array('approved' => array('boolean', 'Approved or declined.')),
				'example' => array('key' => '2026-11-24 10:15:02', 'resource' => array('status' => 'approved', 'decisionNote' => 'Enjoy - orders above 5,000 EUR still come to us.', 'decidedById' => 4, 'decidedAt' => '2026-11-24T09:15:02Z'),
					'changes' => array('status' => array('pending', 'approved')), 'context' => array('approved' => true)),
			),

			'invitation.sent' => array(
				'summary' => 'Somebody was invited to an account, or an invitation was sent again (`timesSentAgain`). Never the link itself.',
				'fires' => array(
					'The back office: **Invitations**, invite or send again.',
					'The partner area: a supervisor invites a colleague.',
					'The REST API: `POST /cbx-api/v1/commerce/invitations` and `POST /cbx-api/v1/commerce/invitations/{id}/resend`; the back-office MCP.',
				),
				'notFired' => array(
					'When the e-mail could not be sent (nothing is stored then).',
					'The store inviting somebody who has an account already: they are added at once and `invitation.accepted` comes instead.',
				),
				'uses' => 'Track onboarding in the CRM; remind the person later if they have not accepted.',
				'related' => array('invitation.accepted' => 'Follows when the person accepts.', 'invitation.withdrawn' => 'Follows when the invitation is withdrawn.'),
				'example' => array('key' => '0'),
			),

			'invitation.accepted' => array(
				'summary' => 'An invitation was accepted - or somebody who had an account already was added to a company at once.',
				'fires' => array(
					'The storefront invitation page: joining with an existing account, or with a new one.',
					'The store inviting an existing account into a company.',
				),
				'notFired' => array('Opening the link.', 'An invitation running out.'),
				'notes' => 'It also comes when accepting only made a request the store still has to approve (a sales partner\'s supervisor invited somebody), and when joining the company failed.',
				'uses' => 'Mark the onboarding done in the CRM.',
				'related' => array(
					'member.added' => 'Comes before it when the person joins the company.',
					'account_request.created' => 'Comes before it when the joining needs the store\'s approval.',
				),
				'example' => array('key' => '0', 'resource' => array('status' => 'accepted', 'customerId' => 315, 'openedAt' => '2026-11-24T09:12:00Z', 'acceptedAt' => '2026-11-24T09:15:02Z')),
			),

			'invitation.withdrawn' => array(
				'summary' => 'An invitation was withdrawn; its link stopped working.',
				'fires' => array(
					'The back office: **Invitations**, withdraw.',
					'The partner area: a supervisor withdraws one.',
					'The REST API: `POST /cbx-api/v1/commerce/invitations/{id}/withdraw`; the back-office MCP.',
				),
				'notFired' => array('An invitation running out by itself.'),
				'uses' => 'Close the onboarding task.',
				'example' => array('key' => '0', 'resource' => array('status' => 'withdrawn', 'withdrawnAt' => '2026-11-24T09:15:02Z')),
			),
		);
	}

	/**
	 * @return array[] Territories
	 */
	protected static function territoryDocs() {
		return array(
			'territory.assigned' => array(
				'summary' => 'A sales partner got a territory: a country, or a region of it.',
				'fires' => array(
					'The back office: the territory map of a sales partner.',
					'The REST API: `POST /cbx-api/v1/commerce/territories`; the back-office MCP `cbx_change_commerce_record`.',
				),
				'notFired' => array(
					'A territory the partner holds already.',
					'The *Sales territories* field of the company form (and the company\'s `territories` in the entity API) - that sends `company.updated` with `changes.territoryIds`.',
					'The back-office list of sales partner territories, and the entity API `sales-partner-territory`.',
				),
				'uses' => 'Route leads from that region to the partner in the CRM; update a dealer locator elsewhere.',
				'related' => array('company.updated' => 'Territories changed on the company form come as `changes.territoryIds` there.'),
				'example' => array('key' => 'assigned'),
			),
			'territory.unassigned' => array(
				'summary' => 'A territory was taken from a sales partner. `resource` is `null`; `context.before` is the territory as it was.',
				'fires' => array(
					'The REST API: `DELETE /cbx-api/v1/commerce/territories/{id}`; the back-office MCP.',
				),
				'notFired' => array(
					'Removing it in the back office - on the company form (that sends `company.updated` with `changes.territoryIds`) or in the list of sales partner territories.',
				),
				'uses' => 'Route that region\'s leads elsewhere.',
				'removed' => true,
				'context' => array('before' => array('object', 'The territory as `GET /cbx-api/v1/commerce/territories/{id}` returned it before.')),
				'related' => array('company.updated' => 'What the back office sends instead.'),
				'example' => array('key' => 'unassigned'),
			),
		);
	}

	/**
	 * @return array[] Purchasing and ERP systems
	 */
	protected static function systemAccessDocs() {

		$what = array('string', 'What happened, in one word - see the values above.');
		$uses = 'Keep an IT or security log of which outside systems may order for which company, open a ticket for the person who '
			.'connects the system, or tell the customer\'s purchasing team in your CRM.';

		return array(

			'machine_access.requested' => array(
				'summary' => 'A customer asked for an access for their purchasing or ERP system (a "system access") - which system, for '
					.'which company, what it may do and its order limits. The record never holds a secret.',
				'fires' => array(
					'The customer area, **AI agents** tab: a person who may manage system accesses (for a company: its administrator) asks for one.',
				),
				'notFired' => array(
					'Changing the limits or the allowed addresses of an existing access.',
				),
				'uses' => $uses.' Where the store decides each request, this is the cue to look at it.',
				'context' => array('what' => array('string', 'Always `requested`.')),
				'related' => array(
					'machine_access.created' => 'Where the store lets every customer connect systems without asking, the access is active at once and `machine_access.created` follows in the same request; no `machine_access.decided` comes.',
					'machine_access.decided' => 'Follows when somebody at the store approves or declines the request.',
				),
				'example' => array('key' => 'requested:1795511702.4127', 'context' => array('what' => 'requested')),
			),

			'machine_access.decided' => array(
				'summary' => 'Somebody at the store approved or declined a request for a system access.',
				'fires' => array(
					'The back office: the request\'s card under **Account requests**, or the **Approvals** page - by staff, or by a regional sales manager allowed to decide for that company.',
				),
				'notFired' => array(
					'Where the store lets every customer connect systems without asking - nobody decides there.',
					'A second decision on a request somebody decided a moment before.',
					'Approving does not fire `machine_access.created`: the access has no secret yet.',
				),
				'uses' => $uses,
				'context' => array(
					'what' => array('string', '`approved` or `declined`.'),
					'note' => array('string', 'The note of the decision. Only when one was given.'),
				),
				'related' => array(
					'machine_access.created' => 'Comes later, when the customer makes the first client secret of the approved access.',
				),
				'example' => array('key' => 'approved:1795511702.4127', 'resource' => array('status' => 'active', 'clientId' => 'cbxm_Q7d2kLx9VbN4pR1s', 'activatedAt' => '2026-11-24T09:15:02Z'),
					'context' => array('what' => 'approved', 'note' => 'Limits as agreed on the phone.')),
			),

			'machine_access.created' => array(
				'summary' => 'A system access got its first client secret and can be used. Never the secret itself.',
				'fires' => array(
					'The customer area, **AI agents** tab: the customer makes the first client secret of an approved access (also by choosing the sign-in method *client secret*).',
					'Right after `machine_access.requested`, where the store lets every customer connect systems without asking.',
				),
				'notFired' => array(
					'When the first credential of the access is a private key, an API key or the PunchOut secret: that sends `machine_access.secret_rotated`, and `machine_access.created` never comes for that access.',
					'For a new client secret after the first: that is `machine_access.secret_rotated`.',
				),
				'uses' => 'Tell the purchasing or ERP team that the connection can be set up now; start monitoring the system\'s orders.',
				'context' => array('what' => array('string', 'Always `client`.')),
				'related' => array(
					'machine_access.secret_rotated' => 'Every later secret, and a first credential that is not a client secret.',
				),
				'example' => array('key' => 'client:1795511702.4127', 'resource' => array('status' => 'active', 'clientId' => 'cbxm_Q7d2kLx9VbN4pR1s', 'activatedAt' => '2026-11-24T09:10:00Z', 'secretSetAt' => '2026-11-24T09:15:02Z'),
					'context' => array('what' => 'client')),
			),

			'machine_access.secret_rotated' => array(
				'summary' => 'A system access got a new secret or a new way to sign in. Never the secret itself.',
				'fires' => array(
					'The customer area, **AI agents** tab: a new client secret (after the first), a PunchOut secret (also the first one), or a new API key.',
					'The customer area: the sign-in method changed to a private key or an API key.',
				),
				'notFired' => array(
					'The first client secret: that is `machine_access.created`.',
					'When the old secret\'s overlap ends - no event marks that moment.',
					'Changing the limits or the allowed addresses.',
				),
				'uses' => 'Remind the team that runs the purchasing system to put the new secret in before the old one stops working; keep a security log.',
				'context' => array(
					'what' => array('string', '`client`, `punchout` or `api_key` for a new secret; `sign_in:private_key_jwt` or `sign_in:api_key` for a new sign-in method.'),
					'previousUntil' => array('string or null', 'Until when the old secret still works, as `YYYY-MM-DD HH:MM:SS` in UTC (not ISO 8601); `null` when it stopped at once, and always `null` for `api_key`. Missing for `sign_in:*`.'),
				),
				'related' => array(
					'machine_access.created' => 'The first client secret.',
				),
				'example' => array('key' => 'client:1795511702.4127', 'resource' => array('status' => 'active', 'clientId' => 'cbxm_Q7d2kLx9VbN4pR1s', 'activatedAt' => '2026-11-02T10:00:00Z', 'secretSetAt' => '2026-11-24T09:15:02Z'),
					'context' => array('what' => 'client', 'previousUntil' => '2026-11-25 09:15:02')),
			),

			'machine_access.revoked' => array(
				'summary' => 'A system access was ended, or a request for one was withdrawn. Its secrets and tokens stopped working.',
				'fires' => array(
					'The customer area, **AI agents** tab: the customer ends the access or withdraws the request.',
					'The back office: somebody at the store ends it on its card.',
					'The store revokes the API key of a system access - in the back office under API keys, with the MCP tool `cbx_revoke_api_key` or with `cbx:key:revoke`.',
					'A person is taken out of a company or a sales partner\'s team: their personal system accesses end with them.',
				),
				'notFired' => array(
					'Ending the PunchOut account of a system access on its own - the back office refuses that; end the access instead.',
				),
				'uses' => $uses.' An ERP that keeps a list of connected systems takes this one off.',
				'context' => array('what' => array('string', '`customer` (the customer ended it) or `store` (somebody at the store, revoking the API key, or a person taken out of a company).')),
				'example' => array('key' => 'store:1795511702.4127', 'resource' => array('status' => 'revoked', 'clientId' => 'cbxm_Q7d2kLx9VbN4pR1s', 'activatedAt' => '2026-11-02T10:00:00Z', 'secretSetAt' => '2026-11-02T10:05:00Z', 'revokedAt' => '2026-11-24T09:15:02Z'),
					'context' => array('what' => 'store')),
			),
		);
	}

	/**
	 * @return array[] Recommendations
	 */
	protected static function recommendationDocs() {

		$by = array('string', 'Who did it: the back-office user\'s name, `API` for a write with an API key, or empty for the console or a scheduled job.');
		$uses = 'Put the work the AI assistant\'s conversations turned up into a ticket system (Jira, Linear, a Trello board), a team chat or a task list, and keep it in step there.';

		return array(

			'recommendation.created' => array(
				'summary' => 'Somebody at the store wrote a recommendation by hand - a piece of work the conversations with the AI assistant point to.',
				'fires' => array(
					'The back office: **Recommendations**, add one.',
					'The MCP tool `cbx_change_recommendation` with `change` `create`.',
					'The REST API: `POST /cbx-api/v1/chat-recommendation`, and the MCP entity tools.',
				),
				'notFired' => array(
					'Recommendations the conversation analysis opens by itself - they come in its runs, and no event is sent for them.',
				),
				'uses' => $uses,
				'context' => array('by' => $by),
				'related' => array(
					'recommendation.assigned' => 'In the back office and with `cbx_change_recommendation`, a new recommendation with somebody assigned sends `recommendation.assigned` first, then this one.',
				),
				'example' => array('key' => 'created:1795511702.4127', 'context' => array('by' => 'Sam Seller')),
			),

			'recommendation.assigned' => array(
				'summary' => 'A recommendation was handed to somebody, or its assignment was cleared.',
				'fires' => array(
					'The back office: **Recommendations**, assign one.',
					'The MCP tool `cbx_change_recommendation` with `change` `assign` (or `create` with an assignee).',
					'The REST API or the MCP entity tools changing `assigned_to_id` of a recommendation.',
				),
				'notFired' => array(
					'Assigning it to the person who has it already, or only changing its deadline.',
					'Creating a recommendation with an assignee through the REST API or the MCP entity tools: only `recommendation.created` is sent.',
				),
				'uses' => $uses.' Notify the new assignee in the tool they work in.',
				'changes' => array('assigned_to_id' => array('integer or null', 'The back-office user it was assigned to, before and after; `null` is nobody.')),
				'context' => array('by' => $by),
				'example' => array('key' => 'assigned:1795511702.4127', 'resource' => array('assigned_to_id' => 9, 'assigned_to_name' => 'Kim Catalog'),
					'changes' => array('assigned_to_id' => array(null, 9)), 'context' => array('by' => 'Sam Seller')),
			),

			'recommendation.status_changed' => array(
				'summary' => 'The status of a recommendation changed: `open`, `in_progress`, `ready_for_review`, `completed` or `dismissed`.',
				'fires' => array(
					'The back office: **Recommendations**, a new status (also *keep it from the vendor*, which dismisses it).',
					'The MCP tool `cbx_change_recommendation` with `change` `status` or `vendor-keep`.',
					'The REST API or the MCP entity tools changing `status`.',
					'The conversation analysis reopening a completed recommendation because new conversations show the same problem (`completed` to `open`) - in a back-office refresh, the MCP tool `cbx_fold_in_conversations` or the scheduled job.',
				),
				'notFired' => array(
					'Saving the status it already has.',
					'*Send to the vendor*, although it marks the recommendation completed.',
				),
				'uses' => $uses.' Close the ticket when the recommendation is completed or dismissed, reopen it when it comes back.',
				'changes' => array('status' => array('string', 'Before and after: `open`, `in_progress`, `ready_for_review`, `completed` or `dismissed`.')),
				'context' => array('by' => $by),
				'example' => array('key' => 'status:1795511702.4127', 'resource' => array('status' => 'in_progress', 'assigned_to_id' => 9, 'assigned_to_name' => 'Kim Catalog', 'status_source' => 'manual'),
					'changes' => array('status' => array('open', 'in_progress')), 'context' => array('by' => 'Kim Catalog')),
			),
		);
	}

	/**
	 * @return array[] Testing
	 */
	protected static function testDocs() {
		return array(
			'webhook.test' => array(
				'summary' => 'A test, sent by hand to one webhook - nothing happened in the store.',
				'fires' => array(
					'The back office: **Send the test event** on the webhook\'s page.',
					'The console: `configbox:webhooks:deliver --test=<webhook id>`.',
					'For a customer\'s own webhook: the test button in the customer area, or `POST /cbx-api/v1/my/webhooks/{id}/test`.',
				),
				'notFired' => array(
					'By anything that happens in the store. It goes to the one webhook it was sent for, whatever events it subscribed to and even when it is paused, and it is sent at once.',
				),
				'uses' => 'Check that your endpoint is reachable and that your signature check accepts the store\'s signature, before the first real event arrives. In Make, n8n or Zapier, it gives the scenario a body to map fields from - a real event of the kind you subscribed to is better for that.',
				'context' => array('message' => array('string', 'Says that this is the test event.')),
				'example' => array('id' => 'test-7-1795511702', 'context' => array('message' => 'This is the test event. Your endpoint is reachable and the signature can be checked against it.')),
			),
		);
	}

	// ---------------------------------------------------------------------------------------------
	// Made-up records for the examples
	// ---------------------------------------------------------------------------------------------

	/**
	 * The id of the made-up record of a resource type - `resourceId` and `resource.id` of every example.
	 *
	 * @param string $type
	 * @return int
	 */
	public static function getSampleId($type) {
		$ids = array(
			'quote' => 1042, 'order' => 2051, 'payment' => 3307, 'company' => 58, 'member' => 412,
			'account-request' => 77, 'agent-request' => 19, 'invitation' => 905, 'territory' => 64,
			'product' => 7, 'part-source' => 3, 'checkout-order' => 1188, 'customer' => 311,
			'machine-access' => 12, 'chat-recommendation' => 145,
		);
		return isset($ids[$type]) ? $ids[$type] : 42;
	}

	/**
	 * @param string $net
	 * @param string $rate
	 * @return array Money: net, tax, gross, currency
	 */
	protected static function money($net, $rate = '20.00') {
		$tax = number_format((float) $net * (float) $rate / 100, 2, '.', '');
		return array('net' => $net, 'gross' => number_format((float) $net + (float) $tax, 2, '.', ''), 'tax' => $tax, 'currency' => 'EUR');
	}

	/**
	 * @param string $net
	 * @return array Money that has only a net amount
	 */
	protected static function netMoney($net) {
		return array('net' => $net, 'gross' => null, 'tax' => null, 'currency' => 'EUR');
	}

	/**
	 * @return array The buyer of the examples, as a party
	 */
	protected static function buyer() {
		return array('id' => 311, 'kind' => 'person', 'name' => 'Alex Example', 'email' => 'alex@buyer.example.com', 'phone' => '+43 1 2345678', 'taxId' => null, 'companyId' => 58);
	}

	/**
	 * @return array The address of the examples
	 */
	protected static function address() {
		return array(
			'addressId' => 402, 'recipientName' => 'Alex Example', 'organization' => 'Example Workshops Ltd', 'phone' => '+43 1 2345678',
			'email' => 'purchasing@buyer.example.com', 'line1' => 'Sample Street 12', 'line2' => null, 'postalCode' => '1010',
			'city' => 'Vienna', 'countryCode' => 'AT', 'subdivisionCode' => null, 'taxId' => 'ATU12345678', 'taxIdType' => 'eu_vat',
		);
	}

	/**
	 * @return array A document line: two workbenches
	 */
	protected static function line() {
		return array(
			'id' => 5120, 'productId' => 7, 'title' => 'Workbench', 'sku' => 'WB-1400', 'configurationCode' => 'WB-1400-ST40-BE',
			'quantity' => 2, 'unitPrice' => self::money('1400.00'), 'lineTotal' => self::money('2800.00'), 'taxRate' => '20.00',
			'taxStatus' => 'taxable', 'priceOverridden' => false, 'overrideReason' => null,
			'prices' => array('list' => self::netMoney('1400.00'), 'approver' => null, 'partner' => null),
			'partner' => null,
			'selections' => array(
				array('questionId' => 21, 'answerId' => 64, 'question' => 'Frame', 'value' => 'Steel, 40 mm', 'price' => self::money('120.00'), 'shown' => true),
				array('questionId' => 22, 'answerId' => 70, 'question' => 'Surface', 'value' => 'Oiled beech', 'price' => null, 'shown' => true),
			),
			'updatedAt' => '2026-11-24T09:14:40Z',
		);
	}

	/**
	 * A made-up record per resource type, as its GET returns it. The examples lay it over what the schema has, so a
	 * field missing here shows blank, and a field here that the schema does not have is left out.
	 *
	 * @param string $type
	 * @return array
	 */
	public static function getSampleResource($type) {

		switch ($type) {

			case 'quote':
				return array(
					'id' => 1042, 'number' => 'Q-001042', 'status' => 'sent', 'pricingMode' => 'on_request', 'pricesReleased' => true,
					'validUntil' => '2026-12-24', 'expired' => false, 'acceptable' => true, 'currency' => 'EUR', 'currencyId' => 1,
					'currencyRate' => '1.00000', 'customerReference' => 'PO-4471', 'costCenter' => 'Workshop 2',
					'buyerNote' => 'Delivery to the side entrance, please.', 'author' => self::buyer(), 'customer' => self::buyer(),
					'createdById' => null, 'handedOverFromId' => null, 'handedOverAt' => null, 'customerUndisclosed' => false,
					'salesPartnerId' => null, 'billingAddress' => self::address(), 'shippingAddress' => self::address(),
					'lines' => array(self::line()), 'total' => self::money('2800.00'), 'listTotal' => self::money('2800.00'),
					'discount' => self::netMoney('0.00'), 'discountByRate' => array(), 'discountPercent' => null, 'discountReason' => null,
					'taxes' => array(array('name' => 'VAT', 'rate' => '20.00', 'taxable' => '2800.00', 'amount' => '560.00', 'kind' => 'primary')),
					'taxPlace' => array('taxationCountry' => 'AT', 'deliveryCountry' => 'AT', 'oss' => false, 'exemptionId' => null, 'exemptionCertificate' => null),
					'partner' => null, 'deal' => null, 'approval' => null, 'storeApproval' => null, 'placedByAgent' => null,
					'orderId' => null, 'source' => 'native', 'releasedAt' => '2026-11-23T15:02:11Z', 'releasedById' => 4,
					'releasedBy' => 'Sam Seller', 'requestedAt' => '2026-11-22T08:30:00Z', 'revision' => 1, 'storeMessage' => null,
					'declinedAt' => null, 'declinedById' => null, 'createdAt' => '2026-11-22T08:30:00Z', 'updatedAt' => '2026-11-24T09:15:02Z',
				);

			case 'order':
				return array(
					'id' => 2051, 'number' => 'O-002051', 'status' => 'pending', 'paid' => false, 'paidAt' => null, 'currency' => 'EUR',
					'currencyId' => 1, 'currencyRate' => '1.00000', 'customerReference' => 'PO-4471', 'costCenter' => 'Workshop 2',
					'buyerNote' => 'Delivery to the side entrance, please.', 'author' => self::buyer(), 'customer' => self::buyer(),
					'createdById' => null, 'handedOverFromId' => null, 'handedOverAt' => null, 'approvedBy' => null,
					'customerUndisclosed' => false, 'salesPartnerId' => null, 'billingAddress' => self::address(),
					'shippingAddress' => self::address(), 'quoteId' => 1042, 'lines' => array(self::line()),
					'total' => self::money('2800.00'), 'listTotal' => self::money('2800.00'), 'discount' => self::netMoney('0.00'),
					'discountByRate' => array(), 'discountPercent' => null,
					'taxes' => array(array('name' => 'VAT', 'rate' => '20.00', 'taxable' => '2800.00', 'amount' => '560.00', 'kind' => 'primary')),
					'taxPlace' => array('taxationCountry' => 'AT', 'deliveryCountry' => 'AT', 'oss' => false, 'exemptionId' => null, 'exemptionCertificate' => null),
					'partner' => null, 'payment' => array('providerKey' => 'stripe', 'transactionId' => null), 'storeApproval' => null,
					'placedByAgent' => null, 'source' => 'native', 'createdAt' => '2026-11-24T09:15:02Z', 'updatedAt' => '2026-11-24T09:15:02Z',
				);

			case 'payment':
				return array(
					'id' => 3307, 'orderId' => 2051, 'providerKey' => 'stripe', 'providerId' => 2, 'status' => 'paid', 'amount' => '3360.00',
					'currency' => 'EUR', 'transactionId' => 'pi_3QexampleA1b2C3', 'createdAt' => '2026-11-24T09:12:40Z', 'updatedAt' => '2026-11-24T09:15:02Z',
				);

			case 'company':
				return array(
					'id' => 58, 'partyId' => 290, 'type' => 'direct_customer', 'status' => 'approved', 'name' => 'Example Workshops Ltd',
					'partnerCode' => null, 'email' => 'office@buyer.example.com', 'phone' => '+43 1 2345670', 'website' => 'https://buyer.example.com',
					'taxId' => 'ATU12345678', 'registrationNumber' => 'FN 123456a',
					'address' => array('line1' => 'Sample Street 12', 'line2' => null, 'postalCode' => '1010', 'city' => 'Vienna', 'countryCode' => 'AT'),
					'contact' => array('firstName' => 'Alex', 'lastName' => 'Example', 'role' => 'Purchasing'),
					'salesRegion' => null, 'customerGroupId' => 2, 'regionalManagerId' => null, 'pricingMode' => 'inherit',
					'mayPlaceOrders' => true, 'customerDisclosure' => 'inherit', 'employeeVisibility' => 'inherit',
					'preferredCurrencyId' => 1, 'preferredCurrency' => 'EUR',
					'commission' => array('override' => false, 'percent' => null), 'overage' => array('override' => false, 'percent' => null),
					'territoryIds' => array(), 'memberCount' => 3, 'applicationNote' => 'We equip school workshops in Lower Austria.',
					'decisionNote' => null, 'appliedAt' => '2026-11-20T10:04:00Z', 'decidedAt' => '2026-11-21T08:30:00Z',
					'createdAt' => '2026-11-21T08:30:00Z', 'updatedAt' => '2026-11-24T09:15:02Z',
				);

			case 'member':
				return array(
					'id' => 412, 'companyId' => 58, 'companyPartyId' => 290, 'partyId' => 311, 'person' => self::buyer(),
					'role' => 'buyer', 'partnerRole' => null, 'orderLimitNet' => '2000.00', 'orderLimitMonthNet' => '10000.00',
					'primary' => false, 'validFrom' => '2026-11-21T08:30:00Z', 'validTo' => null, 'suspendedAt' => null,
					'createdAt' => '2026-11-21T08:30:00Z', 'updatedAt' => '2026-11-24T09:15:02Z',
				);

			case 'account-request':
				return array(
					'id' => 77, 'requestType' => 'direct_customer', 'status' => 'pending', 'person' => self::buyer(),
					'companyAsTyped' => 'Example Workshops Ltd', 'companyInfo' => array('taxId' => 'ATU12345678', 'website' => 'https://buyer.example.com'),
					'companyId' => null, 'decisionNote' => null, 'decidedById' => null, 'requestedAt' => '2026-11-24T09:15:02Z',
					'decidedAt' => null, 'createdAt' => '2026-11-24T09:15:02Z', 'updatedAt' => '2026-11-24T09:15:02Z',
				);

			case 'agent-request':
				return array(
					'id' => 19, 'customerId' => 311, 'name' => 'Alex Example', 'email' => 'alex@buyer.example.com',
					'company' => 'Example Workshops Ltd', 'software' => 'Purchasing assistant', 'purpose' => 'Reorder spare parts for our workbenches.',
					'intent' => 'order', 'status' => 'pending', 'language' => 'en-GB', 'decisionNote' => null, 'decidedById' => null,
					'requestedAt' => '2026-11-24T09:15:02Z', 'decidedAt' => null,
				);

			case 'invitation':
				return array(
					'id' => 905, 'email' => 'robin@buyer.example.com', 'firstName' => 'Robin', 'lastName' => 'Sample', 'language' => 'en-GB',
					'kind' => 'direct_customer', 'companyId' => 58, 'role' => 'approver', 'note' => 'Robin approves the larger orders.',
					'status' => 'sent', 'invitedById' => 311, 'invitedByName' => 'Alex Example', 'timesSentAgain' => 0, 'customerId' => null,
					'existingAccount' => false, 'sentAt' => '2026-11-24T09:15:02Z', 'openedAt' => null, 'expiresAt' => '2026-12-08T09:15:02Z',
					'acceptedAt' => null, 'withdrawnAt' => null, 'createdAt' => '2026-11-24T09:15:02Z', 'updatedAt' => '2026-11-24T09:15:02Z',
				);

			case 'territory':
				return array('id' => 64, 'salesPartnerId' => 33, 'countryCode' => 'AT', 'regionCode' => 'AT-3', 'createdAt' => '2026-11-24T09:15:02Z', 'updatedAt' => '2026-11-24T09:15:02Z');

			case 'product':
				return array(
					'id' => 7, 'title' => 'Workbench', 'label' => 'workbench', 'sku' => 'WB-1400', 'published' => '1', 'baseprice' => 1400,
					'baseprice_recurring' => 0, 'baseweight' => 38.5, 'was_price' => 0, 'was_price_recurring' => 0, 'brand' => 'Example Works',
					'mpn' => 'EW-WB-1400', 'gtin' => '9001234567897', 'taxclass_id' => 1, 'taxclass_id_display_value' => 'Standard rate',
					'taxclass_recurring_id' => 1, 'taxclass_recurring_id_display_value' => 'Standard rate',
					'description' => 'A sturdy workbench, built to your measurements.', 'longdescription' => '<p>Steel or wooden frame, three surfaces, drawers on request.</p>',
					'bom_revision' => 12, 'bom_status' => 'active', 'dispatch_time' => 10, 'made_to_spec' => 1, 'order_unit' => 'piece',
					'partner_commission_percent' => null, 'partner_overage_percent' => null, 'product_list_ids' => array(2),
					'product_details_url' => 'https://shop.example.com/en/workbench', 'pricelabel' => 'Price', 'pricelabel_recurring' => '',
					'page_layout' => array('preset' => 'default'),
				);

			case 'part-source':
				return array(
					'id' => 3, 'title' => 'ERP item master (CSV)', 'source_key' => 'csv', 'is_active' => '1', 'ordering' => 10,
					'last_sync_at' => '2026-11-24 09:15:02', 'last_sync_status' => 'ok',
					'last_sync_message' => '1,240 parts seen, 3 created, 18 updated, 0 adopted, 1 obsoleted',
				);

			case 'checkout-order':
				return array(
					'id' => 1188, 'status' => 2, 'paid' => false, 'paidAt' => null, 'comment' => 'Delivery to the side entrance, please.',
					'storeId' => 1, 'customerId' => 311, 'currency' => 'EUR',
					'customer' => array(
						'billing' => array('company' => 'Example Workshops Ltd', 'firstName' => 'Alex', 'lastName' => 'Example', 'line1' => 'Sample Street 12', 'line2' => '', 'postalCode' => '1010', 'city' => 'Vienna', 'countryCode' => 'AT', 'email' => 'alex@buyer.example.com', 'phone' => '+43 1 2345678'),
						'shipping' => array('company' => 'Example Workshops Ltd', 'firstName' => 'Alex', 'lastName' => 'Example', 'line1' => 'Sample Street 12', 'line2' => '', 'postalCode' => '1010', 'city' => 'Vienna', 'countryCode' => 'AT', 'email' => 'alex@buyer.example.com', 'phone' => '+43 1 2345678'),
						'vatNumber' => 'ATU12345678', 'language' => 'en-GB',
					),
					'positions' => array(array('id' => 2240, 'productId' => 7, 'productTitle' => 'Workbench', 'sku' => 'WB-1400', 'quantity' => 2, 'priceNet' => '1400.00', 'lineNet' => '2800.00', 'weight' => 77)),
					'totalNet' => '2800.00', 'createdAt' => '2026-11-24T09:10:12Z',
				);

			case 'customer':
				return array(
					'id' => 311, 'billing_company_name' => 'Example Workshops Ltd', 'billing_first_name' => 'Alex', 'billing_last_name' => 'Example',
					'billing_salutation_id' => 1, 'billing_salutation_id_display_value' => 'Mx', 'billing_address_line_1' => 'Sample Street 12',
					'billing_address_line_2' => '', 'billing_postal_code' => '1010', 'billing_city' => 'Vienna', 'billing_city_id' => null,
					'billing_city_id_display_value' => null, 'billing_country_id' => 14, 'billing_state_id' => null, 'billing_county_id' => null,
					'billing_email' => 'alex@buyer.example.com', 'billing_phone' => '+43 1 2345678', 'shipping_same_as_billing' => '1',
					'shipping_company_name' => 'Example Workshops Ltd', 'shipping_first_name' => 'Alex', 'shipping_last_name' => 'Example',
					'shipping_salutation_id' => 1, 'shipping_salutation_id_display_value' => 'Mx', 'shipping_address_line_1' => 'Sample Street 12',
					'shipping_address_line_2' => '', 'shipping_postal_code' => '1010', 'shipping_city' => 'Vienna', 'shipping_city_id' => null,
					'shipping_city_id_display_value' => null, 'shipping_country_id' => 14, 'shipping_state_id' => null, 'shipping_county_id' => null,
					'shipping_email' => 'alex@buyer.example.com', 'shipping_phone' => '+43 1 2345678', 'vat_number' => 'ATU12345678',
					'group_id' => 1, 'group_id_display_value' => 'Default Group', 'language_tag' => 'en-GB', 'newsletter' => '0',
					'platform_user_id' => 405, 'is_temporary' => 0, 'preferred_currency_id' => null, 'timezone' => 'Europe/Vienna',
					'agent_use' => 'inherit', 'created' => '2026-11-24 09:15:02',
				);

			case 'machine-access':
				return array(
					'id' => 12, 'kind' => 'company', 'companyId' => 58, 'customerId' => 311, 'name' => 'Example Workshops purchasing',
					'software' => 'SAP Ariba', 'powers' => 'orders', 'authMethod' => 'client_secret', 'orderLimitNet' => '5000.00',
					'orderLimitMonthNet' => '20000.00', 'punchoutProtocol' => 'cxml', 'status' => 'pending', 'clientId' => null,
					'requestedAt' => '2026-11-24T09:15:02Z', 'activatedAt' => null, 'secretSetAt' => null, 'revokedAt' => null,
					'updatedAt' => '2026-11-24T09:15:02Z',
				);

			case 'chat-recommendation':
				return array(
					'id' => 145, 'title' => 'Say which worktop thickness carries how much load', 'stakeholder' => 'catalog', 'tag' => 'catalog',
					'body' => 'Visitors ask whether the 40 mm beech top carries an engine block. The product page gives no load figures.',
					'customer_question' => 'How much weight can the beech top take?', 'status' => 'open', 'severity' => 'medium',
					'effect' => 3, 'effort' => 1, 'ratio' => 3, 'occurrences' => 4, 'blocks_purchase' => '0', 'fix_complexity' => 'catalog-content',
					'root_cause' => 'missing-catalog-specs', 'assigned_to_id' => null, 'assigned_to_name' => '', 'created_by_id' => 4,
					'created_by_name' => 'Sam Seller', 'deadline' => null, 'dev_brief' => null, 'evidence_notes' => null,
					'status_note' => null, 'status_source' => 'manual', 'vendor_review' => null, 'vendor_reviewed_at' => null,
					'vendor_reviewed_by_name' => '', 'first_seen_at' => '2026-11-18 14:20:32', 'last_evidenced_at' => '2026-11-24 08:13:02',
					'last_reminded_at' => null, 'reopened_at' => null, 'status_changed_at' => '2026-11-24 09:15:02',
					'created_at' => '2026-11-24 09:15:02', 'updated_at' => '2026-11-24 09:15:02',
				);
		}

		return array();
	}
}
