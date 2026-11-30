# SKILL: Hybrid Video/PiP, Audio, TTS, Location Map & Dynamic Forms

## 1. Purpose and Architectural Scope

This skill defines the media playback, Text-to-Speech (`TTS`), location/map embedding, and CMS-managed dynamic application/contact form architecture for dependency-free **HTML5 + Modern CSS + Vanilla JS ES2026+ (Light DOM Web Components)** applications backed by **PHP 8.5 + MySQL 8.4** on **shared hosting**.

### Non-Negotiable Constraints

* **Zero External UI/CSS/JS Libraries:** Build all players, TTS controls, location/map boxes, dynamic form renderers, CMS form builders, and input security guards without external CSS/JS frameworks or third-party runtime packages.

* **Browser + Mobile WebView Compatibility:** Use standard Web APIs where available, adapt cleanly to mobile WebView wrappers via `PlatformBridge`, and provide graceful fallbacks when a browser or WebView does not expose a specific capability.

* **Strict Input, Media & Placement Security:** Enforce allowlisted URLs for YouTube/maps, reject submissions to inactive or unplaced/removed forms, validate/sanitize all end-user inputs on both client and PHP 8.5 server, and apply KVKK consent and risky-action guards consistently.

## 2. Hybrid Video Player (`hybrid-video-player`)

`hybrid-video-player` is a single Light DOM custom element capable of playing both local/hosted video files (`mp4`, `webm`) and YouTube links without duplicating layouts or losing mobile-first ergonomics.

### Core Capabilities

* **Local Video & YouTube Link Support:** Accept a local video URL/asset or a YouTube video/watch/share/embed URL, normalizing YouTube links safely into an approved embed or player flow while keeping original link metadata available.

* **Switch to YouTube or Source Link:** Provide a clear action control inside the player UI allowing users to switch to or open the corresponding YouTube link (or direct video source URL) in a new tab or via `PlatformBridge` / external handler when desired.

* **Picture-in-Picture (`PiP`) & Fullscreen:**
  * Support entering/exiting Picture-in-Picture mode for local video playback where `document.pictureInPictureEnabled` / `requestPictureInPicture()` is supported, and provide a floating mini-player fallback mode when native PiP is unavailable (such as certain embedded or WebView contexts).
  * Support standard Fullscreen (`requestFullscreen()` / WebView bridge fallback) with keyboard shortcuts (`f`, `Space`, `ArrowLeft`, `ArrowRight`, `m`) and accessible state labels.

* **Responsive & Touch Controls:** Ensure controls remain accessible on `360px+` screens with `>= 44x44px` touch targets, `dir="ltr"/"rtl"` awareness, poster/thumbnail preview (`thumbnail_path`), duration/progress scrubbing, volume/mute control, and `prefers-reduced-motion` compliance.

## 3. Audio Stream Player (`audio-stream-player`)

`audio-stream-player` handles online streams, local/hosted audio files, external audio links, and CMS-managed audio assets.

### Core Capabilities

* **Online, Offline & Link Audio Playback:** Play audio from local/CMS assets, external audio URLs, or cached/offline-available media entries.

* **Playback Controls:** Provide play/pause toggle, seek bar/elapsed-remaining time, playback speed selector (e.g., `0.75x`, `1x`, `1.25x`, `1.5x`, `2x`), mute/volume control, and optional playlist/queue navigation (`previous` / `next` track).

* **Media Session & Accessibility:** Integrate `navigator.mediaSession` metadata and action handlers (`play`, `pause`, `seekbackward`, `seekforward`, `previoustrack`, `nexttrack`) where supported, paired with keyboard and `aria-live` status updates.

## 4. Text-to-Speech (`tts-reader-bar`)

`tts-reader-bar` enables spoken reading of news posts, events, articles, and general content blocks directly inside pages and detail views.

### Core Capabilities

* **Content & Selection Reading:** Read full article/event/page body text, dedicated `tts_text` fields, or user-selected text passages cleanly without reading hidden/decorative UI chrome.

* **Language & Dialect Voice Matching:** Align speech synthesis with the active language/dialect (`tr`, `en`, `ku-kmr`, `ku-zza`, `ku-ckb`, `de`, `fr`, `ru`, `es`, `ar`, etc.) and `dir="ltr"/"rtl"` context. Select matching voices where available in `speechSynthesis` (or an explicit voice/fallback adapter) and inform the user clearly if no voice is installed on their device for a specific dialect/language.

* **Playback Controls & Progress Feedback:** Provide Play/Resume, Pause, Stop, and speech rate controls, optional active paragraph/segment highlighting, and `aria-live="polite"` announcements for start, pause, stop, and unsupported/error states.

## 5. Location & Map Component (`location-map-box`)

`location-map-box` renders structured address information alongside embedded map views and Google Maps location links for contact sections, event details, branch/office listings, and content blocks.

### Core Capabilities

* **Address & Directions Display:** Render localized title, full address text, coordinates (optional), and directions note in the active language/dialect (`ltr` or `rtl`), with one-click copy-address feedback.

