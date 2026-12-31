# ClientStack Privacy and Data Processing

> This document describes privacy-relevant behavior of the ClientStack component itself. It does not replace a legal privacy notice and does not document the internal behavior of the individual client libraries stored under `assets/`.

## Scope

ClientStack is primarily an asset-management and browser-UI integration component. It provides:

- a logical asset registry,
- local browser asset bundles,
- asset discovery through plugin `local/assets.json` files,
- reusable display implementations,
- administration and diagnostic displays,
- development/build tooling for maintaining local asset copies.

The individual libraries and browser clients distributed below `assets/` remain separate software components. Their own privacy-relevant behavior must be evaluated from their respective source code and documentation when they are actually used.

## Core asset registry

The core `DefaultAssetService` keeps its logical asset registry in PHP memory for the running process.

It registers a small set of built-in logical assets and scans:

```text
DIR_PLUGIN/*/local/assets.json
```

for additional definitions.

The registry contains asset names, file paths, file types, default flags and optional version information. ClientStack does not require personal data for this registry and does not create a dedicated persistent store for it.

Plugin `assets.json` files should contain asset metadata only. Secrets or personal data do not belong in these files.

## Locally deployed browser assets

The normal deployed runtime uses files stored below:

```text
assets/
```

ClientStack itself does not need to contact the original download locations in order to serve these checked-in files.

Whether an individual browser library later performs network requests, uses browser storage, accesses browser capabilities or processes personal data depends on that library and on how the consuming application configures it. Those behaviors are outside the ClientStack component boundary documented here.

### ModularGrid styling

The ModularGrid zone spacing, uniform table separators, row-group border rules,
scoped box-sizing rules and right-aligned row-action triggers in the development
source and deployed CSS only affect presentation. They do not add data
collection, browser storage, network requests or changes to the DOM. The box
model is limited to the grid layout and its own menus, including menus mounted
under the document body.
Column header drag, keyboard and menu actions use the existing column order
command; the clickable sort hint uses the existing sort state. This adds no
new data collection, persistence, retention, recipient or network endpoint.
Existing configured adapters and storage plugins can continue to process
sorting and column-order changes as before. Existing data processing by grid
adapters and plugins remains dependent on the consuming application's
configuration.

## Development and build-time network access

ClientStack contains explicit maintenance scripts that can contact external source hosts:

- `clone-all.sh` clones or updates configured Git repositories.
- `build-assets.php` can copy from temporary repository checkouts or download configured release files.
- dedicated deployment scripts copy selected client source trees from `dev/` into `assets/`.

These actions occur only when a developer or build process runs the scripts. They are not part of normal application request handling.

Such build-time requests disclose ordinary connection metadata of the build environment to the contacted source host, such as the source IP address and protocol metadata. ClientStack does not intentionally send application-user data as part of these acquisition requests.

## The `dev/` directory

`dev/` is a temporary working area for source repositories used during development and asset deployment.

The ClientStack repository tracks only:

```text
dev/.gitignore
```

Repository checkouts below `dev/` are ignored and are not intended to be committed or distributed as part of ClientStack.

Developers remain responsible for local workstation data, Git credentials, proxy configuration and any other information created by their development tools inside or around temporary checkouts.

## Build provenance metadata

`assets/versions.json` can contain build metadata such as:

- acquisition type,
- Git tag,
- Git branch,
- Git commit hash,
- source commit timestamp,
- local build timestamp.

This data describes software provenance. It is not intended to contain application-user data.

## Reusable UI displays

ClientStack contains reusable display classes. A display can receive content or structured data from the calling application and render it in the browser.

ClientStack does not define a single shared persistence model for display content. Any persistence, transmission or retention of the rendered data is determined by the service or application feature supplying that data and by the selected browser client.

Rich-text, chatbot, diagram and composition displays should therefore be assessed together with the feature that supplies their actual content.

## Administration and diagnostic displays

Several ClientStack displays expose operational information from the active BASE3 runtime. Depending on installation and data contents, this information can include personal, confidential or security-relevant data.

### Configuration administration

`ConfigurationAdminDisplay` can read, create, update, rename, reload and delete values through the active `IConfiguration` implementation.

Configuration can contain credentials, endpoints, operational settings or other sensitive values if an installation stores such information there. Access to this display must therefore be limited appropriately by the surrounding application.

ClientStack does not define the storage location or retention policy of the active configuration backend.

### Job administration

`JobsAdminDisplay` reads discovered jobs and can change job activation and priority values through the active configuration service.

The data is operational configuration. ClientStack does not define separate job-history storage in this display.

### Log inspection

`LogAdminDisplay` reads available logger scopes and log entries through `ILogger`.

