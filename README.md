# ClientStack

**ClientStack** is a centralized asset management plugin for PHP frameworks. It provides structured access to frequently used frontend libraries such as AssetLoader, jQuery, Chart.js, jQuery UI, and JqueryDataTables. Designed for plugin-based architectures, ClientStack enables both static (built-in) and dynamic (JSON-based) asset registration, ensuring clean separation of concerns and flexible integration.

---

## 🚀 Features

* ✅ Built-in registration of core frontend libraries
* 📦 Automatic discovery of `assets.json` in other plugins
* 🧩 Clean separation of logical assets and physical asset files (JS/CSS)
* 🔁 Dependency Injection (DI) support and full service override
* 🌐 Centralized URL resolution using an internal `AssetResolver`
* 🔍 Query support: get by name, list all, list default assets, etc.

---

## 📂 Structure

An asset is represented as a **Logical Asset**, which may contain multiple **Asset Files** (e.g., `.js` and `.css`):

```php
$jqueryUI = new LogicalAsset(
    'jqueryui',
    [
        new AssetFile('libs/jquery-ui/jquery-ui.min.js', 'js'),
        new AssetFile('libs/jquery-ui/jquery-ui.min.css', 'css')
    ]
);
```

---

## 🧰 Usage

### Registering Assets

#### 1. Built-in (hardcoded)

`ClientStack` comes with pre-registered core libraries. You can extend these directly in the plugin code.

#### 2. Plugin-level `assets.json`

Each plugin can define an `assets.json` file in its root directory:

```
/Example/
├── src
|   ├── ExamplePlugin.php
├── local
|   ├── assets.json
```

### Example `assets.json`

```json
{
  "mywidget": {
    "files": [
      { "path": "js/mywidget.js", "type": "js" },
      { "path": "css/mywidget.css", "type": "css" }
    ],
    "default": false
  }
}
```

---

## 🛠️ Integration

### Get Asset by Name

```php
$asset = $assetService->getAsset('jqueryui');

foreach ($asset->files as $file) {
    $url = $resolver->resolveUrl($file->path);
    if ($file->type === 'js') {
        echo "<script src='$url'></script>";
    } elseif ($file->type === 'css') {
        echo "<link rel='stylesheet' href='$url'>";
    }
}
```

### Get All Asset Names

```php
$keys = $assetService->getAssetKeys();  // ['jquery', 'chartjs', 'mywidget', ...]
```

---

## 🧩 Customization

* **Override the AssetService**: Replace the service in your DI container.
* **Use custom JSON loaders** or asset filtering logic.
* **Support remote/CDN assets** by customizing the AssetResolver.

---

## 📄 Interface Overview

### `IAssetService`

```php
getAsset(string $name): ?LogicalAsset
getAssetKeys(): array
getDefaultAssets(): array
getAllAssets(): array
registerAsset(LogicalAsset $asset): void
hasAsset(string $name): bool
```

---

## 📃 License

GPL v3.0 License

## Classic Chatbot client

ClientStack owns the preserved classic BASE3 Chatbot browser client.

The development source is maintained as a standalone Git repository under:

```text
dev/ClassicChatbot/
```

The deployed browser files live under:

```text
assets/classicchatbot/
```

Deploy the current repository source with:

```bash
./deploy-classic-chatbot.sh
```

`Base3\ClientStack\Display\ClassicChatbotDisplay` implements `Base3\UiFoundation\Api\IChatbotDisplay`. `ClientStackPlugin` registers it as the replaceable default using `IContainer::NOOVERWRITE`.

## Modular Chatbot client

The new native ES module client is developed as a separate Git repository under:

```text
dev/ModularChatbot/
```

It is deployed unchanged to:

```text
assets/modularchatbot/
```

Deploy it with:

```bash
./deploy-modular-chatbot.sh
```

`Base3\ClientStack\Display\ModularChatbotDisplay` is discoverable as `modularchatbotdisplay`. The active `IChatbotDisplay` binding remains the preserved classic client until a project explicitly selects the modular display.

The modular display supports Chatbot's server-backed Conversation API. `ConversationPlugin` registers the chat-list and new-chat controls before loading the last active chat, hydrates stored messages through the normal renderer, and provides accessible controls for creating, activating, renaming and deleting chats. Conversation ids and history are not generated or persisted in the browser. ClassicChatbot remains the non-multi-chat fallback.

### DOM class customization

`ModularChatbotDisplay` accepts semantic DOM class assignments through `dom_classes`. A target may contain one whitespace-separated class string or an array of class strings.

```php
$display->setData([
	'dom_classes' => [
		'root' => ['customer-chatbot', 'theme-dark'],
		'main' => 'customer-chat',
		'composer' => ['customer-prompt']
	]
]);
```

Supported targets are:

| Target | DOM area |
| --- | --- |
| `root` | complete chatbot root |
| `conversation_panel` | conversation navigation panel |
| `opening` | opening or initial message |
| `main` | main chat area |
| `messages` | message log |
| `suggestions` | suggestion area |
| `canvas` | canvas side area |
| `composer` | complete prompt composer |
| `input` | prompt textarea |
| `actions` | composer action row |
| `ai_notice` | AI notice below or above the composer |

The target names are part of the ModularChatbot DOM contract. Configuration does not accept arbitrary CSS selectors. Existing ClientStack classes remain unchanged, so project-specific styling can be layered on top without replacing the built-in selectors.

### Realtime speech transcription

ModularChatbot supports live Mistral transcription through
`MistralRealtimeSpeechToTextProvider`. The provider requests a short-lived
session from Chatbot, captures mono microphone audio with `AudioWorklet`, sends
16 kHz PCM frames over the provider WebSocket, and writes incremental transcript
text into the instance-local composer.

