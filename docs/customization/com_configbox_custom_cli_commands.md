# Custom CLI commands — the `configbox custom` namespace

Add **site-specific command-line commands** to the CBX CLI suite without touching core: one file
in the upgrade-safe customization layer declares your commands, and they appear under the reserved
`custom` namespace next to the stock commands. Typical uses: a nightly order export the host's cron
calls, a data-fix a support engineer runs once, an import from the shop's ERP — anything you would
otherwise script against the database directly, but with Kenedo booted and every ConfigBox helper at
hand.

All paths below are relative to the component root (on WordPress:
`docroot/wp-content/plugins/configbox/app/`). For the stock suite this extends, see
`technical/com_configbox_cli_commands.md`.

> **Two ways.** This file, for a quick command with a callback: §1 to §3. Or a class, for a command with a name of its
> own, checked options and a full help page, or to replace a command of the component: [§4](#4-commands-as-classes).

> **Platform status: every host ships this.** Your `commands.php` is identical on every host —
> same fields, same callback signature, same return semantics. **Only two things differ, and both
> are the host's business, not yours:** where the file lives (§1) and how the command is spelled
> (§1.1), because each console has its own naming convention.

---

## 1. The contract

Create **one file** in the customization layer:

```
<customization dir>/cli/commands.php
```

The customization dir is wherever `KenedoPlatform::p()->getDirCustomization()` points on your host:

> **Per platform** (the overview's §1.1 table has the full story):
> - **WordPress:** `wp-content/plugins/configbox-customization/cli/commands.php` — the layer is its
>   own plugin-sibling directory, *not* inside the `configbox` plugin, so plugin updates never touch
>   it (no plugin registration needed; it is not a real WordPress plugin).
> - **Joomla / standalone:** `data/customization/cli/commands.php` inside the component.
> - **Laravel and Symfony:** `cbx/customization/cli/commands.php` in the application's folder.
> - **Magento 2:** `app/code/Rovexo/CbxCustomizations/view/customizations/cli/commands.php`
>   (the `Rovexo_CbxCustomizations` module's ConfigBox subtree). If that module does not exist
>   yet, create it — a `registration.php`, an `etc/module.xml` sequencing after `Rovexo_Cbx`,
>   and the `view/customizations/` tree is all it needs.

## 1.1 Two ways to run them, and what each host calls yours

Every command you define is reachable **two ways**, and you do nothing to get either.

**Declared** — each becomes a real command of the host's console: it shows up in the command list,
has its own `--help` built from your `shortdesc`/`synopsis`/`longdesc`, and tab-completes.

| Host | Your `order-count` becomes |
|---|---|
| Joomla | `php cli/joomla.php configbox:custom:order-count` |
| Magento 2 | `bin/magento configbox:custom:order-count` |
| WordPress | `wp configbox custom order-count` |
| Laravel | `php artisan configbox:custom:order-count` |
| Symfony | `bin/console configbox:custom:order-count` |

`custom` is a **namespace** on every host — a colon-separated one on the Symfony consoles, a
space-separated one on WP-CLI. **The name you key in `commands.php` is the same everywhere**; only
the separator differs.

**Dispatched** — the always-available fallback, where the name is an argument rather than part of
the command:

```bash
php cli/joomla.php configbox:custom                      # list what this site installs
php cli/joomla.php configbox:custom order-count 30
bin/magento configbox:custom order-count 30
wp configbox custom status                               # WordPress: the listing/diagnostic lives here
```

> **WordPress differs in one way, and it is forced.** Because `custom` is a WP-CLI namespace, it
> cannot also be a runnable command — WP-CLI refuses with *"'wp configbox custom' can't have
> subcommands"*. So there is no `wp configbox custom <name>` *dispatcher* form separate from the
> declared one (they are the same spelling), and the listing/diagnostic lives at
> **`wp configbox custom status`**. That makes **`status` a reserved command name on WordPress**:
> define one and it will not be registered, and `wp configbox custom status` will tell you so.
> `wp configbox custom` on its own gives WP-CLI's own namespace listing.

**Why both.** Declaring means the host reads your file while it is still building its console. That is
what buys the `list` entry and the help page. But if your file is broken,
declared commands can only *vanish* (there is nothing to report to yet — no output object exists,
and a warning at that point would corrupt machine-readable output such as `list --format=json`).
The dispatcher — `configbox:custom` on Joomla/Magento, `wp configbox custom status` on WordPress —
is where the failure is explained, in full, with the path and the parse error. So: **if your
command is missing from the list, run that and it will tell you why.**

It must **return an array** of command definitions, keyed by command name:

```php
<?php
defined('CB_VALID_ENTRY') or die();

return array(

	'order-count' => array(
		'shortdesc' => 'Count orders placed in the last N days.',      // one-liner for the listing
		'synopsis'  => '[<days>]',                                     // optional, shown in the listing
		'longdesc'  => "Counts order records created in the last N days.\n\n"  // optional, the --help body
			. "  <days>   how far back to look (default 30)",
		'callback'  => function (array $args, array $options) {

			$days = isset($args[0]) ? max(1, (int) $args[0]) : 30;

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_classic_order_records`
				WHERE `created_on` >= DATE_SUB(NOW(), INTERVAL " . (int) $days . " DAY)");

			echo $db->loadResult() . "\n";

			return 0;                                                  // exit code; null counts as 0
		},
	),

);
```

**Say which permission it needs.** Every command runs with a key: the server key, or the one in the environment variable
`CBX_KEY`. Add `'permission' => 'orders:view'` to the definition, and a key that holds that permission can run the command.
Without it, only a key that holds every permission can (the server key does). The areas and permissions:
[com_configbox_permissions.md](com_configbox_permissions.md).

Run it — declared (its own command, with a help page) or dispatched (the fallback), see §1.1:

```bash
# Joomla                                    # Magento 2                                 # WordPress
php cli/joomla.php configbox:custom:order-count 7
bin/magento configbox:custom:order-count 7
wp configbox custom order-count 7

