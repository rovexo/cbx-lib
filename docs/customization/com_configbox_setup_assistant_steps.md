# Customization — the setup assistant: your own steps, parts and events

> **Audience:** developers customizing a store · **Scope:** the back office's setup assistant
> (`adminsetupassistant`) and the dashboard's Store setup card · **Component:** 3.8.956

The setup assistant is one procedure in six phases (Your store, Legal and tax, Selling, People,
AI, Go live). Its steps are an **open set**: a store adds a step of its own to any phase, replaces a
shipped step, moves or removes one, and overrides any part of the page - without editing core.

Read `com_configbox_customization_overview.md` first. Paths are relative to the component root;
`<customization>` is `KenedoPlatform::p()->getDirCustomization()` (on Joomla `components/com_configbox/data/customization`).

---

## 1. A step of your own (a class)

A step that draws its own fields and stores them itself is a class in `<customization>/setup_steps/<key>.php`.
The key is the file name (`a-z`, `0-9`, `_`); the class is `CustomSetupStep` + the key in CamelCase
(`setup_steps/fair_dates.php` → `CustomSetupStepFairDates`) and extends `ConfigboxSetupStep`.

```php
<?php
defined('CB_VALID_ENTRY') or die();

class CustomSetupStepFairDates extends ConfigboxSetupStep {

	public function getDefinition() {
		return array(
			'phase' => 'selling',          // store, legal, selling, people, ai, live - or a phase of your own (section 3)
			'position' => 50,              // within the phase; shipped steps use 10, 20, 30 ...
			'required' => false,           // true: the store cannot sell without it (no "Set up later")
			'title' => KText::_('CUSTOM_STEP_FAIRS', 'Trade fair dates'),
			'intro' => KText::_('CUSTOM_STEP_FAIRS_INTRO', 'The fairs where customers can see your products.'),
			'about' => KText::_('CUSTOM_STEP_FAIRS_ABOUT', 'Shown on the product pages until the fair is over.'),
			'skip'  => KText::_('CUSTOM_STEP_FAIRS_SKIP', 'No fair dates are shown.'),
		);
	}

	// true: Done from the shop's data; false: open with what getMissing() says; null: ask the saved state
	public function isDoneFromData() {
		return (CbSettings::getInstance()->get('custom_fair_dates') != '') ? true : null;
	}

	// The part that draws the body: views/adminsetupassistant/tmpl/<part>.php, or your customization's template
	public function getPart() {
		return 'step_fair_dates';
	}

	// Data for the part: put it on $view (parts get no local variables)
	public function prepare($view) {
		$view->stepData = array('dates' => CbSettings::getInstance()->get('custom_fair_dates'));
	}

	// Store what was posted (KRequest). Refuse with a field error - shown under the field and in the summary.
	public function store() {
		$dates = trim(KRequest::getString('fair_dates', ''));
		if ($dates === '') {
			throw $this->fieldError('fair_dates', KText::_('CUSTOM_STEP_FAIRS_FIELD', 'Fair dates'), KText::_('CUSTOM_STEP_FAIRS_EMPTY', 'Enter at least one date.'));
		}
		ConfigboxSetupAssistant::storeFields('ConfigboxModelConfig', 1, array('custom_fair_dates'));
	}
}
```

The part goes into `<customization>/templates/adminsetupassistant/step_fair_dates.php`. Give every input a
`name` (the page posts the whole form of the step) and wrap it the way the shipped parts do, so errors land
under it:

```php
<div class="cb-sa-field" data-property="fair_dates" data-label="<?php echo hsc(KText::_('CUSTOM_STEP_FAIRS_FIELD', 'Fair dates'));?>">
	<label class="form-label property-label" for="cb-fair-dates"><?php echo KText::_('CUSTOM_STEP_FAIRS_FIELD', 'Fair dates');?></label>
	<input class="form-control" id="cb-fair-dates" name="fair_dates" value="<?php echo hsc($this->stepData['dates']);?>">
	<div class="cb-sa-field-error text-danger" id="cb-sa-error-fair_dates" role="alert"></div>
</div>
```

**Replacing a shipped step.** A class with the key of a shipped step replaces it (`setup_steps/business.php` →
`CustomSetupStepBusiness`, usually `extends ConfigboxSetupStepBusiness`). The shipped classes are in
`classes/setup_steps/` (`aihelper`, `licence`, `business`, `prices`); the other steps are definitions
(section 2).

