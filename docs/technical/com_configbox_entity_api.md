# com_configbox — the entity API

CRUD over the CBX catalog, over HTTP, authenticated with bearer tokens, described by OpenAPI
3.1 and the JSON Schemas the component already ships.

All paths below are relative to the component root (`components/com_configbox/`).

---

## 1. One registry, one pipeline, five surfaces

Read this section and you can predict what any surface does.

**Two things are shared, and both live in `helpers/entityapi.php` (`ConfigboxEntityApiHelper`):**

1. **The registry** — which entities exist, and which model each one is. Every model that returns a
   name from `getEntityName()` is in it. `ConfigboxTypeGenerator` walks the same answer when it
   writes `generated/records/read/*.php` and `generated/schemas/**`, so the entity list, the shipped
   schemas and the record stubs cannot disagree.
2. **The write pipeline** — `runStorePipeline()`: `prepareForStorage` → `isInsert` → `validateData`
   → `store` → purge. One place, one order, including the `isInsert` timing that decides whether a
   create reports itself as a create.

**Five surfaces sit on those two, and each adds only what is genuinely its own:**

| Surface | Where | What it adds, and nothing more |
|---|---|---|
| REST / HTTP | `controllers/apiv1.php` | bearer auth, status codes, RFC 9457 bodies |
| MCP / stdio | `helpers/mcp.php` | which entities are *writable*, `--read-only`, prose errors |
| Admin UI | `KenedoController::store()` / `delete()` | `core.manage`, reads the form post, renders |
| CLI | `configbox:run-task` → the same controller | argument parsing, exit codes |
| in-process | customizations, migrations | nothing — they call the helper directly |

**The rule that keeps it one system:** a surface may *translate* (a status, a message, an argument)
and may *refuse* (auth, a policy). It may **not** re-implement the registry or the pipeline. If a
surface needs behaviour they lack, the behaviour belongs in them, once.

### What legitimately differs, and what must not

The only honest difference between surfaces is **how a `$data` object is obtained**: a form post has
a request to read, an API call has a JSON body, an MCP tool has an arguments map. That difference
sits *above* `runStorePipeline()`. Everything below it is identical by construction, not by
agreement — which is the point, because agreement drifts and construction cannot.

So: **a fix to storage behaviour goes in `ConfigboxEntityApiHelper` and every surface gets it.** If
you find yourself fixing the same thing twice, one of the two places is wrong.

### The hooks, and which one actually runs

There are two `afterStore` hooks and it is worth knowing which is which:

- `KenedoModel::afterStore($id, $wasInsert)` — **the one that does work.** `store()` calls it inside
  the pipeline, so *every* surface gets it. The calculations model uses it to wipe the other calc
  types; that behaviour is therefore identical over HTTP, MCP and the admin form.
- `KenedoController::afterStore($success)` — empty in the base class and overridden by nothing in
  the component. A controller-only hook, and not where per-entity logic belongs.

### Why authorization is not in the shared layer

Because the stdio MCP server deliberately has none — its trust boundary is *shell access to the
site*, the same as every `configbox:*` command. A check inside the shared class would break that
caller while adding nothing to the others, each of which authenticates before it ever gets there:
the REST controller by bearer token, the admin controller by `core.manage`. **Authorization belongs
to the surface.**

### Nothing in the shared core is MCP-shaped

The code was extracted from the MCP helper — that is simply where a generic pipeline had been
written first — and its dependencies were renamed to match. The rule authoring vocabulary is
`ConfigboxRuleAuthoringHelper` (`helpers/ruleauthoring.php`); `ConfigboxMcpRulesHelper` survives only
as a deprecated alias. A shared core calling into something MCP-named is a dependency pointing the
wrong way, and it makes one system look like two.

### The two forms of every method

Each public CRUD method comes in a name-taking and a model-taking form:

```
getMany($entity, …)                 resolves the name against the registry, then calls ↓
getManyForModel($model, $entity, …) the actual work
```

That is a resolver over a core, not two implementations. The name-taking form serves callers that
speak entity names (REST, MCP). The model-taking form serves callers that already hold a model and
may have no registry entry at all — `KenedoController` works for *every* model in the component,
including the many that never opted into type generation.

---

## 2. The endpoints

