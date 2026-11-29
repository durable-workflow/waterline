import assert from 'node:assert/strict'
import fs from 'node:fs'
import vm from 'node:vm'
import test from 'node:test'
import { appendRunHistoryPage } from '../../resources/js/run-history.mjs'
import { attachContinuationLineage } from '../../resources/js/continuation-lineage.mjs'
import { workflowTaskAttention } from '../../resources/js/task-attention.mjs'
import { formatPayloadForDisplay, isProtectedPayload } from '../../resources/js/protected-payload.mjs'
import { operatorPermission } from '../../resources/js/operator-permissions.mjs'
import { ambiguousCommandError } from '../../resources/js/request-budget.mjs'
import { createWaterlineI18n } from '../../resources/js/localization.mjs'

const source = fs.readFileSync(new URL('../../resources/js/screens/flows/flow.vue', import.meta.url), 'utf8')
const script = source.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1]
    .replace(/^import .*$/gm, '').replace('export default', 'globalThis.component =')

function loadComponent(backend = 'embedded') {
    const sandbox = {
        Waterline: { basePath: '/waterline', backend: { mode: backend } },
        TimelineEventRenderer: {}, SearchAttributeRenderer: {}, CancellationCascadeView: {}, ExceptionSourceContext: {},
        appendRunHistoryPage,
        attachContinuationLineage,
        operatorPermission,
        formatPayloadForDisplay,
        isProtectedPayload,
        workflowTaskAttention,
        ambiguousCommandError,
        commandRequestOptions: () => ({}),
        crypto: globalThis.crypto,
        browserTimeoutMilliseconds: () => 0,
    }
    vm.runInNewContext(script, sandbox)
    return sandbox.component
}

function detail(overrides = {}, backend = 'embedded') {
    const component = loadComponent(backend)
    const context = {
        $t: createWaterlineI18n('en').global.t,
        flow: {}, historyLimit: 200, historyPageSize: 200, historyPageRequest: 0,
        series: [{ data: [] }, { data: [] }],
        $route: { name: 'flow-detail-run', params: { instanceId: 'order', runId: 'run' }, query: {} },
        ...overrides,
    }
    for (const [name, method] of Object.entries(component.methods)) {
        if (!(name in context)) context[name] = method.bind(context)
    }
    return context
}

const run = { instance_id: 'order', selected_run_id: 'run', run_id: 'run', read_mode: 'bounded', engine_source: 'v2' }

test('the result dialog presents a protected payload without showing its frame', () => {
    const blob = Buffer.from('c3010ba70c3fd6c311ca000000', 'hex').toString('base64')
    const responses = []
    const context = detail({ $dialog: value => responses.push(value) })
    context.showResult({ codec: 'avro', blob })
    context.showResult({ result: { $type: 'protected', version: 1 }, status: 'completed' })
    assert.equal(responses[0].text, 'Protected payload')
    assert.deepEqual(JSON.parse(responses[1].text), { result: 'Protected payload', status: 'completed' })
})

test('recorded continuation links keep exact run IDs outside the relationship window', () => {
    const transition = { run_id: 'predecessor', from_compatibility: null, to_compatibility: 'build-b', resolution: 'promoted' }
    const context = detail({ flow: { ...run, continue_as_new_build_transitions: { from_predecessor: transition } } })
    const rows = context.lineageEntries()
    assert.equal(rows.length, 1)
    assert.equal(rows[0].label, 'Continued from')
    assert.equal(rows[0].instance_id, 'order')
    assert.equal(rows[0].run_id, 'predecessor')
    assert.equal(context.continuationBuildLabel(rows[0].build_transition), 'Continued onto build-b (promoted) from Unpinned')
    context.flow.relationships = { parents: { relationships: [
        { link_id: 'existing', link_type: 'continue_as_new', run_id: 'predecessor', instance_id: 'order', status: 'completed' },
    ] } }
    const deduplicated = context.lineageEntries()
    assert.equal(deduplicated.length, 1)
    assert.equal(deduplicated[0].status, 'completed')
    assert.equal(deduplicated[0].build_transition, transition)
})

test('a refreshed refusal is cleared without inventing a successor or changing the run status', () => {
    const current = { ...run, status: 'running', continue_as_new_refusal: { reason: 'promoted_build_unavailable' } }
    const page = { ...run, status: 'running', continue_as_new_refusal: null }
    const refreshed = appendRunHistoryPage(current, page)
    assert.equal(refreshed.continue_as_new_refusal, null)
    assert.equal(refreshed.status, 'running')
    assert.equal(detail({ flow: refreshed }).lineageEntries().length, 0)
})

