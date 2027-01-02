# Changelog

## Unreleased

## 2.25.14 - 2027-01-01

- **The page of a run whose input or result nests very deeply opens.** It
  failed from 512 levels on. The page now says that the value is too large or
  nested too deeply to show, for every value that the Server names so (Server
  3.84.0: over 24 levels or 2 MB).
- **The capacity evidence says that the number of projection repairs is unknown**
  when one of the projections wasn't checked. Before, it gave the sum of the
  others.
- **Workers are no longer marked as if they lacked a required marker** when the
  Server names none. Server 3.85.0 leaves the field out, because it was always
  the same.

## 2.25.13 - 2026-12-31

- **Security:** the standalone service image requires `sqlite-libs`
  `3.54.1-r2` or newer (CVE-2026-154739 and CVE-2026-154740, HIGH). Both
  faults are in SQLite's full-text search (FTS5) and need someone who can run
  their own SQL or supply a crafted database file. Waterline uses no FTS5
  table and runs no SQL from its users, so we know of no way to reach them
  through its pages or API.
- **Security:** the image's lock updates four packages that Laravel brings
  in: `egulias/email-validator` to 4.0.7 (GHSA-gqww-hx7q-rvqm and
  GHSA-8fc8-4g95-gg3h, HIGH), `league/commonmark` to 2.13.2
  (GHSA-5gh6-chcf-gvwv, medium), `nesbot/carbon` to 3.17.0
  (GHSA-5cvh-686p-h46c, medium, and GHSA-3hfg-7jjg-93f8, low) and
  `nette/utils` to 4.1.7 (GHSA-hccp-p4jh-xqp3, low). Waterline sends no mail,
  checks no email addresses, renders no Markdown and calls none of the
  affected functions of the other two.
- **Cancellation:** a run whose workflow ended before it was given a requested
  cancellation shows the cleanup outcome "Too late" (Server 3.79.0).

## 2.25.12 - 2026-12-22

- **Security:** the standalone service image's lock updates
  `league/commonmark` from 2.10.11 to 2.11.1 (GHSA-3jp3-hwvj-8g9p, medium).
  The 2.25.11 image contains 2.10.11, an affected version, because Laravel
  requires the package. The fault needs an application that renders untrusted
  Markdown. Waterline renders none, so it isn't reachable through Waterline's
  pages or API. The image smoke accepts the new lock seal.
- **Image build:** Alpine v3.24 now serves the fixed `sqlite-libs`
  `3.54.1-r1` and `busybox` `1.37.0-r35` packages for both architectures, so
  the image installs Alpine's own packages again and `docker/aports/` is gone.
  The version floors stay.

## 2.25.11 - 2026-12-20

The `2.25.10` tag exists, but its image was never published: its arm64 build
failed the release scan on CVE-2026-119586. 2.25.11 ships the 2.25.10 changes
listed below, plus these fixes.

- **Security:** the standalone service image requires `sqlite-libs`
  `3.54.1-r1` or newer (CVE-2026-119586, HIGH) and `busybox`,
  `busybox-binsh` and `ssl_client` `1.37.0-r35` or newer (CVE-2026-124747
  and CVE-2026-38754, HIGH, among others). Alpine v3.24 served these for
  x86_64 but not for aarch64, so the image now builds both packages itself
  on both architectures. It uses Alpine's own 3.24-stable recipes, kept
  byte for byte in `docker/aports/`: `main/sqlite` from aports commit
  `89bcb58d` and `main/busybox` from `6886ccb0`. `docker/aports/SHA256SUMS`
  pins every file, and abuild checks each source against the recipe's
  SHA-512 sums. The sqlite3 command-line shell, where CVE-2026-119586 is,
  is not installed in the image.

## 2.25.10 - 2026-12-17

The 2.25.10 image was never published. 2.25.11 ships these changes.

- **Security:** the standalone service image's lock updates
  `guzzlehttp/guzzle` from 7.17.5 to 7.19.1 and `guzzlehttp/psr7` from
  2.13.7 to 2.13.8. Guzzle 7.19.1 fixes PKSA-m2sm-vwsc-j9wy
  (GHSA-jxpx-53gf-mvvw, reported 2026-12-17). The image smoke accepts the
  new lock seal. The image ships the fix in the next patch release.
- **Security:** the frontend build moves Vite from 7.3.7 to 7.3.8, fixing
  GHSA-p4f5-76q4-ffq7 (critical, development server only). The built assets
  are byte-identical.

## 2.25.9 - 2026-12-16

