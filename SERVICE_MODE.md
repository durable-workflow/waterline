# Waterline service mode

> [!WARNING]
> **Deprecated.** The `durableworkflow/waterline` service image is deprecated
> as of Durable Workflow Server 3.52.1, which serves Waterline itself
> (`DW_WATERLINE_ENABLED=true`). The deprecation was announced on 2026-12-11.
> The image gets security fixes until **2027-06-30** and is unsupported after
> that date, so plan to move within those six months. Follow
> [Moving to the Server's built-in Waterline](https://durable-workflow.com/docs/waterline-migration/): it maps every
> `WATERLINE_*` input on this page to its Server replacement or says why it is
> gone, and lists what the built-in UI dropped.
>
> Only the service image is deprecated. The `durable-workflow/waterline`
> Composer package 2.x, including the Laravel-hosted service adapter below, is
> frozen but supported: security fixes continue, there are no new features,
> and nothing is removed for existing users.

Waterline is one operator product with two backend adapters. The Composer
package remains the embedded Laravel distribution. The versioned
`durableworkflow/waterline` image is the service distribution: it contains its
own PHP and Laravel runtime and reaches a standalone Durable Workflow server
only through `durable-workflow/sdk` and public HTTP contracts.

## Run the image

The host needs Docker, but does not need PHP, Laravel, Composer, or
`durable-workflow/workflow`.

```bash
WATERLINE_IMAGE="durableworkflow/waterline:2.25.11"

docker run --rm -p 8080:8080 \
  -v waterline-data:/data \
  -e WATERLINE_SERVER_ENDPOINT=https://workflow.example.com \
  -e WATERLINE_SERVER_TOKEN=replace-with-a-server-token \
  -e WATERLINE_NAMESPACE=orders \
  -e WATERLINE_ACCESS_MODE=read_only \
  -e WATERLINE_ALLOW_UNAUTHENTICATED=true \
  "$WATERLINE_IMAGE"
```

An exact image version keeps the deployment reproducible. Stable rolling tags
are also published for users who deliberately opt into patch updates.

Open `http://localhost:8080/waterline`. Bind the port to a private interface or
put an authenticating reverse proxy in front of it when
`WATERLINE_ALLOW_UNAUTHENTICATED=true` is used. The banner always identifies
the backend, namespace, server-auth configuration, and read-only/operator mode.

### Inspect service calls

With Waterline 2.10.0 and Server 2.6.0, open **Services** to browse endpoints,
services, operations and calls in the configured namespace. The image includes
the pinned PHP SDK. Embedded Laravel uses the same catalog view with Workflow 2.5.12.

Open a call to inspect its original identity and deadline, caller and target,
recorded attempts, outcome and typed failure. Completed calls show a decoded
result when it is available. A missing preview is labelled separately from an
absent result. Related catalog entries are bounded and can be browsed with
filters and pagination. These observations remain available in `read_only` mode.

Cross-namespace calls retain their original references. Foreign payloads are
hidden and a target run outside the observer namespace has no local navigation
link. Inspect the caller and target histories in their respective namespaces
before starting replacement work. An older SDK or Server without the catalog
read contract displays a capability diagnostic. Authentication, permission,
missing-object and backend failures retain their own diagnostic responses.

### Inspect activity results

Open a run, choose **Inspect full details**, then **View** in a completed
activity's Result column. Waterline reads that activity's canonical result from
the selected run. The activity list remains metadata-only. Null and false are
valid results, and large integers retain their exact decimal value. External
payloads use the authenticated runtime transport.

This requires PHP SDK 2.4.0 or later and a Server that advertises
`workflow_activity_result_inspection`. The service image includes the required
SDK. A custom Laravel host can update its SDK independently. Older SDKs or
Servers show an explicit upgrade diagnostic. Pending, failed, cancelled,
pruned and undecodable results remain distinguishable. Local activity result
inspection is currently unsupported.

### Redrive a failed run

Run detail offers **Redrive** on a failed run only when the Server's describe
response reports `actions.can_redrive: true`. A Server that doesn't report it
keeps the action hidden. Redrive calls
`POST /api/workflows/{id}/runs/{run}/redrive` through the SDK's
`redriveWorkflow()`, which the pinned PHP SDK has. Each confirmation sends one
`request_id`, so a retried request returns the same successor instead of
starting another. A refusal shows the Server's reason, and read-only mode
refuses with `waterline_read_only` before calling the Server.

### Pause activity dispatch on a task queue

With native Server 3.8.0 or later, each queue card on **Workers** shows the
queue's activity dispatch state: **Activities paused** while a pause holds,
with its reason, when it started and who paused it, or the last pause and
resume once it ended. A Server that doesn't report `activity_dispatch`
(published PHP Server 2.x, older native) shows the card as before.

**Pause activities** and **Resume activities** appear only when all of these
hold:

- `WATERLINE_ACCESS_MODE=operator`; read-only mode refuses with
  `waterline_read_only` before calling the Server;
- cluster info advertises `capabilities.task_queue_activity_dispatch_pause`;
- the PHP SDK exposes `pauseTaskQueueActivityDispatch()` and
  `resumeTaskQueueActivityDispatch()`, which PHP SDK 3.16.0 and later do. The
  service image bundles 3.35.0. A custom Laravel host on an older SDK sees the
  state, and the card says the actions need a newer SDK.

The Server records the token's principal as the one who paused, and refuses a
worker token with 403, which Waterline shows as such. A reason is optional and
at most 1000 characters; Waterline checks the length before sending it and
shows the Server's 422 if it refuses one. Pausing a paused queue reports
`already_paused` and keeps the original pause and reason; resuming an active
queue reports `not_paused`. Neither changes anything.

While a queue is paused, no new activity task on it is leased. Ready tasks
stay ready and keep their attempt count, activities already running continue,
and activity deadlines keep running, so a schedule-to-start or
schedule-to-close deadline can still time an activity out. Workflow tasks,
signals, queries and updates are delivered as before. A pause is not a build
drain and not a concurrency cap of 0. See the Server's
`docs/contracts/task-queue-activity-dispatch-pause.md`.

Embedded Laravel has no activity dispatch pause, so embedded Waterline shows
nothing new and offers no action.

### Bounded startup and health

With the image already pulled, a clean container using the default SQLite
volume must reach `GET /up` within 30 seconds. The entrypoint prepares volume
ownership, then drops to the unprivileged `www-data` user before applying the
migrations already packaged in the image and binding the HTTP port. It also
generates an in-memory application key when one was not supplied. It does not
invoke Composer, install packages, or contact a package registry at runtime.

Migration execution defaults to a 20-second limit. Set
`WATERLINE_MIGRATION_TIMEOUT_SECONDS` to an integer from 1 through 60 when an
external database needs a different bounded allowance. Invalid configuration,
volume permissions, migration errors, and migration timeouts stop the
container with a non-zero status and a `waterline-service: startup failed`
message. Docker reports health as `starting` until `/up` succeeds; a bounded
initialization failure instead leaves an `exited` container and its exit code,
while a running service that later stops answering `/up` becomes `unhealthy`
within 30 seconds.

## Request budgets and read-only Retry

Service budgets and run-list Retry are available in Waterline **2.13.1 and later**.
Use **2.13.2 or later** to apply the browser budget to schedule, worker and service
views as well. The 2.13.1 tag/package retains direct Axios calls in those views.

`waterline.service.request_timeout_seconds` (`WATERLINE_SERVER_REQUEST_TIMEOUT`)
sets the SDK-owned control-request budget in seconds. For example, set it to
`5` for a five-second budget. It requires PHP SDK **3.4.0 or later**. Values must
be finite, at least `0.001`, and at most `intdiv(PHP_INT_MAX, 1000)` seconds.
Invalid settings fail with a typed configuration diagnostic. An explicit budget
with an older optional SDK returns HTTP 501 `backend_capability_unavailable`;
it is never silently ignored.

The default is `null`: inherit the installed SDK policy. SDK 3.4 uses a
60-second owned control-request budget. Older SDKs retain their previous policy,
which may be unbounded; upgrade the optional SDK to bound backend work. This
does not change the embedded PHP requirement or install an SDK in embedded mode.
Custom application-injected clients retain their own HTTP policy.

`waterline.browser.request_timeout_seconds` (`WATERLINE_BROWSER_REQUEST_TIMEOUT`)
defaults to **65 seconds** and bounds ordinary browser requests. Set a positive
finite value of at least `0.001` and at most `2147483.647` seconds. Existing
explicit per-read budgets remain in effect. An explicitly selected update wait
keeps its allowance plus transport headroom; these settings do not rewrite
business deadlines, worker polls or payload-transfer clocks.

After a run-list read fails, **Retry** issues another read with the selected
filters/page. Automatic refresh waits for an outstanding list read and keeps
its error visible until a successful response. A timed-out mutation may already have
been accepted: its outcome remains unknown until inspected. Waterline does not
silently retry it or display an invented success. Check the selected run or schedule before
submitting it again.

The server pages run and schedule lists by opaque cursor, so Waterline reaches
list page N by reading pages 1 through N. One list request reads at most **100
pages** (5,000 rows) and starts no further server call once its replay budget
has elapsed. The replay budget ends five seconds before the browser request
budget (and is never less than half of it), so the refusal normally reaches the
browser first; the call already in flight keeps its own control-request budget.
The budget is measured on a monotonic clock, so a wall-clock change cannot
extend it.
A request that runs out of time returns HTTP 504 with reason
`page_replay_budget_exceeded` and can be retried. `page` must be a whole number
from 1 to 100; other values return HTTP 422 before the server is called. When
page 100 still has more rows, the response sets `page_limit_reached` and the run
and schedule lists tell the operator to narrow the filters to reach them.

Refresh Laravel's cached configuration and publish Waterline assets after an
upgrade. Ordinary Laravel hosts use resolved configuration; standalone service
deployments apply these environment values when starting the process.

## Deployment inputs

| Input | Purpose | Default |
| --- | --- | --- |
| `WATERLINE_SERVER_ENDPOINT` | Standalone server base URL; required | none |
| `WATERLINE_SERVER_TOKEN` | Server control-plane bearer token; required for authenticated servers | none |
| `WATERLINE_NAMESPACE` | Namespace sent by the PHP SDK on every request | `default` |
| `WATERLINE_ACCESS_MODE` | `read_only` blocks mutations locally; `operator` enables server-authorized commands | `read_only` |
| `WATERLINE_ALLOW_UNAUTHENTICATED` | Allows access to the Waterline UI without host-Laravel users | `false` |
| `WATERLINE_PATH` | UI route prefix | `waterline` |
| `WATERLINE_LOCALE` | Interface language, `en` or `uk`, with English fallback | `en` |
| `APP_URL` / `APP_KEY` | Public URL and optional persistent Laravel application key | generated at container start |
| `DATABASE_URL` | Waterline-owned MySQL or PostgreSQL persistence URL | none |
| `DB_CONNECTION` / `DB_*` | Waterline-owned persistence connection settings | SQLite at `/data/waterline.sqlite` |
| `WATERLINE_MIGRATION_TIMEOUT_SECONDS` | Bounded startup migration allowance (1-60 seconds) | `20` |

Waterline persistence stores saved views, display preferences, and Laravel
runtime state only. It is never configured with, and never reads, the
standalone server database. Mount `/data` when using the default SQLite
configuration. Service-mode SQLite databases must be file-backed so the
entrypoint migration process and the HTTP service process access the same
schema. The process-local `DB_DATABASE=:memory:` setting is rejected during
startup; use a mounted SQLite file such as `/data/waterline.sqlite` instead.
For MySQL or PostgreSQL, set `DATABASE_URL` or the ordinary `DB_HOST`,
`DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` inputs.

The server token controls the backend role. Worker, queue, workflow, and
schedule observation require the server's operator role. Server health and
operator metrics can require its admin role. A 401, 403, unavailable SDK
capability, namespace error, or transport failure is returned as typed JSON and
shown as an explicit unavailable state by the shared UI.

### History pages

Canonical run views use the bounded observation route supplied by Server 2.5.5
and PHP SDK 2.2.3 or newer. Inputs, results, activity listings and full diagnostics
load through **Inspect full details**. If an older Server cannot supply the
summary, use **Open complete details** or upgrade the runtime. Waterline does
not silently issue complete reads after a refused observation.

Run details initially request at most 200 history events. **Load more** follows
the Server's continuation cursor and preserves the events already displayed.
Waterline shows that more events are available instead of treating the first
page as the whole history. Switching runs discards pending page responses.

Observer API consumers can use `history_limit` and `history_page_token` on the
selected-run detail route. Each request is capped at 1,000 events. The response
returns `history_next_page_token`, and the total count remains unknown while
only part of the history has been read. `history_limit=all` still uses a bounded
page in service mode. Use the explicit history export for a closed run's complete
replay bundle.

### Capacity-evidence compatibility

Service-mode capacity evidence is supported starting with Server
`2.0.0-rc.32`, PHP SDK `2.0.0-rc.14`, and Waterline `2.0.0-rc.19`. The PHP SDK
carries the Server's additive, versioned
`durable-workflow.v2.namespace-capacity-evidence` block through its operator
metrics method.

Waterline accepts only a Server-declared exact window for the configured
namespace. A Server that omits the contract, publishes an incomplete dimension
set, or does not publish the requested window receives the typed
`capacity_evidence_contract_unavailable` response. Waterline does not relabel a
fixed upstream window. It evaluates each snapshot against the request time and
allows at most one second of clock skew on either freshness boundary. Evidence
outside that bounded interval fails closed, while accepted output preserves the
Server's `generated_at`, `freshness.max_age_seconds`, and
`freshness.valid_until` values. Server `2.0.0-rc.32` snapshots the declared
windows for at most 30 seconds. Capacity recommendations remain diagnostic and
advisory; they cannot change plans, billing, or infrastructure.

### Worker health roster contract

`GET /waterline/api/v2/health` uses the same worker roster in embedded and
service mode. `operator_metrics.workers.registrations` contains active
registrations, while `stale_registrations` contains the disjoint stale roster.
`registration_count` is the total of both rosters, and
`active_registration_count` and `stale_registration_count` match their
respective roster lengths. The workers table and active-lease summary are
derived from the active roster; stale registrations remain visible in the
registration summary without contributing rows or leases.

Native Server 3.13.0 and later page `GET /api/workers` at 100 registrations
per page. In service mode Waterline reads the active and stale rosters with the
PHP SDK's `listAllWorkers()` when the installed SDK has it (3.20.0 and later;
the service image bundles 3.35.0), which follows the
pages for at most 50 requests each. Older Servers return every registration in
one response. If a roster is still incomplete, because the page bound was
reached or the installed SDK reads only the first page, the health response adds
a `worker_list_complete` warning check (reason
`worker_list_page_bound_reached` or `worker_list_paging_unsupported`) and the
counts cover only the registrations read.

