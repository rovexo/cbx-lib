---
sidebar_position: 5.7
sidebar_label: Show calculated values
description: Tell customers the volume, area or weight of what they are configuring, updated with every choice.
---

# Show calculated values

> **Audience:** store admins · **Scope:** the question type "As text with calculated values, without an answer" · **Last reviewed:** 2026-12-21

> **Available from CBX 4.1**, the next minor release. CBX 4.0.x does not have it.

**What this does** — Shows customers a text of yours with live figures in it: how much the planter holds, the area to
paint, what the product weighs right now. The figures change with every choice. There is nothing to answer.

![Live values in the configurator](./img/storefront-calculated-values.webp)

## Before you start

- [Build a calculation](../pricing/build-a-calculation.md) for each value you want to show. The weight needs none.
- For the weight, [give the product and its answers a weight](../pricing/weight-and-shipping-weight.md).

## Steps

1. Click the page in the product tree and then **Add question**. Give the question a **Title**, such as "Your planter".
2. Under **How do you want to display the question?** choose **As text with calculated values, without an answer**.
3. Write the **Text to show**, per language. Put a placeholder where a value belongs:

   | Placeholder | Stands for |
   |---|---|
   | `{result1}` to `{result5}` | the result of the first to fifth calculation |
   | `{weight}` | the weight of one piece: the product's own plus that of the chosen answers |

   For example: `Your planter holds {result1} and weighs {weight}.`
4. Choose the **Calculation for {result1}**. The field for the next one appears once it is set.
5. Enter the **Unit** of each value, per language, such as "litres" or "kg". It stands after the value. Leave it empty
   to show the number alone. That goes for the weight too: no unit is added for you.
6. Set the **Decimal places**, or leave them empty to show as many as the value needs, up to 4.
7. **Save**.

![The settings of the question](./img/question-calculated-values.webp)

## What happens next

The text shows on its page in a card, with the values in bold. While new values are worked out, the old ones stay and are
dimmed. Numbers follow the language of the page: 18.65 in English, 18,65 in German.

The text never has to be answered and never appears in the overview, the cart, quotes or orders.

## Good to know

- **A table lines the values up.** Insert a table with two columns, the label on the left and the placeholder on the
  right, and it looks like the one in the picture.
- **A calculation can return a date**, such as the [earliest pick-up](ask-for-dates.md). It shows in your store's
  date format; leave unit and decimal places empty.
- **Show it only sometimes.** The question's **Rule** decides when it shows, as with any question -
  [build a rule](../rules/build-a-rule.md).
- **A calculation in use can't be deleted.** Take it out of the question first.
- Developers can add values of their own and change the look -
  [custom question types](../../customization/com_configbox_custom_question_types.md#210-a-type-that-shows-live-figures-or-takes-no-answer).

## Troubleshooting

- **A dash instead of a value.** The calculation has no result, or its result would reveal a price this customer may
  not see.
- **"The text uses {result2}, but no calculation is chosen for it."** Choose the calculation for that placeholder, or take
  the placeholder out of the text.