php cli/joomla.php configbox:custom         # list what this site installs
wp configbox custom status                  # the same on WordPress
```

**Per definition:**

| Key | Required | Meaning |
|---|---|---|
| *(array key)* | yes | The command name — lowercase letters, digits and hyphens, starting with a letter or digit (`order-export`, not `Order_Export`). |
| `callback` | yes | Any PHP callable. Receives `(array $args, array $options)`, prints its own output (`echo`), returns an `int` exit code (`null`/no return counts as `0`). |
| `shortdesc` | no | One-line description, shown in the `custom` listing. |
| `synopsis` | no | A usage hint for your arguments (e.g. `<days> [--format=<fmt>]`), shown in the listing and at the top of the help page. Documentation only — nothing is validated against it. |
| `longdesc` | no | The **help body**, free-form text. Shown by `--help` (Joomla/Magento) and `wp help configbox custom <name>` (WordPress). This is where the real explanation goes: what the command does, what each option means, what it costs to run. Without it a declared command's help page has a one-line description and nothing else. |

**The callback's inputs:**

- `$args` — the positional arguments after the command name, in order, as strings
  (`wp configbox custom order-count 7` → `array('7')`).
- `$options` — the `--key=value` options as `key => value` strings; a bare `--flag` arrives as
  `key => true`.

**The callback's environment:** Kenedo is fully booted before any custom command runs — the database
(`KenedoPlatform::getDb()`), every ConfigBox model/helper, and the platform layer are available, and
outstanding migrations have been applied by the boot as usual. The command runs **as a guest**; if it
must act as a user, resolve and set one explicitly
(`ConfigboxCliHelper::resolveUserId()` + `ConfigboxUserHelper::setUserId()`), the same way the stock
`run-task` command does.

## 2. Failure isolation — why a broken file cannot break the stock suite

Your file is read when a call can be about it: on Joomla and Magento for the console without a command, `list`,
`configbox:custom` and `configbox:custom:…`; on WordPress on every `wp` call, because WP-CLI needs all names first.
Every reading is inside a catch-everything guard, and a PHP **parse error is a catchable `ParseError`**. Consequences
you can rely on:

- A `commands.php` that **throws at load**, violates the contract, or even has a **PHP parse error**
  breaks only `wp configbox custom …` — with a message naming the file and the violation. Every stock
  command keeps working, so the tooling you deploy and recover with is never taken down by the code
  you are debugging.
- A single command's callback **throwing** is contained too: the dispatcher reports
  `Custom command "<name>" failed: <message>` and exits non-zero. Other custom commands are unaffected.
- Contract violations are rejected with precise messages (non-array return, bad command name,
  missing/uncallable `callback`) rather than half-registering.

## 3. Conventions and gotchas

- **Exit codes are the API for scripts.** Return `0` for success and a non-zero `int` for failure so
  cron jobs and deploy scripts can gate on your command (`wp configbox custom nightly-export || alert`).
  The dispatcher passes your code through (`WP_CLI::halt()`).
- **Print raw, parseable output** for anything a script consumes (one value per line, or CSV/JSON) —
  the dispatcher does not wrap or decorate your stdout.
- **Avoid WP-CLI's global option names.** WP-CLI consumes `--user`, `--url`, `--path`, `--debug`,
  `--quiet` and the other [global parameters](https://make.wordpress.org/cli/handbook/references/config/)
  before your command sees them — name your options something else (the stock suite renamed its
  acting-user selector to `--cb-user` for the same reason).
- **Option values are strings; flags are `true`.** Cast numerics yourself; check flags with
  `!empty($options['flag'])`.
- **Follow the Kenedo idioms** for anything touching the database: manually built mysqli through
  `KenedoPlatform::getDb()`, `(int)` casts / `getEscaped()` for values — same escaping discipline as
  neighboring core code.
- **Long-running work:** a CLI process has no web timeout, but migrations-style bookkeeping (locks,
  idempotency) is on you. For schema changes, don't do them in a command — use the customization
  migration track (`data/customization/updates/`, see `technical/com_configbox_migrations.md`).
- **Names collide only within your own file.** The `custom` namespace is reserved for the
  customization layer, so a ConfigBox update can never introduce a stock command that shadows yours.

## 4. Commands as classes

A class in the customization folder's `src/` is a full command: its own name, options the console checks, a help page,
services in its constructor. It works on every website system without a line for any of them.

### 4.1 Add one

`<customization dir>/src/Commands/ImportStockCommand.php`:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Commands;

use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

class ImportStockCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('cbx:stock:import', 'Import the stock of a file')
            ->argument('file', 'The CSV file.')
            ->flag('dry-run', 'Report, write nothing.')
            ->option('warehouse', 'Only this warehouse.', placeholder: 'id')
            ->needs('materials:manage')
            ->help("Reads the file of the ERP.\n\nExit codes:\n  0  imported\n  1  the file cannot be read");
    }

    public function run(Input $input, Output $output): int
    {
        if ($input->isOn('dry-run')) {
            $output->note('Nothing is written.');
        }

        $output->success('Imported ' . $input->getArgument('file'));

        return self::DONE;
    }
}
```