```
GET    /cbx-api/v1/                          what this store exposes
GET    /cbx-api/v1/openapi.json              the OpenAPI 3.1 document (public)
GET    /cbx-api/v1/docs                      Swagger UI over it (public)
GET    /cbx-api/v1/schemas/read/product.json the committed read schema
GET    /cbx-api/v1/schemas/list/product.json one row of the list
GET    /cbx-api/v1/schemas/write/product.json the committed write schema
GET    /cbx-api/v1/schemas/visualization/request.json what an image endpoint gets (response.json: what it answers)
GET    /cbx-api/v1/visualizations            the store's own image renderers
POST   /cbx-api/v1/visualizations/{renderer} an image or 3D model of a set of selections

GET    /cbx-api/v1/{entity}                  a page of records
POST   /cbx-api/v1/{entity}                  create                     -> 201
GET    /cbx-api/v1/{entity}/{id}             one record
PATCH  /cbx-api/v1/{entity}/{id}             change some fields         -> 200
DELETE /cbx-api/v1/{entity}/{id}             delete                     -> 200
```

`{entity}` is any name in `GET /cbx-api/v1/` — the same registry `configbox:generate-types` walks, so
the entity list and the shipped schemas cannot disagree.

**Three schemas per entity**, and the distinction matters when reading the OpenAPI document:

| Schema | Describes |
|---|---|
| `<Entity>Read` | one **full** record, as `GET /{entity}/{id}` returns it |
| `<Entity>Write` | what a `POST` or `PATCH` may send — appears under `requestBody`, not `parameters` |
| `<Entity>ListRow` | one row of `GET /{entity}` — the **listing columns only**, not the full record |

A collection read deliberately returns less than a single read: a full record carries every joined and
derived column, which is a lot of bytes for a caller deciding what to read next. `ListRow` is the
committed `generated/schemas/list/<entity>.json`, made by the generator from the same listing
definitions (`positionList`) the runtime's `getPropertiesForListing()` reads, every column required and
described exactly as in the read schema — and `specs/api/api-description.spec.ts` asserts every
`ListRow` against a real response. (Until 2026-12-21 it was assembled per request and named the
columns without requiring them.)

Both read schemas describe what is served, nulls and all: a field from a side table, an optional
translatable and a column with old NULL rows are nullable; a choice field's `enum` is in the type the
column arrives in (`"1"` on a varchar column, `1` on an int column); a rule field is the authoring
form (`RuleAuthoring`), null, or `{raw, reason}` for a rule that form cannot express.

**Record ids are JSON numbers, wherever they appear** (since 2026-12-22). An int column is an
integer and a decimal column a number - the record's own (`id`, `page_id`) and the ones a join
carries over from the parent chain (`joinedby_page_id_to_pages_product_id`, cast like the parent's
own read casts the column; `KenedoProperty::getSelectCasts()`). A multiselect's ids
(`product_list_ids`, `country_ids`) are an array of integers. What stays a string: text, a flag on a
varchar column (`"1"`/`"0"`, also when joined), every `*_display_value`, language tags
(`active_languages`), and the external identifiers that are text by nature (`tax_id`, `external_id`,
`transaction_id`, `youtube_id`, …).

**`PUT` is deliberately absent.** It means "replace the resource with this representation", and this
API cannot honour that: the storage pipeline fills unsupplied fields from the stored record, so a PUT
would behave exactly like a PATCH while promising something stronger. It answers `405` and says so.

### Not every entity supports every operation

An entity's model declares what makes sense for it — `KenedoModel::getApiOperations()`, the full
`list/read/create/update/delete` set by default. The **singletons** are why the declaration exists:
`settings` and `store` are one-row entities seeded at install, so they narrow to
`list, read, update` — a second settings row or a deleted store record is not a permission problem
but a request that cannot mean anything. The shared layer refuses a withheld operation with `422`
naming the supported set (HTTP and MCP identically), and the OpenAPI document reads the same
declaration, so it never advertises an operation that would only ever refuse.

### Sensitive fields never come back