Browser speech recognition remains the default when no configured speech service
is selected. The Voice plugin keeps the same manual microphone and automatic
dialog-mode lifecycle for both input providers.

Speech endpoint URLs contain only the chatbot `config_group` and `config_name`.
The backend resolves the selected STT or TTS service from that instance record;
the modular client neither receives nor chooses provider service ids.

## Mermaid diagrams

ClientStack owns the local Mermaid browser bundle and the corresponding BASE3 display.

The runtime asset is stored at:

```text
assets/mermaid/mermaid.min.js
```

`Base3\ClientStack\Display\MermaidDisplay` is discoverable as `mermaiddisplay` and loads the bundle through the shared AssetLoader. Consumers must resolve Mermaid through ClientStack and do not require a separate Mermaid BASE3 plugin.

## Display composition

`Base3\ClientStack\Display\TabControlDisplay` treats a tab entry id (`name`) separately from its optional renderer (`display`). Existing entries without `display` continue to use their `name` as the renderer name, while multiple entries may now point to the same `IDisplay` implementation with different data.

`Base3\ClientStack\Display\CompositeDisplay` composes multiple discoverable `IDisplay` instances into a responsive CSS grid. Each item has its own `id`, `display`, optional `data`, optional `title`, and optional `span`; the layout collapses to one column on small screens.

## Documentation

- [Frequently Asked Questions](docs/faq.md)
- [Privacy and data processing](PRIVACY.md)

## TabControlDisplay initial loading

`TabControlDisplay` normally renders the initial active display on the server and loads subsequent tabs through the configured display URLs.

When the calling application provides `initial_load_via_ajax => true` in the control's `setData()` array, the first display is also loaded through the existing AJAX tab navigation. The initial HTML contains an empty panel; the browser fetches the selected display through the same `loadTarget()` function used after clicking a tab. This is appropriate for host adapters whose AJAX endpoint must prepare display data before rendering. The option does not modify display configuration or file handling and defaults to `false` for existing consumers.

The calling application must make the configured display URL accessible in the authenticated browser context and provide a working JavaScript runtime. Loading and error messages are managed by the existing tab control.

## Global Chatbot Launcher

The platform-neutral global launcher is implemented once as an ES module under
`dev/GlobalChatbotLauncher/src/`. It publishes unchanged to
`assets/globalchatbotlauncher/` using `deploy-global-chatbot-launcher.sh`.
The launcher uses the common ModularDropdown library for its mode and preferences
menu. All five modes are selectable. Six behavior preferences default to enabled
and can be changed in the expandable personal preferences section of the menu,
with immediate browser-local persistence. The section starts collapsed on every
opening of the dropdown.
The former Starter settings tab and its `ISettingsStore` reader/writer are removed.
Old `global-chatbot-launcher/default` records are neither read nor modified.

Host adapters supply the render URL, translated labels, instance identity and
appearance through the existing bootstrap. No host-specific preference store,
permission or endpoint is introduced. The existing feature and endpoint checks
remain mandatory.

The last selected mode and resized dimensions use local storage. Whether an open
floating window or sidebar reopens after navigation uses session storage. The
preferences themselves use local storage, scoped to the origin and chatbot group/name,
not an account. Browser fullscreen requires a user gesture and is not automatically
restored during navigation.

### ModularDropdown

Source: `dev/ModularDropdown/src/`; public deployment: `assets/modulardropdown/`.
Run `sh deploy-modular-dropdown.sh` after editing. ModularGrid and the global
launcher import the same deployed ES module and stylesheet through relative URLs.
Resolve their existing public entry points via `IAssetResolver`; a host must
publish ClientStack's asset directories as siblings preserving relative paths.
No additional loader or PHP display configuration is required. See the development
README for the component contract and regression tests.

## ModularChatbot Markdown in AMD hosts

`MarkdownPlugin` uses the local `assets/marked/marked.js` UMD bundle. On
RequireJS/AMD hosts (such as Moodle), the UMD bundle registers a named
`marked` AMD module instead of setting `window.marked`. The plugin now
waits for the local script to load and resolves that AMD export when the
normal global parser is absent. It stores the parser on the plugin context,
so no new global object or host-specific loader is needed.

The canonical source is `dev/ModularChatbot/src/plugins/MarkdownPlugin.js`;
`deploy-modular-chatbot.sh` copies it to
`assets/modularchatbot/plugins/MarkdownPlugin.js`. Both versions must remain
identical. The corresponding ES-module `index.js` import is versioned to
invalidate the previous browser module cache. Test with `node test/MarkdownPluginAmdSmokeTest.mjs`.

## Shared authorization administration UI

`AuthorizationGroupsDisplay` and `AuthorizationFeaturesDisplay` are cross-host interfaces rendered in ClientStack. They require `Base3\UiFoundation\Api\IAuthorizationAudienceAdministrationService`, and perform a fresh `IAuthorizationService::decide(system/admin)` check before accessing backend data or accepting mutations. The host backend performs additional native guards; an AJAX action is not trusted merely because its tab was visible. The shared native-resource `AuthorizationAdministrationDisplay` remains unchanged.

The Groups and Features displays share a responsive audience editor with compact inputs, criterion fields below the assignment selector, and an advanced JSON area shown only when applicable. Generic editor labels are translated in ClientStack; criterion-specific display titles and property titles come from the criterion schema supplied by its owning module. Host-specific identifiers and existing form names are not modified. The user picker below performs only authorized, on-demand native directory queries. It does not change permission decisions, persistence or feature evaluation.