* **Embedded `iframe` Map & Google Maps Location Link:**
  * Support embedding a validated map `iframe` (`map_iframe_url`) and/or a **Google Maps location link** (`google_maps_url`).
  * Allow users to view the embedded map in-page or open the location directly in Google Maps (`target="_blank" rel="noopener noreferrer"` or `PlatformBridge` external open).

* **Iframe Security Rules:** Only allow `https://` map URLs matching approved Google Maps / trusted embed host rules; apply `referrerPolicy="no-referrer-when-downgrade"` or `"strict-origin-when-cross-origin"`, explicit `loading="lazy"`, and strict framing/sandbox rules so arbitrary external scripts or untrusted origins cannot be embedded.

## 6. Dynamic Application & Contact Form Engine (`dynamic-form-renderer`, `cms-form-builder`, `input-security-guard`)

End users may submit inquiries, registrations, or applications through CMS-configured dynamic forms. Administrators must have full control over form availability, placement, input security, and risky data operations.

### CMS Form Management & Placement Controls (`cms-form-builder`)

* **Dynamic Field Definitions (`fields_json`):** Configure fields (text, email, phone, textarea, select, radio, checkbox, date/time, file attachment where permitted, and mandatory KVKK/consent checkbox), labels/help texts/messages per language (`dynamic_form_translations`), required flags, length/pattern rules, and submission status workflows (`new`, `reviewing`, `approved`, `rejected`, `archived`).

* **Active / Inactive Control (`is_active`):** Enable or disable any form immediately from the CMS.

* **Menu & Contact Placement Controls (`show_in_menu`, `show_in_contact`):** Add or remove a form in navigation menus (`menu_items` / `site-navbar` / `sidecar-drawer`) or in contact sections/footers (`contact_bar` / `site-footer`), and toggle whether it is active/visible without losing its form configuration or existing submissions.

### End-User Input Security & Submission Rules (`input-security-guard` & `dynamic-form-renderer`)

* **Active & Placed Guard:** Before rendering or accepting a submission on PHP 8.5, verify that the form exists, is not soft-deleted, is active (`is_active = 1`), and—when invoked from a placement/endpoint—is permitted/active. Reject submissions targeting disabled, inactive, or removed forms cleanly.

* **Client + Server Validation:** Validate field types, required constraints, string lengths, formats, and KVKK consent both in the browser (`ElementInternals` and standard form controls) and authoritatively on the PHP 8.5 server.

* **Anti-Abuse & Sanitization:** Include CSRF token validation, rate limiting per IP/session/fingerprint, honeypot/timing checks against automated bots, and strict input sanitization/stripping of dangerous HTML/control characters before storing `payload_json`.

* **Offline Queue Support:** If the user is offline or hits a transient network error during submission, allow queuing via `offline-sync-manager` (`IndexedDB`) with clear status messaging while never storing sensitive secrets or unauthorized files locally.

### Risky Data Operations on Forms & Submissions

* Changing submission review statuses to `approved` or `rejected` when legally/operationally consequential, exporting PII/submissions, or soft-deleting/hard-deleting forms or submissions must enforce RBAC permissions, require explicit confirmation (and reason for high-risk actions), and write an entry to `audit_logs`.

## 7. Component & Module Inventory (Parça 4)

| Component / Module | Type | Responsibilities |
| ----- | ----- | ----- |
| `hybrid-video-player` | Media Component | Local video + YouTube playback, switch to YouTube/source link, PiP / floating mini-player fallback, fullscreen, touch & keyboard controls |
| `audio-stream-player` | Media Component | Online/offline/external audio playback, speed & seek controls, optional queue/playlist, `MediaSession` integration |
| `tts-reader-bar` | Accessibility / Audio | Text-to-speech reading for articles/events/blocks, active language/dialect voice matching, play/pause/stop/rate, `aria-live` status |
| `location-map-box` | Location / Map UI | Address display, copy address, validated `iframe` map embed, Google Maps location link & external open |
| `dynamic-form-renderer` | Form Component | Renders CMS form schema, `ElementInternals` validation, KVKK consent, offline queue integration, submission feedback |
| `cms-form-builder` | CMS Module | Create/edit forms, toggle active/inactive, add/remove in menu or contact areas, manage fields & review submissions |
| `input-security-guard` | Security Module | Client/server field validation, active/placement checks, CSRF/rate-limit/honeypot protection, input sanitization & PII safeguards |

## 8. Edge Cases & Verification Checklist

* **YouTube Link & PiP Fallback:** Supply both a YouTube URL and a local MP4 file to `hybrid-video-player`; verify switching to YouTube/source works, PiP works where supported or falls back cleanly without errors, and fullscreen toggles properly.

* **TTS Missing Voice / RTL:** Trigger `tts-reader-bar` on `ku-ckb` (Sorani) or `ar` (`dir="rtl"`) when no local voice is present; verify graceful user notice and zero unhandled exceptions.

* **Inactive or Unplaced Form Rejection:** Disable a form (`is_active = 0`) or remove it from menu/contact (`show_in_menu = 0`, `show_in_contact = 0`), then attempt a submission; verify server-side rejection and no orphan/unauthorized submission saved.

* **Malicious Input & Oversized Payload:** Submit script tags, control characters, or oversized fields in `dynamic-form-renderer`; verify sanitization, validation errors, and rate-limit/honeypot protection work as expected.