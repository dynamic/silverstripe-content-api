# Changelog

All notable changes to this project are documented here. Format loosely follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [2.10.0] - 2026-12-21

Three features and two fixes since 2.9.0. **Behavior changes** are called out in their
entries; the main ones are listed in the release notes.

### Added
- **(#286)** `UNKNOWN_FIELD` and `READONLY_FIELD` details from `WriteApplicator` now include the
  record's `class`, so a client can resolve that class's writable fields instead of guessing from
  the field name. The lenient `UNKNOWN_FIELD` warning is covered by tests. The `extraFields`
  `UNKNOWN_FIELD` entry carries no class.
- **(#288)** `GET schema` / `GET schema/site` now report `moduleVersion` (Composer's version of
  the installed module, `null` when Composer cannot report it) and `specVersion` (the top-level
  `version` of the shipped `schema/endpoints.json`). A consumer that pins its own copy of the
  spec can now tell which module build and which spec revision a site runs, instead of
  discovering an older site as a bare 404 on a newer call.
- **(#121)** `$ID` on the `records/` routes accepts `path:<url-path>`, so a caller that knows a
  page's URL but not its id can address it directly instead of searching for the record first:
  `GET records/Page/path:about`, `PATCH records/Page/path:about%2Four-team`,
  `POST records/Page/path:about/publish`. Resolution goes through `SiteTree::get_by_link()` — the
  framework's own URL-segment walk — so no new resolution logic or permission surface is
  introduced. `_stage=draft|live` selects the stage for `GET records/$ClassRef/$ID` exactly as it
  already did for a numeric id; the `PATCH`, stage-action and `parity` routes resolve the path
  against draft, which is where they already resolve everything else — `_stage` is not a way to
  address a live page in order to write to it. Scoped to `SiteTree` (`400 PAYLOAD_INVALID` on any
  other class, which also covers
  `GET assets/$ID`, since a URL path means nothing for an arbitrary `DataObject`); the path is
  percent-decoded like `ext:`, which is what turns the route's single `%2F`-encoded segment back
  into a nested path. Two deliberate edges: the resolved page's **own full path must equal the one
  asked for**, because `get_by_link()`'s unique-`URLSegment` fallback (and `nested_urls` off)
  otherwise hand back a different page — affordable for a router, which sends the leftovers to a
  controller action, not for an id that also addresses `PATCH`, `publish` and `archive`. A nested
  page is therefore addressable only by its full path (with `nested_urls` on, the default — with it
  off a page's full path is its bare segment, so `path:our-team` is the form that resolves), and
  `path:our-team/not-a-child` is `404`
  rather than silently resolving `about/our-team`. And an **empty path is refused** (`path:` and `path:%2F` are `400`) rather
  than resolving `/` through `get_by_link('')`, so no route taking an `$ID` can silently write to
  the front page; the home page is reached by its own segment (`path:home`), which
  `RelativeLink()` reports as the site root and `fullLink()` restores. `BatchProcessor` keeps its
  own numeric-or-`ext:` resolution, so a `POST batch` op's `id` does not gain `path:`, and
  `pages/$ID/convert` / `apply-template` stay numeric. One limitation is inherited from
  `get_by_link()` rather than chosen here: with the non-default
  `URLSegmentFilter.default_allow_multibyte` on, segments are stored percent-encoded and only the
  root segment is re-encoded before matching, so a **nested non-ASCII path misses** (`path:käse`
  resolves, `path:about%2Füber` does not, in either spelling). The default config transliterates
  segments to ASCII and is unaffected. Documented in
  [docs/en/05_endpoint-reference.md](docs/en/05_endpoint-reference.md) ("Addressing one record
  (`$ID`)") and cross-referenced from the external-ids section of
  [docs/en/06_write-payloads.md](docs/en/06_write-payloads.md);
  [schema/endpoints.json](schema/endpoints.json) (bumped to v1.20) describes `path:` on the four
  `records/` tools that take an `$ID`, so an MCP client's tool description advertises it — and
  tells that caller to pass the path **un-encoded**, which is the opposite of what a direct HTTP
  caller needs: the MCP client percent-encodes the `id` argument itself, so a pre-emptive `%2F`
  arrives double-encoded, decodes back to a literal `about%2Four-team`, and 404s. The bundled copy
  in the MCP server repo is a separate release step.

### Fixed
- **(#196)** Documented `content_batch`'s scope for attaching a **newly created** element to a
  page's `ElementalArea`. The capability itself was never missing — a batch `create` op can set
  `fields.ParentID` to the area's id directly (placement-checked, `422
  ELEMENT_NOT_ALLOWED_ON_PAGE` when the page disallows the type) — but nothing in the tool
  description or docs said so, so two agents on one client build independently fell back to
  `content_compose_page` the hard way. `content_batch`'s description in
  [schema/endpoints.json](schema/endpoints.json) (bumped to v1.19) now states the
  `fields.ParentID` path, that `relations: {"Parent": ...}` is rejected because `relations` is
  has_many/many_many only (#191), and that the write only lands when the class makes
  `ParentID`/`Parent` client-writable: a project listing either in `api_protected_fields`
  (#233) or running an `api_writable_fields` allowlist without them rejects the client write
  with `422 READONLY_FIELD` — remove them from the denylist or (allowlist classes only) add
  `ParentID` to `api_writable_fields`; `content_compose_page`'s trusted server-derived
  `ParentID` bypasses both checks regardless.
  [docs/en/07_batch-operations.md](docs/en/07_batch-operations.md) gained an "Attaching a new
  element to a page" section covering the same, with the two failure modes and their error
  codes. Docs/schema-description only; no behavior change.
- **(#100)** `ElementPlacementPolicy` had no effect on the colymba `/api` generic write
  surface. `POST /api/$Model` / `PUT /api/$Model/{id}` never route through `RecordWriter`, so an
  element class exposed with write verbs and no `api_writable_fields` could be created on, or
  moved between, any `ElementalArea` past the owning page's `allowed_elements`/
  `disallowed_elements` — a side door around the CMS's "add element" picker and around #64.
  `WriteGuardExtension::onBeforeDeserialize()` now refuses such a payload with
  `422 ELEMENT_NOT_ALLOWED_ON_PAGE` — the module's standard JSON error envelope, so callers can
  branch on `error.code` as [docs/en/12_error-codes.md](docs/en/12_error-codes.md) tells them to —
  before colymba applies anything, so a rejected create leaves no record. The target is read from
  both `ParentID` and the bare `Parent` relation name (colymba maps either to the FK), the check
  passes the relation name to the shared `WriteApplicator::isFieldWritable()` so it agrees with
  `onBeforeWrite()`'s revert decision, and the target area and its owner page are read on DRAFT.
  **Behavior change:** colymba `POST`/`PUT`
  clients that used to get `200` for a placement the target page disallows now get `422`.
  Attaching an existing element through `ElementalArea.Elements` is now closed on the
  `/content-api/v1` write path (#101); the colymba `/api` relation-attach path remains open (#64).
  See [docs/en/08_page-compositions.md](docs/en/08_page-compositions.md) and
  [docs/en/12_error-codes.md](docs/en/12_error-codes.md).
- **(#101)** Attaching an existing element through an `ElementalArea`'s own `Elements` has_many
  (`api_writable_relations`) bypassed `ElementPlacementPolicy` (#64): `RecordWriter::
  assertElementPlacementAllowed()` only runs when a `BaseElement`'s own `ParentID` is written,
  and `WriteApplicator::applyRelations()` attaches the related record directly without calling
  back into `RecordWriter::write()` for it. `applyRelations()` pass 1 now runs the same
  `ElementPlacementPolicy::isAllowedOnPage()` check per attached item, before any list is
  mutated — so a refusal on a later item cannot leave earlier items attached. Only `add`/`set`
  are checked (`remove` detaches, and `set`'s existing children are already placed), and an item
  already in the area is skipped (the GET-then-`set` round trip is not a placement change).
  **Behavior change:** a batch `update`, an upsert, or a `PATCH records/$ClassRef/$ID` that
  relation-attaches an element the owning page disallows used to return `updated` and reparent
  the element; it now returns `ELEMENT_NOT_ALLOWED_ON_PAGE` and leaves the element where it was.
  The colymba `PUT /api/ElementalArea/{id}` `Elements`-array path is still open and is tracked
  separately.
  See [docs/en/08_page-compositions.md](docs/en/08_page-compositions.md) and
  [docs/en/12_error-codes.md](docs/en/12_error-codes.md).

## [2.9.0] - 2026-10-18

The 2026-10 security/correctness audit (epic #133: #221/#222, #225-#246, #231, #232), plus
#207 and #277, all landed on branch `1` first (`1.15.0`). **Behavior changes** are called out in their
entries; the main ones are listed in the release notes.

### Added
- **(#232)** `PATCH records/$ClassRef/$ID` with `{"fields": {...}, "publish": "none|single"}`:
  a single-record field update that needs `CONTENT_API_ACCESS` only and is not behind the
  population gate, so it works on a live site. Same checks as a batch `update` op (class verb on
  the record's own class, `canEdit()`, write policy and allowlist, `action` for `publish:
  single`); no creates or relations. It is **open on live by default**:
  `RecordUpdateHandler.disabled_environments` closes it per environment (`403 ENV_FORBIDDEN`,
  `details[0].config` names the key), and `GET schema/site` reports `recordUpdateEnabled`. See
  docs/en/04_security-model.md#live-writes-patch-recordsclassrefid for what it can reach. New
  `content_records_update` tool in `schema/endpoints.json`.
  Landed on branch `1` first (unreleased), merged up here.
- **(#231)** Opt-in grant roots for `ContentApiGrantExtension`: `grant_roots` names ancestors
  (e.g. `SiteTree`, `BaseElement`) whose undeclared subclasses are granted the verbs they inherit;
  `grant_exclude` (shipping with `ErrorPage`, `RedirectorPage`, `VirtualPage`, `UserDefinedForm`)
  takes classes back out. A class's own declaration (an explicit deny included) still wins, the
  inherited value never comes from an extension or discovery, and with no roots nothing
  changes. New `ClassRegistry::grantVerbs()`; `CheckGrantExtensionReachability` reports the
  roots and exclusions and checks inherited grants. See docs/en/04_security-model.md#grant-roots-opt-in.
  Landed on branch `1` first (unreleased), merged up here.
- **(#207)** Opt-in structured server-side request log (`Dynamic\ContentApi\Logging\RequestLogger`):
  one `info` entry per `content-api/v1` request (endpoint, method, `ClassRef`/action, HTTP status,
  error code, duration, response byte size, authenticated member ID). Off everywhere by default;
  `enabled_environments` config (widen-only via project YAML, per #199) plus a force-ON-only
  `SS_CONTENT_API_REQUEST_LOG` override. A partially-failed `POST batch` carries its `opFailures`
  count even though the wire response is a plain 200 — a status-only log would otherwise record
  that case as a clean success, the exact "200 but silently wrong" defect class this audit's other
  fixes address at the code level. Colymba's generic `/api` surface and a route matching no
  `$url_handlers` pattern are both outside this hook's coverage — see
  docs/en/14_architecture.md#request-lifecycle. Also the missing piece for
  `silverstripe-content-api-mcp#25`'s open success criterion (a server-side way to verify a real
  restructure session ran through MCP tools).
  Landed on branch `1` first (unreleased), merged up here.

### Security
- **(#227, #229, #235)** Composition and asset write paths now check the verb for what they do to
  each record, at both the class and record level (new `PermissionPolicy::authorize()`). See
  docs/en/04_security-model.md#composition-and-asset-paths for the full table.
  - Composition `prune` needs `delete` on every archived element plus `canDelete()`. All
    candidates are checked before any is archived.
  - A match-only composition (no `page.fields`) needs the page class `update` verb.
    `createIfMissing` needs the page class `create` verb. A `parentId` must exist (`404
    NOT_FOUND` otherwise) and reaches `canCreate()`'s context as `Parent`.
  - `POST assets` and composition `assets[]` share one authorization
    (`AssetService::authorizeIngest()`). A new file needs `create` plus `canCreate()` with its
    folder as `Parent` (and `Folder::canCreate()` for a missing folder). `overwrite` needs
    `update` plus `canEdit()` on the existing file, found on the draft stage. `skip` needs
    `read`. Publishing needs `action`.

  **Behavior changes:**
  - An asset upload that does not send `publish`, on a class without `action`, is now written
    draft-only with an `ACTION_VERB_MISSING` warning in `data.warnings`; it used to publish. An
    explicit `"publish": true` without `action` is `403 FORBIDDEN_CLASS`.
  - A composition `assets[]` entry without its own `publish` now follows the composition: it is
    draft-only under `publish: "none"` (it used to publish).
  - Composition asset ingest, `overwrite` and `prune` now need the verbs above, where they
    previously needed none of them.
  Landed on branch `1` first (unreleased), merged up here.
- **(#239)** An asset `publish` value is parsed strictly, in JSON and multipart alike: the string
  `"false"` no longer reads as true, and anything other than a boolean, `1`/`0` or
  `"true"`/`"false"`/`"1"`/`"0"` is `400 PAYLOAD_INVALID`.
  Landed on branch `1` first (unreleased), merged up here.
- **(#226)** Publish mode `recursive` (`POST records/$Class/$ID/publish` and a payload `publish`
  key) now checks every `$owns`-reachable record `publishRecursive()` will publish: each needs
  the class `action` verb and the record check, the same walk and gate `owns` mode applies. It
  previously published owned drafts of classes the caller had no verb on. All are checked
  before anything is published. An owned record whose draft and live already match is skipped,
  since `publishRecursive()` leaves it untouched. **Behavior change:** a recursive publish
  reaching a changed owned record of a class without `action` (a draft-only image on a
  read/create-only `File`, say) is now `403`. The walk reads the draft stage, so an owned
  record that exists only on Live (deleted from draft) and that `publishRecursive()` removes
  from Live is not checked.
  Landed on branch `1` first (unreleased), merged up here.
- **(#235)** Publish and unpublish now honour a model's `canPublish()`/`canUnpublish()` (new
  `PermissionPolicy::checkStageAccess()`), falling back to `canEdit()` without them. This applies
  to:
  - the root of every publish mode;
  - every record a `subtree`/`owns`/`recursive`/relation cascade reaches;
  - every unpublish;
  - any delete that takes a record off Live: batch `delete` in `unpublish` mode, and
    `archive`/`hard` on a published record (the CMS's `canArchive()` asks `canUnpublish()`
    too);
  - asset publishes of an existing file.

  **Behavior change:** a class or extension that allows edit but denies publish or unpublish now
  gets `403 FORBIDDEN_RECORD` for those operations. `ContentApiGrantExtension` defines no
  `canPublish()`, so service accounts it covers publish on its `canEdit()` grant. The exception
  is a model that overrides `canPublish()` directly without `extendedCan()`, where the model's
  own rule now applies.
  Landed on branch `1` first (unreleased), merged up here.

- **(#228)** Changing a page's class (`POST pages/$ID/convert` and a composition's
  `page.convertTo`) needs a new bare `convert` verb in `api_access` on both the page's current
  class and the target class, in addition to `update` (and `action` when publishing). It was
  previously allowed between any two classes granting `update`. `api_access: true` includes
  `convert`; a CSV list must name it (`'GET,POST,PUT,action,convert'`). **Behavior change:**
  projects that convert pages must add `convert` to the classes involved.
  Landed on branch `1` first (unreleased), merged up here.
- **(#235)** `apply-template` needs the page class `update` verb (not just `canEdit()`),
  `canView()` on the template, and the `create` verb plus `canCreate()` on every class the apply
  will create: each template element's class and every child class `duplicate()` cascades to.
  All are checked before anything is written.
  Landed on branch `1` first (unreleased), merged up here.
- **(#235)** Relation writes authorize the far side, before any list changes: a has_many item,
  and every existing child a has_many `set` clears, needs the `update` verb plus `canEdit()`
  (its foreign key is written); a many_many item needs `read` plus `canView()`. They previously
  checked only the owning record. **Behavior change:** projects writing has_many relations need
  `update` on the child class.
  Landed on branch `1` first (unreleased), merged up here.

- **(#225)** HTML-typed field writes (`DBHTMLText`/`DBHTMLVarchar`) are sanitised with
  `HTMLEditorSanitiser` and the `cms` editor config's rules, on the module's pipeline and on
  colymba's `/api`, so an API write stores what a CMS save would. Any token with `update` on a
  class with an HTML field could previously put script into a page that renders it raw.
  **Behavior change:** markup outside the editor rules is stripped, exactly as a CMS save strips
  it. Beyond `<script>` and `on*` attributes, that includes, under the stock `cms` rules: empty
  `<i>`/`<span>`/`<div>` (icon and clearfix markup), HTML5 elements such as `<section>`,
  `<figure>`, `<picture>`, `<svg>`, `<video>` and `<button>` (unwrapped), and attributes such as
  `data-*`, `srcset` and `loading`. A module write that lost markup carries a new
  `VALUE_SANITISED` warning. New config `WriteApplicator.sanitise_html` (default `true`) turns
  sanitising off, as does the CMS's own `HTMLEditorField.sanitise_server_side: false`;
  `html_editor_config` (default `cms`) picks the editor config whose rules apply, and one with no
  usable rules refuses the write (`500 SERVER_ERROR`) rather than storing raw or stripped HTML.
  Landed on branch `1` first (unreleased), merged up here.
- **(#230)** colymba's `/api` writes drop any payload key that isn't a schema name for the class
  (a DB column, a has_one or its `ID`/`Class`/`Relation` column, a many relation,
  `ManyManyExtraFields`). colymba assigns every key with `$model->{$key} = $value`, which runs a
  matching `set{Key}()` setter even for a non-field key (`File::setFilename()` re-parenting a
  file, `Versioned::setMigratingVersion()`). Dropped keys are logged at notice level.
  Landed on branch `1` first (unreleased), merged up here.
- **(#235)** colymba's own relation write (`removeAll()` then `add()` per id) now authorizes
  the far side like the module pipeline: `update` + `canEdit()` on every has_many item and every
  existing child it clears, `read` + `canView()` on every many_many item. A refusal is `403`.
  Landed on branch `1` first (unreleased), merged up here.
- **(#237)** colymba's unauthenticated `api/auth/logout` and `api/auth/lostPassword` are off by
  default; `login` stays on. `ColymbaAuthHardening.auth_actions` (a string-keyed map project
  YAML can flip) is applied to colymba's `allowed_actions` by a new module `_config.php`. The
  `?token=` query-var fallback on `/api` is closed by renaming `TokenAuthenticator.tokenQueryVar`.
  **Behavior change:** `logout`/`lostPassword` callers get `403`, and `/api` clients passing
  `?token=` must send the `X-Silverstripe-Apitoken` header (or set `tokenQueryVar: token`).
  Landed on branch `1` first (unreleased), merged up here.

- **(#236)** Read-side exposure closed on `/content-api/v1`:
  - A subclass that explicitly denies or narrows its ancestor's verbs stays denied when its row
    is reached through the ancestor's ref. Reads, list rows (and `meta.total`), stage actions
    (including the forced-unpublish `delete` check), parity and upsert-to-existing all check
    the record's own class. Asset endpoints resolve the nearest class that *declares* access,
    so an explicitly denied `Image` is no longer governed by `File`'s grant.
  - List filters and sorts accept only columns a response can show (`api_fields`, emitted
    has_one FKs, `ID`, the external-id column, minus `hidden_fields`). A withheld column used to
    leak its value through which rows matched.
  - `GET schema/$ClassRef` refuses a mapped class with no verbs (`403 FORBIDDEN_CLASS`) instead
    of serving its full field inventory.
  - Every response carries `Cache-Control: no-cache, no-store, must-revalidate, private`.

  **Behavior change:** ancestor-ref reads and actions on explicitly denied subclass rows return
  `403` and list totals drop; filtering or sorting on a never-emitted column returns `422`
  (`ClassName`, `ID` and the external-id column stay filterable). A project that set
  `Image: api_access: false` meaning "no opinion, use File's" must remove the key instead: an
  explicit `false` on an asset class is now a deny.
  Landed on branch `1` first (unreleased), merged up here.

### Changed
- **(#238)** Partial-failure atomicity:
  - A batch op's failure is always that op's own result. An unsettable value (unparseable
    Date/Datetime, an array on a scalar column) is `422 INVALID_VALUE`, and any other exception is
    a per-op `SERVER_ERROR`. Either used to escape as a `500` that dropped every result and left
    earlier non-atomic ops committed.
  - Archive, unpublish and non-versioned delete (batch `delete` op and the `archive` action) run
    in a transaction, so a hook that throws mid-archive no longer leaves a record unpublished but
    still on draft.
  - `subtree` and `owns` publish cascades run in one transaction for every caller, so a hook
    failing on target N no longer leaves targets 1..N-1 live.
  - Composition assets are ingested draft-only and published after the composition's
    transaction commits. A later failure no longer deletes an overwritten file's previously
    published bytes from the asset store. A post-commit publish that fails is a warning on that
    asset (and it is left out of `published`), not a 500 over a committed composition.
    Overwriting a never-published file is still destructive on failure; see docs 08.
  Landed on branch `1` first (unreleased), merged up here.
- **(#238)** `POST pages/$ID/convert` runs the class change and the publish in one transaction.
  A refused publish now rolls the conversion back (`(convert rolled back)` in the message)
  instead of leaving the draft converted behind a 403. A publishing convert reports what it
  published in `meta.published`.
  Landed on branch `1` first (unreleased), merged up here.
- **(#241)** A `publish: "recursive"` composition response carries `published`: every record the
  publish touched (`publishSingle()` targets, unchanged ones included), the page last. The publish covers the page's whole `$owns` tree, which can
  include drafts the request did not write. The docs now say so.
  Landed on branch `1` first (unreleased), merged up here.
- **(#241)** Composition `prune` reaches element children. For each relation an element entry
  names under `children`, attached children the request did not write are archived (deleted if
  unversioned), need `delete` plus `canDelete()`, and are reported in `pruned` with `relation`
  and `element`. An empty list removes every child under the relation. **BC:** a prune-enabled
  composition that sends a partial `children` list now removes the omitted children; a relation
  left out of `children` is untouched. Every `children` key must be a has_many of the element,
  even with an empty list (`422 UNKNOWN_RELATION`); an empty list under any other name used to
  be ignored. Children have
  no ordering default; the docs now say so.
  Landed on branch `1` first (unreleased), merged up here.
- **(#241)** A stuck `$ref` queue reports `UNRESOLVED_REF` whenever a wanted alias is declared
  by no stuck element, and `CIRCULAR_REF` only when every wanted alias is (a cycle, including a
  self-reference). It used to pick the code by counting stuck entries. Both stay 422.
  Landed on branch `1` first (unreleased), merged up here.

### Fixed
- **(#277)** `local-ci --strict` is green with PHPStan and `dev/build` as gates:
  - `phpstan-bootstrap.php` stops PHPStan with one actionable error when `cambis/silverstan`
    isn't loaded (a `composer install --no-plugins` skips the `phpstan/extension-installer`
    plugin that loads it), instead of reporting 55 SilverStripe config properties and extension
    members as errors.
  - `tests/bootstrap.php` (now the `phpunit.xml.dist` bootstrap) drops the config cache the test
    and live kernels share before the suite boots, so a live `dev/build` run first no longer
    leaves a config without the TestOnly stubs (dozens of failures). It also finds the CMS
    bootstrap in a `vendor/` checkout. Docs 15's host command now passes `-c` with the module's
    config, which is what loads it (on branch `2`, keep `SS_PHPUNIT_FLUSH=1` with it).
  - `testAnUnknownEditorConfigNeverStoresScript` reads from the framework whether an unknown
    editor config has element rules (later SS 5.x and SS6 give it the defaults) and pins the
    matching outcome.
  Landed on branch `1` first (unreleased), merged up here.
- **(#245)** Setup and tooling:
  - The install recipe (README, docs 00) adds the module's own VCS entry; it is not on
    Packagist.
  - The request log and the population-gate warning go to `Psr\Log\LoggerInterface`, which
    ships with no handler; docs 02 gains a Logging section with a handler snippet, and the
    module reports a handler-less logger once per process through `error_log()`.
  - `GenerateContentApiExposure` no longer suggests the external-id column, `TopPage`,
    `TopPageLocale`, `HasBrokenFile`, `HasBrokenLink`, `ReportClass` or
    framework-maintained relations (`LinkTracking`, `FileTracking`, `BackLinks`,
    `VirtualPages`, `Editor*`/`Viewer*`) as writable (new `ExposureScaffolder.excluded_fields`/
    `excluded_relations`). Regenerated files lose those entries.
  - `CheckGrantExtensionReachability` follows `parent::canX()` delegation when the class
    declares a verb `canX()` grants, so a project that exposes `ElementalArea` with `update`
    no longer sees it reported as unreachable.
  - `CheckGrantExtensionReachability` follows `parent::canX()` delegation, so `ElementalArea`
    is no longer reported as unreachable.
  Landed on branch `1` first (unreleased), merged up here.
- **(#244)** Read paths:
  - `GET records/$ClassRef` on the draft stage primes the version-number cache, so its query
    count no longer grows with the rows it visits.
  - `limit` must be a positive integer and `offset` a non-negative one (`400 PAYLOAD_INVALID`
    otherwise; `limit` is still capped at `max_limit`). An empty filter value (`Title=`) matches
    an empty or `NULL` text field instead of being ignored; on any other field, or an unknown
    one, it is now a 400/422 like a non-empty value. `GET fingerprint`'s `includeIds` must be
    `1`/`0`/`true`/`false`.
  - `GET fingerprint`: related rows and violations report the row's own class; tied related rows
    sort on every emitted field; `externalId` comes from the configured external-id column;
    visibility is decided on the draft stage.

  **Behavior change:** `limit=0` and non-numeric or negative paging values are now a 400, and an
  empty filter value now filters. Fingerprint output changes once for sites with related
  subclasses, tied related rows or a custom external-id column.
  Landed on branch `1` first (unreleased), merged up here.
- **(#243)** Spec and docs match the code:
  - Branch `2` only: the exposure task's hint and docs 00/15 use `sake db:build --flush`
    instead of the SS5 `dev/build flush=1`, and `scripts/check-doc-drift.sh` now flags the old
    form.
  - `schema/endpoints.json` (now `v1.18`): has_one guidance moves from `relations` (which rejects
    has_one names) to `fields`; `relations` describes its real `{mode, items}` contract; the
    `genericCrud` note says an `/api` write lands on the request's stage, usually LIVE; the
    composition `page` gains `elementsRelation`.
  - Docs 04/10: a page under a draft-changed parent is unreadable on draft without
    `VIEW_DRAFT_CONTENT` unless the grant extension answers for its own class, i.e. the class declares its own `read`
    access (now pinned by a test).
  - Docs 12: one warning-code table (seven codes, where each appears); `METHOD_NOT_ALLOWED` is
    marked reserved, since a wrong verb gets a non-JSON 404 outside the envelope. Composition
    children now report their write warnings (`elements[].children[].warnings`), which were
    dropped.
  - Docs 02 gains `AssetService`, `FingerprintService`, `OwnedTreeWalker` and `ParityHandler`
    sections; `summary.skipped` is documented as always `0`; the page actions' population gate,
    `schema/site` and the stage-action `mode` body are in 05; no doc names a single-record write
    endpoint that doesn't exist.
  Landed on branch `1` first (unreleased), merged up here.
- **(#242)** Link payloads are part of their owner's write:
  - The link is written to draft only and published with its owner, by any publish of the
    owner. A `"publish": "none"` edit to a link on a published record no longer goes live at
    once.
  - Links carry Owner fields (`OwnerClass`, `OwnerRelation`, `OwnerID`), so linkfield's
    permission checks defer to the owner and non-admin CMS editors can edit them.
  - The link write runs inside the operation's transaction, so a failed non-atomic batch op no
    longer leaves a live orphan link. When the owner publishes, a link replaced by a type change
    is archived.
  - In a publish cascade an owned link is gated on its owner's class `action` verb instead of
    the `Link` class's (checked even for an owner the cascade finds unchanged), plus its own
    `canPublish()`. A replaced link another record still points at (a duplicated owner's copy)
    is never archived. A page convert re-stamps its links' `OwnerClass`.

  **Behavior change:** a link edit made with `"publish": "none"` waits for the owner to be
  published.
  Landed on branch `1` first (unreleased), merged up here.
- **(#240, #246)** Asset uploads match, identify and report files the way SilverStripe stores them:
  - The existing-file lookup uses the stored path (folder and file name filters, or an existing
    folder's stored name), so re-uploading a name the filters rewrite finds the file instead of
    creating a `-v2` sibling.
  - An `externalId` held by a file at another path, or a path whose file has a different key,
    is `409 ASSET_CONFLICT` (the code previously had no thrower), not a second file with the key
    or a silent re-key. This covers every mode that writes a new file: `rename`, and `skip` with
    nothing at the path.
  - `url` is built without granting the request's session access, and a new `visibility` field
    says whether it is `public` or `protected`.
  - Opt-in `AssetService.verify_content_type` refuses image-extension uploads whose bytes don't
    sniff as an image (`422 VALIDATION_FAILED`).
  - Multipart uploads over PHP's limits are a new `413 PAYLOAD_TOO_LARGE` naming the limit, and
    other PHP upload errors have accurate messages, instead of "requires a file part".

  **Behavior change:** a renamed re-upload keeping its key, or a re-key of an existing file, is
  now a 409.
  Landed on branch `1` first (unreleased), merged up here.
- **(#240)** External ids identify exactly one record:
  - Every write that assigns one (`externalId` on create or update, and `fields.FixtureIdentifier`)
    refuses a key already held anywhere in the class tree that carries the column, with `409
    ALREADY_EXISTS` naming the holder. Previously an update or a `fields` write could give a
    second record the same key, after which every `ext:` lookup for it answered `409
    MULTIPLE_MATCHES`. This also covers re-composing an element's id under a different class
    (when the column is on a common ancestor such as `BaseElement`), which used to create a
    second element that prune never removed. Re-sending a record's existing key is always fine,
    and an empty key clears it.
  - A key containing `/`, `?`, `#` or a control character is `400 PAYLOAD_INVALID`.
  - `ext:` ids in the path are percent-decoded (`ext:home%20page`).
  - A composition `match.urlSegment` is normalised the way SiteTree stores it, so a re-run
    matches the page it created. A `createIfMissing` segment SiteTree would still rewrite
    (`admin` → `admin-2`) is `409 URLSEGMENT_COLLISION` instead of a new page on every run.

  **Behavior change:** re-key and backfill writes onto a key already in use now fail.
  Landed on branch `1` first (unreleased), merged up here.
- **(#239)** Silent successes on stage state:
  - `unpublish`, `archive` and batch `delete` of a record whose live row is a different class
    from its draft (a draft-only class conversion) refuse with a new `409 STAGE_CLASS_MISMATCH`.
    They used to answer 200 with the old-class page still live, and archive also deleted the
    draft row. A draft converted to an ancestor class is unaffected (Versioned finds that live
    row).
  - `POST records/$ClassRef/$ID/publish` with `{"mode": "none"}` is `400 PAYLOAD_INVALID`
    instead of a no-op answering `published`.
  - The `stage` block reads Versioned (`isOnDraft()`, `isModifiedOnDraft()`): a live-only
    record now reports `draft: false, modifiedOnDraft: false` instead of a hardcoded draft.
  - An unknown many_many `extraFields` key is `422 UNKNOWN_FIELD` under `strict` (a warning,
    and the key dropped, otherwise), instead of being dropped while the op reported `updated`.
    A through relation's join `ID` and foreign-key columns are never valid `extraFields` keys,
    so a client can no longer re-point a join row at a record it isn't authorized for.

  **Behavior change:** callers relying on any of those 2xx answers now get the error.
  Landed on branch `1` first (unreleased), merged up here.
- **(#235)** A has_one integer or `{"id": n}` must name an existing record (`404 NOT_FOUND`),
  as the `{"externalId"}` shape and has_many/many_many items already must; `0` still clears.
  A dangling foreign key used to be stored and reported as `updated`.
  Landed on branch `1` first (unreleased), merged up here.
- **(#246)** Asset `conflict: skip` is a true no-op, as documented. It no longer rewrites `title`
  or `externalId` on the existing record.
  Landed on branch `1` first (unreleased), merged up here.
- **(#233)** `POST compositions/page` can create new elements again when a project lists an
  element's parent link in `api_protected_fields` (`ParentID`/`Parent`, as the guarded-policy
  setup does to keep it off the client surfaces). Previously every new element failed with
  `READONLY_FIELD: Field "ParentID" is not writable`. A class's `api_protected_fields` now
  restricts client-supplied fields only. The trusted internal-fields channel (a composition
  element's server-derived `ParentID`, and its default `Sort`) is not blocked by it. The global
  `WriteApplicator.protected_fields` floor still applies to trusted writes. Client writes of a
  field listed in `api_protected_fields` are still blocked on every client surface (rejected by
  batch and compositions, reverted on colymba `/api`). `PermissionPolicy::buildCreateContext()`
  now prefers the trusted value over a client key for the same relation. Landed on branch `1`
  first (unreleased), merged up here.
- **(#234)** The test suite now passes in a standalone module checkout, not only inside a host
  project. `ContentApiTestCase::getRequiredExtensions()` applies the extensions 22 tests relied on
  a host's exposure YAML for (`ExternalIdentifierExtension` on `File`/`BaseElement`,
  `ContentApiGrantExtension` on `SiteTree`). Test-only change; no runtime behavior changes. Landed
  on branch `1` first (unreleased), merged up here.

## [2.8.0] - 2026-09-02

### Added
- **(#198)** A write to a `Versioned` class whose `api_access`/`content_api_access` grants
  `create`/`update` but not the bare `action` token now carries an `ACTION_VERB_MISSING` warning
  in the response — that combination reads as full CRUD but has no way to ever publish, leaving
  writes permanently draft-only with previously nothing anywhere saying so. Confirmed on two real
  projects. A non-versioned class, or a class already granting `action`, is unaffected. Landed on
  branch `1` first (1.14.0), merged up here.
- **(#197)** `CheckGrantExtensionReachabilityTask` gained a second diagnostic,
  `GrantExtensionReachabilityChecker::checkMissingGrantExtension()`: flags any class declaring its
  own `api_access`/`api_writable_fields` that carries no `ContentApiGrantExtension` anywhere in its
  hierarchy at all — the existing check only ever examined a class that already had the extension
  applied. Confirmed on two real projects (classes extending a plain `DataObject` ancestor rather
  than `SiteTree`/`BaseElement`). Landed on branch `1` first (1.14.0), merged up here.

### Changed
- **(#199)** Documented that `EnvironmentGate::population_enabled_environments` (and any other
  array-typed security-gating config this module exposes) cannot be narrowed by a project's own
  YAML override, due to SilverStripe's additive array-config merge — only `Config::modify()->set()`
  in `_config.php` actually restricts it. Landed on branch `1` first (1.14.0), merged up here.
- **(#193)** Added a companion "published tags are immutable" note to
  `docs/en/15_testing-and-contributing.md`, cross-linking the tag-recovery steps this branch
  already carries from PR #194. Landed on branch `1` first (1.14.0), merged up here.

## [2.7.0] - 2026-09-02

### Fixed
- **(#201)** A composition's `page.match.id` resolving to the wrong page used to silently
  reparent every element in the payload whose `externalId` already existed anywhere on the
  site — `ExternalIdResolver::tryFind()` is a global lookup by design, and composition force-
  writes the resolved area's id onto whatever record it matches, with no check that the record
  already belonged to a different page. `RecordWriter::write()` now rejects (new
  `CROSS_PAGE_REPARENT` error code, 409) when a server-derived `ParentID` assignment (composition
  only — an explicit client `fields.ParentID` write, e.g. via `content_batch`, is unaffected and
  still governed solely by the existing element-type-allowed-on-page check) would move an
  already-parented element onto a different page's area. Confirmed live (Rockline Industrial):
  recovery needed raw SQL, since the API forbids `delete` by design. The owner comparison checks
  both id and base class — `getOwnerPage()` resolves against any `ElementalAreasExtension`
  owner, not just `SiteTree`, so two owners from different base tables can share a numeric id.
  Documented in `docs/en/12_error-codes.md`, `docs/en/08_page-compositions.md`, and the MCP tool
  schema (`schema/endpoints.json` v1.17). Landed on branch `1` first (1.13.0), merged up here.
- **(#202)** A `content_batch` has_many `add`, `remove`, or `set` (the `removeAll()` half) that
  touched an already-published, clean related record left it desynced from LIVE with nothing to
  notice or fix it — `HasManyList` unconditionally repoints/clears the related record's foreign
  key via an ordinary draft write regardless of its Versioned state, leaving an attach stranded
  `modifiedOnDraft` or a detach's LIVE row still pointing at the old parent. `RecordWriter::write()`
  now republishes any already-published, NOT-already-`modifiedOnDraft` record a has_many relation
  write touches this way, when the operation's own `publish`/`defaultPublish` isn't `none` —
  authorization-checked against the related record's own class `action` verb first, the same way a
  `subtree`/`owns` publish cascade checks every non-root record it touches. A record that was never
  published, or that already had unrelated in-progress draft edits before this write touched it, is
  left exactly as it was — this never forces an editor's own draft to LIVE. A many_many `add` was
  already unaffected for the related item (it only writes it when it isn't already in the
  database). Landed on branch `1` first (1.13.0), merged up here.
- **(#203)** `dryRun: true` (and a genuine atomic-failure rollback) already correctly roll back
  an ordinary DB-only `onBeforeWrite()`/`ValueTransformer` side effect — verified with new
  regression coverage rather than assumed. What no DB transaction can ever undo is a side effect
  OUTSIDE the database (an HTTP call, a queued job, an external cache write) — confirmed live,
  `ElementOembed`'s oEmbed lookup left orphan `EmbedObject` rows behind both a rolled-back
  composition and a `dryRun` probe. Added `Dynamic\ContentApi\Write\DryRunContext::isActive()`,
  a static flag any project write hook or `ValueTransformer` can check to skip a non-DB side
  effect during a dry run — this module can't intercept a project class's side effect on its
  behalf, only make the dry-run state visible to it. Landed on branch `1` first (1.13.0), merged
  up here.
- **(#204)** Investigated whether non-image (PDF) asset uploads have a working route — they do;
  `AssetService` has never hardcoded `Image`, and `content_asset_upload` correctly resolves a
  `.pdf` (or any other extension) to plain `File` via the framework's own
  `File::get_class_for_file_extension()`. The confirmed field incident's second half was real
  though: `AssetService::ingest()` let `SilverStripe\Core\Validation\ValidationException` (a
  disallowed extension, `File.allowed_extensions`) escape unmapped, surfacing as `500
  SERVER_ERROR` with a raw exception message instead of the `422 VALIDATION_FAILED` every other
  write path in this module gives for the same failure class. Now mapped the same way. It never
  silently reported success on a failed write — the controller's own top-level `Throwable` catch
  already turns an uncaught exception into a proper (if less specific) error envelope. Landed on
  branch `1` first (1.13.0, as `SilverStripe\ORM\ValidationException` there — branch `1` is SS5)
  — merged up here with the exception import swapped to this branch's SS6 namespace.
- **(#191, #195, #192, #205)** Four write-path gaps that used to accept a request and silently do
  something other than what was asked, found via a field audit of real usage on two production
  consumer projects (~1,500 recorded MCP calls mined from session transcripts). All four now
  reject rather than silently drop or coerce:
  - `WriteApplicator::applyFields()` (and, on the colymba `/api` write surface,
    `WriteGuardExtension::onBeforeWrite()`) now validates a DBEnum-backed field's value against
    its own declared list before writing — `DBEnum::setValue()` never validates, and MySQL
    itself silently coerces an out-of-list value to `''` rather than rejecting it. New
    `INVALID_VALUE` error code. `DBMultiEnum` (a `set`-backed multi-select Enum subclass) is
    handled correctly — each comma-separated value is checked independently.
  - **(#191)** A has_one relation named under a `relations` payload (has_many/many_many only) is
    now rejected — with an actionable message — before the record is written, not after: a
    `relations: {"Parent": 74}` on a create used to silently leave `ParentID` untouched, then
    fail on unrelated-looking root-level `SiteTree` validation instead of ever surfacing that
    `Parent` was the actual problem.
  - **(#195)** `LinkTransformer::transform()` now rejects an unrecognized key in a structured
    link payload, and a key that's only valid for a *different* link type (e.g. `fileId` with
    `"type": "ExternalLink"`) — both used to be silently dropped (`DataObject::setCastedField()`
    falls back to a bare, never-persisted dynamic property when the resolved link class has no
    matching column), leaving an empty or partially-populated link record with no signal
    anything was wrong.
  - **(#192)** `CompositionService::compose()` now also accepts `areaRelation` at the request's
    top level, as a defensive fallback for a caller reaching the endpoint directly over HTTP
    (`page.areaRelation` remains the one documented shape); a mismatch between the two locations
    is reported as a warning rather than resolved silently.

  **Compatibility note:** three of these are newly-rejecting a write that previously returned
  200 — a consumer currently sending a payload that happened to hit one of these gaps will now
  get an error instead of a silent no-op: `422 INVALID_VALUE` for an out-of-list enum value,
  `400 PAYLOAD_INVALID` for a has_one under `relations`, or `422 UNKNOWN_FIELD` for an
  unrecognized/wrong-type link key. Landed on branch `1` first (1.12.0), merged up here.
- **(#198)** `GenerateContentApiExposureTask`/`ExposureScaffolder` generated `api_access:
  'GET,POST,PUT'` for every class — no HTTP method maps to the `action` (publish/unpublish/
  archive) verb, so a project that pasted the generator's own output in as-is had a class that
  looked fully CRUD-configured but could never actually publish a write through this API. Now
  generates `'GET,POST,PUT,action'`. Landed on branch `1` first (1.13.0), merged up here — this
  branch's own `ExposureScaffolder` (shared with branch `1`) gets the same fix.
- **(#186)** `ContentApiTestCase` now pins `SilverStripe\Assets\File`/`Image` to
  `api_access: false` in `setUp()`. Two `AssetsTest` cases failed on this branch's testbed
  specifically: its own exposure config grants `Image` its own `api_access` (added while closing
  #174), which short-circuits `AssetHandler::governingAssetClass()`'s ancestry walk before either
  test's `File`-only `Config::modify()` override was ever consulted — a host-config leak into the
  module's own suite, not a `silverstripe/assets` version regression as originally suspected. The
  same pin also restores the strength of the #119 unpublish-owns shared-asset regression test,
  which previously depended on an absence `ContentApiTestCase` never actually enforced. Landed on
  branch `1` first, merged up here.

### Changed
- **(#115, #118)** Merge-up of branch `1`'s backport of this branch's own `GenerateContentApiExposure`
  task (shipped here in 2.2.0) — no new capability on this branch, but the shared
  `ExposureScaffolder::AUTO_GENERATED_BANNER` no longer hardcodes this branch's `sake tasks:`
  invocation syntax directly into the generated YAML's own header comment (it needed to stop
  doing that so branch `1`'s `key=value` adapter could reuse the same class); the emitted banner
  text is worded generically now instead.
- The shared `ExposureScaffolder`'s generated output now also documents (as a comment) the
  separate `Colymba\RESTfulAPI\QueryHandlers\DefaultQueryHandler.models` entry — the base both
  this module's own `/content-api/v1` endpoints and colymba's generic `/api` surface merge from,
  per `ClassRegistry`'s own docblock, with `ClassRegistry.models` as the narrower,
  content-api-only overlay. A class registered only under the overlay resolves for
  `content_schema_class` while every actual `/api/$Model` request 404s or is silently invisible.
  Landed on branch `1` first (1.13.0), merged up here.

## [2.6.0] - 2026-08-18

### Added
- **(#119)** New `owns` unpublish mode — `records/$ClassRef/$ID/unpublish` (`{"mode": "owns"}`):
  unpublishes the record, then every descendant reachable through its `$owns` config
  (`OwnedTreeWalker::walkOwnedExcluding()`, a new sibling of the walker's existing `walk()`),
  authorization-checked the same way `owns` publish mode already is (class `action` verb +
  `canEdit()`), before writing anything. This is the unpublish half #119 left open when its
  publish half shipped (1.9.0/2.4.0) — the issue itself flagged it as the harder, riskier half,
  not a symmetric mirror: `$owns` routinely names `File`/`Image`, and a single asset is routinely
  owned by more than one live record at once (one file ID simultaneously serving a hero slide, a
  CTA card, and a page's own product image is a realistic shape). Unpublishing a
  shared asset out from under a page that never asked to be touched would 403 that page via
  `AssetControlExtension`, with no way to see why.

  `owns` mode never unpublishes a `File`/`Image` reached through the walk — `is_a()`-excluded at
  the walker itself (covers a project's own `File` subclass too), not filtered from the result
  afterwards, so nothing reachable only through an excluded asset leaks into the target set
  either. Every excluded node is still reported, in a new `skipped` list
  (`{id, className, reason: "SHARED_ASSET_CLASS"}`), not silently dropped. This is a deliberate
  type exclusion, not a reference count: a count would need to be exhaustive across
  has_one/has_many/many_many to be safe, and getting that wrong reproduces the exact hazard the
  exclusion exists to prevent — an owned asset is simply never touched by this cascade.

  Two more deliberate asymmetries with `owns` publish mode: the root unpublishes **first**, then
  descendants (the opposite order from publish, which writes leaves before the root) — so there
  is never a window where a page is live but points at elements that have already been pulled;
  and there is no `$additional` parameter — publish's internal callers use it to reach an
  element's own has_many children (since `BaseElement` declares no `$owns`), and unpublish has no
  call site with the same problem.

  Composes with, rather than replaces, the existing `Hierarchy` stranded-descendants guard (#71)
  and its `force` bypass — checked on the root AND every walked target, not just the root: nothing
  prevents an owned relation from itself being a `SiteTree` with its own live tree children, and
  the guard is a per-record risk, not a per-call-site one (`/review-pr` caught the root-only cut
  of this before merge). `RecordActionsHandler`'s `owns`-mode write now runs inside a `DbTransaction`
  (matching how `PageHandler::applyTemplate()` wraps its own owned-tree cascade), so a
  `doUnpublish()` hook throwing partway through the descendant loop rolls the whole cascade back
  instead of leaving a live orphan (root unpublished, only some descendants following it) with no
  way to tell from the response alone. Takes `dryRun` (previously `400 PAYLOAD_INVALID` on every
  unpublish call — narrowed to permit `dryRun` with `mode: "owns"` specifically; a plain
  `single`-mode unpublish and `archive` still reject it outright). Real (non-`dryRun`) response
  adds `meta.unpublished` (root first)
  and `meta.skipped` alongside the existing serialized-record shape; `dryRun` responds with
  `{"data": {"wouldUnpublish": [...], "skipped": [...]}, "meta": {"operation": "unpublishDryRun",
  "mode": "owns"}}`. Spec bumped to `v1.15`.

## [2.5.0] - 2026-08-18

### Fixed
- **(#174, closing the known gap 1.9.0 left open)** `pages/$ID/apply-template` with
  `{"publish": "recursive"}` now publishes each element's own duplicated descendants, not just the
  elemental area and its top-level elements.

  1.9.0 flagged this as unverified. The mechanism is now confirmed:
  `TemplateElementDuplicator::duplicateElements()` duplicates each template element with a bare
  `$element->duplicate()`, so `DataObject::duplicate()` decides what children get created. An
  element's children are only reachable by the publish walk if that element declares `$owns`
  itself — `BaseElement` doesn't — so anything `duplicate()` created that `$owns` didn't name
  stayed on draft after a `"recursive"` apply, unpublished and unauthorized, with no error and no
  signal.

  **Scope, stated precisely:** no stock Dynamic element actually hits this today. The elements
  with versioned children list them in `$owns` as well (`ElementPhotoGallery` => `Images`,
  `ElementCard` => `ElementLink`), so the existing walk already reached them; the one genuine
  cascade-only case, `ElementStatCounters` => `Stats`, has an unversioned child with nothing to
  publish. The gap is structural rather than currently-triggered — nothing stops an element
  declaring `$cascade_duplicates` without a matching `$owns` for a versioned child, and that
  combination silently loses content.

  `PageHandler::applyTemplate()` now walks each element via the new
  `OwnedTreeWalker::walkDuplicates()` and passes the result to `publishOwnedTree()` alongside the
  area and elements. That walk reproduces what `duplicate()` creates rather than reading
  `$cascade_duplicates` directly, which takes two corrections in opposite directions:

  - An **empty** `$cascade_duplicates` on a `Versioned` record makes the framework substitute
    `$owns ∩ (many_many + belongs_to + has_many)` (`RecursivePublishable::onBeforeDuplicate()`).
    Without this, grandchildren went missing at depth 2+, where the page-level `$owns` walk can no
    longer cover for it.
  - A **many_many** entry creates nothing — `duplicateManyManyRelation()` link-copies, attaching
    the same pre-existing records to the clone. Publishing those would push shared, possibly
    deliberately-draft records live and would newly `403` on classes no project allowlists.

  `OwnedTreeWalker`'s cycle guard, depth cap, diamond handling, and unversioned-record handling are
  unchanged and now serve both walks. `walk()`'s signature is unchanged.

  **Behavior change, worth reading before upgrading**: a class reached only through the new walk
  that grants `create`/`update` but withholds `action` now gets `403 FORBIDDEN_CLASS` on a
  `"recursive"` apply-template, and the whole call rolls back — the same behavior 1.9.0 introduced
  for the composition path, now reaching these records too.

  Two things widen that further than it first looks, both deliberate:

  - It applies to children of **every element on the page**, not only the ones the template just
    added. The endpoint has always published every element on the page; that breadth now extends
    to their children.
  - The `$owns` fallback reaches versioned records sitting below an **unversioned** intermediate,
    which nothing previously walked to at all.

  So an `apply-template` call that succeeded before can now hard-fail on a class the project never
  had to allowlist. That is the correct direction — those records really were created by the
  duplicate and really do need publishing, and failing loudly beats leaving them silently on draft
  — but it is a live endpoint changing behavior. Fix: grant `action` on the affected classes, or
  pass `"publish": "none"` if the cascade was never meant to publish them.

  This is also the first test coverage of any kind for `apply-template`'s publish behavior.
  `dynamic/silverstripe-elemental-templates` remains `suggest`ed rather than required; the tests
  drive stubs via two new `PageHandler` config values, `template_class` and
  `template_applicator_class`, which default to the real package's class names.

## [2.4.0] - 2026-08-18

### Added
- **(#119)** New `owns` publish mode on `PublishOrchestrator`, `records/$ClassRef/$ID/publish`
  (`{"mode": "owns"}`), `pages/$ID/convert`, and batch's `publish`/`defaultPublish`: publishes a
  record plus every descendant reachable through its `$owns` config
  (`Dynamic\ContentApi\Verify\OwnedTreeWalker`, built for #120's parity endpoint), authorization-
  checking every one of them (class `action` verb + `canEdit()`) before writing anything — the
  same check-everything-first contract `subtree` already has, over an owned-relation graph
  instead of a `Hierarchy` tree. Takes `dryRun` (preview the would-publish set); `liveOnly` is
  `subtree`-only and refused with `400 PAYLOAD_INVALID` on `owns`. Spec bumped to `v1.14`.

### Fixed
- **(#168, closing the last gap #114 left open, see #119)** `CompositionService::publishAll()`
  and `PageHandler::applyTemplate()` used to publish a composition's/template's elemental area,
  every element, and every element child via `publish($record, 'single', $member)` — `single`
  mode performs no authorization at all, and nothing upstream checked the `action` verb for those
  classes either, since element writes always pass `"publish": "none"` explicitly. Both call
  sites now route through the new `PublishOrchestrator::publishOwnedTree()` instead of their own
  hand-rolled publish loops, closing the gap the same way #114 closed it for each cascade's root
  record. `PageHandler::applyTemplate()` is now also wrapped in a `DbTransaction` — previously its
  publish step could never fail, so nothing rolled it back; now that it can (the same
  authorization check as everywhere else), a mid-cascade refusal rolls back the template write
  too, matching how `compose()` already behaves. `publishOwnedTree()`'s `$additional` parameter
  also now refuses a non-`DataObject`/not-yet-written entry loudly (`400 PAYLOAD_INVALID`) instead
  of silently dropping it, and logs a warning for the one genuinely expected drop case (an
  unversioned owned relation, e.g. a plain-`DataObject` has_many child).

  **Behavior change**: any class in the walked `$owns` cascade — not just elements — that grants
  `create`/`update` in `api_access` but withholds `action` now gets `403 FORBIDDEN_CLASS` on a
  composition or apply-template publish, where it previously published silently with no error at
  all. This reaches further than "elements": `File`/`Image` are versioned, so an owned image
  relation (a common pattern for image-bearing elements) is checked too, and asset classes are the
  ones most likely to be configured read/create-only today, since publishing an asset was never
  previously something this module authorization-checked. Fix: grant `action` on every affected
  class, or pass `publish: "none"` if the cascade was never meant to publish it.

  **Known gap, not fixed here (#174)**: `PageHandler::applyTemplate()`'s cascade doesn't include
  each element's own has_many children the way `CompositionService::publishAll()`'s does — if
  `dynamic/silverstripe-elemental-templates`' `TemplateApplicator` duplicates such children, they
  can stay on draft after a `"recursive"` apply. Not verified either way: that package is optional
  and isn't a dev dependency of this module, so its actual output shape can't be checked here.
  *(Since fixed — see the #174 entry above, which also records why no stock element was actually
  affected.)*

## [2.3.0] - 2026-08-18

### Fixed
- **(#89)** `PublishOrchestrator::findDescendantIDs()`'s descendant-cascade guard used to key on
  `hasExtension(Hierarchy::class)`, but the cascade it protects against
  (`SiteTree::onBeforeDelete()` deleting every current `AllChildren()`) only fires on `SiteTree`
  itself, and only when `SiteTree::config()->get('enforce_strict_hierarchy')` is true (`Hierarchy`
  declares no `onBeforeDelete`/`onAfterDelete`; `Versioned` only has `onAfterDelete`). A project
  that sets `enforce_strict_hierarchy: false`, or a `Hierarchy`-extended non-`SiteTree` model, was
  refused with `409 UNPUBLISH_STRANDS_DESCENDANTS` on every ordinary unpublish/archive and had to
  pass `force: true` — whose entire meaning is "accept the loss" — for a cascade that was never
  actually going to happen. The guard now checks `$record instanceof SiteTree &&
  SiteTree::config()->get('enforce_strict_hierarchy')` instead.
- **(#80)** `POST records/$Class/$ID/unpublish` with `{"force": true}` bypasses the
  stranded-descendants guard, and the resulting cascade is delete-shaped — the same live-subtree
  loss `archive` produces — but was gated on the `action` verb alone, unlike every other
  delete-shaped path in the module (`archive`; the batch `delete` op with `mode: "unpublish"`,
  which already required `delete` via `RecordWriter::delete()`). `RecordActionsHandler` now also
  requires the `delete` verb, at both the class and record level, whenever `force: true` is
  passed to `unpublish` — plain, non-forced `unpublish` is unchanged and still needs only
  `action`. New `PublishOrchestrator::forceCouldStrandDescendants()` gates this: per #89, `force`
  can only ever bypass a real cascade risk on a `SiteTree` class with `enforce_strict_hierarchy`
  enabled — on every other class the bypass is already a no-op, and demanding `delete` for it
  there would itself be a breaking change for a client that defensively always sends
  `force: true`. Exposing this as one shared method, rather than duplicating the
  `instanceof`/config check in the handler, keeps the guard (#89) and this verb gate from being
  able to silently drift apart the next time either is rescoped.
- **(#114) BREAKING.** A payload write's root record could publish — including
  `"publish": "subtree"`, turning one authorized write into a whole-tree publish — without ever
  having its `action` verb checked. `RecordWriter::upsert()`/`update()` only ever checked
  `update`/`create`; a class granting `update` but withholding `action` still had its root
  published. `PageHandler::convert()` and `CompositionService::convertPage()` were worse: both
  checked only the *pre-conversion* record's `update` verb, never the *target* class's verbs at
  all, before publishing the converted instance as root.

  `RecordWriter::write()` now also requires the class-level `action` verb whenever its payload's
  `publish` key is anything other than `none` on a `Versioned` class — matching
  `PublishOrchestrator::publish()`'s own no-op for a non-versioned record, so a class that can
  never actually be published isn't newly required to grant a verb for it. This is the same
  class-level check
  `PublishOrchestrator::collectSubtreeTargets()` already runs for every *descendant* of a
  `subtree` publish (#90), now also covering the root. `PageHandler::convert()` and
  `CompositionService::convertPage()` now check the *target* class's `update` verb
  unconditionally, plus its `action` verb whenever the request's publish mode isn't `none`.
  `PageHandler::applyTemplate()` gets the equivalent class-level `action` check for its own
  `"publish": "recursive"` option, since it bypasses `PublishOrchestrator` entirely
  (`publishSingle()`/`publishRecursive()` called directly) and so isn't covered by the
  `RecordWriter` fix either. `CompositionService::compose()` had a third, non-conversion path to
  the same gap: `publishAll()` calls `$page->publishRecursive()` directly, reachable with no
  `page.convertTo` in the payload at all, and the page's own field write (if any) never carries a
  `publish` key, so `RecordWriter`'s fix above never reaches it either — `compose()` now checks
  the page's own `action` verb before `publishAll()` runs, whenever the composition's top-level
  `publish` is `"recursive"`.

  **Breaking**: any class whose `api_access` grants `update`/`create` but not `action`, and that
  receives writes carrying a `publish` key other than `"none"` — including a composition's page,
  whether or not `convertTo` is used — now 403s `FORBIDDEN_CLASS` where it previously succeeded.

  **Not covered, and deliberately out of scope**: `publishAll()` also publishes the composition's
  *area* and every *element* (and element child) via `PublishOrchestrator::publish($record,
  'single', $member)` — `single` mode performs no authorization at all, and nothing upstream
  checks `action` for those classes either, since element writes always pass `"publish": "none"`
  explicitly. This is the owned-relation publish cascade #119 exists to formalize with real
  authorization across a whole `$owns` tree, not a single root record's own verb — closing it
  here would be scope creep onto that issue. Filed as #168.

## [2.2.0] - 2026-08-17

### Added
- **(#115, #118)** New `sake tasks:GenerateContentApiExposure` (`GenerateContentApiExposureTask`/
  `ExposureScaffolder`), introspecting one or more `--root` FQCNs (repeatable) and every concrete
  subclass into starting-point `api_access`/`api_writable_fields`/`api_writable_relations`/
  `extensions` YAML — printed to stdout by default, or written wholesale to a dedicated
  AUTO-GENERATED file via `--write`. Model-agnostic by construction: it reflects on whatever
  classes a project names (a private Essentials class, a third-party package, a `has_many`-off-
  `SiteTree` model) rather than the module shipping an opinion about any specific package's field
  set — an earlier `elemental.yml`/`flexslider.yml` exposure-pack approach was rejected during
  design for exactly that reason, plus the risk of silently reconfiguring every project with
  elemental installed on upgrade. A class that's a strict ancestor of another class in the same
  output (e.g. `--root=BaseElement` alongside its own concrete subclasses) never gets its own
  `api_writable_fields` block — hoisting one onto a shared ancestor would silently allowlist every
  field on every subclass too, the same #27 mistake this module already fixed once — generalized
  rather than hardcoded to any one class. `ClassRegistry::discoveryDenylist()` widened from
  `protected` to `public` so the scaffolder reuses it rather than re-deriving a second denylist
  that could drift from the first. Also documents the legacy-element (no external id) addressing
  and `prune` gotcha in `docs/en/08_page-compositions.md`, and adds a regression test proving
  `RecordWriter::assertElementPlacementAllowed()` still fires under the exact allowlist shape this
  generator produces, not just the fixture suite's default `guarded` policy.
- **(#126)** `EnvironmentGate::checkPopulationAllowed()` now logs a warning (via the injected
  `LoggerInterface`, not the wire response) the moment it blocks a call: a `dev`/`test` rehearsal
  never reaches this gate at all, so a clean, repeated local rehearsal gives no signal that a
  real `live`-type target will need `SS_CONTENT_API_ALLOW_POPULATE=1`. Docs
  (`01_quickstart.md`, `02_configuration.md#environmentgate`) now call this out explicitly before
  a first production write. A new `EnvironmentGate::isPopulationAllowed()` silent probe (no
  throw, no log) replaces `SchemaService`'s prior try/catch around the throwing method, so
  checking `populationEnabled` on `GET schema/site` can never itself trigger the "population
  blocked" warning meant for an actual blocked write. The `403 ENV_FORBIDDEN` response now also
  carries structured `details` (`environment`, `envVar`, `populationEnabledEnvironments`) — a
  caller that isn't a human reading the message text (an agent driving this API on someone's
  behalf) can tell this apart from an ACL failure and act on it without being able to read the
  site's own `.env`. `content_schema_site`'s tool description (`schema/endpoints.json`, spec
  bumped to `v1.12`) now says explicitly to check `populationEnabled` before a first write
  against an unfamiliar target. The wire error code stays `ENV_FORBIDDEN` — already dedicated to
  this one check, so changing it would be a breaking change to every existing consumer's error
  handling for a discoverability gap that doesn't need a new code, only better data.
- **(#124)** New `Dynamic\ContentApi\Tasks\Support\ServiceAccountMemberProvisioner`:
  find-or-create the service-account `Member` itself and attach it to an
  already-provisioned permission group. `ServiceAccountProvisioner` only provisioned the Group +
  permission codes; `ApiTokenMinter` explicitly required a `Member` to already exist and be
  attached — nothing bridged the two, so every project needing a service account wrote this
  find-or-create block itself, and re-ran it after every DB sync (a locally-created
  service-account Member isn't part of a synced prod snapshot). Wired into
  `SetupServiceAccountTask` via a new `--member=<email>` option — explicitly opt-in, not run
  by default, so a plain group-provisioning run never silently mints a login-capable account as
  a side effect. Idempotent, matching `ServiceAccountProvisioner`'s own contract: a re-run finds
  the existing Member rather than duplicating it, never detaches it from a group it's already in,
  and never touches a password (the existing-member branch never calls `write()`). Refuses to
  guess (same as `ServiceAccountProvisioner`) when multiple groups share a title, and fails
  clearly when the named group doesn't exist yet. A newly-created Member gets an explicit random
  password (`generateRandomPassword()`, discarded, never printed) — **review fix before merge**:
  a first draft relied on `Member::write()` to auto-generate an unknown password when none is
  set; that claim was wrong (an unset `Password` on a new record encrypts the literal empty
  string, a *known* credential, per `Member::onBeforeWrite()`), so this now sets a real one
  explicitly rather than relying on a false safety assumption. Also checks the resolved group —
  and every ancestor, since group membership grants inherit upward through the tree — for `ADMIN`
  or any `CMS_ACCESS_*` code before telling the operator the account has no CMS-admin access,
  warning instead when it finds one (`--group=Administrators`, or any group descended from a
  privileged one, is a real, reachable input this task can't assume away).

### Changed
- **(#125)** `ClassRegistry::resolve()`'s `UNKNOWN_CLASS` error now distinguishes the two ways a
  class ref can fail, instead of one message covering both: a ref with no `models:` entry at all
  now names the real, autoloadable class it most likely refers to when one exists (matched on
  basename, case-insensitively) and says to add a `models:` entry, rather than reading like a
  typo or routing problem — the exact miss that cost real investigation time on
  `sheboygan-youth-sailing-installer`'s `SearchPage`. A `models:` entry pointing at an FQCN that
  doesn't autoload (stale config, not a caller mistake) gets its own distinct message. Both cases
  still throw `UNKNOWN_CLASS`/404 — introducing a second error code would be a breaking change to
  any caller branching on `error.code` for what's purely a message-quality gap — but now carry
  structured `details` (`CLASS_NOT_MAPPED` / `CLASS_NOT_FOUND` / `CLASS_ALREADY_MAPPED`) a caller
  can act on programmatically. The suggestion never names a `discoveryDenylist()` class
  (`Member`/`Group`/`Permission`/etc. — caught in review before merge: a first draft suggested
  registering exactly the classes the module hardcodes as never-exposable), and when the matched
  class is already registered under a different ref, says so (`CLASS_ALREADY_MAPPED`) instead of
  wrongly suggesting a duplicate `models:` entry.

### Removed
- **(#150)** `ContentApiController.cors_enabled` — configured and documented but never read
  anywhere in PHP; the controller emitted no `Access-Control-*` headers and had no `OPTIONS`
  handling regardless of its value. Removed the dead property, its `_config/config.yml` default,
  and the docs paragraph, and replaced the paragraph with an explicit statement of the actual
  position: `/content-api/v1` is server-to-server/agent-only and has no CORS surface at all.
  Colymba's own `cors.Enabled` (governing the separate `/api` surface) is unaffected.

### Fixed
- **(#136)** `DbTransaction::run()` — the one place every write path in this module opens a
  transaction — now catches `\Error` (a `TypeError`/`ArgumentCountError`, not `\Exception`)
  escaping the work closure and rolls back explicitly before re-throwing. Framework
  `Database::withTransaction()` only ever catches `Exception`, so an `Error` mid-write previously
  left `transactionRollback()` uncalled and the transaction open at its current nesting level —
  the `#70`/`#127` rollback-verification safety net was silently bypassed exactly when the
  transaction's own bookkeeping was most likely to be in a bad state. Deliberately catches
  `\Error`, not `\Throwable` — catching `Exception` too would roll back a second time for the
  path the framework already handles correctly on its own.

  **Remaining scope, not covered by this fix**: `BatchProcessor::process()`'s atomic path and
  `runDryRun()` still report a bare `SERVER_ERROR` 500 rather than `ROLLBACK_UNVERIFIED` when an
  `Error` escapes a batch operation — `$results`/`$summary` are locals inside `run()` that only
  escape via `BatchAbortException`, so per-op reporting on the `Error` path needs a separate
  follow-up converting an `Error` into a `BatchAbortException` at the per-op boundary. This fix
  closes the data-integrity hole (nothing is left half-committed); it doesn't yet restore
  accurate error reporting on that specific path.

  Verified against the real production shape, not just a single top-level call: a nested
  `DbTransaction::run()` (`BatchProcessor` opening one transaction, `RecordWriter::write()`
  opening another inside it per op — the exact shape `NestedTransactionManager`'s savepoint
  bookkeeping engages for) correctly rolls back both levels and leaves `transactionDepth()`
  balanced when an `Error` escapes the inner call.
- **(#111)** `dnadesign/silverstripe-elemental` require-dev floor bumped `^6` → `^6.2`.
  `tests/ResetsElementalTypesCacheTrait.php` calls `ElementalAreasExtension::reset()`, which only
  exists from 6.2 — `^6` let a project resolve an older 6.x lacking it, a floor-vs-actual-
  constraint gap rather than a live break (the trait's `method_exists()` guard, kept deliberately
  for branch `1`'s older line, no-ops there). Branch `2` (SS6) only; branch `1`'s own `^5.2` floor
  is unaffected.

### Docs
- **(#147)** `docs/en/15_testing-and-contributing.md` now documents the actual pre-push gate:
  Actions is disabled on this repo (`actions/permissions` → `enabled: false`), so `local-ci` —
  which auto-detects PHPUnit/phpcs/phpstan from their own config files and additionally runs the
  project-declared `scripts/check-doc-drift.sh` (`.local-ci.json`) — is the real test/lint gate,
  not a GitHub Actions workflow that was never going to run.
- **(#66)** `docs/en/upstream-issues.md` now states upfront that response time on the
  silverstripeltd-maintained line has been slow to nonexistent (their own
  `feature/cms-6-compatibility` PR has sat open since 2025-09-05 with zero review, and neither
  `feature/v5` nor `feature/cms-6-compatibility` has ever been tagged), so the module's local
  workarounds are the practical default — plan accordingly rather than assuming an imminent
  upstream fix. Also clarifies that items 1–5's own `filed:` links describe proposals this
  project filed and withdrew the same week, not open tickets upstream is still sitting on.

## [2.1.0] - 2026-08-07

### Added
- **(#106)** Merged branch `1` up to this branch (32 commits) — the first merge-up since the
  branch rename flipped the sync direction (this branch now receives from branch `1`, not the
  reverse; see the Branch policy section of the README). Brings two features that now land here
  for the first time, ported to this branch's own conventions where the two branches'
  entry-point shapes differ: **(#90, #102)** `PublishOrchestrator`'s `subtree` mode now
  authorization-checks every descendant before publishing any of it, and accepts `liveOnly`
  (skip already-unpublished descendant branches) and `dryRun` (report the would-publish set
  without writing) options — see `docs/en/10_publishing-and-stages.md#publish-modes`. **(#103)**
  A new diagnostic task, `sake tasks:CheckGrantExtensionReachability`
  (`CheckGrantExtensionReachabilityTask`/`GrantExtensionReachabilityChecker`), flags any class
  carrying `ContentApiGrantExtension` whose own `can*()` override never calls `extendedCan()` —
  see `docs/en/04_security-model.md#the-extendedcan-contract-this-extension-depends-on`.
- **(#131)** `GET fingerprint`: a deterministic, path-keyed snapshot of the site's content for
  diffing across gates (before/after a batch, same environment) or across environments (a local
  rehearsal vs. production ahead of a replay), via new `Dynamic\ContentApi\Verify\
  FingerprintService`. Pages are keyed by URL path, not id — ids churn across a rebuild/re-seed/
  environment boundary, paths don't; the path is an in-memory `ParentID` walk forced to `DRAFT`
  explicitly regardless of the ambient reading mode (a plain unstaged query would otherwise
  silently drop every draft-only page from the enumeration entirely whenever the ambient mode
  happened to be Live, not merely report it as not-live). Also asserts the reachability
  invariant the issue is named for: `violations` lists every live page (or live `related` record,
  one hop out through its own owner's ancestor chain) whose path runs through a non-live
  ancestor — `SiteTree::get_by_link()` 404s on the first non-live path segment regardless of the
  target row's own live status, and the real-world prototype's own fingerprint output already
  contained both contradicting lines with nothing checking them against each other. Duplicate
  violation entries describing one shared blocked owner page collapse to one. `related` sections
  are project-configured (a class plus its direct owner-page FK column, e.g. `'HeroSlide' =>
  'PageID'`); an owner id that doesn't resolve to a known page is counted in `unresolved`, never
  leaked as a raw id in `records` (the prototype's own known weakness) — `includeIds=true` instead
  surfaces a separate `unresolvedIds` list for tracking down a broken owner FK. `classes=`
  restricts which sections appear in the response without affecting internal owner-path
  resolution — narrowing to a `related` ref without `pages` still resolves through the same index
  a full scan would use, and `pages` is reported in `meta.skipped` whenever the index genuinely
  couldn't be built even if `classes=` never asked for it. Every collection is sorted (`related`
  rows sharing one owner path tiebreak on external id) and ids are excluded from `data` by
  default, so two fingerprints (or the same one twice) diff as plain text/structure. Applies the
  same class- and record-level ACL as every other read endpoint, per row — a class not exposed to
  the content API at all is reported in `meta.skipped` (site config, not per-caller); a class that
  IS exposed but a specific row this caller can't view (a draft-only page without
  `VIEW_DRAFT_CONTENT`, an explicit per-subclass `content_api_access: false` override, or a class
  exposed for write but not `read`) is simply absent from the response, the same way
  `RecordsHandler::readList()` filters a list — caught and fixed in review before this endpoint
  ever shipped without it, since a first draft applied only a coarse "does this token have
  `CONTENT_API_ACCESS` at all" gate and would otherwise have disclosed every draft-only/restricted
  page's path, class, and live status to any holder of that one permission code. A second review
  round on that ACL fix itself caught: `totals` was still computed over the unfiltered internal
  state (leaking exactly how many hidden records exist, and disagreeing with the row counts a
  restricted caller could actually see) — now counted only over what the caller can view, matching
  `RecordsHandler::readList()`'s own #20 precedent; `unresolvedIds` could leak a record's id even
  when that record itself was invisible to the caller (the ACL check ran after, not before, the
  unresolved-owner branch); `violations` was silently suppressed by `classes=` excluding a
  section's OUTPUT, when a reachability problem must be reported regardless of which sections were
  requested — the identical "a check that only runs when asked for reads as false 'no drift'"
  reasoning that already made an unknown `classes=` ref a hard rejection. Also pre-populates
  `Versioned`'s per-record version-number cache before the per-row ACL check, avoiding an
  otherwise-unbounded per-page query count across a whole-site scan. Spec bumped to `v1.11`. See
  [docs/en/16_verification.md](docs/en/16_verification.md).
- **(#120)** `GET records/$ClassRef/$ID/parity`: does this record, and everything it `$owns`,
  match between draft and live, and where do they differ. Compares a configurable set of the
  root's own fields (`Title`/`ParentID`/`ClassName`/`ShowInMenus`/`URLSegment`/`Sort` by default,
  filtered to whichever the class actually declares) draft vs live — the record not existing on
  live at all is reported as `liveExists: false`, a legitimate state, not a failure. Also walks
  the record's `$owns` tree recursively via new `Dynamic\ContentApi\Verify\OwnedTreeWalker` (the
  module's first `$owns` walker — no class in `src/` declared one before this; `?include=none`
  skips the walk, `?depth=N` caps it), reporting each owned descendant's live/draft status and
  depth, not a field-level diff (only the root gets that). An owned descendant's live status
  disagreeing with the root's own is a mismatch (`ok: false`) either direction — root live +
  descendant draft-only (the primary bug class this endpoint targets) or root not-live +
  descendant live (stranded content); root and descendant agreeing, live or not, is consistent.
  Both the root and every owned record are queried by their true base class, not the
  (potentially narrower) requested/concrete class — a record converted to a different class on
  draft only has a live row whose `ClassName` differs, and querying through the narrower class's
  own subclass set would otherwise silently miss it (a subclass's own subclass set never
  includes its ancestor), reporting a genuinely-live, genuinely-divergent record as
  `liveExists: false` / `ok: true`. `OwnedTreeWalker` adds a cycle guard and a depth cap neither
  the `DraftLiveParityTask`/`GoLivePublishTask` prototypes this generalizes had, walks THROUGH
  (without reporting) an unversioned intermediate record rather than pruning its whole branch —
  matching `RecursivePublishable`'s own real recursion behavior — and resolves a diamond (the
  same owned record reachable via two different paths at different depths) to its shallowest
  depth rather than whichever path happened to reach it first. `?depth=` rejects a non-numeric
  value rather than silently coercing to `0` (which would disable the whole owned walk);
  `?include=` rejects anything other than `owned`/`none`. Authorization checks every owned
  class/record before any part of the response is built — a forbidden branch fails the whole
  request rather than silently disappearing from the report. `400 PAYLOAD_INVALID` for a
  non-Versioned class. Response carries both a machine-readable structure
  (`fields`/`owned`/`liveExists`/`ok`) and a flat `report: [{label, ok, message}]` list, so a
  project can drop its own copy of `DraftLiveParityTask::report()`. Spec bumped to `v1.10`. See
  [docs/en/10_publishing-and-stages.md#draftlive-parity](docs/en/10_publishing-and-stages.md#draftlive-parity).
- **(#130)** `"dryRun": true` on `POST batch`: runs the batch exactly as a real request would
  (same authorization, class/externalId/relation resolution, payload validation, and model
  `validate()` on write) inside a transaction that's unconditionally rolled back afterward,
  regardless of `atomic` or whether every op succeeded — nothing is ever persisted. Subsumes the
  "create a scratch record, then archive it" pattern previously needed to prove a token is
  writable before a real batch run. Response statuses are prefixed `would`
  (`wouldCreate`/`wouldUpdate`/`wouldDelete`; `error` unchanged) in both `results[]` and
  `summary`, and `meta` carries `{"operation": "batchDryRun", "atomic": <bool>}`, so a caller
  inspecting `status` can never mistake this for a confirmed write — same convention as #102's
  subtree-publish `dryRun`. Rollback is verified the same way an atomic failure's is (#127's
  `verifyRollback()`) — "wrapped in a transaction that gets rolled back" is exactly the mechanism
  #70 proved isn't trustworthy on its own; a dry run that fails verification reports
  `500 ROLLBACK_UNVERIFIED`, the loudest possible failure, never folded into the normal dry-run
  response — and, deliberately, **not** mapped through the `would*` vocabulary: that path uses
  real verbs (and a real delete's `deleted: true`), since at that point the caller genuinely
  doesn't know whether the write committed for real. Verification is deliberately lenient here
  (on the success/mapped path) where the real-atomic-failure caller is
  strict: an `update` op whose payload is `relations` only (the module's normal element-attach
  shape) has nothing for the pre-image mechanism to check either way — nothing failed and the
  batch is rolled back regardless, so that's treated as "nothing to check," not "verification
  failed" (`verifyRollback()` gained a `$strict` parameter for this; the real atomic-failure path
  is unchanged). `dryRun` is a batch-only feature — every other write endpoint
  (`compositions/page`, `pages/$ID/convert`/`apply-template`,
  `records/$ClassRef/$ID/unpublish`/`archive`, `assets`) rejects it outright
  (`400 PAYLOAD_INVALID`) rather than silently ignoring it; `records/.../publish` is the one
  exception, where `dryRun` already meant #102's subtree-publish dry run. Ids in a dry-run
  response are ephemeral — a rolled-back insert still consumes an `AUTO_INCREMENT` value — and a
  `wouldDelete` result's `deleted` field is always `false`, unlike a real delete's. Spec bumped to
  `v1.9`. See [docs/en/07_batch-operations.md#dry-run](docs/en/07_batch-operations.md#dry-run).
- **(#127)** Atomic batch rollback verification now covers `updated` results, not just
  `created`/`deleted`. `RecordWriter::write()` snapshots the declared `fields` keys before an
  update writes, and `BatchProcessor::verifyRollback()` re-reads the row afterward to confirm
  those fields are genuinely back at their prior values — the same "don't just trust the
  transaction unwound, check" verification `created`/`deleted` already had. Only the declared
  `fields` are covered: an `update` whose payload carries only `relations` has no pre-image to
  check against and reports `ROLLBACK_UNVERIFIED` rather than a false `rolledBack: true` for a
  check that never ran; relation changes on any `update` remain outside this check's scope.
  Verification also still reads DRAFT only. A has_one field's pre-image is the raw foreign key
  (and, for a polymorphic has_one, the companion class column too), not the related record, so
  the check reflects which record is actually linked, not just whether one is; a composite
  DBField (e.g. Money) expands to its real, always-scalar sub-columns rather than the composite
  object itself, whose own string representation isn't a reliable proxy for its content unless
  that specific subclass happens to override `getValue()`. A record written more than once in
  the same batch is checked, per field, against its state before the earliest write of that
  field — matching what a genuine rollback actually restores it to, even when different ops
  touched different fields on the same record. See
  [docs/en/07_batch-operations.md](docs/en/07_batch-operations.md).

## [2.0.0] - 2026-08-07

### Fixed
- **(#105)** This branch (`2`, SS6) had never been swept for stale self-references after the
  2026-08 branch rename (`1`->`2` SS6, `ss5`->`1` SS5 — #106): several docblocks and one doc table
  still described this branch's own SS6 code as living on "branch `1`" (its name *before* the
  rename, now the SS5 line) or referred to the SS5 line by its old name `ss5`. Also updated two
  docblocks/comments describing a follow-up port to `ServiceAccountProvisioner`/`ApiTokenMinter`
  as still pending — that port landed on the SS5 line in #96/#104. Added
  `scripts/check-doc-drift.sh` (mirroring the SS5 line's own, added in #52) and wired it into
  `.local-ci.json` so this doesn't happen again: it catches a stale lowercase `ss5` reference (the
  bulk of what this sweep actually found), SS5-era requirement/constraint text or `sake dev/tasks/`
  invocation syntax leaking onto this branch, plus the specific self-contradiction this fix cleans
  up (SS6 content attributed to branch `1`).

### Added
- **(#106)** Merged branch `1` up to this branch (32 commits) — the first merge-up since the
  branch rename flipped the sync direction (this branch now receives from branch `1`, not the
  reverse; see the Branch policy section of the README). Brings two features that now land here
  for the first time, ported to this branch's own conventions where the two branches'
  entry-point shapes differ: **(#90, #102)** `PublishOrchestrator`'s `subtree` mode now
  authorization-checks every descendant before publishing any of it, and accepts `liveOnly`
  (skip already-unpublished descendant branches) and `dryRun` (report the would-publish set
  without writing) options — see `docs/en/10_publishing-and-stages.md#publish-modes`. **(#103)**
  A new diagnostic task, `sake tasks:CheckGrantExtensionReachability`
  (`CheckGrantExtensionReachabilityTask`/`GrantExtensionReachabilityChecker`), flags any class
  carrying `ContentApiGrantExtension` whose own `can*()` override never calls `extendedCan()` —
  see `docs/en/04_security-model.md#the-extendedcan-contract-this-extension-depends-on`.
- **(#64)** Elemental's own `allowed_elements`/`disallowed_elements` per-page-type config is now
  enforced on composition and batch/upsert/update — a request that newly places (or re-places) a
  `BaseElement` onto an `ElementalArea` whose owning page doesn't permit that element class is
  rejected with the new `ELEMENT_NOT_ALLOWED_ON_PAGE` (422) error, listing the page's actual
  allowed types. New `Dynamic\ContentApi\Registry\ElementPlacementPolicy` delegates entirely to
  `ElementalAreasExtension::getElementalTypes()` (the CMS's own canonical check) rather than
  reading the config directly, so `stop_element_inheritance`, per-element `canCreate()`, and the
  `updateAvailableTypesForClass` hook all keep working exactly as they do in the CMS. Enforced
  once, in `RecordWriter::write()`, since composition and batch/upsert/update all funnel through
  it — and only when placement actually changes, so a plain content edit to an already-existing
  element never gets caught out by a later config change (this module's own re-POST idempotency
  guarantee depends on that). Any `ElementalArea`-type has_one FK is no longer directly
  client-writable at all — enforced in `WriteApplicator::isFieldWritable()`, the module's single
  shared writability decision (colymba `/api`, batch, compositions, and `SchemaService`'s
  advertised writability all read it), not just in the composition/batch write path — except a
  `BaseElement`'s own `Parent` relation, the one FK `ElementPlacementPolicy` is built to check,
  not to block. Closes the side door this check would otherwise have left open: repointing a
  restricted page's area onto a different, already-populated area without any of *that* area's
  elements passing through the new check, on any write surface.
  **Known gaps, not covered by this change** (tracked as follow-up issues): the colymba `/api`
  surface can still create/attach an element via its own `ParentID` — a `BaseElement`'s FK is
  exempt from the guard above by design, and that surface never routes through `RecordWriter`'s
  placement check at all; attaching an *existing* element via `ElementalArea.Elements`
  `api_writable_relations` (`WriteApplicator::applyRelations()`) is the same. Neither is a
  regression introduced here, both are pre-existing gaps in how those surfaces relate to this
  module's write pipeline. See [docs/en/12_error-codes.md](docs/en/12_error-codes.md) and
  [docs/en/08_page-compositions.md](docs/en/08_page-compositions.md).
- **(#76)** `Dynamic\ContentApi\Security\ContentApiGrantExtension`: grants record-level
  `canView()`/`canEdit()`/`canCreate()`/`canDelete()` to any Member holding
  `CONTENT_API_ACCESS`, so a service account can create/move/reparent/publish/archive records
  without holding `ADMIN` — the app-level grant the module's own docs and
  `ServiceAccountProvisioner` output have always said a project needs but previously left every
  project to write itself. Project-applied via YAML, never auto-applied (same pattern as
  `WriteGuardExtension`/`ExternalIdentifierExtension`). Scoped per-verb to a class's own
  **uninherited** `content_api_access`/`api_access` declaration (new
  `ClassRegistry::ownAccessVerbs()`) — a class that only inherits its ancestor's access never
  gets a grant, closing a real privilege-escalation vector confirmed against a downstream
  project's first-cut implementation (undeclared `Page` subclasses inheriting `DELETE`/`action`
  at the class gate). See [docs/en/04_security-model.md#grant-extension](docs/en/04_security-model.md#grant-extension).
- **(#71)** `subtree` publish mode: publishes a record, then every draft `Hierarchy` tree child
  depth-first. `publishRecursive()` (existing `recursive` mode) does not cascade to `SiteTree`
  children — only owned Elemental relations — so a multi-page subtree previously needed one
  explicit `single` publish call per page; `subtree` does it in one. Equivalent to `single` for
  a non-hierarchical class. Available on `PublishOrchestrator::MODES`, batch op `publish`/
  `defaultPublish`, and `content_page_convert`'s `publish` field. Spec bumped to `v1.5`.
- **many_many `through` support**: a many_many relation backed by an explicit join DataObject
  (`['through' => JoinClass, 'from' => ..., 'to' => ...]`, e.g. a `ProductSizeGTINProduct` join
  carrying `IsCurrent`/`SortOrder`) now round-trips its extra join data the same way a classic
  `many_many_extraFields` relation does: `RecordSerializer` emits `{"id", "extraFields"}` per
  item (reading the join object's own `$db` fields via `getJoin()`), and `schema/$ClassRef`
  advertises the field names under the relation's new `extraFields` key — for both the through
  and classic case, which previously went unreported entirely.
- Schema honesty flags: `api_computed_fields`/`api_import_owned_fields` per-class config marks
  fields that accept a write but then silently overwrite it — recomputed by the model itself
  (e.g. an `onBeforeWrite` trap) or owned by an external feed. Surfaced in `schema/$ClassRef` as
  `computed`/`importOwned` (+ optional `note`) on the field entry. Advisory only — `writable` is
  unaffected; pair with `api_protected_fields` to reject the write outright.

### Fixed
- `WriteApplicator` and `SchemaService` resolved a many_many `through` relation's target class
  by reading the config's `to` value directly as if it were a class name — it's actually the
  *name* of a has_one on the join class (framework
  `DataObjectSchema::parseManyManyComponent()`). A through relation with a `to` value that
  didn't happen to collide with a real class name (the common case) made every write to it
  throw `ReflectionException: Class "..." does not exist`, and its schema entry reported a
  bogus `class`. Both now resolve the real target via
  `DataObject::getSchema()->manyManyComponent()`.
- **(#61)** `ColorTokenTransformer::supports()` required both `ColorConfigurationProvider` and
  `ColorTokenResolver` to exist, but `essentials.yml`'s registration gate only checks the former.
  On a site with the older class but not the newer one (a real staggered-upgrade state — the two
  packages have no hard dependency on each other), the schema advertised `$palette()`/`$button()`
  token support, `supports()` silently declined the write, and `WriteApplicator` fell through to
  persisting the literal token string with a 200 response. `supports()` now claims the write
  whenever `ColorConfigurationProvider` exists and the value matches the token shape;
  `transform()` checks for `ColorTokenResolver` first and throws `TOKEN_RESOLUTION_FAILED` with an
  upgrade message instead of falling through. Writes previously (incorrectly) accepted on an
  affected site now return 422.

### Changed
- **(#65)** `MintApiTokenTask`/`SetupServiceAccountTask` business logic extracted to
  branch-neutral services (`Tasks/Support/ApiTokenMinter`, `ServiceAccountProvisioner`) so a
  future `ss5` port can share it instead of duplicating ~180 lines per branch. Two small
  wording changes as a result: `MintContentApiToken`'s missing-option message now reads
  `Missing required option: --email` (matching `SetupContentApiServiceAccount`'s existing
  `--group cannot be empty.` convention, was `Missing required option: email`);
  `SetupContentApiServiceAccount`'s success output states the account still needs a token
  minted without embedding the exact command inline (the command itself — `sake
  tasks:MintContentApiToken --email=<member-email>` — is now a separate line the task prints
  after, unchanged from before).

### Docs
- **(#76)** `docs/en/04_security-model.md`'s "Class-level gate" section claimed the gate was
  "deny-by-default...checked against the record's concrete class, so a subclass may narrow
  inherited access." Both halves were wrong: `api_access`/`content_api_access` are ordinary
  inherited config, so an undeclared subclass inherits its ancestor's verbs rather than being
  denied by default; and the concrete class the gate is checked against is whatever
  `RecordsHandler::fetchRecord()`'s `get_by_id()` returns, which can be a subclass reached under
  any mapped *ancestor* ref, not something the gate narrows to.

### Fixed
- **(#72)** `SetupServiceAccountTaskTest` had no fixture file and no `$usesDatabase = true`, so
  it never got an isolated temp DB or per-test transaction rollback — every local run wrote
  real `Group`/`Permission` rows into the host project's live dev DB, colliding with the next
  run's data. The new `Tasks/Support` tests inherit the fix.
- **(#70)** A non-`Throwable` PHP diagnostic mid-request — most notably a deprecation notice
  from application code this module doesn't control (e.g. a third-party DataObject's
  `onBeforeWrite()`) — never reached `ContentApiController`'s own exception handling, because
  it doesn't throw. In dev/test environments SilverStripe's default error handler `echo`s an
  HTML debug block directly to output for exactly this case, bypassing the controller's
  `HTTPResponse` entirely; left unbuffered, that HTML got sent ahead of (and concatenated
  with) the endpoint's own well-formed JSON body, corrupting the response into something
  neither valid JSON nor an accurate reflection of the real outcome — confirmed against a real
  HTTP request, where the underlying write had actually succeeded. `withEnvelope()` now
  buffers all output from the endpoint callable (drained down to the level it opened, so an
  unbalanced buffer left open by application code doesn't slip past it); any stray output is
  logged (not silently discarded) rather than allowed to reach the response. Known gap this
  can't close: SilverStripe's own `Deprecation::notice()` defers its output to request
  shutdown, after the response is already sent, so it can't be buffered here — and a true PHP
  fatal (not a `Throwable`) never returns control to drain the buffer at all. Separately,
  `BatchProcessor` no longer trusts that an atomic batch's caught-exception rollback path means
  the SQL `ROLLBACK` actually took effect — every operation reported `created` is now
  re-checked by id against the database (using an uncached, non-deprecated lookup) before the
  response claims `rolledBack: true`; if any is still there, or the check itself fails for an
  unrelated reason, the response reports the new `500 ROLLBACK_UNVERIFIED` instead, carrying
  the same full results array so every `created` entry can be checked by hand. `updated`
  results still aren't independently verified — no pre-image is retained to compare against.
  `deleted` results are now verified too (#75, below). See `docs/en/12_error-codes.md`.
- **(#71)** Unpublishing (or archiving) a `Hierarchy` record with any live tree children used
  to silently cascade-delete every one of them too, recursively — not just the target record —
  confirmed live during a real IA restructure. Root cause: `SiteTree::onBeforeDelete()`
  cascades to `AllChildren()` under `SiteTree.enforce_strict_hierarchy` (the framework
  default), and `doUnpublish()` deletes the record from LIVE internally, firing that cascade
  against every current live child unconditionally — independent of whether those children had
  also been reparented in draft (an earlier version of this fix only guarded that narrower
  case, matching how the bug was first diagnosed; a live child that had never moved at all
  turned out to be cascade-deleted exactly the same way). `unpublish()`/
  `delete(mode: "unpublish")` now refuse with `409 UNPUBLISH_STRANDS_DESCENDANTS` whenever the
  record has any live descendants, naming the affected ids. `archive()`/
  `delete(mode: "archive")` share the same guard, checked against both stages (`doArchive()`
  calls `doUnpublish()` internally, then also deletes the draft-stage row directly — an
  equally cascading delete). `force: true` (the stage action's request body, or the batch
  delete op's `force` field) bypasses the guard for the case where the cascade is actually
  intended — bypassing now logs a warning naming the record and every descendant it stranded,
  so a forced cascade leaves an audit trail instead of vanishing without a trace. A record's own
  `PublishOrchestrator::MODES` `publish` field (used by `content_records_stage`'s `publish`
  action, previously hardcoded to only `single`/`recursive` via a `recursive` boolean) now
  accepts an explicit `mode` string including `subtree` — the guard's own documented remedy
  ("publish the subtree to its new parent first") was otherwise unreachable from that endpoint.
  See
  `docs/en/10_publishing-and-stages.md#unpublishing-or-archiving-a-hierarchy-record-the-descendant-cascade-guard`.
- **(#75)** `BatchProcessor::verifyRollback()` (#70) only re-checked `created` results after a
  claimed atomic rollback — a `deleted` op's id was retained in the results array too, but its
  verifiability depends on the delete mode, so it was left unverified rather than half-checked.
  Now verified when the check is actually meaningful: `mode: "archive"`, or any mode at all on
  an unversioned class (every mode converges on a real `delete()` there) — both reach the draft
  row, so a genuine rollback restores it and its continued absence means the delete committed
  for real despite the claim. `mode: "unpublish"` on a versioned class is still correctly
  skipped: it only ever touches the live stage, so checking draft would read as falsely "fine"
  regardless of the real outcome. Also swapped `BatchProcessor::fetch()`'s deprecated
  `DataObject::get_by_id()` for `DataObject::get($className)->byID(...)`, matching
  `verifyRollback()`'s own style (spotted while touching this file; unrelated deprecated call
  sites elsewhere in `src/` are out of scope here). Spec bumped to `v1.6`.

## [Unreleased] — 1

Carried over verbatim from branch `1`'s own CHANGELOG as of this merge (#106) — not this
branch's own history. Branch `1` (formerly `ss5`) tracked branch `2` (formerly `1`) via
`git merge origin/2`, never a cherry-pick, and carried every entry above plus the SS5-specific
differences below; its baseline is SilverStripe `^5.2`, PHP `^8.1`. (The sync direction has since
flipped — this branch now merges *from* branch `1`, not the reverse; see #105/#106 and the
README's Branch policy section for what's allowed to permanently differ between the two
branches.) Entries below predate the rename (issue #105) and use each branch's own then-current
name; kept as-is rather than rewritten, per this file's own no-history-rewriting rule.

### Fixed
- **(#90, #102)** `PublishOrchestrator::publishSubtree()` had two real gaps: no per-descendant
  authorization check (a token scoped to `Page` could publish a descendant of a subclass whose
  own `api_access` only grants `read`, or a member without CMS access to a specific child page
  could publish it via an ancestor they can edit — #90), and no way to avoid resurrecting a
  deliberately-unpublished descendant when publishing a live ancestor's subtree (#102). Fixed
  together since both live in the same walk:
  - `publish()`/`publishSubtree()` now require a `Member` and authorization-check every
    descendant (`checkClassAccess`/`checkRecordAccess`, `action` verb) before writing anything —
    a two-pass design (collect + check the whole subtree, then publish) so a permission gap
    partway through refuses the whole call rather than leaving earlier descendants live with no
    way to undo it. `RecordActionsHandler`, `PageHandler`, `CompositionService`, and
    `RecordWriter` all pass the acting member through.
  - `mode: "subtree"` gained `liveOnly` (skip a descendant branch — no publish, no recursion —
    that isn't already live) and `dryRun` (preview the would-publish set, no writes) request
    body fields on the `publish` record action. **Breaking for existing callers**: both are
    `400 PAYLOAD_INVALID` on any mode other than `subtree` — an earlier version of this fix
    silently ignored them there instead, which meant `{"dryRun": true}` with no `mode` (or any
    non-subtree mode) performed a real write while the response claimed a preview; caught via
    `/review-pr` before merge. MCP spec bumped to `v1.8` to document both.
  - A real (non-`dryRun`) `subtree` call keeps the normal serialized-record response but adds
    `meta.published`: the same `[{id, className}, ...]` list a `dryRun` call would preview, so a
    real `liveOnly` call still reports what it actually touched (there's no separate skipped
    list — a `liveOnly`-skipped descendant simply doesn't appear).
  - `RecordWriter::write()` now runs `publish()` inside the same DB transaction as the field
    write and relation writes, so a `subtree` descendant-authorization failure there rolls back
    the field write too, rather than leaving it committed while the batch op reports "error".
  - `docs/en/10_publishing-and-stages.md`'s existing recommendation to use `subtree` before
    unpublishing an old wrapper now carries the resurrection-risk warning and the `liveOnly`
    fix, rather than silently recommending a footgun.
- **(#108)** `PublishOrchestrator`'s class docblock, and the matching passage in
  `docs/en/10_publishing-and-stages.md`, framed `publishRecursive()` not cascading into owned
  Elemental blocks as an SS6-specific fact. Issue #91's empirical test confirmed it's identical
  on both branches — reworded both to say so, and fixed a second inaccuracy in the same
  docblock/doc passage that #91 also flagged: text nearby asserted `publishRecursive()` cascades
  to owned relations generally, which doesn't hold for the Elemental relation specifically.
  (#107, the four `Tasks/Support/*` docblocks tracked alongside this one for the same "pending a
  follow-up port" staleness, turned out to already be correct — fixed as a side effect of the
  #105 branch-rename sweep.)

### Added
- **(#76)** `Dynamic\ContentApi\Security\ContentApiGrantExtension`, ported from branch `1` — see
  the shared `[Unreleased]` entry above. No `Tasks/Support/ServiceAccountProvisioner` exists on
  this branch yet (pre-#65 extraction), so the equivalent wording change lives inline in
  `SetupServiceAccountTask.php` instead. **Deviation from branch policy**: ported via cherry-pick
  rather than `git merge origin/1`, since branch `1`'s source PR (#77) was still open at the time.
  ~~Re-sync via a real merge once #77 merges~~ — superseded by the #81 entry below: #77 has since
  merged, but the pending sync now also covers #65 and #70, neither of which is on this branch
  yet. A real `git merge origin/1` at this point would additionally drag in #65's ~180-line
  task-signature rewrite (the exact files the README's Branch policy section already flags as a
  deliberate, hand-ported SS5/SS6 divergence point) and all of #70 — both unrelated to whatever
  prompted the next port. Treat a real merge as its own separate, scoped piece of work, not a
  side effect of porting one more branch-`1` fix.
- **(#81)** `subtree` publish mode and the descendant-cascade guard (**#71**, PR #79 on branch
  `1`), ported here. `PublishOrchestrator.php`, `RecordActionsHandler.php`,
  `schema/endpoints.json`, and `docs/en/10_publishing-and-stages.md` were byte-identical to
  branch `1`'s pre-#79 state, so those landed verbatim. Branch-specific adjustments:
  - `ErrorCode.php`: `UNPUBLISH_STRANDS_DESCENDANTS` added independently of `ROLLBACK_UNVERIFIED`
    (#70), which isn't on this branch.
  - `RecordWriter.php`: only the `force` param/threading ported — the file's existing
    `SilverStripe\ORM\ValidationException` import (SS5 namespace) is untouched.
  - `BatchProcessor.php`: applied as a content-based edit (the file differs from branch `1` by
    ~99 lines, entirely due to #70's absence); #79's own change here is a self-contained 3-line
    `force`-threading addition.
  - `schema/endpoints.json`: bumped to `v1.5` with **one deliberate omission** — #79's
    `content_batch` description also added a sentence describing #70's `ROLLBACK_UNVERIFIED`
    verification, which doesn't exist on this branch. Porting it verbatim would have made this
    branch's published MCP spec advertise behavior it doesn't have. Every endpoint/field/enum is
    otherwise identical to branch `1`'s `v1.5`; only that one prose sentence differs.
  - `tests/Control/BatchTest.php`: only the new
    `testBatchDeleteWithUnpublishModeRoutesThroughTheDescendantGuard()` test + its two imports
    landed. #79's only other change to this file was a cosmetic multiline reformat of an array
    literal inside `testUnverifiedRollbackReportsDistinctlyFromAVerifiedOne()`, a pre-existing
    #70-only test that doesn't exist here — `ApiTestDeprecatingObject`/
    `ForceUnverifiedRollbackBatchProcessor` were already-present, unmodified imports that test
    used, not something #79 added.
  - **Framework-behavior verification**: unlike #76's port (which found a real `canDelete()`
    divergence), this guard's three load-bearing mechanisms
    (`Hierarchy::getDescendantIDList()`/`AllChildren()`, `Versioned::doUnpublish()`/`doArchive()`,
    `SiteTree::onBeforeDelete()`'s `enforce_strict_hierarchy` cascade) were confirmed
    byte-identical or semantically identical across three real installs, checking the actual
    packages each mechanism lives in (not just `silverstripe/versioned`, since
    `SiteTree::onBeforeDelete()` is `silverstripe/cms` and `Hierarchy` is `silverstripe/framework`):
    branch `1`'s testbed (`cms` 6.2.1, `framework` 6.2.2, `versioned` 3.2.1 — pinned releases),
    this branch's constraint floor `^5.2` as actually installed on `mathedleadership` (`cms`
    5.2.x-dev@c77a4c9, `framework` 5.2.x-dev@862a65e, `versioned` 2.2.x-dev@5bb8eb0 — dev-branch
    aliases, not tagged releases, despite `^2.2` reading like a floor pin), and a real SS5 site,
    `youth-sailing` (`cms`/`framework` 5.4.x-dev, `versioned` 2.4.x-dev) — no divergence found,
    confirmed live against `youth-sailing`.
  - **Deviation from branch policy, again**: cherry-picked rather than `git merge origin/1`, for
    the reasons in the #76 note above (a real merge would drag in #65 and #70, unrelated to this
    fix). See the follow-up merge-sync issue this entry links to on GitHub.
- **(#96)** Real `git merge origin/1` landed — the sync both entries above deferred. Brings #65
  (task-service extraction), #70 (rollback verification, output buffering), and #75 (archive-mode
  rollback verification) onto this branch for the first time, plus a fresh #64 (Elemental
  element-placement enforcement) that landed on branch `1` after #81. `ErrorCode.php`,
  `schema/endpoints.json` (now `v1.7`), `Registry/ElementPlacementPolicy.php`,
  `RecordWriter.php`'s placement check, and `WriteApplicator.php`'s `ElementalArea` FK guard all
  merged in verbatim — no SS5-specific divergence found in any of them. Closes the "still needed"
  real-merge caveat both the #76 and #81 entries above left open.

### Changed
- Tasks invoke via SS5's legacy `sake dev/tasks/<Segment> key=value` syntax, not branch `1`'s SS6
  `sake tasks:<Segment> --flag` syntax.
- `colymba/silverstripe-restfulapi` comes from `dynamic/silverstripe-restfulapi` `^5.0`, a
  maintained fork of silverstripeltd's `feature/v5` branch fixing 4 calls to methods removed in
  SilverStripe 4+ (`Member::login()`/`logout()`, `DataObject::stat()`). See
  [docs/en/upstream-issues.md](docs/en/upstream-issues.md).
- **(#96)** `MintApiTokenTask`/`SetupServiceAccountTask` now delegate to the same branch-neutral
  `Tasks/Support/ApiTokenMinter`/`ServiceAccountProvisioner` services branch `1` uses (#65 above),
  kept as thin `run($request)` adapters instead of ~180 lines of duplicated inline logic each.
  `TaskResultRenderer` (branch `1`'s Symfony `Command`/`PolyOutput` rendering glue) is SS6-only and
  not present here — these adapters `echo` `TaskResult::$lines` directly instead. The two wording
  changes #65's shared entry above describes now apply on this branch too, with one further
  translation on top: `ApiTokenMinter`/`ServiceAccountProvisioner`'s own message text names
  branch `1`'s SS6 `--flag` syntax (`--email`, `--group`) since the two services are shared —
  each adapter here rewrites that to this branch's `key=value` syntax before it reaches the
  operator, so a `sake dev/tasks/` user is never told to pass a flag this branch's
  `run($request)` entry point doesn't accept. Their previously monolithic tests split the same
  way branch `1`'s did: behavioral coverage (group creation, idempotence, healing,
  duplicate-title refusal, validation) moved to the branch-neutral
  `tests/Tasks/Support/ServiceAccountProvisionerTest.php`; `tests/Tasks/*TaskTest.php` now cover
  only the `run($request)` adapter's own request-var parsing, syntax translation, and output.

### Docs
- **(#76)** Ported the `04_security-model.md` class-level-gate correction above, plus one
  genuine branch-specific divergence found while verifying live against a real SS5.2 site
  (`silverstripe/versioned` `2.4.x-dev`): unlike branch `1`, `Versioned` has no `canDelete()`
  override on this branch's dependency version at all — only a deprecated `canArchive()` whose
  own docblock says to use `canDelete()` instead on the version branch `1` depends on. A class
  declaring only the `delete` verb can therefore archive an already-published record on this
  branch, where it cannot on branch `1`. See `ContentApiGrantExtension`'s "BRANCH NOTE" docblock
  and `ContentApiGrantExtensionTest::testCanDeleteOnAPublishedRecordDoesNotNeedTheEditGrantHere()`.
- **(#81)** See the shared `[Unreleased]` → `### Fixed` entry above for #71's descendant-cascade
  guard — identical on this branch, no divergence found (see the `### Added` entry above for the
  verification detail). `#72` (test DB isolation) and `#70` (output buffering, rollback
  verification) were separate, still-unported branch-`1` fixes not included in this port — both
  landed via #96 below.
- **(#96)** Resolved a silent, no-conflict-marker doc duplication the merge itself produced in
  `docs/en/04_security-model.md`: both branches had independently added a grant-extension section
  at slightly different offsets, so a plain `git merge` appended both rather than conflicting.
  Kept this branch's SS5-correct `Versioned::canDelete()` note, dropped branch `1`'s duplicate
  (which asserts the opposite behavior). Also expanded the README's "Branch policy" list of what's
  allowed to permanently differ — it previously covered only composer constraints, task
  entry-point signatures, and requirement statements; now also names PHP-floor-dependent type
  declarations (`?bool` here vs `true|null` on branch `1`, since standalone `true` as a type needs
  PHP 8.2+) and SS6-only task-rendering glue (`TaskResultRenderer`) being absent here. Also
  corrected `Tasks/Support/ApiTokenMinter`/`ServiceAccountProvisioner`'s class docblocks, which
  still described `ss5`'s adapters as carrying inline logic "pending a follow-up port" — stale as
  of this merge; the same correction is needed on branch `1`'s copies, tracked as a follow-up.

## [1.4.0] - 2026-07-17

### Added
- `sake tasks:SetupContentApiServiceAccount --group="X"` (add `--populate` too if needed) —
  idempotently provisions a service-account Group with `CONTENT_API_ACCESS` +
  `VIEW_DRAFT_CONTENT` always, `CONTENT_API_POPULATE` with `--populate` (#42).

### Fixed
- Archive was gated through the same check as publish/unpublish (`canEdit()`), so any
  member/class granted the `action` verb could silently archive without `canDelete()`
  (#45). `RecordActionsHandler::recordAction()` now computes the verb per action —
  archive maps to `delete` (`canDelete()` at record level, the class's `delete` grant at
  class level); publish/unpublish stay on `action`/`canEdit()`.
- A multirelational polymorphic has_one's `{Name}Relation` disambiguator column (the
  composite field SilverStripe uses to tell which reciprocal has_many a record belongs
  to) was unguarded — a client could write an arbitrary string into it via batch upsert,
  and it leaked in schema introspection and GET responses (#34). Now guarded the same
  way as the existing `{Name}Class` companion column: rejected as `READONLY_FIELD` on
  write, excluded from schema and flat-fields-map responses. `RecordSerializer` also now
  excludes `{Name}Class`/`{Name}Relation` for the plain (non-multirelational) polymorphic
  form, a pre-existing leak there too.

### Docs
- Documented that a service account needs `VIEW_DRAFT_CONTENT` alongside
  `CONTENT_API_ACCESS` to read back its own draft-only writes (#42).
- Comprehensive `docs/en/` reference buildout (16 pages: installation through
  architecture/testing); `README.md` trimmed to a scannable entry point linking into it
  (#44).

## [1.3.0] - 2026-07-16

Found and fixed while recreating a real Essentials homepage end-to-end through the
content API immediately after 1.2.0.

### Added
- `filePath` as an alternative to `base64` on `content_asset_upload`'s spec (#39). Lets an
  MCP client resolve a local file path itself (reading and base64-encoding it before the
  request is sent) instead of requiring the caller to reproduce the entire base64 payload
  as literal text — the companion `dynamic/silverstripe-content-api-mcp` release
  implements the client-side resolution.
- Restored a `relations` field description on `content_batch`/`content_compose_page`'s
  spec documenting the polymorphic has_one `{"class", "id"|"externalId"}` hint
  requirement — previously only ever patched into the MCP repo's bundled spec copy, never
  fed back here, so a spec re-sync had silently dropped it downstream.

### Fixed
- `CompositionService::publishAll()` called `publishSingle()` unconditionally on the area,
  every top-level element, and every has_many child (#37). Any child model that isn't
  Versioned — e.g. `Dynamic\Elements\StatCounters\Model\StatCounter`, a plain `DataObject`
  and real has_many child of the stock `ElementStatCounters` block — crashed the whole
  composition with a `BadMethodCallException`. Now routes through
  `PublishOrchestrator::publish()` (mode `single`), the same "is this record publishable"
  check already used everywhere else on this surface, instead of a second, divergent
  duck-typed check.

## [1.2.0] - 2026-07-15

Security- and correctness-focused release closing every issue found during a full
self-audit of branch `1` (#20–#26), plus the fail-open permission-context bug and
composition write-path authz gaps from the immediately preceding 1.1.0 line
(#18, #27, #19). No endpoint routes, request/response envelope shapes, or config keys
changed — this is a drop-in upgrade from `1.x-dev`/1.1.0 for any consumer already on
branch `1`.

### Fixed

- **List reads leaked hidden-record existence and could silently short-page** (#20).
  `GET records/$ClassRef` computed `meta.total` and applied pagination before
  `canView` filtering — a caller could infer the existence/count of records they
  couldn't view, and a page could come back shorter than requested with no way to
  page around the gap. Visibility is now resolved before total/pagination, bounded to
  the requested page size rather than materializing the whole visible set.
- **Exception messages leaked outside dev/test environments** (#21). Four call sites
  (`CompositionService` page/child writes, `PageHandler` conversion, `LinkTransformer`
  link writes) embedded raw `ValidationException` text in `all`-environment responses,
  bypassing the controller's intended dev/test-only gate. All now route through a
  shared, structured `ApiError::fromValidation()` mapping.
- **Two silent error swallows made misconfiguration indistinguishable from empty
  state** (#22). A broken has_many/many_many relation read and a
  `WriteGuardExtension` payload re-encode failure both previously degraded silently;
  both now log (deduped per relation/request) and the re-encode failure fails the
  request loudly rather than falling back to the unfiltered payload.
- **A polymorphic has_one's write path had three related gaps**: duplicated
  class-hint resolution logic between `WriteApplicator` and `PermissionPolicy` (#24,
  now unified in `ClassRegistry::resolvePolymorphicHint()`); the companion
  `{Name}Class` column wasn't independently allowlist-gated, and could be set
  directly with no `ClassRegistry` validation at all (#25); and colymba's native
  `/api/$Model` surface had no working way to set a polymorphic has_one at all,
  since colymba's deserializer has no concept of the `{"class","id"}` payload shape
  (#23, now translated into the raw columns colymba already understands).
- **GET responses for a polymorphic has_one pointing at an unregistered class** now
  omit the `"class"` key (with a logged warning) instead of emitting a misleading
  `null` or leaking the model's internal FQCN (#26).
- Composition writes conflated server-derived fields (e.g. an element's `ParentID`)
  with user input, and composition children had no class-level ACL at all
  (module #27, #19) — fixed via a dedicated trusted `internalFields` write channel.
- A fail-open bug in `PermissionPolicy::buildCreateContext()` (module #18) and a
  polymorphic has_one create-path crash (module #17) from the 1.1.0 line.

### Added

- `Dynamic\Essentials\Service\ColorTokenResolver` delegation — the `$palette()`/
  `$button()` color-token algorithm is now shared with
  `dynamic/silverstripe-essentials-tools` instead of duplicated.

## [1.1.0] - 2026-07-10

Rearchitected onto `colymba/silverstripe-restfulapi` for token auth and generic CRUD
(`/api`), with this module's own `/content-api/v1` surface layered on top for
stage-aware reads, batch operations, atomic page compositions, and asset ingestion.
See the README's "Upgrading from 1.0.x" section for the token/endpoint migration.

## [1.0.0] - 2026-07-10

Initial release: token auth, class registry, read/write CRUD, publish orchestration,
batch operations, atomic page compositions, asset upload/read, schema introspection,
color tokens, and apply-template.

[2.10.0]: https://github.com/dynamic/silverstripe-content-api/compare/2.9.0...2.10.0
[2.9.0]: https://github.com/dynamic/silverstripe-content-api/compare/2.8.0...2.9.0
[2.8.0]: https://github.com/dynamic/silverstripe-content-api/compare/2.7.0...2.8.0
[2.7.0]: https://github.com/dynamic/silverstripe-content-api/compare/2.6.0...2.7.0
[2.6.0]: https://github.com/dynamic/silverstripe-content-api/compare/2.5.0...2.6.0
[2.5.0]: https://github.com/dynamic/silverstripe-content-api/compare/2.4.0...2.5.0
[2.4.0]: https://github.com/dynamic/silverstripe-content-api/compare/2.3.0...2.4.0
[2.3.0]: https://github.com/dynamic/silverstripe-content-api/compare/2.2.0...2.3.0
[2.2.0]: https://github.com/dynamic/silverstripe-content-api/compare/2.1.0...2.2.0
[2.1.0]: https://github.com/dynamic/silverstripe-content-api/compare/2.0.0...2.1.0
[2.0.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.4.0...2.0.0
[1.11.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.10.0...1.11.0
[1.10.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.9.0...1.10.0
[1.9.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.8.0...1.9.0
[1.8.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.7.0...1.8.0
[1.7.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.6.0...1.7.0
[1.6.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.5.0...1.6.0
[1.5.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.0.0...1.5.0
[1.4.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.3.0...1.4.0
[1.3.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.2.0...1.3.0
[1.2.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.1.0...1.2.0
[1.1.0]: https://github.com/dynamic/silverstripe-content-api/compare/1.0.0...1.1.0
[1.0.0]: https://github.com/dynamic/silverstripe-content-api/releases/tag/1.0.0