Host-managed editable groups provide a Delete action in the row menu and a confirmation in ModularDialog; code-defined groups do not. Deletion reuses the existing host removal operation, authorization and CSRF protection. Referenced or fallback groups remain protected by the host.

The forms retain the BASE3 any/all/not criterion grammar, show fixed code-owned memberships separately, and submit POST data with per-session CSRF tokens. Native role names and identifiers come from the existing host view; the editor shows role names and submits the original identifiers. When the host provides no role catalog, the existing numeric ID input remains available. Accepted criterion names continue to come from the host service. Without a configured host backend, these screens must not be included in navigation.

## Group and feature audience editor

`AuthorizationGroupsDisplay` and `AuthorizationFeaturesDisplay` share the same
`AuthorizationAudienceEditor` template, row renderer, styling and browser script.
The advanced-expression JSON editor aligns with the assignment type, and the
user-facing assignment types are host-neutral (`Group`, `Role`, `User`).

Group, role and criterion selects start with an explicit, non-selectable placeholder instead of silently preselecting the first value. The criterion configuration appears only after choosing a criterion.
Each discoverable criterion owns its localized `getSchema()["title"]` and its optional `properties[*]["title"]`, using the existing host translation service where available. ClientStack renders those schema fields without recognizing criterion identifiers, translating host/plugin-specific properties, or introducing another label resolver. Technical criterion names and stored expressions remain unchanged. When a schema lacks a title, the technical name is shown rather than inventing a translation.
The shared audience editor now enhances native user assignments through the
**ModularSelect** ES module while preserving the original numeric `[value]`
form field. If ES modules cannot load, the original numeric entry remains
usable. Existing IDs are resolved on demand for readable labels; adding users
uses bounded, server-paginated native searches rather than loading all users.
The display and the native host persist the unchanged numeric user IDs.

## ModularSelect client

ClientStack now includes the reusable **ModularSelect** ES module, a domain-neutral
single-/multi-select with a searchable accessible listbox. It accepts static
option arrays or an asynchronous paginated option source. No user, group,
feature or other business-specific behavior is built into the component.
Single-select is the default and returns a string ID (or `null`); `multiple: true`
returns an array of IDs. Mouse, touch and keyboard all commit selections.
Single-select closes after a pick, while multi-select stays open and allows
adding/removing multiple options. After choosing an item, the search field is
cleared and **Backspace** removes the most recently selected item when the field
is empty. With typed text, Backspace edits the search normally. Both modes keep
the chip's remove button for pointer and keyboard interaction. The
`closeOnSelect` setting is configurable.

The standalone development tree is supplied at:

```text
dev/ModularSelect/
```

Its deployable `src/` files are copied, unchanged, to:

```text
assets/modularselect/
```

Run `./deploy-modular-select.sh` from ClientStack to update the runtime copy.
Use `plugin/ClientStack/assets/modularselect/index.js` and
`plugin/ClientStack/assets/modularselect/styles/modularselect.css` through the
BASE3 asset resolver in consuming displays. The groups/features editor configures
its authorized user search as a `source` callback, without adding
business-specific logic to ModularSelect.

Long selected labels are visually ellipsized without shifting the dropdown
button; multi-select chips use a single, horizontally scrollable row. The
full label remains available in the DOM and via the chip tooltip, and keyboard
or mouse removal remains supported. Layout regression checks are in
`dev/ModularSelect/tests/browser-smoke/layout-smoke.py`.

The development directory is intentionally git-ignored by ClientStack like
other independent module checkouts. The included source is a local initial
scaffold, not a claimed upstream Git clone; add its actual repository URL to
the repository-management process only once that repository exists. See
`dev/ModularSelect/README.md`, `docs/INTEGRATION.md` and `PRIVACY.md` within
the module for APIs, examples, accessibility and privacy responsibilities.
Real keyboard, pointer and touch tests for both modes are in
`dev/ModularSelect/tests/browser-smoke/pointer-smoke.py`; they require optional
Python Playwright and Chromium, but no external network service.

### Group and feature user options

`AuthorizationGroupsDisplay` and `AuthorizationFeaturesDisplay` now use their
shared `AuthorizationAudienceEditor` template to configure ModularSelect.
A single class-map output (`AuthorizationAudienceUserSearchDisplay`,
`out=json`) handles both search and resolving existing numeric user IDs.
The endpoint accepts only form-encoded POST bodies, not query strings:

- `scope=groups|features` and `csrf=<token>`: the existing form CSRF token
  associated with that administration screen; the endpoint verifies the session.
- `action=search`, `query=<literal search text>`, `limit=1..30`,
  `offset=0..100000`: paged `IUsermanager::searchUsers()`; the backend is
  asked for one extra record to determine `hasMore`.
- `action=resolve`, `id=<positive native user ID>`: resolves a previously
  saved assignment through `IUsermanager::getUserById()` without enumerating
  all users; returns `{item: null}` if unavailable.

Every call requires a fresh explicit `IAuthorizationService::decide(system/admin)`
ALLOW and `IAuthorizationAudienceAdministrationService::assertCanAdminister()`.
The endpoint returns only numeric IDs and display labels composed of names,
logins and IDs, never email, roles or host internals. It sets `Cache-Control:
private, no-store`; the search term is carried in the POST body rather than
URL query parameters. No new persistence, criteria, feature permissions or
host-specific logic is introduced. `IUsermanager::getAllUsers()` is not used.

The host must deploy the new `IUsermanager::searchUsers()` implementation and
the assets from the earlier ModularSelect patch before enabling this editor.
The shared editor destroys select instances on row removal, AJAX form
replacement and tab unload. Check keyboard, zoom and screen-reader behavior in
the real host UI as part of acceptance, including error/fallback handling.

