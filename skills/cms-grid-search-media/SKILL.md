# SKILL: API Protocol, Multilingual Search, CMS Data Grid, Revisions & Dual-Tab Media Picker

## 1. Purpose and Architectural Scope

This skill defines the client-server communication protocol, multilingual text normalization and search architecture, rich CMS data table/list capabilities, record revision history and concurrency conflict guards, and the dual-tab multi-file/image picker & uploader for dependency-free **HTML5 + Modern CSS + Vanilla JS ES2026+ (Light DOM Web Components)** paired with **PHP 8.5 + MySQL 8.4** on **shared hosting**.

### Non-Negotiable Constraints

* **Zero External UI/CSS/JS Libraries:** Implement all API clients, search highlighters/normalizers, CMS grids, revision drawers, and media pickers using native browser APIs, CSS custom properties/`@layer`, and Light DOM `BaseComponent` classes without external CSS or JS frameworks.

* **Consistent JSON Envelope & Security:** Every JSON endpoint must return a uniform response envelope, enforce CSRF tokens on state-changing requests, respect RBAC permissions on the server, and prevent double submissions and hung connections.

* **Soft-Delete Default & Auditability:** Standard delete actions in CMS grids soft-delete records (`is_active = 0` / `deleted_at`) rather than hard-deleting them, and every create/update/soft-delete/restore/bulk action integrates with revision history and audit logging.

## 2. Standard API Protocol & Request Lifecycle (`api-client`)

### Uniform JSON Response Envelope

All PHP 8.5 JSON endpoints must return a single consistent structure:

```json
{
  "ok": true,
  "data": {},
  "meta": {
    "page": 1,
    "per_page": 20,
    "total": 0,
    "total_pages": 0,
    "lang": "tr",
    "dir": "ltr"
  },
  "error": null
}
```

When an error occurs, `ok` is `false`, `data` is `null` (or partial non-fatal details where explicitly documented), and `error` provides structured diagnostics:

```json
{
  "ok": false,
  "data": null,
  "meta": {
    "lang": "tr",
    "dir": "ltr"
  },
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "Lütfen zorunlu alanları kontrol edin.",
    "fields": {
      "title": "Başlık alanı zorunludur."
    }
  }
}
```

### Client Request Guardrails (`api-client`)

* **CSRF Header Injection:** Automatically attach `X-CSRF-Token` on `POST`, `PUT`, `PATCH`, and `DELETE` requests and handle token refresh/rejection (`419` / `403` / `CSRF_INVALID`) cleanly.

* **Timeouts & Abort Support:** Support `AbortSignal` composition and default request timeouts (`AbortSignal.timeout`) so slow shared-hosting connections fail predictably with a clear timeout code rather than hanging indefinitely.

* **Double-Submission Lock (`in-flight` guard):** Prevent accidental duplicate mutations (double-clicking "Save", "Publish", "Soft-Delete", or "Submit") by tracking active mutation keys (`METHOD + URL + payload fingerprint` or explicit action lock) and disabling/locking the trigger during in-flight requests.

* **Offline Queue Handoff:** When offline or encountering transient network failure on eligible mutations, hand off to `offline-sync-manager` (`IndexedDB`) with explicit UI state (`queued_offline`) rather than silently losing user input.

## 3. Multilingual Search & Character Normalization (`search-normalizer` & `global-search-bar`)

### Search Scope

* **Site-Wide Search (`global-search-bar`):** Searches across pages, posts (`post`), events (`event`), cards (`card`), and public announcements in the active language/dialect (with fallback rules), grouping results by content type and supporting instant suggestions, keyboard arrow navigation, and direct navigation.

* **Module & CMS Detailed Search:** Supports multi-criteria querying in CMS lists and public listings by search term, content/item type, status (`draft`, `published`, `scheduled`, `archived`), active/inactive flag, language/dialect, category/tag, date range, flash flag (`is_flash`), and creator/updater.

### Character Normalization Rules

Normalize both indexed/searchable strings and incoming search queries across scripts and dialects:

* **Turkish (`TR`):** Normalize case and diacritic variants consistently (`İ` / `I` / `i` / `ı`, `Ş`/`ş`, `Ğ`/`ğ`, `Ü`/`ü`, `Ö`/`ö`, `Ç`/`ç`) so searches work reliably regardless of casing or Turkish `I`/`İ` pitfalls.

