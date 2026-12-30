---
sidebar_label: "Custom assistant tools"
description: "Give the AI assistants something to DO that CBX never shipped — work a quote, reserve dates, order against a project number — declared once and reached by both the on-site advisor and a customer's own MCP agent."
---

# Customization — Custom assistant tools (giving the assistants something to *do*)

How to **add your own tools to CBX's AI assistants**: one declaration, reached by the on-site chat
advisor *and* by a customer's own agent over MCP. Where
[product information sources](com_configbox_product_information_sources.md) teach the assistants what
your products **are**, this is how they learn what, in your store, can be **done**.

Read `com_configbox_customization_overview.md` first, and
[events & observers](com_configbox_events_and_observers.md) for the mechanism this hangs off. All paths
are relative to the component root `docroot/components/com_configbox/`.

---

## 1. Why this exists

Everything the assistants could do before this was **shopping**: read a product, set a selection, put a
line in a cart, open a configurator. That is the right vocabulary for a consumer shop and the wrong one
for a great many CBX installs, where the person in front of the configurator is a **sales agent**, a
**dealer**, or a **specifier**, and the thing they are working is not a cart.

A B2B store's agents work in quotes. A rental shop's visitors reserve dates. A trade supplier's
customers order against a project number. None of that is in ConfigBox, all of it is already built in
`data/customization/` as controllers, models and screens — and until this existed, none of it could be
reached from a conversation. So the assistant could advise expertly and then had to say "now go and do
it yourself", which is the one thing a conversation is better at than a screen.

This is also the honest alternative to the thing sites were otherwise driven to: prompting the model to
tell the visitor how to click through the screens. That gives you a tour guide. A tool gives you an
assistant.

## 2. One registry, two assistants

You declare a tool once. Two surfaces pick it up:

| Consumer | How it reaches the tool |
|---|---|
| The [chat advisor](../features/latest/ai-assistant.md) in the panel on the configurator, cart or a product list | Merged into the turn's tool list; called through `executeTool()` |
| An agent on the [agentic storefront](../features/latest/agentic-storefront.md) (MCP) | Merged into the storefront tools: listed by `tools/list`, called by `tools/call` |

That is deliberate, and it is the same argument the information sources make: these are the same
request arriving through different doors, and a store whose assistant can do something in the panel but
not through a customer's own client has two half-features and a drift problem. One declaration, two
consumers, no second place to keep the description up to date.

`surfaces` narrows it where the difference is real — a tool that needs a configuration in hand has no
business on a product list.

## 3. The declaration

One observer method answers with a list of tools:

```php
class ObserverRentalTools {

    function onConfigboxGetCustomTools() {

        return array(
            array(
                'name'        => 'shop_reserve_dates',
                'title'       => 'Reserved the rental dates',
                'description' => 'Hold this configuration for a date range. Call it once the visitor '
                                 .'has named both dates; it answers with the hold reference and the '
                                 .'page where they confirm it.',
                'schema'      => array(
                    'type'       => 'object',
                    'properties' => array(
                        'from' => array('type' => 'string', 'description' => 'First rental day, YYYY-MM-DD.'),
                        'to'   => array('type' => 'string', 'description' => 'Last rental day, YYYY-MM-DD.'),
                    ),
                    'required'   => array('from', 'to'),
                ),
                'writes'       => true,
                'surfaces'     => array('configurator', 'cart', 'mcp'),
                'requiresUser' => true,
                'available'    => array('MyRentalTools', 'mayReserve'),
                'callback'     => array('MyRentalTools', 'reserve'),
            ),
        );

    }

}
```

