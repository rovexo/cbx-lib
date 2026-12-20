---
sidebar_label: Read the conversation journal
sidebar_position: 4
description: Every assistant conversation, its signals, the full timeline of what happened, and the AI-written lessons review.
---

# Read the conversation journal

> **Audience:** store owners, shop managers and whoever improves the store · **Scope:** the
> Conversation Journal screens and how to read them · **Last reviewed:** 2026-12-13

**AI Assistant → Conversation Journal** lists every conversation visitors had with the
assistant. Because it shows visitors' words verbatim, only the platform's highest privilege sees
it — on Joomla that is Super Users.

## The list

![The conversation journal](./img/journal.jpeg)

Each conversation is one row with a public reference (like CADV-ABC123) that other reports can
point at. The **signal chips** tell you at a glance what happened:

- **Selections** — how many configuration changes the assistant made.
- **cart** — the configuration reached the cart.
- **refused** — selection attempts the rules rejected.
- **wish** — items the assistant filed on [the wishlist](work-the-wishlist.md).
- **unfulfilled** — wishes that a concrete visitor request triggered: someone asked for
  something in vain. The strongest demand signal in the journal.
- **error** — turns that failed technically.
- **Tone** — the visitor's mood as judged from their wording, once the conversation is analyzed.

The stat cards above the list sum the same signals over everything on show.

### Visitors, AI agents or both

When your customers let their own AI assistants shop for them, those sessions are listed here
too, marked **AI agent**, with the assistant's name and who it acted for. The switch **Show what
came from** at the top chooses what you see: **Humans** (what visitors said to your own
assistant), **Agents** (what customers' assistants ran into) or **Both**, which is what the screen
opens with. The picture above shows **Humans**. The switch is part of the page address, so a
bookmark keeps it. How the agent sessions are recorded and read:
[Let your customers' AI assistants shop](let-your-customers-ai-assistants-shop.md).

### Narrow the list

Press **Filters** (top right) to show the filter row. It stays out of the way until you ask for
it, and is there on its own whenever a filter is active.

- **Last activity** — counts the day of a conversation's latest message. **1d**, **1w** or **1m** show the conversations that were active in the last
  day, week or month. **Custom** takes a first and a last day; both days are included. **All**
  removes the date filter.
- **Product** — one product's conversations.
- **Search** — references, messages and what the assistant did.
- **Signals** — tick one or more. Ticking several shows only the conversations that have all of
  them. The info icon next to each signal says what it keeps:
  - **With errors** — at least one turn ended in a technical error instead of a proper answer.
  - **With wishes** — the assistant put something on [the wishlist](work-the-wishlist.md),
    including gaps it noticed on its own, without being asked.
  - **With unfulfilled** — a visitor asked for something the shop could not do. Narrower than
    With wishes: only the wishes that a visitor's own request led to.
  - **With refusals** — the shop turned down at least one choice the assistant tried to make, for
    example an answer that does not exist or that the rules do not allow at that point.
  - **Did not stick** — the shop accepted a change, but when the assistant checked the
    configuration afterwards it was not there.
  - **Check findings** — sessions of customers' AI agents in which the store's own checks noticed
    something. Conversations with visitors never have findings.
  - **Ignored a cue** — at least one turn in which it was already clear what to do (which line the
    visitor meant, a removal waiting for their yes) and the assistant did nothing. Recorded for
    visitor conversations.
  - **Made selections** — the assistant changed at least one choice in the configuration.
  - **Reached cart** — the assistant or the AI agent put the configuration into the cart.
  - **Unhappy visitor** — the analysis judged the visitor's tone negative or mixed. Only analysed
    conversations can match.
  - **Unanalyzed** — no current review: never analysed, or the visitor carried on after the last
    analysis.
  - **Review given up** — the review failed several times, so it is not tried again automatically. Each try costs money
    at your AI provider. Open the conversation to see why, and choose **Try again**.

Every filter applies in place: the list, the numbers above it and the page links change without
the page reloading, and the list dims while the new one loads. The address changes with it, so
a filtered list can still be bookmarked or sent to a colleague, and the browser's Back and Forward
buttons step through the filters you used. **Clear all filters** brings the whole journal back.

### Is the scheduled analysis running?

The line under the introduction answers that. It tells you when the
[scheduled job](../getting-started/schedule-the-recurring-scripts.md) last ran and what it did, and
turns into a warning when the job has never run or has not run for more than a day — with a link to
the instructions for setting it up.

**Run the analysis now** does what the scheduled job does, once: it deletes conversations past the
retention period, reviews up to 3 conversations that are waiting, and brings the
[recommendations](send-recommendations-to-your-team.md) up to date. The button shows that it is
working and then says what happened, including how many are still waiting. When nothing else is
waiting, it also tries reviews that failed before. It is a stopgap for a
store without the scheduled job, and a way to check that the assistant's key works.

## One conversation

![One conversation: signals and the full timeline](./img/conversation.jpeg)

Click a row to open the conversation. **Close** (top right) brings you back to the list you came
from, with the same filters and page.

The detail page shows the full timeline, top to bottom, exactly as it happened:

- **Bubbles** — the visitor's messages and the assistant's replies.
- **Reasoning lines** — the assistant's own one-sentence rationale before each action. Visitors
  never see these; they exist for you.
- **Tool chips** — every action with its outcome, color-coded: green selections, red refusals,
  amber "needs confirmation", blue lookups.
- **Page and cart actions** — when the assistant switched the visitor's page, pointed at a
  question, added to the cart, or worked the basket — changed a quantity, removed a line, copied
  one, reopened one for editing, or asked which line was meant — the row names the action, its
  category and the assistant's stated reason for taking it right then. A removal shows twice: once
  where the assistant asked, and once where the visitor's yes let it through.
- **Wishlist items** — collapsed to their category and title; expand for the details and the
  visitor's original words.
- **Selections changed in this turn** — a before/after comparison of the whole configuration,
  expandable per turn.

## The lessons review

Each conversation gets one AI-written review, shown in the **Lessons learned** box above the
timeline:

- **A summary** — two sentences: what the visitor wanted, and whether they got it.
- **The findings, by who can act on them** — one block per group, with the number of findings in
  it: **Catalog & marketing**, **Product owner**, **Developers**, **Software vendor** and **The
  whole team**. These are the same five groups the
  [Recommendations](send-recommendations-to-your-team.md) screen filters by. A group with nothing to act on is
  left out.
- **Each finding** is a headline to scan, a sentence or two of detail, and — set apart — what the
  visitor actually said, where there is a quote.
- **The recommendation it counts towards** — a finding links to its recommendation once the
  conversation has been folded into the list; other recommendations the conversation counts
  towards are listed under their group.

Reviews are written automatically by the
[scheduled job](../getting-started/schedule-the-recurring-scripts.md) once a conversation has
gone quiet, or by hand with the **Analyze** button (**Re-analyze** once one exists). It takes a few
seconds, and the button says so while it runs. A review older than the conversation's last
activity is marked as out of date — review it again for a current one.

Reviews written before this layout existed are shown as they were written, under **Review notes**.
Nothing needs doing; **Re-analyze** sorts one into the groups if you want that.

The reviews are what the [Recommendations](send-recommendations-to-your-team.md) are built from,
so the more conversations carry one, the more complete that list is.
