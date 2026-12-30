# An administrator's own Claude app in the back office

> **Audience:** developers · **Scope:** how the app signs in, what it may do, and how the browser follows · **Guide:**
> `docs/admin-guide/ai-assistant/work-from-your-own-claude-app.md` · **Customizing:**
> `docs/customization/com_configbox_back_office_assistant.md`

## The parts

| Part | Where |
|---|---|
| Endpoint | `/cbx-api/backoffice/mcp` (`src/Store/Controllers/BackOfficeController.php`), MCP over HTTP. Its own OAuth resource: a customer's token is worth nothing here, and the other way round |
| Connections, tokens, rights | `helpers/assistantapp.php` (`ConfigboxAssistantApp`) |
| Tools | `helpers/assistantapptools.php` (`ConfigboxAssistantAppTools`, extends the panel's `ConfigboxAdminAssistantHelper`) |
| Open tabs | `helpers/assistanttabs.php` (`ConfigboxAssistantTabs`) |
| The browser's requests | `src/Assistant/Controllers/Admin/AssistantAppController.php` |
| Following | `assets/javascript/assistantapp.js` |
| Panel card, connect window, settings list | `assets/javascript/assistantapppanel.js`, `assets/css/assistantapp.css`, views `adminassistant` (parts `ownapp`, `connectapp`, `choose`) and `adminassistantapp` (parts `consent`, `refused`, `list`, `controls`) |
| The pages under "AI Assistant" | `helpers/assistantpages.php` (what they say and check), view `adminassistantpage`, controllers `adminbackendassistant`, `adminbuilderassistant`, `adminshopassistant`, `assets/javascript/assistantpage.js` |
| Tables | `#__cbx_assistant_app`, `#__cbx_assistant_app_request`, `#__cbx_assistant_tab` (migration 3.8.600) |

## Signing in

OAuth 2.1 with PKCE and dynamic client registration, the server of `src/Api/Controllers/OAuthController.php`. For the back-office resource the
browser goes on to `adminassistantapp`, behind the platform's own back-office login. **Connect** gives a code that
works once, for five minutes; the tokens are stored as hashes. Anybody can register a client under any name, so the page says where the
answer goes, and only this computer (loopback) or Claude's own hosts are accepted (`onConfigboxGetAssistantAppHosts`).

The ways to connect are one template part, `guide` of the view `adminassistantpage`, on the pages and in the panel's window: the
values for a custom connector (`getResourceUri()`; it needs a public address with https), a message to Claude Code
(`getConnectPrompt()`), the terminal (`getConnectCommand()`, `getSignInCommand()`) and the address for other apps. Without a
public address the message comes first.

## Rights

The connection names no permissions. On every call `open()` makes the request work as the administrator
(`KenedoPlatform::actAsUser()`), and the platform and `ConfigboxBackOfficePermissions` are asked as for a click. An entity
without a known screen is open only to `settings`. Blocked account, pause, disconnect, a missing add-on or
`ai_admin_apps_allowed` off: nothing from the next call on. The `reach` setting is the panel's and does not apply here.

For an account that is not a full administrator's, deletions and changes to orders, payments and customers wait for a
second, identical call after the person's yes, see [the authoring assistant](com_configbox_authoring_assistant.md#who-is-not-a-full-administrator-is-asked-first).

`setPaused()` and `disconnect()` take the owner's id, or `null` for anybody's; the controller passes `null` only with the
`settings` right.

## Following

Each tab reports every 1.2 s while the app works and every 3 s otherwise (`adminassistantapp.report`): what it shows, how far
it has come, whether it was used last. Without a connected app it asks once per page and when the tab gets the focus. After a
server error or a lost connection it asks again after 3 s, then a little later each time, up to 30 s. The tab
used last carries out the steps (`navigate`, `scroll`, `point`, `propose`, `refresh`, `draft`); the tool waits up to six
seconds for that report and tells the app what the administrator now sees. A form with unsaved input is not left: the step
is refused, the app is told, and the panel offers to do it anyway.

`open_builder` and `open_back_office` take the tab from the back office into the storefront builder and back
(`ConfigboxBuilderAssistant::resolvePlaceChange()`). The tab loads `adminbuilderassistant` with the task `openBuilder`, which makes
the builder's one-time link for whoever is signed in; the tool waits up to 15 seconds for the new page to report. Without an open
tab the app gets the address to hand on.

`start_here` and `look_at_screen` name the builder's link as well. It is a plain address without a secret, does not expire, and asks for
the back office's sign-in. An app keeps the list of tools it got when it was connected, so `show_screen` with the screen `builder` or
`back-office` does the same as the two tools.

## No AI of the store

The app's tools are plain code. None asks the store's AI provider, so the app works with the store's own assistant
switched off and without any key.

## Without the add-on

The three pages open on every licence and say that the add-on is missing: their controllers are not in
`ConfigboxLicense::CONTROLLERS` on purpose. Everything they lead to stays closed.

## A platform needs

`actAsUser($userId)`, `StaffRights::holds($permission, $accountId)`, the routes `/cbx-api/backoffice/mcp` and
`/.well-known/oauth-*`, and the `Authorization` header passed on to PHP. Without `actAsUser` nothing of this is offered.

## Tests

`tests/journeys/specs/e15-an-admin-works-from-their-own-claude-app.spec.ts`. The test plays the app; no AI is asked.