Logs may contain personal data, request details, technical identifiers, exception messages or other sensitive information depending on what the surrounding application writes to the logger. ClientStack does not define the logger's collection or retention policy.

### State-store administration

`StateStoreAdminDisplay` reads and can modify or delete entries from the database-backed BASE3 state-store table used by the current implementation.

State values are generic and can therefore contain identifiers, cursors, locks, status values or other application-specific data. Their sensitivity depends on the service that created them.

The display is an administration surface, not the owner of the state data or its retention rules.

### User and permission diagnostics

`UsermanagerDebugDisplay` can display information returned by the active `IUsermanager`, including the current user, groups, roles, permissions and target-specific permission checks.

Those values can be personal data or authorization metadata. The display is intended for diagnostics and must be exposed only where such diagnostics are appropriate.

### Service diagnostics

The Interfaces subtab (`ServicesAdminDisplay`) exposes technical interface names, module-relative source locations, container-key presence, actual assigned service class names, implementation metadata, signatures, and declared documentation/constants to explicitly authorized administrators. The existing permission protects each list, detail, copy and export operation. The authorized interface AJAX operations resolve registered interface keys through the existing container when their concrete service assignment is needed. This can execute the existing factories/constructors and their configured dependencies and side effects. Only the name of a compatible named class is exposed; service instances, instance contents, parameter values, credentials, configuration values and anonymous-class source paths are not serialized. No additional recipient or persistence is introduced by this display; existing factory-specific processing remains subject to its owning service’s privacy obligations. Source expressions are never executed; unavailable or detected sensitive expressions are omitted. Native PHP and extension interfaces are not exposed as inventory records. PHPDoc is normalized to its textual contents before authorized display/copy/export. On explicit implementation detail or deep transfer, public method contract origins and, where the implementation lacks PHPDoc or requests inheritance, the corresponding declared interface documentation are included with attribution; PHPDoc and other free-text metadata may nevertheless contain sensitive or personal information and require review by the source owner and administrator before sharing.

There is no new server-side storage, database migration, browser persistence, or external recipient. Deep metadata is retained only in the open detail and transient transfer; closing or switching the row discards its payload. The browser's clipboard and downloaded files are controlled by the administrator and can outlive the session; their retention/deletion and any downstream transfer are the administrator's responsibility. The authorized responses are marked private/no-store when sent as final responses. Copy and export additionally require same-origin AJAX POSTs. Exports are bounded. Source content is not a guaranteed secret-free representation; do not include sensitive information in PHPDoc or share exports without checking them.

### Agent-flow inspection

`AgentFlowAdminDisplay` scans plugin `local/` directories for JSON files whose filename contains `flow` and can render their metadata, nodes, resources and connections.

ClientStack does not control what a flow file contains. If flow definitions contain personal data, credentials, prompts, endpoint details or other confidential values, the viewer can expose them to users who can access the display.

Flow definitions should therefore avoid embedding secrets and should be protected according to their contents.

## Access-control boundary

The administration and diagnostic display classes described above do not define an independent ClientStack-specific authentication or authorization system.

The surrounding application is responsible for deciding whether those displays are discoverable, routable and accessible to a given user. This access boundary is especially important for configuration, logs, state, user information and flow definitions.

## Data mutation

Although ClientStack is primarily a client-asset component, some administration displays can modify data in the services they administer.

Current examples include:

- configuration values,
- job activation and priority configuration,
- state-store entries.

Those changes are persisted by the respective underlying backend. ClientStack does not create a parallel copy or fallback persistence layer for them.

## Browser storage and browser permissions

ClientStack itself does not define one global browser-storage policy for all bundled client libraries.

Some individual browser libraries or clients may use facilities such as `localStorage`, browser media APIs, network requests or other browser capabilities. Those behaviors belong to the respective library or client implementation and should be documented and reviewed there.

ClientStack's responsibility is to make the selected local bundles available and to integrate them into displays.

## External client libraries

The current asset inventory includes third-party and BASE3-specific client bundles such as Chart.js, CKEditor, Dropzone, FullCalendar, jQuery, jQuery UI, Leaflet, Marked, MathJax, Mermaid and several BASE3 browser projects.

This privacy document intentionally does not restate their individual processing behavior. The fact that a library is present in `assets/` does not mean that it is loaded, configured or used in every deployment.

For any library actually used in a product, review that library's own privacy-relevant behavior and the concrete application configuration.

## Logging by ClientStack

The analyzed ClientStack core does not establish a separate ClientStack log store. The log administration display reads the active BASE3 logger.

If future ClientStack code starts writing operational or browser telemetry, that processing should be documented here together with purpose, data fields, storage location and retention.