### Verification

Run the existing PHPUnit display tests and the new
`test/Display/AuthorizationAudienceUserSearchDisplayTest.php` and
`test/Display/AuthorizationAudienceModularSelectIntegrationTest.php` against
the currently deployed Framework/UiFoundation contracts. For an optional
end-to-end browser smoke test, run:

```bash
node test/Display/AuthorizationAudienceModularSelectBrowserSmoke.mjs
```

The browser smoke test requires Chromium and PHP CLI; it exercises the actual
shared editor template, a local same-origin user-options endpoint and the
deployed ModularSelect ES module without needing a live ILIAS installation.
It is not part of the ILIAS class-map build and should run only when explicitly
invoked. Complete the final manual screen-reader, focus and ILIAS admin AJAX
reload checks on the target host.


### Diagnostic scope administration

`DiagnosticScopeDisplay` is the shared administrative `IDisplay` for `IDiagnosticScope` implementations naming `diagnosticscopedisplay`. It requires the host's `IAuthorizationService` to explicitly grant `system/admin`. Its HTML view lists all classmap-discovered diagnostic areas as compact rows. Opening the generic Diagnostics subtab under BASE3 does **not** execute checks: the administrator starts one area with its Run button. The selected area then expands **in place** as a single accordion panel, while another area remains closed. An explicit direct URL with `diagnostic_scope` still starts that area, preserving earlier deep links. Only the selected area's checks are evaluated through sequential, CSRF-protected POSTs. A restrained one-line status summary and progress indicator are shown inside that area. Each check uses one narrow title/status row, followed by a second, unobtrusive line of measured values. Explanations and remediation open automatically for non-passed results and remain individually expandable for passed checks. Search and the compact status dropdown filter the visible results without persisting them. Clicking the active area's Run Again button repeats just that area's checks.

The UI uses the existing `TabControlDisplay` with a single `diagnosticscopedisplay` navigation entry, which needs no scope parameters. `IDiagnosticRunner` supplies the areas at runtime. Existing direct links with `diagnostic_scope` remain supported. The display does not depend on MissionBay, its check implementations, or a particular host. General UI strings belong in the supported `ClientStack/lang/Diagnostics/*.ini` catalogs; scope and check strings remain in their supplying modules.

### Diagnostic report export

Each failed, error or warning check offers **Copy report** to copy its available check result as JSON (using the same fields as the full report), with shared localized labels and feedback. The full area report remains available.

`DiagnosticScopeDisplay` enables **Copy report** only after the sequential run has completed. The browser constructs the report from the last selected and completed diagnostic area, regardless of search or status filters. Switching areas invalidates the previous report and starts a new run. It includes the scope, completion timestamp, all check IDs and descriptions, statuses, translated messages, remediation text, aggregate counters and safe measurement labels/values. A rerun invalidates the previous report until all checks complete. The export uses `navigator.clipboard.writeText()` in a user click handler and performs no server-side export request or persistent storage. Clipboard permission or secure-context failures are displayed using the owning ClientStack translations.

The report is intended for technical review, including manual use in an AI assistant. Administrators should still review its contents before pasting it into an external service.

### Feature-gated diagnostics display

`DiagnosticScopeDisplay` checks both `system/admin` and `feature/diagnosticreportsfeature` through the active `IAuthorizationService` before showing diagnostic results or servicing per-check AJAX requests. Host navigation must independently filter the corresponding tab; hiding a tab is not sufficient authorization. The display continues to execute checks in order and only keeps the report in the current browser view for JSON copying.

## Settings navigation

`Base3\ClientStack\Display\SettingsDisplay` displays settings for authenticated
users and discovers `Base3\UiFoundation\Api\ISettingsTab` contributions through
`IClassMap`. It filters child entries using each tab's feature decision, then
sorts top-level groups and their children by `getOrder()` and `getName()`. Root
groups have no content; the first permitted child becomes active. A group without
permitted children is omitted.

The existing `TabControlDisplay` remains the only two-level tab renderer. Its
settings entry URLs address `SettingsDisplay` itself; it validates a selected
entry again on each AJAX fragment request and applies the trusted
`getDisplayData()` value. Its navigation URL does not provide an authorization
context to the target. Direct `IDisplay` and API requests must independently
check the same feature and the domain permissions relevant to their operations.
The Jobs administrator now also requires a session-bound CSRF token and POST
for changes; read-only list requests remain GET.

ClientStack owns only its own settings contributions and its renderer texts in
`ClientStack/lang/Settings/` and `ClientStack/lang/TabControl/`. Other plugins
provide their own tabs and translations; no cross-plugin translation catalog is
maintained here. The XRM page uses the `settingsdisplay` output name, not a
static registry of other plugins' tabs.


## BASE3 Features settings audience

The `AuthorizationfeaturesSettingsTab` feature defaults to the code-defined
`development` BASE3 group. The actual Features display and backend continue
to check the host's independent `system/admin` permission. This default
cannot override a saved feature audience in the host configuration; empty
stored expressions remain explicit denials. The definition of development
membership belongs to the shared Base3Template plugin, not to ClientStack.

### Feature editor defaults

The shared audience editor preserves the selected technical group name of a
declared feature audience, including when the current host cannot list that
group. An unavailable default group is presented visibly rather than as an
empty required select. Group discovery and validation remain the host
administration service's responsibility. The editor itself does not grant
rights or persist feature rules.

## Settings discovery additions

