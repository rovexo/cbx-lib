---
sidebar_position: 9.5
sidebar_label: Accessibility
description: What CBX does so that people who use a keyboard, a screen reader or a magnifier can buy in your store, what your website and your own content have to add, and a template for the accessibility statement you publish.
---

# Make your store accessible

> **Audience:** store owners and shop managers · **Scope:** the storefront: product list, product page,
> configurator, cart, checkout, quote request, customer area, legal pages · **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](../legal-and-tax/README.md#why-we-say-this)

**What this is** — Since June 2025 the European Accessibility Act asks shops that sell to consumers in the EU to
be usable by people with disabilities: the level it points to is WCAG 2.1 AA. CBX's own storefront pages are
built and tested for that level. Your store as a whole is more than CBX, though: your website's template, your
product pictures and texts, and the colour you give the shop are yours, and so is the statement you publish.
This page says which part is which.

## Which law applies to you

Accessibility is built in: there is no switch, nothing to turn off, and it costs nothing. What the law asks of your
store as a whole differs:

| Where | Law | Who it covers |
|---|---|---|
| **EU** | European Accessibility Act (Directive 2019/882), applies since **28 June 2025** through each member state's law (Germany: Barrierefreiheitsstärkungsgesetz, BFSG; Austria: Barrierefreiheitsgesetz, BaFG) | Online shops selling to **consumers** in the EU - also from outside the EU. **Microenterprises** providing services are exempt: fewer than 10 staff **and** annual turnover or balance sheet total of no more than EUR 2 million. |
| **United Kingdom** | Equality Act 2010 | Service providers must make reasonable adjustments; no fixed web standard for private businesses. |
| **Switzerland** | Disability Equality Act (BehiG) | Mainly public bodies; private shops must not discriminate. |

A microenterprise that is exempt from the EAA still gains from an accessible shop - and CBX's part is done either way.
More: [Which legal and tax features your store needs](../legal-and-tax/README.md).

## What CBX does for you

> **Available from CBX 4.1.0:** the skip link, the one focus ring and the list of problems at the top of the
> checkout. CBX 4.0.x does not have them.

- **Everything works with the keyboard alone.** Tab, Shift+Tab, Space, Enter and the arrow keys reach and use
  every control: answers and picture tiles, sliders, lists, the price bar, the cart's quantity, dialogs and
  the whole checkout. We test the way from the first answer to a placed order without a mouse.
- **A skip link.** The first press of Tab shows "Skip to main content". It jumps past your website's header and
  menu straight into the configurator, the cart or the checkout.
- **One visible focus ring.** Whatever has the keyboard's focus gets the same dark ring, on every page.
- **Names for everything.** Every field, answer, button and picture of CBX's own has a name a screen reader
  reads out, in the visitor's language.
- **Changes are announced.** When an answer changes the price, a screen reader hears the new total once. A new
  page of the configurator is announced too.
- **Mistakes are explained, in words.** A field that is missing or wrong says what to do, under the field, with
  a warning sign and not by colour alone. When "Place order" finds problems, a box at the top of the checkout
  lists them; each item is a link to its field.
- **Readable colours.** Text has a contrast of 7:1 or more in light and dark, and the shipped accent colour
  passes too.
- **Dialogs** keep the focus inside while they are open and give it back when they close.
- **Language.** CBX's texts come in the language the visitor chose. The language of the page itself is set by
  your website.

## What your website and your content have to do

CBX cannot check these for you.

- **Texts for your pictures.** Each picture and video in a product's media has the field **Description for
  people who cannot see it**: say what it shows ("Oak shelf, three boards, natural oil"). Left empty, the
  item's title or the product's name is read out instead, which says little. Pictures of answers and in the
  product list need no text of their own: the answer's or product's name stands beside them and is read out.
  Pictures you put into descriptions with the text editor need their own text in the editor's picture
  settings.
- **Your accent colour.** If you changed the shop's colour (your developer did it in the shop's style sheet),
  it must reach a contrast of 4.5:1 against white and against the light grey background, because it is used
  for text, outlines and buttons. Ask your developer to measure it; the storefront design guide says how to
  find a shade of your brand colour that passes.
- **Your website's template.** The header, menu, footer, language switcher and cookie banner around the shop
  are your website's. They need to work with the keyboard and have a language set, the same as CBX's pages.
- **Your texts.** Product descriptions, answer descriptions and legal pages: write them in plain language, use
  headings for long texts and describe links by where they lead ("Our delivery terms", not "click here").
  Videos you embed need captions.
- **Your PDFs and e-mails.** Documents you write yourself and attach (data sheets, manuals) are outside CBX.
- **An accessibility statement** on your website, and a way for people to tell you about a barrier. A
  template follows.

## Your accessibility statement

The European Accessibility Act asks you to say how your shop meets the requirements. Publish the statement as a
page of your website and link to it from the footer. Fill in the parts in brackets, check each sentence
against your own shop, and have it checked where your law asks for it. This template is a starting point,
not legal advice.

> **Accessibility statement**
>
> [Store name] wants everyone to be able to use this online shop, including people who use a keyboard
> instead of a mouse, a screen reader, a magnifier or other assistive technology.
>
> **How accessible the shop is.** We aim to meet the Web Content Accessibility Guidelines (WCAG) 2.1, level
> AA, as asked by the European Accessibility Act. The shop's own pages - products, configurator, cart,
> checkout, quote request and customer area - can be used with the keyboard alone, name every control for
> screen readers, announce price changes and explain mistakes in words.
>
> **What is not accessible yet.** [List what you know does not work yet, and by when you want to fix it -
> for example: "Some older product pictures have no text alternative yet; we are adding them by (date)."
> If you know of nothing, write: "We are not aware of any barriers. If you find one, please tell us."]
>
> **How we checked.** [For example: "We tested the shop with the keyboard alone and with automated checks
> (axe) on (date), and with the screen reader (name) on (date)."]
>
> **Tell us about a barrier.** If something in the shop does not work for you, or you need a product's
> information in another form, write to [e-mail address] or call [phone number]. We answer within
> [number] working days.
>
> **Enforcement.** If you are not satisfied with our answer, you can contact [the market surveillance or
> enforcement authority of your country, with its address or website].
>
> This statement was written on [date] and last reviewed on [date].

## Related

- [Data protection (GDPR)](data-protection-gdpr.md)
- [Keep your store information current](keep-store-information-current.md), where your legal pages are
  written
