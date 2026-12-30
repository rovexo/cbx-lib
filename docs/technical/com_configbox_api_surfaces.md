# com_configbox — the four ways in

CBX can be driven from four directions. They look different, authenticate differently and are
documented separately — but below a certain line they are the same code, and knowing where that line
falls is most of what you need to reason about any of them.

This is the map. Each surface has its own detailed document; this one says which to read and why.

> A diagram of the same thing: **`com_configbox_api_wiring.html`** — open it in a browser. The AI
> surface has its own picture page, **`com_configbox_ai_surface.html`**: what MCP is, how a
> conversation runs, the two transports converging, and the scope grid.

---

## 1. The four surfaces

| Surface | Entry point | Who calls it | Authenticates with |
|---|---|---|---|
| **Browser (admin)** | `index.php?option=com_configbox&controller=admin*&task=…` | The admin UI's own JavaScript | Host session + `core.manage` + the screen's permission |
| **Browser (storefront)** | `/cbx-api/{controller}/{task}` | The storefront's JavaScript | Host session (public tasks) |
| **HTTP API** | `/cbx-api/v1/{entity}[/{id}]` | Any program, anywhere | Bearer token + `area:level` scopes |
| **MCP (back office)** | `configbox:mcp` over stdio, or `POST /cbx-api/mcp` | An AI assistant authoring or operating the store | stdio: the key in `CBX_KEY` · HTTP: the same keys as the HTTP API |
| **MCP (storefront)** | `POST /cbx-api/mcp` | **A customer's own** AI assistant, shopping | Bearer token carrying `shop:*` — obtained by the customer through OAuth 2.1 (`/cbx-api/oauth/*`, `src/Api/Controllers/OAuthController.php`), or minted by the store. Acts AS one customer; never holds back-office scopes |
| **Back-office assistant** | the panel in the admin (`controller=adminassistant`) | An administrator, asking the store's own AI assistant | Host session + `core.manage`; then the person's own permissions, narrowed by Settings › AI |
| **Chat advisor** | the storefront chat (`controller=chatadvisor`) | A visitor, asking the store's AI advisor | The visitor's session — it acts inside their own request |
| **CLI** | `configbox:*` commands | Deploys, cron, an operator | The key in `CBX_KEY`, else the server key |

More rows than directions: the browser arrives as an authenticated operator and as an anonymous
shopper, and each of those can bring an AI assistant along. The two assistants are not surfaces of
their own below the line — they are callers of the ones above it:

