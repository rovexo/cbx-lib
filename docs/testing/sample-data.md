# The sample data: one set for every platform

> **Status:** reference. Built 2026-12-12 from the proposal that stood here before (its inventory of
> the old Joomla demo data is in the git history of this file). Companion documents:
> [`accounts.md`](accounts.md) (who signs in), [`feature-checklist.md`](feature-checklist.md) (what is
> proven), [`e2e-adapter.md`](e2e-adapter.md), [`cli-and-mcp-inventory.md`](cli-and-mcp-inventory.md),
> `../technical/com_configbox_cli_commands.md` §1.19d (the command).

A demo, a bug report or a spec that names "the workbench", "Alpenland Vertrieb" or "E2E-Group
Hidden" means the same record on Joomla, WordPress and Magento. The data is declared once, in the
component, and written by one seeder that every platform's console exposes. It lives in development
checkouts only: release packages leave it out (see below).

```
sampledata/definition.php        WHAT there is - both layers, as one PHP array
sampledata/catalog/*.zip         the products, as product-transfer packages
sampledata/builders/*.php        products and parts made through the entity API instead
sampledata/images/*.jpg|svg      the product pictures (drawn for the demo, 800 px JPEG + SVG master)
sampledata/store/fjordholm-*     the demo brand: logo (light / dark backgrounds), square mark
helpers/sampledata.php           ConfigboxSampleDataHelper - HOW it is written
helpers/cli.php                  ConfigboxCliHelper::seedSampleData() - the console's way in
build/sampledata-package.py      turns an exported product into a committable package
```

**Why in the component, and why `sampledata/`.** The component is the one repository every platform
mounts, so it is the only place where "the same on all platforms" is true by construction. Not
`data/` (the install's own writable, gitignored store), not `build/` (the packagers drop it, and the
seeder has to run on an installed site), not `docs/`.

**Development checkouts only - not in release packages.** From 4.0.1 on every platform's packager
leaves `sampledata/` (about 7 MB) out of the release zip, together with the E2E suite's
`src/Store/Controllers/TestAutomationController.php` (decided 2026-12-15). Dev, demo and E2E sites run from a
checkout of the component repository and keep both. `helpers/sampledata.php` still ships: on a
release install `configbox:sampledata:seed` (every platform's wrapper) answers "Sample data isn't
part of release packages; it's available in development checkouts" and exits with 1 -
`ConfigboxSampleDataHelper::isAvailable()` checks for `sampledata/definition.php` before anything
requires it. A site upgraded from an earlier package still has the folder an older release put
there (a package install removes only what `helpers/retired_files.txt` names).

## Running it

```bash
# Joomla (from the docroot; in DDEV: ddev exec, or docker exec into the slot's docroot)
CB_SAMPLE_DATA=1 php cli/joomla.php configbox:sampledata:seed                 # the demo layer
CB_SAMPLE_DATA=1 php cli/joomla.php configbox:sampledata:seed --layer=all --report

# WordPress
CB_SAMPLE_DATA=1 wp configbox sampledata-seed --layer=all --report

# Magento
CB_SAMPLE_DATA=1 bin/magento configbox:sampledata:seed --layer=all --report
```

**The base store data of a dev or demo site** is the demo layer, run with `CB_SAMPLE_DATA=1` (or on
a platform that answers `sampleDataIsDemoSite()`), so the site counts as MARKED and gets the
Fjordholm identity too. On a site that already holds an earlier version of the set, run it twice:

```bash
CB_SAMPLE_DATA=1 php cli/joomla.php configbox:sampledata:seed --report                       # new records, pictures, identity
CB_SAMPLE_DATA=1 php cli/joomla.php configbox:sampledata:seed --section=documents --reset     # the documents again, through the freeze path
```

The second line matters once: documents are found by number and then left alone, so the quotes and
orders an earlier version wrote directly stay until they are reset. (`--section=history --reset`
likewise moves the generated history up to today.)

**VAT.** Every seeded document is taxed as the store taxes a customer at its address: the tax class's rate
there, nothing on an export or an intra-EU delivery with a VAT ID. That holds for the documents written directly
(the suite layer's, the generated history) since 2026-12-17; before, they all said 19 %. The definition's
`taxRate` (20) is only used for a product without a tax class. Documents that are there keep their figures until
`--reset`.

**The demo store's VAT** (since 2026-12-25, the definition's `demo.tax`, written by the `store` section on a
MARKED site only): Fjordholm is an Austrian shop registered for the EU One-Stop Shop. The store's first tax class
- the one the demo products are in - charges Austria's 20 % and has the EU VAT rate category `standard`, so a
consumer in another EU country pays that country's rate from the EU VAT rate table (Germany 19 %, France 20 %,
Italy 22 %); a business with a VAT ID in another EU country pays none, an export none. The One-Stop Shop is
switched on as "registered" only where it is off (a mode a dev site chose stays) and only where the platform
offers it - not on Magento, whose own tax rules tax its orders. An unmarked site keeps its own rate. A site seeded
before (19 %, no category) gets it with `CB_SAMPLE_DATA=1 ... --section=store`, then the documents again with
`--section=history,documents --reset`.

