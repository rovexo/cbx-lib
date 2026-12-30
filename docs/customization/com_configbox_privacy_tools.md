# Privacy tools: export, anonymisation, staff activity

> **Audience:** developers customizing a store · **Last reviewed:** 2026-12-21 · Store owners: see the admin guide's
> [Data protection (GDPR)](../admin-guide/settings/data-protection-gdpr.md).

CBX answers data protection requests with three tools, all in `helpers/privacy.php` (`ConfigboxPrivacy`) and
`helpers/staffaudit.php` (`ConfigboxStaffAudit`):

- **Export** - a ZIP with `data.json` (one entry per area) and `files/` (uploaded files). Back office: the "Data
  protection" card on the customer screens. Storefront: "Download my data" on the Account page (tab Account; there on every store, with or without the second sign-in step).
- **Anonymise** - on a deletion request, from the card. Overwrites personal data area by area, keeps orders within the
  retention period, records the request without personal data.
- **Staff activity** - who in the back office opened, saved, deleted or downloaded which customer, company, order or
  quote, and who exported or anonymised a person.

Everything below can be changed from the customization folder; none of it needs a core edit.

## The subject

Every function takes a **subject** - one person, with every record that belongs to them:

```php
array(
	'platformUserId' => 442,        // the website account, 0 if none
	'cbUserIds'      => array(4771), // #__cbx_users
	'partyIds'       => array(837),  // #__cbx_party (persons only)
	'label'          => 'Markus Lindner <m.lindner@example.com>',
)
```

Build one with `ConfigboxPrivacy::getSubjectForCustomer($cbUserId)`, `getSubjectForParty($partyId)`,
`getSubjectForPlatformUser($platformUserId)` or `getSubjectForEmail($email)`.

## Your own data in the export and the anonymisation

An **area** is one kind of record. Add one for your own tables with the event `onConfigboxPrivacyGetAreas(&$areas)`:

