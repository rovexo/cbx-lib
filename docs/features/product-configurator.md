# Feature: the product configurator

**Customers build the exact product they need, step by step, and see the price at every click.** The
configurator is the heart of CBX: a product is a set of pages with questions on them, the questions
offer answers, and rules and calculations make the whole thing react to what the customer chooses —
options appear and disappear, impossible combinations cannot be chosen, and the price follows along.

## At a glance

**Value:** Sell products with many options online — with the price, the rules and the picture always
matching what the customer chose.

**For:** merchant (manufacturers and retailers of made-to-order products) · end customer · B2B buyer ·
sales partner (who configure with the same tool).

**Problem it solves:** Made-to-order products do not fit a shop's "one product, a few variants" model.
Without a configurator, customers fill in a request form and wait for a quote, and the quote is often
wrong because a combination cannot actually be built.

**Key benefits:**
- Customers configure on their own, any time, with a live price — no waiting for a quote.
- Only buildable combinations can be ordered: the rules run on every click and again on the server.
- Pricing from simple surcharges to area pricing, price tables and formulas — set up in the admin, no
  developer needed.
- A picture that follows the choices: layered 2D images, or an image or a 3D model drawn by a program.
- Every order keeps the configuration exactly as it was chosen, ready for production.

**Proof points:**
- **Thirteen question types ship with CBX**: radio buttons, dropdown, checkbox, clickable images, text
  box, multi-line text, slider, calendar, colour picker, RAL colour picker, file upload, choices
  with a free-text field, and a text with live calculated values such as the volume or the weight — plus custom types a developer can add.
  → [How a product fits together](../admin-guide/products/how-a-product-fits-together.md)
- **Three ways to calculate a price**: a drag-and-drop formula, a typed code expression, or a price
  matrix (for example width × height) that can be pasted from a spreadsheet; calculations can feed
  each other and also drive weights, minimum and maximum values and recurring prices.
  → [Pricing & calculations](../admin-guide/pricing/README.md)
- **Rules on any question and any answer**, built in a visual editor with AND/OR and brackets; an
  option that no longer applies is hidden or shown greyed out, and a selection that became invalid is
  resolved the way the store chose. → [Rules](../admin-guide/rules/README.md)
- **Rules and prices are checked again on the server**, so the price the customer sees is the price
  the order stores. → [Rule authoring](../functional/com_configbox_rule_authoring.md) ·
  [calculation authoring](../functional/com_configbox_calculation_authoring.md)