| Option | Meaning |
|---|---|
| `--layer=demo\|suite\|all` | Which layer. Default `demo`. |
| `--section=a,b` | Only these sections (names below), in the seeder's own order. Default: all. |
| `--dry-run` | Says what a run would make and change; writes nothing. |
| `--reset` | First removes the Commerce records the chosen layer owns in the chosen sections, then makes them again. Never touches products, customer groups, companies, host accounts or another layer. |
| `--report` | Prints the inventory of the layer after the run. |
| `--force` | Runs on a site that is not marked as a dev or demo site. |

Exit codes: `0` done, `1` refused or failed, `2` done but something was skipped (an account the host
does not have, a product whose package could not be imported). Every line of a run says what was
made or changed; a section ends with `N new, N updated, N removed, N left alone`.

**The order on a new site:** languages on the host → the host accounts of `accounts.md` → the seeder.
The seeder activates the definition's languages in ConfigBox itself (it maps `en-GB` to the tag the
host writes, e.g. `en-US`), but it cannot install a host language, and it does not create host
users: an account the host does not know is reported and skipped, and the next run ties it in.

**The guard.** The seeder refuses when Commerce is live, and otherwise unless one of these holds:
`CB_SAMPLE_DATA=1` (or `CB_TESTAUTOMATION_CLI=1`) in the environment of the command, the platform
answers `sampleDataIsDemoSite()` with true, or `--force`. The first two make the site **marked**
(`ConfigboxSampleDataHelper::isMarkedDemoSite()`); `--force` alone does not. Only a marked site gets
the demo identity written over the store's own details and logo (the `store` and `logo` sections).

**No mail.** Nothing the seeder runs sends mail: people are registered without the welcome mail,
documents are frozen and priced by services that tell nobody, and states that would mail (released,
declined, accepted, approved) are written as the services would leave them. A webhook the store has
subscribed goes out for a converted order or a re-priced quote, as it would for a real one - the dev
sites keep their demo webhook switched off.

## What is in the set

Two layers. A record carries its layer's marker, which is how `--reset` knows what is its own.

| | demo | suite |
|---|---|---|
| Purpose | What a person clicking through the site finds | Standing fixtures specs may read and must not change |
| Marker | e-mail domain `demo-partners.example`, numbers `DEMO-…` | titles and names `E2E…`, domain `e2e-fixtures.example`, numbers `E2E-…` |

### Sections, in the order they run

