# Upload questions — the stored record and what a client sees of it

> **Scope:** how a customer's file gets into a configuration through an `upload` question, what the
> stored selection looks like, the public form every answer carries, what a client may send back, and
> how the file follows copies, removals and orders · **Last reviewed:** 2026-12-12

The type is `classes/question_types/ConfigboxQuestionUpload.php`. Everything below is in that class
unless it names another file.

---

## 1. The rule

**Where a file lives on the server is never given to a client and never taken from one.** The server
finds a stored file from its stored name alone, inside the upload folder only. A client names a file;
it never says where it is.

Before December 2026 the stored record carried the absolute server `path` and the data-folder `url`.
Both went out in every answer that carried the selection - to guests too - and a client could send a
record back with any `path`, which the server stored as given. What that reached, verified on the old
build with a canary file outside the site:

| Step | What the server did with the made-up `path` |
|---|---|
| `setSelection` / `makeSelection` with `{"name":"x.png","path":"/anywhere/file.png"}` | stored it; only the question's MIME list stood in the way (any file of an allowed type passed; a path to a missing file passed every check) |
| copy the cart line (`cart/copyPosition`, re-order) | **copied that file into the public upload folder**, where the web server serves it - a read of any file of an allowed type |
| clear the upload, remove the line, replace the upload | **deleted that file** (`unlink`) when no other selection named it |
| the `url` of the record | printed unescaped into the cart / order / quotation HTML (`views/position`), which quotation PDFs render with dompdf - markup injection into the customer's and the back office's pages and into PDFs |
| `size`, `type` | the client's word, used by the ShapeDiver visualization (removed in 3.8.372) to decide what is an image |

Mails never attached an upload, and no PDF embeds one; the reach was the copy, the delete and the
markup.

## 2. The stored record

```json
{"name":"logo.png","file":"5092-623787-3f9c0a5b2e7d41c8a1f06b9e2d4c7a10.png","size":70,"type":"image/png"}
```

| Key | What it is |
|---|---|
| `name` | The customer's own file name, cleaned (`cleanName()`: last path segment, no control characters, no `<` `>`, valid UTF-8, at most 200 characters). Only ever shown. |
| `file` | The stored name: `<cart position id>-<question id>-<32 hex characters>.<extension of the customer's file>`. The random part is long because the folder is served by the web server: the stored name is as good as the file's address, so it must not be guessable. |
| `size` | Bytes, measured on disk. |
| `type` | MIME type, measured on disk (`KenedoFileHelper::getMimeType()`). |

Records stored before December 2026 still carry `path` and `url` (and stored names with a random part
of `0`-`1000`). They keep working: `getStoredFileName()` reads the stored name from the end of the
old `path` (or `url`), and the old path itself is never used.

## 3. One way to find a file — `resolveStoredFile()`

```php
ConfigboxQuestionUpload::resolveStoredFile($record, $questionId = null)  // path or null
```

1. The stored name: `file`, else the last segment of an old record's `path`, else of its `url`.
2. It must match `STORED_NAME_PATTERN` (`^\d+-\d+-[A-Za-z0-9]{1,64}(\.[A-Za-z0-9]{1,10})?$`) - no
   slash, no `..`, nothing absolute.
3. With a question id, the name's question part must be that question (what a client may name).
4. The file must exist in the upload folder, must not be a link, and its `realpath()` must lie inside
   the folder's `realpath()`.

Every place that touches a file goes through it: `isValidValue()`, `onBeforeSetSelection()`,
`onSelectionCopied()`, `removeStoredFile()`, `getFileUrl()` (cart, order and quotation pages). No code reads a path from a record.

## 4. Input — what a client may send

