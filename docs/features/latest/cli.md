---
sidebar_label: "The CLI"
sidebar_position: 5
description: "What's new on the command line — the configbox suite on Joomla, WordPress and Magento 2, deploy gates that exit non-zero, and a reserved namespace for site-specific commands."
---

# Latest features: the command line

**A store you can operate from a deploy script.** CBX ships a full `configbox:*` command suite —
cache, migrations, charset, settings, tokens, types, strings, payments, product transfer, materials,
webhooks, the MCP server — and it is the *same suite* on Joomla, WordPress and Magento 2, because the logic lives in one
platform-agnostic core and each host adds only a thin wrapper.

```bash
php cli/joomla.php configbox:migrate --status     # Joomla
wp configbox migrate --status                     # WordPress
bin/magento configbox:migrate --status            # Magento 2
```

← [Back to Latest features](README.md)

## At a glance

**Value:** Run, update and automate the store from scripts and deploy pipelines — on whichever
platform it is hosted.

**For:** developer · agencies and hosting teams who operate stores.

**Problem it solves:** A plugin that can only be operated by clicking through an admin cannot be
deployed safely, updated unattended or automated. Teams end up editing the database by hand.

**Key benefits:**
- Deploys that fail loudly when the database is not up to date, instead of the first visitor getting
  an error.
- Settings changed by script with the same checks as the settings screen.
- Products moved from staging to live in a deploy step.
- Site-specific commands of your own, safe across updates.

**Proof points:**
- **51 `configbox:*` commands** on Joomla, `custom` for your own among them, the same suite on WordPress
  (`wp configbox …`) and Magento 2 (`bin/magento configbox:…`).
  → [The CLI commands](../../technical/com_configbox_cli_commands.md) ·
  [one page per command](../../technical/reference/cli/README.md)
- **Deploy gates**: `configbox:migrate --status`, `configbox:charset --status` and
  `configbox:generate-types --check` exit non-zero while something is pending, frozen or drifted.
- **Every Joomla command's help ends with its exit codes.**
- **Recovery by command, not by database edit**: `configbox:migrate:unblock` with `--dry-run`.

**What sets it apart:**
- One shared core behind all three hosts' command wrappers, so a pipeline script carries over between
  platforms (on WordPress the sub-commands use hyphens, for example `wp configbox token-mint`).
- A failed migration freezes further updates on purpose, rather than leaving a half-updated store.

**Platforms:** Joomla: built and tested · WordPress: the suite ships (`wp configbox …`) · Magento 2: the
suite ships (`bin/magento configbox:…`). The exit-code help texts and the buying-account commands are
verified on Joomla only.

**Visuals:**

---

## What it can do

| Area | Commands |
|---|---|
| **Cache** | `configbox:cache:clear` |
| **Schema** | `configbox:migrate` (`--status`), `configbox:migrate:unblock`, `configbox:charset` |
| **Settings** | `configbox:config:get` / `set` / `list`, `configbox:sysvar:get` / `set` / `list` |
| **API** | `cbx:key:create` / `list` / `revoke` / `permissions` / `server`, `configbox:api:export` |
| **Buying by software** | `configbox:client:create` (a machine client that orders for one customer), `configbox:punchout:account` (an OCI or cXML account for a purchasing system) |
| **Types** | `configbox:generate-types` (`--check`, `--schema-drift`) |
| **Customizations** | `configbox:customization:check` (new in 4.2: does the customization folder fit this version?) |
| **Content** | `configbox:strings:purge`, `configbox:uploads:sweep`, `configbox:sampledata:seed` (demo catalog and data; refuses on a live store; development checkouts only - release packages leave the sample data out) |
| **Materials** | `configbox:materials:sync`, `configbox:materials:verify` |
| **Webhooks** | `configbox:webhooks:deliver` |
| **Engine** | `configbox:engine:status` |
| **Products** | `configbox:product:export`, `configbox:product:import` |
| **Payments** | `configbox:payments:poll` |
| **Shipping** | `configbox:shipments:update` (new in 4.2: asks the carriers where the parcels are) |
| **Translations** | `configbox:translation:run` (new in 4.2: goes on translating the catalogue) |
| **AI** | `configbox:mcp`, `configbox:chatadvisor:analyze`, `configbox:chatadvisor:relay`, `configbox:agentlog:prune` |
| **Anything else** | `configbox:run-task` — exercise any controller task headlessly, as any user |
| **Yours** | the reserved `custom` namespace |

