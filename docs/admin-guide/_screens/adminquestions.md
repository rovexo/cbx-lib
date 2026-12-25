---
title: Questions
article: products/add-pages-and-questions.md
---

The inputs on a configurator page — what you ask the customer, and how they answer it.

- **Title** — per language; the question text customers see.
- **How do you want to display the question?** — the question type: choice types (radio,
  dropdown, checkbox, clickable images) take **Answers**; value types (text, number, slider,
  calendar, file upload) take what the customer types or picks; **text with calculated values** (from CBX 4.1) asks
  nothing and shows figures such as the volume or the weight. Once the question is saved the
  type is fixed, because its rules, calculations and settings are written against it. The only
  changes still offered are to a type that reads the same kind of selection: between the four
  choice types, or between text box, multi-line text box and choices plus text. For anything
  else, create a new question.
- **Do you want to set a minimum date? / … maximum date?** (calendar) — the earliest and latest date a customer
  can pick: a number of days from today, a fixed date, or a date a calculation returns.
- **Stop the checkout when the date is no longer allowed?** (calendar) — whether a cart whose date is outside those
  limits by now has to be changed before it can be ordered. On unless you switch it off.
- **Is a selection mandatory?** — makes it required.
- **Internal Name** — an admin-only label, invaluable once a product has dozens of questions.
- **Show in Overview** — whether it appears in the live price and selection summary.

Choice questions still need their [answers](../products/add-answers.md); a **Rule** makes the
question conditional.