## Cookies and sessions

ClientStack does not define its own server-side session or cookie store in the analyzed component.

A bundled browser client or the surrounding application may use cookies or session state. Such processing belongs to that client or host feature and is not automatically created by the ClientStack asset registry.

## Retention and deletion

ClientStack has no single retention policy because it does not own the underlying configuration, logger, state store or flow-definition storage.

Retention and deletion must be defined where those data stores are implemented. In particular, installations should define appropriate policies for:

- logs exposed through `LogAdminDisplay`,
- values stored in configuration,
- entries in the state store,
- local flow definitions,
- any browser-side storage used by selected client libraries.

## Security considerations

For a production deployment, at minimum verify that:

- administration and diagnostic displays are restricted to appropriate users,
- configuration secrets are not unnecessarily exposed through generic administration views,
- log content is minimized and retained only as long as required,
- state-store values do not contain avoidable personal data or secrets,
- flow JSON files do not embed credentials unnecessarily,
- only required client bundles are exposed by the application,
- library versions and license obligations are maintained separately,
- temporary repositories below `dev/` are not packaged as committed ClientStack source.

## Library-specific privacy reviews

ClientStack's local delivery model reduces the need to fetch the JavaScript and CSS bundles themselves from public CDNs at runtime. It does not, by itself, guarantee that every bundled library operates without external requests.

A privacy review for a concrete application must therefore consider both layers separately:

1. ClientStack as the local asset and display integration component.
2. Each selected client library or browser client as configured by the consuming feature.

## Related documentation

See [docs/faq.md](docs/faq.md) for operational and architectural questions about ClientStack.

## TabControlDisplay first-tab AJAX rendering

`TabControlDisplay` now supports `initial_load_via_ajax` as a caller-controlled rendering choice. When enabled, the browser requests the initially active display with the same same-origin `fetch()` mechanism (`credentials: "same-origin"`, `cache: "no-store"`) already used for subsequent tab navigation. This does not add a data store, new recipient, separate cookie, upload endpoint, or ClientStack-owned persistence. The target display URL and its request parameters are supplied by the embedding application; the host must apply the same authorization to initial and later display requests. The browser request and its metadata may appear in host or infrastructure access logs subject to host retention policies. ClientStack does not define those retention periods.


## Global chatbot launcher (October 2026)

`GlobalChatbotLauncher` is a platform-neutral UI shell. It no longer reads or
writes the former `global-chatbot-launcher/default` SettingsStore record.
Existing records are left untouched; deployment administrators remain responsible
for deletion of obsolete stored settings under their retention policy.

The shell uses origin-scoped `localStorage` for six boolean presentation
preferences (`:preferences`), last selected mode and resized dimensions, and
`sessionStorage` for whether the overlay/sidebar should reopen in the same tab
after navigation. All keys use the existing `base3-global-chatbot:<group>:<name>`
prefix. Preferences default to enabled, and are changed in the expandable personal
preferences section of the launcher menu. Its open state is transient and not stored.
Disabling remembering or resizing removes the corresponding stored mode/size;
turning off reopening clears the applicable open state. Closing the launcher clears
its session open marker. Values do not include chatbot messages or account IDs;
users sharing the same browser profile, origin and chatbot identity share these
preferences. Browser controls can delete the data; no age-based expiry or server
synchronization is implemented. A deployment must assess terminal-storage rules
and any consent obligations for these preferences and their defaults.

ModularDropdown handles DOM positioning, focus and transient open state in
memory. It makes no network requests and has no browser storage of its own.
Grid state, authorization, export and chatbot behavior remain with their owners.

The shell requests server-rendered chatbot markup at a host-provided same-origin
URL. The chatbot feature and configured AI providers control the ensuing data
processing. The launcher itself does not read/store conversation contents or
contact third-party endpoints. Actual retention, recipients, transfers and
hosting for the chatbot backend remain deployment-specific and must be verified
separately.

The GlobalChatbotLauncher source is an explicitly versioned exception to the
otherwise temporary `dev/` clones; its checked-in `src/` files are mirrored
unchanged to `assets/globalchatbotlauncher/`. No third-party CDN or external
asset loader is required by this UI shell.


### Global launcher header formatting (October 2026)

The launcher displays administrator-supplied title emphasis in the existing
header element. It renders only simple formatting tags and discards all
attributes and executable elements. This change does not introduce new
collection, storage, retention, external recipients or transmissions.

### Docked launcher stacking and host headers (October 2026)

The docked launcher has display priority over a host's fixed administration
header. Where configured, it adjusts only that header's inline layout while
the sidebar is open and restores its original values on close. This is a
visual DOM/CSS change: it does not add browser storage, collect personal data,
change network requests, or change retention or third-party recipients.


