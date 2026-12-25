---
sidebar_position: 5.5
sidebar_label: Dates that depend on each other
description: Limit the dates a customer can pick, let one date follow from another, and price or show things by the days between them.
---

# Ask for dates that depend on each other

> **Audience:** store admins · **Scope:** calendar questions: limits, dates calculated from other answers, days between dates · **Last reviewed:** 2026-12-22

**What this does** — Lets customers pick only dates that work for you: not before the day after tomorrow,
not after the end of the season, or not before the delivery date plus the days of hire. The days between
two dates can also decide what a customer is asked and what they pay.

The example is a pressure washer for hire, with the questions **Delivery** (calendar), **Days of hire**
(text box for whole numbers), **Pick-up** (calendar) and **Contact for the service visit**.

![The hire in the configurator: the earliest pick-up is the delivery date plus five days](./img/dates-storefront.webp)

## Limit the dates of one question

Open the calendar question from the product tree. **Do you want to set a minimum date?** and **Do you
want to set a maximum date?** each offer:

| Choice | The limit is | Use it for |
|---|---|---|
| **No** | none | any date will do |
| **Yes, a number of days from today** | today plus that many days, moving on every day | "two days' notice"; 0 is today, a negative number lies in the past |
| **Yes, a fixed date** | that day | the end of a season or an offer |
| **Yes, a calculated date** | the date a calculation returns | a date that depends on other answers |

The two are independent: a number of days for the earliest date and a fixed date for the latest is fine.

## Let one date follow from another

*Pick-up is possible from the delivery date plus the days of hire.*

1. **Build the calculation.** Add a [formula](../pricing/build-a-calculation.md), for example "Earliest
   pick-up". From **Functions** under **Other terms**, drag **Date plus days** into the calculation. Then
   fill its two slots: the date in *Delivery* into **Date**, and the entry in *Days of hire* into
   **Number of days**. Save.

   ![The formula: Date plus days, with the delivery date and the days of hire](./img/dates-calculation.webp)

2. **Use it as the limit.** Open *Pick-up*, set **Do you want to set a minimum date?** to **Yes, a
   calculated date**, and pick "Earliest pick-up" under **Calculation for the earliest date**. Save.

   ![The question Pick-up with its calculated minimum date](./img/dates-limits.webp)

3. **Check it live.** Pick a delivery date and enter the days: the earliest date under *Pick-up* follows
   at once.

> **The calculation has to return a date, not a number of days.** **Date plus days** does; **Days
> between** does not. The list offers all of the product's formulas, also those that return a number. For "30 days from today", put **Today** and the number 30 into **Date plus days**.

## Show or hide by the days between two dates

*Hires of two weeks and more include a service visit, so ask for a contact.*

1. Open the question to show, here *Contact for the service visit*, and click **Change** in its **Rule**
   section.
2. Under **Other conditions**, click **Days between two dates** and drag a condition into the rule area.
3. Pick the two dates, *Delivery* and *Pick-up*, leave the operator at **is or above** and enter **14**.
   Either date can also be **Today**.

   ![The rule: days from Delivery to Pick-up is or above 14](./img/dates-rule.webp)

4. **Save** in the editor, then save the question.

## Charge by the day

Build a formula with **Days between**: put *Delivery* into **From date** and *Pick-up* into **To date**,
then multiply by the price for a day, such as `12`. A calendar question has no price of its own, so attach the
formula to another question as its **Price Calculation**, here *Days of hire*.
From Monday to Wednesday is 2 days; if you charge for both, add 1.

## What the customer sees

- The earliest and latest date stand under the field, and the calendar offers only the days between them.
- A calculated limit follows the answers without reloading the page. While an answer it needs is missing,
  there is no limit yet.
- When another answer changes and the date picked is no longer allowed, the question's setting **What
  happens, if the current answer becomes impossible?** decides, as for every other answer.

## When a cart waits too long

A cart can wait for weeks. The date in it was fine when the customer picked it, but may lie before your
earliest date by the time they order. The calendar question's setting **Stop the checkout when the date is
no longer allowed?** decides what happens then:

- **Yes** (the default, also for the questions you have already): the cart shows a message on the product,
  for example "Pick-up (11 January): The earliest date is 20 February", with a link to the question. The
  checkout opens once the customer has picked another date.
- **No**: the cart can be ordered with the old date.

The setting covers the minimum and the maximum date, and orders placed by AI assistants as well. A customer
can still **request a quote** with an old date, and accept a quote you have sent: check its dates before you
send it.

## Good to know

- **The limits hold everywhere**, not only in the calendar: a date sent by an AI assistant or through the
  API is refused as well, and the answer names the limit.
- **"Today" is the day in your store's time zone** (Settings, Time zones), the same for every customer.
- **The number of days is negative** when the second date is the earlier one, and 0 on the same day.
- **A missing date never meets the condition.** With a rule that *hides* a question, the question
  therefore shows until both dates are picked.
- **A default date is filled in only while it is within the limits.** With "a number of days from today",
  a fixed default date falls out of them sooner or later; the question then starts empty.
- **CBX refuses limits that leave no day**, such as a latest date before the earliest one. It cannot check
  this for calculated limits, so try those out. It does not refuse a fixed earliest date with a latest date
  counted from today either: that opens up by itself as the days pass.
- **You can show a calculated date** in a [text with calculated values](show-calculated-values.md). It appears
  in your store's date format, and as a dash while an answer is missing.

## Troubleshooting

- **The calculated limit does not show.** Pick every date the calculation reads. If there is still none,
  the calculation returns a number of days instead of a date: use **Date plus days**.
- **The limit is one day off.** Decide whether the first day counts, and add or take away 1.
- **A customer cannot check out.** A date in their cart is no longer allowed; the message in the cart names
  it. To let such carts through, set **Stop the checkout when the date is no longer allowed?** to **No**.
- **"Days between two dates" is not in the rule editor.** The product has no calendar question yet.

## See also

- [Add pages and questions](add-pages-and-questions.md) — all question types.
- [Build a calculation](../pricing/build-a-calculation.md) — formulas and where to attach them.
- [Build a rule](../rules/build-a-rule.md) and the [rule recipes](../rules/rule-recipes.md).