A property declared `'apiSensitive' => true` (the licence key, the AI providers' API keys, a payment
provider's credentials) is **writable but never returned**: the shared projection strips it from
every read and the read schema marks it `writeOnly: true`. Send it, and the response — like every
later read — simply does not carry the field. See
`com_configbox_property_definition_settings.md` §10.

### Request bodies

**The `Content-Type` decides how a write body is read**, not whether it happens to parse:

- `application/json` (or no content type with a JSON body) — a JSON object of field name => value.
- `application/x-www-form-urlencoded` / `multipart/form-data` — ordinary form fields. Works on every
  method, not just POST: PHP fills `$_POST` for POST alone, so the other methods are parsed out of
  the raw body.

Anything else with a non-JSON body is a `422` that says which two content types work.

`X-HTTP-Method-Override` is honoured **on POST only**, for proxies and clients that cannot send PATCH
or DELETE. Honouring it on a GET would let a plain link, an `<img>` or a browser prefetch delete a
record.

**Query parameters** on a collection read: `limit`, `offset`, `languageTag`, and `filter[name]=value`.
`limit` defaults to **50** with a hard ceiling of **200** — asking for more is **clamped, not
refused**, so a greedy client gets a page rather than an error. Filters are namespaced under
`filter` so one can never collide with a reserved parameter, now or when a new one is added.

`languageTag`, not `language`: on the **site** application Joomla's language filter consumes a request
variable called `language` before the component sees it, so `language=de-DE` silently yielded the
default language.

### Multilingual sites redirect

On a site with the language filter on, `/cbx-api/v1/…` answers `301` to `/en/cbx-api/v1/…`. That is
pre-existing behaviour for every `/cbx-api/` route, not specific to this API. Clients should follow
redirects, or address the prefixed URL directly — **and a client that writes must use the prefixed
URL**.

Not for the reason you would expect: Joomla's language filter exempts `POST`, so a create is never
redirected. `PATCH`, `PUT` and `DELETE` are. A client that follows the `301` may re-issue it as a
`GET` — the historical behaviour RFC 9110 still permits — and then an update answers `200` with an
unchanged record and nothing reports a failure.

---

## 3. What a response looks like

The **HTTP status carries the outcome**; there is no `success` field. See §2 of
`com_configbox_api_contract.md` for the argument.

Success — `application/json`. A single-record read:

```json
{
  "data": { "entity": "product", "id": 25, "record": { "…": "…" } }
}
```

A collection read:

```json
{
  "data": { "entity": "product", "records": [ { "…": "…" } ], "fields": [ { "…": "…" } ] },
  "meta": { "total": 97, "offset": 0, "limit": 50, "returned": 50 }
}
```

`records` carries `ListRow` rows (§2); `fields` is the listing-column metadata — name, label and
type per column — so a client can render the rows as a table without fetching the schema. The
paging counts describe the *response*, which is why they ride in `meta`.

Failure — `application/problem+json`, RFC 9457:

```json
{
  "type": "https://www.cbx-configurator.com/api/errors/validation-failed",
  "title": "Validation failed",
  "status": 422,
  "code": "VALIDATION_FAILED",
  "detail": "Field Title cannot be empty.",
  "errors": [ { "code": "VALIDATION_FAILED", "message": "Field Title cannot be empty." } ],
  "validationIssues": [ { "field": "title", "code": "INVALID", "message": "Field Title cannot be empty." } ]
}
```

**Branch on `code`, never on `detail`.** Codes are stable and never translated; `detail` is prose that
may change with a language string edit.

| Status | `code` | When |
|---|---|---|
| `200` | — | read, update, delete |
| `201` | — | create |
| `401` | `AUTHENTICATION_REQUIRED` | no token sent at all — carries `WWW-Authenticate` |
| `401` | `AUTHENTICATION_FAILED` | a token that does not verify: mistyped, unknown, revoked or expired — one code for all of them, deliberately (§5) |
| `403` | `INSUFFICIENT_SCOPE` | valid token, wrong scope — the message names the exact scope needed, e.g. `This token does not carry the "orders:read" scope.` Retrying with the same credentials will never help |
| `404` | `NOT_FOUND` | no such entity, record or endpoint |
| `405` | `METHOD_NOT_ALLOWED` | wrong method — carries `Allow` |
| `422` | `VALIDATION_FAILED` | the data was refused; `validationIssues` names the fields |
| `500` | `INTERNAL_ERROR` | something broke; the detail is in the store's log under the identifier in the message |

The three typed exceptions map straight onto this: `KenedoValidationException` → 422,
`KenedoNotFoundException` → 404, `KenedoSystemException` → 500. A surface that wants a different
status is translating, which is allowed; a surface that wants different *behaviour* is not.

---

## 4. Records and translations

Records cross the wire **flat**: one key per translatable field per active language,
underscore-separated — the same keys the model hydrates and the admin form inputs post. (An
earlier revision nested translations under their field; flat won — see §5 of the API contract.)

```json
{ "id": 1, "sku": "CBX-0001", "title_en_GB": "Workbench", "title_de_DE": "Werkbank" }
```

**Every surface, not just this one.** The record shape is settled inside
`ConfigboxEntityApiHelper`, so HTTP, MCP and the CLI return the same shape from a single-record
read *and* from a list — one field never has two shapes decided by which call you made.

**Language keys are underscored** (`title_en_GB`, never a dash), matching the record keys and the
admin form inputs — one derivation (`KenedoLanguageHelper::getTagKey()`) produces all of them, so
none can drift.

**A single read carries the plain key and every language.** `title` holds the text for the language
the read asked for (`?language=de-DE`, else the store default); `title_en_GB` and `title_de_DE` carry
all of them. A **collection** read is projected down to the listing columns, so it carries the plain
`title` only — ask for the record when you want every language.

**Writes take the flat key**: `{"title_en_GB": "…"}`. The nested `{"title": {"en_GB": "…"}}` form is
**refused with 422**, naming the field and the key to use instead — it was accepted once, and letting
it pass silently is how the shape kept coming back.

**A create must supply every active language** for a required translatable field. That is the model's
own validation, not an API rule: sending only `en_GB` on a two-language store fails with "Field Title
cannot be empty". A **PATCH** has no such requirement — unsent languages keep their stored text.

**Unknown fields are refused, not ignored.** A silently dropped field is the worst available outcome:
the caller is told `200`, believes it set something, and the store disagrees.

### Platform-dependent fields

ConfigBox runs on Joomla, WordPress, Magento 2 and standalone from **one** codebase and **one** set
of migrations. A few dozen fields only mean something on some of those hosts — a product's
`baseprice` is the clearest case, because on Magento the *Magento* product owns the price.

Such a field is **present on every platform**: same column, same schema, readable and writable
through this API wherever you are. What varies is only whether the host has the concept:

| | on a platform where it applies | elsewhere |
|---|---|---|
| stored / readable / writable | yes | yes |
| shown in the admin form | yes | **no** |
| can be `required` | yes | **no** — `platforms` overrides `required` |
| read by the application | yes | **no** — nothing consumes it |

So writing `baseprice` on Magento succeeds and the value round-trips; it simply does not price
anything. That is deliberate: one shape everywhere means a client, a generated type and a schema
never disagree about which fields exist, and a value written on the wrong host is inert rather than
rejected.

**One exception to "identical everywhere": what a NEW record starts with.** A few fields start a
freshly created record at a different value on a host where they do not apply — a product's
`page_nav_block_on_missing_selections` declares `2` ("use the global setting") but starts at `0` on Magento, where
the product form does not offer it. Only the *starting* value differs; the column, its DB-level default and
every existing row are identical everywhere. Such a field carries `x-configbox-platform-defaults`
beside its `default`. **It only matters if you omit the field** — send a value and that value is
what you get, on every host.

**How to tell.** Every platform-dependent field carries `x-configbox-platforms` in the generated
schemas — **read and write both** — listing the hosts it applies to, and says the same thing in its
`description` so a reader who ignores extension keys is still told. `cbx_describe_entity` returns
both.

```json
"baseprice": {
  "type": "number",
  "description": "Base price — … Platform-dependent: this field only applies on joomla, wordpress, standalone. It is stored and writable on every platform, but elsewhere it is hidden in the admin form, never required, and nothing reads it.",
  "x-configbox-platforms": ["joomla", "wordpress", "standalone"]
},
"page_nav_block_on_missing_selections": {
  "default": "2",
  "x-configbox-platforms": ["joomla", "wordpress", "standalone"],
  "x-configbox-platform-defaults": {"magento2": 0}
}
```

A field that is genuinely **not writable** through the API is a different thing and is reported
separately — see `unsupportedFields` in `cbx_describe_entity` (an image needs a multipart upload;
child entries are stored through their own entity). Platform-dependence never puts a field there.
A value sent for such a field is refused with a 422 that names the field and the reason, and so is a value outside a
field's fixed choices; until 4.0.1 both were answered with success and dropped on a create. Sending back the value that
is stored is accepted. A property type of your own that fills its column itself returns the reason from
`getUnwritableReason()`; the description and the refusal both use it.

---

## 5. Authentication

Bearer tokens, RFC 6750. **Every endpoint needs one**, including discovery and the schemas — they
describe the store's field structure, languages and entity list, which is business configuration, and
every legitimate client already holds a token. What a token may do is its **scopes**, each
`<area>:<level>` — the reference for the areas, the rules, the presets and where tokens are
minted is `com_configbox_api_tokens_and_scopes.md`; this section covers what the REST surface does
with them.

```
Authorization: Bearer cbx_7_YvH_W6rwY11RumAsUWlq8Hd7tCpuEt1ARPIsFlXZyBs
```

Mint, list and revoke with `configbox:token:*` (see §1.10 of `com_configbox_cli_commands.md`) or
through the **API Keys** admin screen (`controller=adminapitokens`, since 2026-08) — same helper
underneath, same show-once semantics; the screen's store task returns the cleartext in its JSON
payload so a headless admin client can mint too.

**The format is `cbx_<id>_<secret>`** and each part earns its place: the `id` makes verification an
indexed primary-key read instead of a table scan; the `cbx_` prefix is what lets a secret scanner
recognise a leaked token, where a bare random string looks like nothing.

**Only the SHA-256 is stored.** The token is displayed once, at mint time, and nothing can show it
again. SHA-256 rather than a slow KDF is deliberate: these are 32 CSPRNG bytes with no structure to
guess, so there is no dictionary and no offline attack a salt would frustrate — while a bcrypt round
would run on *every API request*. Comparison is `hash_equals()`, so the check does not leak how much
of a guess was right.

**A scope is `<area>:<level>`.** The back-office areas — `catalog`, `store`, `customers`, `orders`,
`conversations`, `code`, `system`, `access`, `materials` (`ConfigboxApiTokenHelper::getAreas()`, which
also lists the party areas `storefront`, `account`, `partner`) — each entity belongs to exactly one
(`ConfigboxApiTokenHelper::getEntityAreas()`, or a customization model's own `getApiArea()`
override), and each request needs the entity's area at the request's level: `GET` needs `<area>:read`,
`POST`/`PATCH`/`DELETE` need `<area>:write`. Within an area `write` implies `read` — a token minted
`catalog:write` can also `GET` the catalog — but nothing carries across areas: an `orders:write` token
cannot touch `product`, and a `catalog:write` token cannot touch `sales-order`. Every token also reads
`store` regardless of its grant (settings, currencies, tax classes, geography — the vocabulary every
other area is expressed in), which is safe only because credential-bearing fields are `apiSensitive`
and never returned (§2 above, "Sensitive fields never come back"). Grant the
narrowest area:level that works; `configbox:token:mint --preset` bundles the common combinations.

Every authentication failure answers **the same body**, whether the token was malformed, unknown,
wrong, revoked or expired. Distinguishing them tells a prober which half of a guess was right.

**Apache note.** The `Authorization` header does not reach PHP unless `CGIPassAuth` is on or a rewrite
copies it — and where a rewrite does it, the value arrives as `REDIRECT_HTTP_AUTHORIZATION`. The
controller reads both names and falls back to `apache_request_headers()`, so a stock Apache does not
silently refuse every token.

### Operational notes

- **There is no rate limiting.** Stated explicitly rather than left to be discovered: nothing at
  this layer throttles a caller. If a store needs one, it belongs in front — the web server or a
  proxy — not in the component.
- **Tokens can expire.** `mint()` takes an optional expiry (`configbox:token:mint --expires`), and
  `hasExpired()` is checked on every verification — an expired token fails like a revoked one, with
  the same body.
- **Last use is tracked.** Every authenticated request stamps the token row (`touch()`), so
  `configbox:token:list` can show which tokens are alive and which have been dead weight for months.
- **No CORS headers are set.** A browser-based cross-origin client cannot call this API — the
  preflight fails and the response carries no `Access-Control-Allow-*`. That is the stance, not a
  gap: the audience is server-side callers, and a bearer token has no business living in a
  browser.

---

## 6. Discovery

`GET /cbx-api/v1/openapi.json` returns an **OpenAPI 3.1** document built per request.

**3.1 and not 3.0**, because 3.1 uses JSON Schema 2020-12 unchanged — which is exactly what
`generated/schemas/` contains. The schemas drop in by `$ref` to the URLs the API itself serves, so
there is one copy of each. Targeting 3.0 would mean converting every schema on the way out into a
dialect that only resembles JSON Schema (`nullable: true`, no `$id`), lossily, per request, with
nobody validating the output — and the document would then describe an API subtly different from the
one the schemas describe.

**Assembled per request, not committed**, because the entity list, the active languages and the base
URL are properties of the *store*, not of the codebase; a committed document would describe whichever
store generated it. The schemas it points at *are* committed, and are served from disk rather than
regenerated, so a client validates against the same artifact that shipped.

**Both document endpoints answer bare — the ONE deliberate exception to the `data` envelope.** An
OpenAPI document and a JSON Schema each have their own root-level contract (`openapi: "3.1"`,
`$schema`/`$id`), and their consumers are other people's tools: an importer pointed at
`/openapi.json`, a validator dereferencing a schema URL as a `$ref`. None of them unwrap an
envelope, so a wrapped document is a document these URLs might as well not serve — which was
precisely the state until 2026-07-31. The schemas answer with their own media type,
`application/schema+json`. Failures on either endpoint are problem+json like everywhere else: a
problem document is not the resource, so the contract applies to it unchanged. The index
(`GET /cbx-api/v1/`) stays enveloped — it is ours, read by clients that speak this API.

**The description is public; the index needs a token (since 3.8.78).** `/openapi.json`,
`/schemas/...` and the Swagger UI page `/docs` answer without a token: they describe every entity in
the registry, the same for every caller, structure and never data - one artifact per install, not a
per-token view. Publishing the document without the schemas its shapes come from would only break a
validator following a `$ref`, so both are public. Their texts are written for the public: no table
names, paths, hosts, staff or demo data, and no security internals beyond what a client needs. The
index `/` still needs any valid token and is filtered — `buildIndex()` skips any entity whose area
the caller's token cannot read, so `GET /cbx-api/v1/` never lists a `collectionUrl` that would
answer `403`.

The `/docs` page serves Swagger UI from the component itself: `swagger-ui-dist`
(`ConfigboxOpenApiHelper::SWAGGER_UI_VERSION`) is vendored under
`assets/kenedo/external/swagger-ui-dist-<version>/`, whose README names the source, the verified
tarball hash and how to update. The page makes no third-party request, so it also works on an install
without internet access. "Authorize" takes an API key for "Try it out"; the key stays in the browser tab.

---

## 7. Worked example

```bash
TOKEN=$(php cli/joomla.php configbox:token:mint "importer" --preset=author | tail -1)
B=https://example.com/en/cbx-api/v1

curl -sH "Authorization: Bearer $TOKEN" "$B/"                    # what exists
curl -sH "Authorization: Bearer $TOKEN" "$B/product?limit=5"     # a page

curl -s -X POST -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"page_id":1,"title_en_GB":"Colour","title_de_DE":"Farbe","question_type":"textbox"}' \
  "$B/question"                                                  # 201

curl -s -X PATCH -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"internal_name":"colour"}' "$B/question/123"               # 200, title untouched

curl -s -X DELETE -H "Authorization: Bearer $TOKEN" "$B/question/123"
```

---

## 7a. Keys customers make themselves

An API key a customer or sales partner made in their account (`kind = 'customer'`) is refused on
every entity path with `403 CUSTOMER_KEY_NOT_ALLOWED`, whatever it holds; it reads `/v1/my` instead.
See `com_configbox_api_tokens_and_scopes.md` §13.

## 7b. Calculation bodies — formula, matrix with cells, code

A calculation record carries its body in the `body` field, keyed by its `type`. It is one field of
the record, so a create makes a complete, pricing calculation in **one request and one
transaction**: a refused body (a question of another product, a cell coordinate that is not an
answer of its axis question, code that does not parse) refuses the whole request with 422 and stores
nothing. The vocabulary is the one `cbx_set_calculation` speaks over MCP — one implementation,
`ConfigboxCalculationAuthoringHelper` (`helpers/calculationauthoring.php`), declared on the model by
the property type `KenedoPropertyCalculationbody`, so the JSON schemas, the TypeScript types, the
OpenAPI document, the API reference and the Postman collection all describe it.

**A matrix with its cells** — rows are a choice question (a coordinate is one of its answer ids),
columns a number the customer types (a coordinate is a threshold; `nextHigher` picks the next one up):

```bash
curl -s -X POST -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' "$B/calculation" -d '{
  "name": "Frame price", "product_id": 7, "type": "matrix",
  "body": {"matrix": {
    "rows": {"question": 11}, "columns": {"question": 12}, "lookup": "nextHigher",
    "cells": [
      {"row": 501, "column": 100, "value": 10}, {"row": 501, "column": 200, "value": 20},
      {"row": 502, "column": 100, "value": 30}, {"row": 502, "column": 200, "value": 60}
    ]}}}'
```

```json
{"data": {"entity": "calculation", "id": 88, "record": {
  "id": 88, "name": "Frame price", "product_id": 7, "type": "matrix",
  "body": {"matrix": {
    "rows": {"question": 11}, "columns": {"question": 12}, "lookup": "nextHigher",
    "round": 1, "multiplicator": 1, "quantityQuestion": null, "multiplierCalculation": null,
    "cells": [{"row": 501, "column": 100, "value": "10.0000"}, "…"]}}}}}
```

| Matrix key | Meaning | Left out |
|---|---|---|
| `rows`, `columns` | `{"question": id}`, `{"calculation": id}` or `null` (no axis — coordinate 0) | keeps the stored axis |
| `lookup` | `exact`, `nextHigher`, `nextLower`; the last two need a value axis | stored, else `nextHigher` |
| `round` | whole-number step the value is rounded to before an `exact` lookup | stored, else 1 |
| `multiplicator` | fixed factor on the result | stored, else 1 |
| `quantityQuestion`, `multiplierCalculation` | a typed number / a calculation that multiplies the result; `null` clears | keeps the stored one |
| `cells` | `[{row, column, value}]`; `[]` clears the table | keeps the stored cells |

A matched cell of 0 counts as "no price" in the engine — the lookup moves on. Refusals name the
cell: `body.matrix.cells[2].row`, `body.matrix.cells[2].value`.

**A formula** — `{"body": {"formula": {"terms": [{"question": 12}, {"operator": "*"}, {"number": "0.5"},
{"operator": "+"}, {"calculation": 88}]}}}`. Terms: `number`, `operator`, `question` (with `field`,
`answerId`, `fallback`), `calculation`, `customerGroup`, `function` with `parameters`, `group`
(brackets), or a custom `term`. `GET /cbx-api/v1/…` does not describe the functions and fields a
product offers; `cbx_describe_calculations` over MCP does. A whole number reads back as a number,
a decimal as a string.

**Code** — `{"body": {"code": {"code": " A * 2 ", "questions": {"a": 12}}}}`. PHP the engine evaluates
as one expression, so it needs **`code:write`** on top of `catalog:write` (403 `INSUFFICIENT_SCOPE`
otherwise, before anything is stored).

**Changing the type** with a body in the same request replaces the old body; changing it without one
leaves the calculation without a body (`body: null`) until one is sent.

`calculation-matrix` and `calculation-code` stay readable as rows but are **read-only** since
3.8.160: the matrix row's create and update answered 500 (the cell store read a form field the API
never sends), and a PATCH of a code row wrote PHP with `catalog:write` alone.