`DiagnosticscopeSettingsTab` contributes the diagnostic scope display as the last subtab of BASE3 (order 110). The former Governance first-level group is removed. The diagnostics tab and display identifiers remain unchanged. Diagnostics reuse the framework-owned `DiagnosticReportsFeature`, including its default audience, and require the existing `system/admin` decision. No second diagnostic feature is introduced. The display itself protects HTML and JSON operations.

The existing `AgentFlowAdminDisplay` is also exposed as a BASE3 Settings tab through `AgentflowadminSettingsTab`. Both its HTML and JSON endpoints check that feature before scanning plugin-local flow definitions.

## Shared global launcher bootstrap and FileManager HTTP (2026-11-05)

`Base3\ClientStack\GlobalChatbotLauncher\GlobalChatbotLauncherBootstrap` is the single PHP renderer for the existing `assets/globalchatbotlauncher` ES module and CSS. It produces escaped data attributes and accepts an already-authorized host render URL, chatbot configuration identity, optional host appearance, and translated-label overrides. The launcher has no default icon. Host-specific branding belongs to its integration, not ClientStack. Use the same renderer in standalone BASE3 pages and, in the later ILIAS migration, the ILIAS UIHook. The host remains responsible for enforcing `GlobalChatbotLauncherFeature` at the launcher insertion and chatbot render endpoints.

`Base3\ClientStack\FileManager\FileManagerHttpService` implements the existing `assets/filemanager/adapters/HttpFileManagerAdapter.js` protocol, including resumable chunk uploads through `FileUploadService`. The service never selects a native user, storage owner, or authorization authority from a request. The host must independently authorize the request and pass trusted actor and owner identifiers. Its injected `IManagedFileStorageService` chooses the backend. File upload staging directory is injected by the project. The AJAX adapter now sends the `X-Requested-With: XMLHttpRequest` header for POST requests; a host should reject requests that lack it. The `FileManagerHttpService::buildEndpoints()` helper generates action URLs for the existing browser adapter.

For `chat.base3.de`, the project plugin binds FileBridge's `LocalManagedFileStorageService`, a shared `FileUploadService`, and the dedicated `ChatbotFileManagerOutput`. This initial phase supplies the shared runtime and protected HTTP endpoint. Enabling the resource section in the chatbot's automatic Settings tab and placing the launcher on all page templates are subsequent integration steps, not hidden alternative components.

## Phase 2: Authorized launcher insertion (2026-11-05)

`GlobalChatbotLauncherBootstrap::renderAuthorized()` checks the existing
`IAuthorizationService` for `feature/globalchatbotlauncherfeature` before
producing any launcher markup. It then uses the same `render()` implementation,
translated labels and deployed browser assets as ILIAS. The host must check the same
feature independently on its chatbot HTML endpoint. No UIHook icon or ILIAS
layout selector is a ClientStack default. `render()` remains available to
already-authorized host integrations; projects should use the explicit
`renderAuthorized()` method for a page insertion.

The existing `Base3\ClientStack\FileManager\FileManagerHttpService::buildEndpoints()`
returns the endpoint data required by the standard FileManager browser adapter.
Chat's settings tab passes this data unchanged to `ChatbotConfigDisplay`; the
project decides which storage owner and route are authorized.


## Games navigation

The discoverable `GamesSettingsTab` groups independently installed game contributions without requiring either game. PulseCore and NeonDrift own their feature-backed child tabs and existing gameplay authorization. All tab discovery continues through `SettingsDisplay` and `IClassMap`; no host-specific games registry exists.

## Host-independent FileManager services

`ClientStackPlugin` registers the existing `FileUploadService` and `FileManagerHttpService` as lazy, replaceable shared DI bindings. The upload session staging root is `DIR_TMP/filemanager-uploads`, outside the domain file store. A host or consumer output must authorize the authenticated actor, the owner identity and the requested action before invoking `FileManagerHttpService::handle()`. The service receives the real `IManagedFileStorageService` supplied by the active BASE3 host composition and never chooses an ILIAS backend itself.

The new MissionBay agent resources use this existing service through their own agent-owner administration output. Other clients such as the existing ILIAS chatbot retain their current host-specific integrations. If a host does not provide `IManagedFileStorageService`, FileManager endpoints cannot operate and must not be advertised. Resumable upload sessions left by failed or abandoned transfers need a host-controlled cleanup policy; the service does not create a second persistence system or an automatic retention mechanism.

## Phase 5: Chat-scoped human approval

The modular Chatbot `AgentInteractionPlugin` offers one-time approval, explicit chat-scoped approval for subsequent calls to the same unchanged tool definition, and denial. A single pending approval shows three immediately actionable buttons. For multiple pending approvals, each tool card exposes the same three choices, with no default selection; a single final submit becomes available only after every tool has an explicit decision. Each request is sent in the existing `resume_responses` payload, and only the specifically selected approvals include `metadata.approval_scope=conversation`. The same per-request contract is used by the Jarvis CLI and Chrome, Edge and Firefox extensions. The existing chatbot transport and MissionBay action policy remain the sole execution and approval owners. No second conversation store, grant service, route or authentication path exists. All 12 supported display translations include the batch submission label. The owning development source is `dev/ModularChatbot/src/`, whose deployed copy in `assets/modularchatbot/` must remain byte-identical.

## BASE3 administration grids