test('host authorization vetoes runtime affordances and explains each denied action', () => {
    for (const name of ['signal', 'update', 'repair', 'cancel', 'terminate', 'archive', 'redrive']) {
        const context = detail({ flow: {
            ['can_' + name]: true,
            actionability: { actions: { [name]: { allowed: true, reason: null } } },
            backend: { permissions: { [name]: { allowed: false, reason: 'waterline_action_forbidden' } } },
        } })
        assert.equal(context.canAction(name, true), false)
        assert.equal(context.actionBlockedReason(name), 'waterline_action_forbidden')
        const row = context.actionStateRows().find((row) => row.name === name)
        assert.equal(row.allowed, false)
        assert.equal(context.actionReasonLabel(row.reason), 'You are not authorized to perform this Waterline action.')
    }
})

test('an allowed host gate cannot enable a runtime refusal and read-only keeps queries available', () => {
    const context = detail({ flow: {
        can_cancel: false, cancel_blocked_reason: 'run_closed',
        backend: { permissions: { cancel: { allowed: true, reason: null } } },
    } })
    assert.equal(context.canAction('cancel', true), false)
    assert.equal(context.actionBlockedReason('cancel'), 'run_closed')
    context.flow = { can_query: true, can_signal: true, backend: { read_only: true } }
    assert.equal(context.canAction('query'), true)
    assert.equal(context.canAction('signal'), false)
    assert.equal(context.actionBlockedReason('signal'), 'waterline_read_only')
})

test('localized chart tooltips preserve diagnostic data as escaped text', () => {
    const context = detail({ $t: createWaterlineI18n('uk').global.t })
    const chart = loadComponent().data.call(context).chartOptions
    const event = { type: '<img src=x onerror=alert(1)>', x: '<script>alert(2)</script>', y: [10, 20], diagnostic_only: true }
    const before = structuredClone(event)
    const html = chart.tooltip.custom({ seriesIndex: 0, dataPointIndex: 0, w: { globals: { initialSeries: [{ data: [event] }] } } })
    assert.ok(html.includes('<b>Час</b>: 10ms'))
    assert.ok(html.includes('лише для діагностики'))
    assert.ok(html.includes('&lt;img'))
    assert.ok(html.includes('&lt;script&gt;'))
    assert.ok(!html.includes('<img') && !html.includes('<script>'))
    assert.deepEqual(event, before)
})

test('exception chart tooltips do not include local source excerpts', () => {
    const context = detail({ flow: { exceptions: [{
        code: 'trace preview', source_context: { excerpt: 'private-source-marker' },
        exception: { __constructor: 'RuntimeException', message: 'failure', file: 'app/Failure.php', line: 5 },
    }] } })
    const chart = loadComponent().data.call(context).chartOptions
    const html = chart.tooltip.custom({ seriesIndex: 1, dataPointIndex: 0 })
    assert.ok(html.includes('RuntimeException'))
    assert.ok(!html.includes('private-source-marker'))
})

test('initial embedded and service selections stay bounded, while full inspection remains explicit', () => {
    const embedded = detail()
    const endpoint = '/waterline/api/instances/order/runs/run'
    assert.equal(embedded.withHistoryLimit(endpoint), endpoint + '?history_limit=200&observation=bounded')
    assert.equal(embedded.withHistoryLimit(endpoint + '?history_page_token=opaque'),
        endpoint + '?history_page_token=opaque&history_limit=200&observation=bounded')
    assert.equal(embedded.withHistoryLimit(endpoint + '?observation=complete'),
        endpoint + '?observation=complete&history_limit=200')
    assert.equal(detail({}, 'service').withHistoryLimit(endpoint), endpoint + '?history_limit=200&observation=bounded')
    assert.equal(embedded.withHistoryLimit('/waterline/api/flows/legacy'), '/waterline/api/flows/legacy?history_limit=200')
})

test('bounded observation never grants command authority and exports the selected run even when the stored current pointer changes', () => {
    const context = detail({ flow: { ...run, is_current_run: true, can_query: true, can_repair: true } })
    assert.equal(context.canAction('query', true), false)
    assert.equal(context.canAction('repair'), false)
    assert.equal(context.historyExportEndpoint(), '/waterline/api/instances/order/runs/run/history-export')
})

test('explicit deep inspection bookmarks remain usable while failure-event bookmarks preserve bounded reads', async () => {
    const requests = []
    const context = detail({ fetchFlow: async (path) => requests.push(path) })
    context.$route.hash = '#workflowStreams'
    await context.loadCanonicalFlow('order', 'run')
    assert.equal(requests.at(-1), '/waterline/api/instances/order/runs/run?observation=complete')
    context.$route.hash = '#history-event-1002'
    context.$route.query.history_page_token = 'opaque-failure'
    await context.loadCanonicalFlow('order', 'run')
    assert.equal(requests.at(-1), '/waterline/api/instances/order/runs/run?history_page_token=opaque-failure')
    assert.ok(context.withHistoryLimit(requests.at(-1)).endsWith('&observation=bounded'))
})

