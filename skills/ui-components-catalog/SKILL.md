# SKILL: UI Components Catalog (Slider, Cards, Navbar, Footer, Sidecar, Calendar, Detail, Gallery, Document Viewer & Page Settings)

## 1. Purpose and Architectural Scope

This skill defines the visitor-facing and CMS-managed UI component catalog for dependency-free **HTML5 + Modern CSS + Vanilla JS ES2026+ (Light DOM Web Components)** web applications, content management systems (CMS), and mobile-first Progressive Web Apps (PWA) backed by **PHP 8.5 + MySQL 8.4** on **shared hosting**.

It covers:

* 2–3 modern animated **`hero-slider` variants**
* **4–5 `content-card` variants** (with small visual/`thumbnail` and related `flash` badge/label support)
* 3–4 `site-navbar` variants
* **`site-footer` layouts** (including contact info, location/map links, dynamic form shortcuts, and KVKK/legal links)
* **`sidecar-drawer` menus** (for both site navigation/quick panels and role-filtered CMS sidecar menus)
* **General content & rich-text blocks** (with optional `TTS` integration)
* **Event calendar views** (`event-calendar`)
* **Detail page layouts** (`detail-view-layout`)
* **Photo gallery & lightbox/viewer** (`photo-gallery-viewer`)
* **Document viewer** (`document-viewer` supporting both **vertical** scroll flow and **horizontal page-by-page / book-style turn** modes)
* **CMS page settings** (`cms-page-settings` including SEO/meta, URL slug + redirect preservation, language/dialect support, scheduling, block ordering, and menu/contact placement controls)

### Non-Negotiable Constraints

* **Zero External UI/CSS/JS Frameworks:** Do not rely on Tailwind CSS, Bootstrap, jQuery, React, Vue, or third-party UI component kits. Build with native HTML5, modern CSS (`@layer`, custom properties, logical properties, container/media queries, `content-visibility: auto`), and Light DOM `BaseComponent` custom elements.
* **Mobile-First & Touch Ergonomic:** Every component must start cleanly at `360px`–`430px` mobile viewports with `>= 44x44px` touch targets, `env(safe-area-inset-*)` support where anchored to edges/bars, and zero unintended horizontal viewport overflow (`100vw` traps).
* **Multilingual (`i18n`) & `LTR` / `RTL` Ready:** Every component must support active language/dialect selection (`TR`, `EN`, `KU` dialects `kmr`, `zza`, `ckb`, plus CMS-managed languages such as `DE`, `FR`, `RU`, `ES`, `AR`), fallback resolution, and right-to-left (`dir="rtl"`) layouts without broken arrows, offsets, or clip regions.
* **Accessibility & Reduced Motion:** Every interactive widget must support keyboard navigation, focus management/restoration, `aria-live` status updates where needed, and `@media (prefers-reduced-motion: reduce)`.

## 2. Variant-Based Component Design Standard

Rather than duplicating separate custom elements for every visual style, each UI component uses a single cohesive Light DOM Web Component (`HTMLElement`) driven by a `variant` attribute/setting and structured data/translation payloads:

* **Single Contract, Multiple Variants:** Changing `variant` swaps layout/animation/density rules while keeping DOM ref caching (`this.refs`), `AbortController` teardown (`this.controller.abort()`), and `CustomEvent` emission predictable.
* **CMS Block & Translation Alignment:** When rendered inside a page block (`page_blocks`), each component receives structural settings (`settings_json`, `variant_key`, `device_visibility`, `published_at`, `expires_at`) and localized content (`payload_json` or entity translation records) resolved for the active locale with cycle-safe fallback.
* **Logical CSS Properties:** Prefer CSS logical properties (`margin-inline`, `padding-inline`, `inset-inline-start`, `text-align: start`, `border-start-start-radius`) so `dir="ltr"` and `dir="rtl"` work naturally without writing duplicate stylesheets.

## 3. Visitor & CMS UI Component Specifications

### 3.1 Hero Slider (`hero-slider`) — 2–3 Modern Animated Variants

`hero-slider` presents primary banners, announcements, campaigns, or featured items at the top of pages or sections.