### ModularChatbot Markdown script resolution (October 2026)

The existing locally served `marked.js` bundle can now be resolved as an AMD
module when the host page uses RequireJS. The same local browser resource and
message-rendering flow are retained. The change does not introduce external
asset hosts, a new data store, new network recipients or an additional data
retention mechanism. Chat message content remains processed by the existing
modular client and the host-configured chatbot services; those services and
their retention policies are unchanged by this correction.

## Authorization update (2026-10-19)

The launcher configuration and usermanager diagnostics now use the project-bound
`IAuthorizationService` and its selected host authority for system administration
checks instead of `IUsermanager::can()`. No separate user-role or permission table is
created. The host authorization backend owns its logs, access state, cache expiry and
retention. The debug display may expose native roles and rights to authorized operators;
restrict its route accordingly.

## Authorization administration UI refactor

The shared ClientStack screens do not create another persistence layer. ILIAS group identifiers, user and role criterion IDs, and feature audience expressions continue to be processed and stored solely by the configured ILIAS host services. Access is checked server-side; POST mutations require a session CSRF token. The new UiFoundation interface provides no storage. Retention and erasure continue to follow the host settings backend as previously documented.

The group and feature administration displays return a generic error for rejected form requests; they do not include host exception messages, PHP file paths or line numbers in the browser response. This applies to the administration screens, not to deliberately separate diagnostic displays.

## ModularSelect deployment (2026-10-21)

The new `assets/modularselect/` is a locally served copy of
`dev/ModularSelect/src/`, reviewed at initial source creation on 2026-10-21.
It is a domain-neutral browser select: labels, optional descriptions, literal
search text and selected IDs are kept in its DOM and JavaScript instance
memory. It uses no dedicated cookies, persistent browser storage, telemetry,
remote scripts or hardcoded network requests. When the instance is destroyed,
its DOM and event listeners are removed and active searches are invalidated
and aborted, subject to caller-held data and backend processing outside the
module's control.

An application can supply an asynchronous source function that receives search
text and pagination parameters. For a user directory this can expose personal
information, so the consuming server endpoint must authenticate and authorize
each request, restrict the result projection and enforce pagination. The
source function, its recipients, server-side logs, caching, backups, retention,
rights handling, transfer location and controller/processor relationships are
not defined by ClientStack and require deployment-specific review. If the
containing form is submitted, ModularSelect's optional hidden inputs provide
selected string IDs; the actual submission is controlled by the host page.
In single-select the widget exposes at most one selected ID. In multi-select
it can expose multiple selected IDs in instance memory and, when configured,
repeated hidden form inputs. The repaired mouse/touch focus handling changes only event order. Keyboard
Backspace removal updates the same in-memory selection and optional hidden
form fields as the chip remove button. Its visually hidden live announcement
uses the already displayed option label. Neither behavior introduces
additional storage, directory lookups, network recipients or background activity.

Selected labels are visually shortened with CSS ellipsis when necessary,
but the original labels remain in the DOM and hover tooltip, including any
personal data in that text. Multi-select chips are horizontally scrollable;
this UI change creates no additional data processing or external recipient.

The module renders option labels/descriptions through `textContent`, not as
HTML. This does not replace server-side validation or access control. The
separate root inventory `dev/ModularSelect/PRIVACY.md` documents the module's
technical boundary, including source-specific risks and known gaps. The
presence of these assets does not activate any user-directory search or expose
an AJAX route until a consuming display is explicitly integrated.

## Group/feature user search integration (2026-10-21)

The shared BASE3 Groups and Features administration UI can now query the
selected host's `IUsermanager::searchUsers()` through the read-only
`AuthorizationAudienceUserSearchDisplay`. This is only available to the
current session actor when `IAuthorizationService` explicitly allows
`system/admin` **and** the host audience-administration service approves the
actor, such as the project-specific BASE3 development membership required in
ILIAS. The endpoint also requires a valid CSRF token from the corresponding
admin form. Unauthorized callers cannot read user directory entries.

**Purpose and fields:** After the administrator types at least one character,
ClientStack sends the literal search text, page limit and offset, form scope
and CSRF token in a same-origin POST request. The host backend performs the
search and supplies native user IDs, full/display names and login names.
ClientStack projects only numeric user IDs and a label composed of name, login
and ID into the JSON response; email addresses, role memberships and other
User attributes are not returned. For an already saved ID, an optional
single `getUserById()` request supplies its display label. Both searches are
restricted to the approved administrator. The native host can see the search
text and resolve it using its existing user directory.

