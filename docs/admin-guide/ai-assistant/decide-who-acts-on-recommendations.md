---
sidebar_label: Decide who acts on recommendations
sidebar_position: 5.5
description: Name the people who act on what visitors ask for - per group, or everything through one supervisor - and who reads what goes to the software vendor.
---

# Decide who acts on recommendations

> **Audience:** store owners and shop managers · **Scope:** the people behind the recommendations —
> each group's people, the supervisor, the reviewer for the software vendor, the setup assistant step
> and the area **Conversations** of a role · **Last reviewed:** 2026-12-27

The conversations with your AI assistant turn into [recommendations](send-recommendations-to-your-team.md):
missing product information, things visitors wanted and did not get, likely faults, unhappy
visitors, and ideas for the software vendor. This page is about **who gets them**. You pick
people on the same screen where you choose who decides approvals: user accounts of your website, found by typing a
name or an e-mail address.

## Two ways to work

| | With a supervisor | Without a supervisor |
|---|---|---|
| New recommendations go to | the supervisor only | the people of the recommendation's group |
| Who hands them out | the supervisor, with a deadline | nobody needs to — the group's people take them |
| Who works on them | whoever the supervisor handed them to | whoever took them |
| Who marks them completed | the supervisor, after the work is **Ready for review** | the people working on them |

Choose **with a supervisor** when one person should keep the overview and decide what gets done
first. Choose **without** when each team already knows its own work.

## Set it up under Permissions

Open **Permissions > Who handles what**, table **What visitors ask for in the AI chat**. Choosing needs
**Conversations** on **Manage** ([who may do what](../settings/decide-who-may-do-what.md)).

Press **Change** on **New recommendations**:

1. **Route all recommendations through a supervisor** — switch it on for the supervisor way of
   working.
2. **Supervisor** — shows while the switch is on. Type a name or an e-mail address and pick the
   person. One person: they are the single place everything arrives. Full administrators, and anybody
   whose role has **Conversations** on **Manage**, can step in for them.
3. **Who acts on what visitors ask for** — one list per group: **Catalog & marketing**, **Product
   owner**, **Developers** and **The whole team**. **Add** searches every account of your website;
   **Remove** takes somebody off. Without a supervisor these people get their group's
   recommendations directly. With a supervisor they are the people the supervisor hands them to
   first (the supervisor can still pick anybody).
4. Press **Save**. Nothing changes before you save.

An account marked **Cannot open the back office** gets the e-mails but cannot open the links in
them. Give it access to the back office, or pick somebody who has it.

The **Software vendor** group has no people: its recommendations go to the software vendor through
the Insights Hub (see [Review what goes to the software vendor](review-what-goes-to-the-software-vendor.md)).
While they are not sent automatically, the row **Wishes to the software vendor** holds **Who reviews what
goes to the software vendor**: the person who reads them first. Leave it at **The supervisor** to let the
supervisor do it.

## Set it up in the setup assistant

If you chose **AI assistant on your website** in the setup assistant, its step **Who acts on what
visitors ask for** asks the same questions in short:

- **Supervisor** — you, somebody else (type to search), **No supervisor**, or **Decide later**.
- **The people for each group** — one person per group, or **Nobody yet**.

You can add more people per group later under **Who handles what**.

## Who sees what

- **The supervisor** sees every recommendation.
- **The people of a group** see their group's recommendations when there is no supervisor. With a
  supervisor they see only what is handed to them.
- **Whoever a recommendation is handed to** sees it, in any way of working — also a regional sales
  manager.
- **Full administrators**, and everybody whose role has **Conversations**, see all of them. With
  **Manage** they can also hand them out and complete them.
- **Everybody else** sees no Recommendations menu item at all.