---

## 7a. Companies and sales partners

Five entities carry the company side of Commerce. All are in the `customers` area
(`customers:read` / `customers:write`); their schemas are served like every entity's and committed
under `generated/schemas/{read,write}/`.

| Entity | What it is | Required on create | Notes |
|---|---|---|---|
| `company` | A company the store deals with: a sales partner or a company that buys for itself (`#__cbx_company`). | `company_name`, `company_type` (`sales_partner` / `direct_customer`) | `status` is `approved` (active) or `suspended`; writing a new status of a sales partner fires the `partner.decided` webhook. `pricing_mode`: `inherit` / `auto` / `on_request`. `customer_disclosure`: `inherit` / `optional` / `required`. `customer_group_id` is the group the company's people get. `commission_percent` and `overage_percent` count only with `override_commission` / `override_overage` set. **A company cannot be deleted** - `DELETE` is refused; suspend it instead. |
| `regional-sales-manager` | One of the store's own staff who looks after sales partners. | `first_name`, `last_name` | `display_name`, `email`, `phone`, `notes`, `published` (active). A company names one in `regional_sales_manager_id`. |
| `sales-partner-territory` | Where a sales partner sells. | `sales_partner_id`, `country_code` | `region_code` is the ISO 3166-2 code of a state or province; empty means the whole country. Two partners may hold the same territory. |
| `sales-partner-product` | A sales partner's own commission and overage share for one product. | `sales_partner_id`, `product_id` | `commission_percent`, `overage_percent`. |
| `product-group-rate` | A product's commission and overage share for the sales partners of one customer group (`#__cbx_product_group_rate`, migration 3.8.48). | `product_id`, `group_id` | `commission_percent`, `overage_percent`; either may be empty and then overrides nothing. `group_id` is the group of the partner's company (`company.customer_group_id`), not of the customer it sells to. One row per product and group. |