**Storage, retention, access, erasure:** ClientStack creates no user cache,
database record, analytics event, cookie or browser storage for searches.
Transient search terms, results, selected IDs and labels live in the active
ModularSelect instance/DOM; outstanding requests are aborted when its UI is
removed. Already assigned numeric IDs continue to be stored by the host's
existing group/feature settings mechanism; removing an assignment uses that
host's existing save operation. ClientStack has no independent retention or
erasure mechanism. Host account deletion and settings deletion remain with
the selected identity/settings backends. HTTP responses use `no-store`; the
request URL contains no search term. Web-server/proxy/security logging of
POST bodies or response payloads, underlying native directory retention and
backup retention cannot be verified from ClientStack sources; deployment
owners must document and configure those separately.

**Recipients/transfers/security:** Requests remain same-origin to the BASE3
host backend; no third-party browser service or external select API is
introduced. Host and infrastructure operators may have access to the request
and relevant logs, depending on their native operational controls.
Authorization is checked at the actual JSON endpoint, not inferred from
visible navigation; CSRF validation, input limits, output encoding and a
minimal projection are applied. Transport encryption, operational logs and
native backend controls remain host responsibilities.

**Accessibility:** ModularSelect offers keyboard navigation, accessible
combobox/listbox roles, focus and status messages, and a numeric-input
fallback if the module fails to initialize. The shared editor destroys widget
instances on AJAX replacement, row deletion and tab unload. Actual manual
screen-reader, zoom and host CSS tests are still needed; automated unit and
browser checks alone do not establish WCAG 2.2 AA conformance.


### Diagnostic administration

The new `DiagnosticScopeDisplay` provides an administrator-only read-only diagnostics page. The backend checks `IAuthorizationService` for an explicit `system/admin` grant before listing or running checks. The compact Diagnostics UI under BASE3 only starts an area upon user action (or through an explicitly scoped legacy deep link), expands the selected area in place, and runs each requested check through a separate CSRF-protected POST; the CSRF token is held in the existing authenticated session under `diagnostics.checks.csrf`. The response contains status, translated text, recommended action and measurements supplied by the check. ClientStack does not persist check results, does not introduce tracking or third-party requests and keeps the current results only in the live page DOM. Server-side access logging, session persistence and retention depend on the active host infrastructure. Plugin diagnostics must avoid returning sensitive content.

### Diagnostic report clipboard export

Individual failed, error or warning check results can also be copied as JSON using the shared Copy report label using the same check fields as the full report on explicit user action. The same browser/OS clipboard and disclosure limitations apply; no additional server request or storage is introduced.

The diagnostics UI exposes a user-initiated JSON copy operation for the most recent **completed** run of the **selected diagnostic area**, not a system-wide all-areas report. The JSON includes scope name/title/description, completion time, all listed checks with their translated status/message/remediation and the aggregate values rendered in the UI. Search and status filters do not remove records from this export. It excludes the session CSRF token, transport endpoint and browser identity, and the UI does not store or transmit the report to an external destination. Results remain in the current page DOM; switching areas or rerunning checks disables copying until the selected run finishes. The clipboard is managed by the browser/OS, outside ClientStack's retention control. Users must separately assess any subsequent disclosure, especially when pasting into an external AI provider. Each check remains responsible for excluding sensitive values from its result.

### Diagnostic check feature permission (2026-10-22)

The existing `DiagnosticScopeDisplay` now requires both native `system/admin` authorization and the independent `feature/diagnosticreportsfeature` decision before returning either its HTML view or an AJAX check result. It uses the existing BASE3 `IAuthorizationService`, session token and in-memory result processing. The feature decision does not add persistent data collection, a user-rights replica or a separate authorization backend.

## Classmap-discovered Settings navigation

`SettingsDisplay` uses the current trusted identity and feature decisions to
render permitted navigation and accepts only a server-discovered, permitted
entry identifier on fragment requests. It does not persist navigation state,
roles or access decisions. Existing admin displays now check their matching
settings feature before rendering or performing JSON operations. These checks
do not replace CSRF protections, native resource permissions or any related
endpoint's own authorization. The actual active authorization backend and
user/group configuration are host-selected. Job changes now require POST
with a session-bound CSRF token, in addition to the feature check.


## Feature editor bootstrap audience (2026-11-03)

The BASE3 Features Settings tab now declares `development` as its code-owned
default audience instead of the previously missing `administration` group.
`ClientStack` does not store developer identities or grant native roles.
Membership and persisted audience overrides are evaluated by the active host
through its existing `IAuthorizationService` and settings backend. Direct
administrative requests still require an explicit native `system/admin`
decision. There is no new storage, network recipient or retention process.

## Diagnostics settings navigation