**A dialog of your own.** Work belongs on the step's page, not behind a link out. A part can hold a Bootstrap
modal with the class `cb-sa-dialog`, opened by any button `.cb-sa-dialog-open[data-dialog="<the modal's id>"]`.
Its inputs sit in `.cb-sa-dialog-field[data-property="<name>"]` with a `.cb-sa-field-error` inside, plus one
`.cb-sa-dialog-error` box for errors without a field. The button `.cb-sa-dialog-submit` posts every named input
of the modal, the step and the form token to the task in its `data-task`; for a step class that is
`storeStepDialog`, which calls the class's `storeDialog($dialog)` with the value of the input named `dialog`:

```php
public function storeDialog($dialog) {
	$phone = trim(KRequest::getString('fair_phone', ''));
	if ($phone === '') {
		throw $this->fieldError('fair_phone', 'Phone at the fair', 'Enter the number the stand answers.');
	}
	ConfigboxSystemVars::setVar('custom_fair_phone', $phone);
	return array('message' => 'The phone is saved', 'phone' => $phone);   // message = the toast
}
```

A refusal is shown beside its field and the dialog stays open; on success it closes, the toast says
`message`, and `cbx:setup-dialog-done` bubbles from the modal with `detail.task` and `detail.data` (what
`storeDialog()` returned). With `data-confirm-step="1"` on the button the step also counts as done and the page
loads it again. Inside a modal, a `select[data-picker-search-url]` becomes a searchable Tom Select, and an
element with `data-shown-when="<value>"` shows only while a radio of the modal has that value.

Other methods: `getMissing()` (the items of "Still missing", each `title`, `problem`, optional `field` -
then "Fill it in" puts the focus into that field - or optional `legalText`, the key of a legal text such as
`privacy` or `terms` - then "Write it" opens that text in the legal editor dialog over the step, with its template
and "Let the assistant draft it"), `getSummary()` (lines for the upgrader's welcome under
"Already set from your shop") and `isAvailable()` (false: the step is not shown, for a platform or an add-on).

## 2. Definitions: `onConfigboxGetSetupSteps`

`ConfigboxSetupAssistant::getSteps()` builds the steps from its definitions and the classes, then fires

```php
KenedoObserver::triggerEvent('onConfigboxGetSetupSteps', array(&$steps, &$phases));
```

with every step (key => definition) and the phases (key => `title`, `icon`, `position`). An observer in
`<customization>/custom_observers/` changes either list in place: move a step (`phase`, `position`), make one
required or not, change its texts, remove one (`unset($steps['procurement'])`), or add a step that is a
plain definition - fields of a model, shown with the Settings' own inputs:

```php
public function onConfigboxGetSetupSteps(&$steps, &$phases) {
	$steps['shipping_note'] = array(
		'type' => 'fields',
		'phase' => 'selling',
		'position' => 15,
		'title' => KText::_('CUSTOM_STEP_SHIPPING_NOTE', 'Shipping note'),
		'intro' => KText::_('CUSTOM_STEP_SHIPPING_NOTE_INTRO', 'One line customers read before they order.'),
		'model' => 'ConfigboxModelConfig', 'recordId' => 1,
		'fields' => array('custom_shipping_note'),   // properties of the model, a store's own included
	);
}
```