Joomla: `php cli/joomla.php cbx:stock:import stock.csv --dry-run`, Magento: `php bin/magento cbx:stock:import …`,
WordPress: `wp cbx stock import …`. The file is found by its folder; there is nothing to register.

- **`describe()` runs before CBX has started**, on every call of the console. Use nothing in it but the description:
  no database, no settings, no `KText`.
- **The constructor** takes services; they are filled in when the command runs.
- **`needs()`** names the permission the key has to hold ([permissions](com_configbox_permissions.md)). Without it only
  a key that holds every permission runs the command.
- `optionalArgument()`, `moreArguments()` (a list), `listOption()` (repeatable), `formats()` (`--format`),
  `withoutUpdates()` (updates of the database that wait are not applied at the start), `confirms()` (it asks first),
  `hidden()`.
- `placeholder` is what stands for the value in the usage: `--warehouse=<id>`. Without it the option's name is used.
- **Help**: write a paragraph as one line, the console breaks it. `%command.full_name%` is the call of the command,
  `%call configbox:migrate%` that of another one, `%custom order-export%` that of a command of `cli/commands.php`, and
  `%customization%` the customization folder.
- `table(['id' => 'ID', 'title' => 'Title'], $rows)`: people read "ID"; WP-CLI prints `id`, which scripts look for.
- `Output` writes for every console: `title()`, `text()`, `success()`, `note()`, `warning()`, `error()`, `table()`,
  `rows()`, `facts()`, `data()` for what another program reads, `confirm()`.
- A name must not be one of the component's, or yours takes its place. Start it with your own word or `cbx:`.
- A class with a mistake in it costs you that command and no other.

### 4.2 Replace one of the component

The same path under `CbxCustom\`, extending the component's class. `src/Framework/Commands/SysvarListCommand.php`:

```php
namespace CbxCustom\Framework\Commands;

class SysvarListCommand extends \Rovexo\CbxCore\Framework\Commands\SysvarListCommand
{
    public function run(Input $input, Output $output): int
    {
        $output->note('The internal values of this shop. Do not change them by hand.');

        return parent::run($input, $output);
    }
}
```

Override `describe()` too when you add an option: `return parent::describe()->flag('mine', '...');`. Keep the name and
the exit codes, which scripts and scheduled jobs read. The commands and their classes:
`src/Framework/Console/CommandList.php`.

## 5. Where it is in the code

| Piece | Where |
|---|---|
| Reading and checking `cli/commands.php` | `src/Framework/Console/CustomCommands.php` |
| Running one of its commands | `src/Framework/Console/CustomCommandRunner.php` |
| Finding your classes | `src/Framework/Console/CommandList.php` |
| Joomla's console, `bin/magento` | `src/Framework/Console/Symfony/` |
| WP-CLI | `src/Framework/Console/WpCli/` |

`ConfigboxCliHelper::getCustomCliCommandsPath()`, `loadCustomCliCommands()` and `executeCustomCliCommand()` work as
before.

## See also

- `technical/com_configbox_cli_commands.md` — the stock CLI suite this extends, including how
  each website system gets the commands.
- `com_configbox_customization_overview.md` — the extension-point map; this is one row of it.
- `technical/com_configbox_migrations.md` — the customization migration track, for delivering any
  schema your commands rely on.
- `com_configbox_events_and_observers.md` — prefer an observer when you want to *react* to something
  happening in the app; a CLI command is for work an *operator or cron* initiates.
