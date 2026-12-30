---
sidebar_label: Schedule the recurring scripts
sidebar_position: 8
description: The jobs a CBX store's server should run on a schedule, what each does, what happens without it, and how to tell that it is running.
---

# Schedule the recurring scripts

> **Audience:** store owners and whoever administers the site's server · **Scope:** the scheduled
> jobs a CBX store needs · **Last reviewed:** 2026-12-29

Most of CBX takes care of itself: a routine cleanup runs during normal visits and removes
abandoned carts, expired files and the like. A few jobs are different — they should run at fixed
times whether or not anybody is on the site, and that only happens when someone adds them to the
server's scheduler (cron).

**You only need the jobs for the features you use.** CBX tells you which ones those are: when a
job matters on your site and is not running, the screen of that feature says so, and so does the
dashboard. See [How to tell that the jobs run](#how-to-tell-that-the-jobs-run).

| Job | You need it when | How often | Without it |
|---|---|---|---|
| [Review of the assistant conversations](#review-of-the-assistant-conversations) | the AI assistant is in use | every hour | conversations are not reviewed and old ones are not deleted |
| [Sending recommendations to the software vendor](#sending-recommendations-to-the-software-vendor) | you switched that on | — (part of the review job) | nothing is sent |
| [Import from the part sources](#import-from-the-part-sources) | a part source fetches from your ERP | every hour | imports happen only a few times a day, while people visit |
| [Webhook delivery](#webhook-delivery) | you have a webhook | every minute | queued webhooks and retries go out hours late |
| [Expired short links](#expired-short-links) | customers make short links to their configurations | every hour | an expired link keeps its configuration and files until the routine cleanup comes |
| [Check on open payments](#check-on-open-payments) | you take online payments, and always when PayPal takes cards in your shop | every 15 minutes | a payment whose confirmation got lost stays open; a PayPal card payment whose page closed too early is never charged |

## Set it up

You need access to the server's scheduler — cron on Linux. If you do not have it, send this page
to whoever administers the server or to your hosting provider's support.

1. Find the full path of your site's folder — the one that holds `cli/joomla.php`. Your hosting
   control panel shows it, often as "document root". In the lines below it is
   `/var/www/your-site`.
2. Find the PHP command your server uses on the command line. Often it is just `php`; some hosts
   need a full path such as `/usr/bin/php8.3`.
3. Open the scheduler. On a server with a shell, run `crontab -e` as the user the website runs as.
   In a hosting control panel, look for **Cron jobs** or **Scheduled tasks**.
4. Add the lines of the jobs you need, with your own path, and save.

### Joomla

```
7 * * * *    php /var/www/your-site/cli/joomla.php configbox:chatadvisor:analyze >/dev/null 2>&1
23 * * * *   php /var/www/your-site/cli/joomla.php configbox:materials:sync >/dev/null 2>&1
* * * * *    php /var/www/your-site/cli/joomla.php configbox:webhooks:deliver >/dev/null 2>&1
*/15 * * * * php /var/www/your-site/cli/joomla.php configbox:payments:poll >/dev/null 2>&1
5 * * * *    php /var/www/your-site/cli/joomla.php configbox:recommendations:remind >/dev/null 2>&1
41 * * * *   php /var/www/your-site/cli/joomla.php configbox:vatids:recheck >/dev/null 2>&1
*/5 * * * *  php /var/www/your-site/cli/joomla.php configbox:tracking:send >/dev/null 2>&1
*/5 * * * *  php /var/www/your-site/cli/joomla.php configbox:translation:run >/dev/null 2>&1
53 * * * *   php /var/www/your-site/cli/joomla.php configbox:configurationlinks:prune >/dev/null 2>&1
37 * * * *   php /var/www/your-site/cli/joomla.php configbox:shipments:update >/dev/null 2>&1
```

Then tell the jobs your shop's address: **Settings › Store basics › Address of your shop**. A job runs without anybody
opening a page, so it cannot see which domain your shop runs on, and the e-mails it sends have links to your shop. See
[Address of your shop](../settings/tour-the-settings-sections.md#address-of-your-shop).

### WordPress

Nothing to set up in most cases. ConfigBox runs its jobs through **WP-Cron**,
WordPress's own scheduler: one ConfigBox event every minute (`configbox_scheduled_jobs_tick`) runs each
job that matters on your store once its interval has passed, and those runs count as scheduled.

WP-Cron only runs when your site gets visits. On a quiet site, or when your host switches it off
(`define('DISABLE_WP_CRON', true);` in `wp-config.php`), let the server call it every minute instead:

```
* * * * *    curl -s https://www.your-site.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1
```

Or skip WP-Cron and give each job its own line, through WP-CLI in the site's folder:

```
7 * * * *    cd /var/www/your-site && wp configbox chatadvisor-analyze >/dev/null 2>&1
23 * * * *   cd /var/www/your-site && wp configbox materials-sync >/dev/null 2>&1
* * * * *    cd /var/www/your-site && wp configbox webhooks-deliver >/dev/null 2>&1
*/15 * * * * cd /var/www/your-site && wp configbox payments-poll >/dev/null 2>&1
5 * * * *    cd /var/www/your-site && wp configbox recommendations-remind >/dev/null 2>&1
41 * * * *   cd /var/www/your-site && wp configbox vatids-recheck >/dev/null 2>&1
*/5 * * * *  cd /var/www/your-site && wp configbox tracking-send >/dev/null 2>&1
*/5 * * * *  cd /var/www/your-site && wp configbox translation-run >/dev/null 2>&1
53 * * * *   cd /var/www/your-site && wp configbox configurationlinks-prune >/dev/null 2>&1
37 * * * *   cd /var/www/your-site && wp configbox shipments-update >/dev/null 2>&1
```

With these lines in place, a developer can switch the WP-Cron event off with
`add_filter('configbox_use_wp_cron', '__return_false');`. Both together do no harm: two runs never get
in each other's way, and WP-Cron skips a job that ran within its interval.

### Magento 2

Nothing to set up when Magento's own cron runs — `bin/magento cron:run` in the server's crontab,
which every Magento store needs anyway. The ConfigBox module adds one job to it
(`rovexo_cbx_run_due_jobs`, in Magento's `default` cron group, every minute) that runs each
ConfigBox job your store needs once its interval has passed — the review of the assistant
conversations (with the sending of recommendations), the import from the part sources, the
webhook delivery, the check on open payments, the reminders about recommendations, the re-check of
VAT IDs, the sending of conversion events, the translation of the catalogue and the tidy-up of
expired short links — and those runs count as scheduled. Each job runs only where your store needs it: the check on open payments, for example, only when payment
providers of ConfigBox's own checkout are set up, which on most Magento stores they are not, because Magento takes
the payments.

**Only if your store does not run Magento's cron**, give each job its own line instead:

```
7 * * * *    php /var/www/your-site/bin/magento configbox:chatadvisor:analyze >/dev/null 2>&1
23 * * * *   php /var/www/your-site/bin/magento configbox:materials:sync >/dev/null 2>&1
* * * * *    php /var/www/your-site/bin/magento configbox:webhooks:deliver >/dev/null 2>&1
*/15 * * * * php /var/www/your-site/bin/magento configbox:payments:poll >/dev/null 2>&1
5 * * * *    php /var/www/your-site/bin/magento configbox:recommendations:remind >/dev/null 2>&1
41 * * * *   php /var/www/your-site/bin/magento configbox:vatids:recheck >/dev/null 2>&1
*/5 * * * *  php /var/www/your-site/bin/magento configbox:tracking:send >/dev/null 2>&1
*/5 * * * *  php /var/www/your-site/bin/magento configbox:translation:run >/dev/null 2>&1
53 * * * *   php /var/www/your-site/bin/magento configbox:configurationlinks:prune >/dev/null 2>&1
```

`configbox:shipments:update` is not among Magento's commands.

A job can also have its own line while Magento's cron runs - for example to check on open payments at
exactly these times. Both together do no harm: Magento's cron skips a job that ran within its interval,
and two runs never get in each other's way.

### Laravel

Nothing to set up when Laravel's own scheduler runs — the one line in the server's crontab that most
Laravel applications have anyway:

```
* * * * *    cd /var/www/your-site && php artisan schedule:run >/dev/null 2>&1
```

CBX adds one entry to the scheduler (`cbx-jobs`, every minute) that runs each CBX job your store
needs once its interval has passed, and those runs count as scheduled. `php artisan schedule:list`
shows the entry.

A job can also have its own line while the scheduler runs - for example to check on open payments at
exactly these times:

```
*/15 * * * * cd /var/www/your-site && php artisan configbox:payments:poll >/dev/null 2>&1
```

Both together do no harm: the scheduler skips a job that ran within its interval, and two runs never
get in each other's way. The jobs take your shop's address from the application's own settings, so
there is nothing to enter for it.

### Symfony

One line in the server's crontab, whichever jobs your store needs:

```
* * * * *    php /var/www/your-site/bin/console cbx:scheduled:run >/dev/null 2>&1
```

It runs each CBX job your store needs once its interval has passed, and those runs count as
scheduled. A run that is still going keeps the next one out. A website that uses Symfony's own
Scheduler can start the same command from there instead.

A job can also have its own line beside it - for example to check on open payments at exactly these
times:

```
*/15 * * * * php /var/www/your-site/bin/console configbox:payments:poll >/dev/null 2>&1
```

Both together do no harm: a job that ran within its interval is skipped, and two runs never get in
each other's way. The jobs take your shop's address from the application's own settings
(`DEFAULT_URI`), so there is nothing to enter for it.

The first part of each line is the schedule: `7 * * * *` is seven minutes past every hour,
`* * * * *` every minute, `*/15 * * * *` every quarter of an hour. A control panel that asks for
the schedule and the command separately takes everything from `php` (or `cd`) onwards as the
command. If your host allows nothing more often than every 5 or 15 minutes, use that for the
webhook line — it still beats the fallback by hours.

To try a job before you schedule it, run its command once by hand without the `>/dev/null 2>&1`
part. It prints what it did. Two runs of the same job never get in each other's way.

## Review of the assistant conversations

`configbox:chatadvisor:analyze` · WordPress `wp configbox chatadvisor-analyze` · once per hour

**Set it up:** add this line to the server's scheduler (cron), with your site's folder in place of
`/var/www/your-site` - [Set it up](#set-it-up) above has the steps:

```
7 * * * *    php /var/www/your-site/cli/joomla.php configbox:chatadvisor:analyze >/dev/null 2>&1
```

On WordPress, Magento 2 and Laravel there is nothing to add while WP-Cron, Magento's own cron or
Laravel's scheduler runs; their lines for a server without it are under [Set it up](#set-it-up) too.
On Symfony, the one line for CBX runs it.

You need it when you use the **AI Configurator Assistant**. Every run does three things:

- **It enforces the journal retention.** Conversations older than the retention period set in
  **Settings → AI Configurator Assistant** are deleted. That retention is a promise about visitor
  data — without the scheduled run, nothing deletes old conversations.
- **It writes the lessons-learned reviews.** Conversations that have gone quiet get their
  AI-written review (visible on each conversation in the journal). This part respects the
  "Analyze conversations automatically" setting; the retention part runs regardless.
- **It maintains the recommendations.** After the reviews, everything newly analysed is folded
  into the [Recommendations](../ai-assistant/send-recommendations-to-your-team.md) backlog —
  new evidence joins what is already known, genuinely new problems open new entries, and a
  completed one that visitors hit again opens again, marked **Came back**.
- **It sends the recommendation reminders.** Once a day: the people whose recommendations are past
  their deadline, the supervisor, and who gets new ones (see
  [Work on recommendations](../ai-assistant/send-recommendations-to-your-team.md#the-e-mails)).

A conversation counts as finished after it has been quiet for half an hour, so an hourly run
reviews conversations while they are still fresh.

**Without the job:** no conversation is reviewed and none is deleted, and the recommendations
only move when someone presses a button. **Read them now**
above the list on **AI Assistant → Conversations** does the job's work once: it deletes conversations past
the retention period, reviews up to 3 waiting conversations and brings the recommendations up to
date. Press it again for the next 3. It is meant for trying the assistant out and for a store that
cannot schedule anything; it does not count as a scheduled run, so the line keeps its warning.

## Sending recommendations to the software vendor

`configbox:chatadvisor:relay` · WordPress `wp configbox chatadvisor-relay` · needs no line of its own

You need it only when **Send vendor recommendations to the software vendor** is switched on in
**Settings → AI Configurator Assistant**. The recommendations are sent at the end of every
[review of the assistant conversations](#review-of-the-assistant-conversations), so a store that
schedules that job has this one covered. The command exists to send by hand, and to look at what
would be sent (`--dry-run`). While it is switched off, the vendor recommendations wait for a
person to review and send them by hand — see
[Review what goes to the software vendor](../ai-assistant/review-what-goes-to-the-software-vendor.md).

**Without the review job:** recommendations only go out when someone presses **Read them
now** on Conversations.

## Import from the part sources

`configbox:materials:sync` · WordPress `wp configbox materials-sync` · once per hour

**Set it up:** add this line to the server's scheduler (cron), with your site's folder in place of
`/var/www/your-site` - [Set it up](#set-it-up) above has the steps:

```
23 * * * *   php /var/www/your-site/cli/joomla.php configbox:materials:sync >/dev/null 2>&1
```

On WordPress, Magento 2 and Laravel there is nothing to add while WP-Cron, Magento's own cron or
Laravel's scheduler runs; their lines for a server without it are under [Set it up](#set-it-up) too.
On Symfony, the one line for CBX runs it.

You need it when a [part source](../materials/keep-the-parts-catalogue-in-sync.md) fetches parts
from your ERP — a file, a folder or an address the store reads from. (A source your ERP pushes
into needs nothing.) Every run imports from each active source: what changed since the last run
where the source can tell, and everything once a day, which is also when parts the ERP no longer
lists are marked obsolete.

**Without the job:** the routine cleanup runs the same import, but only as often as **Settings →
Maintenance Intervals** says (24 hours unless you changed it) and only when somebody visits the
site at that time. A price or a part number changed in the ERP can then take a day to reach the
materials lists. **Import** on a part source does one source by hand at any time.

## Webhook delivery

`configbox:webhooks:deliver` · WordPress `wp configbox webhooks-deliver` · every minute

**Set it up:** add this line to the server's scheduler (cron), with your site's folder in place of
`/var/www/your-site` - [Set it up](#set-it-up) above has the steps:

```
* * * * *    php /var/www/your-site/cli/joomla.php configbox:webhooks:deliver >/dev/null 2>&1
```

On WordPress, Magento 2 and Laravel there is nothing to add while WP-Cron, Magento's own cron or
Laravel's scheduler runs; their lines for a server without it are under [Set it up](#set-it-up) too.
On Symfony, the one line for CBX runs it.

You need it when you have a [webhook](../settings/connect-webhooks.md). Every run sends what is
waiting: the events of webhooks set to **Queued**, and a new attempt for every delivery that
failed earlier — the receiver was down, or answered with an error. Failed deliveries are tried
again after 1 minute, 5 minutes, 30 minutes, 2 hours, 12 hours and 24 hours; those times only
hold when this job runs often.

If a run takes longer than a minute, the next one ends at once instead of sending the same things again. On a very busy
server you can also keep it from being started at all: put `flock -n /tmp/cbx-webhooks.lock` in front of `php` in the line.

**Without the job:** the routine cleanup sends what is waiting, but only as often as **Settings →
Maintenance Intervals** says and only when somebody visits the site at that time — a queued event
or a retry can be many hours late. The first attempt of a webhook set to **At once** is not
affected: it is sent while the event happens.

## Check on open payments

`configbox:payments:poll` · WordPress `wp configbox payments-poll` · every 15 minutes

**Set it up:** add this line to the server's scheduler (cron), with your site's folder in place of
`/var/www/your-site` - [Set it up](#set-it-up) above has the steps:

```
*/15 * * * * php /var/www/your-site/cli/joomla.php configbox:payments:poll >/dev/null 2>&1
```

On WordPress, Magento 2 and Laravel there is nothing to add while WP-Cron, Magento's own cron or
Laravel's scheduler runs; their lines for a server without it are under [Set it up](#set-it-up) too.
On Symfony, the one line for CBX runs it.

You need it when you take online payments through a provider the store can ask about a payment
(Stripe, Mollie, PayPal and most others). Normally the store learns that a payment succeeded
twice over: the customer comes back from the provider's page, and the provider sends a
confirmation of its own. Sometimes both get lost — the customer closes the browser, the
confirmation does not arrive. This job asks the provider about every payment that has been open
for half an hour and settles or fails it accordingly.

**PayPal with cards in your shop needs it in any case.** When a customer types their card into
PayPal's fields on your payment page, PayPal checks the card and then waits for your store to take
the money. If the browser closes in exactly that moment, PayPal tells nobody - there is no webhook
for it. This job finds such a payment and takes the money, with the same checks as the payment page:
the payment is still open, the order's total is unchanged, and the customer's bank confirmed the card
(3-D Secure). The order is then placed, at most about 45 minutes later. PayPal keeps such a payment
for a few hours only; after that nothing can be taken any more, and the customer was not charged.

**Without the job:** nothing else does this. Such a payment stays open, and its order unpaid,
until someone looks it up at the provider and settles it by hand on the
[Payments](../orders/track-payments.md) screen. A PayPal card payment as above is never charged:
the customer believes they paid, and there is no order.

## Check of VAT IDs again

`configbox:vatids:recheck` · every hour

**Set it up:** add this line to the server's scheduler (cron), with your site's folder in place of
`/var/www/your-site`:

```
41 * * * *   php /var/www/your-site/cli/joomla.php configbox:vatids:recheck >/dev/null 2>&1
```

You need it when you sell to businesses in other EU countries. When the EU's VIES service does not
answer while an order is placed, the order is marked **VAT ID not verified** (see
[Set up taxes](../commerce/set-up-taxes.md#who-pays-vat)). This job asks VIES again for those
quotes and orders of the last 60 days, up to 50 per run, and records the answer on them. The
Dashboard lists what is still not verified.

**Without the job:** the routine cleanup asks again for a few of them now and then, and you can press
**Check the VAT ID again** on an order yourself.

## Conversion events

`configbox:tracking:send` · every five minutes

**Set it up:** add this line to the server's scheduler (cron), with your site's folder in place of
`/var/www/your-site`:

```
*/5 * * * *   php /var/www/your-site/cli/joomla.php configbox:tracking:send >/dev/null 2>&1
```

You need it when your store's server reports to Google Analytics (Settings, Conversion tracking, **Who
reports to Google Analytics**: your store's server). The job sends the events that are waiting.

**Without the job:** the routine cleanup sends them now and then, while people visit the site. Google
refuses events older than 72 hours.

## Translation of the catalogue

`configbox:translation:run` · every five minutes

**Set it up:** add this line to the server's scheduler (cron), with your site's folder in place of
`/var/www/your-site`:

```
*/5 * * * *   php /var/www/your-site/cli/joomla.php configbox:translation:run >/dev/null 2>&1
```

You need it when CBX translates a [language you added](../settings/add-a-language.md). The job goes on while the page is
closed. It starts nothing by itself. It uses your store's AI key, which your AI provider bills by tokens. A language your own AI agent translates is left to the agent.

**Without the job:** CBX translates only while the page with the progress is open.

## Expired short links

`configbox:configurationlinks:prune` · every hour

**Set it up:** add this line to the server's scheduler (cron), with your site's folder in place of
`/var/www/your-site` - [Set it up](#set-it-up) above has the steps:

```
53 * * * *   php /var/www/your-site/cli/joomla.php configbox:configurationlinks:prune >/dev/null 2>&1
```

On WordPress and Magento 2, WP-Cron or Magento's own cron runs it; there it has no command of its
own yet. On Laravel, the scheduler runs it; on Symfony, the one line for CBX.

You need it when customers make [short links](../products/links-to-a-configuration.md) to their
configurations. A short link works for as many days as you set. When that time is up, this job lets go
of the configuration it holds, and of the uploaded files only that link still needed (the routine
cleanup removes those files). The link itself keeps leading to the product for a year, then it is
removed too.

**Without the job:** the routine cleanup does the same, but only as often as **Settings → Maintenance
Intervals** says and only while people visit the site. Until then an expired link cannot be opened
with its configuration, but the configuration and its files stay on the server.

## Status of shipments

`configbox:shipments:update` · every hour

**Set it up:** add this line to the server's scheduler (cron), with your site's folder in place of
`/var/www/your-site` - [Set it up](#set-it-up) above has the steps:

```
37 * * * *   php /var/www/your-site/cli/joomla.php configbox:shipments:update >/dev/null 2>&1
```

On WordPress, WP-Cron runs it; on Laravel, the scheduler; on Symfony, the one line for CBX.

You need it when you have an account with a carrier. The job asks your carriers where the parcels of
your orders are. You, your customers and your sales partners see the answer at the order. A parcel is
asked about until it has arrived, for 60 days at most.

**Without the job:** the routine cleanup asks now and then, while people visit the site. Customers may
see an old status until then.

## Licence check

`configbox:licence:refresh` · every hour (it checks once a day and does nothing in between)

**Set it up:** only needed where the server does not run PHP through PHP-FPM - the dashboard
lists it under the scheduled jobs then. Add this line, with your site's folder:

```
0 * * * * php /var/www/your-site/cli/joomla.php configbox:licence:refresh >/dev/null 2>&1
```

It checks the licence for your shop's own address - the one its visitors use - so the line needs no
address of its own.

CBX checks your licence once a day. On PHP-FPM the first visit of the day does it after the page has
been sent, so no visitor waits; elsewhere only a visit to the back office can do it, and a shop
nobody works in for three days would pause its add-ons. See
[Your licence and add-ons](../settings/your-licence-and-add-ons.md).

**Without the job:** the licence is checked only while somebody works in the back office. The shop
itself keeps running either way.

## Reminders about recommendations

`configbox:recommendations:remind` · every hour

**Set it up:** add this line to the server's scheduler (cron), with your site's folder in place of
`/var/www/your-site` - [Set it up](#set-it-up) above has the steps:

```
5 * * * *    php /var/www/your-site/cli/joomla.php configbox:recommendations:remind >/dev/null 2>&1
```

On WordPress and Magento 2, WP-Cron or Magento's own cron runs it; there it has no command of its
own yet. On Laravel, the scheduler runs it; on Symfony, the one line for CBX.

You need it when your team works on recommendations (**Recommendations** in the back office):
everybody whose recommendations are past their deadline gets an e-mail about them, the supervisor
one about everybody's, and the people who take on new recommendations a daily list of the new ones.
It runs every hour but sends each of these at most once a day, so the e-mails go out early in the
day. It does not need the AI assistant: recommendations you entered yourself, or that are left from
a time the assistant was on, are reminded of as well.

**Without the job:** the reminders only go out when the review of the assistant conversations runs.
On a store without the AI assistant nobody hears about a missed deadline.

## Jobs that need no schedule

- **The routine cleanup** — abandoned carts, expired temporary customers, upload files nobody
  refers to any more (`configbox:uploads:sweep` does the same on request) and the authoring
  assistant's old conversations. It runs during normal visits, as often as **Settings →
  Maintenance Intervals** says.
- **The materials check** (`configbox:materials:verify`) runs by itself after every change to a
  materials list. The command is for deploy scripts.

## How to tell that the jobs run

Nobody can look into a server's scheduler from the back office, so CBX goes by the result: every
run of a job leaves a note of when it ran. A job that matters on your site and has no recent run
is reported in two places.

**On the screen of the feature.** A yellow notice under the title of **Materials → Part
sources**, **Webhooks**, **Payment Methods** and **Payment providers** says what is not happening and links to this
page. When the job runs, or when your site does not need it, there is no notice.

| The notice says | What it means |
|---|---|
| **… The job for it has never run on this site.** | No scheduled run has happened since the store was set up or updated. Set the job up as described above. |
| **… The job for it last ran … and has not run since.** | The job ran and stopped — the scheduler entry was removed, the path changed, or the server's PHP changed. Run the command by hand to see the error. |

The notice comes back when a job has not run for a while: 3 hours for webhook delivery, 6 hours
for the check on open payments, a day for the others.

**AI Assistant → Recommendations** always shows a line about the review job, also when it is fine.
**Conversations** shows one while conversations are waiting to be read, or when the job does not run:

| The line says | What it means |
|---|---|
| **Scheduled analysis: last ran …** | The job runs. The line names the time and what the run did. |
| **The scheduled analysis has never run on this site.** | Set the job up as described above. |
| **The scheduled analysis has not run for … days.** | The job ran once and stopped. Run the command by hand to see the error. |
| **The scheduled analysis is running right now.** | A run is in progress. |
| **The AI assistant is switched off or has no API key …** | Nothing to schedule until the assistant is set up. |

**On the dashboard.** The **Health** list shows **Scheduled jobs - … are not running** and names
each job that is missing. When every job your site needs runs, the item is not there.

A run started by hand in the back office — **Read them now**, **Import** on a part source —
does not count as a scheduled run, and neither does the routine cleanup: the notice stays until
the scheduler itself has run the job.

## Troubleshooting

**The notice still says "never run" after the job was added.** Wait for the job's next turn (the
next full hour for the hourly ones), then reload the screen. If it has not changed, run the
command by hand as the same user — a wrong path or a PHP version that is too old shows as an
error there.

**The notice comes back from time to time.** The job runs less often than it should, or stops
now and then. Check the schedule of its line, and whether the server was down.

**"The analysis is already running" after pressing the button.** The scheduled job or a colleague
started a run. Try again in a few minutes.