test('related child outcomes and wait timing render independently of the completed parent', () => {
    const context = detail({ flow: {
        ...run, status: 'completed',
        current_waits: [{ id: 'wait', kind: 'activity_retry', reason: 'Retry scheduled', state: 'planned', next_scheduled_resume_at: '2026-10-07T00:00:00Z' }],
        relationships: { children: { returned_count: 2, has_more: true, relationships: [
            { link_id: 'one', instance_id: 'child-one', run_id: 'failed-child', status: 'failed' },
            { link_id: 'two', instance_id: 'child-two', run_id: 'running-child', status: 'running' },
        ] } },
    } })
    assert.equal(context.lineageEntries().map(({ status }) => status).join(','), 'failed,running')
    assert.equal(context.relationshipWindowSummary(), '2 children shown, more available in full details')
    assert.equal(context.waitRows()[0].current_summary.state, 'planned')
    assert.equal(context.waitRows()[0].current_summary.next_scheduled_resume_at, '2026-10-07T00:00:00Z')
    assert.equal(context.flow.status, 'completed')
})

test('history pages retain earlier events and full inspection remains explicit on subsequent loads', async () => {
    const requests = []
    const context = detail({
        flow: { ...run, timeline: [{ sequence: 1 }], history_next_page_token: 'opaque-original-boundary' },
        $http: { get: async (path) => {
            requests.push(path)
            return { data: { ...run, timeline: [{ sequence: 2 }], history_next_page_token: null } }
        } },
    })
    assert.equal(await context.loadOlderHistory(), true)
    assert.equal(context.flow.timeline.map(({ sequence }) => sequence).join(','), '1,2')
    assert.ok(requests[0].includes('history_page_token=opaque-original-boundary'))
    assert.ok(requests[0].endsWith('&observation=bounded'))
    context.fetchFlow = async (path) => requests.push(path)
    await context.loadCompleteDetails()
    assert.equal(requests.at(-1), '/waterline/api/instances/order/runs/run?observation=complete')
    context.flow = { ...run, read_mode: undefined, timeline_total_count: 500 }
    await context.loadOlderHistory()
    assert.equal(requests.at(-1), '/waterline/api/instances/order/runs/run?observation=complete')
})

test('late initial selection responses cannot overwrite the newly selected run', async () => {
    const pending = []
    const context = detail({
        $http: { get: (path) => new Promise((resolve) => pending.push({ path, resolve })) },
        resetHistoryVirtualWindow() {}, scrollToRouteHash() {},
    })
    const first = context.fetchFlow('/waterline/api/instances/order/runs/old')
    const second = context.fetchFlow('/waterline/api/instances/order/runs/new')
    pending[1].resolve({ data: { ...run, selected_run_id: 'new' } })
    assert.equal(await second, true)
    pending[0].resolve({ data: { ...run, selected_run_id: 'old' } })
    assert.equal(await first, false)
    assert.equal(context.flow.selected_run_id, 'new')
    assert.equal(context.ready, true)
})

test('redrive lineage reads as redriven from and redriven as, not parent and child', () => {
    const context = detail({ flow: {
        ...run, read_mode: 'complete',
        parents: [{ id: 'redrive:source', link_type: 'redrive', workflow_instance_id: 'order', workflow_run_id: 'source', history_authority: 'typed_history' }],
        continuedWorkflows: [{ id: 'redrive:successor', link_type: 'redrive', workflow_instance_id: 'order', workflow_run_id: 'successor', history_authority: 'typed_history' }],
    } })
    assert.equal(context.lineageEntries().map(({ label, run_id }) => label + ':' + run_id).join(','),
        'Redriven from:source,Redriven as:successor')
    const german = detail({ $t: createWaterlineI18n('de').global.t })
    assert.equal(german.lineageLabel({ link_type: 'redrive' }, 'parent'), 'Erneut ausgeführt von')
    assert.equal(context.lineageLabel({ link_type: 'child_workflow' }, 'child'), 'Child')
})