```php
// data/customization/custom_observers/LoyaltyPrivacy.php (registered in #__cbx_connectors)
class ObserverLoyaltyPrivacy {

	public function onConfigboxPrivacyGetAreas(&$areas) {
		$areas['loyalty'] = array(
			'label' => KText::_('MY_LOYALTY_AREA', 'Loyalty card'),
			// What is kept: rows for data.json, absolute paths of files for files/
			'collect' => function($subject) {
				$db = KenedoPlatform::getDb();
				$db->setQuery("SELECT * FROM `#__my_loyalty` WHERE `cb_user_id` IN (".implode(',', array_map('intval', $subject['cbUserIds'] ?: array(0))).")");
				return array('rows' => $db->loadAssocList() ?: array(), 'files' => array());
			},
			// Anonymise: how many records changed, how many were kept and why
			'anonymise' => function($subject, $options) {
				$db = KenedoPlatform::getDb();
				$db->setQuery("UPDATE `#__my_loyalty` SET `name` = NULL, `email` = NULL WHERE `cb_user_id` IN (".implode(',', array_map('intval', $subject['cbUserIds'] ?: array(0))).")");
				$db->query();
				return array('changed' => $db->getAffectedRows(), 'kept' => 0, 'note' => '');
			},
		);
	}
}
```

The area then shows on the card with its count, goes into `data.json` under its key and runs with the anonymisation.
You can also replace or remove a stock area (`unset($areas['chat'])`, or another `anonymise` callable) - the keys are
`customer`, `party`, `addresses`, `quotes`, `orders`, `classic_orders`, `uploads`, `carts`, `chat`, `agentlog`,
`access`, `legal` (accepted terms, withdrawals and newsletter consent - `ConfigboxLegalAcceptance::collectForPrivacy()` /
`anonymiseForPrivacy()`, see [The legal layer](com_configbox_legal_checkout.md)). They run in this order; `uploads` runs before `carts` because it needs the carts to find the files.

## Events

| Event | Arguments | When |
|---|---|---|
| `onConfigboxPrivacyGetAreas` | `(&$areas)` | every time the areas are read - card, export, anonymisation, the notice after a website account was deleted |
| `onConfigboxPrivacyBeforeAnonymise` | `($subject, &$options)` | before anything is changed. `$options`: `reference`, `channel` (`backoffice`, `joomla-privacy`, `wp-privacy`, `cli`), `retentionCutoff` (orders placed after it are kept). Throw to stop. |
| `onConfigboxPrivacyAfterAnonymise` | `($subject, $summary)` | after all areas ran. `$summary[area] = array(label, changed, kept, note, failed)` - tell another system (CRM, newsletter tool) here. |
| `onConfigboxPrivacyBeforeExport` | `($subject, &$data, &$files)` | before the ZIP is written: add to or remove from `data.json` and the files (`zip path => absolute path`). |
| `onConfigboxGetStaffAuditControllers` | `(&$controllers)` | the back-office controllers whose tasks are logged, `controller => subject type`. Add your own screens. |
| `onConfigboxStaffAuditRecord` | `(&$entry)` | before an entry is written. Set `$entry['skip'] = true` to leave it out, or change the note. |

## The back-office card

`views/adminprivacycard` (`ConfigboxViewAdminprivacycard`), shown on the Commerce customer screen through the property
type `privacyactions` (`src/Customer/Models/PartyModel.php`, property `privacy_actions`) and on the classic customer screen through the
part `admincustomer/privacy`. Its parts, each overridable alone in `templates/adminprivacycard/`:

| Part | Shows |
|---|---|
| `default` | the card: title, intro, the parts below |
| `inventory` | the table of areas and counts |
| `requests` | the requests answered so far (`$this->requests`) |
| `download` | "Download all data" |
| `anonymise` | "Anonymise on a deletion request", collapsible: what is removed and kept, "This cannot be undone", the tick "I have checked who is asking", the request reference, "Anonymise now" and "Cancel" |
| `done` | in place of `inventory`, `requests`, `download` and `anonymise` once the person was anonymised: the badge, when, by whom, the reference, and how many orders were kept (`$this->getErasure()`, `$this->getKeptOrderCount()`) |

Put the card on a form of your own with a property `'type' => 'privacyactions', 'subjectParam' => 'party_id'` (or
`customer_id`), or render it anywhere with
`KenedoView::getView('ConfigboxViewAdminprivacycard')->setSubjectBy('party_id', $id)->display()`.

Styles: `.cb-privacy-card`, `.cb-privacy-inventory`, `.cb-privacy-anonymise` (a `details.cb-fold`, `[open]` when
expanded; its `.cb-fold-summary` carries the fold's chevron and `aria-expanded`), `.cb-privacy-anonymise-cancel`,
the download's `.cb-data-download-label-idle` / `.cb-data-download-label-busy` / `.cb-data-download-busy-note`
(configbox/dataDownload shows the busy ones while it works), `.cb-privacy-done`.

## The customer's "Download my data"

The part `accountsecurity/yourdata` (override: `templates/accountsecurity/yourdata.php`), posting to
`controller=privacy&task=downloadMyData` (form token, signed-in customers with an account). One download a day: after
one the button is off and the card says "You downloaded your data on … You can download it again from …"
(`$this->dataDownloadWaitText`, `.cb-account-yourdata-wait`, text `PRIVACY_YOURDATA_DOWNLOADED_RECENTLY`); the task
answers 429 `DOWNLOADED_RECENTLY` meanwhile. The interval comes from the customer's last download in
`cbx_privacy_requests` (`ConfigboxPrivacy::getCustomerDownloadWait()`); change it with the system variable
`privacy_download_interval_hours` (`0` = no wait). On top, at most three tries an hour per customer - the system variable
`rate_limit_data_export` (`"<count>/<seconds>"`, `"0"` switches it off; see `ConfigboxRateLimitHelper`).

## JavaScript

`configbox/dataDownload` sends any `.cb-data-download-form` in the background and saves the ZIP - a `<form>`, or (inside
another form, where a nested `<form>` is dropped by the browser) any element with `data-action` whose
`.cb-data-download-button` posts its `[data-name]` fields. A JSON answer's message goes into `.cb-data-download-problem`. Events, bubbling from the form: `cbx:data-download-done`,
`cbx:data-download-failed` (`detail.message`). `configbox/adminPrivacy` keeps the anonymise button off until the
confirmation is ticked, posts the `[data-name]` fields through a form of its own (event `cbx:privacy-anonymise-sent`
just before) and keeps `aria-expanded` in step. Overriding a card part: keep the fields as `data-name`, not `name` - the
card sits inside the customer screen's form, and named fields would be posted with every save of it.

## Staff activity

Table `#__cbx_staff_audit` (old name `#__configbox_staff_audit`) (`created_at`, `staff_user_id`, `staff_name`, `action`, `subject_type`, `subject_id`,
`surface`, `note`); screen `adminstaffaudit` (Settings menu > Staff activity), model `ConfigboxModelStaffaudit` - add
columns through `model_property_customization/staffaudit.php` like any model. The list's "Record" column is
`subject_type` drawn by its `listValue` callable, `ConfigboxStaffAudit::getRecordCellHtml($record)` - the kind and the
id as one link to the record's screen (`ConfigboxStaffAudit::getSubjectUrl()`, from the controllers of
`onConfigboxGetStaffAuditControllers`); give `subject_type` a `listValue` of your own to draw it differently. Inside the
list's card, under its title, the part `adminstaffaudit/notice` (override `templates/adminstaffaudit/notice.php`) says
when recording is switched off - the view puts its output into `$contentAfterTitle`, so it stays after a filter
re-renders the list; it renders nothing while recording is on. Without any entry the part `adminstaffaudit/listempty` ("Nothing recorded yet") stands in place of the table
(`hideListTableWhenEmpty()`); under the table the part `adminstaffaudit/listfooter` reads "Showing 1–6 of 214 · Entries
older than 90 days are removed automatically." (`$this->listTotalCount`, `$this->retentionDays`). Both are the
listing hooks every Kenedo list has - see [Views & templates](com_configbox_overriding_views_and_templates.md). Record your own actions with
`ConfigboxStaffAudit::record($action, $subjectType, $subjectId, $surface, $note)`. The log names records by id only;
keep customer data out of the note.

