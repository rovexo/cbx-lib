# Feature: the customization layer

**Extend CBX without forking it.** Most configurator projects don't fail at launch — they fail
at the second update, when a year of ad-hoc core edits collides with a new release. CBX's
answer is a **supported, upgrade-safe customization layer**: one directory (`data/customization/`
in the component; on WordPress its own folder next to the plugin, `configbox-customization/`) that
holds all of a site's own code, that the framework resolves at well-defined extension points, and
that **updates never touch**. Your customizations and our releases stay out of each other's way,
by design.

## At a glance

**Value:** Make CBX fit a client exactly — and keep installing every update without redoing the work.

**For:** developer · agencies delivering customized stores · merchant (whose store stays current).

**Problem it solves:** Most configurator projects do not fail at launch but at the second update, when
a year of changes made directly in the core collides with a new release.

**Key benefits:**
- All of a site's own code lives in one directory that updates never touch.
- Supported extension points for screens, fields, rules, prices, payments, commands, help, wording
  and the AI assistants.
- Additive by design: your code runs alongside the core instead of replacing it.
- A broken custom command cannot take down the stock commands needed to repair it.

**Proof points:**
- **Seventeen mechanisms** listed in the table below, each a documented contract with its own guide.
- **A check before the update**: `configbox:customization:check` names what in the folder no longer fits the version.
  → [What the check does](../customization/com_configbox_service_classes.md#5-check-your-customization-against-a-cbx-version)
- **The customization folder is not part of the release package**, so an update cannot overwrite it.
- **On-screen help can be amended, extended or shadowed** per installation.
  → [Help customization](../customization/com_configbox_help_customization.md)
- **The whole documentation ships inside the component**, so developers and their AI assistants work
  against the same contracts.

**What sets it apart:**
- A decision guide always points to the *smallest* mechanism that does the job.
- One customization serves every host where the mechanism is shared (for example site search fields,
  CLI commands, AI tools).

**Platforms:** Joomla: built and tested (folder `data/customization/` in the component) · WordPress:
ships (folder `configbox-customization/` next to the plugin) · Magento 2: ships.

**Visuals:**

---

This page is the showcase; the engineering documentation lives in the
[customization track](../customization/README.md), starting with the
[overview & extension-point map](../customization/com_configbox_customization_overview.md).

---

## What you can build — every extension point is a supported contract

| You want to… | The mechanism | The guide |
|---|---|---|
| Restyle or restructure any screen | Template overrides (your file shadows the core template) | [Views & templates](../customization/com_configbox_overriding_views_and_templates.md) |
| Add fields to stock admin forms/lists | Model property injection (merged, not copied) | [Extending stock models](../customization/com_configbox_extending_stock_models.md) |
| Invent a new admin field type/widget | Custom Kenedo properties | [Custom properties](../customization/com_configbox_custom_properties.md) |
| Add your screens to the back-office menu | The `onConfigboxGetAdminMenu` event (one definition, shown by every host's menu) | [Events & observers](../customization/com_configbox_events_and_observers.md) |
| React to orders, logins, saves… | Event observers (additive, runs alongside core) | [Events & observers](../customization/com_configbox_events_and_observers.md) |
| Add a payment provider | PSP connector folders | [Payment connectors](../customization/com_configbox_payment_connectors.md) |
| Add a carrier: its prices, parcel status, labels, pick-ups | A carrier module, one class under `CbxCustom` | [Carriers and shipments](../customization/cbx_carriers_and_shipments.md) |
| Decide what the site search finds a product by | The `onConfigboxGetSearchIndexFields` event (your own fields, each with a weight) | [Site search](../customization/com_configbox_site_search.md) |
| Teach the AI assistants your product knowledge | Product information sources | [Product information sources](../customization/com_configbox_product_information_sources.md) |
| Give the AI assistants actions of your own | Custom assistant tools (one declaration, on-site advisor and customers' own assistants) | [Custom assistant tools](../customization/com_configbox_custom_tools.md) |
| Add new "if…" vocabulary to the rule editor | Custom rule condition types | [Custom rule conditions](../customization/com_configbox_custom_rule_conditions.md) |
| Ship frontend behavior/styling | CSS + JavaScript modules (ES modules or AMD, `configbox/custom` namespace, no build step) | [Assets & AMD](../customization/com_configbox_assets_and_amd.md) |
| Change any displayed text | Per-language override files | [Language overrides](../customization/com_configbox_language_overrides.md) |
| Add operator/cron tooling | **Custom CLI commands** (`wp configbox custom <command>`) | [Custom CLI commands](../customization/com_configbox_custom_cli_commands.md) |
| Evolve your own DB schema | A customization migration track, versioned like core's | [Migrations](../technical/com_configbox_migrations.md) |
| Change one method of a core class | A small class under `CbxCustom` that extends it (new in 4.2) | [Service classes](../customization/com_configbox_service_classes.md) |
| Replace a whole helper class (escape hatch) | System overrides, eagerly loaded at boot | [System overrides & boot hooks](../customization/com_configbox_system_overrides_and_boot_hooks.md) |

New controllers, models and views get their own slots too — the
[overview](../customization/com_configbox_customization_overview.md) maps every mechanism, how each
one resolves in code, and includes a decision guide ("I want to change X → use mechanism Y") that
always steers you to the *smallest* mechanism that works.

## Why it survives updates

- **One directory, never shipped, never overwritten.** Updates replace core files; they do not know
  or care what is in `data/customization/`. Your code is yours — it is not even part of the
  CBX release package.
- **Contracts, not patches.** Each extension point is a naming/return-value contract the framework
  resolves at runtime (shadow, merge, register, or boot-time pre-emption — documented per
  mechanism). You are not maintaining diffs against our source.
- **Additive mechanisms first.** The decision guide prefers mechanisms that *combine* with core
  (observers, property injection, language overrides) over ones that *replace* it — so most
  customizations cannot drift out of sync at all.
- **Breaking changes are documented as a contract, too.** When a major release does change an
  extension point, the [migration playbooks](../migration-to-cb4/README.md) record every breaking
  change and the conversion procedure per customization kind. CBX 4.2 moved the code into services and renamed the
  tables; old names keep working, and
  [a guide](../customization/cbx_upgrade_to_services.md) says what a customization has to change.
- **A command checks the folder.** It reads your code without running it and exits with an error when something would
  stop working with the new version, so you know before the update goes live.

## Spotlight: your own CLI commands, with a safety guarantee

The newest extension point shows the design philosophy well. Drop **one file** —
`cli/commands.php` in the customization layer — and your site gains its own commands next to the
stock CBX CLI suite, under a reserved namespace:

```bash
wp configbox custom                      # list the commands installed on this site
wp configbox custom order-export 30 --format=csv
```

Your command runs with CBX fully booted (database, models, helpers all available), receives
parsed arguments and options, and returns an exit code cron/deploy scripts can gate on. And the
isolation is deliberate: the file is loaded **only** when the `custom` namespace is invoked, behind
a catch-everything guard — so a broken custom command (even a PHP parse error in the file) can
never take down the stock commands you would need to diagnose and recover. Stock tooling stays
solid no matter what the customization layer does.

Contract, worked example and conventions:
[Custom CLI commands](../customization/com_configbox_custom_cli_commands.md).

## Who this is for

- **Agencies** delivering customized stores that must keep receiving product updates.
- **In-house developers** wiring CBX to an ERP, a PIM, or a bespoke fulfillment flow
  (observers + custom CLI commands cover most integration shapes).
- **AI-assisted teams:** the whole documentation set — these contracts included — ships inside the
  component, so an assistant pointed at `app/docs/` works against the same contracts you do.

---

*Back to the [Features overview](README.md).*