When a runtime adapter returns `truncated: true` on a worker or activity
list, Waterline identifies the partial result even if no continuation is
available. Health reports `worker_list_truncated`. Run details expose
`activities_truncated: true` and display a message above the activity list.

## Docker Compose

[`deploy/docker-compose.service.yml`](deploy/docker-compose.service.yml) is a
ready-to-edit service deployment. It keeps Waterline state in its own volume
and accepts the standalone endpoint and token from the deployment environment.
Select the stable image before starting it:

```bash
WATERLINE_IMAGE="durableworkflow/waterline:2.25.11" \
  docker compose -f deploy/docker-compose.service.yml up -d
```

## Laravel-hosted service adapter

Applications that host Waterline in Laravel while observing a standalone
server install the service graph explicitly. It contains the Waterline UI and
the PHP SDK, but not the embedded Workflow runtime:

```bash
composer require \
  "durable-workflow/waterline:^2.0" \
  "durable-workflow/sdk:^2.0"
```

On Packagist, `^2.0` resolves to SDK 2.5.4. SDK releases before the
GHSA-f9x3-7vq9-cph6 fix are outside the SDK's supported boundary, so prefer
SDK 3.24.0 or later for a new install. It adds task-attention filtering on
Servers that advertise `task_attention_workflow_list` and keeps
`listAllWorkers()` from 3.20.0, which reads a paged worker roster completely, and
`workflowVersionUsage()` from 3.19.0 for the Version usage page. Waterline's
service-mode tests pass with it.
Waterline accepts installed SDKs matching `^2.0 || ^3.0`.

Set `WATERLINE_BACKEND=service` together with the endpoint, token, namespace,
and access-mode inputs above. If service mode is selected without the SDK,
Waterline stops during package boot and reports the stable-channel Composer
command needed to add it.

## Embedded mode

Embedded Laravel applications install the same Waterline package and UI plus
the optional Workflow integration:

```bash
composer require \
  "durable-workflow/waterline:^2.0" \
  "durable-workflow/workflow:^2.0"

php artisan waterline:install
```

The service adapter remains part of the package. Selecting it later requires
adding the PHP SDK and the service deployment inputs; no alternate UI or
service-only fork is installed.