| Key | Required | Meaning |
|---|---|---|
| `name` | yes | `[a-z][a-z0-9_]{2,31}`. What the model types back and what every MCP client shows in its permission prompt. Prefix it with something of your own (`bc_`, `acme_`) — a clash with a ConfigBox tool name is dropped, not renamed. The 32-character cap is the advisor journal's `event_type` column. |
| `description` | yes | **The most important field here.** See §5. |
| `schema` | no | A JSON Schema object for the arguments. Defaults to "no arguments". `required` entries that name no property are dropped with a log line. |
| `callback` | yes | Any callable: `callback(array $args, array $context)`. See §4. |
| `title` | no | Human-readable label; defaults to the name. Shown to the customer in their [assistant activity log](../features/latest/agentic-storefront.md), so write it as something they would recognise ("Added a configuration to a quote"). |
| `writes` | no | `false` (default) = a read. `true` = it changes something: on MCP it then needs `shop:manage` **and** a customer-bound connection. |
| `destructive`, `idempotent`, `openWorld` | no | MCP annotations — what a host asks the person about before sending the call. Default: not destructive, not idempotent, closed world. |
| `surfaces` | no | Any of `configurator`, `cart`, `productlist`, `mcp`, `checkout`, `quoterequest`, `webmcp`. Defaults to the first four: the checkout and the quote request have to be named, because there is no configuration in hand there and what is said is personal; `webmcp` has to be named too, see [below](#the-assistant-in-the-visitors-browser-webmcp). |
| `requiresUser` | no | `true` withholds it from a guest, and over MCP from the shared public tier. |
| `available` | no | A callable `available(array $context)` → bool, asked **per request**: your store's own rule about who may use it. See §6. |

Register the observer the usual way —
[events & observers §4](com_configbox_events_and_observers.md) covers the `custom_observers/` folder
and its connector record. A file in `system_overrides/` that calls
`KenedoObserver::registerObserver()` itself also works, and is convenient when the tool is the only
reason the file exists.

## 4. The callback — what it gets, what it answers

```php
public static function reserve(array $args, array $context) { … }
```

`$context` describes the request:

| Key | Meaning |
|---|---|
| `surface` | `configurator`, `cart`, `productlist` or `mcp`. |
| `userId` | The acting customer. |
| `bound` | MCP only: whether `userId` is a real customer rather than the shared public user. |
| `productId` | The product in hand, where the surface has one. |
| `cartPositionId` | The configuration in hand, where the surface has one. |
| `conversationId` | Advisor only: the journal conversation, for a tool that wants to record against it. |

**The callback runs AS the acting customer.** `ConfigboxCustomToolsHelper` establishes that user for the
length of the call and restores the previous one afterwards, the way `ConfigboxCliHelper::runTask()`
does — so `ConfigboxUserHelper::getUserId()` and every model that reads it are correct, and one piece
of site code is right on both surfaces. On the website that user is the visitor anyway; over MCP there
is no session user at all until it is set, which is the case this saves you from. `available` runs the
same way, so an availability check written against the session user does not quietly ask about nobody.

Answer with an **array** (JSON-encoded for the model), a **string** (wrapped as `text`), or nothing (an
`ok`). Four keys are reserved:

| Key | What it does |
|---|---|
| `error` | A sentence the model may read out. Use it for a refusal the *visitor* caused ("that quote is not yours"); **throw** for a failure they did not. |
| `openUrl` | Take the visitor to this page. On the advisor surfaces — and only where the operator allows the assistant to drive the page — the panel navigates there once the reply is delivered. Everywhere else it comes back as `url` for the model to offer as a link. |
| `refreshConfiguration` | Advisor: re-render the configurator, exactly as after a selection. Set it whenever the tool changed selections, or the visitor is left looking at a page that no longer matches the server. |
| `configurationGone` | Advisor: the cart position this conversation is about has been consumed. The panel stops grounding the transcript in it, and the cart page re-renders — unless the tool is also navigating away, in which case the navigation wins. |

The last three are ignored over MCP, where there is no page to act on.

**Refuse, don't throw, when the visitor can fix it.** An `error` keeps the conversation going: the model
reads the sentence and asks the next question. A thrown exception is logged with its stack, reported to
the model as "could not be completed", and recorded as a refusal in the customer's activity log — which
is what you want for a real failure and not for "pick one of these three stages".

## 5. The description is the API

The model decides whether to call your tool from the **description and the argument descriptions**,
and nothing else. There is no documentation page it can consult, and it cannot try the tool to find out
what it does. So write them for the model:

- **Say when to call it, in the visitor's words, not yours.** "Call it when they say to add it, put it
  on, or quote it" beats "adds a line item to a quote".
- **Say when NOT to call it.** This is the half everyone leaves out, and it is where the expensive
  mistakes live. `'...and only then; agreement with your advice is not an instruction to add
  anything.'`
- **Name the tool that comes first** when one does ("pass the quote_id from `bc_list_my_quotes`"). A
  model that has to guess an id will guess one.
- **Say what is irreversible**, in the description and not only in the result. "The configuration is
  MOVED: it leaves the cart and becomes a line on the quote, so this is the last thing you can do with
  it."
- **Put the vocabulary in the schema** where it is a closed set. An `enum` of your stage names means
  the model cannot invent a stage, and cannot skip asking which one the person wants.

Then add what the model should say next in the **result**, not in the prompt: a `note` on the way out
("that page opens right after your reply, so write the reply as the handover") steers the reply at the
one moment it matters and costs nothing on every other turn.

## 6. What core enforces, and what is yours

Core enforces the things that are the same in every store:

- **The MCP scope.** `writes` picks `shop:view` or `shop:manage`. A write tool also requires
  a **customer-bound** connection — the anonymous public tier shares one user, so it is refused by
  name, not merely withheld from the listing.
- **`requiresUser`**, for a tool that is meaningless without a person.
- **The arguments.** A `required` argument that is missing or empty is refused before your callback
  runs.
- **The surface.** A tool called on a surface it does not name is refused with a sentence saying where
  it is offered.

Everything finer is yours, in `available`: which customer group, which platform user group, which
product, which contract. It is asked per request, as the acting customer, and a thrown check means
"no" (logged, tool withheld) rather than an error the visitor sees.

**There is no store setting that turns custom tools on, and that is on purpose.** A declaration is
already the opt-in: only your code can write one, and a site that deployed one meant to. The operator
switches that *do* apply are the advisor's own — a store that does not let the assistant drive the page
does not let your tool navigate either.

## 7. A bad declaration is skipped, not half-applied

Every validation failure **drops that one tool** and says why in the ConfigBox log, naming the
observer: a missing or unusable `name`, a missing `description`, a `callback` that is not callable, an
`available` that is not callable, no usable surface, a name a ConfigBox tool already uses, or a name
two observers both claim (first registration wins).

The reasoning is the information sources' reasoning: a tool nobody can see is a missing feature, and
a half-validated tool in an assistant's hands is a support case. **Read the log after deploying one**
— a silently absent tool looks exactly like a model that chose not to call it.

## 8. Worked example — an agent's quote tools

The use case this was built for. Beta-Calco's signed-in users are mostly sales agents, whose work is a
**quote**, not a cart. Three tools give the assistant that vocabulary:

```php
class ObserverBcQuoteTools {

    function onConfigboxGetCustomTools() {
        return array(
            array(
                'name'         => 'bc_list_my_quotes',
                'description'  => 'The agent\'s own open quotes, newest first … Call it BEFORE '
                                  .'bc_add_configuration_to_quote so the quote_id you pass is one '
                                  .'that exists.',
                'surfaces'     => array('configurator', 'cart', 'productlist', 'mcp'),
                'requiresUser' => true,
                'available'    => array(self::class, 'callerIsAgent'),
                'callback'     => array(self::class, 'listMyQuotes'),
            ),
            // bc_create_quote — writes, and its `stage` argument is an enum of the store's own
            // pipeline stages, so the model has to ask which one rather than pick one.
            // bc_add_configuration_to_quote — writes, and answers with `openUrl` for that quote's
            // page plus `configurationGone`, because the configuration has become a quote line.
        );
    }

    public static function callerIsAgent(array $context) {
        return BcHelper::userIsAgent((int) $context['userId']) === true;
    }

}
```

What the surfaces then do with the same three declarations:

- in the **panel**, an agent says *"put this on a new quote for the Hudson job"*; the assistant creates
  the quote, asks which stage, adds the configured luminaire, and the browser lands on that quote's own
  page — because the rest of the job (quantities, alternatives, sending it) lives there and not in the
  conversation;
- over **MCP**, the same agent's own client does it with `bc_create_quote` and
  `bc_add_configuration_to_quote`, taking the `cart_position_id` from `cbx_shop_start_configuration`
  and getting the quote's URL back as data.

The full implementation is in that site's
`data/customization/system_overrides/ObserverBcQuoteTools.php`.

## 9. What this is not

- **Not back-office tools.** These are *storefront* tools, run as a customer. Authoring the catalog
  stays with `helpers/mcp.php` and its admin operations, which answer to a different token area.
- **Not a place for long work.** You are inside an advisor turn: the visitor is waiting, and the reply
  has not been written yet. Nothing after the response can help you — `fastcgi_finish_request()` would
  end the turn's own response — so a tool that wants a slow third-party call should start it, say so,
  and let a scheduled pass finish it.
- **Not a way into the prompt.** A tool is an action, not context. Knowledge belongs in an
  [information source](com_configbox_product_information_sources.md), which is cached per
  conversation; a tool that only returns text pays for itself on every call.

## 10. Checking it works

1. **Is it declared?** `ConfigboxCustomToolsHelper::getAllTools()` returns every valid declaration,
   keyed by name — and the log names the ones it dropped.
2. **Is it offered?** `ConfigboxChatAdvisorHelper::getToolDefinitions($surface, $cartPositionId,
   $productId)` is public and needs no API key, so a test can assert the advisor's own list per
   surface, and per user — the quickest way to pin an `available` rule.
3. **Is it offered over MCP?** `ConfigboxStorefrontMcpHelper::setContext($userId, true)` then
   `getToolDefinitions()`; `ConfigboxMcpHelper::getToolScopes()` must hold its scope (a tool missing
   from that table is refused outright, by design).
4. **Does it run?** `ConfigboxStorefrontMcpHelper::run($name, $args)` is the whole MCP path including
   the gates, which makes it the cheapest end-to-end check — no transport, no model.
5. **Then ask for it in words.** Open the panel and say the thing a person would say. A tool that
   passes every check above and is never called has a description problem, not a code problem.

## The assistant in the visitor's browser (WebMCP)

*Experimental, from CBX 4.2, and only while the store has it switched on:* [WebMCP on the configurator page](../technical/cbx_webmcp.md).

**Add a tool.** Declare it as above and name the surface: `'surfaces' => array('webmcp')`, alone or with others. It is offered on the
configurator page; `$context['productId']` and `$context['cartPositionId']` say for what. With `writes` the visitor is asked before each call,
and reads your `title` there. `refreshConfiguration` updates the page and `openUrl` opens a page. Keep the description under 500
characters, each parameter's under 150, and the answer short.

**Change or remove one of CBX's tools.** Answer the event `onCbxWebMcpTools`:

```php
public function onCbxWebMcpTools(&$tools, $context) {
	// Not for this product
	if ($context['productId'] == 12) {
		unset($tools['cbx_add_to_cart']);
	}
	$tools['cbx_get_configuration']['description'] .= ' Sizes are in millimetres.';
}
```

`title`, `description` and `inputSchema` can be changed. The name and what a tool does to the configuration stay as they are, and a tool added
here is ignored: it would have nothing behind it. If your code throws an exception, the page offers no tools at all.

**In the page.** `document` gets `cbWebMcpToolsRegistered` (`detail.names`), `cbWebMcpToolsRemoved` and `cbWebMcpToolCalled`
(`detail.name`, `input`, `answer`). `cbWebMcpPageRefreshed` comes when a tool changed answers and the page is drawn again:
listen to it if you show the price or the picture outside the configurator, as Magento's product page does. The dialog is the template part `configuratorpage/dialogs_assistant`; keep the ids and classes in it. Its
texts, and the sentences in it (`WEBMCP_CONFIRM_…`), go through [language overrides](com_configbox_language_overrides.md).

## Related docs

- [Product information sources](com_configbox_product_information_sources.md) — the knowledge half of
  the same idea
- [Events & observers](com_configbox_events_and_observers.md) — the mechanism, and how to register one
- [The chat advisor](../technical/com_configbox_chat_advisor.md) — the panel's internals: the turn, the
  tool loop, the journal
- [The storefront MCP](../technical/com_configbox_storefront_mcp.md) — the agent-facing half: tokens,
  scopes, impersonation