**Which percentage a partner earns.** `Commerce2CommissionService::resolveRates()` resolves the
commission and the overage share separately, each from the first of these that is filled in:
the partner's `sales-partner-product` row for the product; the product's `product-group-rate`
row for the partner's customer group; the product's `partner_commission_percent` /
`partner_overage_percent`; the company's `commission_percent` / `overage_percent` (only with
its `override_commission` / `override_overage` set); the store's settings.

`sales_partner_id` is the id of a `company` of type `sales_partner`. The people of a company - its
employees - are deliberately **not** an entity: they are managed in the company's form in the back
office. Quotes and orders (`quote`, `sales-order`, area `orders`) name the sales partner that
raised them.

**Commerce documents are read-only here (3.8.78).** `quote`, `quote-line`, `quote-line-config`,
`quote-tax-rate`, `sales-order`, `order-line`, `order-line-config`, `order-tax-rate` and `payment`
answer list and read only; a write answers `422` naming the resource that does it
(`/cbx-api/v1/commerce/quotes`, `/orders`, `/payments`). A row-level write bypassed the quote
service - totals, commission, events. The canonical, documented shape of every Commerce record
(the one webhooks carry) is the commerce resource: [com_configbox_commerce_api.md](com_configbox_commerce_api.md).

## 8. Coverage, honestly