`ServicesAdminDisplay` is the authorized read-only **Interfaces** subtab (existing technical name and feature unchanged). Its one ModularGrid uses the administrative layout, AjaxAdapter, compact filters, 50-record server pagination, selection, row and bulk actions, expandable details, and the shared JSON/CSV ExportPlugin. The initial scope is the original curated list of 20 important interfaces, intersected with the available inventory without resolving service instances. The same scope filter offers all interfaces (classmap plus interface-named container keys) and registered container interfaces; clearing filters selects all interfaces, while grid reset restores the initial selection. Registration remains an informative column, not a second filter. Native PHP and extension interfaces are excluded from all scopes and transfer selection. The registration column describes interface-named container keys, which may include parameters. The service assignment again uses the existing IContainer::get() and shows the actual named class when the returned object implements the interface. It never guesses from classmap implementations. Unregistered keys are shown as not registered; keys returning no compatible named object have an unknown assignment. Factory exceptions retain the existing AJAX error response and are not reported as unknown assignments. The initial HTML and metadata-only projections do not resolve inspected services. Normal list requests resolve only registered keys on the requested page, while sorting by assignment or a search requiring the actual assigned class can resolve other matching registered keys before pagination. Detail, copy and export resolve the service only when the assignment field is requested. Each interface is resolved at most once per inventory request; only the class name is retained, no service instance or instance content is exposed. Factories and constructors can run with their existing side effects.

Search, sort and combined filters operate against the entire current scope, not the loaded page. Search covers names, FQCNs, modules, description, implementation names, method names and concrete container assignment names. Parent interface identities are not included in the list payload or free-text search; they are displayed only in the open detail overview directly after the FQCN (and remain available in export). The optional inheritance filter checks existence only. Case-insensitive exact short names or FQCNs return only matching interfaces within the chosen filters; other text retains the existing multi-term search. All explicit interface references in details (parents, declaring types, implemented interfaces and method contract declarations) are separately listed and link to an exact interface search over the unrestricted scope. Types outside the inventory remain metadata, not links. PHPDoc is normalized server-side to plain documentation text with paragraphs, tags and list markers retained, without comment syntax; this also applies to copy and export. Detail views display prose and individual block tags in compact, bordered tables without altering the copied documentation. For each public implementation method, contract origins are deduplicated by actual declaring interface and method name. If the implementation has no PHPDoc or explicitly requests inheritance, the documented declarations are presented separately with their source; no arbitrary winner or merged documentation is synthesized. The deep implementation projection/JSON export includes these contract origins and inherited text, with presentation-only link metadata excluded. Only required scalar summaries are reflected before pagination; remaining overview fields are hydrated for the requested page. Full method declarations, documentation, constants and implementation metadata are projected only for the chosen detail, child implementation or requested transfer fields. Declared default/constant expressions are read from verified module sources, never evaluated. Unknown or potentially sensitive expressions are not exposed.

Use the row menu or selected-row menu to copy names, imports, implementations, signatures, documentation or JSON. Export permits explicit selection, filtered scope or the entire current base scope, and field selection. Transfers use the existing report exporters via the shared `RecordExport` helper (also used by MissionBay configuration transfer). They are limited to 2,000 records, 8 MiB of projected data and, for files, 16 MiB of serialized output. Every HTML/API operation checks the existing feature authorization; copy and export additionally require same-origin AJAX POSTs. There is no new store, route or service resolution mechanism. Detail sections and native fullscreen use RowDetailPlugin. Clicking the row or pressing Enter/Space on it expands the detail. The same row-detail element fills the screen with normal internal detail padding, including during section and child updates; no dialog is used for fullscreen. Exiting fullscreen preserves the grid detail; closing or changing the row discards its deep payload.

Regression tests: `test/Service/ServiceContractInventoryTest.php`, `test/Display/ClientStackLogAndServicesCoverageTest.php` and `node test/Display/RowDetailLifecycleTest.mjs`. Interface detail/initial-filter regression: `node test/Display/InterfacesGridDetailTest.mjs` (real template helpers and CompactFiltersPlugin, DOM double). Native fullscreen command regression: `node test/Display/RowDetailFullscreenTest.mjs` (mock browser API). Run `python3 test/Display/InterfacesGridBrowserTest.py` for the real template and both asset trees with deterministic AJAX responses (requires PHP, Playwright and Chromium). Run the PHP suite and authenticated browser/reference checks in the normal deployment before acceptance.

`StateStoreAdminDisplay` uses the existing database contract: connect before querying, use read queries for reads and `nonQuery()` for modifications. Connection, query and JSON-encoding failures return the existing structured error response rather than an empty successful page. The grid checks that response through its configured `AjaxAdapter.mapResponse`. The state table, data contract and feature authorization are unchanged.

The StateStore page query uses SQL count, filters, order, limit and offset. The list transfers only bounded previews (at most 220 characters each); the record operation alone retrieves the complete stored value. Searching uses the original raw and unquoted JSON string values, sorting follows database collation and list previews of structured JSON are compact. The existing schema and authorization are unchanged.

`LogAdminDisplay` configures a normal ModularGrid with `AutoRefreshPlugin`, the existing authorized `tail` endpoint and a 100-entry snapshot per scope. Search and sort operate on that bounded snapshot. The scope selector is a layout contribution. Polling is non-blocking, pausable and cancelled on tab unload; the database loggers expose existing row IDs for incremental table rendering. No additional endpoint, log storage or polling service is introduced.

`JobsAdminDisplay` uses the same administrative view, search/reset, column header actions, column visibility and single information/action-status footer. Its existing authorized `list`, `prio` and `set_active` operations remain the domain boundary. `AjaxAdapter` retrieves the complete inventory; local search/sort need no new server query. `createCellStepper` and `createCellSwitch` provide native, accessible inline controls without a second row-value store. Configure labels, bounds, focus keys and the domain `onChange` callback. Use the server-confirmed response to update the existing grid state; failed saves leave the last confirmed value visible. Priority changes send the resulting bounded value through the existing `prio` action, including when the initial priority comes from the job default rather than persisted configuration. Mutations remain POST requests with the existing CSRF token and feature authorization. There is no new endpoint or job persistence mechanism.

