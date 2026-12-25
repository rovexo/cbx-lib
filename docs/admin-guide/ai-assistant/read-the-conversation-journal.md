---
sidebar_label: Read the conversations
sidebar_position: 4
description: What visitors asked the assistant, how far they got, what went wrong, and what each conversation taught you.
---

# Read the conversations

> **Audience:** store owners, shop managers and whoever improves the store · **Scope:** the
> Conversations pages and how to read them · **Last reviewed:** 2026-12-22

**AI Assistant → Conversations** lists every conversation visitors had with the assistant, from their first message on,
in the product finder, the configurator and the cart. Because it shows visitors' words as they wrote them, only the
platform's highest privilege sees it – on Joomla that is Super Users.

What is said in the checkout and on the quote request is not kept, because it holds personal details. A conversation that
goes on there ends with "Went on to the checkout".

## The list

![The conversations](./img/journal.webp)

Each row is one conversation. It shows the first message, how many messages the visitor wrote, the product, how far the visitor
got, and when. If something went wrong, that is said below the message: the assistant did not answer, or the visitor left
after something was not possible. Click a row to read the conversation.

### How far visitors got

The four figures at the top count the conversations that got at least that far:

- **Conversations** – all of them.
- **Configured something** – at least one answer was chosen with the assistant.
- **Put it in the cart** – the configuration went into the cart. It does not matter whether the visitor or the assistant
  pressed the button.
- **On to checkout or quote** – the visitor went on with the assistant, asked for a quote or ordered.

Press a figure to see only its conversations, and press it again to see all of them.

A row says **Asked for a quote** or **Ordered** where that is known. An order with online payment counts once it is paid.
Two things to keep in mind:

- This is recorded since CBX 3.8.472. Of older conversations it is known only where the cart still says so.
- Orders of the classic checkout, and of Magento's own checkout, are not seen here. So "no order" does not prove that
  nobody bought.

### Narrow the list

Every choice applies at once, and the address of the page follows. So you can bookmark a narrowed list, send it to a
colleague, and step back with the browser's Back button.

- **Search** – looks in what was said. The words you searched for are marked.
- **When it was last active** – the last 24 hours, 7 or 30 days, or days of your own. Both days are included.
- **Product** – one product's conversations.
- **What happened** – tick one or more. A conversation is shown if **any** of them applies. The number beside each says
  how many there are.

| Under **What happened** | It means |
|---|---|
| The assistant did not answer | a message ended in a technical error |
| Left after something was not possible | the last thing that happened was a no, and nothing went into the cart |
| Went in circles | a change did not hold, or the same question was set three times or more |
| Visitor was unhappy | the AI judged the visitor's tone negative or mixed |
| The assistant missed a hint | it was clear what to do, and the assistant did nothing |
| Asked for something you do not have | see [the wishlist](work-the-wishlist.md) |
| Led to a recommendation | it counts towards one of the [recommendations](send-recommendations-to-your-team.md) |
| Configured and left | something was configured, nothing went into the cart |
| Not learned from yet | the AI has not read it, or it went on since |
| Could not be read by the AI | reading failed several times and is not tried again by itself, because each try costs money. Open the conversation to see why, and press **Try again** |

### Customers' AI agents

The second tab lists what your customers' own AI assistants did in your store. One row stands for one assistant on one
day: for which customer, how many steps, and how it ended. How these sessions come about:
[Let your customers' AI assistants shop](let-your-customers-ai-assistants-shop.md).

### Are the conversations being read?

The AI reads each conversation once it has gone quiet, and writes down what it teaches you. The
[scheduled job](../getting-started/schedule-the-recurring-scripts.md) does that. The line above the list says how many are
waiting, and warns you if the job never ran or has not run for more than a day.

**Read them now** does what the job does, once, for up to 3 conversations. It also deletes conversations that are past the
retention period and brings the [recommendations](send-recommendations-to-your-team.md) up to date.

## One conversation

![One conversation](./img/conversation.webp)

The page shows the conversation as it happened. Lines across it say where the visitor was: in the product finder,
configuring a product, in the cart. Between the messages you see what was done:

- **Assistant chose** and **Visitor chose on the page** – which answers were chosen, and by whom.
- **Took the visitor to** – the question or page the assistant showed them.
- **… was not possible** – what was refused, and why.
- **Put in the cart** and everything else that was done in the cart.
- **Asked for something you do not have** – what was missing.

Beside it stand how far the visitor got, with links to the quote and the order (they open in a new tab), what they ended up
with, and who it was if they were signed in. **Technical details** holds the conversation's number, the AI model and the tokens.

![A conversation that became a quote and an order](./img/conversation-order.webp)

**Every step, word for word** below the conversation shows everything the assistant asked of your store and got back. You
rarely need it. It helps a developer to find out why something went wrong. **Save as a text file** gives you all of it to
hand on.

The arrows at the top lead to the next and the previous conversation of the list you came from. **Conversations** leads
back to that list.

## What it taught us

The box at the top says in two sentences what the visitor wanted and whether they got it. Below stand the recommendations
the conversation counts towards. **The findings behind it** opens the single findings, sorted by who can act on them:
**Catalog & marketing**, **Product owner**, **Developers**, **Software vendor** and **The whole team**.

If nothing is there yet, **Read it now** has the AI read the conversation. That takes about half a minute, and you can go on
reading. If the conversation went on after it was read, the box says so and offers **Read it again**.