**Filters.** The list's Filters button opens the part `adminstaffaudit/filters` (override
`templates/adminstaffaudit/filters.php`): Who (a searchable picker), What, Record, Record ID, From and To, with Apply and
Clear filters. Its fields are `sa[who|action|subject|subject_id|from|to]`; Apply sends `sa_apply=1`, Clear filters
`sa_reset=1`, and the values stay in the session while the list is paged or sorted. The view puts the choices on
`$this->filterChoices` (What and Record from the properties' `choices`, so an action or a kind of record added through
`model_property_customization/staffaudit.php` is offered too) and the values on `$this->auditFilters`. The query side
is `ConfigboxModelStaffaudit::cleanListFilters()` and the protected `getListFilterConditions()` - extend the model and
override it to filter on a column of your own; the days From and To are the reader's (`KenedoTimeHelper`), both
included. The panel's script is the module `configbox/staffAuditList` (hooks: `.cb-staff-audit-filter-form`,
`[data-cb-staff-audit-filter]`, `.cb-staff-audit-filter-apply`); the layout is `.cb-staff-audit-filter-grid` in
`admin.css`. A filter of a store's own property still shows in Kenedo's filter row under the panel
(`addDropdownFilter` / `addSearchBox` on that property).

**Read-only.** The list has no row checkboxes (`'listCheckboxes' => false` on its `id`, see `KenedoPropertyId`), and
nothing stores, changes or deletes an entry by hand: `ConfigboxControllerAdminstaffaudit` refuses every record task
Kenedo brings (store, apply, save, copy, delete, remove, publish, ordering) with 403 `STAFF_AUDIT_READ_ONLY`, and the
model's `store()` and `delete()` throw. Entries go only by the retention setting (`ConfigboxStaffAudit::prune()`).

Requests (export and erasure) are recorded in `#__cbx_privacy_requests` (old name `#__configbox_privacy_requests`) (`ConfigboxPrivacy::getRequests($subject)`).

## Joomla's privacy component

`plg_privacy_configbox` (shipped in the package) adds the store's data to an export request of Joomla's **Users >
Privacy** and anonymises it with a removal request, through the functions above - so your own areas are included
there too.

## WordPress's privacy tools

The plugin registers an exporter and an eraser named "ConfigBox" (`wp_privacy_personal_data_exporters` /
`_erasers`, file `privacy.php` of the plugin), so **Tools > Export Personal Data** and **Tools > Erase Personal Data**
include the store's data, your own areas too:

- The export gives one group per area, one area per page of WordPress's export. Uploaded files are listed by name;
  the files themselves are in the ZIP of the card in the back office.
- The erasure runs `anonymise()` with channel `wp-privacy`. Orders within the retention period are reported to
  WordPress as retained, an area that failed as retained with a message.
- The person is the website account with the request's e-mail address, or else whoever uses that address
  (`getSubjectForPlatformUser()`, then `getSubjectForEmail()`).
- ConfigBox's records name the request by its number (`WordPress privacy request #<id>`), never by the e-mail
  address, which would outlive the erasure there.

Deleting a website account (**Users > Delete**) deletes its customer record (`ConfigboxUserHelper::deleteUser()`,
hook `deleted_user`) and tells the administrator what ConfigBox still keeps about the person, as on Joomla. An
account whose data was anonymised first has no customer record left to delete: the anonymisation unlinks it.

## Other platforms

The component's functions are platform-neutral; WordPress's glue is above.

**Magento** has no request handling of its own for access or erasure. What the module connects:

- Deleting a customer (admin grid, customer page, API) runs `ConfigboxUserHelper::deleteUser()` - observer
  `Rovexo\Cbx\Observer\CustomerDeleted` on `customer_delete_commit_after`: the customer record goes, everything else
  stays, and the admin's message links to the customer screen. Never an anonymisation.
- "Download my data" is the Account security tab, linked from Magento's account navigation.
- A GDPR extension's erasure step is where a store calls `ConfigboxPrivacy::getSubjectForEmail()` and `anonymise()` -
  an observer of that extension's event in the store's own module, booting ConfigBox with
  `Rovexo\Cbx\Model\ComponentBoot::ensure()` first.

Messages with a link (like the one after a deletion) reach Magento's message block as the complex message
`configboxText`, rendered by `Rovexo_Cbx::messages/text.phtml` (links and simple emphasis kept, the rest escaped);
override the template in a theme.