* **3 Core Variants (`variant="cinematic-kenburns" | "split-editorial" | "card-stack-fade"`):**
  1. `cinematic-kenburns`: Full-bleed responsive media background with subtle GPU-friendly scale/pan motion, gradient scrim for text contrast, localized headline/lead/CTA, and slide progress indicator.
  2. `split-editorial`: Asymmetric desktop / stacked mobile layout pairing a structured editorial text/CTA column (with optional flash badge) alongside a framed image or media visual.
  3. `card-stack-fade`: Modern layered slide transition with crisp depth/opacity/translate motion and compact metadata pills.

* **Controls & Interaction:**
  * Touch swipe / pointer drag support with directional awareness (`LTR` vs `RTL`).
  * Previous/next buttons, slide indicators/dots, keyboard left/right arrow support, and play/pause auto-advance toggle.
  * Auto-advance pauses on hover, focus inside the slider, hidden page visibility, or `prefers-reduced-motion: reduce`.

### 3.2 Content Cards (`content-card`) — 4–5 Card Variants

`content-card` standardizes cards across news posts, events, services/features, directory/record items, and flash highlights.

* **5 Core Variants (`variant="news" | "event" | "feature" | "compact-list" | "flash-highlight"`):**
  1. `news`: Editorial news/article card with small visual/`thumbnail`, optional flash badge (`is_flash` + `flash_label`), publish date/category, title, concise summary, and detail link.
  2. `event`: Event card displaying date/time badge (`event_start_at` / `event_end_at`), location summary or map indicator, thumbnail/visual, title, and event detail/calendar link.
  3. `feature`: Service, capability, or program card with icon/visual, concise description, and primary action link.
  4. `compact-list`: Dense mobile-first horizontal/row card suitable for sidebars, related items, or high-density feeds, preserving thumbnail and flash status cleanly.
  5. `flash-highlight`: High-visibility announcement/urgent/featured card highlighting `is_flash` items with crisp badge treatment and immediate call to action.

* **Shared Card Rules:**
  * Every card cleanly handles missing images via a consistent fallback placeholder (`thumbnail_path` -> fallback/placeholder) and renders `flash_label` only when active/present.
  * Clicking a card or its action can either navigate to the detail view or emit a `CustomEvent` (e.g., `card-selected` / `open-detail`) for drawer/modal inspection.

### 3.3 Navigation Bar (`site-navbar`) — 3–4 Menu Variants

`site-navbar` provides primary site navigation, language/dialect switching, search access, PWA install trigger, and mobile navigation.

* **4 Core Variants (`variant="standard-bar" | "centered-brand" | "topbar-utility" | "minimal-floating"`):**
  1. `standard-bar`: Classic brand mark on the start side, navigation links, and utility actions (search, language switcher, PWA install button) on the end side.
  2. `centered-brand`: Centered logo/brand identity with balanced navigation groups or drawer triggers on either side.
  3. `topbar-utility`: Two-tier header combining an upper utility strip (contact info, quick dynamic form/announcement links, language/dialect selector) with the main navigation bar below.
  4. `minimal-floating`: Clean, compact navigation bar designed for content-focused or landing layouts while retaining full search, language, and mobile menu access.

* **Core Capabilities:**
  * Multi-level dropdown/submenu support with keyboard (`Escape`, arrow keys) and click-outside dismissal.
  * Active language/dialect switcher (`TR`, `EN`, `KU` dialects `kmr`, `zza`, `ckb`, plus active CMS-managed languages) reflecting `lang` and `dir` (`ltr`/`rtl`).
  * Integrated trigger for `global-search-bar` and `pwa-install-prompt`.
  * Mobile-first hamburger/drawer toggle with `>= 44x44px` hit target and focus return on close.

### 3.4 Page Footer (`site-footer`)

`site-footer` renders the bottom site band across pages, respecting active language/dialect and `LTR`/`RTL` direction.

* **Core Capabilities:**
  * Multi-column layout collapsing smoothly to a single-column accordion or stacked sections on narrow mobile viewports (`360px+`).
  * Displays contact details (phone, email, hours), integrated `location-map-box` / Google Maps location links, and links/triggers for active forms placed in the contact area (`show_in_contact = 1`).
  * Renders links to active legal/KVKK documents (`kvkk_notice`, `explicit_consent`, `cookie_policy`, `terms`, `legal_impressum`), cookie preference trigger, and copyright/version metadata.

### 3.5 Sidecar Menu (`sidecar-drawer`) — Site & CMS Sidecar Menus

`sidecar-drawer` serves both as a **CMS administrative sidecar menu** and as a **visitor/utility sidecar drawer** (e.g., quick navigation, filters, or contextual panel).