| Request | What happens |
|---|---|
| A selection plus the file as multipart `file` (the drop zone; the runtime API's `setSelection` the same way) | The file is checked (extension, MIME, size - measured, the extension also against `BLOCKED_EXTENSIONS`), stored under a new stored name, and the record is built from the file. Only `name` is read from the client's JSON. |
| A record without a file in the request | It must name a file stored **for this question** (`file`, or an old record's path/url ending in one). The record is rebuilt from that file: the client's `size`, `type`, `path` and `url` are ignored. Otherwise **422 `SELECTION_REJECTED`** ("This file is not one of the files uploaded for this question…"; "This is not a file…" for something that is not a JSON object). The previous file goes when the record names another one (unless something else still names it). |
| `''` | Clears the upload; the file goes unless another position or an order still names it. |

Sending back exactly the record an answer carried is the normal case - a client re-saving a
configuration, the Magento cart re-opening a line, `cbx_shop_reorder` setting an order's selections
on a new line. The new line then shares the file; the reference check keeps it while either names it.

Write paths that set a selection without asking `isValidValue()` first (the Magento re-edit,
`testautomation::materialsPlaceOrder`) are covered by `onBeforeSetSelection()`: a record that names no
stored file of the question is dropped - the question ends up unanswered - and logged as a warning.

**Blocked extensions.** `php`, `php3`–`php8`, `phtml`, `phar`, `pht`, `phps`, `phpt`, `cgi`, `pl`,
`py`, `sh`, `asp`, `aspx`, `jsp`, `shtml`, `htaccess` are refused whatever the question allows. (The
old code meant to drop `php` from the allowed list but missed it when `php` was the first entry.)

## 5. Output — the public form

```php
ConfigboxQuestion::getPublicSelection($selection)              // on a question object
ConfigboxQuestion::getPublicSelectionOf($questionId, $selection) // with only the id
ConfigboxQuestionUpload::toPublicSelection($selection)          // the upload type's own, static
```

The base type passes every selection through; the upload type returns `name`, `file`, `size` and
`type` - never `path` or `url`, not even from an old stored record. A custom type whose stored
selection carries server-side detail overrides `getPublicSelection()` the same way.

Where it is applied:

| Surface | Where |
|---|---|
| Runtime API (`getConfiguration`, `getStructure` with a position, `explainQuestion`, `previewSelection`, `setSelection`'s `question` / `previous` / `autoChanges`, the confirmation request, cart lines in `getCart`) | `ConfigboxConfiguratorApiHelper::projectSelection($selection, $question)`, `publicMakeSelectionResponse()` |
| The configurator's own `configuratorpage/makeSelection` answer | `ConfigboxControllerConfiguratorpage::sendResponse()` → `publicMakeSelectionResponse()` (after `postMakeSelection()`) |
| Storefront MCP, chat advisor, spec tools | they read the runtime API, so they get the public form |
| Product verification (`verify_product`) | `ConfigboxProductVerificationHelper` |
| The configurator page: each question's `data-selection` attribute | `ConfigboxViewQuestion` |

**No URL in an answer.** The runtime API carries the stored name, not the address of the file. The
store's own pages (cart, order, quotation, the visualization) build the download link server-side
with `getFileUrl()`, escaped. A headless client that needs to show the file it uploaded has it
already; one that needs a link for a stored line uses the store's cart or order page.

## 6. Copies, removals, the sweep

- **Copy** (`onSelectionCopied()`, `cart/copyPosition`, re-order): the file is copied under a stored
  name of the target position; the copy's record names it. A record whose file cannot be resolved is
  copied in its public form - nothing of an old path travels.
- **Removal** (`onSelectionDiscarded()`, clear, replace): `removeStoredFile()` deletes only a resolved
  file, and only when no other cart position, session configuration or kept record names it
  (`fileIsReferencedElsewhere()`, matched on the stored name). Kept records are the quotes and orders
  (Commerce and classic) and the reference configurations of the bill of materials: `DOCUMENT_SOURCES`
  lists the tables, and removal and sweep both read that list. A new table that keeps answers goes in there.
- **Sweep** (`sweepOrphanedFiles()`, maintenance cleanup and `configbox:uploads:sweep`): a file is
  referenced when its name appears as a record's `file` value or after `file_uploads/` in an old
  record, plain or JSON-escaped, in any of those places.
- **Links to a configuration** ([how they work](../customization/com_configbox_configuration_links.md)) name the
  stored file, only one with a random name. Opening a link copies the file for the new position. A short link is a kept
  record until it expires. For a file only full links name, the sweep waits as many days as a short link works
  (`ConfigboxConfigurationLinks::getUploadGraceSeconds()`), while the store offers full links.
- **Quotes and orders** show the file as a link in "Your Selections", to the customer and in the back
  office, as long as it exists (`getDownloadUrl()`, see
  [selection lists](com_configbox_selection_lists.md#a-lines-selections-on-the-commerce-2-quote-and-order-pages)).

## 7. Tests

| Spec (host project `tests/specs/`) | Pins |
|---|---|
| `api/upload-file-path-security.spec.ts` | No answer carries a server path or the data folder; made-up records (absolute path, traversal, absolute or foreign stored name, unknown name) are refused and touch nothing on copy, clear or removal; one sent through a write path that does not validate never reaches an order; an old record (path + url in the row) goes out in the public form in every answer, the cart page and the configurator page; sending back the client's own record keeps the file and a copy still gets its own |
| `api/upload-file-lifecycle.spec.ts` | The file follows its position through copy, clear and removal, and survives while another line names it |
| `frontend/line-selections.spec.ts` LSEL-06 | A quote and an order keep the file when the cart line goes and in the sweep, and offer it to the customer and the back office |
| `api/upload-rule-condition.spec.ts` | A rule on "file uploaded" follows the upload |

## 8. Other platforms

The type is shared by every host. WordPress and Magento serve the same `public/file_uploads` folder
from their own data directory and need no change of their own: the Magento cart re-opening a line sets
the line's stored record again, which resolves by its stored name (old records included).