The keys a definition can have, with their defaults: `type` (`fields`, `custom` for a class, `links`, `action`,
`info`), `phase`, `position` (1000), `required`, `since` (the CBX version that brought the step - it is
**New** for stores that knew an older one), `features` (the features of *What will you use?* that bring it),
`title`, `intro`, `nextLabel`, `skipLabel`, `laterLabel` (a required step's way on without saving: a link to the
next step, the step stays open and keeps the store from selling - the licence's "Enter the key later"), `laterLabelRefused`
(that link's label after a refused save on the page - the licence's "Try again later"), `continueOnly`
(true: the step has nothing to save here, its one button is `skipLabel` and sets it up later - the AI helper without
the AI add-on; a class sets it in `prepare()` on `$view->step`), `about`, `skip`, `terms`, `help` (the anchor of its
section in the guide), `fields`, `neededFields` (fields the step refuses to store empty), `sections` (folded groups of fields:
`title`, `hint`, `fields`), `fieldsFor`, `roles`, `rolesFor`, `model`, `recordId`, `part`, `partsBefore`,
`partsAfter` (field => part drawn after it), `partsEnd`, `partsUnder`, `news` (what is new, for the **New**
tag), `introMore` (the text behind "More about this"), and per field:

- `fieldLabels` (field => label) and `fieldHelps` (field => the line under it; `''` drops the Settings tooltip),
  `fieldWidths`, `columns` (2: the fields side by side);
- `fieldChoices` (field => value => `label`, `hint`): the field is drawn as radio buttons with a line each,
  whatever its type in the model - only the values named are offered;
- `fieldSwitches` (boolean field => `hint`, optional `badge`): a switch with its line;
- `fieldsInPart` (field => part): those fields are drawn once, by the part, in place of the first of them - the
  agents step's table of access modes (`agents_table`) is one. An unknown phase falls back to the first one, with a
warning in the log.

### The step "Your staff"

Key `staff`, position 25 in `people`. Its parts are `staff`, `staff_groups` (after an update) and `staff_invite` (the
dialog); each can be overridden alone. The people, groups and roles come from the service
`Store\SetupAssistant\StaffStep`; replace it with `CbxCustom\Store\SetupAssistant\StaffStep` to list other people or to
order them differently. An area or role your store adds shows up by itself. The invitation fires the events of
Permissions (`onCbxBeforeStaffInvite` and `onCbxStaffInvited`).

A dialog whose result the step lists puts `data-show-again="1"` on its `.cb-sa-dialog-submit`: the step is shown anew
after it was sent.

## 3. Phases

A phase of your own: add it to `$phases` in `onConfigboxGetSetupSteps` (`'service' => array('title' => ...,
'icon' => 'fa-screwdriver-wrench', 'position' => 45)`) and give your steps `'phase' => 'service'`. The
strip on top, the list on the left, the overview and the dashboard card follow.

## 4. Template parts

`views/adminsetupassistant/tmpl/default.php` only chooses: `welcome`, `overview` or `shell`. Everything else is a
part loaded with `$this->renderView()`, so each can be overridden alone in
`<customization>/templates/adminsetupassistant/<part>.php`:

| Part | What it draws |
|---|---|
| `welcome`, `overview` | the first-time and upgrade welcome; the overview a returning admin lands on |
| `shell` | the frame of a step: `header`, `phase_strip`, `step_list` (`step_list_phase`, `step_list_item`), the step, `dialog_leave` |
| `step_header`, `step_more`, `step_readonly`, `step_validation`, `step_missing`, `step_footer` | the parts of a step around its body |
| `step_body` | chooses the body: a class step's part, else `body_<type>` (`body_fields`, `body_features`, `body_compliance`, `body_links`, `body_action`, `body_jobs`, `body_summary`, `body_info`) |
| `fields`, `role`, `groups`, `accounts`, `quotes_pricers`, `legaltexts`, `accessibility`, `country*`, `eutax_*`, `invoices_notes`, `privacy_folders`, `partners_fix`, `field_key`, `agents_table`, `procurement` | the parts of the shipped steps |
| `role_pricers_mode` | the switch "The sales partner's regional sales manager first" inside the quote pricers' row (`quote_pricers_mode`, a `fieldsInPart` part: it renders only inside a role row) |
| `jobs_howto` | under the scheduled jobs: the button that opens how to add the lines to the server's scheduler, and the full guide in the help panel |
| `role_picker`, `groups_dialog`, `customergroup_dialog`, `business_address_dialog`, `procurement_dialog`, the legal-text editor's parts | the dialogs of the shipped steps (`role_picker` is the searchable "Who handles what" picker, drawn once per page) |
| `step_aihelper`, `step_licence`, `step_prices` | the bodies of the step classes |
| `prices_groups` | inside `step_prices`: how prices are shown, per customer group (`$this->stepData['groups']`: `id`, `title`, `b2b`, `isDefault` - `ConfigboxSetupStepPrices::getGroups()`, the default group first). One group is one question, more get a row each (`.cb-sa-price-group[data-group-id]`, the default with `data-default="1"`). Whatever the part draws posts `price_display[<group id>]` = `b2c` or `b2b` (the group's `b2b_mode` 0 / 1); a group not posted keeps its setting. Each group a `.cb-sa-field` with `data-property="price_display_<id>"` lets the back-office assistant read and fill it |
| `welcome_first`, `welcome_path`, `welcome_upgrade` | the first-time welcome (hero, the path drawing, the four cards) and the upgrade welcome (already set / new or still open) |
| `summary_ready`, `summary_almost`, `summary_upgrade`, `summary_product`, `summary_row` | the end screen's three states, "Next: your first product", and one step on it |

**Rows of the "Who handles what" picker.** Every row that opens the picker is a `.cb-sa-role-row[data-field]`
with hidden `.cb-sa-role-value` / `.cb-sa-role-other` inputs. `data-kinds` lists the options the picker offers for
that row (`you`, `other`, `keep`, `nobody`, `later`, and `same` - "the same as for all requests"; the
recommendations' supervisor row offers `supervisor`, `none`, `later`);
a row of one kind of request or one group of recommendations adds `.cb-sa-role-kind` and `data-question`, the
picker's title. `data-several="1"` lets the row take several people (the approvers, the people who price quotes, each
recommendations' group - `ConfigboxSetupAssistant::rowTakesSeveral()`; the recommendations' supervisor is one): the
picker lists the accounts with checkboxes and keeps the ticked ones as chips above the search
(`.cb-sa-picker-chosen`, each with `.cb-sa-picker-unchoose`), and `.cb-sa-role-other` posts their ids comma-separated.
`data-holders` (JSON: `id`, `name`, `email`, `isYou`) names whom the row holds now. A part of your own can draw such a
row and the picker serves it.

**What is still missing leads to its fix.** Each entry of "Still missing" (part `step_missing`) gets the button that
fixes it: "Write it" for an item with `legalText` (the shell draws the legal editor dialog on such a step,
`$this->legalDialogNeeded`), "Fill it in" for an item with `field`, else its screen in the side panel. A checklist item
of `ConfigboxSetupChecks` sets `$item->legalText` the same way (the privacy step's "Give your shop a privacy policy").

**The legal step's texts** (`ConfigboxSetupLegalTexts`): one row per text with its state - `written`, `missing`,
`optional`, `statutory`, `site`. A text in `ConfigboxSetupLegalTexts::OPTIONAL` (the imprint) is "Optional" while
empty: no check asks for it, "Write them" passes it over and its editor tabs show no "Missing". A written imprint's row
carries `pageUrl` ("Open the page"). The template of a text is the part `legaltemplate_<key>`
(`legaltemplate_imprint` for the imprint); its data is `$this->legalTemplate` - `storeName`, `address`, `email`,
`phone`, `website`, `deliveryCountries`, `managingDirector`, `companyRegister`, `vatId`, `taxNumber`, all from Store
information. Add or change rows with `onConfigboxSetupLegalTexts(&$rows)`.

**Switches.** Every Yes/No of a step (`fieldSwitches`, and the Yes/No pairs of `fields`) draws a setting never stored
(NULL) as off, the way the store reads it. An off switch shows its knob in `--cb-text-muted`; restyle it with
`.view-adminsetupassistant .form-switch .form-check-input:not(:checked)`.

**Links.** Links in a colour of their own carry no underline; hovering or focusing one underlines it. The rule has
the lowest weight (`:where`), so a part or `custom.css` overrides it with any selector.

**The upgrade's numbers** come from one place, `ConfigboxSetupAssistant::getUpgradeProgress()` (`new`, `newOpen`,
`newSet`, `waiting`): the upgrade welcome's heading and the end screen's lead read the same lists, and carry them as
`data-new-open` / `data-can-wait`. A switch of a step (`fieldSwitches`) can have an `offWarning`, shown while it is
off - the cookie consent says the same as the country step where the law requires it.

**Buttons, not links.** What opens a dialog or the help panel in place is a button: `.cb-sa-open-action` (the
"Fill it in" of a missing item), `.cb-sa-folders-how` and `.cb-sa-jobs-howto-toggle` (the folding help under the
private folders and the jobs, `aria-expanded` + `aria-controls`). The jobs' command is shown shortened
(`.cb-sa-job-command`, the site's folder as "…"); the line that is copied is the whole one in `.cb-sa-job-full`.

The data a part reads is on `$this` (`$this->step`, `$this->steps`, `$this->phases`, `$this->progress`,
`$this->stepData`, ...); see the public properties of `ConfigboxViewAdminsetupassistant`.

The dashboard's store setup is the part `setup` of `admindashboard`, with `setup_step` (one step) and
`setup_check` (one checklist item under it). Since December 2026 it is the detail of the row "Store setup" in the list
"Waiting for you", for whoever may change the settings ([The dashboard](com_configbox_dashboard.md)).

## 5. Events

| Event | Arguments | When |
|---|---|---|
| `onConfigboxGetSetupSteps` | `&$steps`, `&$phases` | the steps are built (section 2) |
| `onConfigboxSetupStepBeforeStore` | `$stepKey`, `$step` | before a step's fields are stored; throw a `KenedoValidationException` naming a field to refuse, or change what was posted with `KRequest::setVar()` |
| `onConfigboxSetupStepAfterStore` | `$stepKey`, `$state` | a step was stored and counts as done (`$state` as `getStepState()` says it) |
| `onConfigboxSetupStepSkipped` | `$stepKey` | "Set up later" |
| `onConfigboxSetupReadyToSell` | `$progress` | the first time the store is ready to sell: every required step done and nothing the checkout needs missing |
| `onConfigboxSetupMenuPages` | `&$pages` | the pages the step *Menu items* links (`ConfigboxSetupMenu::getPages()`): add, change or take one away. A page is `key`, `link`, `hostPage`, `access` and `menu` (`main`, or `legal` for the footer); give a page of your own a title with `KText` and the key `SETUP_MENU_<KEY>` through `overrides.ini` |
| `onConfigboxSetupPaymentsThroughProviders` | `&$providers` | whether the checkout's ways to pay are Commerce's payment providers (`true` by default while Commerce is on) or the classic payment methods: the step *Payment and shipping* lists and opens that list (`adminpaymentproviders` or `adminpaymentmethods`), and the check `payment-methods` counts it (`ConfigboxSetupAssistant::checkoutPaysThroughProviders()`, `countCheckoutPaymentMethods()`) |
| `onConfigboxSetupSellingItems` | `$items`, `&$blocking` | which of a step's missing things keep the store from selling although the step is not required (`ConfigboxSetupAssistant::getSellingItems()`; by default the legal texts the checkout needs - `legal-texts`, and `privacy-page` with no privacy policy at all while the legal checkout is on). Add or remove items in `$blocking`; such a step counts in `requiredLeft` and in "Almost there – N things" |

In the browser, the page dispatches (on the view element, bubbling): `cbx:setup-step-shown` (`detail.step`),
`cbx:setup-step-saved` (`detail.step`, `detail.state`) and `cbx:setup-step-refused` (`detail.step`,
`detail.issues`). The view loads by XHR: bind with a delegated listener on `document`.

The steps' own work dispatches, bubbling from its element:

| Event | `detail` | When |
|---|---|---|
| `cbx:setup-dialog-done` | `task`, `data` | a `.cb-sa-dialog` was saved (section 1) |
| `cbx:setup-role-chosen` | `field`, `kind` (`you`, `other`, `keep`, `nobody`, `later`, `same`), `accounts` (everybody chosen), `account` (the first of them, or null) | somebody was chosen in the "Who handles what" picker; the row's hidden inputs carry it into the step's save |
| `cbx:setup-key-checked` | `provider`, `ok`, `message` | an AI provider's key was checked |
| `cbx:legal-text-opened` | `key` | the legal-text editor was opened |
| `cbx:legal-text-saved` | `key`, `texts` | a legal text was saved; the step asks again what is still missing |

The tasks behind them (controller `adminsetupassistant`, all with the form token and the setup permission):
`storeStepDialog`, `getLegalText`, `storeLegalText`, `checkPrivateFolders`, `storeBusinessAddress`,
`createWebsiteGroups`, `addCustomerGroup`, `connectPurchasingSystem`.

## 6. Styles and texts

`assets/css/setupassistant.css` styles everything one class deep under `.view-adminsetupassistant`, on the
`--cb-*` tokens; your `custom.css` wins without `!important`. Its own tokens: `--cb-sa-done`, `--cb-sa-open`,
`--cb-sa-current`, `--cb-sa-gap`, `--cb-sa-radius`. Every text goes through `KText` with a key, so
`overrides.ini` rewords any of them.

## 7. What is not open

The order of the phases' *own* logic - that *What will you use?* decides which steps a store sees, and that
the store phase's required steps decide "ready to sell" - is the assistant's, not a step's. A step can be
made required, but readiness is always "every required step done".

## 8. The assistant's own work: service classes

What the assistant itself does - listing the steps, deciding which ones your store goes through, working out a
step's state and the progress, the roles of "Who does what", storing a step's fields - is done by service
classes under `Store\SetupAssistant` (in `src/Store/SetupAssistant/`). The page
[service classes](com_configbox_service_classes.md) lists them with their methods.

To change one of them, put a class of the same name under `CbxCustom\Store\SetupAssistant\<Class>` into
`<customization>/src/Store/SetupAssistant/<Class>.php`, extend the shipped class and override the method you
need; the assistant then uses yours everywhere. Code that calls the old names (`ConfigboxSetupAssistant::getSteps()`,
`ConfigboxSetupAssistant::markDone()` and the others) keeps working and reaches your class as well.

Nothing changes for steps you add: a step class in `<customization>/setup_steps/` (section 1) and the event
`onConfigboxGetSetupSteps` (section 2) work as before. Use them for a step of your own; replace a service only
when you want the assistant itself to behave differently.
