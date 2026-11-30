# SKILL: Core PWA, WebView, Accessibility & Device Permissions

## 1. Purpose and Architectural Scope

This skill defines the foundational frontend architecture for dependency-free web applications, content management systems (CMS), and mobile-first Progressive Web Apps (PWA) built with **HTML5**, **Modern CSS**, **Vanilla JavaScript (ES2026+)**, and **Light DOM Web Components**, paired with a **PHP 8.5 + MySQL 8.4** backend and deployable on **shared hosting** environments.

### Non-Negotiable Constraints
* **Zero External UI/CSS/JS Frameworks:** Do not introduce Tailwind CSS, Bootstrap, jQuery, React, Vue, or runtime bundler/transpiler dependencies into the application template.
* **Light DOM First:** Use standard `HTMLElement` subclasses in the Light DOM rather than `attachShadow()` so global CSS cascade layers, CMS styling tokens, accessibility attributes, and form controls remain directly accessible and predictable.
* **Mobile-First & Touch Ergonomic:** Design starting from narrow viewports (`360px`–`430px`) and scale up (`min-width` media queries and container queries), ensuring minimum `44x44px` touch targets and safe-area inset handling (`env(safe-area-inset-*)`).
* **Shared Hosting Compatibility:** All client-side offline storage, service workers, and WebView bridges must operate cleanly over standard HTTPS static/PHP endpoints without requiring persistent background daemons, root access, or Node.js runtimes.

---

## 2. Core Component Architecture (`BaseComponent`)

Every custom element in the frontend extends a shared `BaseComponent` class (`customElements.define(...)`).

### Lifecycle and Resource Cleanup
* **Idempotent Initialization:** A component may be moved across the DOM or re-connected after detachment (`disconnectedCallback` followed by `connectedCallback`). Initialization logic must guard against duplicate setup (`this._initialized` / state guard) so event listeners are never attached twice.
* **Ref Caching (`data-ref`):** Upon initial mount in `connectedCallback()`, query and cache target child elements scoped strictly to the component root (`this.querySelectorAll('[data-ref]')`) into `this.refs` (e.g., `this.refs.title`, `this.refs.status`, `this.refs.submitBtn`). Never rely on global `document.getElementById` inside reusable components.
* **Targeted DOM Updates:** When state changes, update only the specific cached DOM nodes (`textContent`, attributes, classes, or targeted sub-containers) instead of blindly replacing the entire component HTML and losing input focus, cursor position, or active transitions.
* **Single-Shot Teardown (`AbortController`):** Instantiate `this.controller = new AbortController()` and pass `this.signal` (`this.controller.signal`) to `addEventListener` calls and async operations. In `disconnectedCallback()`, call `this.controller.abort()` to remove all bound listeners in one step, and clear any `setInterval`, `setTimeout`, `ResizeObserver`, or `IntersectionObserver` instances.

### State and Communication Model
* **Local Component State:** Manage internal component state via class fields/getters/setters or `this.setState(partialState)`, triggering only the targeted ref/view updates required by the changed keys.
* **Upward / Sibling Events (`CustomEvent`):** Emit semantic events using `this.dispatchEvent(new CustomEvent('event-name', { bubbles: true, composed: false, detail }))` so parent containers or sibling controllers can react cleanly.
* **Cross-Component Shared State (`Store` / `EventTarget`):** For app-wide state shared by unrelated components (active language/dialect, `dir` direction, theme, online/offline status, authenticated user/role summary), use a lightweight `EventTarget`-based store rather than bubbling deep events through unrelated DOM trees.

---

## 3. Native Form Participation (`ElementInternals`)

Custom form controls (custom inputs, selectors, pickers, toggles, ratings, consents) must participate natively in HTML `<form>` elements using `this.attachInternals()`:
* **Value Synchronization:** Call `this._internals.setFormValue(value)` whenever the control value changes so standard form serialization and submission include the custom control's value.
* **Validation State:** Call `this._internals.setValidity(flags, message, anchorElement)` to integrate with native constraint validation (`checkValidity()`, `reportValidity()`, `:valid`, `:invalid`).
* **Form Reset Handling:** Implement `formResetCallback()` on the custom element to restore default values and clear validation errors when the parent `<form>` is reset.
* **Disabled / Read-Only States:** Support `disabled` and `readonly` attributes/properties consistently, updating internal interactive states and preventing submission/mutation when disabled.

---

## 4. Layered CSS, Native Overlays, and View Transitions

### CSS Cascade Layers (`@layer`)
Organize stylesheets using explicit cascade layers to prevent specificity conflicts across CMS blocks, cards, menus, and forms:
```css
@layer reset, tokens, base, layout, components, utilities, overrides;
```
* **Design Tokens:** Define colors, typography scale, spacing, radii, shadows, z-index/layer tokens, and motion durations as CSS custom properties (`--*`) so themes and variants can switch cleanly without external CSS frameworks.
* **Rendering Performance:** Apply `content-visibility: auto` (with appropriate `contain-intrinsic-size`) on long lists, feeds, or heavy below-the-fold sections to defer offscreen paint cost.

### Native `<dialog>`, `popover`, and `startViewTransition()`
* **Modals & Confirmations (`<dialog>`):** Use native `<dialog>` (`showModal()`) for dialogs, detail drawers, media pickers, and risky-action confirmation prompts. Restore focus to the triggering element on close, support `Escape` handling, and guard backdrop clicks carefully so accidental clicks do not discard unsaved work in forms/dialogs.
* **Menus, Dropdowns & Toasts (`popover`):** Use the native `popover` attribute for dropdown menus, action popovers, tooltips, and toast notifications, ensuring viewport edge overflow protection and accessible labeling.
* **Selective View Transitions (`document.startViewTransition()`):** Wrap only meaningful visual transitions—such as tab switches, list reorderings, or view changes—in `document.startViewTransition(...)` when supported. Avoid wrapping high-frequency typing, live search keystrokes, or minor status counters.