What has actually been exercised against a real store, rather than assumed:

- **Every registered entity** (see `GET /cbx-api/v1/` for the live list) answers `GET /{entity}`
  and serves both schemas.
- **Just under half of them** held records on the development store and every one reads back
  through the projection. The rest (orders, quotes, payments, geography) were empty there, so
  their single-record read path is **untested**, not known-good.
- **Full create / read / update / delete** round trips on six entities of deliberately different
  shapes: `question` (FK + translatable + `applies-when`), `page` (product FK), `salutation` (plain
  translatable), `tax-class` (non-translatable title plus a numeric), `currency` (code/symbol with a
  uniqueness constraint) and `product-list`.
- JSON and **form-encoded** bodies, on POST and on PATCH; `X-HTTP-Method-Override`, including that it
  cannot escalate a GET; `limit` clamping; `filter[…]`; an inactive `languageTag`.
- Every status code above, both required headers, scope enforcement, and revoked and expired tokens.

**On the write path beyond the six.** `dropUnacceptableDefaults()` and
`nullBaseTableValuesToEmptyStrings()` were originally hardened against the MCP whitelist's six
catalog entities, and the honest expectation was that store-configuration entities would break on
property types those never exercised. Measured, they did not: the four non-catalog entities above
went through create, read and delete unchanged. That is encouraging rather than conclusive — it is
six entities of the whole registry — but "expect breakage" would now be overstating it. The untested remainder is
mostly the transactional entities (orders, quotes, payments and their lines), which are also the ones
where a careless write is most expensive.

`meta.failedAt` (the exception context trail) is reachable but narrow: `KenedoModel::store()` adds
its context on failure, so a failure *inside* store is located, while a validation refusal — which
happens in `validateData()`, before store — is not. That is the common case and it carries
`validationIssues` instead, which is the more useful thing.

---

## 9. See also

- `com_configbox_api_contract.md` — the response contract every CBX endpoint targets
- `com_configbox_cli_commands.md` §1.9 — the token commands
- `com_configbox_mcp_server.md` — the MCP surface on the same pipeline
- `com_configbox_type_generation.md` — where the schemas and record stubs come from
- `docs/platform/joomla/com_configbox_sef_urls.md` — how `/cbx-api/` routes