A platform that wants the demo store - logo, address, contact, VAT ID, register, bank, which every mail and PDF prints - runs `configbox:sampledata:seed --layer=demo --section=store` on a marked site (`CB_SAMPLE_DATA=1`). The section is core code (Kenedo database, the store's data folder, the core country list), nothing platform-specific.

| Section | demo | suite | Found again by |
|---|---|---|---|
| `logo` | the store's logo alone (Store information > Logo; `store` includes it): the Fjordholm wordmark `sampledata/store/fjordholm-logo.png`, copied into the store's logo folder as `1-demo-<hash>.png` - when the store has no logo or still has an earlier demo logo, and **on a marked site also over a logo the store uploaded** (that file stays in the folder); on a site that is only forced, the store's own logo stays | — | the file name (`<store id>-demo-…`; an upload is named `<id>-<number>`) |
| `store` | **the demo store, the same on every platform - "Fjordholm"**: the logo (as the `logo` section does, unless that runs too) and fictitious Austrian company details (Store information): Fjordholm, Hafenstraße 12, 4020 Linz, Austria; phone +43 732 000 000; `hello@fjordholm.example`; website `https://www.fjordholm.example`; VAT IN ATU12345675; owner Eva Leitner (the footer's label says the role, in the reader's language); Demo Bank Linz, holder Fjordholm GmbH, IBAN AT47 9999 9000 1234 5678, BIC DEMOATL1XXX (check digits valid, documentation-style numbers, nobody's). Empty fields are filled everywhere; **on a marked site the definition's `identity` fields are written over what they hold** (everything but the website: a console run without a host name falls back to it for mail links and the vendor relay's identity, so a dev site's own address belongs there). The commercial register number and the legal venue an earlier demo wrote ("FN 123456d, Landesgericht Linz", "Linz" - the definition's `retired`) are cleared where a field still holds exactly that value; the venue only together with that register number or in the Fjordholm store. **On a marked site also its VAT** (`demo.tax`, above): the first tax class at 20 % with the EU rate category `standard`, the One-Stop Shop registered where it is off | — | the field (empty, or differing from the identity on a marked site) |
| `settings` | Commerce mode `eval`, sales territories on, commission 10 % / overage 50 % only while both are unset; the configuration code printed on documents (`show_configuration_code`) and product reviews on (`enable_reviews_products`), both written on every run; **the currencies** CHF (0.94), USD (1.08) and GBP (0.85) made where the store has no currency of that code (no CAD: the Canadian partner buys in USD) | Commerce mode `eval` | currency code |
| `payments` | **the Commerce payment methods**, so the Commerce checkout of every dev site can be paid: "Card (sandbox)" (simulated card fields, test mode), "Pay on invoice", and Stripe in test mode (Payment Element on the page) - Stripe only where `CB_STRIPE_SECRET_KEY` (`sk_test_…`) and `CB_STRIPE_PUBLISHABLE_KEY` (`pk_test_…`) are in the environment of the command; the secret key is stored encrypted. A provider the store has a row of is left exactly as it is; not where the host runs checkout | — | provider key |
| `groups` | Trade (quantity discounts) · Trade, quote only · Prices on request · Key account (10 % from the first euro) | E2E-Group Visible · Hidden · QuoteOnly | title |
| `materials` | 22 parts, the kit "Drawer set", the CSV part source "ERP item master (CSV)" | — | part number, kit name, source title |
| `catalog` | 6 product lists - Products, AI Challenge Lab and the four categories Workshop, Office, Home and garden, Industry (lists without a menu item: the tabs of Products, each at its own address) - and 21 products (below), each with its picture. Products features the garden house (CBX-DEMO-0020) and is the cart's continue-shopping list, where the store chose nothing itself | 2 products | SKU; a list by its title |
| `reviews` | 16 product reviews in English and German by invented people: 12 on the Workbench (4.6 stars), 3 on the Tool cabinet, 1 on the Sign plate (no page of its own); the Conference table has none on purpose. One that is there keeps its date and whether it is approved | — | product and name |
| `managers` | 4 regional sales managers: DACH, Western Europe, Nordics and Benelux, North America | 1 | e-mail address |
| `companies` | 11 sales partners with 35 territories (country, state, province, canton or département; Bavaria twice on purpose), their VAT IDs and preferred currencies; 7 companies that buy for themselves (one for every way of taxing: Austria, Germany and France with a VAT ID, Switzerland, the USA); commission rates per product | 2 sales partners with 2 territories, 1 direct company | company name |
| `people` | 25 employees in every role (admin, approver, buyer with single and monthly limits) and 5 single customers - **each an account of the host**; three of them read in German (`language`: Vera Nord of a sales partner with customers, Lea Aigner of Werkhaus, Nina Hofer of Holzmanufaktur Aschauer - on the ConfigBox account and the host's, and the documents they raise) -, 10 partner customers (organisations, no accounts), their addresses with VAT IDs, preferred currencies | 4 employees, 1 partner customer | e-mail address |
| `requests` | 2 waiting sales partner applications (accounts of the host as well) | 1 | e-mail address |
| `history` | 460 orders and 690 quotes of 30 buyers (made-up companies with a contact, address and phone - see below) over two years, generated; **left out where the host runs checkout** (a note says so) | — | batch name |
| `documents` | 28 quotes and 16 orders over the last three months, **made the way the store makes them** (below): every quote state (draft, requested, sent, accepted, converted, declined, returned, expired), every approval outcome, every order state paid and unpaid, in EUR, CHF, USD and GBP, taxed domestic, intra-EU and export, with the store's own prices, partner prices and discounts | 4 quotes, 2 orders (written directly) | document number |
| `invitations` | 5: sent, opened, accepted, expired, withdrawn | 2: sent, withdrawn | e-mail address |
| `activity` | 12 entries of the agent activity log | 2 | `connection_key = sample-data:<layer>` |
| `accounts` | ties the nine accounts of `accounts.md` to their companies, roles, waiting request and regional manager records | — | e-mail address through the platform |

### The catalogue

| SKU | Product | From | Shows |
|---|---|---|---|
| `CBX-DEMO-0001` | Workbench | package | radio questions, a text question, answer and question rules, the landing page's 1,845.00, a materials list with reference configurations |
| `CBX-DEMO-0002` | Tool cabinet | package | the small product of the list |
| `CBX-DEMO-0003` | Industrial shelving unit | builder `bom-samples` | materials list: parts chosen by pattern and grid, a pack rounded up, a kit on demand |
| `CBX-DEMO-0004` | Cable tray run | builder `bom-samples` | materials list: a typed length filled with segments, a count from a calculation, a formula price |
| `CBX-DEMO-0005` | Conference table | builder `bom-samples` | materials list: cut lengths, a grid, a kit, a configuration code |
| `CBX-DEMO-0006` | Sign plate | builder `signplate` | **every question type** (radio, dropdown, checkbox, image picker, choices, slider, text box, text area, calendar, colour picker, RAL picker, upload) on three pages, a formula price, picker images, a configuration code |
| `CBX-DEMO-0007` | Shirt Configurator | package | the admin guide's example product; adopted by its title on a site that has it without a SKU |
| `CBX-DEMO-0013` | Height-adjustable desk | builder `workshop-range` | four questions priced by their answers; the 180 cm top needs two motors (an answer rule) |
| `CBX-DEMO-0014` | Workshop stool | builder `workshop-range` | the foot ring only with the high seat |
| `CBX-DEMO-0015` | Bench vice | builder `workshop-range` | three questions, a configuration code |
| `CBX-DEMO-0016` | LED work light | builder `workshop-range` | the tripod only for the brighter heads |
| `CBX-DEMO-0017` | Tool case | builder `workshop-range` | the smallest product of the list |
| `CBX-DEMO-0018` | Terrace awning Solvik | builder `showcase` | layered preview (fabric, frame, drive, LED, sensor, screen); price table width (slider, next higher) x projection; LED light and wind sensor need the motor, 3.5 m needs 350 cm - greyed out with the reason |
| `CBX-DEMO-0019` | Lounge sofa Havn | builder `showcase` | layered preview (colour, cover texture, legs, cushions, throw); price table width x cover; each cover offers its own colours |
| `CBX-DEMO-0020` | Garden house Stuga | builder `showcase` | layered preview (walls, trim, roof, door, solar, window boxes, light, barrel); price table width x depth (both answers, exact); double door from 3.00 m, no solar on the green roof, no black trim on black walls |
| `CBX-DEMO-0021` | Control cabinet Ström | builder `showcase` | B2B, technical rendering with dimension callouts (material finish, door, type plate IP54/55/66, fan or cooling unit, roof cable entry, plinth); price table width x height (both answers, exact) per cabinet; stainless 1.4301/1.4404 (+55/85 %), quantity breaks for 5 and 10 cabinets (−6/−12 %) and express delivery (+15 %) as formulas on the table; IP66 only in stainless or with the gasketed door, window door and fan up to IP55, cooling unit from 800 mm, 400 V only for the cooler, UL 508A only at 115 V, no express with the cooler or 1.4404; lead times in the delivery answers |
| `CBX-DEMO-0022` | Belt conveyor Flyt | builder `showcase` | B2B, technical rendering (legs per working height with its callout, frame, belt, gear motor size, inverter, side guides, e-stops); price table length x belt width (both answers, exact); stainless frame (+65 %) and express (+10 %) as formulas; food-grade PU only with stainless, inverter from 0.75 kW, 0.37 kW up to 4 m, CE documentation only with the e-stop, no express with stainless |
| `CBX-DEMO-0023` | Service contract Vakt | builder `showcase` | B2B service, a tier diagram that fills in (response, term, visits, parts, monitoring, hotline, controller); price table machines (slider, next lower, times the number of machines) x response time; term discounts (−5/−10 %) and per-machine extras as formulas; spare parts from 3 years, remote monitoring with the networked controller, 24/7 hotline only with 4 h; prices per year |
| `CBX-DEMO-0024` | Louvred pergola Lysning | builder `showcase-3d` | 3D, to measure: width 250-700, depth 200-450 and at most 25 m² of roof (the largest depth is a calculation on the width), height 220-300 cm; sliding glass up to 280 cm; louvres that open, sides, floor, LED, heater, lounge |
| `CBX-DEMO-0025` | Fitted wardrobe Skrå | builder `showcase-3d` | 3D, to measure, under a sloping ceiling: width 80-500, high side 180-280, low side 50 up to the high side; as many compartments as the width allows (40-100 cm each); hanging needs the depth; doors that open |
| `CBX-DEMO-0026` | Spiral staircase Virvel | builder `showcase-3d` | 3D, to measure: floor height 220-400 (gives the number of steps), diameter 120-240, turn as far as the steps allow; curved glass from 140 cm; any RAL colour |
| `CBX-DEMO-0028` | Climbing conveyor Bakke | builder `showcase-3d` | 3D, to measure: length 150-1200, belt 30-100, infeed 40-150, discharge at most half the length above it (calculation) and up to 600 cm; a smooth belt only up to 31 cm rise per 100 cm (calculation in a rule); hopper, cover; the belt runs; price per length and width as a formula |
| `CBX-DEMO-0029` | Steel platform Avsats | builder `showcase-3d` | 3D, to measure: length 200-1200, width 150-800, height 200-450 cm; posts, beams, steps and railing follow from size and load; price by the square metre |
| `CBX-DEMO-0030` | Pallet rack Lager | builder `showcase-3d` | 3D, to measure: length 150-1700 (gives the fields, at most 270 cm each), height 250-700 cm (gives the levels that fit); one row or two back to back, decks, colours |
| `CBX-DEMO-0031` | Mixing tank Brygg | builder `showcase-3d` | 3D, to measure: diameter and height give the litres; bottom, agitator, jacket; the wall turns clear and it stirs |
| `CAR` | Car | package | visualization images; in no list on purpose |
| `LAB-EBIKE`, `LAB-ESPRESSO`, `LAB-CARPORT`, `LAB-PUMP`, `LAB-OFFICE` | the Challenge Lab products | packages | calculations, matrices and rules as the Challenge Lab pages describe them |
| `CBX-E2E-FIXTURE` | E2E fixture product | package (suite) | what the suite's standing documents are made of |
| `E2E-CASC-GH` | Cascade Greenhouse | package (suite) | the cascade specs' product |

**The 3D products** (0024 to 0026 and 0028 to 0031; 0027 is not one of them) use the visualization *Generated image* with one renderer for all,
whose setting `design` says which of them it draws,
`sampledata/visualization_renderers/fjordholm_3d.php` and its folder `fjordholm/`: plain PHP that draws the 3D model (GLB) and the
picture for the cart. The builder copies it into the store's `visualization_renderers/`, and each run brings that copy up to date, so
the store keeps drawing where `sampledata/` is taken away after seeding. Textures and swatches come from `build/showcase-3d-art.php`.
Where a new size makes another one impossible, the customer is asked and another one that is possible is taken, the default where it fits (`behavior_on_changes`,
`behavior_on_inconsistency`). A slider that only moves the picture ("Let it run") is no required answer and is left out of the overview.

The showcase products' pictures (preview layers, swatches, product pictures) are drawn by
`build/showcase-art.mjs` into `sampledata/images/<awning|sofa|gardenhouse|enclosure|conveyor|service>/`;
the builder copies them into the store's data folder. Re-run the script after changing a drawing
(`PLAYWRIGHT_MODULE` names Playwright when it is not installed for the component). The B2B three
(CBX-DEMO-0021 to -0023) are drawn as technical renderings - a studio backdrop, an axonometric view,
dimension callouts - and are what the marketing pictures show (`tests/tools/capture-marketing-shots.mjs`
in the Joomla project); the awning, sofa and garden house stay in the catalogue. The builder spells the
URL segments out (`schaltschrank-stroem`), since the generated ones drop an umlaut's letter.

Prices are net (the dev stores run in B2B mode); every text exists in en-GB and de-DE. Every product
carries the store's tax class, a description and a product image.

**The pictures** (`image` in a product's entry, files in `sampledata/images/`) are flat illustrations
in the brand's teal and amber, drawn for the demo - no licence questions. The seeder stores one as
`<sku>-<first 8 of its md5>.jpg` and makes it the product's image where the product has none or still
has a picture the seeder put there (a builder's drawing, a package's picture - by name or by content,
an earlier version of the same picture). A picture the store chose itself stays. The SVG masters lie
next to the JPEGs. The Fjordholm logo's lettering is outlined from Mona Sans (SIL Open Font
License); outlines need no font. The three `bom-samples` products
have no base price: each starts on its cheapest configuration (preset answers, preset lengths), so
the catalogue shows what that costs as their `fromPrice` instead of 0.00 (see
`../technical/com_configbox_storefront_mcp.md` §9a).

Three products have a **media gallery** (the entry's `gallery` key, builder `product-media`, run in
the `complete` phase): the Workbench four pictures, `CBX-DEMO-0002` three, the Conference table two.
The pictures are drawn with GD (front, a detail, the dimensions, the colours), so the set ships no
binary files; the builder also switches a product without a product page to the built-in one, where
the slideshow shows. It adds nothing to a product that already has gallery items. There is no YouTube
item on purpose: it would put a third party's video and a request to YouTube into every dev store.

### The companies

| Sales partner | Territory | Manager | Earns / buys in | Notes |
|---|---|---|---|---|
| Alpenland Vertrieb GmbH (SP-1001) | Austria, Bavaria | DACH, or the automation manager once that account exists | the store's % / EUR | three employees, two customers; the automation partner account and Martin's sales partner account sign in for it |
| Rhein-Main Systeme AG (SP-1002) | Hesse, Rhineland-Palatinate, North Rhine-Westphalia, Baden-Württemberg | DACH | commission 12.5 % (15 % on the Workbench) / EUR | |
| Süddeutsche Montagepartner KG (SP-1003) | Bavaria, Saxony, Thuringia | DACH | the store's / EUR | Bavaria, which Alpenland has too - the overlap is on purpose |
| Helvetia Werkraum AG (SP-1009) | Switzerland | DACH | overage 55 % / **CHF** | |
| Mediterraneo Soluzioni S.r.l. (SP-1004) | Italy, Bouches-du-Rhône, Barcelona | Western Europe | overage 60 % / EUR | |
| Atelier Ouest Agencement SAS (SP-1010) | Loire-Atlantique, Ille-et-Vilaine, Finistère, Morbihan, Maine-et-Loire | Western Europe | commission 11 % / EUR | |
| Benelux Trade Partners B.V. (SP-1005) | the Netherlands, Belgium, Luxembourg | Nordics and Benelux | / EUR | **suspended** |
| Nordic Fit-Out AB (SP-1007) | Sweden, Norway, Denmark | Nordics and Benelux | the store's / EUR | |
| Pacific Coast Distribution Inc. (SP-1006) | California, Oregon, Washington, British Columbia | North America | overage 45 % / **USD** | |
| Maple Ridge Workplace Ltd. (SP-1011) | Ontario, Quebec, Manitoba, Alberta, Saskatchewan | North America | commission 9 % / **USD** (the store has no CAD) | |
| Nordlicht Handel GmbH (SP-1008) | Schleswig-Holstein, Mecklenburg-Western Pomerania | whoever it has; Martin's regional manager account once it exists | the store's / EUR | **may not place orders**; the quote-only automation account signs in for it |

A regional sales manager's region is the territories of the partners they look after: territories
belong to sales partners (a whole country, or an ISO 3166-2 subdivision the map has an outline for).

Companies that buy for themselves - one for every way a document is taxed: Werkhaus Schreinerei GmbH
(Austria, VAT; Key account; admin, approver, buyer with limits), Atelier Dubois SARL (France, VAT ID;
Prices on request), Hansen Ladenbau GmbH (Germany, VAT ID - intra-EU without VAT), Alpbau Innenausbau
AG (Switzerland - export, CHF), Lakeside Fabrication Inc. (USA - export, USD), Musterbau Direkt GmbH
and Holzmanufaktur Aschauer GmbH (the two `accounts.md` companies). Single customers: Austria, Germany,
France, the Czech Republic (EU consumers, VAT) and the United Kingdom (export, GBP). Every VAT ID is
shaped right for its country and made up. The four companies the shared accounts hang off keep the
store's default group and percentages on purpose: the suites sign in for them and assert prices. Suite: E2E-Partner Orders GmbH, E2E-Partner QuoteOnly GmbH,
E2E-Direct GmbH.

### The history's buyers and the partners' customers

Each of the 30 places of the generated history has one buyer, declared in `history > buyers` of the
definition by its city: a made-up company that fits the country, the person who orders there, a street
and a postcode in the city's format (Linz 4020, Wien 1070, München 80331, London EC1V 2NX, Toronto
M5V 2T6, Tokyo 150-0001, …) and a phone number with the city's area code in the seeder's 555 01NN scheme (London:
the 020 7946 0xxx range Ofcom keeps for drama). No real company, no real person. A place without an
entry stops the run with an error - there is no placeholder to fall back to. The sales partners'
customers name a contact person (`contact`), which is who their documents are addressed to.

**Repair of an earlier version's data.** Versions before 2026-12-14 wrote every history buyer as
"Demo buyer <city>", "Demo street 1", postcode 00000, no phone, and addressed the partners' customers
to the company's name. A normal run (no reset) replaces those values, field by field and **only where
the stored value is still exactly the old one**: the buyer's name, its address, and the billing and
shipping addresses frozen into the history's quotes (`DEMO-SP-…`) and orders (`import_batch_id =
demo-sales-partners`); for a partner's customer the recipient on its address and on the set's own
documents (`DEMO-Q-…`, `DEMO-O-…`). Numbers, ids, totals and dates of the documents stay, so the
statistics do not move. The run names each buyer it changes; a second run changes nothing.
CLI-SEED-14 pins it. To check a site afterwards (expect 0):

```bash
mysqldump --skip-extended-insert <db> | grep -cE 'Demo buyer|Demo street|"00000"'
```

On Joomla the old values sat only in four tables (party, address, order, quote) - the list rows and
the search index read them from there.

"Price list" in a store's words is the customer group here: who sees prices, who may order, and the
quantity discounts. Commission and overage are the store's settings plus per-product rates.

### Dates

Nothing in the definition is a date. Documents, invitations and activity entries say "n days ago"
and are dated relative to the day they are made. The history covers the two years before the day it
was generated and is **left alone** on later runs (a note says so once it is older than 45 days);
`--section=history --reset` moves it up to today. It is deterministic: the same store on the same
day gets the same documents.

Quotes and orders are built from the store's own products, looked up by SKU, with the questions and
answers the product has on that site - never from ids.

### The documents

The demo's documents (`'via' => 'freeze'` in the definition) are made the way the store makes them:

1. A cart, owned by a ConfigBox account of its own in the customer group of the author's company
   (the group decides the quantity discount), with one position per line: the product's preset
   answers, then - for `pick` above 0 - other answers by a fixed pattern, through the configurator's
   rules; then the line's own `answers` (question internal name => answer SKU, or a text box's value),
   for a line whose texts have to make sense together (DEMO-Q-33). A text box that is the basket's
   quantity says the line's quantity.
2. `Commerce2FreezeService::freeze()`: the calculated prices, the discount, the VAT treatment of the
   customer's address (its VAT ID), the currency (the definition's, else the customer's preferred
   one, else the author's), what a sales partner earns.
3. `ConfigboxLinePrices::setStorePrices()` for the store's own prices and discount,
   `Commerce2CommissionService::setCustomerPrices()` for the partner's prices to its customer,
   `Commerce2ConvertService::convert()` for an order of a quote.
4. Then the number, the state and the dates are written as the definition says.

A partner's document is raised by its first employee, as in the partner area. The suite layer writes
its four quotes and two orders directly, with the fixed figures its specs assert.

**Where the host runs checkout** (Magento), a ConfigBox order without a host order is wrong. The
seeder then hands a quote to the platform's optional `createHostOrderForSeed()` (below) for each
order; a platform without it gets no orders (and no generated history), quotes that became orders
stay accepted, and the run says so in a note - not as a skip, so the exit code stays 0.

An order the host shop cannot take carries `'notWhereHostChecksOut' => '<why>'` in the definition and is
left out there with a note naming the reason (`ConfigboxSampleDataHelper::getHostCheckoutSkipReason()`).
DEMO-O-13 is one: it is in pounds, to show a second currency on Joomla and WordPress, and Magento places
orders in its base currency only.

## How it writes

- Through the component's own code wherever that code writes without telling anybody: the customer
  group and product list models, the product-transfer importer, the entity API (the builders),
  `ConfigboxCommerce2Company`, the territory helper, the party model, the commission service.
- **Rows directly** where the component's service would also send mail (an application, releasing,
  declining or accepting a quote, an approval, an invitation). An invitation's token is thrown away,
  so no seeded invitation can be accepted.
- The history directly as well: it is over a thousand documents, written in one transaction.
- **People are accounts of the host.** Every person of the demo layer (employees, single customers,
  applicants) is registered through `ConfigboxUserHelper::registerPlatformUser()` - the platform's
  own seam (a Joomla user, a WordPress user, a Magento customer) - without the welcome mail, with a
  random password nobody is told; "Forgot your password?" (Mailpit) signs one in. A party seeded
  before people were accounts is tied to the new account, so nobody has two. The shared accounts of
  `accounts.md` are the host's own and only tied to their companies. No password is read or printed.
- A product that exists (by SKU) is **left alone**, whatever was changed on it - except for what it
  **lacks**, which is filled in: the store's tax class, a description in a language that has none and
  the product image the package carries (a builder fills in through its `complete` phase, below).
  And a product entry's `corrections` (`field`, `language`, `from`, `to`) replace words an
  earlier package got wrong, only where the stored text still holds them exactly. So a fixed package
  reaches the sites that seeded the old one without overwriting anything a store wrote itself. A
  product made before it had a SKU is adopted by its title and given the SKU.
- **A language switched on after the catalogue was seeded** gets its texts on the next run of the
  `catalog` section. Every text of a product, its pages, questions and answers (from a package also
  its detail panes) is written in each language of the definition that is active in ConfigBox, where
  the record has no text in it yet (no row, or an empty one). A product list and a currency (the
  `settings` section) get their names the same way, and so do the items of a seeded media gallery
  (found by the file name `product-media` gave them). A builder product's or page's URL segment that the
  builder leaves to the model is made from the title as the model makes it
  (`ConfigboxUrlSegmentHelper::fromTitle()`; not on Magento). Nothing is overwritten or deleted, and a second
  run writes nothing. The records are matched by key, not by title: the product by its SKU, a question
  or an answer by its internal name, a page by its position. A package's tree is walked against the
  product's own export tree; where neither side has internal names, the walk goes by position, but
  only when the counts agree. A builder is run once more with an entity API that makes nothing (see
  below). The title in the first language is a check: a record matched by position whose title
  differs is left out, together with everything under it, and the run says so. A product or page
  URL segment that another record already uses in that language is left out too. Each product's line
  names the languages and how many texts it got. The run ends with one line per language, broken down
  by string type (`report['textsFilled']`). The product and its pages are then announced as saved
  (`onAfterStoreRecord`): the search index and WordPress's hidden posts per language follow. A
  builder text without a German version (`$t('description', $english)`) is written as the German
  text, as a fresh seed writes it. Frozen documents are never touched: a quote frozen while a
  language was missing keeps the names it was frozen with.
- **A builder text that was improved** reaches the sites seeded with the old one. The seeder only fills
  missing texts, so a changed builder text needs an entry in `sampledata/superseded-texts.php`: `now`
  (the text the builder writes today) and `was` (the texts the seeder wrote before for that field). On
  the next `catalog` run a record whose text is still exactly one of the `was` texts gets the `now` one;
  any other text - one a person edited - stays. Compared without regard to the kind of space, so a site
  seeded before the no-break spaces matches too; the write is guarded on the very text read, and a second
  run changes nothing. The run ends with "Texts in <tag> the seeder wrote before brought up to date: N."
  (`report['textsUpdated']`). Add an entry whenever a builder text that sites already have changes; never
  remove one while such sites may exist. Pinned by CLI-SEED-18.
- A package exported from a product without a tax class carries no reference to resolve; the import
  gives it the store's first tax class all the same.

## The platform hooks

Optional methods on the platform object (`KenedoPlatform::p()`), each looked up with
`method_exists()`. The component contains no host code; a platform that needs none of them
implements none.

| Hook | Called | For |
|---|---|---|
| `sampleDataIsDemoSite(): bool` | by the guard | the host knows it is a dev or demo site (a constant, an environment type) |
| `sampleDataFindPlatformUserId($email): int` | `accounts` section, managers | the host user with that e-mail address. Without the hook: `getUserIdByUsername($email)` |
| `sampleDataAfterProduct($productId, $sku, array $entry, $isNew)` | after each product of the catalogue, new or found | a host product mapped to the CBX product, its URL key |
| `sampleDataAfterCatalog(array $productIdsBySku, array $listIdsByKey, $layer)` | after the catalogue of a layer | list pages, menu items |
| `sampleDataAfterSeed(array $report)` | after a successful run that wrote | caches, indexers, search index |
| `createHostOrderForSeed(int $quoteId, string $status, bool $paid, string $date)` | `documents`, per order, only where the host runs checkout (`hostOwnsCheckout()`) | places the host order for a quote the seeder froze (status `accepted`, the customer's addresses, currency and prices); `$status` is `pending`, `confirmed`, `shipped`, `completed` or `cancelled`, `$date` `Y-m-d H:i:s` UTC. Returns the id of the `cbx_order` mirroring the host order; the seeder then gives that order its number, state and dates. When none can be placed it throws an exception that says why (the seeder prints the message: "the shop placed no order for it: …"), or returns null (the reason only in the platform's log). Called again on the next run for an order still missing, from the same quote - so placing must be all or nothing. Only the platforms whose host runs checkout need it: Joomla and WordPress convert the quote themselves (`Commerce2ConvertService`) |
| `sampleDataChangeUserEmail($platformUserId, $oldEmail, $newEmail): bool` | before the people sections, per person whose address the definition changed (`formerEmail`, `formerBuyerEmail`) | moves the host account to the new address (and the login, where it was the address); true when the account has it now. Without it the seeder leaves a person with a host account at the old address and says so - moving only ConfigBox's records would make the next run register them twice. Joomla and WordPress have it |

Joomla implements only `sampleDataChangeUserEmail`: its menu items, pages, styling and search stay in
the cbx-joomla repository's `tools/setup-*.php`, which call the seeder for the data.

## Changing a person's address, or the language of their documents

Records are found by their address, so changing one in the definition alone would make the person a second
time. Give the entry the new `email` and keep the old one as `formerEmail` (the history's buyers:
`formerBuyerEmail`, the numbered pattern they had). The next run moves whatever still has the old address to the
new one - party, addresses, shop account, invitations, the host account (`sampleDataChangeUserEmail`) and the
addresses frozen into quotes and orders - and a second run finds nothing to move. Never remove a `formerEmail`
while sites seeded with it may exist. Since 18 Dec 2026 the demo's people, customers and buyers have name-based
addresses (vera.nord@demo-partners.example; before: employee-1@, customer-gruber@, buyer-2@, person-anna.berger@,
request-1@). The suite's own customers of the shared partner are at partner-demo.example and are deleted after
each run (`tools/delete-suite-partner-customers.php` in cbx-joomla).

A document freezes its items' names, questions and answers in the language it is made in: its own `language`,
else its author's (`language` on a company's person), else the customer's country's. Change that and the next run
puts the existing document into the new one, text by text, where a text is still the record's text in another
language (CLI-SEED-20); a text somebody wrote stays. DEMO-Q-29 is English since 18 Dec 2026 (the English demo's
approvals picture), its company's other documents German.

## Adding to the set

**A record** (a company, a person, a document, an invitation): add it to `sampledata/definition.php`
under the layer; the header of that file says what each key means. Run with `--dry-run` first.

**A product:** build it in the administration of a dev site, give it a SKU, then

```bash
php cli/joomla.php configbox:product:export --sku=MY-SKU --out=/tmp/my-sku.zip
python3 build/sampledata-package.py /tmp/my-sku.zip sampledata/catalog/my-sku.zip
```

and add a line to `products` (`sku`, `title`, `package`, `lists`). The script removes what is
specific to the exporting machine (paths, export time) and fails if a machine name is left. To
**change** a product of the set, change it on a dev site, export it again and replace the package;
sites that have the product keep theirs until it is deleted there.

A package carries the product's materials list. The parts and kits it names are references, matched
on the importing site by part number and kit name - which is why the `materials` section runs before
`catalog`, and a missing part is an error and not a silent gap.

**A builder** is the other way to make a product or a set of parts: a PHP file in
`sampledata/builders/` that returns a function taking the seeder's context (`entry`, `languages`,
`texts()`, `say()`, `count()`, `productId()`, `taxClassId`, `dryRun`) and makes the records through
the entity API. Use one where the point is the code (every question type, a materials list shaped a
certain way). A builder may instead return `array('build' => fn, 'complete' => fn)`: `complete` is
called for a product the builder made earlier (`existingId` in the context) and fills in what it
lacks, honouring `dryRun`, returning a list of what it filled (`bom-samples` presets the starting
configuration and draws the image that way). A product builder should also say `'replaysTexts' => true`
and keep that promise. Every record goes through `$ctx['create']` and every change through
`$ctx['update']`. While `$ctx['fill']` is set it writes no file and no row of its own, and it returns
as soon as its products, pages, questions and answers are made. In that run `create` makes nothing:
it returns the id of the record the product already has, or 0, and fills in the texts that record
lacks. `update` does nothing. Without the flag, a product made earlier gets no texts in a language
switched on later.

**A section:** add it to `ConfigboxSampleDataHelper::getSections()` at the place in the order where
its dependencies are met, write `seed<Name>()` (count what it does with `count()`, honour
`self::$run['dryRun']`), give it a marker to find its records again, add its `--reset` to `reset()`
if it owns Commerce records, and its lines to `getInventory()`. Then a row in the table above and a
check in `tests/specs/cli/sample-data-seed.spec.ts` (cbx-joomla).

## What each platform still has to do

| | Joomla | WordPress | Magento |
|---|---|---|---|
| Console wrapper | `configbox:sampledata:seed` | `wp configbox sampledata-seed` | `bin/magento configbox:sampledata:seed` |
| Host accounts first | `tools/setup-shared-accounts.php` | its accounts script | its accounts script |
| Hooks | `sampleDataChangeUserEmail` | `sampleDataIsDemoSite`, `sampleDataChangeUserEmail`, `sampleDataAfterProduct` / `AfterCatalog` if a product or list needs a page | `sampleDataIsDemoSite`, `sampleDataAfterProduct` (the mapped Magento product, URL key), `sampleDataAfterSeed` (indexers), `createHostOrderForSeed` (the demo's orders), `sampleDataChangeUserEmail` (to do: the customer's e-mail through the customer repository) |
| Commerce sections | all | when Commerce is on there | all; orders and the history only through `createHostOrderForSeed` |

## Not in the set yet

- WordPress's own five demo products (to be exported there and added as packages).
- Notification templates, a webhook, AI conversations and recommendations (Joomla: the outer repo's
  `tools/setup-demo-conversations.php` and `tools/setup-demo-recommendations.php`).
- The custom question types of the EFKA and Beta Calco customization sets.
- Classic (pre-Commerce) orders and payments.
- Anything of the features that were not on master when this was built (3.8.57, 3.8.58, 3.8.60).
- The suite's `seedFixture` still makes its own product; it does not use `CBX-E2E-FIXTURE` yet.