test('redrive is offered only when the backend reports the failed run as eligible', () => {
    const offered = detail({ flow: { ...run, read_mode: 'complete', status: 'failed', can_redrive: true } })
    assert.equal(offered.canAction('redrive'), true)

    // An engine or server that reports no redrive eligibility never offers it.
    const silent = detail({ flow: { ...run, read_mode: 'complete', status: 'failed' } })
    assert.equal(silent.canAction('redrive'), false)

    const refused = detail({ flow: {
        ...run, read_mode: 'complete', status: 'failed', can_redrive: false, redrive_blocked_reason: 'unsupported_history',
    } })
    assert.equal(refused.canAction('redrive'), false)
    const row = refused.actionStateRows().find((row) => row.name === 'redrive')
    assert.equal(row.allowed, false)
    // Redrive's reading of a shared reason code, not repair's.
    assert.equal(refused.actionReasonLabel(row.reason, row.name), "This run's history has a step that redrive can't reuse yet.")
    assert.equal(refused.actionReasonLabel('unsupported_history', 'repair'),
        'The selected run only has older diagnostic history and no durable resume path for repair.')
    assert.equal(refused.commandRejectionMessage('already_redriven', 'redrive'), 'This run was already redriven.')
})

test('an accepted redrive opens the successor run', async () => {
    const pushed = []
    let reloaded = false
    const context = detail({
        flow: { ...run, read_mode: 'complete', status: 'failed', can_redrive: true },
        $router: { push: async (route) => pushed.push(route) },
        $dialog: () => ({}),
        loadRouteFlow: async () => { reloaded = true },
    })

    await context.handleCommandSuccess('redrive', null, { data: { outcome: 'redriven', run_id: 'successor' } })

    assert.equal(pushed.length, 1)
    assert.equal(JSON.stringify(pushed[0]), JSON.stringify(context.canonicalRoute('order', 'successor')))
    assert.equal(reloaded, false)
    assert.equal(context.commandSuccessMessage('redrive', { data: {} }),
        "Waterline started a new run from the failed run's completed steps.")
})

test('each redrive confirmation sends one request id', async () => {
    const posts = []
    const context = detail({
        flow: { ...run, read_mode: 'complete', status: 'failed', can_redrive: true },
        $http: { post: async (url, body) => { posts.push([url, body]); return { data: {} } } },
    })

    await context.submitInteractiveCommand('redrive', null, { request_id: 'request-1' })

    assert.equal(posts.length, 1)
    assert.equal(posts[0][0], '/waterline/api/instances/order/runs/run/redrive')
    assert.equal(JSON.stringify(posts[0][1]), JSON.stringify({ request_id: 'request-1' }))
    assert.notEqual(context.newRequestId(), context.newRequestId())
})

test('the redrive button renders only through canAction', () => {
    const template = source.match(/<template>([\s\S]*)<\/template>/)[1]
    const button = template.match(/<button[^>]*issueCommand\('redrive'\)[^>]*>/)
    assert.ok(button, 'redrive button')
    assert.match(button[0], /v-if="ready && canAction\('redrive'\)"/)
    const context = detail({ flow: { ...run, read_mode: 'complete', status: 'failed', can_redrive: false, redrive_blocked_reason: 'invalid_request_id' } })
    assert.equal(context.commandRejectionMessage('invalid_request_id', 'redrive'), 'The redrive request id is invalid.')
})

test('both history export links point at the retention notice for a pruned run', () => {
    const template = source.match(/<template>([\s\S]*)<\/template>/)[1]
    const links = template.match(/<a v-if="[^"]*historyExportEndpoint\(\)"[^>]*>/g)
    assert.equal(links.length, 2)
    for (const link of links) {
        assert.match(link, /:aria-describedby="hasDetailValue\(flow\.details_pruned_at\) \? 'wl-retention-notice' : null"/)
    }
    const notice = template.match(/<div id="wl-retention-notice"[^>]*>([\s\S]*?)<\/div>/)
    assert.ok(notice, 'retention notice')
    assert.match(notice[0], /v-if="hasDetailValue\(flow\.details_pruned_at\)"/)
    assert.ok(notice[1].includes('Its history export holds only the retained run record and is marked incomplete.'))
    assert.equal(createWaterlineI18n('de').global.t('Its history export holds only the retained run record and is marked incomplete.'),
        'Sein Verlaufsexport enthält nur den aufbewahrten Ausführungsdatensatz und ist als unvollständig markiert.')
})

test('an engine without redrive gives a definite refusal, not an unknown outcome', () => {
    const context = detail({ flow: { ...run, read_mode: 'complete', status: 'failed', can_redrive: true } })
    const error = { response: { status: 501, data: {
        accepted: false, reason: 'backend_capability_unavailable', rejection_reason: 'backend_capability_unavailable',
        capability: 'redrive', message: 'The installed workflow package does not support redrive.',
    } } }
    assert.equal(context.commandFailureTitle(error, 'redrive'), 'Command rejected')
    assert.equal(context.commandFailureMessage(error, 'redrive'), 'The connected workflow backend does not support this action.')
    const german = detail({ $t: createWaterlineI18n('de').global.t })
    assert.equal(german.commandRejectionMessage('backend_capability_unavailable', 'cancel'),
        'Das verbundene Workflow-Backend unterstützt diese Aktion nicht.')
})