---

## 5. Accessibility (`a11y`) and Motion Rules

* **Keyboard Navigation & Focus Management:** Every interactive control must be reachable and operable via keyboard (`Tab`, `Shift+Tab`, `Enter`, `Space`, `Escape`, arrow keys where appropriate). Return focus to the invoking trigger when closing dialogs or drawers.
* **Live Regions (`aria-live`):** Provide a shared polite/assertive live announcement region (`app-shell`) for async status updates, offline/online transitions, form validation summaries, and TTS/reader states.
* **Reduced Motion (`prefers-reduced-motion`):** Respect `@media (prefers-reduced-motion: reduce)` by disabling or minimizing sliding, zooming, and transition durations across CSS and JS animations.

---

## 6. PWA & Offline / Low-Connectivity Architecture

* **Versioned Service Worker (`sw.js`):**
  * Use explicit cache version names tied to release/build version so new deployments replace stale caches cleanly.
  * Apply `cache-first` for immutable/versioned static assets, `network-first` with cache fallback for dynamic HTML/API responses, and provide a clean offline fallback view when disconnected and uncached.
  * Notify the UI when a new Service Worker version is waiting/installed so the user or admin can trigger a controlled reload.
* **Dynamic Web App Manifest (`manifest.webmanifest`):** Generate or serve manifest metadata aligned with the active language/dialect (`lang`, `dir`), app name, icons, `start_url`, `display: "standalone"`, `theme_color`, and `background_color`.
* **Offline Queue & Draft Protection (`IndexedDB`):**
  * Track connectivity via `navigator.onLine` and `online`/`offline` events, surfaced in `app-shell`.
  * Persist unsent form submissions, drafts, or queued mutations in `IndexedDB` when offline or when a network request fails transiently.
  * Replay queued items sequentially when connectivity returns; handle server rejections or conflicts transparently without silently dropping user data.
  * **Security Rule:** Never store passwords, session tokens, secret keys, or sensitive personal data in `IndexedDB` or `localStorage`; clear offline drafts/queues on logout or when explicitly discarded.

---

## 7. WebView Bridge, Install Prompt & Device Permissions

### `PlatformBridge` (Browser + Mobile WebView Adapter)
* Detect whether the app is running in a standard mobile/desktop browser or inside a native mobile WebView wrapper.
* Expose a unified interface for capabilities (share, clipboard, fullscreen, Picture-in-Picture, wake lock, external URL opening, native bridge messages) that delegates to standard Web APIs in browsers and to the WebView bridge when available, falling back gracefully when unsupported.

### Install Prompt (`pwa-install-prompt`)
* Listen for `beforeinstallprompt` on Chromium/Android browsers, store/manage the deferred prompt, and render an accessible "Install App" action.
* On iOS/Safari or WebView environments where `beforeinstallprompt` is absent, provide clear platform-appropriate installation guidance when not already running in standalone mode, and hide or mark as "Installed" when already installed.

### Device Permissions (`permission-guard`)
* Request permissions (camera, microphone, geolocation, notifications, file access, etc.) only in direct response to a user action and only when the feature actually needs them.
* Explain *why* the permission is needed before prompting, check current permission state where available, and provide clear guidance plus a non-blocking fallback (e.g., manual address entry instead of geolocation, file upload instead of live camera) when permission is denied or blocked.

---

## 8. Component & Module Inventory (Parça 1)

| Component / Module | Type | Responsibilities |
| :--- | :--- | :--- |
| `BaseComponent` | Core JS Class | Light DOM lifecycle, `data-ref` caching, `setState`, `CustomEvent` emission, `AbortController` teardown, double-mount guard |
| `app-shell` | Layout Shell | Mobile-first page shell, `safe-area-inset` layout, offline banner, shared `aria-live` announcer, loading/error states |
| `pwa-install-prompt` | PWA Component | Installability detection, install trigger/guidance, standalone/installed state handling |
| `offline-sync-manager` | Offline Module | Connectivity state, `IndexedDB` queue/draft persistence, sequential replay, conflict/error reporting |
| `sw-cache-controller` | PWA / SW Module | Versioned caches, `cache-first` / `network-first` + fallback strategies, update notification & activation |
| `platform-bridge` | Adapter Module | Unified browser Web APIs and mobile WebView bridge interface with capability detection and fallbacks |
| `permission-guard` | Permission Module | Pre-prompt explanation, permission state check, denial handling, alternative flow fallback |
| `modal-dialog` | UI Component | `<dialog>` wrapper, focus trap/restoration, `Escape`/backdrop guard, confirmation & risky-action modes |
| `popover-menu` | UI Component | Native `popover` menus/dropdowns/toasts with edge-overflow protection and keyboard support |
| `form-field-intern` | Form Component | `ElementInternals` base for custom form fields (`setFormValue`, `setValidity`, `formResetCallback`, disabled/readonly) |

---

## 9. Edge Cases & Verification Checklist

* **Re-attaching Components:** Move an already mounted component to another DOM container and verify no duplicate listeners fire and `this.refs` remains valid.
* **Unsupported APIs:** Test in environments lacking `startViewTransition`, `popover`, Picture-in-Picture, or `beforeinstallprompt` and verify zero uncaught exceptions.
* **Offline -> Online Replay:** Queue a submission while offline, go back online, verify sequential replay, and verify duplicate submissions are prevented.
* **Reduced Motion & RTL:** Toggle `prefers-reduced-motion: reduce` and `dir="rtl"` and confirm animations tone down and layout/overlays remain usable.