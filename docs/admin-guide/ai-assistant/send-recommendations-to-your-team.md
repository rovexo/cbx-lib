---
sidebar_label: Work on recommendations
sidebar_position: 6
description: The list of what your assistant's conversations say your store should do - who has each one, by when, its notes and status, and your own recommendations next to them.
---

# Work on recommendations

> **Audience:** store owners, shop managers and the people recommendations are handed to ·
> **Scope:** the Recommendations screen — the list and its filters, the detail with its status,
> handing out, deadlines and notes, your own recommendations, the dashboard panel and the e-mails ·
> **Last reviewed:** 2026-12-14

**AI Assistant → Recommendations** is what the conversations with your AI assistant say your store
should do — and who is doing it. The list keeps itself up to date: as conversations are analysed,
new evidence joins a recommendation the list already has or opens a new one. Each one shows the
visitors' own words behind it, its **payoff** (how much it helps for the work it takes), who has it,
its deadline and the notes of the people working on it.

Who gets which recommendations is set in
[Decide who acts on recommendations](decide-who-acts-on-recommendations.md). The line at the top of
the screen says how your store works: everything through a supervisor, or each group's people
directly.

![The Recommendations screen: what waits for you, the filters and the list](./img/recommendations.jpeg)

## What waits for you

Under the line about how your store works, short links say what needs you right now — for example
**2 ready for your review**, **3 handed to you**, **5 new, nobody has them yet**, **1 past the
deadline**, or recommendations for the software vendor waiting for your review. Each one opens the
list filtered to exactly those.

## The list and its filters

- **The status tabs** — **Needs action** (open, in progress and ready for review), each status on
  its own, and **All**.
- **For** — one group: Catalog & marketing, Product owner, Developers, Software vendor, The whole
  team.
- **Who has it** — anybody, you, nobody yet, or a person (type to search when there are many).
- **Written by** — the conversation analysis, or a person.
- **Past the deadline only.**

**Show what needs action** puts every filter back. The filters are part of the page address, so a
filtered list can be bookmarked.

Each row shows the payoff on the left — the higher, the sooner it is worth doing — then the title,
its status, its group and marks such as **Overdue**, **Came back** (it was completed and visitors
ran into it again) or the name of the person who wrote it. On the right: who has it, the deadline,
and how many conversations and notes it has. Rows that are ready for review are listed first.

## The detail

Click a row to open the recommendation. On the left: what it is about, **What visitors said** with
the conversation each quote comes from, the ready-made brief for a developer where there is one, and
the **Notes** of the people working on it. On the right: the status, who has it, the payoff and the
**History** of every change.


### The statuses

| Status | Means |
|---|---|
| **Open** | Nobody started yet |
| **In progress** | Somebody works on it |
| **Ready for review** | The work is done and waits for the supervisor (or whoever wrote it) to check |
| **Completed** | Done |
| **Dismissed** | Not worth doing — always with the reason |

The buttons under **Status** offer what you may do now, for example **Start - in progress**,
**Ready for review**, **Mark completed**, **Send back - needs more work** or **Dismiss**. Write the
reason into **Note with the change** before you press **Dismiss**. Completed and dismissed ones can
be reopened.

### Handing it out, and deadlines

Whoever manages a recommendation (the supervisor, or without one the group's people) uses **Who has
it**:

1. **Hand it to** — the group's people, the supervisor and you are listed; **Somebody else…**
   searches every account.
2. **Deadline** — optional.
3. **A word for them** — goes into their e-mail.
4. Press **Hand it over**.

Without a supervisor, the people of the group can simply press **Take it**.

### Notes

Write what you did, found or need into the box under **Notes** and press **Add the note**. Notes
stay with the recommendation, with your name and the time.

## Who does what

**With a supervisor:**

1. New recommendations come to the supervisor.
2. The supervisor dismisses them, or hands them to somebody with a deadline.
3. That person gets an e-mail, finds the recommendation on their dashboard, sets it **in progress**,
   adds notes and sets it **Ready for review** when done.
4. The supervisor gets an e-mail, checks it and marks it **completed** — or sends it back with a
   note.

**Without a supervisor**, the people of a group take a recommendation, work on it and mark it
completed or dismiss it themselves.

## Your own recommendations

Something you learned yourself — from a phone call, an e-mail, a visit — goes on the same list:
press **Add a recommendation**, give it a title, what it is about, the group, how much it helps and
how much work it is (that makes its payoff), and what it is based on. You can hand it to somebody
with a deadline at once. From then on it is worked on exactly like the ones from the conversations.
The supervisor (and Super Users) can add recommendations for every group; without a supervisor the
people of a group add them for their own group.

## On your dashboard

Everybody who has recommendations to act on sees **Your recommendations** on the dashboard (a
regional sales manager on their home page): how many are handed to them, how many they work on, how
many are past the deadline, what is ready for their review, what is new and has nobody yet — each
a link into the list — and the few that need them first.

## The e-mails

| E-mail | Goes to | When |
|---|---|---|
| **For you: …** | the person it was handed to | when it is handed to them |
| **Ready for review: …** | the supervisor (else whoever wrote it) | when it is set ready for review |
| **Sent back to you: …** | the person working on it | when the review sends it back |
| **Completed: …** | whoever wrote it, the supervisor and the person who had it | when it is completed |
| **Past their deadline** | the person who has them, and the supervisor | once a day while it is overdue |
| **New recommendations** | the supervisor, else each group's people | once a day when new ones came in |

Every e-mail is in the reader's own language and links straight to the recommendation. The daily
e-mails go out with the scheduled job
[Reminders about recommendations](../getting-started/schedule-the-recurring-scripts.md#reminders-about-recommendations),
whether or not the AI assistant is switched on — without that job (or the review of the assistant
conversations, which sends them too) there are no reminders.

## The figures and the sections under the list

People who may read the conversation journal (Super Users) see more on this screen:

- **The band** — how many recommendations wait for someone to act, and over the last 30 days how
  many were **New**, **Completed**, and **Came back**.
- **Fold them in now** — brings conversations analysed since the last run into the list at once.
- **Sharing with the software vendor**, **How the assistant is doing** and **What visitors asked
  for and did not get** unfold under the list. See
  [Review what goes to the software vendor](review-what-goes-to-the-software-vendor.md).
- **Show what came from** narrows everything to what came from visitors, from your customers' own
  AI agents, or both — see [Let your customers' AI assistants shop](let-your-customers-ai-assistants-shop.md).

### How the assistant is doing

A table with one row per 30-day period: how many conversations reached the cart, and how often the
visitor was unhappy, a selection was refused, a change did not stick, a cue was ignored, a turn
failed, and how many conversations were reviewed. A period without conversations shows a dash.

### What visitors asked for and did not get

The raw feed behind the recommendations: every request a visitor made that the assistant could not
fulfil, in the visitor's words, grouped by kind. **Asked 5x** means five visitors. Switch between
the last 30 days, 90 days and all time.

## Troubleshooting

**Somebody does not see the Recommendations menu item.** They are named for nothing: no group, not
the supervisor, nothing handed to them. Add them in the Settings, hand them a recommendation, or give
their group the permission **See all recommendations**.

**A link in an e-mail does not open.** The account cannot sign in to the back office — see
[Decide who acts on recommendations](decide-who-acts-on-recommendations.md).

**A bookmark points at Conversation Insights.** That screen was merged into this one; the old address
opens Recommendations.
