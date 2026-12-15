---
sidebar_label: Connect your AI assistant to the shop
description: For customers and sales partners - how to let Claude, ChatGPT or other software configure, quote and order in the shop for you.
---

# Connect your AI assistant to the shop

> **For:** customers of a shop that runs on ConfigBox, and people at its sales partners ·
> **Last reviewed:** 2026-12-13
>
> The shop shows the same instructions, with its own address and its own rules, in your account:
> tab **AI agents** in the partner area or the customer area.

You can let the AI assistant you already use work in the shop for you. It sees what you see - your
products, your prices, your quotes and orders - and nothing else. You see everything it does and
can turn it off at any time.

**You can connect as many assistants as you like** - Claude on your laptop, ChatGPT on your phone,
your purchasing department's software. Each one gets its own name, its own permission and its own
activity, and you can turn each off on its own.

## What it can do

- **Find and configure** - it looks up products, answers the questions of a configuration by the
  shop's rules and tells you the price.
- **Fill your cart and prepare quotes** - it puts configurations in your cart, changes them, and
  turns the cart into a quote. As a sales partner you tell it which of your customers the quote is
  for. A quote binds nobody.
- **Order - only if you allow it** - it accepts a quote or places an order in your name. You decide
  when you connect it, and you can set limits.
- **Hand a configuration over to you** - it sends you a link that opens what it prepared in the shop,
  in your browser, so you can look at it, change it and put it in your cart yourself. See
  [Links your assistant sends you](#links-your-assistant-sends-you).

## Connect it

You need one thing: **the shop's address for assistants**. It is shown in your account under
**AI agents**, part **Connect your agent**, and looks like this:

```
https://the-shop.example/cbx-api/mcp
```

**Give this address to your AI assistant and ask it to connect to the shop.** You sign in at the shop and choose what it may do;
then it can configure products for you and prepare quotes and orders. It never sees your password. For example, send it:

> Please connect to the shop at https://the-shop.example/cbx-api/mcp - it is an MCP server, and I
> have an account there. Set the connection up, or tell me how to, and then tell me which products
> the shop has.

Your account shows this message with the shop's own address, ready to copy. If your assistant cannot
set the connection up by itself, it tells you where to enter the address in its settings.

To connect another one, do the same with the other assistant: each is connected on its own.

## What you see when you sign in, and what you allow

Your assistant opens the shop in your browser. You sign in with your account - **the assistant
never sees your password**. Then a card asks you two things, and you choose **Allow** or
**Do not allow**:

- **Give this agent a name** - one you will recognise, such as *Claude on my laptop* or
  *Purchasing*. It tells your assistants apart in your account, in their activity and on the quotes
  and orders they prepare. The card fills in the assistant's own name; change it if you like.
- **What it may do** - one of four steps. **Each step includes the ones before it**, so a step
  never leaves out something the next one depends on:

| Step | What the assistant may do |
|---|---|
| **See products and prices** | Browse the products and see your prices. It changes nothing and sees nothing of your account. |
| **Configure products and fill the cart** | Configure products and work your cart for you, and read your account, your quotes and your orders. It can also send you a link to a configuration. |
| **Configure products and request quotes** | Also turn your cart into a quote and change quotes, and keep your addresses. A quote binds nobody. |
| **Order - within the limits** | Also accept quotes and place orders in your name. This is a purchase. On the same page you can set the largest order it may place by itself. |

The highest step your account allows is chosen; pick a lower one if you want less. A step the shop
or your company does not allow is greyed out, with the reason next to it - for example, a sales
partner that prepares quotes and does not order cannot let an assistant order either.

If the assistant tries something above its step, the shop refuses it and tells it which step it
would need. It passes that on to you; it cannot raise its own step.

## What you can set yourself

In your account under **AI agents** - each connected assistant has its own box, with its name, the
software it is, its step, when it was connected and last used:

- **Rename** - give it a better name. An assistant connected without one asks for a name right
  there.
- **What it may do** - choose another step and save. It applies from the assistant's next step on;
  it does not have to connect again.
- **Limits** per order and per calendar month, for each assistant that may order. An order above a
  limit is not placed: it waits in your account until you approve it yourself.
- **Turn an assistant off** - it is turned away from its next step on.
- **What they did** - every step of each assistant, with what the shop answered, including the
  steps it was refused and why.
- **Connect another agent** - always there, above the list.

## What the shop decides

- Whether every account may connect an assistant, or only accounts it enabled on request.
- Whether orders placed by an assistant are accepted like yours, or wait until the shop has looked at
  them. Your assistant is told that the order waits for approval, and you get an e-mail.
- Whether it asks your assistant how configuring went before something goes into the cart or a
  quote. That is between the assistant and the shop; nothing about your cart or your price changes.

Your account shows which of these apply.

## Links your assistant sends you

Sometimes it is easier to look at a configuration yourself than to read about it. Your assistant can
send you a **link** to one it prepared:

- **A configuration that is not in your cart yet** - the link opens it in the shop. Change what you
  like and put it in your cart when it suits you.
- **A line of your cart** - the link opens that line. Change what you like and save: the line in your
  cart is updated.

The page says **Prepared by your agent** and the assistant's name. The link works **only for your
account** - if you are not signed in, the shop asks you to sign in first and then opens it; signed in
as somebody else, it is refused. It works for **7 days**; after that, ask your assistant for a new
one. A line that already became a quote or an order cannot be changed this way - ask your assistant
to revise the quote, or to copy the line into a new cart.

Making the link and opening it both show under **What they did**.

## Good first things to ask

The shop shows these under **More info** in **Connect your agent**.

- *Which products does this shop have, and what are they for?*
- *Configure the one that fits best for me and tell me what you chose and why.*
- *Put it in my cart and get me a quote.* - as a sales partner: *…a quote for my customer - ask me
  which one.*
- *Change that quote: make it one size larger and show me the new price.*
- *Which of my quotes are still open?*
- *Send me a link to that configuration so I can look at it myself.*

## If something does not work

| What you see | What to do |
|---|---|
| The assistant cannot connect at all | Ask it how to add this address as a connector - some call it an MCP server. It knows its own settings. Check that it has the whole address, and if it asks for a kind of connection, choose HTTP. |
| It says the account is not enabled, or shows the number 403 | Your account may not use AI assistants at the moment. The **AI agents** tab says where it stands and what to do. |
| It worked before and now asks you to sign in again | A connection that was not used for a while ends by itself, and so does one you turned off. Connect again. |
| It says it may not do that, and names a step | Its step is lower than what you asked for. Choose a higher one in your account under **AI agents** - if it is greyed out, the reason is next to it. |
| A link from it says it has expired or was made for another account | Links work for 7 days and only for the account the assistant works for. Sign in with that account, or ask the assistant for a new link. |
| It says the order waits for approval | Nothing is wrong. Either the order is above a limit you set - then you approve it in your account - or the shop looks at orders from assistants first. You get an e-mail in both cases. |
| It cannot answer a question that needs a file, such as a logo | Give it the web address of the file (a link that opens the file itself, without signing in) - the shop downloads it from there. A file you have only on your own device you add yourself: open the configuration in the shop. |
| Something else | Look under **What they did** and tell the shop what it says there. |

## Software that works without a person

A purchasing system, an ERP that orders at night or an agent on your own servers cannot sign in like
this. It gets an **access of its own**, which you set up on the same page, part **Purchasing and
ERP systems**. In a company account, an administrator of the company does this.

1. Press **Ask for an access for a system** (or **Set up a system**, where the shop allows systems
   without asking). Give it a name, say what it should do and whose e-mail reaches the person who
   looks after it. Choose what it may do - see products and prices, configure and request quotes,
   or order - and, if it orders, the largest single order and the total per month. Choose
   **PunchOut with cXML** (SAP Ariba, Coupa, Jaggaer, Oracle, Dynamics 365) or **with OCI** (SAP
   SRM, S/4HANA) if your buyers should shop here from your purchasing system. You can name the
   addresses your system calls from.
2. Where the shop looks at each request first, you and the technical contact get an e-mail when it
   is decided.
3. Press **Create the secret** and copy it - it is shown only this once. Enter it in your system
   with the values under **What to enter in your system**:

   | Your system asks for | Enter |
   |---|---|
   | Token URL / token service URL | **Token URL** |
   | Client ID, client secret | **Client ID**, the secret |
   | Grant type / client authentication | client_credentials; the secret in the Authorization header (Basic) or in the body |
   | Scope | **Scope** (optional - left out, the system gets all it may) |
   | Resource / audience | **Resource / audience** (an agent's MCP client sends it by itself) |
   | MCP server | **MCP server (for agents)** |
   | PunchOut URL, identity, shared secret | **PunchOut setup URL** and **Sender identity** (cXML) or **PunchOut catalog URL** and **User name** (OCI), and the PunchOut secret from **New PunchOut secret** |

4. Press **Check the setup** to see that everything a call needs is in place, or run the command
   line shown there.

The system shops as a member of your company: your prices, and above its limits an order waits for
your company's approvers. **New secret** replaces the secret - you choose whether the old one stops
at once or keeps working for up to seven days. **End access** turns it off for good. More - purchase
orders from your purchasing system, sign-in with a key or an API key for Power Automate - in
[Connect your purchasing system or ERP](connect-your-purchasing-system.md).

## For the assistant itself

The shop tells a connected assistant how to work - where to start, what each question takes, how to
change a cart line or a quote. Two things are worth knowing as the person behind it:

- Before it adds a configuration to the cart or a quote, the shop may ask it for **feedback** - how
  easy it was, whether the product had what you asked for, what got in its way. It answers in one
  line and carries on.
- When something goes wrong it can **report the problem** to the shop, and still finish your task.