- [Every command in detail, with arguments, options and exit codes](../../technical/com_configbox_cli_commands.md#1-the-commands)

## Deploy gates, not just deploy steps

The commands that matter to a pipeline **exit non-zero while work is pending**, which is what turns
them from a convenience into a gate:

- `configbox:migrate --status` reports the installed version, the newest shipped version and every
  pending script — and **applies nothing**. It fails while anything is due, or the install is frozen,
  so a deploy fails loudly instead of the first visitor getting a 500.
- `configbox:charset --status` fails while any table is off the target charset and collation.
- `configbox:generate-types --check` fails on drift between the generated artifacts and the property
  definitions — a CI check that the committed types still describe the models.

- [Migrations: the versioned, idempotent scripts behind all of this](../../technical/com_configbox_migrations.md)

## Recovery, not just happy paths

A failed migration **freezes further updates** on purpose, and the way out is a command rather than a
database edit: `configbox:migrate:unblock` reports the block, supports `--dry-run`, and can skip a
named version or a whole track once a human has decided that is right.

- [`configbox:migrate:unblock`](../../technical/com_configbox_cli_commands.md#1-the-commands) ·
  [when and how to use it](../../technical/com_configbox_migrations.md)

## Settings with the UI's own validation

`configbox:config:get` / `set` / `list` read and write store settings **through the same validation the
settings form uses**, per language where a setting is translatable — so a scripted change cannot put a
value in the database that the admin screen would have refused. `sysvar:*` does the same for system
variables.

- [The settings commands](../../technical/com_configbox_cli_commands.md#1-the-commands) ·
  [what each setting means](../../functional/com_configbox_configuration.md)

## Moving products from a script

Product transfer has a command-line half on both ends, so a staging → live promotion drops into a deploy
step: `configbox:product:export` writes a package, `configbox:product:import` validates and imports it
with `--mode`, `--new-ids`, `--dry-run` and a `--force` that must be asked for explicitly — a deploy
step that has not said `--force` gets a refusal and a non-zero exit rather than a silent overwrite.

- [Product transfer, both halves](../../technical/com_configbox_product_transfer.md#7b-the-other-two-ways-in-and-the-one-rule-they-share) ·
  [the feature](catalog-operations.md)

## Your own commands, in the upgrade-safe layer

One file in the customization layer declares site-specific commands, and they appear under the reserved
`custom` namespace next to the stock ones — a nightly order export for cron, a one-off data fix, an ERP
import: anything you would otherwise script against the database directly, but with CBX booted and every
helper at hand.

**The same file works unchanged on all three hosts.** Its commands appear in the list of commands with
their own help, and a broken `commands.php` costs the site its custom commands and nothing else. A class
in the customization folder adds a command with a name and checked options of its own, or replaces one of
CBX.

- [Custom CLI commands: the contract, a worked example, the conventions](../../customization/com_configbox_custom_cli_commands.md)
- [The architecture](../../technical/com_configbox_cli_commands.md#2-architecture--where-the-code-lives) ·
  [the other hosts](../../technical/com_configbox_cli_commands.md#5-the-other-hosts)

## Accounts for software that buys

Two commands create the credentials for buyers that are not people. They are the only way to create
them today — there is no back-office screen yet.

- **`configbox:client:create`** — a machine client bound to one customer, for unattended ordering
  (`--for-customer`, `--scope`, and `--order-limit` for what it may order by itself; above that the
  order is parked for a person to approve).
- **`configbox:punchout:account`** — an account a purchasing system signs in with, OCI by default or
  `--protocol=cxml`, bound to one customer; without arguments it lists the accounts, `--revoke` ends one.

Both are documented with the Joomla invocation; they have not been verified in the WordPress and
Magento wrappers.

- [Agentic procurement](agentic-procurement.md) ·
  [PunchOut](../../technical/com_configbox_punchout.md) ·
  [machine clients and order ceilings](../../technical/com_configbox_api_tokens_and_scopes.md#12-beyond-the-scope-order-ceilings-machine-clients-rate-limits)

## Two commands worth knowing about

- **`configbox:run-task`** — run any controller task from the shell, as any user, with any output mode.
  It is how a scripted fix reaches application code instead of SQL, and it is the mechanism the
  [chat advisor](ai-assistant.md) uses in-process to act on the visitor's behalf.
- **`configbox:mcp`** — the [MCP server](mcp-server.md) over stdio, with a `--read-only` mode that
  withholds every write tool.

---

*Next: [the MCP server](mcp-server.md) · [the AI assistant](ai-assistant.md) ·
[back to Latest features](README.md)*