* **Kurdish Dialects (`ku-kmr` Kurmanci, `ku-zza` Zazaki, `ku-ckb` Sorani):** Preserve and normalize Kurdish characters (`Î`/`î`, `Ê`/`ê`, `Û`/`û`, `Ş`/`ş`, `Ç`/`ç` in Latin scripts; Arabic-script forms and ligatures/diacritics in Sorani) so queries match accurately without breaking dialect distinctions.

* **Arabic & Other Managed Languages (`AR`, `DE`, `FR`, `RU`, `ES`):** Normalize diacritics/harakat and common letter variants while respecting `ltr`/`rtl` direction in result display.

### Result Highlighting & Empty/Zero-Result Handling

* **Safe Highlighting:** Highlight matched query tokens cleanly without injecting raw unescaped HTML from user input; build highlighted segments/nodes safely (`textContent` + `<mark>` nodes or escaped token spans).

* **Zero-Result UX:** When no exact matches are found, show clear feedback, suggest related/broader terms or categories, and allow clearing active filters in one click.

* **Visibility & Permission Filtering:** Public search endpoints must strictly return only active, published, non-expired, non-deleted items (`is_active = 1`, `status = 'published'`, `deleted_at IS NULL`). CMS search endpoints must scope results to the authenticated user's RBAC permissions.

## 4. Rich CMS Data Table & Detail Drawer (`cms-data-grid` & `record-detail-drawer`)

### Core Grid Capabilities

`cms-data-grid` provides a unified, mobile-first table/list management experience across CMS modules:

* **Per-Column Search & Multi-Filter Controls:** Search within specific columns alongside global search, combined with filters for status, language/dialect, flash status, date range, and custom module attributes.

* **Column Sorting:** Support ascending/descending/unsorted cycling on sortable columns with clear `aria-sort` attributes and keyboard accessibility.

* **CRUD & Soft-Delete Actions:** Support creating new records, editing existing records, **soft-deleting** (`is_active = 0` / `deleted_at`) by default, opening a rich **detail card/drawer (`record-detail-drawer`)**, and executing bulk actions on selected rows.

* **Flash Indicator & Thumbnail Column (`related flash` + `small visual`):**

  * Render a dedicated **small visual (`thumbnail`)** preview for every record (with a clean fallback placeholder when no image is assigned, and respecting `is_flash` / badge state).

  * Render the **related flash (`flash_label` / `is_flash`)** indicator/note clearly so editors can spot urgent/highlighted/flash records and filter or toggle them immediately.

* **Mobile-First Responsiveness:** Automatically adapt wide multi-column tables on small screens (`360px`+) into readable stacked cards/rows with accessible action menus and `44x44px` touch targets without horizontal page overflow.

### Record Detail Drawer (`record-detail-drawer`)

* Opens when inspecting or opening a record's detail card from `cms-data-grid` or a listing.

* Displays full localized details, thumbnail/media preview, flash status/label, publication dates, revision summary, and quick actions (edit, toggle active/soft-delete, view revisions) with focus management and `<dialog>`/drawer close handling.

## 5. Revision History & Concurrency Conflict Guard (`revision-history-panel`)

* **Automatic Snapshots:** Before updating or performing major state transitions on supported entities (`pages`, `page_blocks`, `content_items`, `dynamic_forms`, `legal_documents`, `site_settings`), persist a JSON snapshot into `record_revisions` with `revision_no`, `change_note`, `created_by`, and timestamp.

* **Revision Inspection & Restore:** Allow authorized users to browse revision history, inspect field/translation differences or snapshots, and restore a previous revision (which itself records a new revision and `audit_logs` entry rather than silently erasing history).

* **Concurrent Edit Conflict Detection:** Track record `updated_at` (and/or active edit lock/session metadata). If another user saves changes to the same record while a form is open, warn the user before overwriting and offer clear choices: reload latest data, review changes, or explicitly override with documented reason/audit trail.

## 6. Dual-Tab Multi-File / Image Picker & Uploader (`media-picker-modal` & `media-upload-service`)

Every file/image/media selection field in the CMS uses a single standardized modal component (`media-picker-modal`) built around `<dialog>` with **two mandatory tabs** and **multi-selection / multi-upload support in both tabs**:

### Tab 1: Upload from Computer (`Bilgisayardan Yükle`)

* **Multi-File Selection & Drag-and-Drop:** Support selecting multiple files at once via file input (`multiple`) or dragging and dropping multiple files onto the dropzone, with mobile/touch friendly trigger buttons.