* **Core Capabilities:**
  * Hierarchical tree navigation (`parent_id`, `sort_order`, `icon_name`, `badge_text`) supporting expand/collapse groups and active item highlighting.
  * **Role & Permission Filtering (`RBAC`):** In CMS mode, filters menu items according to the authenticated user's role hierarchy and permission keys so unauthorized modules/actions are not exposed in navigation.
  * **Dynamic Placement & Active Toggle Support:** Reflects menu items toggled active/inactive (`is_active`) or added/removed dynamically from menus (including forms with `show_in_menu = 1`).
  * **Mobile & Desktop Behavior:** Collapsible/docked on desktop viewports and slide-over drawer on mobile/tablet viewports with `env(safe-area-inset-*)` padding, backdrop/close controls, and `LTR`/`RTL` edge alignment (`inset-inline-start` / `inset-inline-end`).

### 3.6 General Content & Rich-Text Block (`rich-content-block`)

`rich-content-block` renders general editorial content, headings, paragraphs, lists, quotes, tables, and sanitized rich HTML across pages and sections.

* **Core Capabilities:**
  * Consumes server-sanitized HTML (`body_html`) and structured content blocks in the active language/dialect (with fallback).
  * Supports optional attachment of `tts-reader-bar` so visitors can listen to the text content directly.
  * Enforces responsive typography, readable line measure, responsive table wrappers (preventing page-wide horizontal scroll on mobile), and `LTR`/`RTL` alignment.

### 3.7 Event Calendar (`event-calendar`)

`event-calendar` presents scheduled events (`item_type = 'event'`) with flexible viewing modes and filtering.

* **Core Capabilities:**
  * Multiple views: **Month grid**, **List/Agenda view**, and **Upcoming events** feed, switching cleanly between mobile and desktop viewports.
  * Filtering by month/date range, category/tag, or keyword/language, plus flash highlight indicators (`is_flash`).
  * Clicking an event opens its detail view or detail card/drawer along with date/time (`event_start_at`–`event_end_at`) and location/map details (`location-map-box`).

### 3.8 Detail Page Layout (`detail-view-layout`)

`detail-view-layout` structures full detail pages for news posts, events, featured cards, or content records.

* **Core Capabilities:**
  * Displays localized title, flash badge/label (when applicable), publication/event dates, author/category metadata, cover/media visual, and full body content.
  * Integrates `tts-reader-bar` (for spoken text playback), `location-map-box` (when an event or item has an associated address/map), related items/cards, share/copy-link actions, and back-to-listing navigation.

### 3.9 Photo Gallery Viewer (`photo-gallery-viewer`)

`photo-gallery-viewer` displays multi-image collections in responsive grids and an interactive lightbox/modal viewer.

* **Core Capabilities:**
  * Responsive multi-column grid with lazy-loaded thumbnails, captions, and optional filter/grouping.
  * Interactive modal/lightbox viewer (`<dialog>`) supporting previous/next navigation, keyboard arrows/`Escape`, touch swipe, zoom toggle where supported, localized captions, and focus restoration.

### 3.10 Document Viewer (`document-viewer`) — Vertical Flow & Horizontal Page-Turn Modes

`document-viewer` renders multi-page or structured documents (such as bulletins, booklets, reports, guides, or page-based document sets) with two distinct reading modes.

* **Two Mandatory Viewing Modes (`mode="vertical" | "paged"`):**
  1. **Vertical Flow Mode (`mode="vertical"`):** Continuous vertical scrolling layout (`scroll` / stack flow) ideal for reading sections or documents top-to-bottom with optional page/section markers and quick jump/progress indicator.
  2. **Horizontal / Page-by-Page Turn Mode (`mode="paged"`):** Left-to-right or right-to-left page-by-page navigation (`previous page` / `next page`, page indicator `Page X of Y`, keyboard arrow support, and swipe/button transitions aligned with `dir="ltr"` or `dir="rtl"`).

* **Additional Capabilities:**
  * Mode switcher between vertical scroll and horizontal page turn, zoom/fit controls, full-screen/expanded reading option, and respectful handling of access/download permissions (`is_private` / authorized endpoint).

### 3.11 CMS Page Settings (`cms-page-settings`)

`cms-page-settings` provides the administrative control panel for configuring each page (`pages` & `page_blocks`) and its integration with menus, forms, SEO, and localization.