- **Deprecated:** the standalone `durableworkflow/waterline` service image.
  Durable Workflow Server 3.52.1 serves Waterline itself
  (`DW_WATERLINE_ENABLED=true`), so the image is deprecated as of that
  release (announced 2026-12-11). It gets security fixes until 2027-06-30 and
  is unsupported after that. The
  [migration guide](https://durable-workflow.com/docs/waterline-migration/) maps every `WATERLINE_*` setting to its
  replacement or says why it is gone. The `durable-workflow/waterline`
  Composer package 2.x is not deprecated: it is frozen but supported, with
  security fixes, no new features and nothing removed. The README and
  `SERVICE_MODE.md` carry the notice.
- **Security:** the standalone service image's lock updates
  `symfony/error-handler`, `http-foundation`, `http-kernel`, `mailer`,
  `mime` and `routing` from 7.4.26 to 7.4.27. That release fixes the Symfony
  advisories Packagist published on 2026-12-16, among them
  PKSA-4zzt-jcfh-tjrm (`symfony/routing`). The image smoke accepts the new
  lock seal.

## 2.25.8 - 2026-12-11

- **Security:** the standalone service image updates Laravel from 12.76.0 to
  12.77.0, which fixes the `whereRelation()`/`wherePivot()`/`whereNot()`
  operator injection (GHSA-4829-mfp9-g3rr). The image's audit no longer
  records that advisory as reviewed, and its lock now requires Laravel
  12.77.0 or newer.
- The current product tuple approves Workflow 2.51.1 (was 2.51.0) as
  Waterline's embedded peer. Development and CI qualify against Workflow
  2.51.1, and the Laravel 12 cell and the Laravel 12 qualification hosts move
  to Laravel 12.77.0. The root and qualification-host audits no longer ignore
  GHSA-4829-mfp9-g3rr.

## 2.25.7 - 2026-12-10

- **Security:** the standalone service image updates Laravel from 12.75.0 to
  12.76.0, Guzzle from 7.16.1 to 7.17.5 and Carbon from 3.15.1 to 3.15.2 for
  the advisories reported against them. Laravel 12 has no fix for the
  `whereRelation()`/`wherePivot()`/`whereNot()` operator injection
  (GHSA-4829-mfp9-g3rr); Waterline never calls those methods, so the image's
  audit records that one advisory as reviewed.

## 2.25.6 - 2026-12-09

- **Security:** the standalone service image requires `sqlite-libs` at Alpine
  version `3.54.1-r0` or newer to address CVE-2026-119373, CVE-2026-119374
  and CVE-2026-119379.

## 2.25.5 - 2026-12-07

- **Security:** update the bundled Vue I18n graph from 11.4.16 to 11.4.26
  for GHSA-9qc3-h48f-7h96 and GHSA-786j-gfwp-vhm5, and rebuild the
  committed production assets. (#382)
- Keep the contrast acceptance seed self-contained and fail closed when its
  terminal-run fixtures cannot be created. (#382)

## 2.25.4 - 2026-12-03

- **Security:** the standalone service image installs Laravel 12.75.0, which
  incorporates the framework fixes for GHSA-cq3g-fj94-c8p3 and
  GHSA-8h64-cpq2-9h2g. (#377)

## 2.25.3 - 2026-12-02

- **Security:** the standalone service image requires BusyBox, its shell,
  and `ssl_client` at Alpine version `1.37.0-r32` or newer to address
  CVE-2026-140044.

## 2.25.2 - 2026-12-02

- Run details show when Workflow resolved the current run from child retry
  lineage. Unknown source values appear as received.

## 2.25.1 - 2026-12-01

- **Security:** the standalone service image requires Alpine's patched
  OpenSSL 3.5.9-r2 or later (`libcrypto3`, `libssl3`, `openssl`) for
  CVE-2026-124709 and `libxml2` 2.13.9-r5 or later for CVE-2026-11979.

## 2.25.0 - 2026-11-29

- Run details, timelines, activity results, update diagnostics and schedule
  details identify protected values. The operator UI labels them without
  opening the payloads. The standalone service image bundles PHP SDK 3.35.0
  for keyless observation of protected Server values. (durable-workflow/.github#217)

## 2.24.0 - 2026-11-29

- Workflow lists and saved views accept Server visibility query expressions.
  Embedded mode uses the scoped parser from Workflow 2.45.0. Service mode sends
  the expression to the selected Server namespace together with the other
  list filters. (durable-workflow/.github#224)

## 2.23.0 - 2026-11-23

- Run detail shows the recorded build transition and links to the exact
  predecessor or successor run. A current promotion refusal shows the task
  attempt and scheduled retry when the runtime supplies them.
  (durable-workflow/workflow#880)

## 2.22.0 - 2026-11-22

- Service-mode run diagnostics show when every worker eligible for a ready task
  reports zero free slots. The finding clears when a matching worker reports a
  free slot. ([Server #579](https://github.com/durable-workflow/server/issues/579))

## 2.21.0 - 2026-11-21

- Service-mode workflow lists show the task type and queue when the Server
  reports ready work that none of the active pollers supports. The marker
  clears when the Server no longer reports the condition. Older Servers can
  continue to serve these lists. ([Server #535](https://github.com/durable-workflow/server/issues/535))

## 2.20.0 - 2026-11-21

- Run lists and details show repeated workflow task lease loss when the
  runtime supplies the diagnostic. The dashboard reports affected runs and
  tasks. Embedded and service-mode lists can filter these runs when their
  backend supports it (#339, #346, #347).
- The standalone service image bundles PHP SDK 3.24.0. Service-mode filtering
  uses its pagination support with Servers that advertise
  `task_attention_workflow_list`.

## 2.19.2 - 2026-11-21

- **Security:** the standalone service image requires Alpine's patched
  `libxml2` 2.13.9-r3 or later for CVE-2026-86144.
- Image scan failures report the high and critical package versions in CI.

## 2.19.1 - 2026-11-21

- Service-mode health identifies incomplete worker rosters when the runtime
  reaches a read limit, even without a continuation token. Run details tell
  operators when the runtime returned a partial activity list (#343).

## 2.19.0 - 2026-11-19

- **Security:** the standalone service image is built on PHP 8.3.37 (was
  8.3.36), pinned by digest, for the PHP security releases of 2026-11-19
  (#338). The image serves with PHP's CLI built-in server, so the FPM and CGI
  fixes don't apply; the applicable 8.3.37 fixes (timezone cache, sessions,
  http stream wrappers and PHAR) are low or conditional. The standalone lock's
  platform follows the new runtime, and the PHP 8.2 CI container runtime uses
  PHP 8.2.36. Upgrade the image even if you don't need the features below.
- The Schedules page refreshes external changes without a page reload (#310).
  It shows the latest run's current status separately from the recorded Last
  Result, and keeps filters, the page, open dialogs and forms. In service mode,
  a schedule list that carries dispatch summaries (server#1014) is refreshed
  with one list call every three seconds and no per-schedule describes; older
  or mixed pages keep the per-schedule reads and a thirty-second cadence.
  Embedded mode reads the current run with bounded metadata queries.
- The Version usage page reads open-run version usage in embedded mode with
  Workflow 2.29.0 or later, and in service mode with PHP SDK 3.19.0 or later
  against Server 3.12.0 or later (#325, #326, #333). Older backends return an
  explicit unavailable response without counts.
- Service-mode worker health reads every page of the native Server 3.13.0
  paged worker list through the PHP SDK's `listAllWorkers()` when the installed
  SDK provides it, up to 50 pages per roster (#334, server#553). Older Servers
  still answer with one response. An incomplete roster, from the page bound or
  an SDK that reads only the first page, adds a `worker_list_complete` warning
  check.
- The service image bundles PHP SDK 3.22.0 (was 3.16.0), and development, CI
  and the Laravel 12 and 13 cells qualify against it (#335, #336, #340). SDK
  3.22.0 adds `Client::signalWithStart()` and durable
  `WorkflowContext::signalExternalWorkflow()`, which need native Server 3.15.0
  or later; Waterline itself uses no new API from it. The install command
  Waterline suggests when service mode starts without an SDK now asks for
  `^3.22`, the SDK Waterline is qualified against; 3.20.0 added
  `listAllWorkers()` and 3.19.0 added `workflowVersionUsage()`. Waterline
  still accepts installed SDKs matching `^2.0 || ^3.0`.
- CI and release qualification only, with no change to the package or image:
  the bound PHP setup is pinned to the 8.3.37 archive repair (#337), the
  frontend audit accepts only the reviewed unpatched picomatch advisory (#332),
  and published browser acceptance keeps its Node tooling in an owned path and
  retains bounded diagnostics on failure (#327-#331).

## 2.18.1 - 2026-11-13

- The standalone service image requires and locks Laravel 12.72.0 to include
  the task-output and temporary signed-URL security corrections (#311, #312).
  The library's independent Illuminate support range is unchanged. The service
  image keeps PHP SDK 3.16.0; the other production dependency pins stay fixed.
- Active Laravel 12 and 13 qualification hosts use 12.72.0 and 13.41.0, with
  checks against older current-framework pins. Historical Laravel 9–11
  compatibility cells keep their existing scope and audit policy.

## 2.18.0 - 2026-11-13

- Service mode shows each task queue's activity dispatch state on the Workers
  page when the Server reports it (#299, #301): a paused badge, the reason,
  who paused it and when, and the last resume. **Pause activities** (with an
  optional reason of at most 1000 characters) and **Resume activities** are
  offered in operator access mode when the Server advertises
  `task_queue_activity_dispatch_pause`. This needs native Server 3.8.0 or later
  and PHP SDK 3.16.0 or later, which the service image now bundles (#303). A
  pause stops new activity leases on that queue only: ready tasks keep their
  attempt count, deadlines keep running, and workflow tasks, signals, queries
  and updates are delivered as before. `already_paused` and `not_paused` are
  shown as information; a 403 from the Server, a 422 and a missing capability
  each get their own message. Published PHP Server 2.x, older native servers,
  older SDKs and embedded mode show the queues as before, and the card says
  why the actions are unavailable where the Server reports the state.
- The Workers page lists which namespaces an embedded app refused and by which
  path (#298, #302). With Workflow 2.27.0 or later, when the
  `namespace_scope_refusals` check warns, it shows the refused work by
  namespace and path (queued job, repair, timeout or schedule tick) with counts
  and when each was last seen, next to the namespaces the app serves. Add a
  namespace the app should serve to `DW_V2_NAMESPACES`. The names appear only
  to a viewer the host's `Waterline::auth` gate admits, and are always hidden
  when `WATERLINE_ALLOW_UNAUTHENTICATED=true`; the counts by path remain. A
  Waterline scoped to one namespace only sees refusals of that namespace.
- The service image bundles PHP SDK 3.16.0 (was 3.9.4), and the install
  command Waterline suggests when service mode starts without an SDK now asks
  for `^3.16` (#303). Waterline still accepts installed SDKs matching
  `^2.0 || ^3.0`.
- Development and CI qualify against Workflow 2.27.0 and PHP SDK 3.16.0
  (#302, #303). Workflow 2.21.0 and later, and the SDK's Laravel bridge from
  3.10.0, need Laravel 12.69 or later, so the Laravel 9, 10 and 11 cells keep
  Workflow 2.16.0 or 2.20.3 and SDK 3.9.4. The Laravel matrix pins both per
  cell.
- The service-image build and publish workflows turn off APT retries before
  installing skopeo on hosted runners (#300, CVE-2026-109518). The published
  service image is unchanged by this.

## 2.17.0 - 2026-11-12

- The dashboard shows replay-blocked runs next to repair-needed runs: the count,
  the oldest age and a link to the running list filtered to the
  `workflow_replay_blocked` liveness state (#292). It needs Workflow 2.24.0 or
  later. When the backend doesn't report the metric, which includes native
  Server today (server#1154), the card stays hidden instead of showing 0.
- Embedded Waterline accepts schedule visibility queries, such as
  `WorkflowType = "orders.process" AND Status = "paused"`, when the host has
  Workflow 2.21.0 or later (#226). The schedules screen shows the query field
  whenever the backend supports it. Older Workflow versions still refuse
  queries with 501, and the field stays hidden.
- Run detail's "Collapse" links toggle with Space as well as Enter, and the
  dashboard's status table has screen-reader column headers (#293).
- A failed save of the selected workflow view as the default no longer
  surfaces as an unhandled promise rejection (#293).
- The development container and CI fetch their signing keys and Microsoft
  repository packages over HTTPS only and check reviewed SHA-256 values
  (#291, #294, #295). The published service image is unchanged by this.

## 2.16.0 - 2026-11-11

This release carries a security fix for the standalone service image. The
2.15.0 image on Docker Hub was never announced and ships the vulnerable
Symfony 7.4.21, as does 2.14.0. If you run either, upgrade to 2.16.0.

- Security: the service image's standalone lock moves symfony/http-foundation
  (7.4.21), symfony/http-kernel (7.4.14) and symfony/routing (7.4.13) to the
  fixed 7.4.23 release (#279, #280). This resolves CVE-2026-118514,
  CVE-2026-118516 and the related PKSA advisories in the November 4 Symfony
  batch. No other package in the lock changes. Embedded installs use the host
  application's own lock: update Symfony there.
- Saved workflow views can filter by start time (#213, #278). A view keeps
  either a rolling look-back window, which moves each time it is loaded, or a
  fixed UTC range. The filter applies before pagination in embedded v2 and
  service-mode lists and excludes runs without a start time. Saved views from
  earlier versions still load.
- Run details note each failure message that was shortened for display (#281).
  The preview keeps up to 512 characters without splitting a character; the
  stored failure is unchanged.
- Schedules no longer show an older retained skip as the latest outcome when
  the detail read fails (#222, #288). Waterline shows "Outcome not reported"
  instead, and successful detail reads take precedence over list fields.
- Development and CI qualify against Workflow 2.20.3 (was 2.20.2).

## 2.15.0 - 2026-11-04

- The service image bundles PHP SDK 3.9.4 (was 3.4.1). Waterline develops
  and tests against Workflow 2.20.2 and SDK 3.9.4 (was 2.5.12 and 3.4.1).
  The SDK upgrade brings Carbon 3.15 into the image. Its dependency lock targets
  the packaged PHP runtime and keeps compatible Symfony 7.4 components.
- Laravel support is unchanged (9 to 13), but Workflow sets what each host can
  run. Laravel 10 to 13 hosts can use Workflow 2.20.x (CI tests 2.20.2). Workflow 2.17.0 and
  later require Laravel 10, so a Laravel 9 host stays on Workflow 2.16.x or
  earlier. CI now tests the Laravel 9 cell with Workflow 2.16.0. Waterline's
  own `composer.json` places no constraint on `durable-workflow/workflow`.
- The Laravel 10 and 11 qualification cells move to the patched 10.50.4 and
  11.57.1, satisfying the minimums Workflow 2.17 and later require.
- Service-mode visibility metadata reports projection schema version 3,
  matching the embedded contract since Workflow 2.15.11.

## 2.14.0 - 2026-11-04

This release restores public per-platform image provenance. Waterline 2.13.2's
image was published without it.

- The service image carries public per-platform provenance again (#241). Each
  platform image has a BuildKit SLSA v1 provenance and SPDX SBOM attestation
  manifest. The publisher also signs GitHub build provenance for the index and
  both platform digests. Published acceptance now refuses a release without
  both. Waterline 2.13.2's image (`sha256:f07ad0fb…fb986`) was published
  without public provenance. 2.12.3 and 2.13.0 carried it.
- A history export of a run whose details were removed by retention is no
  longer marked complete (#257). Waterline's fallback export, used when
  selected-run projections are unavailable, now follows the Core 2.17.0
  contract. It reports `history_complete: false`, adds
  `workflow.details_state` (`retained` or `pruned`) and
  `workflow.details_pruned_at`, and its dedupe key differs from the export
  taken before cleanup. The primary export gets the same fields from
  Workflow 2.17.0 or later. Run detail's retention notice now says the export
  is incomplete, and both export links point to it.
- When service mode starts without the PHP SDK, its message now asks for
  `durable-workflow/sdk:^3.9` instead of `^2.0 || ^3.0`. `^2.0` resolves to an
  SDK outside its supported boundary. Waterline still accepts installed
  `^2.0 || ^3.0` SDKs. `SERVICE_MODE.md` notes the same next to its tested
  `^2.0` example, which moves with the qualified product tuple.
- The schedules view refreshes itself while the top bar's **Auto refresh** is
  on, like the workflow list (#222). A pause, resume or new fire outcome made
  outside the page shows up without a reload. Filters, page, open dialogs and
  forms stay as they are. A refresh never overlaps a read in progress or a
  pending row action, and it waits while the browser tab is hidden. Embedded
  mode refreshes every 3 seconds. Service mode refreshes every 30 seconds,
  because each row's last outcome still needs its own Server describe call
  (durable-workflow/server#1014).
- Command dialogs show refusal reasons and messages from the engine, Server or
  a proxy as plain text (#261). Before, run detail inserted an unknown reason
  code or a backend `message` into the dialog as HTML, for every command. The
  query result title and the workflow list's filter validation messages are
  also shown as text now.
- A command refused with HTTP 501 `backend_capability_unavailable` now reads
  as "Command rejected" with "The connected workflow backend does not support
  this action." Before, run detail treated it like any other server error and
  said the outcome was unknown, although the backend had done nothing.
- Run detail offers **Redrive** on a failed run that the backend reports as
  eligible (durable-workflow/workflow#864). Redrive starts a successor run
  that reuses the failed run's completed steps, then opens it.
  - Embedded mode calls the workflow control plane. It needs a workflow
    package that reports `can_redrive`, such as 2.18.0 or later.
  - Service mode calls `POST /api/workflows/{id}/runs/{run}/redrive` through
    the PHP SDK, and offers the action only when the Server's describe
    response reports `actions.can_redrive: true`.
  - A run without that report never shows the action. A refusal shows the
    engine's or Server's reason in the run's action details.
  - Each confirmation sends one `request_id`, so a retry can't start a second
    successor.
  - The new `redrive` authorization gate follows the `repair` gate when it is
    `null` (the shipped default) or absent. Name a redrive gate to authorize
    redrive separately.
  - An embedded host whose workflow package lacks redrive gets HTTP 501
    `backend_capability_unavailable` instead of an error.
- Run detail labels a redrive lineage link as "Redriven from" on the successor
  run and "Redriven as" on the failed source run, rather than "Parent" and
  "Child". The labels need a workflow package that reports redrive links from
  typed history (durable-workflow/workflow#1008).
- The schedule list filters by workflow type in embedded and service mode. The
  filter combines with the status filter and stays applied while you page
  through results.
- Service mode adds a schedule visibility query filter, which the server
  evaluates. It needs a Server that accepts `workflow_type` and `query` on
  schedule list requests, such as Server 3.0.4. Embedded mode does not show the
  field. A direct embedded API request with `query` returns HTTP 501
  `backend_capability_unavailable`.
- An empty, non-string or overlong `workflow_type` or `query` returns 422 before
  Waterline reads any schedules. A rejected query leaves the entered filters in
  place so you can correct them and retry.

## 2.13.2 - 2026-11-02

- The service image upgrades Alpine `curl` and `libcurl` to 8.23.0-r0 or later
  for CVE-2026-92392, an HTTP/2 upload use-after-free that affects the 8.22.0-r0
  packages in the 2.12.3 and 2.13.0 images. The build refuses an image whose PHP
  runtime does not load the patched library, and both platform images are
  scanned before publication. Waterline makes outbound HTTP calls to its
  configured Server, so upgrade service-mode deployments to this image.
- Schedule, worker and service views now share the configured finite browser
  request budget with run lists and run details. A stalled read exposes the
  existing Retry control instead of waiting indefinitely. The shared client
  keeps Waterline's CSRF headers and leaves a host application's Axios defaults
  unchanged. Uncertain schedule writes explicitly report an unknown outcome;
  no mutation is automatically retried. The schedule guidance is translated in
  all eight supported locales.
- Automatic list refresh waits for an outstanding read instead of superseding
  it. Timeout errors remain visible until a successful read, including when
  the request budget exceeds the refresh cadence.
- Service-mode run and schedule lists bound page navigation. The server pages
  by opaque cursor, so page N costs N list calls; one request now reads at most
  100 pages and starts no further call once a replay budget ending five
  seconds before the browser request budget elapses (HTTP 504
  `page_replay_budget_exceeded`, retryable). Malformed or
  out-of-range `page` values, including ones with surrounding whitespace or a
  trailing newline, return 422 before any server call. A page past the end of
  the data reports the last page actually read, and both lists adopt that page
  for Previous, Next and Refresh. The replay budget
  uses a monotonic clock, so wall-clock changes cannot extend it. When page 100
  still has more rows, both lists say so and ask the operator to narrow the
  filters instead of presenting the list as complete.

## 2.13.1 - 2026-10-23

- Service control requests can use an explicit budget with PHP SDK 3.4 or
  later. Unset settings inherit the installed SDK policy; unsupported explicit
  settings fail with a clear diagnostic instead of being ignored. The service
  image includes SDK 3.4.1. Optional package requirements and embedded PHP 8.0.2
  compatibility are unchanged.
- Run-list and run-detail requests have a finite configurable budget. Schedule,
  worker and service requests require 2.13.2 for the same browser bound.
  Read-only run lists offer
  explicit Retry with the selected page and filters. Stale responses cannot
  overwrite newer results. Uncertain writes remain unknown and are never
  silently resubmitted; caller-selected update waits and business deadlines
  retain their own meaning.

## 2.13.0 - 2026-10-23

- Embedded Laravel applications can grant separate operator permissions for
  messages, repair, cancellation, termination, archival and schedule changes.
  Optional Laravel gates and a global read-only setting protect every mutation
  route; viewers keep read access and receive clear reasons for unavailable
  actions. Existing applications retain their behavior until they opt in.

- Secondary text, status colors and badges reach WCAG AA contrast (4.5:1) in
  the light and dark themes at desktop and mobile widths. Muted and soft text
  use solid colors chosen for every surface they render on and stay below
  primary text. Run-list ID lines, table headers, card subtitles, run-detail
  metadata, sidebar labels and the failed, cancelled and completed badges
  are readable in both themes.
- Status pills, `text-*` utilities and outline buttons use status text colors
  that stay readable on their own tints. The light theme's dark detail cards
  (activities, exceptions and timers) show readable tables and metadata.

## 2.12.0 - 2026-10-20

- Schedule rows are identified by namespace and schedule ID in embedded and
  service mode. Pause, resume, trigger, backfill and history act on the listed
  schedule instead of returning "Schedule not found." for user-chosen IDs, and
  IDs that contain a slash work too. Every schedule route accepts a
  `namespace` parameter. A cluster-wide embedded Waterline refuses an ID that
  exists in more than one namespace until the request names one, and a
  namespace-scoped Waterline treats other namespaces as not found.
- The Spec column lists every stored cron expression and interval with its
  offset and timezone, and Last Result shows the recorded fire outcome. A
  Details dialog shows each schedule's counters, note, latest workflow and
  recent fires.
- Trigger and backfill report the actual outcome in both modes. Service mode
  no longer reports a started trigger as skipped. Backfill offers only the
  overlap policies the backends accept, and unknown policies and empty windows
  are refused.
- Read-only service mode disables schedule mutations and explains why.
  Service errors show their message instead of an error code. On narrow
  screens each schedule stacks into labelled fields, and focus stays with the
  row after each action.
- Embedded API clients that read a schedule row's `id` now receive the
  schedule ID instead of Workflow's internal key. Earlier response keys remain
  available, including `instance_id`, `latest_instance_id` and the backfill
  `cron_time`, `instance_id` and `error` result names.

## 2.11.0 - 2026-10-14

- View one completed service activity result on demand from its exact run.
  Preserve null, false, large integers and external payload values. Explain
  unavailable, pruned or unsupported results and keep keyboard focus on the
  selected activity after inspection. Requires a Server with activity-result
  inspection and PHP SDK 2.4.0 or later.

## 2.10.3 - 2026-10-13

Published worker-status qualification accepts exact stable Workflow and
Waterline 2.x packages. Exact prereleases remain supported, and installed-version
identity, provenance, ranges and rolling-pin refusals remain enforced. Complete
CI qualification also runs the focused PHP and Node conformance regressions.

## 2.10.2 - 2026-10-13

- Make enabled secondary outline controls readable in light and dark themes,
  including the action that loads complete workflow details. Preserve their
  hover, active, keyboard focus and disabled states.

## 2.10.1 - 2026-10-13

Missing command declarations on service SDK runs now explain their worker
registration provenance and supported recovery without suggesting a missing
PHP workflow class. Embedded and valid declared-contract guidance is preserved.

## 2.2.0 - 2026-10-06

Applications can classify workflow types and opt in to permitted display metadata
and entity links. Dashboard and execution-list filters show their scope and time
window. Maintenance remains accessible outside business-operation views.

Canonical run details begin with a bounded observation in embedded and service
modes. Current waits distinguish scheduled retries, eligible work, unknown timing
and known expired deadlines. Related runs keep their own outcomes. Recent failures
link directly to retained supporting events, with explicit missing/pruned evidence.
History cursors preserve the original run and sequence boundary. Input/output,
actions and full diagnostics remain available through explicit inspection.

## 2.0.7 - 2026-09-27

Embedded run detail now identifies when Workflow retention removed history and
error details. A confirmed pruning timestamp gives operators an explicit notice
and the counts of detail rows still retained, while the original terminal status
and history budget remain distinct. Older Workflow packages and runs without a
confirmed pruning marker show no removal notice. The standalone service and its
published Workflow 2.0.1 peer remain compatible; Workflow 2.2.12 is qualified
separately for the new embedded retention detail.

## 2.0.6 - 2026-09-26

The versioned service image now prepares its arm64 build cache on a native
runner before publishing the amd64/arm64 image. The release records both build
phases against the 600-second repeat budget and still smokes the exact published
image. This patch changes the release path without changing Waterline's runtime
behavior or stored data.

## 2.0.5 - 2026-09-26

Embedded Laravel hosts now keep their resolved configuration, including values
stored by `artisan config:cache`, when process environment variables disagree.
This fixes explicit `engine_source` and `hybrid_migration_view` settings being
silently replaced. Normal `env()` expressions in host configuration still work.

Hosts that intentionally relied on Waterline changing configuration from the
process environment *after* Laravel loaded or cached it can set
`waterline.runtime_environment_overrides=true` before generating the cache.
Standalone service-mode environment configuration is unchanged. No database
migration or asset republish is required for this backend configuration fix.

## 2.0.4 - 2026-09-23

Service-mode run detail now shows activities reused by failed-run redrive and
activities executed in the successor run. The standalone service includes PHP
SDK 2.1.0; hosts with older compatible SDKs retain the existing run view.

## 2.0.2 - 2026-09-03

Waterline service mode now treats stable PHP SDK `2.x` releases as the
SemVer-compatible line instead of requiring exact patch lockstep. The package
and standalone service are qualified against PHP SDK `2.0.1`; prerelease and
incompatible major versions still fail at startup with actionable guidance.

## 2.0.0 - 2026-09-01

Waterline 2.0.0 is the stable operator UI for embedded and service-mode Durable
Workflow deployments. Deep-linked run-detail
sections remain pinned below persistent chrome through late browser scroll
restoration and asynchronous service-mode layout settling, while direct user
scrolling or keyboard navigation cancels that bounded positioning window.
Repeated visual qualification now includes the populated service presentation
at the mobile viewport that exposed the late fragment drift. Its package metadata
now describes the operational UI across embedded and service-mode deployments.
The standalone service distribution requires PHP SDK `2.0.0`,
while embedded integration targets Workflow `2.0.1` without pulling the
standalone SDK into the host application. Laravel-hosted service mode now
checks for the optional SDK at its configuration boundary and reports the exact
installation command when it is absent.
Run details now present embedded inbox/outbox message streams and service-mode
Workflow Streams with their lifecycle, offsets, pending work, delivery mode, and
error state. The operator UI renders the shared diagnostics contract across
desktop and mobile layouts.
Workflow Streams now expose synchronized expanded and collapsed labels and
accessibility state. Deep-linked run sections clear the persistent header and
wait for asynchronously rendered detail to settle before positioning. Compact
navigation remains horizontally reachable without displacing run content, and
stream error text retains readable dark-theme contrast.
Visual qualification now classifies workflow-list dialogs and run detail as
separate product surfaces, runs the material responsive states for each affected
surface, and rejects browser, request, contrast, overflow, clipping, overlap,
and control-reachability failures.
Service-mode run detail now treats a missing remote Workflow Streams route as
an unavailable capability while preserving the run lifecycle, history, and
diagnostics. Authorization, namespace, and transport failures remain explicit.
Embedded run detail now preserves configured summary fields, typed visibility
data, declared command contracts, and the recorded workflow fingerprint when
the selected-run projection is unavailable, while explicitly marking the
operator view as degraded.
Embedded Workflow Stream summaries now use direction-specific database
aggregation, so retained histories stay bounded in application memory and
outbound mirrors cannot inflate actionable pending work. Run detail exposes
typed available, degraded, and unavailable states, while the operator UI keeps
supported-empty and unavailable service responses visibly distinct without
displaying integration reason codes.
Namespace-scoped capacity evidence exposes bounded runtime saturation signals
and guarded, advisory recommendation inputs without treating infrastructure
telemetry as Waterline-owned measurements.
Latency percentiles now sample deterministic midpoint ranks across the complete
observation-window population, with stable primary-key ordering at equal
timestamps. Truncated samples declare their method and covered population;
unknown or locally truncated methods fail closed before capacity guidance.
Embedded sampling now selects those ranks in one database pass per latency
dimension instead of walking the population through growing offsets. Together
with the population count, latency sampling requires at most six queries and
only retained samples are hydrated by Waterline.
Service mode now consumes the Server's versioned namespace capacity contract,
selects only exact declared windows, and returns a typed unavailable response
for older or incomplete Servers instead of advertising partial evidence. The
first compatible service tuple is Server `2.0.0-rc.32`, PHP SDK
`2.0.0-rc.14`, and Waterline `2.0.0-rc.19`. Server window collection is reused
within its declared 30-second freshness bound so ordinary operator polling does
not repeat the full aggregate query set. Waterline evaluates that freshness
bound at request time with one second of clock-skew tolerance, rejects expired
or premature snapshots, and preserves accepted Server timestamps in its output.

Workflow-list filter and view-option dialogs now use a coherent light or dark
palette, keep their action row reachable around an internally scrolling body,
and explicitly mark the surrounding application inert while modal focus is
contained. Browser qualification opens both dialogs across desktop,
intermediate, mobile, and short-height viewports and validates contrast,
overflow, focus containment, and control reachability.

Worker-status conformance now kills its designated stale worker without giving
the managed SDK an opportunity to deregister. It proves the child process is
gone, anchors the stale deadline to the final accepted heartbeat, and separately
proves that an orderly peer shutdown deregisters across server, CLI, and
Waterline projections. Sequential projections compare stable process identity
exactly while validating mutable gauges and optional sticky-cache counters by
shape, bounds, and heartbeat order.

The standalone service now bundles `league/commonmark` 2.9.0, resolving six
security advisories present in the previously locked dependency version.

Embedded and service-mode health snapshots now expose disjoint active and stale
worker-registration rosters with matching total, active, and stale counters.
Worker table rows and active-lease totals are derived only from active
registrations in both modes.

Worker Health now labels the returned registration total accurately and shows
active and stale registration counts separately. Historical stale rows are no
longer described as active workers.

Command-contract health alerts now use actionable open-run backfill counts when
available, so immutable contract gaps on closed runs are no longer reported as
active fleet health failures.

Saved-view filter metadata and normalization are now owned by Waterline, so
service mode can render and use saved views without loading the optional
embedded Workflow package. Service-mode workflow lists apply supported saved
filters through the authoritative SDK query before pagination and report any
embedded-only filters as unavailable instead of silently ignoring them.
Embedded-mode query execution continues to use the Workflow engine's visibility
filters.

Avro payload previews now understand the shared fixed typed Value schema and
render binary values explicitly, so byte sequences cannot be mistaken for
equal-looking UTF-8 or base64 text.

Managed Waterline now loads executable scripts and package-authored style
elements from the same origin under the production Content Security Policy,
without `unsafe-inline` or `unsafe-eval` script permission and without external
style or font origins. Package-authored markup no longer contains static inline
style attributes. The UI runtime still creates style elements and attributes
for charting, positioning, and virtualized history, so managed routes retain
the browser-qualified, route-scoped `style-src-elem 'self' 'unsafe-inline'` and
`style-src-attr 'unsafe-inline'` allowances; `style-src 'self'` alone is not a
supported policy for the operator interface.

The packaged service now rejects process-local SQLite memory databases before
running migrations. Service mode supports file-backed SQLite, MySQL, and
PostgreSQL persistence across its separate migration and HTTP server processes.

Published worker-status validation now accepts exact SemVer Server release
identities, including stable releases. Workflow and Waterline package identities
remain restricted to exact numeric 2.0 alpha, beta, and release-candidate
versions; ranges, branch aliases, and unpinned values are rejected.

Release-plan recovery now consumes immutable, exact-version release-note
preparation authority before publishing a newly recorded plan.
Explicit recovery also rejects terminally superseded plans before and after
publication preflight while keeping completed-plan verification idempotent.

Waterline keeps the Durable Workflow 2.0 conformance claim aligned to
platform conformance suite version 17. The focused
`waterline:principal-attribution-conformance` shard now documents
operator-visible command and timeline principal attribution alongside the
namespace and search-attribute Waterline shards. Migration runtime and
skew refusal matrix evidence remain load-bearing Waterline release
categories.

The package now exports a focused published-artifact worker-status runner.
It compares live Waterline list and task-queue worker projections with the
standalone server API and CLI through two heartbeats, real workflow work, and
a bounded stale transition. Published-port readiness requests have per-attempt
timeouts and retries, and all outcomes remove the package host plus labeled
Compose containers, volumes, networks, and scratch state. Published observer
hosts can align Waterline's freshness classification with the server through
`WATERLINE_WORKER_STALE_AFTER_SECONDS`. Standalone worker execution now uses
the exact published PHP SDK package while Workflow remains the embedded engine;
normal and early-failure evidence retain the canonical PHP SDK version and
Packagist provenance. Worker-status projections now derive the advertised PHP
SDK identity and worker protocol from the installed SDK runtime contract.
