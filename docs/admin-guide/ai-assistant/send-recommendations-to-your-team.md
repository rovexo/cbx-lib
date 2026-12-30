---
sidebar_label: Work on recommendations
sidebar_position: 6
description: The list of what your assistant's conversations say your store should do - who has each one, by when, its notes and status, and your own recommendations next to them.
---

# Work on recommendations

> **Audience:** store owners, shop managers and the people recommendations are handed to ·
> **Scope:** the Recommendations screen — the list and its filters, several at once, the page of one
> recommendation, handing out, deadlines and notes, your own recommendations, the dashboard panel and the e-mails ·
> **Last reviewed:** 2026-12-27

**AI Assistant → Recommendations** is what the conversations with your AI assistant say your store
should do — and who is doing it. The list keeps itself up to date: as conversations are analysed,
new evidence joins a recommendation the list already has or opens a new one. Each one shows the
visitors' own words behind it, how much it helps and how much work it is, who has it, its deadline and
the notes of the people working on it.

Who gets which recommendations is set in
[Decide who acts on recommendations](decide-who-acts-on-recommendations.md). The line under the list
says how your store works: new ones go to a supervisor first, or straight to the people of each group.

![The Recommendations screen: the tabs, the shortcuts and the list in its groups](./img/recommendations.webp)

## The list

The tab **To do** holds what your team can do, in groups:

- **Ready for your review** — done by the person who had it. Check it and complete it.
- **Do first** — helps a lot for the work it takes.
- **Worth doing** — helps about as much as it costs.
- **Later** — more work than it helps.

Each row shows the title, whom it is for, how often it came up and a visitor's words. **Helps** and
**Work** are two small meters from 1 to 5. Marks say what stands out: **Past the deadline**, **Came back**
(it was completed and visitors ran into it again) or **Keeps people from buying**.

### Narrow it down

The shortcuts above the list show their numbers: **Needs action**, **For you**, **Ready for your review**,
**Nobody has it yet**, **Past the deadline**. **Filters** has the rest: status, group, person, who wrote it
and where it came from. What is in use shows as a small label; click it to take it away. The filters
are part of the page address, so a filtered list can be bookmarked.

### Several at once

Tick recommendations, and buttons for them appear above the list (on a phone at the bottom):

- **Let the assistant work on these** — opens the back office's assistant with a message about exactly those.
- **Dismiss…** — asks for one reason and keeps it with each of them.

If one of them cannot be changed, the others are, and the screen says which one stayed and why.

## Have them worked on by AI

- **The assistant in this back office** — **Work through them** opens the
  [AI Backend Assistant](run-your-store-with-the-backend-assistant.md) with the message already in the
  box. Send it, and it proposes a change for each recommendation, makes it when you agree and completes
  the recommendation. What it may change is what you may change, limited by the setting **What the assistant may do**: at
  first the catalogue, not the store settings. Shown when that assistant is switched on.
- **Your own AI agent** — it can deal with all the recommendations for you. The panel shows the MCP address
  to connect it to; **Use your own agent** adds a key and the message to give your agent. See
  [Work through the recommendations](connect-your-own-ai-assistant.md#work-through-the-recommendations).
  Shown to those who may read the conversations, because such a key can read every conversation.

## The page of one recommendation

![One recommendation: where it stands, what to do, who has it, and what happened so far](./img/recommendation-detail.webp)

Click a row to open it. The steps under the title say where it stands, the buttons below them what you
may do now. Then comes **What to do**, what visitors said with the conversation each quote comes from, the
ready-made brief for a developer where there is one, and **What happened so far**: every change and note,
the oldest first. At the side: who has it and by when, whether it is worth it, and its details.
The arrows at the top go to the next one of your list.

Everything saves without loading the page again. If something is missing, the message stands at the field.

### The statuses

| Status | Means |
|---|---|
| **Open** | Nobody started yet |
| **In progress** | Somebody works on it |
| **Ready for review** | The work is done and waits for the supervisor (or whoever wrote it) to check |
| **Completed** | Done |
| **Dismissed** | Not worth doing — always with the reason |

**Hand it in for review**, **Mark as completed** and **Send it back** ask for a word about it, which you may
leave out. **Dismiss** needs a reason. Completed and dismissed ones can be reopened.

### Handing it out, and deadlines

Whoever manages a recommendation (the supervisor, or without one the group's people) presses **Hand it to
somebody**, or **Change person or deadline** when somebody has it already:

1. Choose the person — the group's people, the supervisor and you are listed; **Somebody else** searches
   every account.
2. Set a deadline if you like.
3. Write **A word for them** — it goes into their e-mail.
4. Press **Hand it over**.

Without a supervisor, the people of the group can simply take it themselves.

### Notes

Write what you did, found or need at the end of **What happened so far** and press **Add the note**. Notes stay with the
recommendation, with your name and the time.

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

## The other tabs

- **For the software vendor** — wishes for CBX itself, which your team cannot do. See
  [Review what goes to the software vendor](review-what-goes-to-the-software-vendor.md).

People who may read the conversations (their role has **Conversations**) also see:

- **What visitors asked for** — what visitors wanted and the assistant could not do, in their own words,
  grouped by kind. **Asked 5 times** means five visitors. Switch between the last 30 days, 90 days and all
  time.
- **How the assistant is doing** — its last 30 days: how many conversations reached the cart, how many
  visitors were unhappy, got a refusal, or made a choice that did not stick. **Compare with earlier
  months** opens a table with one row per 30 days. **Your recommendations, last 30 days** counts what was
  new, completed and came back.

When analysed conversations are not in the list yet, a line above it says how many. **Bring them in now**
adds them at once.

**Came from** in the filters narrows everything to visitors, to your customers' own AI agents, or both — see
[Let your customers' AI assistants shop](let-your-customers-ai-assistants-shop.md).

## Troubleshooting

**Somebody does not see the Recommendations menu item.** They are named for nothing: no group, not
the supervisor, nothing handed to them, and their role does not have **Conversations**. Name them under
**Permissions > Who handles what**, hand them a recommendation, or give their role **Conversations**.

**A link in an e-mail does not open.** The account cannot sign in to the back office — see
[Decide who acts on recommendations](decide-who-acts-on-recommendations.md).

**A bookmark points at Conversation Insights.** That screen was merged into this one; the old address
opens Recommendations.