* **Core Capabilities:**
  * **SEO & Metadata:** Per-language `title`, `slug`, `meta_title`, `meta_description`, and `og_image_media_id` (via `media-picker-modal`).
  * **Slug & Redirect Safety:** Validates slug uniqueness per language and records `301` redirect entries (`url_redirects`) when an existing published slug changes so inbound links do not break.
  * **Language & Dialect Management:** Edit and inspect translations across `TR`, `EN`, `KU` dialects (`kmr`, `zza`, `ckb`), and active CMS-managed languages, with clear visibility into fallback behavior.
  * **Publication Status & Scheduling:** Configure `draft`, `published`, `scheduled`, or `archived` status, `published_at` / `expires_at` windows, and soft-delete (`is_active` / `deleted_at`) vs. restore.
  * **Block Composition & Menu/Contact Links:** Reorder, enable/disable, or configure page blocks (`page_blocks`) with device (`all`, `mobile`, `desktop`) and language visibility, and manage links/placements in menus (`menu_items`) or contact/footer sections.

## 4. Component & Module Inventory (Parça 5)

| Component / Module | Type | Responsibilities |
| :--- | :--- | :--- |
| `hero-slider` | Hero / Banner Component | 3 animated variants (`cinematic-kenburns`, `split-editorial`, `card-stack-fade`), swipe/arrows/dots, pause on hover/focus/reduced-motion, RTL support |
| `content-card` | Card Component | 5 variants (`news`, `event`, `feature`, `compact-list`, `flash-highlight`), thumbnail + fallback, flash badge/label, action/detail events |
| `site-navbar` | Navigation Component | 4 variants (`standard-bar`, `centered-brand`, `topbar-utility`, `minimal-floating`), submenus, language/dialect switcher, search & PWA triggers, mobile menu |
| `site-footer` | Footer Component | Multi-column responsive footer, contact details, location/map links, active contact form links, KVKK/legal links & cookie settings trigger |
| `sidecar-drawer` | Drawer / Menu Component | Hierarchical site & CMS sidecar navigation, RBAC permission filtering, active/inactive & dynamic menu sync, `safe-area` & `LTR`/`RTL` support |
| `rich-content-block` | Content Block Component | Sanitized rich text & structured blocks, responsive tables, optional `tts-reader-bar` integration, `LTR`/`RTL` layout |
| `event-calendar` | Calendar Component | Month, list, and upcoming event views, filtering, flash indicators, event detail navigation/drawer & map link |
| `detail-view-layout` | Detail Page Component | Full view for posts, events, cards, and items with media, flash/date metadata, `tts-reader-bar`, `location-map-box`, and related items |
| `photo-gallery-viewer` | Gallery / Lightbox Component | Responsive image grid + `<dialog>` lightbox viewer with prev/next, keyboard/swipe controls, captions, and focus restoration |
| `document-viewer` | Document Component | Dual-mode reader (`vertical` scroll flow and `paged` horizontal page-turn), page indicator, zoom/view controls, `LTR`/`RTL` & access support |
| `cms-page-settings` | CMS Settings Module | Page SEO/meta, slug & `url_redirects` handling, per-language/dialect editing, scheduling, block ordering, and menu/contact placement controls |

## 5. Edge Cases & Verification Checklist

* **RTL Layout & Directional Controls (`ar`, `ku-ckb`):** Switch active language to `ar` or `ku-ckb` (`dir="rtl"`) and verify `hero-slider`, `site-navbar`, `site-footer`, `sidecar-drawer`, and `document-viewer` (`paged` mode) align and navigate properly without horizontal overflow.
* **Mobile `360px` Viewport & Touch Targets:** Test all components at `360px` width in portrait mode; confirm tables/grids/sliders do not force horizontal scrolling on `document.documentElement` and buttons/links meet touch ergonomic standards.
* **Slug Change Redirect:** Update a published page's `slug` in `cms-page-settings` and verify a `url_redirects` record is created so requests to the old slug redirect cleanly to the new URL.
* **Document Viewer Mode Switch:** Switch `document-viewer` between `vertical` scroll mode and `paged` horizontal page-turn mode across multiple pages and verify page index, keyboard/button navigation, and focus remain intact.
* **CMS Sidecar RBAC Filtering:** Log in as `Editor` vs. `Admin`/`SuperAdmin` and verify restricted sidecar menu items are withheld from both the rendered `sidecar-drawer` and direct API calls.