- **The back-office assistant** runs the back-office MCP tools in-process
  (`ConfigboxMcpHelper::executeTool()`, the same registry, scope gate and add-on check as an MCP
  client) as the administrator at the panel (`ConfigboxMcpBackOfficeHelper::setActingUser()`). It
  adds only `show_screen` (moves the admin's browser, writes nothing) and `attach_uploaded_file`
  (an upload, stored through the entity pipeline). See [the authoring assistant](com_configbox_authoring_assistant.md).
- **The chat advisor** changes a configuration or a cart through the storefront's own controller tasks
  (`ConfigboxCliHelper::runTask()` within the visitor's request), so it gets exactly what the visitor's
  clicks get. See [the chat advisor](com_configbox_chat_advisor.md).

> Deliberately off this map: `src/Store/Controllers/TestAutomationController.php`, the E2E suite's fixture-seeding
> surface. It authenticates per request with superuser credentials and exists only for test
> automation — not a way in that anything besides the suite may use. Release packages (4.0.1 and
> later) leave it out; on such an install `controller=testautomation` answers 404.

### Which to reach for

- **Integrating another system** — the HTTP API. It is the only surface designed to be called by
  something that is not on the same machine and not a browser.
- **Letting an assistant author a catalog or run the store** — MCP, over stdio or `POST /cbx-api/mcp`
  with a token; or the back-office assistant panel, which runs the same tools. Same pipeline,
  tool-shaped.
- **A deploy step, a migration, a scripted fix** — the CLI.
- **Building admin or storefront UI** — the controller tasks, through
  [`server.request()`](com_configbox_frontend_requests.md).

---

## 2. Where they converge

```
  browser (admin)      browser (storefront)      HTTP API         MCP          CLI
        │                      │                    │              │            │
   KenedoController      KenedoController    ConfigboxController  Configbox   Configbox
   ::store/delete/…      (public tasks)          Apiv1            McpHelper   CliHelper
        │                 ▲ chat advisor            │           ▲ back-office   │
        │                 │ (runTask)               │           │ assistant     │
        │                      │                    │              │            │
        └──────────────────────┴────────┬───────────┴──────────────┘            │
                                        │                                       │
                        ConfigboxEntityApiHelper                                │
                        · the entity registry                                   │
                        · runStorePipeline()  ←─────────────────────────────────┘
                                        │              (run-task reaches a controller)
                                   KenedoModel
                        prepareForStorage → isInsert → validateData → store → afterStore
```

**Everything below `ConfigboxEntityApiHelper` is shared code, not merely shared behaviour.** A fix to
storage semantics made there reaches every surface at once. If you find yourself making the same fix
twice, one of the two places is wrong.

**Everything above it is the surface's own business**, and legitimately differs: a form post has a
request to read, an API call has a JSON body, an MCP tool has an arguments map. What must not differ
is what happens to the resulting `$data` object.

**The same holds beyond plain records**, one shared function per kind of work, called by the screen and
by every API path alike:

| Work | The one implementation | Callers |
|---|---|---|
| A record's fields | `ConfigboxEntityApiHelper::runStorePipeline()` | admin save, REST, MCP entity tools, store-setup tools |
| Deciding an approval (requests, agent use, an agent's order, releasing or declining quote prices) | `ConfigboxApprovals::decide()` — a person acting; `decideAsAuthorisedCaller()` — a token | the Approvals and Commerce screens, `ConfigboxApiResourceActions` (REST and `cbx_change_commerce_record`), the storefront |
| Other Commerce actions | the domain service (`Commerce2QuoteService`, `ConfigboxInvitationHelper`, `ConfigboxCommerce2Territory`, …) through `ConfigboxApiResourceActions::run()` on the API side | screens, REST, MCP |
| A classic payment's state | `ConfigboxPaymentService::applyOutcome()` | the Payments screen, webhooks, polling, `cbx_change_payment` |
| Selection, cart, checkout | the runtime controller tasks | the storefront, the chat advisor and storefront MCP (`runTask`) |
| A calculation body | `ConfigboxCalculationAuthoringHelper::write()` | REST `body`, `cbx_set_calculation` — the one writer of a calculation as a whole |
| A generated image or 3D model | `ConfigboxVisualization` | the configurator, cart and checkout, the runtime API, the chat advisor and storefront MCP, `POST /v1/visualizations/{renderer}`, "Make an image" on the forms |

`ConfigboxApiResourceActions` passes the acting back-office user on (`$byUserId`, 0 for a token), so a
person acting through the assistant is asked the person's permissions exactly as on the screen.

The rule, stated once: **a surface may translate and may refuse; it may not re-implement.**

---

## 3. What each surface adds, and nothing more

| Surface | Adds |
|---|---|
| Browser (admin) | `core.manage` and the screen's permission, reads the form post, renders or answers JSON |
| Browser (storefront) | Session-scoped cart and configuration, no permission model |
| HTTP API | Bearer token and scope, HTTP status codes, RFC 9457 problem bodies |
| MCP | A narrower writable entity set, the permissions of the key (HTTP: the bearer key; stdio: `CBX_KEY`), prose errors instead of typed ones |
| Back-office assistant | `core.manage`, the person's permissions narrowed by Settings › AI (`AssistantLimit`), per-person checks in the tools, `show_screen` |
| CLI | Argument parsing, the permissions of `CBX_KEY` or the server key, exit codes |

---

## 4. Authorization, compared

This is the part most worth understanding, because the four models are genuinely different and the
differences are deliberate.

**Browser (admin)** — a task that is **back office** needs the host's `com_configbox.core.manage`, and
`KenedoController::execute()` asks before it runs anything, so a task that forgets its own
`isAuthorized()` line is not an open door. What counts as back office is
`KenedoController::requiresBackOfficeAccess($task)`: the `admin*` name by default, the generic record
tasks wherever a controller inherits them, and whatever a controller declares by overriding it (the
Commerce 2 screens do, under names that carry no prefix). See
[the controller doc §7](com_configbox_kenedo_controller.md). Then `TaskPermissionGate` asks for the permission of the screen
or task: [permissions](com_configbox_permissions.md) §3.

**Browser (storefront)** — no permission model. The cart and the configuration belong to the session,
and a foreign cart position answers `404` rather than `403`, because "it exists but is not yours" is
a way to count the store's carts.

**HTTP API** — a bearer token, checked before anything is read or written, with `area:level` permissions
(`Access\Permissions` — see [keys and permissions](com_configbox_api_tokens_and_scopes.md)). Insufficient scope is `403`, not `401`: the caller *is* authenticated and retrying with the
same credentials will never help. The `403` carries
`WWW-Authenticate: Bearer error="insufficient_scope", scope="…"` - on the REST surface, and on
`/cbx-api/mcp` for a tool call the token's scope does not cover (there with the
`resource_metadata` pointer, and with the tool error still in the JSON-RPC body).

**MCP** — **permissions, on every transport.** The tool's permission is checked against those of the key before anything runs.
Over HTTP that is the bearer key; over stdio the key in `CBX_KEY`, without which the server does not start. **The back-office
assistant** has the permissions of the person at the panel, narrowed by Settings › AI, and its tools ask the person again
where a screen would.

**CLI** — **a key.** Every command runs with the permissions of the key in `CBX_KEY`, or of the server key when none is given
(`CommandPermissions`). The server key is made at installation and may do everything until somebody narrows it. This is no
barrier against somebody who can edit the site's files; it says who did what and keeps a job to its own area.
`ConfigboxEntityApiHelper` contains no authorization: its callers authorize before they arrive.

> **The host's admin gate.** A console process has no signed-in host user, so it passes `core.manage`
> (`KenedoController::isAuthorized()`); the key decides instead. `--user` names the acting *customer*, not an admin.

---

## 5. The response contract

Every migrated surface answers the same two shapes, and the HTTP status carries the outcome — there
is no `success` field. See [the API contract](com_configbox_api_contract.md) for the argument.

- `2xx` → `{data, meta}`, as `application/json`
- `4xx`/`5xx` → RFC 9457 problem details, as `application/problem+json`

"Migrated" is doing a little work in that sentence: the checkout tasks still render pages, the
storefront's stock link tasks survive as deprecated JS-off fallbacks, and `getMissingSelections*`
keeps its bare array — [the contract's §8](com_configbox_api_contract.md) is the ledger of what is
done and what remains.

MCP is the exception, and only at its own boundary: a JSON-RPC tool result has no status code and no
field slot, so `ConfigboxMcpHelper::flattenForTool()` turns the typed exceptions back into prose.
The three types map the same way everywhere else:

| Thrown | Means | HTTP |
|---|---|---|
| `KenedoValidationException` | the caller's data was refused | 422 |
| `KenedoNotFoundException` | no such entity or record | 404 |
| `KenedoSystemException` | something broke on our side | 500 |

---

## 6. What is generated, and from where

One source describes every surface's data. A model's property definitions feed the type generator,
which writes the committed artifacts, from which the API description is assembled:

```
  models (getPropertyDefinitions, incl. apiTitle / apiDescription)
  + the Commerce resources (ConfigboxApiResources)
        │
   ConfigboxTypeGenerator
        ├── generated/records/read|write/*.php   PHP record stubs (IDE hover)
        ├── generated/schemas/read|write/         JSON Schema 2020-12, one per entity
        ├── generated/schemas/resources/          JSON Schema of the Commerce resources
        ├── generated/schemas/visualization/      JSON Schema of what an image endpoint gets and answers
        └── generated/js/records.d.ts, resources.d.ts   TypeScript declarations
                    │
        ConfigboxOpenApiHelper  (inlines the schemas)
                    ├── /cbx-api/v1/openapi.json
                    ├── /cbx-api/v1/postman.json
                    └── /cbx-api/v1/docs              (Swagger UI)
```

`configbox:generate-types` writes `generated/`, which **is committed** in the component (`--check`
verifies it). The OpenAPI document, the Postman collection and the HTML reference are **assembled
per request** from those schemas and are not part of the component; `configbox:api:export` writes
them as files for a store that wants them offline (the Joomla dev project keeps a snapshot in its
own `api-export/`). The MCP tools' answers are described separately, by
`ConfigboxMcpOutputSchemas`, and their reference pages are generated by `configbox:docs:reference`
(`docs/technical/reference/mcp/`). See [type generation](com_configbox_type_generation.md).

---

## 7. Where to read next

| You want | Read |
|---|---|
| To call the HTTP API | [com_configbox_entity_api.md](com_configbox_entity_api.md) |
| How the HTTP API is built | [com_configbox_http_api.md](com_configbox_http_api.md) |
| To run or extend the MCP server | [com_configbox_mcp_server.md](com_configbox_mcp_server.md) |
| How MCP is built | [com_configbox_mcp_server_internals.md](com_configbox_mcp_server_internals.md) |
| The CLI suite | [com_configbox_cli_commands.md](com_configbox_cli_commands.md) |
| Browser controller tasks, in detail | [com_configbox_mvc_tasks.md](com_configbox_mvc_tasks.md) |
| Calling them from JavaScript | [com_configbox_frontend_requests.md](com_configbox_frontend_requests.md) |
| The configurator/cart runtime calls | [com_configbox_runtime_api.md](com_configbox_runtime_api.md) |
| The back-office assistant | [com_configbox_authoring_assistant.md](com_configbox_authoring_assistant.md) |
| The storefront chat advisor | [com_configbox_chat_advisor.md](com_configbox_chat_advisor.md) |
| Every MCP tool, generated | [reference/mcp/README.md](reference/mcp/README.md) |
| The response contract | [com_configbox_api_contract.md](com_configbox_api_contract.md) |
| Where field descriptions come from | [com_configbox_type_generation.md](com_configbox_type_generation.md) |