Classmap discovery exposes the existing diagnostic scope display under BASE3 instead of the former Governance group. The navigation change introduces no new processing, persistence or recipients. Diagnostics retain the framework diagnostic report feature plus the `system/admin` requirement. Access decisions are delegated to the configured `IAuthorizationService` and are not cached or copied by the Settings navigation. The former launcher settings tab under Chatbot is removed.

The Agent Flow viewer exposes plugin-local flow JSON metadata and contents only after an allow decision for `agentflowadminsettingstab`. It does not persist the inspected flow definitions.

## Shared global launcher and FileManager HTTP protocol (2026-11-05)

The server-rendered global launcher uses browser `localStorage` for presentation preferences and selected window mode/size and `sessionStorage` for reopening behavior. The former settings dataset is ignored. The host supplies the chat-render URL and any optional branding; ClientStack adds no ILIAS-specific icon and does not send data to a new third party. The host is responsible for authenticating and authorizing the chatbot content and services themselves. The `globalchatbotlauncherfeature` definition declares an audience; the actual `IAuthorizationService` decision remains host-owned.

The shared `FileManagerHttpService` processes same-origin HTTP requests for directory metadata, file operations, downloads and resumable uploads. The authorized host passes the actual actor ID and fixed file owner to it. Upload session metadata includes actor ID, owner group/name, mode, target path, file name, file size, chunk count, MIME claim and creation time; upload chunks and resulting file bytes are stored by the host-selected local or other managed storage. The service itself is not a second storage backend. Downloads use `application/octet-stream`, `nosniff`, and `no-store`. Error bodies are generic and translated through ClientStack; host web-server access logs may still capture request paths or metadata.

In standalone `chat.base3.de`, staging is below `DIR_USERFILES/filemanager/uploads`. Successfully finished and aborted uploads remove the corresponding staging session, but a failed or abandoned upload may leave temporary files, and no automated retention cleanup is added in this phase. The host/operator must configure an appropriate retention policy and secure cleanup before production. Browser same-origin AJAX headers and host-side permission checks are required; the host must also deny any direct web access to the file storage directory. At this stage no deployment privacy or accessibility guarantee is claimed without a browser/server test.


## Generic FileManager DI registration (November 2026)

The shared FileManager services are now registered lazily by ClientStack so other BASE3 plugins can use the already implemented HTTP protocol without host-specific upload services. File upload sessions created through these bindings are staged in `DIR_TMP/filemanager-uploads`, keyed by a hash of the logical owner. Session metadata includes the owner group/name, uploader's trusted host ID, upload ID, target file name/path, size, type claim, creation time and chunk state. Completed and aborted sessions are removed by the existing `FileUploadService`; interrupted sessions have no new automated expiry and must be handled by host operations. The resulting bytes and their lifecycle remain in the configured `IManagedFileStorageService` backend. Neither ClientStack nor MissionBay changes authorization authority or invents an alternate storage backend. The host must protect the staging directory from direct web access and enforce its retention and secure-deletion policy.

## Phase 2 shared launcher permission (2026-11-05)

`renderAuthorized()` obtains the host authority's allow/deny decision for the
existing global launcher feature before generating browser markup. No new
identity or permission database is created. The host still independently
authorizes the HTML render request. A permitted launcher requests chatbot HTML
from its same-origin host endpoint only when opened or when enabled reopening
restores the panel; ClientStack's existing browser-storage behavior is unchanged.

### Settings integration (November 2026)

The Games settings group only contributes navigation; it does not collect or store gameplay data.

## Phase 5: Modular chatbot reusable consent

The modular chatbot's active approval card allows a user to explicitly select chat-scoped future consent per tool approval, including when several independent requests are pending. A grouped request requires an explicit decision for each tool before submission, and only individually selected reusable approvals carry `metadata.approval_scope=conversation` in the existing `resume_responses` payload. No reusable approval is saved by ClientStack. MissionBay stores the authenticated conversation/tool fingerprint record in its existing `IStateStore` with a 90-day TTL and revokes it on supported conversation deletion. Chat-scoped consent does not bypass current native authorization, tool-input validation or mutation commit guards. All visible UI labels use the module-owned translation catalogs. Deployment storage, backup deletion, and consent scope for anonymous host deployments require verification by the host operator.


The ModularGrid zone and footer changes are presentation-only. The shared ActionStatusPlugin moves existing attached action output elements
without copying or persisting their content. It restores the element on grid
destruction. Configuration and StateStore use this contribution.
No new network calls, storage, recipients or data retention are introduced.

### ModularGrid presentation update