The log and jobs grids resolve their fixed GET operations (`tail` and `list`) with the injected `ILinkTargetService`. Their dynamic `AjaxAdapter.mapRequest` results do not set `action`. This preserves host-owned routing parameters, including WordPress's `action=base3_dispatch` and its existing `base3_action` mapping. Jobs writes still use the existing POST action, which takes precedence over the fixed list query action; feature authorization and the session CSRF token remain mandatory.

## BASE3 Features grid

`AuthorizationFeaturesDisplay` uses the standard administrative ModularGrid with local data, search/reset, configurable local filters, column menus and visibility, and a single footer. The list is read-only; the row Edit action opens a ModularDialog with the existing shared audience editor. Group, native user, native role, criterion schema fields and advanced expressions remain editable. The existing HTML route handles an authorized, CSRF-protected single-feature editor request and save. On save it reads the authoritative catalog and passes the selected feature's submitted rows together with the current other features to the existing host replacement contract. An explicitly selected feature with no submitted rows has an empty audience. It never accepts another feature's submitted rules or grants access from the list UI. No host contract or persistence changes are required. The shared criterion editor preserves untouched JSON and unknown properties.

The browser regression `python test/Display/AuthorizationFeaturesGridBrowserTest.py` uses the real PHP display, its test host and Chromium/Playwright, with the installed Core, CoreFoundation, UiFoundation and Base3Template modules available. It exercises both ModularGrid copies at wide and narrow viewport sizes.

## BASE3 Groups grid

Groups and Features use `AuthorizationAudienceGrid.php` for the common grid/dialog integration and `AuthorizationAudienceSummary.php` for assignment summaries (delegating to the shared UiFoundation AudienceSummary presentation helper). Each display contributes its domain columns, filters and actions through its grid-options template. The existing ModularGrid and ModularDialog components own rendering, filtering, menus and dialog lifecycle. Groups use the same read-only administrative layout as Features, with local search/reset, filters for origin, editability, editable assignment state/type and fallback state, and the rightmost column-visibility menu. The toolbar offers Create group, Reload and Optional fallback group. The row menu opens an edit dialog for editable groups, read-only details for locked groups and a confirmation dialog for deleting managed editable groups. Fixed code criteria are presented separately from editable additions and cannot be changed here. The shared audience editor supports native users/roles, criteria and expressions; group references are forbidden in group membership rules. Creation and fallback changes remain separate authorized form actions on the existing display. Saving one group uses the current host-provided editable rows of every other group and the current fallback; changing the fallback preserves all group rows. The server checks the existing feature/system permissions, the host administration guard and CSRF on each operation and rechecks access after every mutation. The host replacement contract and storage remain unchanged. Run `test/Display/AuthorizationFeaturesGridBrowserTest.py` for both audience grids.

## Administration grid conventions

The Groups and Configuration creation actions use the shared blue primary control with `plus-lg`; manual list reload uses the neutral `arrow-clockwise` control and the standard localized Reload caption. Configuration and StateStore identities use the shared leading record icon. Groups and Features retain their shared audience-grid owner and the existing host administration operations.

ModularGrid protects its existing semantic visibility states in embedded hosts: explicit `hidden` elements in grid layouts and the floating Export menu, empty zones and action status, and the idle infinite-scroll indicator. BulkActionsPlugin omits the action nodes when selection is empty; it does not rely on CSS to hide inactive copy/clear buttons. Keep the development and published CSS and renderer in sync. The shared browser smoke test checks conflicting host display declarations in both stylesheet orders without changing host controls outside the grid.

### Audience user search

The shared audience user option endpoint requires ClassMap constructor injection for discovering registered audience search scopes. Groups and features still require system administration and host administration; additional scopes require their declared feature and their own editor CSRF token. All directory queries are performed only after these checks.

The standalone audience editor uses the same visibility rules as the feature/group editors; its single-user mode exposes only the existing user selector. The shared schemaform editor presents labels and schema-provided descriptions with associated controls and uses `assets/schemaform/styles/schemaform.css` for form layout. Domain schema validation and policy semantics remain unchanged.

The shared SchemaForm recognizes unique arrays of enumerated values as checkbox lists with individually selectable, labelled options. It preserves typed selected values, uses schema-supplied labels and descriptions and leaves final validation to the owning server-side schema.

## Shared audience row service

Base3\ClientStack\Service\AudienceEditor is the single
IAudienceEditor implementation used by groups, features and mailing audiences.
ClientStackPlugin registers the service lazily with NOOVERWRITE. Native roles are
enumerated through IUsermanager; the host selects its role criterion via
IAudienceEditor::ROLE_CRITERION_PARAMETER. XRM provides xrmrolecriterion;
ILIAS provides base3iliasrolecriterion. Without a role criterion, role rows
are unavailable. Existing ILIAS global role suggestions remain available, and
local roles can still be entered using their native IDs. XRM native group choices
are obtained via the criterion's x-base3-options: native-groups schema annotation;
the enumeration is attached only to a UI schema copy. Runtime validation is never
restricted by a stale list of UI suggestions. All parsing delegates to the existing
UserCriterionEvaluator. The editor does not own storage, grant permissions or require
Base3Backend.

## ModularChatbot workspace panel

When the host supplies an authorized workspace endpoint, the existing
ConversationPlugin renders a keyboard-accessible file picker, drop target,
artifact links and explicit ZIP/skill installation controls. The session-only
variant uses the same conversation API without a history list. The frontend
never calls AgentSandbox or receives its API key. Keep the dev and asset copies
identical.