* **Client Pre-Checks & Upload Progress:** Validate allowed file types and size limits upfront, display per-file and overall upload progress indicators, and allow cancelling/retrying failed uploads.

* **Partial Failure Handling:** If a batch of multiple files contains both valid and invalid/oversized/corrupt files, process/save valid files while reporting clear per-file error reasons for rejected ones instead of discarding the entire batch.

* **Auto-Selection After Upload:** Newly uploaded valid files can be automatically selected (preserving order) so the editor can immediately insert/attach them or switch to Tab 2.

### Tab 2: Select from Existing Files / Images (`Mevcut Dosya veya Görsellerden Seç`)

* **Live Search & Filtering:** Search existing library items in real time by filename, title/alt/tag, media type (`image`, `video`, `audio`, `document`), or date/folder filter.

* **Visual & File Preview:** Display crisp thumbnails for images/videos, clear metadata/icons/previews for audio and documents, dimensions/file size, and selected order badges.

* **Multi-Selection & Ordering:** Allow selecting **multiple existing items** at once (checkbox/selection toggle + clear selection counter), preserve selection order (`1, 2, 3...`), and return the selected media list to the calling field, gallery, or block.

### Server-Side Upload & Authorized File Serving (`media-upload-service`)

* **Strict Server Validation:** Verify real file MIME/magic bytes (via PHP `finfo` / image inspection), enforce allowed extensions and max file sizes, sanitize/randomize stored filenames, and strip dangerous/executable content.

* **Derivative / Thumbnail Generation:** Generate thumbnails or optimized derivatives where supported and record dimensions, file size, MIME type, and SHA-256 checksum in `media_assets`.

* **Private / Authorized File Endpoint:** For private or permission-restricted documents (`is_private = 1`), serve files through an authorized PHP endpoint that verifies RBAC permissions and sets proper `Content-Type`, `Content-Disposition`, and `X-Content-Type-Options: nosniff` headers instead of exposing direct unauthenticated public URLs.

## 7. Component & Service Inventory (Parça 3)

| Component / Module | Type | Responsibilities |
| :--- | :--- | :--- |
| `api-client` | JS Core Module | Uniform `{ ok, data, meta, error }` handling, `X-CSRF-Token`, timeouts, double-submit lock, offline queue handoff |
| `search-normalizer` | PHP 8.5 + JS Utility | TR, Kurdish dialects (`kmr`, `zza`, `ckb`), AR, and other language normalization, safe match highlighting, suggestions |
| `global-search-bar` | Search UI Component | Site-wide search across pages, posts, events, and cards with grouped results, live suggestions, keyboard & RTL support |
| `cms-data-grid` | CMS Grid Component | Per-column search, sorting, multi-filters, add/edit/soft-delete, bulk actions, flash badge/label, thumbnail preview, mobile card mode |
| `record-detail-drawer` | CMS / UI Component | Detail card/drawer view for records with media/flash/status metadata, quick actions, focus restoration |
| `revision-history-panel` | CMS Revision Module | Revision list, snapshot inspection/restore, concurrent modification conflict detection & resolution prompt |
| `media-picker-modal` | CMS Picker (`<dialog>`) | Dual-tab picker: Tab 1 multi-upload (drag/drop, progress, partial errors) & Tab 2 existing library (live search, preview, multi-select) |
| `media-upload-service` | PHP 8.5 Service | Multi-file upload handling, MIME/magic-byte & size validation, thumbnail/metadata generation, authorized private file delivery |

## 8. Edge Cases & Verification Checklist

* **Double-Click Mutation:** Rapidly double-click "Save" or "Soft-Delete" in `cms-data-grid` and verify only a single request executes while the second is blocked by the in-flight guard.

* **Multilingual & Dialect Search:** Search terms containing `İ`/`I`/`i`/`ı`, Kurdish (`Î`, `Ê`, `Û`, `Ş`, `Ç`), or Arabic text and verify expected matches, safe highlighting, and zero leakage of draft/soft-deleted items on public endpoints.

* **Partial Multi-File Upload:** Upload a mixed batch of valid images/files and an invalid/oversized file in Tab 1; verify valid files succeed and only invalid ones show per-file errors.

* **Concurrent Edit Conflict:** Open the same record in two sessions, save in the first, and attempt to save in the second; verify conflict warning and safe reload/override options appear.