ModularGrid filter captions and host layout isolation: the shared search/filter plugins render visible captions in the controls and keep accessible names; native dates and single-input custom controls retain their values and handlers inside a shared field frame. No additional persistence, data collection, storage keys or recipients are introduced. The existing adapter, state and authorization boundaries are unchanged.


### Administrative grid layout refinement

The standard administrative table class and shared menu styling change presentation only. Header sort-menu ordering does not add data sources, persistence or recipients.

The existing storage plugins now persist only column keys and user-editable layout preferences (order, width, visibility, pinning) for the `columns` section. Previously stored definition metadata is ignored on restore and replaced by the next ordinary save. No additional storage key, retention mechanism or recipient is introduced.

The compact Bootstrap SVG controls and grouped header menus use bundled local icon paths. They introduce no network requests, external icon providers, telemetry or new storage. Individual text clearing uses the existing search/filter commands and cancels pending updates for the affected field. The administrative table viewport changes only presentation.

### Grid data presentation

The sticky-header shadow, viewport-bounded floating menus, compact row actions and shared cell/status renderers change presentation only. Icons use bundled Bootstrap SVG paths; no external requests, new storage, recipients or additional data collection are introduced.

### StateStore list and live log view

The authorized StateStore list transfers only the selected page of metadata and bounded value previews, including the raw preview. Filtering and sorting occur in the existing database. Opening an individual record still retrieves its complete value. No storage or retention policy changes.

The authorized system-log view reads the existing scoped log tail (normally 100 entries) on initial load and periodically after completion of each request. It temporarily holds that snapshot and optional existing database record identities in grid memory. The search text is applied locally. The same authorization is checked on each server request; HTTP 401/403 clears the displayed snapshot and stops polling. Polling can be paused, is suspended in hidden documents, and stops on grid destruction. No new browser persistence, recipient, external service or log retention is introduced. Host request logging and the active logger's own retention remain host responsibilities.

The Jobs administration grid retains job identifiers, configured/default priority and activation information in the existing browser instance while the authorized page is open. Inline controls use the same existing POST actions and CSRF token; no new recipient, browser persistence, configuration store or job history is introduced. Errors leave the last confirmed values visible; permission withdrawal is rechecked through the existing list request. The tab lifecycle cancels pending client requests and destroys the grid. An aborted client request does not imply rollback of a server write that already completed.

The log and jobs GET links now retain the host transport action by resolving the existing domain action at link generation. This does not change the returned data, access checks, nonce/CSRF handling, recipients, storage, deletion or retention. The same host request logging applies.

### BASE3 Features grid and record editor

The authorized list includes feature identifiers, labels, descriptions, permissions and direct audience summaries (including native user and role IDs, role labels and group/criterion identifiers). Full criterion configuration and expressions are retrieved in the existing editor only for the selected feature; the user lookup remains the existing authorized, bounded search. Editing uses the existing host administration service, session CSRF token and server-side access checks, including a post-save check. No new browser persistence, recipients or stored datasets are introduced. HTML responses are private and not cacheable; the client clears the list on a denied request and destroys the grid and editor on tab unload. Aborting a request is not a rollback of a committed write. Existing host retention and removal rules remain applicable. The existing catalog-wide replacement operation is retained; this does not add atomic concurrent editing guarantees.

### BASE3 Groups grid

The authorized group inventory contains names, descriptions, code/managed origin, editability, the presence of fixed criteria, editable membership summaries (native IDs, role labels and criterion identifiers), and fallback status. Complete fixed and editable expressions are rendered in the selected group's authorized dialog, not in the grid's data projection. Creation, membership changes, fallback selection and removal use the existing host-owned group service and CSRF-protected same-origin HTML requests. No new recipients, browser persistence, identity store or membership evaluator are introduced. Responses use private no-store caching; denied responses clear the displayed list and close the editor. Unload aborts outstanding requests and destroys the grid and editor. The host's persistence, reference checks, retention and deletion rules remain authoritative. A committed server write cannot be undone by aborting its request; the full-catalog replacement contract has no new cross-request concurrency guarantee.

## Administration grid presentation

The toolbar and record-icon standardization does not introduce new data fields, persistence, browser storage, recipients or access grants. Configuration and StateStore still use their existing authorized reload/list operations; group and feature changes remain subject to the existing host administration boundary.

### Grid selection and export

Selection IDs remain in the existing grid instance state; no new browser persistence is enabled. The shared export UI delegates data retrieval, authorization, serialization and transfer to the owning application. The framed selection status and inner action buttons, grouped row menu and accessible selection labels do not add a data recipient or server-side storage. Non-record summary rows can be excluded from selection by the consuming owner. Actual clipboard and download retention is controlled by the client and domain owner.

## ModularGrid control appearance