- **Orders are frozen snapshots**: configuration, prices and tax rates are copied into the order, so a
  later catalog change never rewrites an order. → [Evaluating CBX](../functional/com_configbox_evaluation.md#commerce-scope)
- **One-off and recurring prices** (for example a device plus a monthly service fee), a struck-through
  "was" price, and price overrides per currency and customer group.
  → [Recurring pricing](../admin-guide/pricing/recurring-pricing.md) ·
  [the product form](../functional/com_configbox_configurator_building.md#2-product-form)

**What sets it apart:**
- A real rules engine and calculation engine, not a form builder with surcharges: answers interact,
  and prices are computed from the configuration.
- The same configurator serves every way in — the shop page, sales partners, the store's own AI
  advisor, a customer's AI assistant and purchasing systems — so they all obey the same rules and
  prices. → [Overview](overview.md)
- A configuration is a thing you can keep: save the cart, reopen a configuration from the cart and
  change it, or turn it into a quote. → [Quotations and saved carts](../admin-guide/orders/quotations-and-saved-carts.md)

**Platforms:** Joomla: built and tested · WordPress: ships (same application) · Magento 2: ships —
CBX is the configurator, Magento's own cart and checkout take the configured item.
→ [Platforms and languages](platforms-and-languages.md)

**Visuals:**
- [The configurator on the storefront](../admin-guide/products/img/storefront-configurator.webp)
- [A product list on the storefront](../admin-guide/products/img/storefront-listing.webp)
- [The product tree in the admin](../admin-guide/products/img/product-tree.webp) — dark version too
- [The visual rule editor](../admin-guide/rules/img/rule-editor.webp) — dark version too
- [A width × height price matrix](../admin-guide/pricing/img/calculation-matrix.webp) — dark version too
- [A drag-and-drop area-price formula](../admin-guide/pricing/img/calculation-formula.webp) — dark version too
- [Editing a product straight from the storefront](../admin-guide/products/img/storefront-editing.webp)

---

## How a product is built

A product is a tree, and every store builds it the same way:

```
Product            "Workbench"
 └─ Page           step 1: "Frame"
     └─ Question   "Which frame?"  (clickable images, required)
         └─ Answer "Steel"  (+ € 120, picture, selected by default)
```

- **Product** — what is sold: base price, tax class, pictures, which product lists it appears in.
- **Pages** — the steps of the configurator, with tabs or next/previous buttons.
- **Questions** — one input each; the question type decides the widget.
- **Answers** — the choices of a question, each with its own price, picture, description and
  availability.

Rules hang off questions and answers; calculations belong to the product and are attached where a
price, weight or limit should be computed. Detail panes add tabbed information (specifications,
delivery) to the product page. → [How a product fits together](../admin-guide/products/how-a-product-fits-together.md)

## What the customer experiences

A product list, the product page, then the configurator: pages to step through, a live price summary,
a picture that follows the choices, questions that appear when they become relevant, options that
grey out when they no longer fit. The finished configuration goes into the cart — where it can be
opened and changed again — or into a quote.
→ [What end-customers can do, as user stories](../functional/com_configbox_user_stories.md)

## What the store team gets

- **A visual rule editor**: drag questions, answers and operators into a condition; the rule is
  checked when it is saved. → [Build a rule](../admin-guide/rules/build-a-rule.md) ·
  [rule recipes](../admin-guide/rules/rule-recipes.md)
- **Calculations without code** — and with code where it is clearer.
  → [Build a calculation](../admin-guide/pricing/build-a-calculation.md) ·
  [price with a matrix](../admin-guide/pricing/price-with-a-matrix.md) ·
  [write a code expression](../admin-guide/pricing/write-a-code-expression.md)
- **Editing from the storefront**: open the record behind a question or answer straight from the page
  the customer sees. → [Edit from the storefront](../admin-guide/products/edit-from-the-storefront.md)
- **Copy, retire, move and delete whole products** with everything that belongs to them.
  → [Catalog operations](latest/catalog-operations.md)
- **Weights and sizes for shipping**: an answer can change the weight and, since 4.2, the length, width and height, by a
  number or a calculation, so that a carrier can price the parcels.
  → [Weight and shipping weight](../admin-guide/pricing/weight-and-shipping-weight.md) · [Shipping](latest/shipping.md)
- **Names and descriptions in more languages, translated by AI** and checked on the configurator's own pages
  *(add-on: AI agents, procurement and API)*. → [AI translations](latest/translations.md)

## Requirements and limits

- The pricing, rules and calculation engine ships ionCube-encoded (five files); everything else is
  plain PHP. The free ionCube Loader is needed on the server.
  → [Evaluating CBX](../functional/com_configbox_evaluation.md#system-requirements)
- The 2D preview needs one picture layer per answer.
  → [Set up the visual preview](../admin-guide/products/set-up-the-visual-preview.md)
- A program can draw each configuration instead, in 3D too. Somebody has to write or connect that program.
  → [Show generated images and 3D models](../admin-guide/products/show-generated-images.md)

## Where to read more

- [Building a product: the forms, field by field](../functional/com_configbox_configurator_building.md)
- [Admin Guide: products](../admin-guide/products/README.md) · [rules](../admin-guide/rules/README.md) ·
  [pricing](../admin-guide/pricing/README.md)
- [What is new in the configurator and the storefront](latest/configurator-and-storefront.md)