The workspace file icon in the composer opens the shared ModularDropdown above
the trigger rather than expanding the composer. The Input tab lists the actual
input directory; the Output tab lists published immutable artifacts, not arbitrary
working files. Both tabs use the same accessible, equal-width file cards,
revision-bound download actions and independent pagination. Input cards also
offer a keyboard-operable trash icon (`assets/icons/trash.svg`) immediately
beside download. The user confirms the named file before the existing host
endpoint deletes its listed revision. A failed operation retains the existing
card; after provider confirmation Input reloads from its first page, reports
the result in the live region, and restores keyboard focus. A failed refresh
after a successful deletion is reported separately. Output and assistant
message cards do not offer deletion. The three compact
toolbar actions and the inline skill installation button use ModularGrid's
standard `mg-button` style and the shared ClientStack SVG assets, including
`file-earmark.svg`. The entire chat surface is a file drop target when workspace
support is enabled. Both it and the picker invoke the same conversation upload
operation; the drag gesture is provided by FileManager's shared
`bindFileDropZone` utility, not its unrelated managed-resource upload protocol.
File-bearing requests use the same host POST and multipart fields with the browser's
native upload progress events. The floating header shows the current file, its
position in a multi-file selection and the measured request-body percentage.
If the total is unknown the progress indicator is indeterminate. After browser
transfer it shows server processing until a successful or failed response; this
is not an estimate of the host-to-sandbox transfer. Success still requires the
provider-confirmed host response. The existing per-chat busy guard remains in
force, and destroying the chat cancels the outstanding browser request. The
explicit skill ZIP upload uses the same indicator, without changing consent.
A file drop refreshes Input and does not install a skill. Non-file drags retain
normal browser behavior. The root's drag highlight is a non-interactive layer
above the composer, controls and floating panel; it does not change hit testing.
The workspace toolbar and lists use one compact section spacing.
The global launcher supplies the full available height; ordinary embedded chats
retain their configured/default height.

### Download cards and user-installed skill packages

Workspace download URLs and mutation form fields encode the complete
strong ETag (including quotes) as `b64u.` plus unpadded base64url, using the
existing browser encoding utility. Both `etag` and `catalog_etag` use the
same representation. The authorized listing still supplies the original
ETags; the host restores the exact original for its existing checks. No host
request filters, provider endpoints, identity fields or authorization change.

When the browser encounters an existing quoted artifact link in a chat
message, the existing authorized listing resolves its exact immutable
revision and replaces it with a new encoded download card. A changed,
deleted, inaccessible or foreign artifact must not be resolved. An old link
copied outside the chat may still fail on a host that strips quotes; use the
Output list to obtain the updated link.

The workspace panel and assistant messages share the same artifact card. A
completed or reloaded assistant message is enhanced only when its link points
to the configured same-origin workspace download URL, the current chatbot and
conversation, and the exact artifact ID and ETag returned by the authorized
artifact list. The file name and size come from that list, never from assistant
link text. External links and stale or missing artifact links are not enhanced.
Listing uses the existing cursor contract, including publications beyond the
first page. No artifact contents are fetched just to display a card.

Name generated skill archives `<skill-name>-skill.zip` (or `skill.zip`) to
identify them as skill packages in the UI. Other ZIP files are ordinary
downloads. This filename convention identifies an offered package, not a
successful validation or an authorization decision. The existing provider
validates archive layout, manifest, limits and revisions when the user confirms
installation. The existing upload control accepts skill ZIPs irrespective of
this naming convention. Neither the assistant nor downloaded package code can
invoke installation through an agent tool.

Run `node --test test/ModularChatbot/WorkspaceArtifactCardsTest.mjs`
(Node.js 22 or newer) from the ClientStack module to exercise the actual
browser modules, including token validation, historical links, input deletion
and both skill-installation paths. The ILIAS checkout carries the deployed
assets; if a separate ModularChatbot development checkout is used, synchronize
its matching source files with these assets before rebuilding.

To test against a configured workspace, publish a PDF, an ordinary ZIP and a
valid skill ZIP, including their download links in an assistant answer. Verify
that the three cards share the same layout, only the skill package offers
installation, cancellation has no effect, and a confirmed installation uses the
existing personal catalog. Reload the chat; then switch conversations and verify
that a link belonging to another conversation does not acquire an installation
control. Repeat with a revoked workspace permission and an invalid skill ZIP:
the server must deny the operation. In a new authorized conversation, use the
installed skill and verify the actual execution in the workspace.


### Complete diagnostic findings

Source diagnostics retain all categorized findings in the diagnostic result, and the full diagnostic message. Only the ClientStack presentation preview is shortened; the JSON report retains the complete message. Findings must exclude personal data, secrets and sensitive content. The authorized diagnostics response and user-initiated JSON clipboard export include these findings; no new persistent storage or external recipient is introduced.


### Chatbot program activity

The existing activity renderer displays the short phase description of a running MissionBay program across child tool events. Approval and input requests take precedence. Descriptions can carry measured task progress but are not independently verified percentages. Technical activity remains available through the existing detailed renderer.

## Settings navigation labels

The BASE3 root remains unchanged. Its Groups and Features child tab labels omit the redundant BASE3 prefix in all twelve supported languages. Feature names, membership rules, navigation routes and the detailed descriptions are unchanged.

### Native resource rights availability

The Resource Rights settings tab requires a bound native
`IAuthorizationAdministrationService` as well as a granted feature audience.
Hosts that administer native grants elsewhere do not expose this tab. Direct
requests without the adapter are denied before reading or writing any grants.