The shared neutral button/select palette and inline placement of the export
control are presentation-only. They introduce no additional processing,
persistence, export scope, recipient, or network request.

The lighter native select and button palette, vertical grid spacing and Export
popup positioning are presentation-only. Native platform controls and the
existing dropdown owner are retained; processing and access scopes are unchanged.

Grid visibility hardening is presentation-only. It preserves the existing
selection state, export operations and authorized data flow. No additional
data processing, network requests, recipients, persistence or access grants.

## Mailing integration

The shared audience editor renders native identities and policy configuration in the authorized administrative browser session; user search uses existing CSRF-protected endpoint. No new browser storage.

The standalone audience editor and its single-user presentation continue to use the same scoped, on-demand user lookup and canonical form fields. The schemaform presentation and audience visibility changes do not introduce new storage or network endpoints.

The shared SchemaForm checkbox list processes existing enumerated configuration values only in the current form. It sends them through the consumer's existing form action and introduces no browser storage, new endpoint, tracking or additional recipient.

The relocated AudienceEditor reads native role/group labels through the existing
IUsermanager, and uses the existing criterion discovery and form rows. No native
membership is altered and no new data is stored or transferred. Host-authorized
displays continue to protect the role catalog, user search, audience values and
write operations. Retention and deletion remain with the host settings backend.

## ModularChatbot workspace transfers

The optional panel sends files selected by the user, either through its picker
or by dropping them on the enabled chat surface, to the same configured same-origin
host endpoint and displays scoped artifact names/links and operation status.
The upload progress display uses temporary browser request-body byte counts,
the selected file name and its position in the selection. The server-processing
indicator remains active until the same authenticated host returns its result.
Neither progress nor file metadata is sent to another recipient, retained in
browser storage, or separately logged. Destroying the chat instance aborts the browser
request; this does not guarantee reversal of a host/provider operation already
committed. The existing server retention and authorization remain unchanged.
Non-file drags do not send data. The visual drag layer is non-interactive and
does not collect any data. The shared drop gesture does not change the recipient,
upload protocol, authorization, retention or skill installation consent. No
remote provider secrets, persistent browser storage or direct provider URLs are
introduced. The existing browser conversation lifecycle clears the list when
switching chats. A user must explicitly confirm skill installation. Host and
remote processing/retention are documented by Chatbot and MissionBay.

The dropdown also lists authorized input paths, names, sizes and revision
tokens and offers explicit input-file downloads. The browser uses reversible
base64url representation of the exact ETag in download URLs and mutation
fields; it does not encrypt the token, change the recipient or grant access.
Values are held only in
the active chat DOM and cleared on hydrated conversation changes. Links
use the host endpoint and can appear in browser history; they contain no
provider credentials and never replace fresh server authorization.
Unpublished work/output files remain excluded. No new browser storage,
recipient or retention period is introduced.

Published artifact cards in assistant messages reuse the authorized workspace
listing and current conversation identity. They show the provider-supplied file
name and size for a matching immutable revision. The frontend does not fetch
archive contents to classify cards, persist additional state, expose credentials
or contact a new recipient. Skill package naming is a presentation convention;
the existing confirmed installation operation retains its catalog revision,
permission and provider archive validation checks. Listing and installation
failures do not add a new data store or extend provider retention.


### Complete diagnostic findings

Source diagnostics retain all categorized findings in the diagnostic result, and the full diagnostic message. Only the ClientStack presentation preview is shortened; the JSON report retains the complete message. Findings must exclude personal data, secrets and sensitive content. The authorized diagnostics response and user-initiated JSON clipboard export include these findings; no new persistent storage or external recipient is introduced.

Input-file deletion is an explicit user-confirmed same-origin operation. The
browser sends only the existing conversation ID, canonical input path and
listed ETag to its configured host, not credentials or file bytes. On confirmed
success the input listing is refreshed from its first page; a stale revision,
permission denial or failure does not display a successful deletion. The
frontend does not retain extra state or call the provider directly. The host
and provider own actual file deletion and any remaining retention obligations;
previously processed contents and derived files are not erased by this button.


## Chatbot program activity labels

The existing authenticated turn event stream can contain a short model-generated activity description with task information and measured counts. The renderer displays it as plain text in the current turn; it does not create an additional persistent store, external recipient or telemetry channel. The server-side existing tool audit and retention rules continue to apply.

## Settings navigation labels

Only the two settings navigation labels change. No identities, grants, user data processing or retention are modified.

Native resource rights are unavailable without an explicitly composed host
`IAuthorizationAdministrationService`. The tab is hidden and direct requests
are denied before accessing grants or subject metadata. This does not add
data collection, storage or a new recipient.
