<template>
    <div class="wl-flow-detail">
        <div class="card wl-flow-detail__summary-card">
            <div class="card-header d-flex align-items-start justify-content-between flex-wrap wl-flow-detail__summary-header">
                <div class="wl-flow-detail__headline">
                    <div class="wl-flow-detail__eyebrow">{{ ready && hasDetailValue(flow.instance_id) ? $t('Workflow instance') : $t('Workflow run') }}</div>
                    <h1 class="wl-flow-detail__title" v-if="!ready">{{ $t("Flow Preview") }}</h1>
                    <h1 class="wl-flow-detail__title" v-if="ready">{{ flow.class }}</h1>

                    <div v-if="ready" class="wl-flow-detail__headline-meta">
                        <span class="wl-flow-detail__status" :class="detailStatusClass(flow.status)">
                            {{ stateLabel(flow.status) }}
                            <template v-if="hasDetailValue(flow.status_bucket)">
                                <span class="wl-flow-detail__status-slash">/</span>
                                {{ stateLabel(flow.status_bucket) }}
                            </template>
                        </span>

                        <span class="wl-flow-detail__headline-pill mono" v-if="hasDetailValue(flow.engine_source)">
                            {{ $t("engine") }} {{ flow.engine_source.toUpperCase() }}<template v-if="hasDetailValue(flow.engine_version)"> {{ flow.engine_version }}</template>
                        </span>

                        <span class="wl-flow-detail__headline-pill mono" v-if="hasDetailValue(flow.instance_id)">
                            {{ $t("instance") }} {{ flow.instance_id }}
                        </span>

                        <span class="wl-flow-detail__headline-pill mono" v-if="hasDetailValue(flow.run_id)">
                            {{ $t("run") }} {{ flow.run_id }}
                        </span>

                        <span class="wl-flow-detail__headline-pill mono" v-if="hasDetailValue(flow.namespace)">
                            {{ $t("namespace") }} {{ flow.namespace }}
                        </span>
                    </div>
                </div>

                <div class="d-flex align-items-center flex-wrap justify-content-end wl-flow-detail__header-actions">
                    <button v-if="ready && canIssueQuery()"
                        class="btn btn-outline-secondary btn-sm mr-2 wl-flow-detail__action-btn"
                        @click="issueCommand('query')">
                        {{ $t("Query") }}
                    </button>

                    <button v-if="ready && canIssueSignal()"
                        class="btn btn-outline-primary btn-sm mr-2 wl-flow-detail__action-btn"
                        @click="issueCommand('signal')">
                        {{ $t("Signal") }}
                    </button>

                    <button v-if="ready && canIssueUpdate()"
                        class="btn btn-outline-success btn-sm mr-2 wl-flow-detail__action-btn"
                        @click="issueCommand('update')">
                        {{ $t("Update") }}
                    </button>

                    <a v-if="ready && historyExportEndpoint()"
                        class="btn btn-outline-secondary btn-sm mr-2 wl-flow-detail__action-btn"
                        :href="historyExportEndpoint()"
                        :aria-describedby="hasDetailValue(flow.details_pruned_at) ? 'wl-retention-notice' : null"
                        target="_blank"
                        rel="noopener">
                        {{ $t("Export History") }}
                    </a>

                    <button v-if="ready && canAction('repair')"
                        class="btn btn-outline-info btn-sm mr-2 wl-flow-detail__action-btn"
                        @click="issueCommand('repair')">
                        {{ $t("Repair") }}
                    </button>

                    <button v-if="ready && canAction('cancel', flow.can_issue_terminal_commands)"
                        class="btn btn-outline-warning btn-sm mr-2 wl-flow-detail__action-btn"
                        @click="issueCommand('cancel')">
                        {{ $t("Cancel") }}
                    </button>

                    <button v-if="ready && canAction('terminate', flow.can_issue_terminal_commands)"
                        class="btn btn-outline-danger btn-sm mr-3 wl-flow-detail__action-btn"
                        @click="issueCommand('terminate')">
                        {{ $t("Terminate") }}
                    </button>

                    <button v-if="ready && canAction('archive')"
                        class="btn btn-outline-secondary btn-sm mr-3 wl-flow-detail__action-btn"
                        @click="issueCommand('archive')">
                        {{ $t("Archive") }}
                    </button>

                    <button v-if="ready && canAction('redrive')"
                        class="btn btn-outline-success btn-sm mr-3 wl-flow-detail__action-btn"
                        @click="issueCommand('redrive')">
                        {{ $t("Redrive") }}
                    </button>

                    <a class="wl-flow-detail__collapse-link" data-toggle="collapse" href="#collapseDetails" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                        {{ $t("Collapse") }}
                    </a>
                </div>
            </div>

            <div v-if="!ready && !loadingError"
                class="d-flex align-items-center justify-content-center card-bg-secondary p-5 bottom-radius">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" class="icon spin mr-2 fill-text-color">
                    <path
                        d="M12 10a2 2 0 0 1-3.41 1.41A2 2 0 0 1 10 8V0a9.97 9.97 0 0 1 10 10h-8zm7.9 1.41A10 10 0 1 1 8.59.1v2.03a8 8 0 1 0 9.29 9.29h2.02zm-4.07 0a6 6 0 1 1-7.25-7.25v2.1a3.99 3.99 0 0 0-1.4 6.57 4 4 0 0 0 6.56-1.42h2.1z">
                    </path>
                </svg>

                <span>{{ $t("Loading...") }}</span>
            </div>

            <div v-if="!ready && loadingError"
                class="d-flex flex-column align-items-center justify-content-center text-center card-bg-secondary p-5 bottom-radius">
                <strong>{{ $t("Flow preview unavailable") }}</strong>
                <span class="text-muted mt-2">{{ loadingError }}</span>
                <button class="btn btn-outline-primary btn-sm mt-3" @click="retryFlowLoad">
                    {{ $t("Retry") }}
                </button>
                <button v-if="isCanonicalRoute()" class="btn btn-outline-secondary btn-sm mt-2" @click="loadCompleteDetails">
                    {{ $t("Open complete details") }}
                </button>
            </div>

            <div class="card-body card-bg-secondary collapse show wl-flow-detail__summary-body" id="collapseDetails" v-if="ready">
                <div v-if="flow.read_mode === 'bounded'" class="mb-3" role="status">
                    <div class="small text-muted mb-2">
                        {{ $t("Status, current waits, related runs and recent failures are loaded first. Inspect the full details for inputs, results, actions and recovery diagnostics.") }}
                    </div>
                    <div class="small text-muted mb-2">
                        {{ flow.operator_scope && flow.operator_scope.label }}
                        {{ $t("/ observed") }} {{ timestamp(flow.observed_at) }}
                    </div>
                    <button class="btn btn-outline-secondary btn-sm" @click="loadCompleteDetails">
                        {{ $t("Inspect full details") }}
                    </button>
                </div>
                <div class="row mb-2">
                    <div class="col-md-2"><strong>{{ $t("ID") }}</strong></div>
                    <div class="col">{{ flow.id }}</div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.engine_source)">
                    <div class="col-md-2"><strong>{{ $t("Execution Engine") }}</strong></div>
                    <div class="col">
                        {{ flow.engine_source.toUpperCase() }}<span v-if="hasDetailValue(flow.engine_version)"> {{ flow.engine_version }}</span>
                        <span v-if="hasDetailValue(flow.execution_engine)"> / {{ flow.execution_engine }}</span>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.instance_id)">
                    <div class="col-md-2"><strong>{{ $t("Instance ID") }}</strong></div>
                    <div class="col">{{ flow.instance_id }}</div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.run_id)">
                    <div class="col-md-2"><strong>{{ $t("Run ID") }}</strong></div>
                    <div class="col">{{ flow.run_id }}</div>
                </div>

                <div class="row mb-2">
                    <div class="col-md-2"><strong>{{ $t("Status") }}</strong></div>
                    <div class="col">
                        {{ stateLabel(flow.status) }}
                        <span v-if="hasDetailValue(flow.status_bucket)"> / {{ stateLabel(flow.status_bucket) }}</span>
                    </div>
                </div>

                <div class="row mb-2" v-if="flow.timeout_cleanup && hasDetailValue(flow.timeout_cleanup.outcome)">
                    <div class="col-md-2"><strong>{{ $t("Timeout cleanup") }}</strong></div>
                    <div class="col">
                        {{ stateLabel(flow.timeout_cleanup.outcome) }}
                        <span v-if="hasDetailValue(flow.timeout_cleanup.cleanup_deadline_at)" class="text-muted">
                            · {{ $t("Cleanup deadline") }} {{ timestamp(flow.timeout_cleanup.cleanup_deadline_at) }}
                        </span>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.namespace)">
                    <div class="col-md-2"><strong>{{ $t("Namespace") }}</strong></div>
                    <div class="col">{{ flow.namespace }}</div>
                </div>

                <div class="row mb-2" v-if="flow.workflow_classification">
                    <div class="col-md-2"><strong>{{ $t("Classification") }}</strong></div>
                    <div class="col">{{ flow.workflow_classification }}</div>
                </div>

                <div class="row mb-2" v-if="flow.current_waits_state === 'unavailable'">
                    <div class="col-md-2"><strong>{{ $t("Current wait") }}</strong></div>
                    <div class="col text-muted">{{ $t("Current wait information is unavailable from this backend.") }}</div>
                </div>
                <div class="row mb-2" v-if="flow.current_waits_state === 'partial'">
                    <div class="col-md-2"><strong>{{ $t("Current wait") }}</strong></div>
                    <div class="col text-muted">{{ $t("A wait summary is available. Additional waits and dependency details may be unavailable.") }}</div>
                </div>

                <div class="alert alert-info mt-3" role="status"
                    v-if="flow.workflow_classification === 'coordinator' && flow.status === 'completed'">
                    {{ $t("Completed describes this coordinator run. Related executions have their own outcomes.") }}
                </div>

                <template v-if="flow.application_context">
                    <div class="row mb-2" v-for="field in flow.application_context.fields" :key="'context-' + field.name">
                        <div class="col-md-2"><strong>{{ field.label }}</strong></div>
                        <div class="col">
                            {{ field.state === 'available' ? field.value : $t('Unavailable') }}
                            <span v-if="field.truncated" class="text-muted">{{ $t("(shortened)") }}</span>
                        </div>
                    </div>
                    <div class="row mb-2" v-if="flow.application_context.links.length">
                        <div class="col-md-2"><strong>{{ $t("Application") }}</strong></div>
                        <div class="col">
                            <a v-for="link in flow.application_context.links" :key="link.name" :href="link.url"
                                class="mr-3" target="_blank" rel="noopener noreferrer">{{ link.label }}</a>
                        </div>
                    </div>
                </template>

                <div class="row mb-2" v-if="workflowTaskAttention(flow)">
                    <div class="col-md-2"><strong>{{ $t("Task Lease Loss") }}</strong></div>
                    <div class="col">
                        <span class="badge badge-warning mr-2">
                            {{ $t("Task lease losses ({value1})", { value1: workflowTaskAttention(flow).consecutive }) }}
                        </span>
                        <span class="text-muted">{{ $t("The workflow task was retried after losing its lease.") }}</span>
                    </div>
                </div>

                <div class="row mb-2" v-if="taskProblemBadge(flow)">
                    <div class="col-md-2"><strong>{{ $t("Task Problems") }}</strong></div>
                    <div class="col">
                        <span :class="taskProblemBadgeClass(flow)" class="badge mr-2">
                            {{ taskProblemBadge(flow).label }}
                        </span>
                        <span class="text-muted">{{ taskProblemBadge(flow).description }}</span>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.read_only_reason)">
                    <div class="col-md-2"><strong>{{ $t("Mode") }}</strong></div>
                    <div class="col">{{ flow.read_only_reason }}</div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.archived_at)">
                    <div class="col-md-2"><strong>{{ $t("Archived At") }}</strong></div>
                    <div class="col">
                        {{ timestamp(flow.archived_at) }}
                        <span v-if="hasDetailValue(flow.archive_reason)" class="text-muted"> / {{ flow.archive_reason }}</span>
                    </div>
                </div>

                <div id="wl-retention-notice" class="alert alert-info mt-3" role="status" v-if="hasDetailValue(flow.details_pruned_at)">
                    <strong>{{ $t("Details removed by retention.") }}</strong>
                    {{ $t("History and error details were removed at") }} {{ timestamp(flow.details_pruned_at) }}{{ $t(". The run's") }} {{ stateLabel(flow.status) }} {{ $t("status is retained.") }}
                    {{ $t("Its history export holds only the retained run record and is marked incomplete.") }}
                </div>

                <div class="row mb-2" v-if="actionStateRows().length">
                    <div class="col-md-2"><strong>{{ $t("Actions") }}</strong></div>
                    <div class="col">
                        <div v-for="action in actionStateRows()" :key="action.name">
                            {{ action.label }}: {{ action.allowed ? $t('available') : $t('blocked') }}
                            <span v-if="hasDetailValue(action.reason)" class="text-muted">({{ actionReasonLabel(action.reason, action.name) }})</span>
                        </div>
                    </div>
                </div>

                <div class="row mb-2">
                    <div class="col-md-2"><strong>{{ $t("Started At") }}</strong></div>
                    <div class="col">{{ timestamp(flow.created_at) }}</div>
                </div>

                <div class="row mb-2">
                    <div class="col-md-2"><strong>{{ $t("Closed At") }}</strong></div>
                    <div class="col" v-if="isClosed(flow)">{{ timestamp(flow.closed_at || flow.updated_at) }}</div>
                    <div class="col" v-else>-</div>
                </div>

                <div class="row mb-2">
                    <div class="col-md-2"><strong>{{ $t("Duration") }}</strong></div>
                    <div class="col" v-if="isClosed(flow)">{{ duration(flow.created_at, flow.closed_at || flow.updated_at) }}</div>
                    <div class="col" v-else>-</div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.connection)">
                    <div class="col-md-2"><strong>{{ $t("Connection") }}</strong></div>
                    <div class="col">{{ flow.connection }}</div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.queue)">
                    <div class="col-md-2"><strong>{{ $t("Queue") }}</strong></div>
                    <div class="col">{{ flow.queue }}</div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.business_key)">
                    <div class="col-md-2"><strong>{{ $t("Business Key") }}</strong></div>
                    <div class="col">{{ flow.business_key }}</div>
                </div>

                <div class="row mb-2" v-if="hasObjectEntries(flow.visibility_labels)">
                    <div class="col-md-2"><strong>{{ $t("Labels") }}</strong></div>
                    <div class="col">
                        <pre class="mb-0">{{ prettyJson(flow.visibility_labels) }}</pre>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasObjectEntries(flow.memo)">
                    <div class="col-md-2"><strong>{{ $t("Memo") }}</strong></div>
                    <div class="col">
                        <pre class="mb-0">{{ prettyJson(flow.memo) }}</pre>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasObjectEntries(flow.search_attributes)">
                    <div class="col-md-2"><strong>{{ $t("Search Attributes") }}</strong></div>
                    <div class="col">
                        <SearchAttributeRenderer :attributes="flow.search_attributes" />
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.execution_timeout_seconds) || hasDetailValue(flow.run_timeout_seconds)">
                    <div class="col-md-2"><strong>{{ $t("Timeouts") }}</strong></div>
                    <div class="col">
                        <div v-if="hasDetailValue(flow.execution_timeout_seconds)">
                            {{ $t("Execution:") }} {{ formatTimeoutDuration(flow.execution_timeout_seconds) }}
                            <span class="small text-muted" v-if="hasDetailValue(flow.execution_deadline_at)">
                                {{ $t("(deadline") }} {{ readableTimestamp(flow.execution_deadline_at) }})
                            </span>
                        </div>
                        <div v-if="hasDetailValue(flow.run_timeout_seconds)">
                            {{ $t("Run:") }} {{ formatTimeoutDuration(flow.run_timeout_seconds) }}
                            <span class="small text-muted" v-if="hasDetailValue(flow.run_deadline_at)">
                                {{ $t("(deadline") }} {{ readableTimestamp(flow.run_deadline_at) }})
                            </span>
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="declaredSignalTargets().length">
                    <div class="col-md-2"><strong>{{ $t("Signals") }}</strong></div>
                    <div class="col">
                        <div v-for="target in declaredSignalTargets()" :key="target.name">
                            {{ signalTargetLabel(target) }}
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="declaredQueryTargets().length">
                    <div class="col-md-2"><strong>{{ $t("Queries") }}</strong></div>
                    <div class="col">
                        <div v-for="target in declaredQueryTargets()" :key="target.name">
                            {{ queryTargetLabel(target) }}
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.declared_contract_source)">
                    <div class="col-md-2"><strong>{{ $t("Command Contract") }}</strong></div>
                    <div class="col">{{ contractSourceLabel(flow.declared_contract_source) }}</div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.declared_entry_method)">
                    <div class="col-md-2"><strong>{{ $t("Entry Method") }}</strong></div>
                    <div class="col">
                        <div>
                            <code>{{ flow.declared_entry_method }}()</code>
                            <span v-if="flow.declared_entry_mode === 'compatibility'" class="small text-muted">
                                {{ $t("review required") }}
                            </span>
                        </div>
                        <div class="small text-muted" v-if="hasDetailValue(flow.declared_entry_declaring_class)">
                            {{ $t("Declared on") }} {{ flow.declared_entry_declaring_class }}
                        </div>
                        <div class="small text-muted" v-else-if="flow.declared_entry_mode === 'compatibility'">
                            {{ $t("This run was recorded with older entry-contract metadata. Review command targets before relying on signals, updates, or queries for this run.") }}
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="declaredUpdateTargets().length">
                    <div class="col-md-2"><strong>{{ $t("Updates") }}</strong></div>
                    <div class="col">
                        <div v-for="target in declaredUpdateTargets()" :key="target.name">
                            {{ updateTargetLabel(target) }}
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.declared_contract_source)">
                    <div class="col-md-2"><strong>{{ $t("Contract Source") }}</strong></div>
                    <div class="col">
                        {{ contractSourceLabel(flow.declared_contract_source) }}
                        <div
                            class="small text-muted"
                            v-if="flow.declared_contract_backfill_needed === true && flow.declared_contract_backfill_available === true"
                        >
                            {{ $t("This run still needs command-contract normalization. The background repair/watchdog loop will keep trying to persist it while a compatible build is active; a compatible selected-run detail or history-export read can also persist it immediately. Use") }}
                            <code>php artisan workflow:v2:repair-pass</code> {{ $t("to force the next batch,") }}
                            <code>php artisan workflow:v2:rebuild-projections --needs-rebuild</code>
                            {{ $t("to sweep untouched runs with the rest of the selected-run projection drift, or run") }}
                            <code>php artisan workflow:v2:backfill-command-contracts --dry-run</code>
                            {{ $t("and then rerun that command without") }} <code>--dry-run</code> {{ $t("before relying on this run after a class move.") }}
                        </div>
                        <div
                            class="small text-muted"
                            v-else-if="flow.declared_contract_backfill_needed === true && flow.engine_source === 'service'"
                        >
                            <p class="mb-1">{{ $t("Command declarations are missing for this service run.") }}</p>
                            <p class="mb-1">{{ $t("A workflow fingerprint does not identify signal, query, or update handlers. Check the run history and current worker registrations before deciding which commands are available.") }}</p>
                            <p class="mb-0">{{ $t("For new SDK runs, register a compatible worker that publishes command-contract metadata before starting the workflow.") }}</p>
                        </div>
                        <div
                            class="small text-muted"
                            v-else-if="flow.declared_contract_backfill_needed === true"
                        >
                            {{ $t("This run still needs command-contract normalization, but the current build can no longer resolve the workflow definition needed to finish it. The remaining target list is diagnostic metadata until a compatible build persists the missing durable snapshot. Named query arguments and named JSON-object signal or update payloads reject when the missing durable contract is required, and query or update execution still stays blocked when the workflow definition itself is unavailable.") }}
                        </div>
                        <div class="small text-muted" v-else-if="flow.declared_contract_source === 'live_definition'">
                            {{ $t("This response fell back to the current PHP definition before durable command-contract normalization completed.") }}
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.workflow_definition_fingerprint) || hasDetailValue(flow.workflow_definition_current_fingerprint) || flow.workflow_definition_matches_current !== null">
                    <div class="col-md-2"><strong>{{ $t("Definition") }}</strong></div>
                    <div class="col">
                        <div v-if="hasDetailValue(flow.workflow_definition_fingerprint)">
                            {{ $t("Start fingerprint:") }} {{ flow.workflow_definition_fingerprint }}
                        </div>
                        <div class="small text-muted" v-if="hasDetailValue(flow.workflow_definition_current_fingerprint)">
                            {{ $t("Current fingerprint:") }} {{ flow.workflow_definition_current_fingerprint }}
                        </div>
                        <div class="small text-muted" v-if="flow.workflow_definition_matches_current === true">
                            {{ $t("Matches the current loadable workflow definition.") }}
                        </div>
                        <div class="small text-muted" v-else-if="flow.workflow_definition_matches_current === false">
                            {{ $t("Selected run started on a different workflow definition than the current loadable class.") }}
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.workflow_determinism_status)">
                    <div class="col-md-2"><strong>{{ $t("Replay Safety") }}</strong></div>
                    <div class="col">
                        <div>{{ workflowDeterminismStatusLabel(flow.workflow_determinism_status, flow.workflow_determinism_source) }}</div>
                        <div class="small text-muted" v-if="hasDetailValue(flow.workflow_determinism_source)">
                            {{ $t("Source:") }} {{ contractSourceLabel(flow.workflow_determinism_source) }}
                        </div>
                        <div
                            v-for="finding in workflowDeterminismFindings()"
                            :key="workflowDeterminismFindingKey(finding)"
                            class="small text-muted"
                        >
                            {{ workflowDeterminismFindingLabel(finding) }}
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.compatibility) || flow.compatibility_supported === false || hasDetailValue(flow.compatibility_supported_in_fleet)">
                    <div class="col-md-2"><strong>{{ $t("Compatibility") }}</strong></div>
                    <div class="col">
                        <div>{{ flow.compatibility || '-' }}</div>
                        <div class="small text-muted" v-if="hasDetailValue(flow.compatibility_namespace)">
                            {{ $t("Namespace:") }} {{ flow.compatibility_namespace }}
                        </div>
                        <div class="small text-muted" v-if="hasDetailValue(flow.compatibility_semantics && flow.compatibility_semantics.operator_summary)">
                            {{ flow.compatibility_semantics.operator_summary }}
                        </div>
                        <div class="small text-muted" v-if="flow.compatibility_supported === false && hasDetailValue(flow.compatibility_reason)">
                            {{ $t("Claimable by this build:") }} {{ flow.compatibility_reason }}
                        </div>
                        <div class="small text-muted" v-if="hasDetailValue(flow.compatibility_supported_in_fleet)">
                            {{ $t("Supported in active fleet:") }} {{ compatibilityFleetSummary(flow.compatibility_supported_in_fleet) }}
                        </div>
                        <div class="small text-muted" v-if="flow.compatibility_supported_in_fleet === false && hasDetailValue(flow.compatibility_fleet_reason)">
                            {{ flow.compatibility_fleet_reason }}
                        </div>
                        <div class="small text-muted mt-1" v-if="compatibilityFleetRows(flow.compatibility_fleet).length">
                            <div v-for="snapshot in compatibilityFleetRows(flow.compatibility_fleet)" :key="compatibilityFleetKey(snapshot)">
                                {{ compatibilityFleetLabel(snapshot) }}
                                <span v-if="hasDetailValue(snapshot.expires_at)">
                                    {{ $t("until") }} {{ timestamp(snapshot.expires_at) }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="!flow.is_current_run && flow.current_run_id">
                    <div class="col-md-2"><strong>{{ $t("Current Run") }}</strong></div>
                    <div class="col">
                        <router-link :to="canonicalRoute(flow.instance_id, flow.current_run_id)">
                            {{ flow.current_run_id }}
                        </router-link>
                        <span v-if="flow.current_run_status">
                            ({{ stateLabel(flow.current_run_status) }}<span v-if="flow.current_run_status_bucket"> / {{ stateLabel(flow.current_run_status_bucket) }}</span>)
                        </span>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.current_run_source)">
                    <div class="col-md-2"><strong>{{ $t("Current Run Source") }}</strong></div>
                    <div class="col">
                        {{ currentRunSourceLabel(flow.current_run_source) }}
                    </div>
                </div>

                <div class="row mb-2" v-if="runNavigationRows().length > 1">
                    <div class="col-md-2"><strong>{{ $t("Runs") }}</strong></div>
                    <div class="col">
                        <div v-for="entry in runNavigationRows()" :key="entry.run_id">
                            <router-link v-if="entry.instance_id && entry.run_id"
                                :to="canonicalRoute(entry.instance_id, entry.run_id)">
                                {{ $t("Run") }} {{ entry.run_number }} / {{ entry.run_id }}
                            </router-link>
                            <span v-else>{{ $t("Run") }} {{ entry.run_number }} / {{ entry.run_id }}</span>
                            <span v-if="entry.is_selected_run" class="badge badge-info ml-1">{{ $t("Viewing") }}</span>
                            <span v-if="entry.is_current_run" class="badge badge-success ml-1">{{ $t("Current") }}</span>
                            <span v-if="entry.status">
                                - {{ stateLabel(entry.status) }}<span v-if="entry.status_bucket"> / {{ stateLabel(entry.status_bucket) }}</span>
                            </span>
                            <span v-else-if="entry.metadata_state === 'unavailable'" class="text-muted"> {{ $t("/ status unavailable") }}</span>
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.wait_reason)">
                    <div class="col-md-2"><strong>{{ $t("Wait") }}</strong></div>
                    <div class="col">
                        {{ flow.wait_reason }}
                        <span v-if="hasDetailValue(flow.wait_kind)">
                            ({{ flow.wait_kind }})
                        </span>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.open_wait_id)">
                    <div class="col-md-2"><strong>{{ $t("Open Wait ID") }}</strong></div>
                    <div class="col">{{ flow.open_wait_id }}</div>
                </div>

                <div class="row mb-2" v-if="currentChildIdentityRows().length">
                    <div class="col-md-2"><strong>{{ $t("Current Child") }}</strong></div>
                    <div class="col">
                        <div v-for="detail in currentChildIdentityRows()" :key="detail">
                            {{ detail }}
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.open_wait_count) && flow.open_wait_count > 1">
                    <div class="col-md-2"><strong>{{ $t("Open Waits") }}</strong></div>
                    <div class="col">{{ flow.open_wait_count }}</div>
                </div>

                <div class="row mb-2" v-if="resumeSourceSummary(flow.resume_source_kind, flow.resume_source_id)">
                    <div class="col-md-2"><strong>{{ $t("Resume Source") }}</strong></div>
                    <div class="col">{{ resumeSourceSummary(flow.resume_source_kind, flow.resume_source_id) }}</div>
                </div>

                <div class="row mb-2" v-if="flow.read_mode !== 'bounded' && hasDetailValue(flow.liveness_reason)">
                    <div class="col-md-2"><strong>{{ $t("Liveness") }}</strong></div>
                    <div class="col">
                        {{ flow.liveness_reason }}
                        <span v-if="hasDetailValue(flow.liveness_state)">
                            ({{ flow.liveness_state }})
                        </span>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.next_task_id)">
                    <div class="col-md-2"><strong>{{ $t("Next Task") }}</strong></div>
                    <div class="col">
                        {{ flow.next_task_type }} / {{ stateLabel(flow.next_task_status) }} / {{ flow.next_task_id }}
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.history_event_count) || hasDetailValue(flow.history_size_bytes)">
                    <div class="col-md-2"><strong>{{ $t("History Budget") }}</strong></div>
                    <div class="col">
                        {{ historyBudgetSummary(flow) }}
                        <span v-if="flow.continue_as_new_recommended" class="badge badge-warning ml-1">
                            {{ $t("Continue as new recommended") }}
                        </span>
                    </div>
                </div>

                <div class="row mb-2" v-if="hasDetailValue(flow.retained_history_event_count) && hasDetailValue(flow.retained_exception_count)">
                    <div class="col-md-2"><strong>{{ $t("Retained Details") }}</strong></div>
                    <div class="col">
                        {{ Number(flow.retained_history_event_count).toLocaleString(this.$i18n.locale) }} {{ $t("history events,") }}
                        {{ Number(flow.retained_exception_count).toLocaleString(this.$i18n.locale) }} {{ $t("failure records") }}
                    </div>
                </div>

                <div class="row mb-2" v-if="flow.continue_as_new_refusal">
                    <div class="col-md-2"><strong>{{ $t("Promotion unavailable") }}</strong></div>
                    <div class="col">
                        {{ $t("No eligible promoted build serves this workflow type on its queue.") }}
                        <div class="small text-muted">
                            {{ $t("Workflow task {task} · attempt {attempt} · {status}", {
                                task: flow.continue_as_new_refusal.task_id,
                                attempt: flow.continue_as_new_refusal.workflow_task_attempt,
                                status: stateLabel(flow.continue_as_new_refusal.status),
                            }) }}
                        </div>
                        <div v-if="flow.continue_as_new_refusal.available_at" class="small text-muted">
                            {{ $t("Next retry at {time}", { time: readableTimestamp(flow.continue_as_new_refusal.available_at) }) }}
                        </div>
                    </div>
                </div>

                <div class="row mb-2" v-if="lineageEntries().length">
                    <div class="col-md-2"><strong>{{ $t("Lineage") }}</strong></div>
                    <div class="col">
                        <div class="small text-muted mb-1" v-if="hasDetailValue(flow.lineage_projection_source)">
                            {{ projectionSourceLabel(flow.lineage_projection_source) }}
                        </div>
                        <div class="small text-muted mb-1" v-if="flow.read_mode === 'bounded'">
                            {{ $t("Related runs have independent outcomes.") }} {{ relationshipWindowSummary() }}
                        </div>
                        <div v-for="entry in lineageEntries()" :key="entry.key">
                            <strong>{{ entry.label }}:</strong>
                            <router-link v-if="entry.instance_id && entry.run_id"
                                :to="canonicalRoute(entry.instance_id, entry.run_id)">
                                {{ entry.display_id }}
                            </router-link>
                            <span v-else>{{ entry.display_id }}</span>
                            <span v-if="entry.run_number"> {{ $t("(run") }} {{ entry.run_number }})</span>
                            <span v-if="entry.status">
                                - {{ stateLabel(entry.status) }}<span v-if="entry.status_bucket"> / {{ stateLabel(entry.status_bucket) }}</span>
                            </span>
                            <div v-if="entry.build_transition" class="small">
                                {{ continuationBuildLabel(entry.build_transition) }}
                            </div>
                            <div
                                v-for="detail in lineageIdentityRows(entry)"
                                :key="entry.key + '-' + detail"
                                class="small text-muted"
                            >
                                {{ detail }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && flow.read_mode !== 'bounded'">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5>{{ $t("Arguments") }}</h5>

                <a data-toggle="collapse" href="#collapseArguments" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body code-bg text-white collapse show" id="collapseArguments">
                <span v-if="flow.payload_previews?.input_omitted">{{ $t("Too large or nested too deeply to show") }}</span>
                <span v-else-if="isProtectedPayload(unserialize(flow.arguments))">{{ $t("Protected payload") }}</span>
                <vue-json-pretty v-else :data="unserialize(flow.arguments)"></vue-json-pretty>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && flow.read_mode !== 'bounded' && isClosed(flow)">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5>{{ $t("Output") }}</h5>

                <a data-toggle="collapse" href="#collapseOutput" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body code-bg text-white collapse show" id="collapseOutput">
                <span v-if="flow.payload_previews?.output_omitted">{{ $t("Too large or nested too deeply to show") }}</span>
                <span v-else-if="isProtectedPayload(unserialize(flow.output))">{{ $t("Protected payload") }}</span>
                <vue-json-pretty v-else :data="unserialize(flow.output)"></vue-json-pretty>
            </div>
        </div>

        <CancellationCascadeView v-if="ready && flow.read_mode !== 'bounded'" :diagnostics="flow" />

        <div class="card mt-4" v-if="ready" id="failureSummary">
            <div class="card-header"><h5>{{ $t("Recent failures") }}</h5></div>
            <div class="card-body">
                <div class="small text-muted mb-2" v-if="failureSummaryView().state === 'pruned'">
                    {{ $t("Execution details have been pruned. Retained failures may have incomplete history evidence.") }}
                </div>
                <div v-if="failureSummaryView().state === 'unavailable'">
                    {{ $t("Failure information is unavailable for this run.") }}
                </div>
                <div v-else-if="!failureSummaryView().rows.length">
                    {{ failureSummaryView().state === 'pruned' ? $t('No retained failure details.') : $t('No failures reported in this view.') }}
                </div>
                <div v-for="failure in failureSummaryView().rows" :key="failure.id" class="mb-3">
                    <strong>{{ failure.type || $t('Failure') }}</strong>
                    <span v-if="failure.handled === true" class="badge badge-secondary ml-2">{{ $t("Handled") }}</span>
                    <div v-if="failure.message" class="wl-failure-message">{{ failure.message }}</div>
                    <div v-if="failure.message_truncated" class="small text-muted">{{ $t("Message shortened for display.") }}</div>
                    <div class="small text-muted" v-if="failure.source_id">
                        {{ failure.source_kind || $t('Source') }} / {{ failure.source_id }}
                    </div>
                    <div class="small text-muted" v-if="failure.recorded_at">{{ timestamp(failure.recorded_at) }}</div>
                    <a v-if="failure.event_sequence" :href="failureEventHref(failure)"
                        class="small" @click.prevent="focusFailureEvent(failure)">
                        {{ $t("View history event #") }}{{ failure.event_sequence }}
                    </a>
                    <div v-else class="small text-muted">{{ failureEvidenceLabel(failure.evidence_state) }}</div>
                </div>
                <div class="small text-muted" v-if="failureSummaryView().truncated">
                    {{ $t("Showing") }} {{ failureSummaryView().rows.length }} {{ $t("recent failures. Additional failures may exist.") }}
                </div>
            </div>
        </div>

        <div :class="diagnosticsBannerClass()" v-if="ready && diagnosticRows().length" role="alert">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <strong>{{ $t("Issues detected") }}</strong>
                    <span class="small ml-2">{{ diagnosticsSummary() }}</span>
                </div>

                <a data-toggle="collapse" href="#collapseRunDiagnostics" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="collapse show mt-3" id="collapseRunDiagnostics">
                <div
                    v-for="(diagnostic, index) in diagnosticRows()"
                    :key="diagnostic.code + '-' + index"
                    class="mb-3"
                >
                    <div class="d-flex align-items-center">
                        <span :class="diagnosticSeverityBadgeClass(diagnostic)" class="mr-2">
                            {{ diagnosticSeverityLabel(diagnostic.severity) }}
                        </span>
                        <strong>{{ diagnostic.title }}</strong>
                    </div>
                    <div class="mt-1">{{ diagnostic.summary }}</div>
                    <div
                        class="small text-muted mt-1 font-italic"
                        v-if="hasDetailValue(diagnostic.guidance)"
                    >
                        {{ diagnostic.guidance }}
                    </div>
                    <div class="small mt-1" v-if="diagnosticEvidenceRows(diagnostic).length">
                        {{ diagnosticEvidenceRows(diagnostic).join(' | ') }}
                    </div>
                    <a
                        v-if="hasDetailValue(diagnostic.docs_url)"
                        class="small"
                        :href="diagnostic.docs_url"
                        target="_blank"
                        rel="noopener"
                    >
                        {{ $t("Docs") }}
                    </a>
                </div>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && flow.chartData && flow.chartData.length">
            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5>{{ $t("Timeline Chart") }}</h5>
                    <div class="small text-muted" v-if="chartHasDiagnosticRows()">
                        {{ $t("Compatibility chart entries marked from older mutable activity rows are diagnostic only. Use Activities and History for the durable contract.") }}
                    </div>
                </div>

                <a data-toggle="collapse" href="#collapseTimeline" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body code-bg text-white collapse show" id="collapseTimeline">
                <apexchart type="rangeBar" height="350" :options="chartOptions" :series="series"></apexchart>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && flow.timeline && flow.timeline.length">
            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5>{{ $t("History") }}</h5>
                    <div class="small text-muted" v-if="hasDetailValue(flow.timeline_projection_source)">
                        {{ projectionSourceLabel(flow.timeline_projection_source) }}
                    </div>
                    <div class="small text-muted">
                        {{ timelineWindowSummary() }}
                    </div>
                </div>

                <div class="d-flex align-items-center">
                    <div class="btn-group btn-group-sm mr-2" role="group" :aria-label="$t('History view')">
                        <button
                            type="button"
                            class="btn"
                            :class="runDetailTab() === 'timeline' ? 'btn-secondary' : 'btn-outline-secondary'"
                            :disabled="savingRunDetailPreferences"
                            @click="setRunDetailTab('timeline')">
                            {{ $t("Timeline") }}
                        </button>
                        <button
                            type="button"
                            class="btn"
                            :class="runDetailTab() === 'events' ? 'btn-secondary' : 'btn-outline-secondary'"
                            :disabled="savingRunDetailPreferences"
                            @click="setRunDetailTab('events')">
                            {{ $t("Event List") }}
                        </button>
                    </div>

                    <button
                        v-if="timelineHasOlder()"
                        class="btn btn-outline-secondary btn-sm mr-2"
                        :disabled="loadingMoreHistory"
                        @click="loadOlderHistory">
                        {{ flow.engine_source === 'service' || flow.read_mode === 'bounded' ? $t('Load more') : $t('Load older') }}
                    </button>

                    <a v-if="historyExportEndpoint()"
                        class="btn btn-outline-secondary btn-sm mr-2"
                        :href="historyExportEndpoint()"
                        :aria-describedby="hasDetailValue(flow.details_pruned_at) ? 'wl-retention-notice' : null"
                        target="_blank"
                        rel="noopener">
                        {{ $t("Export all") }}
                    </a>

                    <a data-toggle="collapse" href="#collapseHistory" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                        {{ $t("Collapse") }}
                    </a>
                </div>
            </div>

            <div v-if="historyLoadError" class="alert alert-danger" role="alert">
                {{ historyLoadError }}
            </div>

            <div class="card-body collapse show" id="collapseHistory">
                <div class="alert alert-warning" v-if="pinnedTimelineItems().length">
                    <div class="font-weight-bold mb-2">{{ $t("Pinned Attention") }}</div>
                    <div
                        v-for="item in pinnedTimelineItems()"
                        :key="item.key"
                        class="small mb-1"
                    >
                        <span class="badge badge-warning mr-2">{{ item.kind }}</span>
                        <strong>{{ item.label }}</strong>
                        <span class="ml-1">{{ item.summary }}</span>
                    </div>
                </div>

                <div
                    v-if="runDetailTab() === 'timeline'"
                    class="timeline-events timeline-events-virtual"
                    :style="{ height: historyViewportHeight + 'px' }"
                    @scroll="onHistoryScroll"
                >
                    <div :style="virtualTimelineSpacerStyle('top')"></div>
                    <TimelineEventRenderer
                        v-for="event in virtualTimelineEvents()"
                        :key="event.id"
                        :event="event"
                        @drill-activity="navigateToActivity"
                        @drill-child="navigateToChild"
                    />
                    <div :style="virtualTimelineSpacerStyle('bottom')"></div>
                </div>
                <div v-else class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>{{ $t("Seq") }}</th>
                                <th>{{ $t("Type") }}</th>
                                <th>{{ $t("Summary") }}</th>
                                <th>{{ $t("Recorded") }}</th>
                                <th>{{ $t("Source") }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="event in timelineRows()" :key="event.id || event.sequence" tabindex="-1"
                                :id="'history-event-' + event.sequence"
                                :class="{ 'table-warning': focusedHistorySequence === event.sequence }">
                                <td>{{ event.sequence || '-' }}</td>
                                <td>{{ event.type || event.event_type || '-' }}</td>
                                <td>{{ event.summary || '-' }}</td>
                                <td>{{ historyEventTimestamp(event) }}</td>
                                <td>{{ historyEventSource(event) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && waitRows().length">
            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5>
                        {{ $t("Waits") }}
                        <span v-if="openWaitCount() > 1" class="small text-muted">({{ openWaitCount() }} {{ $t("open)") }}</span>
                    </h5>
                    <div class="small text-muted" v-if="hasDetailValue(flow.waits_projection_source)">
                        {{ projectionSourceLabel(flow.waits_projection_source) }}
                    </div>
                </div>

                <a data-toggle="collapse" href="#collapseWaits" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body collapse show" id="collapseWaits">
                <div class="small text-muted mb-2" v-if="flow.current_waits_truncated">
                    {{ $t("Showing up to") }} {{ flow.current_waits_limit }} {{ $t("current waits. Additional waits may exist.") }}
                </div>
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t("Wait") }}</th>
                            <th scope="col">{{ $t("Status") }}</th>
                            <th scope="col">{{ $t("Backing") }}</th>
                            <th scope="col">{{ $t("Opened At") }}</th>
                            <th scope="col">{{ $t("Resolved / Deadline") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="wait in waitRows()" :key="wait.id">
                            <td>
                                <div>
                                    {{ wait.current_summary && wait.current_summary.kind === 'activity_retry' ? wait.current_summary.reason : wait.summary }}
                                    <span v-if="isCurrentWait(wait)" class="badge badge-info ml-1">{{ $t("Current") }}</span>
                                </div>
                                <div class="small mt-1" v-if="wait.current_summary">
                                    <strong>{{ waitResumeStateLabel(wait.current_summary.state) }}</strong>
                                    <div v-if="wait.current_summary.next_scheduled_resume_at">
                                        {{ $t("Scheduled resume:") }} {{ timestamp(wait.current_summary.next_scheduled_resume_at) }}
                                    </div>
                                    <div v-if="wait.current_summary.deadline_at">
                                        {{ $t("Deadline:") }} {{ timestamp(wait.current_summary.deadline_at) }}
                                    </div>
                                    <div v-if="Number(wait.current_summary.attempt_number) > 0">
                                        {{ wait.current_summary.kind === 'activity_retry' ? $t('Next attempt') : $t('Attempt') }}
                                        {{ wait.current_summary.attempt_number }}
                                        <span v-if="Number(wait.current_summary.attempt_limit) > 0">{{ $t("of") }} {{ wait.current_summary.attempt_limit }}</span>
                                    </div>
                                    <div v-if="wait.current_summary.unavailable_reason" class="text-muted">
                                        {{ historyUnsupportedReasonLabel(wait.current_summary.unavailable_reason) }}
                                    </div>
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(wait.target_name) || hasDetailValue(wait.target_type)">
                                    {{ wait.kind }}
                                    <span v-if="hasDetailValue(wait.target_name)"> / {{ wait.target_name }}</span>
                                    <span v-else-if="hasDetailValue(wait.target_type)"> / {{ wait.target_type }}</span>
                                </div>
                                <div
                                    v-for="detail in childWaitIdentityRows(wait)"
                                    :key="wait.id + '-child-' + detail"
                                    class="small text-muted"
                                >
                                    {{ detail }}
                                </div>
                                <div class="small text-muted" v-if="resumeSourceSummary(wait.resume_source_kind, wait.resume_source_id)">
                                    {{ $t("resume /") }} {{ resumeSourceSummary(wait.resume_source_kind, wait.resume_source_id) }}
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(wait.sequence)">
                                    {{ $t("step") }} {{ wait.sequence }}
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(wait.condition_key)">
                                    {{ $t("condition key /") }} {{ wait.condition_key }}
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(wait.condition_definition_fingerprint)">
                                    {{ $t("predicate fingerprint /") }} {{ wait.condition_definition_fingerprint }}
                                </div>
                                <div class="small text-muted" v-if="parallelGroupLabel(wait)">
                                    {{ parallelGroupLabel(wait) }}
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(wait.history_authority)">
                                    {{ historyAuthorityLabel(wait.history_authority) }}
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(wait.history_unsupported_reason)">
                                    {{ historyUnsupportedReasonLabel(wait.history_unsupported_reason) }}
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(wait.update_id) || hasDetailValue(wait.signal_wait_id) || hasDetailValue(wait.condition_wait_id) || hasDetailValue(wait.command_sequence) || hasDetailValue(wait.timeout_seconds)">
                                    <span v-if="hasDetailValue(wait.update_id)">{{ $t("update /") }} {{ wait.update_id }}</span>
                                    <span v-if="hasDetailValue(wait.signal_wait_id)">{{ $t("signal wait /") }} {{ wait.signal_wait_id }}</span>
                                    <span v-if="hasDetailValue(wait.condition_wait_id)">
                                        <span v-if="hasDetailValue(wait.update_id) || hasDetailValue(wait.signal_wait_id)"> | </span>{{ $t("condition wait /") }} {{ wait.condition_wait_id }}
                                    </span>
                                    <span v-if="hasDetailValue(wait.command_sequence)">
                                        <span v-if="hasDetailValue(wait.update_id) || hasDetailValue(wait.signal_wait_id) || hasDetailValue(wait.condition_wait_id)"> | </span>{{ $t("command / #") }}{{ wait.command_sequence }}
                                    </span>
                                    <span v-if="hasDetailValue(wait.timeout_seconds)">
                                        <span v-if="hasDetailValue(wait.update_id) || hasDetailValue(wait.signal_wait_id) || hasDetailValue(wait.condition_wait_id) || hasDetailValue(wait.command_sequence)"> | </span>{{ $t("timeout /") }} {{ wait.timeout_seconds }}{{ $t("s") }}
                                    </span>
                                </div>
                            </td>
                            <td>
                                {{ stateLabel(wait.status) }}
                                <div class="small text-muted" v-if="hasDetailValue(wait.source_status)">
                                    {{ $t("source status /") }} {{ wait.source_status }}
                                </div>
                            </td>
                            <td>{{ waitBacking(wait) }}</td>
                            <td>{{ hasDetailValue(wait.opened_at) ? timestamp(wait.opened_at) : '-' }}</td>
                            <td>{{ waitCompletion(wait) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && taskRows().length">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5>{{ $t("Tasks") }}</h5>

                <a data-toggle="collapse" href="#collapseTasks" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body collapse show p-0" id="collapseTasks">
                <div class="detail-table-scroll">
                    <table class="table detail-table detail-tasks-table mb-0">
                        <thead>
                            <tr>
                                <th scope="col" class="task-col-type">{{ $t("Type") }}</th>
                                <th scope="col" class="task-col-status">{{ $t("Status") }}</th>
                                <th scope="col" class="task-col-transport">{{ $t("Transport") }}</th>
                                <th scope="col" class="task-col-target">{{ $t("Target") }}</th>
                                <th scope="col" class="task-col-queue">{{ $t("Queue") }}</th>
                                <th scope="col" class="task-col-compatibility">{{ $t("Compatibility") }}</th>
                                <th scope="col" class="task-col-summary">{{ $t("Summary") }}</th>
                                <th scope="col" class="task-col-availability">{{ $t("Ready / Leased") }}</th>
                                <th scope="col" class="task-col-attempts">{{ $t("Attempts") }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="task in taskRows()" :key="task.id">
                                <td class="task-col-type">
                                    <div class="detail-cell-main" :title="task.type">{{ task.type }}</div>
                                </td>
                                <td class="task-col-status">
                                    <span class="detail-nowrap" :title="task.status">{{ stateLabel(task.status) }}</span>
                                </td>
                                <td class="task-col-transport">
                                    <div class="detail-cell-main" :title="taskTransportState(task)">{{ taskTransportState(task) }}</div>
                                    <div class="small text-muted detail-nowrap" v-if="hasDetailValue(task.last_dispatch_attempt_at)">
                                        {{ timestamp(task.last_dispatch_attempt_at) }}
                                    </div>
                                    <div class="small text-muted detail-nowrap" v-if="hasDetailValue(task.last_claim_failed_at)">
                                        {{ $t("Claim failed") }} {{ timestamp(task.last_claim_failed_at) }}
                                    </div>
                                    <div class="small text-muted detail-nowrap" v-if="hasDetailValue(task.repair_available_at)">
                                        {{ $t("Repair after") }} {{ timestamp(task.repair_available_at) }}
                                    </div>
                                </td>
                                <td class="task-col-target">
                                    <div class="detail-cell-main" :title="taskTarget(task)">{{ taskTarget(task) }}</div>
                                    <div class="small text-muted detail-cell-muted" v-if="hasDetailValue(task.expected_task_id)" :title="task.expected_task_id">
                                        {{ $t("expected task /") }} {{ task.expected_task_id }}
                                    </div>
                                    <div
                                        v-for="detail in taskChildIdentityRows(task)"
                                        :key="task.id + '-child-' + detail"
                                        class="small text-muted detail-cell-muted"
                                        :title="detail"
                                    >
                                        {{ detail }}
                                    </div>
                                </td>
                                <td class="task-col-queue">
                                    <div class="detail-cell-main" :title="task.queue || '-'">{{ task.queue || '-' }}</div>
                                </td>
                                <td class="task-col-compatibility">
                                    <div class="detail-cell-main" :title="task.compatibility || '-'">{{ task.compatibility || '-' }}</div>
                                    <div class="small text-muted detail-cell-muted" v-if="hasDetailValue(task.compatibility_semantics && task.compatibility_semantics.operator_summary)" :title="task.compatibility_semantics.operator_summary">
                                        {{ task.compatibility_semantics.operator_summary }}
                                    </div>
                                    <div class="small text-muted detail-cell-muted" v-if="task.compatibility_supported === false && hasDetailValue(task.compatibility_reason)" :title="task.compatibility_reason">
                                        {{ $t("Claimable by this build:") }} {{ task.compatibility_reason }}
                                    </div>
                                    <div class="small text-muted detail-cell-muted" v-if="hasDetailValue(task.compatibility_supported_in_fleet)">
                                        {{ $t("Supported in active fleet:") }} {{ compatibilityFleetSummary(task.compatibility_supported_in_fleet) }}
                                    </div>
                                    <div class="small text-muted detail-cell-muted" v-if="task.compatibility_supported_in_fleet === false && hasDetailValue(task.compatibility_fleet_reason)" :title="task.compatibility_fleet_reason">
                                        {{ task.compatibility_fleet_reason }}
                                    </div>
                                </td>
                                <td class="task-col-summary">
                                    <div class="detail-cell-main" :title="task.summary">{{ task.summary }}</div>
                                    <div class="small text-muted detail-cell-muted" v-if="hasDetailValue(task.last_dispatch_error)" :title="task.last_dispatch_error">
                                        {{ task.last_dispatch_error }}
                                    </div>
                                    <div class="small text-muted detail-cell-muted" v-if="hasDetailValue(task.last_claim_error)" :title="task.last_claim_error">
                                        {{ task.last_claim_error }}
                                    </div>
                                    <div class="small text-muted detail-cell-muted" v-if="hasDetailValue(task.last_error)" :title="task.last_error">
                                        {{ task.last_error }}
                                    </div>
                                    <div class="small text-danger detail-cell-muted" v-if="task.replay_blocked === true">
                                        {{ $t("Replay blocked") }}<span v-if="hasDetailValue(task.replay_blocked_reason)"> / {{ task.replay_blocked_reason }}</span>
                                    </div>
                                    <div class="small text-muted detail-cell-muted" v-if="hasDetailValue(task.replay_blocked_expected_history_shape)" :title="task.replay_blocked_expected_history_shape">
                                        {{ $t("expected step /") }} {{ task.replay_blocked_expected_history_shape }}
                                    </div>
                                    <div class="small text-muted detail-cell-muted" v-if="replayBlockedRecordedEvents(task).length" :title="replayBlockedRecordedEvents(task).join(', ')">
                                        {{ $t("recorded events /") }} {{ replayBlockedRecordedEvents(task).join(', ') }}
                                    </div>
                                    <div class="small text-muted detail-cell-muted" v-if="hasDetailValue(task.replay_blocked_recorded_condition_definition_fingerprint)" :title="task.replay_blocked_recorded_condition_definition_fingerprint">
                                        {{ $t("recorded predicate /") }} {{ task.replay_blocked_recorded_condition_definition_fingerprint }}
                                    </div>
                                    <div class="small text-muted detail-cell-muted" v-if="hasDetailValue(task.replay_blocked_current_condition_definition_fingerprint)" :title="task.replay_blocked_current_condition_definition_fingerprint">
                                        {{ $t("current predicate /") }} {{ task.replay_blocked_current_condition_definition_fingerprint }}
                                    </div>
                                </td>
                                <td class="task-col-availability">
                                    <span class="detail-nowrap" :title="taskAvailability(task)">{{ taskAvailability(task) }}</span>
                                </td>
                                <td class="task-col-attempts">
                                    <span class="detail-nowrap">{{ task.attempt_count }}<span v-if="task.repair_count"> {{ $t("/ repair") }} {{ task.repair_count }}</span></span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div
            class="card mt-4 workflow-stream-section"
            id="workflowStreams"
            v-if="ready && flow.read_mode !== 'bounded' && workflowStreamsVisible()"
        >
            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5>{{ $t("Message & Workflow Streams") }}</h5>
                    <div class="small text-muted">
                        {{ $t("Embedded streams include workflow inbox/outbox messages; service streams are workflow output only.") }}
                    </div>
                </div>

                <button
                    type="button"
                    class="wl-flow-detail__section-toggle"
                    aria-controls="collapseWorkflowStreams"
                    :aria-expanded="workflowStreamsExpanded"
                    @click="toggleWorkflowStreams"
                >
                    {{ workflowStreamsExpanded ? $t('Collapse Workflow Streams') : $t('Expand Workflow Streams') }}
                </button>
            </div>

            <div
                class="card-body collapse p-0"
                :class="{ show: workflowStreamsExpanded }"
                id="collapseWorkflowStreams"
            >
                <div
                    class="alert workflow-stream-notice m-3"
                    :class="workflowStreamNoticeClass()"
                    role="status"
                    v-if="workflowStreamNotice()"
                >
                    {{ workflowStreamNotice() }}
                </div>

                <div class="table-responsive workflow-stream-desktop-table" v-if="workflowStreamRows().length">
                    <table class="table detail-workflow-streams-table mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ $t("Stream") }}</th>
                                <th scope="col">{{ $t("Mode") }}</th>
                                <th scope="col">{{ $t("Lifecycle") }}</th>
                                <th scope="col">{{ $t("Offsets") }}</th>
                                <th scope="col">{{ $t("Pending") }}</th>
                                <th scope="col">{{ $t("Direction") }}</th>
                                <th scope="col">{{ $t("Error") }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="stream in workflowStreamRows()" :key="workflowStreamKey(stream)">
                                <td>{{ stream.stream_name }}</td>
                                <td><span class="badge badge-secondary">{{ stream.mode }}</span></td>
                                <td>{{ stateLabel(stream.status) }}</td>
                                <td>
                                    {{ workflowStreamOffsets(stream) }}
                                    <div class="small text-muted">{{ stream.total_items }} {{ $t("retained items") }}</div>
                                    <div class="small text-muted" v-if="hasDetailValue(stream.run_cursor_offset)">
                                        {{ $t("run cursor /") }} {{ stream.run_cursor_offset }}
                                    </div>
                                    <div class="small text-muted">{{ $t("stream origin /") }} {{ stream.offset_origin }}</div>
                                </td>
                                <td>{{ stream.pending_items }}</td>
                                <td>
                                    {{ workflowStreamDirection(stream) }}
                                    <div class="small text-muted">{{ stream.delivery }}</div>
                                </td>
                                <td>
                                    <span :class="stream.error_reason ? 'text-danger' : 'text-muted'">
                                        {{ stream.error_reason || '-' }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="workflow-stream-mobile-list" v-if="workflowStreamRows().length">
                    <dl
                        class="workflow-stream-mobile-row"
                        v-for="stream in workflowStreamRows()"
                        :key="'mobile-' + workflowStreamKey(stream)"
                    >
                        <div>
                            <dt>{{ $t("Stream") }}</dt>
                            <dd>{{ stream.stream_name }}</dd>
                        </div>
                        <div>
                            <dt>{{ $t("Mode") }}</dt>
                            <dd><span class="badge badge-secondary">{{ stream.mode }}</span></dd>
                        </div>
                        <div>
                            <dt>{{ $t("Lifecycle") }}</dt>
                            <dd>{{ stateLabel(stream.status) }}</dd>
                        </div>
                        <div>
                            <dt>{{ $t("Offsets") }}</dt>
                            <dd>
                                <div>{{ workflowStreamOffsets(stream) }}</div>
                                <div class="small text-muted">{{ stream.total_items }} {{ $t("retained items") }}</div>
                                <div class="small text-muted" v-if="hasDetailValue(stream.run_cursor_offset)">
                                    {{ $t("run cursor /") }} {{ stream.run_cursor_offset }}
                                </div>
                                <div class="small text-muted">{{ $t("stream origin /") }} {{ stream.offset_origin }}</div>
                            </dd>
                        </div>
                        <div>
                            <dt>{{ $t("Pending") }}</dt>
                            <dd>{{ stream.pending_items }}</dd>
                        </div>
                        <div>
                            <dt>{{ $t("Direction") }}</dt>
                            <dd>
                                <div>{{ workflowStreamDirection(stream) }}</div>
                                <div class="small text-muted">{{ stream.delivery }}</div>
                            </dd>
                        </div>
                        <div>
                            <dt>{{ $t("Error") }}</dt>
                            <dd :class="stream.error_reason ? 'text-danger' : 'text-muted'">
                                {{ stream.error_reason || '-' }}
                            </dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && linkedIntakeRows().length">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5>{{ $t("Linked Intakes") }}</h5>

                <a data-toggle="collapse" href="#collapseLinkedIntakes" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body collapse show" id="collapseLinkedIntakes">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t("Mode") }}</th>
                            <th scope="col">{{ $t("Group") }}</th>
                            <th scope="col">{{ $t("Start") }}</th>
                            <th scope="col">{{ $t("Primary") }}</th>
                            <th scope="col">{{ $t("Commands") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="intake in linkedIntakeRows()" :key="intake.group_id">
                            <td>
                                <div>{{ linkedIntakeModeLabel(intake) }}</div>
                                <div v-if="intake.complete === false" class="small text-muted">
                                    {{ $t("Incomplete") }}
                                </div>
                            </td>
                            <td>
                                <div>{{ intake.group_id }}</div>
                                <div v-if="hasDetailValue(intake.source)" class="small text-muted">
                                    {{ intake.source }}
                                </div>
                                <div v-if="intake.missing_expected_command_types && intake.missing_expected_command_types.length" class="small text-muted">
                                    {{ $t("missing /") }} {{ intake.missing_expected_command_types.join(', ') }}
                                </div>
                            </td>
                            <td>
                                <div v-if="hasDetailValue(intake.start_outcome) || hasDetailValue(intake.start_command_status)">
                                    {{ intake.start_outcome || '-' }}
                                    <span v-if="hasDetailValue(intake.start_command_status)"> / {{ intake.start_command_status }}</span>
                                </div>
                                <div v-if="hasDetailValue(intake.start_command_id)" class="small text-muted">
                                    {{ intake.start_command_id }}
                                    <span v-if="hasDetailValue(intake.start_command_sequence)"> / #{{ intake.start_command_sequence }}</span>
                                </div>
                                <div v-else>-</div>
                            </td>
                            <td>
                                <div v-if="hasDetailValue(intake.primary_command_type)">
                                    {{ intake.primary_command_type }}
                                    <span v-if="hasDetailValue(intake.primary_outcome)"> / {{ intake.primary_outcome }}</span>
                                    <span v-if="hasDetailValue(intake.primary_command_status)"> / {{ intake.primary_command_status }}</span>
                                </div>
                                <div v-if="hasDetailValue(intake.primary_command_id)" class="small text-muted">
                                    {{ intake.primary_command_id }}
                                    <span v-if="hasDetailValue(intake.primary_command_sequence)"> / #{{ intake.primary_command_sequence }}</span>
                                </div>
                                <div v-else>-</div>
                            </td>
                            <td>
                                <div v-for="command in linkedIntakeCommandRows(intake)" :key="command.id">
                                    {{ linkedIntakeCommandLabel(command) }}
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && flow.commands && flow.commands.length">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5>{{ $t("Commands") }}</h5>

                <a data-toggle="collapse" href="#collapseCommands" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body collapse show" id="collapseCommands">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t("Seq") }}</th>
                            <th scope="col">{{ $t("Type") }}</th>
                            <th scope="col">{{ $t("Target") }}</th>
                            <th scope="col">{{ $t("Outcome") }}</th>
                            <th scope="col">{{ $t("Status") }}</th>
                            <th scope="col">{{ $t("Source") }}</th>
                            <th scope="col">{{ $t("Payload") }}</th>
                            <th scope="col">{{ $t("Result") }}</th>
                            <th scope="col">{{ $t("Accepted At") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="command in flow.commands" :key="command.id">
                            <td>{{ hasDetailValue(command.sequence) ? '#' + command.sequence : '-' }}</td>
                            <td>{{ command.type }}</td>
                            <td>
                                <div>{{ command.target_name || command.target_scope }}</div>
                                <small v-if="commandTargetDetail(command)" class="text-muted">
                                    {{ commandTargetDetail(command) }}
                                </small>
                                <div v-if="hasDetailValue(command.current_task_id)" class="small text-muted">
                                    {{ $t("current task /") }} {{ command.current_task_id }}<span v-if="hasDetailValue(command.current_task_status)"> ({{ command.current_task_status }})</span>
                                </div>
                                <div v-if="historicalTaskIds(command).length" class="small text-muted">
                                    {{ $t("tasks /") }} {{ historicalTaskIds(command).join(', ') }}
                                </div>
                                <div v-if="command.task_missing === true && !hasDetailValue(command.current_task_id)" class="small text-muted">
                                    {{ $t("transport /") }} {{ command.task_transport_state || 'missing' }}
                                </div>
                            </td>
                            <td>{{ command.outcome || '-' }}</td>
                            <td>{{ stateLabel(command.status) }}</td>
                            <td>
                                <div>{{ commandSource(command) }}</div>
                                <small v-if="commandPrincipalDetail(command)" class="text-muted d-block">
                                    {{ commandPrincipalDetail(command) }}
                                </small>
                                <small v-if="command.status === 'rejected' && hasDetailValue(command.rejection_reason)" class="text-muted d-block">
                                    {{ command.rejection_reason }}
                                </small>
                                <small v-if="commandSourceDetail(command)" class="text-muted">
                                    {{ commandSourceDetail(command) }}
                                </small>
                                <small
                                    v-for="(message, index) in commandValidationMessages(command)"
                                    :key="command.id + '-validation-' + index"
                                    class="text-muted d-block"
                                >
                                    {{ message }}
                                </small>
                            </td>
                            <td>
                                <button
                                    v-if="command.payload_available"
                                    :title="$t('View Payload')"
                                    class="btn btn-outline-primary ml-auto"
                                    @click="showResult(command.payload, 'Command Payload')"
                                >{{ $t("View") }}</button>
                                <span v-else>-</span>
                            </td>
                            <td>
                                <button
                                    v-if="command.result_available"
                                    :title="$t('View Result')"
                                    class="btn btn-outline-primary ml-auto"
                                    @click="showResult(command.result, 'Command Result')"
                                >{{ $t("View") }}</button>
                                <span v-else>-</span>
                            </td>
                            <td>{{ timestamp(command.accepted_at || command.rejected_at || command.applied_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && signalRows().length">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5>{{ $t("Signals") }}</h5>

                <a data-toggle="collapse" href="#collapseSignals" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body collapse show" id="collapseSignals">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t("Signal") }}</th>
                            <th scope="col">{{ $t("Status") }}</th>
                            <th scope="col">{{ $t("Target") }}</th>
                            <th scope="col">{{ $t("Arguments") }}</th>
                            <th scope="col">{{ $t("Received") }}</th>
                            <th scope="col">{{ $t("Closed") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="signal in signalRows()" :key="signal.id || signal.command_id">
                            <td>
                                <div>{{ signal.name || '-' }}</div>
                                <div v-if="hasDetailValue(signal.id)" class="small text-muted">
                                    {{ $t("signal /") }} {{ signal.id }}
                                </div>
                                <div v-if="hasDetailValue(signal.signal_wait_id)" class="small text-muted">
                                    {{ $t("wait /") }} {{ signal.signal_wait_id }}
                                </div>
                                <div v-if="hasDetailValue(signal.command_id)" class="small text-muted">
                                    {{ $t("command /") }} {{ signal.command_id }}
                                </div>
                                <div v-if="hasDetailValue(signal.command_sequence)" class="small text-muted">
                                    {{ $t("command seq / #") }}{{ signal.command_sequence }}
                                </div>
                                <div v-if="hasDetailValue(signal.workflow_sequence)" class="small text-muted">
                                    {{ $t("step /") }} {{ signal.workflow_sequence }}
                                </div>
                                <div v-if="hasDetailValue(signal.current_task_id)" class="small text-muted">
                                    {{ $t("current task /") }} {{ signal.current_task_id }}<span v-if="hasDetailValue(signal.current_task_status)"> ({{ signal.current_task_status }})</span>
                                </div>
                                <div v-if="historicalTaskIds(signal).length" class="small text-muted">
                                    {{ $t("tasks /") }} {{ historicalTaskIds(signal).join(', ') }}
                                </div>
                                <div v-if="signal.task_missing === true && !hasDetailValue(signal.current_task_id)" class="small text-muted">
                                    {{ $t("transport /") }} {{ signal.task_transport_state || 'missing' }}
                                </div>
                            </td>
                            <td>
                                <div>{{ stateLabel(signal.status || '-') }}</div>
                                <div v-if="hasDetailValue(signal.outcome)" class="small text-muted">
                                    {{ signal.outcome }}
                                </div>
                                <div v-if="hasDetailValue(signal.rejection_reason)" class="small text-muted">
                                    {{ signal.rejection_reason }}
                                </div>
                                <small
                                    v-for="(message, index) in commandValidationMessages(signal)"
                                    :key="(signal.id || signal.command_id || 'signal') + '-validation-' + index"
                                    class="text-muted d-block"
                                >
                                    {{ message }}
                                </small>
                            </td>
                            <td>
                                <div>{{ signal.target_scope || '-' }}</div>
                                <small v-if="commandTargetDetail(signal)" class="text-muted">
                                    {{ commandTargetDetail(signal) }}
                                </small>
                            </td>
                            <td>
                                <button
                                    v-if="signal.arguments_available"
                                    :title="$t('View Arguments')"
                                    class="btn btn-outline-primary ml-auto"
                                    @click="showResult(signal.arguments, 'Signal Arguments')"
                                >{{ $t("View") }}</button>
                                <span v-else>-</span>
                            </td>
                            <td>{{ timestamp(signal.received_at || signal.rejected_at) }}</td>
                            <td>{{ timestamp(signal.closed_at || signal.applied_at || signal.rejected_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && updateRows().length">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5>{{ $t("Updates") }}</h5>

                <a data-toggle="collapse" href="#collapseUpdates" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body collapse show" id="collapseUpdates">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t("Update") }}</th>
                            <th scope="col">{{ $t("Status") }}</th>
                            <th scope="col">{{ $t("Target") }}</th>
                            <th scope="col">{{ $t("Payload") }}</th>
                            <th scope="col">{{ $t("Result") }}</th>
                            <th scope="col">{{ $t("Accepted") }}</th>
                            <th scope="col">{{ $t("Closed") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="update in updateRows()" :key="update.id || update.command_id">
                            <td>
                                <div>{{ update.name || '-' }}</div>
                                <div v-if="hasDetailValue(update.id)" class="small text-muted">
                                    {{ $t("update /") }} {{ update.id }}
                                </div>
                                <div v-if="hasDetailValue(update.command_id)" class="small text-muted">
                                    {{ $t("command /") }} {{ update.command_id }}
                                </div>
                                <div v-if="hasDetailValue(update.command_sequence)" class="small text-muted">
                                    {{ $t("command seq / #") }}{{ update.command_sequence }}
                                </div>
                                <div v-if="hasDetailValue(update.request_id)" class="small text-muted">
                                    {{ $t("request /") }} {{ update.request_id }}
                                </div>
                                <div v-if="hasDetailValue(update.correlation_id)" class="small text-muted">
                                    {{ $t("correlation /") }} {{ update.correlation_id }}
                                </div>
                                <div v-if="hasDetailValue(update.request_fingerprint)" class="small text-muted">
                                    {{ $t("fingerprint /") }} {{ update.request_fingerprint }}
                                </div>
                                <div v-if="hasDetailValue(update.workflow_sequence)" class="small text-muted">
                                    {{ $t("step /") }} {{ update.workflow_sequence }}
                                </div>
                                <div v-if="historyReferenceLabel(update)" class="small text-muted">
                                    {{ $t("history /") }} {{ historyReferenceLabel(update) }}
                                </div>
                                <div v-if="hasDetailValue(update.current_task_id)" class="small text-muted">
                                    {{ $t("current task /") }} {{ update.current_task_id }}<span v-if="hasDetailValue(update.current_task_status)"> ({{ stateLabel(update.current_task_status) }})</span>
                                </div>
                                <div v-if="historicalTaskIds(update).length" class="small text-muted">
                                    {{ $t("tasks /") }} {{ historicalTaskIds(update).join(', ') }}
                                </div>
                                <div v-if="update.task_missing === true && !hasDetailValue(update.current_task_id)" class="small text-muted">
                                    {{ $t("transport /") }} {{ stateLabel(update.task_transport_state || 'missing') }}
                                </div>
                            </td>
                            <td>
                                <div>{{ update.state_label ? uiText(update.state_label) : stateLabel(update.status || '-') }}</div>
                                <div v-if="hasDetailValue(update.outcome)" class="small text-muted">
                                    {{ stateLabel(update.outcome) }}
                                </div>
                                <div v-if="hasDetailValue(update.reason)" class="small text-muted">
                                    {{ $t("reason /") }} {{ update.reason }}
                                </div>
                                <div v-if="hasDetailValue(update.rejection_reason)" class="small text-muted">
                                    {{ update.rejection_reason }}
                                </div>
                                <small
                                    v-for="(message, index) in commandValidationMessages(update)"
                                    :key="(update.id || update.command_id || 'update') + '-validation-' + index"
                                    class="text-muted d-block"
                                >
                                    {{ message }}
                                </small>
                            </td>
                            <td>
                                <div>{{ update.target_scope || '-' }}</div>
                                <small v-if="commandTargetDetail(update)" class="text-muted">
                                    {{ commandTargetDetail(update) }}
                                </small>
                            </td>
                            <td>
                                <button
                                    v-if="update.payload_available"
                                    :title="$t('View Payload')"
                                    class="btn btn-outline-primary ml-auto"
                                    @click="showResult(update.payload, 'Update Payload')"
                                >{{ $t("View") }}</button>
                                <span v-else>-</span>
                            </td>
                            <td>
                                <button
                                    v-if="update.result_available"
                                    :title="$t('View Result')"
                                    class="btn btn-outline-primary ml-auto"
                                    @click="showResult(update.result, 'Update Result')"
                                >{{ $t("View") }}</button>
                                <div
                                    v-else-if="update.error_available || hasDetailValue(update.failure_message) || update.exception_replay_blocked === true || hasDetailValue(update.exception_resolution_source)"
                                    class="small text-muted"
                                >
                                    <div v-if="hasDetailValue(update.failure_message)">
                                        {{ update.failure_message }}
                                    </div>
                                    <div v-if="update.exception_replay_blocked === true" class="text-danger">
                                        {{ $t("Exception mapping unresolved.") }}
                                    </div>
                                    <div v-else-if="hasDetailValue(update.exception_resolution_source)">
                                        {{ $t("exception /") }} {{ update.exception_resolution_source }}
                                    </div>
                                    <button
                                        v-if="update.error_available"
                                        :title="$t('View Error')"
                                        class="btn btn-outline-danger btn-sm mt-2"
                                        @click="showResult(update.error, 'Update Error')"
                                    >{{ $t("Error") }}</button>
                                </div>
                                <span v-else>-</span>
                            </td>
                            <td>{{ timestamp(update.accepted_at || update.rejected_at || update.closed_at) }}</td>
                            <td>{{ timestamp(update.closed_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && (flow.activities_truncated || activityRows().length)">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5>{{ $t("Activities") }}</h5>

                <a data-toggle="collapse" href="#collapseActivities" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body code-bg text-white collapse show" id="collapseActivities">
                <p v-if="flow.activities_truncated" role="status">{{ $t("The runtime limited this activity list.") }}</p>
                <table v-if="activityRows().length" class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t("Activity") }}</th>
                            <th scope="col">{{ $t("Status") }}</th>
                            <th scope="col">{{ $t("Attempts") }}</th>
                            <th scope="col">{{ $t("Retry Policy") }}</th>
                            <th scope="col">{{ $t("Queue") }}</th>
                            <th scope="col">{{ $t("Started") }}</th>
                            <th scope="col">{{ $t("Heartbeat") }}</th>
                            <th scope="col">{{ $t("Closed") }}</th>
                            <th scope="col">{{ $t("Result") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="activity in activityRows()" :key="activity.id">
                            <td>
                                {{ activity.type || activity.class }}
                                <div v-if="activity.idempotency_key" class="small text-muted">
                                    {{ $t("idempotency /") }} {{ activity.idempotency_key }}
                                </div>
                                <div v-if="activity.history_authority" class="small text-muted">
                                    {{ historyAuthorityLabel(activity.history_authority) }}
                                </div>
                                <div v-if="activity.reused_from_run_id" class="small text-muted text-break">
                                    {{ $t("Reused from run") }} {{ activity.reused_from_run_id }}
                                </div>
                                <div v-else-if="hasReusedActivities()" class="small text-muted">
                                    {{ $t("Executed in this run") }}
                                </div>
                                <div v-if="activity.diagnostic_only === true" class="small text-muted">
                                    {{ $t("diagnostic only") }}
                                </div>
                                <div v-if="activity.history_unsupported_reason" class="small text-muted">
                                    {{ historyUnsupportedReasonLabel(activity.history_unsupported_reason) }}
                                </div>
                                <div v-if="activity.row_status" class="small text-muted">
                                    {{ $t("row status /") }} {{ activity.row_status }}
                                </div>
                            </td>
                            <td>{{ stateLabel(activity.status || '-') }}</td>
                            <td>
                                {{ activity.attempt_count || 0 }}
                                <div v-if="activity.attempt_id" class="small text-muted">{{ activity.attempt_id }}</div>
                                <div v-if="activity.attempts && activity.attempts.length" class="small text-muted mt-2">
                                    <div v-for="attempt in activity.attempts" :key="attempt.id">
                                        #{{ attempt.attempt_number }} / {{ stateLabel(attempt.status || '-') }}
                                        <div v-if="attempt.task_id">{{ $t("task /") }} {{ attempt.task_id }}</div>
                                        <div v-if="attempt.lease_owner">{{ $t("worker /") }} {{ attempt.lease_owner }}</div>
                                        <div v-if="attempt.lease_expires_at">{{ $t("lease /") }} {{ timestamp(attempt.lease_expires_at) }}</div>
                                        <div v-if="attempt.last_heartbeat_progress">{{ heartbeatProgressLabel(attempt.last_heartbeat_progress) }}</div>
                                        <div
                                            v-for="detail in heartbeatProgressDetails(attempt.last_heartbeat_progress)"
                                            :key="`${attempt.id}-progress-${detail}`"
                                        >
                                            {{ detail }}
                                        </div>
                                        <div v-if="attempt.cancel_requested">{{ $t("cancel requested") }}</div>
                                        <div v-if="attempt.stop_reason">{{ $t("stop /") }} {{ attempt.stop_reason }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>{{ activityRetryPolicy(activity) }}</td>
                            <td>{{ activity.queue || '-' }}</td>
                            <td>{{ timestamp(activity.started_at) }}</td>
                            <td>
                                {{ timestamp(activity.last_heartbeat_at) }}
                                <div v-if="activity.last_heartbeat_progress" class="small text-muted">
                                    {{ heartbeatProgressLabel(activity.last_heartbeat_progress) }}
                                </div>
                                <div
                                    v-for="detail in heartbeatProgressDetails(activity.last_heartbeat_progress)"
                                    :key="`${activity.id}-progress-${detail}`"
                                    class="small text-muted"
                                >
                                    {{ detail }}
                                </div>
                            </td>
                            <td>{{ timestamp(activity.closed_at) }}</td>
                            <td>
                                <button v-if="canInspectActivityResult(activity)" :title="$t('View Result')" class="btn btn-outline-primary ml-auto"
                                    :disabled="activityResultLoadingId !== null" @click="inspectActivityResult(activity, $event)">
                                    {{ $t(activityResultLoadingId === activity.id ? 'Loading' : 'View') }}
                                </button>
                                <button v-else-if="canViewActivityResult(activity)" :title="$t('View Result')" class="btn btn-outline-primary ml-auto"
                                    @click="showResult(activity.result)">{{ $t("View") }}</button>
                                <span v-else class="text-muted">{{ activityResultUnavailableLabel(activity) }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && timerRows().length">
            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5>{{ $t("Timers") }}</h5>
                    <div class="small text-muted" v-if="hasDetailValue(flow.timers_projection_source)">
                        {{ projectionSourceLabel(flow.timers_projection_source, flow.timers_projection_rebuild_reasons) }}
                    </div>
                </div>

                <a data-toggle="collapse" href="#collapseTimers" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body code-bg text-white collapse show" id="collapseTimers">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t("Timer") }}</th>
                            <th scope="col">{{ $t("Status") }}</th>
                            <th scope="col">{{ $t("Delay") }}</th>
                            <th scope="col">{{ $t("Fire At") }}</th>
                            <th scope="col">{{ $t("Closed") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="timer in timerRows()" :key="timer.id">
                            <td>
                                {{ timer.timer_kind || 'timer' }}
                                <div class="small text-muted">{{ timer.id }}</div>
                                <div class="small text-muted" v-if="hasDetailValue(timer.condition_wait_id)">
                                    {{ $t("condition wait /") }} {{ timer.condition_wait_id }}
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(timer.condition_key)">
                                    {{ $t("condition key /") }} {{ timer.condition_key }}
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(timer.condition_definition_fingerprint)">
                                    {{ $t("predicate fingerprint /") }} {{ timer.condition_definition_fingerprint }}
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(timer.history_authority)">
                                    {{ historyAuthorityLabel(timer.history_authority) }}
                                </div>
                                <div class="small text-muted" v-if="timer.diagnostic_only === true">
                                    {{ $t("Diagnostic only") }}
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(timer.history_unsupported_reason)">
                                    {{ historyUnsupportedReasonLabel(timer.history_unsupported_reason) }}
                                </div>
                                <div class="small text-muted" v-if="hasDetailValue(timer.row_status)">
                                    {{ $t("row status /") }} {{ timer.row_status }}
                                </div>
                            </td>
                            <td>
                                {{ stateLabel(timer.status || '-') }}
                                <div
                                    class="small text-muted"
                                    v-if="hasDetailValue(timer.source_status) && timer.source_status !== timer.status"
                                >
                                    {{ $t("source status /") }} {{ timer.source_status }}
                                </div>
                            </td>
                            <td>{{ hasDetailValue(timer.delay_seconds) ? timer.delay_seconds + 's' : '-' }}</td>
                            <td>{{ timestamp(timer.fire_at) }}</td>
                            <td>{{ timestamp(timer.fired_at || timer.cancelled_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-4" v-if="ready && flow.exceptions && flow.exceptions.length">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5>{{ $t("Exceptions") }}</h5>

                <a data-toggle="collapse" href="#collapseExceptions" role="button" @keydown.space.prevent="$event.currentTarget.click()">
                    {{ $t("Collapse") }}
                </a>
            </div>

            <div class="card-body code-bg text-white table-responsive collapse show" id="collapseExceptions">
                <table class="table" id="accordion">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t("Activity") }}</th>
                            <th scope="col">{{ $t("Type") }}</th>
                            <th scope="col">{{ $t("Category") }}</th>
                            <th scope="col">{{ $t("Trace") }}</th>
                            <th scope="col">{{ $t("Logged At") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="exception in flow.exceptions" :key="exception.id">
                            <tr>
                                <td>
                                    {{ exception.class }}
                                    <div v-if="hasDetailValue(exception.history_authority)" class="small text-muted">
                                        {{ historyAuthorityLabel(exception.history_authority) }}
                                    </div>
                                    <div v-if="exception.diagnostic_only === true" class="small text-muted">
                                        {{ $t("diagnostic only") }}
                                    </div>
                                </td>
                                <td>{{ exception.exception_type || '-' }}</td>
                                <td>{{ exception.failure_category || '-' }}<span v-if="exception.non_retryable" class="badge badge-warning ml-1">{{ $t("non-retryable") }}</span></td>
                                <td><button :title="$t('View Exception')" class="btn btn-outline-primary ml-auto"
                                        data-toggle="collapse" :href="'#collapse' + exception.id" aria-expanded="false"
                                        :aria-controls="'collapse' + exception.id">{{ $t("View") }}</button></td>
                                <td>{{ timestamp(exception.created_at) }}</td>
                            </tr>
                            <tr :id="'collapse' + exception.id" class="collapse">
                                <td colspan="5">
                                    <div class="code-bg text-white">
                                        <div v-for="(decodedException, decodedIndex) in [unserialize(exception.exception)]" :key="decodedIndex">
                                            <b>{{ decodedException.__constructor }}("{{ decodedException.message }}")</b>
                                            <span v-if="decodedException.type">
                                                {{ $t("[type") }} {{ decodedException.type }}]
                                            </span>
                                            <span v-if="decodedException.code !== undefined && decodedException.code !== null">
                                                {{ $t("[code") }} {{ decodedException.code }}]
                                            </span>
                                            <span v-if="hasDetailValue(exception.exception_resolved_class)">
                                                {{ $t("[resolved") }} {{ exception.exception_resolved_class }} {{ $t("via") }} {{ exception.exception_resolution_source || 'unknown' }}]
                                            </span>
                                            <span v-if="hasDetailValue(exception.exception_resolution_error)">
                                                {{ $t("[resolution error") }} {{ exception.exception_resolution_error }}]
                                            </span>
                                            <span v-if="exception.exception_replay_blocked === true">
                                                {{ $t("[replay blocked until this exception mapping is fixed]") }}
                                            </span><br />
                                            <span class="wl-exception-location">{{ $t("in") }} {{ decodedException.file }} {{ $t("(line") }} {{ decodedException.line
                                            }})</span><br /><br />
                                            <div v-if="decodedException.properties && decodedException.properties.length">
                                                <b>{{ $t("Custom Properties") }}</b><br /><br />
                                                <div v-for="property in decodedException.properties"
                                                    :key="property.declaring_class + ':' + property.name">
                                                    <b>{{ property.declaring_class }}::{{ property.name }}</b>
                                                    <pre class="mb-3">{{ prettyJson(property.value) }}</pre>
                                                </div>
                                            </div>
                                        </div>
                                        <ExceptionSourceContext
                                            v-if="flow.engine_source === 'v2' || flow.engine_source === 'service' || exception.source_context"
                                            :context="exception.source_context"
                                            :trace-preview="exception.trace_preview || exception.code || ''"
                                        />
                                        <prism-editor v-else :id="'prism' + exception.id" class="wl-exception-editor" v-model="exception.code"
                                            :highlight="highlighter" line-numbers readonly></prism-editor>
                                        <br />
                                        <div v-for="(trace, traceIndex) in unserialize(exception.exception).trace" :key="traceIndex">
                                            <b>{{ trace.class }}{{ trace.type }}{{ trace.function }}()</b> <br />
                                            <span class="wl-exception-location">{{ $t("in") }} {{ trace.file }} {{ $t("(line") }} {{ trace.line
                                            }})</span><br /><br />
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

<script type="text/ecmascript-6">
import phpunserialize from 'phpunserialize'
import moment from 'moment-timezone'
import Swal from 'sweetalert2'
import { highlight, languages } from 'prismjs/components/prism-core'
import 'prismjs/components/prism-markup-templating'
import 'prismjs/components/prism-php'
import 'prismjs/themes/prism-tomorrow.css'
import TimelineEventRenderer from '../../components/TimelineEventRenderer.vue'
import SearchAttributeRenderer from '../../components/SearchAttributeRenderer.vue'
import CancellationCascadeView from '../../components/CancellationCascadeView.vue'
import ExceptionSourceContext from '../../components/ExceptionSourceContext.vue'
import { workflowTaskAttention } from '../../task-attention.mjs'
import { presentWorkflowStreams } from '../../workflow-streams.mjs'
import { appendRunHistoryPage } from '../../run-history.mjs'
import { attachContinuationLineage } from '../../continuation-lineage.mjs'
import { activityResultSelection, activityResultPath, activityResultMatches, activityResultAvailable, activityResultMessage } from '../../activity-result.mjs'
import { formatPayloadForDisplay, isProtectedPayload } from '../../protected-payload.mjs'
import { failureSummary, failureEventIndex } from '../../failure-summary.mjs'
import { operatorPermission } from '../../operator-permissions.mjs'
import { ambiguousCommandError, browserTimeoutMilliseconds, commandRequestOptions } from '../../request-budget.mjs'
import { showDialogValidationText } from '../../dialogs.mjs'

export default {
    components: {
        TimelineEventRenderer,
        SearchAttributeRenderer,
        CancellationCascadeView,
        ExceptionSourceContext,
    },
    /**
     * The component's data.
     */
    data() {
        return {
            ready: false,
            loadingError: null,
            lastFlowPath: null,
            flow: {},
            exception: null,
            historyPageSize: 200,
            historyLimit: 200,
            loadingMoreHistory: false,
            historyLoadError: null,
            historyPageRequest: 0,
            activityResultLoadingId: null,
            historyVirtualStart: 0,
            historyRowHeight: 92,
            historyViewportHeight: 620,
            historyVirtualWindowSize: 80,
            runDetailPreferences: {},
            effectiveRunDetailPreferences: {
                tab: 'timeline',
            },
            savingRunDetailPreferences: false,
            workflowStreamsExpanded: true,
            routeHashScrollRequest: 0,
            focusedHistorySequence: null,
            code: 'console.log("Hello World")',
            series: [
                {
                    data: [
                    ]
                },
                {
                    data: [
                    ]
                }
            ],
            chartOptions: {
                chart: {
                    height: 350,
                    type: 'rangeBar'
                },
                theme: {
                    mode: 'dark'
                },
                plotOptions: {
                    bar: {
                        horizontal: true,
                        distributed: true,
                        rangeBarGroupRows: true,
                        dataLabels: {
                            formatter: function (value, timestamp) {
                                return new Date(timestamp)
                            },
                        }
                    }
                },
                tooltip: {
                    custom: ({ series, seriesIndex, dataPointIndex, w }) => {
                        if (seriesIndex === 0) {
                            let data = w.globals.initialSeries[seriesIndex].data[dataPointIndex]
                            let details = [
                                '<b>' + this.escapeHtml(data.type) + '</b>: ' + this.escapeHtml(data.x.split('_')[0]),
                                '<b>' + this.escapeHtml(this.$t('Time')) + '</b>: ' + (data.y[1] - data.y[0]) + 'ms',
                            ]

                            if (data.diagnostic_only === true) {
                                details.push('<b>' + this.escapeHtml(this.$t('Detail')) + '</b>: ' + this.escapeHtml(this.$t('diagnostic only')))
                            }

                            if (this.hasDetailValue(data.history_authority)) {
                                details.push('<b>' + this.escapeHtml(this.$t('History')) + '</b>: ' + this.escapeHtml(this.historyAuthorityLabel(data.history_authority)))
                            }

                            if (this.hasDetailValue(data.history_unsupported_reason)) {
                                details.push('<b>' + this.escapeHtml(this.$t('Reason')) + '</b>: ' + this.escapeHtml(this.historyUnsupportedReasonLabel(data.history_unsupported_reason)))
                            }

                            return '<div class="wl-chart-tooltip">' + details.join('<br />') + '</div>'
                        }
                        if (seriesIndex === 1) {
                            let exception = this.unserialize(this.flow.exceptions[dataPointIndex].exception)
                            if (typeof exception !== 'object') return '';

                            return '<div class="wl-chart-tooltip">' +
                                '<b>' + this.escapeHtml(this.$t('Class')) + '</b>: ' + this.escapeHtml(exception.__constructor) + '<br />' +
                                '<b>' + this.escapeHtml(this.$t('Message')) + '</b>: ' + this.escapeHtml(exception.message) + '<br />' +
                                ((exception.code !== undefined && exception.code !== null)
                                    ? '<b>' + this.escapeHtml(this.$t('Code')) + '</b>: ' + this.escapeHtml(exception.code) + '<br />'
                                    : '') +
                                '<b>' + this.escapeHtml(this.$t('File')) + '</b>: ' + this.escapeHtml(exception.file) + '<br />' +
                                '<b>' + this.escapeHtml(this.$t('Line')) + '</b>: ' + this.escapeHtml(exception.line) + '<br />' +
                                '</div>'
                        }
                    }
                },
                dataLabels: {
                    enabled: false,
                },
                xaxis: {
                    type: 'datetime',
                },
                yaxis: {
                    show: false
                },
                grid: {
                    row: {
                        colors: ['#161b22', '#0d1117'],
                        opacity: 1
                    }
                },
                legend: {
                    show: false
                }
            },

        };
    },

    /**
     * Prepare the component.
     */
    mounted() {
        moment.relativeTimeThreshold('ss', 1);

        this.handleRouteChange();

        document.title = this.$t("Waterline - Flow Detail");
    },

    watch: {
        '$route.fullPath'() {
            this.handleRouteChange()
        }
    },

    methods: {
        workflowTaskAttention,

        handleRouteChange() {
            this.routeHashScrollRequest += 1

            const preferences = this.loadRunDetailPreferences()
            const flow = this.loadRouteFlow()

            return Promise.all([preferences, flow])
        },

        loadRouteFlow() {
            this.historyLimit = this.historyPageSize
            this.focusedHistorySequence = null

            if (this.isCanonicalRoute()) {
                return this.loadCanonicalFlow(this.$route.params.instanceId, this.$route.params.runId || null)
            }

            return this.loadLegacyFlow(this.$route.params.flowId)
        },

        isCanonicalRoute() {
            return ['flow-detail', 'flow-detail-run'].includes(this.$route.name)
        },

        loadCanonicalFlow(instanceId, runId = null) {
            const path = runId
                ? '/api/instances/' + instanceId + '/runs/' + runId
                : '/api/instances/' + instanceId

            const token = this.$route.query.history_page_token
            const parameters = []
            if (typeof token === 'string' && token) {
                parameters.push('history_page_token=' + encodeURIComponent(token))
            }
            if (this.routeRequestsCompleteDetails()) {
                parameters.push('observation=complete')
            }
            const query = parameters.length ? '?' + parameters.join('&') : ''

            return this.fetchFlow(Waterline.basePath + path + query)
        },

        routeRequestsCompleteDetails() {
            return /^#(workflowStreams|cancellationCascadeTitle|collapse(?:Arguments|Output|RunDiagnostics|Timeline|Tasks|WorkflowStreams|LinkedIntakes|Commands|Signals|Updates|Activities|Timers|Exceptions))$/.test(this.$route.hash || '')
        },

        loadLegacyFlow(id) {
            return this.fetchFlow(Waterline.basePath + '/api/flows/' + id)
                .then((loaded) => {
                    if (loaded) {
                        this.replaceWithCanonicalRoute(this.flow)
                    }
                })
        },

        /**
         * Load a flow by the given ID.
         */
        fetchFlow(path) {
            const requestId = ++this.historyPageRequest;
            this.loadingMoreHistory = false;
            this.historyLoadError = null;
            this.ready = false;
            this.loadingError = null;
            this.lastFlowPath = path;

            return this.$http.get(this.withHistoryLimit(path), { timeout: 15000 })
                .then(response => {
                    if (requestId !== this.historyPageRequest) {
                        return false;
                    }
                    this.flow = response.data;
                    this.resetHistoryVirtualWindow();
                    this.series[0].data = Array.isArray(response.data.chartData) ? response.data.chartData : [];
                    const exceptions = Array.isArray(this.flow.exceptions) ? this.flow.exceptions : [];
                    this.series[1].data = exceptions.map((exception) => {
                        this.$nextTick(() => {
                            this.$nextTick(() => {
                                let lineNumbers = [...document.querySelectorAll('#prism' + exception.id + ' .prism-editor__line-number')]
                                let unserialized = this.unserialize(exception.exception)
                                for (let i = 0; i < lineNumbers.length; i++) {
                                    let currentLine = Number(lineNumbers[i].innerHTML) + (unserialized.line - 4)
                                    lineNumbers[i].innerHTML = currentLine
                                    if (currentLine == unserialized.line) {
                                        lineNumbers[i].style.color = 'yellow'
                                    }
                                }
                            })
                        })

                        return {
                            x: exception.class,
                            y: [
                                moment(exception.created_at).valueOf(),
                                moment(exception.created_at).valueOf() + 250,
                            ],
                            fillColor: '#721c24',
                        }
                    });

                    this.ready = true;
                    void this.scrollToRouteHash();

                    return true;
                })
                .catch(error => {
                    if (requestId === this.historyPageRequest) {
                        this.loadingError = this.flowLoadErrorMessage(error);
                    }

                    return false;
                });
        },

        retryFlowLoad() {
            if (!this.lastFlowPath) {
                return this.loadRouteFlow()
            }

            return this.fetchFlow(this.lastFlowPath)
        },

        toggleWorkflowStreams() {
            this.workflowStreamsExpanded = !this.workflowStreamsExpanded
        },

        async scrollToRouteHash() {
            const hash = this.$route.hash || ''

            if (!hash.startsWith('#') || hash.length < 2) {
                return
            }

            let targetId

            try {
                targetId = decodeURIComponent(hash.slice(1))
            } catch {
                return
            }

            const historyTarget = /^history-event-([1-9][0-9]*)$/.exec(targetId)
            if (historyTarget && failureEventIndex(this.flow, Number(historyTarget[1])) >= 0) {
                this.focusedHistorySequence = Number(historyTarget[1])
            }

            const request = ++this.routeHashScrollRequest
            const routeFullPath = this.$route.fullPath
            let interrupted = false
            const interruptKeys = new Set([
                'ArrowDown',
                'ArrowUp',
                'End',
                'Home',
                'PageDown',
                'PageUp',
                ' ',
            ])
            const interrupt = () => {
                interrupted = true
            }
            const interruptOnKey = (event) => {
                if (interruptKeys.has(event.key)) {
                    interrupt()
                }
            }

            window.addEventListener('wheel', interrupt, { passive: true })
            window.addEventListener('touchstart', interrupt, { passive: true })
            window.addEventListener('pointerdown', interrupt, { passive: true })
            window.addEventListener('keydown', interruptOnKey)

            try {
                await this.$nextTick()

                if (document.fonts?.ready) {
                    await document.fonts.ready
                }

                const startedAt = performance.now()
                const settleFor = 600
                const stopAfter = 2000
                let lastChangeAt = startedAt
                let previousLayout = null

                while (performance.now() - startedAt < stopAfter) {
                    await this.nextRouteHashFrame()

                    if (interrupted || !this.routeHashScrollIsCurrent(request, routeFullPath)) {
                        return
                    }

                    const target = document.getElementById(targetId)
                    const topbar = document.querySelector('.wl-topbar')

                    if (!target) {
                        return
                    }

                    target.dataset.waterlineFragmentPosition = 'settling'

                    const targetRect = target.getBoundingClientRect()
                    const layout = [
                        Math.round(targetRect.top + window.scrollY),
                        Math.round(targetRect.height),
                        Math.round(topbar ? topbar.getBoundingClientRect().bottom : 0),
                        document.documentElement.scrollHeight,
                    ].join(':')
                    const now = performance.now()

                    if (layout !== previousLayout) {
                        previousLayout = layout
                        lastChangeAt = now
                    }

                    if (this.positionRouteHashTarget(target)) {
                        lastChangeAt = now
                    }

                    if (document.readyState === 'complete' && now - lastChangeAt >= settleFor) {
                        break
                    }
                }

                const target = document.getElementById(targetId)

                if (target && this.routeHashScrollIsCurrent(request, routeFullPath) && !interrupted) {
                    this.positionRouteHashTarget(target)
                    target.dataset.waterlineFragmentPosition = 'settled'
                }
            } finally {
                window.removeEventListener('wheel', interrupt)
                window.removeEventListener('touchstart', interrupt)
                window.removeEventListener('pointerdown', interrupt)
                window.removeEventListener('keydown', interruptOnKey)
            }
        },

        nextRouteHashFrame() {
            return new Promise(resolve => window.requestAnimationFrame(resolve))
        },

        routeHashScrollIsCurrent(request, routeFullPath) {
            return request === this.routeHashScrollRequest
                && routeFullPath === this.$route.fullPath
        },

        positionRouteHashTarget(target) {
            const topbar = document.querySelector('.wl-topbar')
            const topbarBottom = topbar ? topbar.getBoundingClientRect().bottom : 0
            const chromeOffset = Math.ceil(Math.max(0, topbarBottom) + 16)

            target.style.setProperty('--wl-run-detail-fragment-offset', `${chromeOffset}px`)
            const correction = target.getBoundingClientRect().top - chromeOffset

            if (Math.abs(correction) > 1) {
                window.scrollBy({ top: correction, left: 0, behavior: 'auto' })

                return true
            }

            return false
        },

        flowLoadErrorMessage(error) {
            if (error && error.code === 'ECONNABORTED') {
                return this.$t("The request timed out before Waterline could load this run.")
            }

            if (error && error.response && error.response.status) {
                const status = error.response.status
                const message = error.response.data && error.response.data.message

                return message
                    ? this.$t("Request failed with HTTP {value1}: {value2}", { value1: status, value2: message })
                    : this.$t("Request failed with HTTP {value1}.", { value1: status })
            }

            if (error && error.request) {
                return this.$t("Waterline could not reach the run detail endpoint.")
            }

            if (error && error.message) {
                return error.message
            }

            return this.$t("Waterline could not load this run detail.")
        },

        loadRunDetailPreferences() {
            const url = Waterline.basePath + '/api/preferences/run-detail?' + this.runDetailPreferenceQueryString()

            return this.$http.get(url, { timeout: 10000 })
                .then(response => {
                    this.applyRunDetailPreferencePayload(response.data || {})
                })
                .catch(() => {
                    this.runDetailPreferences = {}
                    this.effectiveRunDetailPreferences = {
                        tab: 'timeline',
                    }
                })
        },

        applyRunDetailPreferencePayload(payload) {
            this.runDetailPreferences = payload.preferences || {}
            this.effectiveRunDetailPreferences = {
                tab: 'timeline',
                ...(payload.effective_preferences || {}),
            }
        },

        runDetailPreferenceQueryString() {
            const params = new URLSearchParams()
            const query = this.$route.query || {}

            if (query.tab !== undefined) {
                params.set('tab', query.tab)
            }

            return params.toString()
        },

        runDetailTab() {
            return this.focusedHistorySequence !== null || this.effectiveRunDetailPreferences.tab === 'events'
                ? 'events'
                : 'timeline'
        },

        setRunDetailTab(tab) {
            this.focusedHistorySequence = null
            const normalized = tab === 'events' ? 'events' : 'timeline'

            if (this.$route.query && this.$route.query.tab !== undefined && this.$route.query.tab !== normalized) {
                return this.$router.replace({
                    name: this.$route.name,
                    params: this.$route.params,
                    query: {
                        ...this.$route.query,
                        tab: normalized,
                    },
                })
            }

            return this.persistRunDetailPreferences({
                tab: normalized,
            })
        },

        async persistRunDetailPreferences(preferences) {
            const payload = {
                ...this.runDetailPreferences,
                ...preferences,
            }

            this.savingRunDetailPreferences = true

            try {
                const response = await this.$http.put(Waterline.basePath + '/api/preferences/run-detail', {
                    preferences: payload,
                })
                this.applyRunDetailPreferencePayload(response.data || {})
            } finally {
                this.savingRunDetailPreferences = false
            }
        },

        withHistoryLimit(path) {
            const separator = path.includes('?') ? '&' : '?'
            const bounded = path.includes('/api/instances/') && !/[?&]observation=/.test(path)
                ? '&observation=bounded' : ''

            return path + separator + 'history_limit=' + encodeURIComponent(this.historyLimit) + bounded
        },

        loadCompleteDetails() {
            const endpoint = this.currentFlowEndpoint() || (this.isCanonicalRoute()
                ? Waterline.basePath + '/api/instances/' + this.$route.params.instanceId
                    + (this.$route.params.runId ? '/runs/' + this.$route.params.runId : '')
                : null)
            if (!endpoint) {
                return null
            }
            this.historyLimit = this.historyPageSize
            return this.fetchFlow(endpoint + '?observation=complete')
        },

        currentFlowEndpoint() {
            if (this.flow && this.flow.instance_id) {
                const selectedRunId = this.flow.selected_run_id || this.flow.run_id || this.flow.id

                if (selectedRunId) {
                    return Waterline.basePath + '/api/instances/' + this.flow.instance_id + '/runs/' + selectedRunId
                }

                return Waterline.basePath + '/api/instances/' + this.flow.instance_id
            }

            const runId = this.flow && (this.flow.run_id || this.flow.id)

            return runId
                ? Waterline.basePath + '/api/flows/' + runId
                : null
        },

        loadOlderHistory() {
            const endpoint = this.currentFlowEndpoint()

            if (!endpoint) {
                return null
            }

            if (this.flow.engine_source === 'service' || this.flow.read_mode === 'bounded') {
                return this.loadHistoryPage(endpoint)
            }

            const total = this.timelineTotalCount()
            this.historyLimit = Math.min(total, this.historyLimit + this.historyPageSize)

            return this.fetchFlow(endpoint + (endpoint.includes('/api/instances/') ? '?observation=complete' : ''))
        },

        loadHistoryPage(endpoint) {
            const token = this.flow.history_next_page_token
            if (!token || this.loadingMoreHistory) {
                return null
            }

            const requestId = ++this.historyPageRequest
            this.loadingMoreHistory = true
            this.historyLoadError = null
            const separator = endpoint.includes('?') ? '&' : '?'
            const path = endpoint + separator + 'history_page_token=' + encodeURIComponent(token)

            return this.$http.get(this.withHistoryLimit(path), { timeout: 15000 })
                .then(response => {
                    if (requestId !== this.historyPageRequest) {
                        return false
                    }
                    this.flow = appendRunHistoryPage(this.flow, response.data)
                    return true
                })
                .catch(error => {
                    if (requestId === this.historyPageRequest) {
                        this.historyLoadError = this.flowLoadErrorMessage(error)
                    }
                    return false
                })
                .finally(() => {
                    if (requestId === this.historyPageRequest) {
                        this.loadingMoreHistory = false
                    }
                })
        },

        resetHistoryVirtualWindow() {
            this.historyVirtualStart = 0
        },

        failureSummaryView() {
            return failureSummary(this.flow)
        },

        failureEvidenceLabel(state) {
            return {
                pruned: this.$t("Supporting history has been pruned."),
                outside_window: this.$t("Supporting history is outside the loaded window. Load more history to inspect it."),
                unavailable: this.$t("Supporting history is unavailable in this view."),
            }[state] || this.$t("Supporting history is unavailable in this view.")
        },

        failureEventLocation(failure) {
            const route = this.canonicalRoute(this.flow.instance_id, this.flow.selected_run_id)
            return {
                ...(route || { path: this.$route.path }),
                query: failure.history_page_token ? { history_page_token: failure.history_page_token } : {},
                hash: '#history-event-' + failure.event_sequence,
            }
        },

        failureEventHref(failure) {
            return failure.history_page_token
                ? this.$router.resolve(this.failureEventLocation(failure)).href
                : '#history-event-' + failure.event_sequence
        },

        async focusFailureEvent(failure) {
            const sequence = failure.event_sequence
            if (failure.history_page_token) {
                const route = this.failureEventLocation(failure)
                if (this.$router.resolve(route).fullPath !== this.$route.fullPath) {
                    await this.$router.push(route)
                    return
                }
            }
            if (failureEventIndex(this.flow, sequence) < 0) {
                return
            }
            this.focusedHistorySequence = sequence
            await this.$nextTick()
            document.getElementById('collapseHistory')?.classList.add('show')
            const event = document.getElementById('history-event-' + sequence)
            if (event) {
                this.positionRouteHashTarget(event)
                event.focus({ preventScroll: true })
            }
        },

        replaceWithCanonicalRoute(flow) {
            const route = this.canonicalRoute(flow.instance_id, flow.selected_run_id || flow.run_id || flow.id)

            if (!route || this.routeMatches(route)) {
                return
            }

            this.$router.replace(route)
        },

        canonicalRoute(instanceId, runId = null) {
            if (!instanceId) {
                return null
            }

            return runId
                ? {
                    name: 'flow-detail-run',
                    params: {
                        instanceId,
                        runId,
                    },
                }
                : {
                    name: 'flow-detail',
                    params: {
                        instanceId,
                    },
                }
        },

        routeMatches(route) {
            if (!route || this.$route.name !== route.name) {
                return false
            }

            return Object.keys(route.params || {}).every((key) => this.$route.params[key] === route.params[key])
        },

        /**
         * Navigate to activity detail from timeline event.
         */
        navigateToActivity(activityExecutionId) {
            // Find activity in the flow.activities array
            const activity = (this.flow.activities || []).find(a => a.id === activityExecutionId);
            if (activity) {
                // Scroll to activities section if it exists
                const activitiesCard = document.querySelector('#collapseActivities');
                if (activitiesCard) {
                    activitiesCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }
        },

        /**
         * Navigate to child workflow from timeline event.
         */
        navigateToChild(childRunId) {
            // Navigate to the child workflow run detail page
            const route = this.canonicalRoute(childRunId, null);
            if (route) {
                this.$router.push(route);
            }
        },

        /**
         * Pretty print serialized flow.
         */
        unserialize(data) {
            if (data === null || data === undefined) {
                return data
            }

            if (typeof data === 'object') {
                return data
            }

            if (typeof data !== 'string') {
                return data
            }

            // Try JSON first — v2 payloads are Avro (server pre-decodes to JSON)
            // or JSON-serialized. Only fall back to phpunserialize for v1 data.
            try {
                return JSON.parse(data)
            } catch (jsonErr) {
                // Not JSON — try legacy PHP unserialization
            }

            try {
                let result = phpunserialize(data)
                if (result && typeof result === 'object' && !Array.isArray(result)) {
                    if (result.class) {
                        result.__constructor = result.class
                    } else {
                        result.__constructor = data.split('"')[1]
                    }
                }
                return result
            } catch (err) {
                return data
            }
        },

        highlighter(code) {
            return highlight(code, languages.php)
        },

        prettyJson(value) {
            const encoded = JSON.stringify(value, null, 2)

            return encoded === undefined
                ? 'null'
                : encoded
        },

        diagnosticRows() {
            return Array.isArray(this.flow.run_diagnostics)
                ? this.flow.run_diagnostics
                : []
        },

        diagnosticsBannerClass() {
            const rows = this.diagnosticRows()

            if (rows.some((diagnostic) => diagnostic.severity === 'critical')) {
                return 'alert alert-danger mt-4'
            }

            if (rows.some((diagnostic) => diagnostic.severity === 'warning')) {
                return 'alert alert-warning mt-4'
            }

            return 'alert alert-info mt-4'
        },

        diagnosticsSummary() {
            const rows = this.diagnosticRows()
            const critical = rows.filter((diagnostic) => diagnostic.severity === 'critical').length
            const warning = rows.filter((diagnostic) => diagnostic.severity === 'warning').length
            const info = rows.length - critical - warning
            const parts = []

            if (critical) {
                parts.push(this.$t("{value1} critical", { value1: critical }))
            }

            if (warning) {
                parts.push(this.$t("{value1} warning", { value1: warning }))
            }

            if (info) {
                parts.push(this.$t("{value1} info", { value1: info }))
            }

            return parts.join(' / ')
        },

        diagnosticSeverityLabel(severity) {
            switch (severity) {
                case 'critical':
                    return this.$t('Critical')
                case 'warning':
                    return this.$t('Warning')
                case 'info':
                    return this.$t('Info')
                default:
                    return severity || this.$t('Info')
            }
        },

        diagnosticSeverityBadgeClass(diagnostic) {
            const severity = diagnostic && diagnostic.severity ? diagnostic.severity : 'info'

            return {
                critical: 'badge badge-danger',
                warning: 'badge badge-warning',
                info: 'badge badge-info',
            }[severity] || 'badge badge-info'
        },

        diagnosticEvidenceRows(diagnostic) {
            return Array.isArray(diagnostic && diagnostic.evidence_summary)
                ? diagnostic.evidence_summary.filter((line) => this.hasDetailValue(line))
                : []
        },

        historyBudgetSummary(flow) {
            const eventCount = this.hasDetailValue(flow.history_event_count)
                ? this.$t('{count} events', { count: Number(flow.history_event_count).toLocaleString(this.$i18n.locale) }, Number(flow.history_event_count))
                : this.$t('Unknown event count')
            const size = this.formatBytes(flow.history_size_bytes)
            const thresholds = []

            if (this.hasDetailValue(flow.history_event_threshold)) {
                thresholds.push(this.$t('{count} events', { count: Number(flow.history_event_threshold).toLocaleString(this.$i18n.locale) }, Number(flow.history_event_threshold)))
            }

            if (this.hasDetailValue(flow.history_size_bytes_threshold)) {
                thresholds.push(this.formatBytes(flow.history_size_bytes_threshold))
            }

            return thresholds.length
                ? this.$t('{events} / {size} (threshold {threshold})', { events: eventCount, size, threshold: thresholds.join(this.$t(' or ')) })
                : eventCount + ' / ' + size
        },

        formatBytes(value) {
            if (!this.hasDetailValue(value)) {
                return '-'
            }

            const bytes = Number(value)

            if (!Number.isFinite(bytes)) {
                return value
            }

            if (bytes < 1024) {
                return bytes.toLocaleString(this.$i18n.locale) + ' B'
            }

            if (bytes < 1024 * 1024) {
                return (bytes / 1024).toLocaleString(this.$i18n.locale, { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' KiB'
            }

            return (bytes / (1024 * 1024)).toLocaleString(this.$i18n.locale, { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' MiB'
        },

        duration(start, end) {
            return this.durationBetween(start, end)
        },

        isClosed(flow) {
            return ['completed', 'continued', 'failed', 'cancelled', 'terminated'].includes(flow.status)
        },

        hasDetailValue(value) {
            return value !== null && value !== undefined && value !== ''
        },

        hasObjectEntries(value) {
            return value !== null
                && value !== undefined
                && typeof value === 'object'
                && !Array.isArray(value)
                && Object.keys(value).length > 0
        },

        formatTimeoutDuration(seconds) {
            if (seconds >= 3600) {
                const h = Math.floor(seconds / 3600)
                const m = Math.floor((seconds % 3600) / 60)
                return m > 0 ? `${h}h ${m}m` : `${h}h`
            }
            if (seconds >= 60) {
                const m = Math.floor(seconds / 60)
                const s = seconds % 60
                return s > 0 ? `${m}m ${s}s` : `${m}m`
            }
            return `${seconds}s`
        },

        readableTimestamp(iso) {
            if (!iso) return ''
            try {
                return new Date(iso).toLocaleString(this.$i18n.locale)
            } catch {
                return iso
            }
        },

        contractSourceLabel(source) {
            switch (source) {
                case 'durable_history':
                    return this.$t("Durable start history")
                case 'definition_drift':
                    return this.$t("Definition drift")
                case 'live_definition':
                    return this.$t("Live definition fallback")
                case 'unavailable':
                    return this.$t('Unavailable')
                default:
                    return source
            }
        },

        workflowDeterminismStatusLabel(status, source = null) {
            switch (status) {
                case 'clean':
                    return this.$t("No obvious replay-unsafe calls detected in the loadable workflow definition.")
                case 'warning':
                    if (source === 'definition_drift') {
                        return this.$t("Current-source replay-safety findings are suppressed because this run started on a different workflow definition.")
                    }
                    return this.$t("Replay-unsafe calls detected in the loadable workflow definition.")
                case 'unavailable':
                    return this.$t("Workflow definition is unavailable, so replay-safety diagnostics could not run.")
                default:
                    return status
            }
        },

        workflowDeterminismFindings() {
            return Array.isArray(this.flow.workflow_determinism_findings)
                ? this.flow.workflow_determinism_findings
                : []
        },

        workflowDeterminismFindingKey(finding) {
            return [
                finding && finding.rule ? finding.rule : 'rule',
                finding && finding.symbol ? finding.symbol : 'symbol',
                finding && finding.file ? finding.file : 'file',
                finding && finding.line ? finding.line : 'line',
            ].join(':')
        },

        workflowDeterminismFindingLabel(finding) {
            const symbol = finding && finding.symbol ? finding.symbol : this.$t("unknown symbol")
            const location = finding && finding.file
                ? `${finding.file}${finding.line ? ':' + finding.line : ''}`
                : ''
            const message = finding && finding.message ? finding.message : ''

            return [symbol, location, message]
                .filter(Boolean)
                .join(' / ')
        },

        commandContractLabel(contract) {
            const parameters = Array.isArray(contract && contract.parameters)
                ? contract.parameters
                : []

            const signature = parameters.map((parameter) => {
                const parts = [parameter.name]

                if (parameter.type) {
                    parts.push(': ' + parameter.type)
                }

                if (parameter.variadic === true) {
                    parts.push('...')
                }

                if (parameter.required !== true) {
                    parts.push(' ?')
                }

                return parts.join('')
            }).join(', ')

            return signature
                ? `${contract.name}(${signature})`
                : contract.name
        },

        signalContractLabel(contract) {
            return this.commandContractLabel(contract)
        },

        updateContractLabel(contract) {
            return this.commandContractLabel(contract)
        },

        queryContractLabel(contract) {
            return this.commandContractLabel(contract)
        },

        taskProblemBadge(flow) {
            return flow && flow.task_problem_badge
                ? flow.task_problem_badge
                : null
        },

        taskProblemBadgeClass(flow) {
            const badge = this.taskProblemBadge(flow)

            return {
                dark: 'badge badge-dark',
                danger: 'badge badge-danger',
                info: 'badge badge-info',
                primary: 'badge badge-primary',
                secondary: 'badge badge-secondary',
                success: 'badge badge-success',
                warning: 'badge badge-warning',
            }[(badge && badge.tone) || 'secondary'] || 'badge badge-secondary'
        },

        detailStatusClass(status) {
            switch (status) {
                case 'completed':
                case 'continued':
                    return 'is-success'
                case 'failed':
                case 'terminated':
                    return 'is-danger'
                case 'cancelled':
                    return 'is-muted'
                case 'pending':
                case 'waiting':
                    return 'is-warning'
                default:
                    return 'is-active'
            }
        },

        compatibilityFleetSummary(supported) {
            if (supported === true) {
                return this.$t('yes')
            }

            if (supported === false) {
                return this.$t("no active compatible worker heartbeat")
            }

            return '-'
        },

        compatibilityFleetRows(fleet) {
            return Array.isArray(fleet)
                ? fleet
                : []
        },

        compatibilityFleetKey(snapshot) {
            return [
                snapshot && snapshot.worker_id ? snapshot.worker_id : 'worker',
                snapshot && snapshot.namespace ? snapshot.namespace : 'namespace',
                snapshot && snapshot.connection ? snapshot.connection : 'connection',
                snapshot && snapshot.queue ? snapshot.queue : 'queue',
                snapshot && snapshot.source ? snapshot.source : 'source',
            ].join(':')
        },

        compatibilityFleetLabel(snapshot) {
            const parts = []
            const supported = Array.isArray(snapshot && snapshot.supported)
                ? snapshot.supported
                : []

            if (this.hasDetailValue(snapshot && snapshot.worker_id)) {
                parts.push(snapshot.worker_id)
            }

            if (this.hasDetailValue(snapshot && snapshot.namespace)) {
                parts.push(this.$t("namespace {value1}", { value1: snapshot.namespace }))
            }

            if (this.hasDetailValue(snapshot && snapshot.host)) {
                parts.push(snapshot.host)
            }

            if (this.hasDetailValue(snapshot && snapshot.process_id)) {
                parts.push(`pid ${snapshot.process_id}`)
            }

            if (this.hasDetailValue(snapshot && snapshot.connection) || this.hasDetailValue(snapshot && snapshot.queue)) {
                parts.push([
                    this.hasDetailValue(snapshot && snapshot.connection) ? this.$t("connection {value1}", { value1: snapshot.connection }) : null,
                    this.hasDetailValue(snapshot && snapshot.queue) ? this.$t("queue {value1}", { value1: snapshot.queue }) : null,
                ].filter(Boolean).join(' / '))
            }

            parts.push(this.$t("supports {value1}", { value1: supported.length ? supported.join(', ') : this.$t('none') }))

            if (snapshot && snapshot.supports_required === true) {
                parts.push(this.$t("matches selected marker"))
            }

            if (snapshot && snapshot.source === 'cache') {
                parts.push(this.$t("legacy cache heartbeat"))
            }

            return parts.join(' / ')
        },

        isProtectedPayload,

        showResult(result, title = this.$t("Activity Result")) {
            const decoded = this.unserialize(result)
            const protectedLabel = this.$t('Protected payload')
            this.$dialog({
                titleText: title,
                text: isProtectedPayload(decoded) ? protectedLabel : formatPayloadForDisplay(decoded, protectedLabel),
                icon: 'info',
                confirmButtonText: this.$t("Okay"),
                background: '#1c1c1c',
            })
        },

        activityRows() {
            return this.flow.activities && this.flow.activities.length
                ? this.flow.activities
                : (this.flow.logs || [])
        },

        hasReusedActivities() {
            return this.activityRows().some(activity => activity.reused_from_run_id)
        },

        timelineRows() {
            return this.flow.timeline || []
        },

        historyEventTimestamp(event) {
            const timestamp = event.recorded_at || event.created_at || event.timestamp || null

            return this.hasDetailValue(timestamp) && typeof timestamp === 'string'
                ? this.timestamp(timestamp)
                : '-'
        },

        historyEventSource(event) {
            return [
                event.entry_kind || event.kind || null,
                event.source_kind || null,
                event.source_id || null,
            ].filter((value) => this.hasDetailValue(value)).join(' / ') || '-'
        },

        timelineTotalCount() {
            if (this.hasDetailValue(this.flow.timeline_total_count)) {
                return Number(this.flow.timeline_total_count)
            }

            return this.timelineRows().length
        },

        timelineReturnedCount() {
            if (this.hasDetailValue(this.flow.timeline_returned_count)) {
                return Number(this.flow.timeline_returned_count)
            }

            return this.timelineRows().length
        },

        timelineHasOlder() {
            return this.flow.timeline_truncated === true
        },

        timelineWindowSummary() {
            const returned = this.timelineReturnedCount().toLocaleString(this.$i18n.locale)
            if ((this.flow.engine_source === 'service' || this.flow.read_mode === 'bounded')
                && !this.hasDetailValue(this.flow.timeline_total_count)) {
                const key = this.flow.history_window_from_start === false
                    ? 'Showing {count} events in a selected history window'
                    : 'Showing {count} events'
                return this.$t(key, { count: returned }, this.timelineReturnedCount()) + (this.timelineHasOlder() ? this.$t(' / more available') : '')
            }
            const total = this.timelineTotalCount().toLocaleString(this.$i18n.locale)
            const key = this.flow.timeline_window_direction === 'latest'
                ? 'Showing {returned} of {total} latest events{range}'
                : 'Showing {returned} of {total} selected events{range}'
            const range = this.hasDetailValue(this.flow.timeline_window_start_sequence)
                && this.hasDetailValue(this.flow.timeline_window_end_sequence)
                ? ' / #' + this.flow.timeline_window_start_sequence + '-' + this.flow.timeline_window_end_sequence
                : ''

            return this.$t(key, { returned, total, range })
        },

        onHistoryScroll(event) {
            const scrollTop = event && event.target ? event.target.scrollTop : 0
            const start = Math.floor(scrollTop / this.historyRowHeight) - 8
            this.historyVirtualStart = Math.max(0, start)
        },

        virtualTimelineEvents() {
            const rows = this.timelineRows()
            const end = Math.min(rows.length, this.historyVirtualStart + this.historyVirtualWindowSize)

            return rows.slice(this.historyVirtualStart, end)
        },

        virtualTimelineSpacerStyle(position) {
            const rows = this.timelineRows()
            const rendered = this.virtualTimelineEvents().length
            const topRows = position === 'top'
                ? this.historyVirtualStart
                : Math.max(0, rows.length - this.historyVirtualStart - rendered)

            return {
                height: (topRows * this.historyRowHeight) + 'px'
            }
        },

        pinnedTimelineItems() {
            const items = []

            this.waitRows()
                .filter((wait) => wait.status === 'open')
                .slice(0, 8)
                .forEach((wait) => {
                    items.push({
                        key: 'wait-' + wait.id,
                        kind: 'wait',
                        label: wait.kind || 'wait',
                        summary: wait.summary || wait.id,
                    })
                })

            this.activityRows()
                .filter((activity) => ['retrying', 'scheduled', 'running'].includes(activity.status))
                .slice(0, 8)
                .forEach((activity) => {
                    items.push({
                        key: 'activity-' + activity.id,
                        kind: 'activity',
                        label: activity.status || 'open',
                        summary: activity.type || activity.class || activity.id,
                    })
                })

            this.taskRows()
                .filter((task) => task.replay_blocked === true || task.repair_available === true || task.transport_state === 'stuck')
                .slice(0, 8)
                .forEach((task) => {
                    items.push({
                        key: 'task-' + task.id,
                        kind: 'task',
                        label: task.status || task.type || 'task',
                        summary: task.summary || task.id,
                    })
                })

            return items.slice(0, 12)
        },

        chartHasDiagnosticRows() {
            return Array.isArray(this.flow && this.flow.chartData)
                && this.flow.chartData.some((entry) => entry && entry.diagnostic_only === true)
        },

        timerRows() {
            return this.flow.timers && this.flow.timers.length
                ? this.flow.timers
                : []
        },

        historyAuthorityLabel(authority) {
            switch (authority) {
                case 'typed_history':
                    return this.$t("History: typed durable history")
                case 'failure_row_fallback':
                    return this.$t("History: failure row compatibility fallback")
                case 'mutable_open_fallback':
                    return this.$t("History: older open row diagnostic")
                case 'unsupported_terminal_without_history':
                    return this.$t("History: unsupported older terminal row")
                default:
                    return this.$t('History: {value}', { value: authority })
            }
        },

        historyUnsupportedReasonLabel(reason) {
            switch (reason) {
                case 'terminal_activity_row_without_typed_history':
                    return this.$t("Reason: terminal activity row has no typed history")
                case 'terminal_timer_row_without_typed_history':
                    return this.$t("Reason: terminal timer row has no typed history")
                case 'terminal_child_link_without_typed_parent_history':
                    return this.$t("Reason: terminal child link has no typed parent history")
                default:
                    return this.$t('Reason: {value}', { value: reason })
            }
        },

        canViewActivityResult(activity) {
            if (!activity || this.hasDetailValue(activity.history_unsupported_reason)) {
                return false
            }

            if (activity.history_authority === 'unsupported_terminal_without_history' || activity.status === 'unsupported') {
                return false
            }

            return this.hasDetailValue(activity.result)
        },

        canInspectActivityResult(activity) {
            return activityResultSelection(this.flow, activity) !== null
        },

        async inspectActivityResult(activity, event) {
            const selection = activityResultSelection(this.flow, activity)
            const button = event && event.currentTarget
            if (!selection || this.activityResultLoadingId !== null) {
                return
            }
            this.activityResultLoadingId = activity.id
            try {
                const response = await this.$http.get(Waterline.basePath + activityResultPath(selection), { timeout: 30000 })
                const current = activityResultSelection(this.flow, activity)
                if (!current || activityResultPath(selection) !== activityResultPath(current)) return
                const inspection = response.data || {}
                if (!activityResultMatches(selection, inspection)) throw new Error('Activity result identity mismatch')
                if (activityResultAvailable(inspection)) {
                    await this.$dialog({
                        title: this.$t('Activity Result'),
                        text: JSON.stringify(inspection.result, null, 2),
                        customClass: { htmlContainer: 'waterline-activity-result' },
                        icon: 'info', confirmButtonText: this.$t('Okay'),
                    })
                } else {
                    await this.showActivityResultUnavailable(inspection)
                }
            } catch (error) {
                const current = activityResultSelection(this.flow, activity)
                if (current && activityResultPath(selection) === activityResultPath(current)) {
                    await this.showActivityResultUnavailable(error.response && error.response.data ? error.response.data : {})
                }
            } finally {
                this.activityResultLoadingId = null
                await this.$nextTick()
                const current = activityResultSelection(this.flow, activity)
                if (current && activityResultPath(selection) === activityResultPath(current) && button && button.isConnected) {
                    button.focus()
                }
            }
        },

        showActivityResultUnavailable(inspection) {
            return this.$dialog({
                title: this.$t('Activity Result'),
                text: this.$t(activityResultMessage(inspection)),
                icon: 'info', confirmButtonText: this.$t('Okay'),
            })
        },

        activityResultUnavailableLabel(activity) {
            if (activity && this.hasDetailValue(activity.history_unsupported_reason)) {
                return this.$t("Diagnostic only")
            }

            return '-'
        },

        activityRetryPolicy(activity) {
            const policy = activity && activity.retry_policy ? activity.retry_policy : null

            if (!policy) {
                return '-'
            }

            const parts = []

            if (Object.prototype.hasOwnProperty.call(policy, 'max_attempts')) {
                parts.push(policy.max_attempts === null ? this.$t("unlimited attempts") : this.$t("{value1} attempts", { value1: policy.max_attempts }))
            }

            if (Array.isArray(policy.backoff_seconds) && policy.backoff_seconds.length) {
                parts.push(this.$t("backoff {value1}s", { value1: policy.backoff_seconds.join(', ') }))
            }

            if (policy.start_to_close_timeout) {
                parts.push(this.$t("start-to-close {value1}s", { value1: policy.start_to_close_timeout }))
            }

            if (policy.schedule_to_start_timeout) {
                parts.push(this.$t("schedule-to-start {value1}s", { value1: policy.schedule_to_start_timeout }))
            }

            if (policy.schedule_to_close_timeout) {
                parts.push(this.$t("schedule-to-close {value1}s", { value1: policy.schedule_to_close_timeout }))
            }

            if (policy.heartbeat_timeout) {
                parts.push(this.$t("heartbeat {value1}s", { value1: policy.heartbeat_timeout }))
            }

            return parts.length ? parts.join(' / ') : '-'
        },

        heartbeatProgressLabel(progress) {
            if (!progress || typeof progress !== 'object') {
                return null
            }

            const parts = []

            if (this.hasDetailValue(progress.message)) {
                parts.push(progress.message)
            }

            const numeric = []

            if (this.hasDetailValue(progress.current)) {
                numeric.push(String(progress.current))
            }

            if (this.hasDetailValue(progress.total)) {
                numeric.push('/ ' + String(progress.total))
            }

            if (numeric.length) {
                let summary = numeric.join(' ')

                if (this.hasDetailValue(progress.unit)) {
                    summary += ' ' + progress.unit
                }

                parts.push(summary)
            }

            return parts.length ? parts.join(' / ') : null
        },

        heartbeatProgressDetails(progress) {
            if (!progress || typeof progress !== 'object' || !progress.details || typeof progress.details !== 'object') {
                return []
            }

            return Object.entries(progress.details)
                .filter(([key, value]) => this.hasDetailValue(key) && this.hasDetailValue(value))
                .map(([key, value]) => `${key}: ${String(value)}`)
        },

        updateRows() {
            return Array.isArray(this.flow.updates)
                ? this.flow.updates
                : []
        },

        signalRows() {
            return Array.isArray(this.flow.signals)
                ? this.flow.signals
                : []
        },

        linkedTaskIds(subject) {
            if (!subject || !Array.isArray(subject.task_ids)) {
                return []
            }

            return subject.task_ids
                .filter((taskId) => this.hasDetailValue(taskId))
                .map((taskId) => String(taskId))
        },

        historicalTaskIds(subject) {
            const currentTaskId = this.hasDetailValue(subject && subject.current_task_id)
                ? String(subject.current_task_id)
                : null

            return this.linkedTaskIds(subject)
                .filter((taskId) => taskId !== currentTaskId)
        },

        historyReferenceLabel(subject) {
            const references = subject && Array.isArray(subject.history_events)
                ? subject.history_events
                : []

            return references
                .map((reference) => {
                    const sequence = this.hasDetailValue(reference.sequence)
                        ? `#${reference.sequence}`
                        : null
                    const type = reference.type || reference.event_type || null
                    const id = this.hasDetailValue(reference.id)
                        ? reference.id
                        : null

                    return [sequence || id, type]
                        .filter((part) => this.hasDetailValue(part))
                        .join(' ')
                })
                .filter((label) => this.hasDetailValue(label))
                .join(', ')
        },

        declaredSignalTargets() {
            if (Array.isArray(this.flow.declared_signal_targets) && this.flow.declared_signal_targets.length) {
                return this.normalizeCommandTargets(this.flow.declared_signal_targets)
            }

            return this.normalizeCommandTargets(
                this.flow.declared_signals,
                this.flow.declared_signal_contracts,
            )
        },

        declaredQueryTargets() {
            if (Array.isArray(this.flow.declared_query_targets) && this.flow.declared_query_targets.length) {
                return this.normalizeCommandTargets(this.flow.declared_query_targets)
            }

            return this.normalizeCommandTargets(
                this.flow.declared_queries,
                this.flow.declared_query_contracts,
            )
        },

        declaredUpdateTargets() {
            if (Array.isArray(this.flow.declared_update_targets) && this.flow.declared_update_targets.length) {
                return this.normalizeCommandTargets(this.flow.declared_update_targets)
            }

            return this.normalizeCommandTargets(
                this.flow.declared_updates,
                this.flow.declared_update_contracts,
            )
        },

        normalizeCommandTargets(namesOrTargets, contracts = []) {
            if (Array.isArray(namesOrTargets) && namesOrTargets.every((target) => target && typeof target.name === 'string')) {
                return [...namesOrTargets]
                    .map((target) => ({
                        name: target.name,
                        parameters: Array.isArray(target.parameters) ? target.parameters : [],
                        has_contract: target.has_contract === true || (Array.isArray(target.parameters) && target.parameters.length > 0),
                    }))
                    .sort((left, right) => left.name.localeCompare(right.name))
            }

            const targets = new Map()

            if (Array.isArray(namesOrTargets)) {
                namesOrTargets
                    .filter((name) => typeof name === 'string' && name.length > 0)
                    .forEach((name) => {
                        targets.set(name, {
                            name,
                            parameters: [],
                            has_contract: false,
                        })
                    })
            }

            if (Array.isArray(contracts)) {
                contracts
                    .filter((contract) => contract && typeof contract.name === 'string' && contract.name.length > 0)
                    .forEach((contract) => {
                        const existing = targets.get(contract.name) || {
                            name: contract.name,
                            parameters: [],
                            has_contract: false,
                        }

                        targets.set(contract.name, {
                            ...existing,
                            parameters: Array.isArray(contract.parameters) ? contract.parameters : [],
                            has_contract: true,
                        })
                    })
            }

            return Array.from(targets.values()).sort((left, right) => left.name.localeCompare(right.name))
        },

        signalTargetLabel(target) {
            return target.has_contract ? this.signalContractLabel(target) : target.name
        },

        updateTargetLabel(target) {
            return target.has_contract ? this.updateContractLabel(target) : target.name
        },

        queryTargetLabel(target) {
            return target.has_contract ? this.queryContractLabel(target) : target.name
        },

        signalTargets() {
            return this.declaredSignalTargets().map((target) => ({
                name: target.name,
                label: this.signalTargetLabel(target),
            }))
        },

        queryTargets() {
            return this.declaredQueryTargets().map((target) => ({
                name: target.name,
                label: this.queryTargetLabel(target),
            }))
        },

        updateTargets() {
            return this.declaredUpdateTargets().map((target) => ({
                name: target.name,
                label: this.updateTargetLabel(target),
            }))
        },

        canIssueQuery() {
            return this.canAction('query', true) && this.queryTargets().length > 0
        },

        canIssueSignal() {
            return this.canAction('signal') && this.signalTargets().length > 0
        },

        canIssueUpdate() {
            return this.canAction('update') && this.updateTargets().length > 0
        },

        updateContractByName(name) {
            return this.declaredUpdateTargets().find((target) => target.name === name && target.has_contract) || null
        },

        queryContractByName(name) {
            return this.declaredQueryTargets().find((target) => target.name === name && target.has_contract) || null
        },

        signalContractByName(name) {
            return this.declaredSignalTargets().find((target) => target.name === name && target.has_contract) || null
        },

        defaultContractArguments(contract, fallback = '[]') {
            if (!contract || !Array.isArray(contract.parameters) || !contract.parameters.length) {
                return fallback
            }

            const template = {}

            contract.parameters.forEach((parameter) => {
                if (!parameter || !parameter.name || parameter.variadic === true) {
                    return
                }

                if (parameter.default_available === true) {
                    template[parameter.name] = parameter.default

                    return
                }

                template[parameter.name] = this.defaultContractArgumentValue(parameter)
            })

            return JSON.stringify(template, null, 2)
        },

        defaultContractArgumentValue(parameter) {
            if (!parameter) {
                return null
            }

            if (parameter.allows_null === true) {
                return null
            }

            const type = typeof parameter.type === 'string'
                ? parameter.type.replace(/^\?/, '')
                : null

            switch (type) {
                case 'bool':
                case 'false':
                case 'true':
                    return false
                case 'int':
                case 'float':
                    return 0
                case 'string':
                    return ''
                case 'array':
                case 'iterable':
                    return []
                case 'object':
                    return {}
                default:
                    return null
            }
        },

        defaultSignalArguments(name) {
            return this.defaultContractArguments(this.signalContractByName(name))
        },

        defaultQueryArguments(name) {
            return this.defaultContractArguments(this.queryContractByName(name))
        },

        defaultUpdateArguments(name) {
            return this.defaultContractArguments(this.updateContractByName(name))
        },

        parseCommandArguments(rawValue) {
            const value = (rawValue || '').trim()

            if (!value) {
                return []
            }

            return JSON.parse(value)
        },

        async promptForSignalCommand(submit = false) {
            const signals = this.signalTargets()

            if (!signals.length) {
                return null
            }

            const options = signals.map((signal) =>
                `<option value="${this.escapeHtml(signal.name)}">${this.escapeHtml(signal.label)}</option>`
            ).join('')

            const firstSignal = signals[0].name

            const result = await this.$dialog({
                title: this.$t("Send signal"),
                html: `
                    <label class="d-block text-left mb-2" for="waterline-signal-target">${this.escapeHtml(this.$t('Signal'))}</label>
                    <select id="waterline-signal-target" class="swal2-input">${options}</select>
                    <label class="d-block text-left mb-2" for="waterline-signal-arguments">${this.escapeHtml(this.$t('Arguments JSON'))}</label>
                    <textarea id="waterline-signal-arguments" class="swal2-textarea wl-command-textarea wl-command-textarea--signal">${this.escapeHtml(this.defaultSignalArguments(firstSignal))}</textarea>
                    <div class="small text-muted text-left">${this.escapeHtml(this.$t('Use a JSON object for named arguments when the signal declares a contract, a JSON array for positional arguments, or any other JSON value for one payload.'))}</div>
                `,
                showCancelButton: true,
                confirmButtonText: this.$t("Send signal"),
                focusConfirm: false,
                background: '#1c1c1c',
                didOpen: () => {
                    const select = document.getElementById('waterline-signal-target')
                    const textarea = document.getElementById('waterline-signal-arguments')

                    if (!select || !textarea) {
                        return
                    }

                    select.addEventListener('change', () => {
                        textarea.value = this.defaultSignalArguments(select.value)
                    })
                },
                showLoaderOnConfirm: submit,
                allowOutsideClick: () => !Swal.isLoading(),
                preConfirm: async () => {
                    const target = document.getElementById('waterline-signal-target').value
                    const rawArguments = document.getElementById('waterline-signal-arguments').value

                    if (!target) {
                        showDialogValidationText(Swal, this.$t("Select a signal."))

                        return false
                    }

                    try {
                        const interactiveCommand = {
                            targetName: target,
                            arguments: this.parseCommandArguments(rawArguments),
                        }

                        if (!submit) {
                            return interactiveCommand
                        }

                        const response = await this.submitInteractiveCommand('signal', interactiveCommand)

                        return {interactiveCommand, response}
                    } catch (error) {
                        showDialogValidationText(Swal, (error && (error.response || error.request))
                            ? this.commandFailureMessage(error, 'signal')
                            : this.$t("Arguments must be valid JSON."))

                        return false
                    }
                },
            })

            return result.isConfirmed ? result.value : null
        },

        async promptForQueryCommand(submit = false) {
            const queries = this.queryTargets()

            if (!queries.length) {
                return null
            }

            const options = queries.map((query) =>
                `<option value="${this.escapeHtml(query.name)}">${this.escapeHtml(query.label)}</option>`
            ).join('')

            const firstQuery = queries[0].name

            const result = await this.$dialog({
                title: this.$t("Run query"),
                html: `
                    <label class="d-block text-left mb-2" for="waterline-query-target">${this.escapeHtml(this.$t('Query'))}</label>
                    <select id="waterline-query-target" class="swal2-input">${options}</select>
                    <label class="d-block text-left mb-2" for="waterline-query-arguments">${this.escapeHtml(this.$t('Arguments JSON'))}</label>
                    <textarea id="waterline-query-arguments" class="swal2-textarea wl-command-textarea">${this.escapeHtml(this.defaultQueryArguments(firstQuery))}</textarea>
                    <div class="small text-muted text-left">${this.escapeHtml(this.$t('Use a JSON object for named arguments or a JSON array for positional arguments.'))}</div>
                `,
                showCancelButton: true,
                confirmButtonText: this.$t("Run query"),
                focusConfirm: false,
                background: '#1c1c1c',
                didOpen: () => {
                    const select = document.getElementById('waterline-query-target')
                    const textarea = document.getElementById('waterline-query-arguments')

                    if (!select || !textarea) {
                        return
                    }

                    select.addEventListener('change', () => {
                        textarea.value = this.defaultQueryArguments(select.value)
                    })
                },
                showLoaderOnConfirm: submit,
                allowOutsideClick: () => !Swal.isLoading(),
                preConfirm: async () => {
                    const target = document.getElementById('waterline-query-target').value
                    const rawArguments = document.getElementById('waterline-query-arguments').value

                    if (!target) {
                        showDialogValidationText(Swal, this.$t("Select a query."))

                        return false
                    }

                    try {
                        const interactiveCommand = {
                            targetName: target,
                            arguments: this.parseCommandArguments(rawArguments),
                        }

                        if (!submit) {
                            return interactiveCommand
                        }

                        const response = await this.submitInteractiveCommand('query', interactiveCommand)

                        return {interactiveCommand, response}
                    } catch (error) {
                        showDialogValidationText(Swal, (error && (error.response || error.request))
                            ? this.commandFailureMessage(error, 'query')
                            : this.$t("Arguments must be valid JSON."))

                        return false
                    }
                },
            })

            return result.isConfirmed ? result.value : null
        },

        async promptForUpdateCommand(submit = false) {
            const updates = this.updateTargets()

            if (!updates.length) {
                return null
            }

            const options = updates.map((update) =>
                `<option value="${this.escapeHtml(update.name)}">${this.escapeHtml(update.label)}</option>`
            ).join('')

            const firstUpdate = updates[0].name

            const result = await this.$dialog({
                title: this.$t("Apply update"),
                html: `
                    <label class="d-block text-left mb-2" for="waterline-update-target">${this.escapeHtml(this.$t('Update'))}</label>
                    <select id="waterline-update-target" class="swal2-input">${options}</select>
                    <label class="d-block text-left mb-2" for="waterline-update-arguments">${this.escapeHtml(this.$t('Arguments JSON'))}</label>
                    <textarea id="waterline-update-arguments" class="swal2-textarea wl-command-textarea">${this.escapeHtml(this.defaultUpdateArguments(firstUpdate))}</textarea>
                    <label class="d-block text-left mb-2" for="waterline-update-wait-for">${this.escapeHtml(this.$t('Return after'))}</label>
                    <select id="waterline-update-wait-for" class="swal2-input">
                        <option value="completed">${this.escapeHtml(this.$t('Worker applies update'))}</option>
                        <option value="accepted">${this.escapeHtml(this.$t('Command is accepted'))}</option>
                    </select>
                    <label class="d-block text-left mb-2" for="waterline-update-wait-timeout-seconds">${this.escapeHtml(this.$t('Completion wait timeout (seconds)'))}</label>
                    <input id="waterline-update-wait-timeout-seconds" type="number" min="1" class="swal2-input" placeholder="${this.escapeHtml(this.$t('Use package default'))}">
                    <div class="small text-muted text-left">${this.escapeHtml(this.$t('Use a JSON object for named arguments or a JSON array for positional arguments. Waterline always records the update durably first; choose whether to return immediately after acceptance or wait briefly for worker-applied completion before falling back to an accepted lifecycle.'))}</div>
                `,
                showCancelButton: true,
                confirmButtonText: this.$t("Apply update"),
                focusConfirm: false,
                background: '#1c1c1c',
                didOpen: () => {
                    const select = document.getElementById('waterline-update-target')
                    const textarea = document.getElementById('waterline-update-arguments')

                    if (!select || !textarea) {
                        return
                    }

                    select.addEventListener('change', () => {
                        textarea.value = this.defaultUpdateArguments(select.value)
                    })
                },
                showLoaderOnConfirm: submit,
                allowOutsideClick: () => !Swal.isLoading(),
                preConfirm: async () => {
                    const target = document.getElementById('waterline-update-target').value
                    const rawArguments = document.getElementById('waterline-update-arguments').value
                    const waitFor = document.getElementById('waterline-update-wait-for').value
                    const waitTimeoutSeconds = document.getElementById('waterline-update-wait-timeout-seconds').value

                    if (!target) {
                        showDialogValidationText(Swal, this.$t("Select an update."))

                        return false
                    }

                    try {
                        const interactiveCommand = {
                            targetName: target,
                            arguments: this.parseCommandArguments(rawArguments),
                            waitFor,
                            waitTimeoutSeconds,
                        }

                        if (!submit) {
                            return interactiveCommand
                        }

                        const response = await this.submitInteractiveCommand('update', interactiveCommand)

                        return {interactiveCommand, response}
                    } catch (error) {
                        showDialogValidationText(Swal, (error && (error.response || error.request))
                            ? this.commandFailureMessage(error, 'update')
                            : this.$t("Arguments must be valid JSON."))

                        return false
                    }
                },
            })

            return result.isConfirmed ? result.value : null
        },

        commandRequestBody(command) {
            const body = {
                arguments: command.arguments,
            }

            if (command.waitFor === 'accepted') {
                body.wait_for = 'accepted'
            } else if (command.waitTimeoutSeconds !== undefined && command.waitTimeoutSeconds !== null && command.waitTimeoutSeconds !== '') {
                body.wait_timeout_seconds = Number(command.waitTimeoutSeconds)
            }

            return body
        },

        escapeHtml(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;')
        },

        operatorPermission(name) {
            const backend = this.flow.backend || (typeof Waterline !== 'undefined' ? Waterline.backend : {})
            return operatorPermission(name, backend || {})
        },

        canAction(name, fallback = false) {
            if (!this.operatorPermission(name).allowed) {
                return false
            }
            if (this.flow.read_mode === 'bounded') {
                return false
            }
            const action = this.actionabilityAction(name)

            if (action && this.hasDetailValue(action.allowed)) {
                return action.allowed === true
            }

            const key = 'can_' + name

            if (this.hasDetailValue(this.flow[key])) {
                return this.flow[key] === true
            }

            return fallback === true
        },

        actionBlockedReason(name) {
            const permission = this.operatorPermission(name)
            if (!permission.allowed) {
                return permission.reason
            }
            const action = this.actionabilityAction(name)

            if (action && this.hasDetailValue(action.reason)) {
                return action.reason
            }

            const key = name + '_blocked_reason'

            return this.hasDetailValue(this.flow[key])
                ? this.flow[key]
                : null
        },

        actionabilityAction(name) {
            const actionability = this.flow && this.flow.actionability ? this.flow.actionability : null
            const actions = actionability && actionability.actions ? actionability.actions : null

            return actions && actions[name] ? actions[name] : null
        },

        actionReasonLabel(reason, name = null) {
            return this.commandRejectionMessage(reason, name)
        },

        commandRejectionMessage(reason, commandType = null) {
            if (commandType === 'redrive') {
                const message = this.redriveRejectionMessage(reason)

                if (message) {
                    return message
                }
            }

            switch (reason) {
                case 'waterline_action_forbidden':
                    return this.$t("You are not authorized to perform this Waterline action.")
                case 'waterline_read_only':
                    return this.$t("Waterline is configured read-only; this action is unavailable.")
                case 'backend_capability_unavailable':
                    return this.$t("The connected workflow backend does not support this action.")
                case 'earlier_signal_pending':
                    return commandType === 'update'
                        ? this.$t("An earlier accepted signal is still waiting to be applied. Retry the update after the worker drains it.")
                        : this.$t("An earlier accepted signal is still waiting to be applied.")
                case 'selected_run_not_current':
                    return this.$t("The selected run is not the current active run.")
                case 'run_closed':
                    return this.$t("The selected run is already closed.")
                case 'repair_not_needed':
                    return this.$t("The selected run already has a durable resume path.")
                case 'repair_state_unknown':
                    return this.$t("Waterline has not classified this run as repairable yet.")
                case 'unsupported_history':
                    return this.$t("The selected run only has older diagnostic history and no durable resume path for repair.")
                case 'run_not_closed':
                    return this.$t("Only closed runs can be archived.")
                case 'run_archived':
                    return this.$t("The selected run is already archived.")
                case 'workflow_definition_unavailable':
                    return commandType === 'query'
                        ? this.$t("The durable query target is known, but this run cannot be replayed because its workflow definition is unavailable.")
                        : this.$t("The durable target is known, but this run cannot execute because its workflow definition is unavailable.")
                default:
                    return reason
            }
        },

        redriveRejectionMessage(reason) {
            return {
                run_not_failed: this.$t("Only a failed run can be redriven."),
                already_redriven: this.$t("This run was already redriven."),
                source_run_not_current: this.$t("Only the current run of this workflow can be redriven."),
                execution_deadline_elapsed: this.$t("The workflow's execution deadline has passed."),
                workflow_definition_unavailable_or_changed: this.$t("The workflow definition is unavailable or changed since this run started."),
                definition_change_requires_replay_check: this.$t("The workflow definition changed, and this run's worker can't check that the new code replays its completed steps."),
                service_redrive_history_not_qualified: this.$t("A service worker started this run, and service workers can't replay some of its completed steps after a redrive yet."),
                unsupported_history: this.$t("This run's history has a step that redrive can't reuse yet."),
                unrecorded_failure_boundary: this.$t("This run failed before redrive could record where it stopped."),
                request_id_already_used: this.$t("This redrive request was already used for another run."),
                invalid_request_id: this.$t("The redrive request id is invalid."),
            }[reason] || null
        },

        actionStateRows() {
            const hasExplicitContract = ['query', 'signal', 'update', 'repair', 'cancel', 'terminate', 'archive', 'redrive']
                .some((name) => !this.operatorPermission(name).allowed || this.actionabilityAction(name)
                    || this.hasDetailValue(this.flow['can_' + name])
                    || this.hasDetailValue(this.flow[name + '_blocked_reason']))

            if (!hasExplicitContract) {
                return []
            }

            return [
                { name: 'query', label: this.$t("Query") },
                { name: 'signal', label: this.$t("Signal") },
                { name: 'update', label: this.$t("Update") },
                { name: 'repair', label: this.$t("Repair") },
                { name: 'cancel', label: this.$t("Cancel") },
                { name: 'terminate', label: this.$t("Terminate") },
                { name: 'archive', label: this.$t("Archive") },
                { name: 'redrive', label: this.$t("Redrive") },
            ].map((action) => ({
                ...action,
                allowed: this.canAction(action.name, action.name === 'cancel' || action.name === 'terminate'
                    ? this.flow.can_issue_terminal_commands
                    : false),
                reason: this.actionBlockedReason(action.name),
            }))
        },

        waitRows() {
            const current = new Map((this.flow.current_waits || []).map((wait) => [wait.id, wait]))

            if (!Array.isArray(this.flow.waits)
                && (this.flow.current_waits_source === 'server_diagnostics' || this.flow.read_mode === 'bounded')) {
                return (this.flow.current_waits || []).map((wait) => ({
                    id: wait.id,
                    kind: wait.kind,
                    status: 'open',
                    summary: wait.reason,
                    target_type: wait.dependency_type,
                    resume_source_id: wait.dependency_id,
                    deadline_at: wait.deadline_at,
                    summary_only: true,
                    current_summary: wait,
                }))
            }

            return (this.flow.waits || []).map((wait) => ({
                ...wait,
                current_summary: current.get(wait.id) || null,
            }))
        },

        waitResumeStateLabel(state) {
            return {
                planned: this.$t("Planned wait"),
                eligible: this.$t("Resume is due"),
                resume_time_unknown: this.$t("Resume time unknown"),
                deadline_elapsed: this.$t("Wait deadline has passed"),
                unavailable: this.$t("Wait details unavailable"),
            }[state] || this.$t("Resume time unknown")
        },

        openWaitCount() {
            if (this.hasDetailValue(this.flow.open_wait_count)) {
                return this.flow.open_wait_count
            }

            return this.waitRows()
                .filter((wait) => wait.status === 'open')
                .length
        },

        taskRows() {
            return this.flow.tasks || []
        },

        workflowStreamRows() {
            return this.workflowStreamPresentation().rows
        },

        workflowStreamPresentation() {
            return presentWorkflowStreams(this.flow)
        },

        workflowStreamsVisible() {
            return this.workflowStreamPresentation().visible
        },

        workflowStreamNotice() {
            return this.workflowStreamPresentation().notice
        },

        workflowStreamNoticeClass() {
            return this.workflowStreamPresentation().noticeClass
        },

        workflowStreamKey(stream) {
            return [stream.mode, stream.stream_name, stream.direction].join(':')
        },

        workflowStreamOffsets(stream) {
            const head = this.hasDetailValue(stream.last_offset) ? stream.last_offset : '-'

            return this.$t("stream head {value1}", { value1: head })
        },

        workflowStreamDirection(stream) {
            if (stream.mode === 'service') {
                return this.$t("workflow output")
            }

            return String(stream.direction || 'inbox/outbox').replace(/_/g, ' ').replace(/\+/g, ' / ')
        },

        runNavigationRows() {
            return this.flow.run_navigation || []
        },

        isCurrentWait(wait) {
            return this.hasDetailValue(this.flow.open_wait_id) && this.flow.open_wait_id === wait.id
        },

        resumeSourceSummary(kind, id) {
            if (!this.hasDetailValue(kind) && !this.hasDetailValue(id)) {
                return ''
            }

            const parts = []

            if (this.hasDetailValue(kind)) {
                parts.push(String(kind).replace(/_/g, ' '))
            }

            if (this.hasDetailValue(id)) {
                parts.push(id)
            }

            return parts.join(' / ')
        },

        waitBacking(wait) {
            if (wait.summary_only) {
                return this.$t("Summary only")
            }
            if (wait.diagnostic_only) {
                return this.$t("diagnostic only")
            }

            if (wait.kind === 'condition' && this.hasDetailValue(wait.timeout_seconds)) {
                if (!wait.task_backed && this.hasDetailValue(wait.task_id)) {
                    return [this.$t("stale timeout task"), wait.task_status, this.$t("external input")]
                        .filter(Boolean)
                        .join(' / ')
                }

                if (!wait.task_backed) {
                    return this.$t("external input / timeout task missing")
                }

                return [wait.task_type || 'timer', wait.task_status, this.$t("external input")]
                    .filter(Boolean)
                    .join(' / ')
            }

            if (wait.kind === 'update' && !wait.task_backed && !this.hasDetailValue(wait.task_id)) {
                return this.$t("workflow task missing")
            }

            if (wait.kind === 'child') {
                return this.$t("child run")
            }

            if (wait.external_only) {
                return this.$t("external input")
            }

            if (!wait.task_backed && this.hasDetailValue(wait.task_id)) {
                const prefix = wait.status === 'open'
                    ? 'stale'
                    : 'historical'

                return [prefix + ' ' + (wait.task_type || 'task'), wait.task_status]
                    .filter(Boolean)
                    .join(' / ')
            }

            if (!wait.task_backed) {
                return this.$t("task missing")
            }

            return [wait.task_type, wait.task_status].filter(Boolean).join(' / ')
        },

        waitCompletion(wait) {
            if (this.hasDetailValue(wait.resolved_at)) {
                return this.timestamp(wait.resolved_at)
            }

            if (this.hasDetailValue(wait.deadline_at)) {
                return this.timestamp(wait.deadline_at)
            }

            return '-'
        },

        parallelGroupLabel(wait) {
            const path = Array.isArray(wait.parallel_group_path)
                ? wait.parallel_group_path.filter((entry) => this.hasDetailValue(entry?.parallel_group_size) && entry.parallel_group_size > 1)
                : []

            if (path.length === 0 && (!this.hasDetailValue(wait.parallel_group_size) || wait.parallel_group_size <= 1)) {
                return ''
            }

            const groups = path.length > 0
                ? path
                : [{
                    parallel_group_kind: wait.parallel_group_kind,
                    parallel_group_index: wait.parallel_group_index,
                    parallel_group_size: wait.parallel_group_size,
                }]

            return groups.map((group) => {
                const groupKind = this.hasDetailValue(group.parallel_group_kind)
                    ? String(group.parallel_group_kind)
                    : (wait.kind === 'activity' ? 'activity' : 'child')
                const position = this.hasDetailValue(group.parallel_group_index)
                    ? group.parallel_group_index + 1
                    : null
                const label = groupKind === 'activity'
                    ? this.$t("parallel activity group")
                    : (groupKind === 'mixed' ? this.$t("parallel group") : this.$t("parallel child group"))

                if (!this.hasDetailValue(position) || !this.hasDetailValue(group.parallel_group_size)) {
                    return label
                }

                return [label, position + '/' + group.parallel_group_size]
                    .filter(Boolean)
                    .join(' / ')
            }).join(' -> ')
        },

        historySource(entry) {
            if (!this.hasDetailValue(entry.source_kind) && !this.hasDetailValue(entry.source_id)) {
                return ''
            }

            return [entry.source_kind, entry.source_id].filter(Boolean).join(' / ')
        },

        historyKind(kind) {
            if (!this.hasDetailValue(kind)) {
                return '-'
            }

            return String(kind).replace(/_/g, ' ')
        },

        projectionSourceLabel(source, rebuildReasons = []) {
            if (source === 'live_fallback') {
                return this.$t("Projection diagnostic: rebuild needed")
            }

            if (typeof source === 'string' && source.endsWith('_rebuilt')) {
                const base = source.slice(0, -'_rebuilt'.length)
                const detail = Array.isArray(rebuildReasons) && rebuildReasons.length
                    ? ' / ' + rebuildReasons.map((reason) => this.projectionRebuildReasonLabel(reason)).join(', ')
                    : ''

                return this.$t('Projection rebuilt on read: {value}', { value: base + detail })
            }

            if (source === 'workflow_run_timeline_entries') {
                return this.$t("Projection: workflow_run_timeline_entries")
            }

            if (source === 'workflow_run_waits') {
                return this.$t("Projection: workflow_run_waits")
            }

            if (source === 'workflow_run_lineage_entries') {
                return this.$t("Projection: workflow_run_lineage_entries")
            }

            if (source === 'workflow_run_timer_entries') {
                return this.$t("Projection: workflow_run_timer_entries")
            }

            return this.$t('Projection: {value}', { value: source })
        },

        projectionRebuildReasonLabel(reason) {
            switch (reason) {
                case 'schema_version_mismatch':
                    return this.$t("schema version mismatch rows")
                case 'missing_projection':
                    return this.$t("missing projection rows")
                case 'stale_projection':
                    return this.$t("stale projection payload")
                default:
                    return reason
            }
        },

        currentRunSourceLabel(source) {
            if (source === 'continue_as_new_lineage') {
                return this.$t("Resolved from typed continue-as-new lineage")
            }

            if (source === 'child_retry_lineage') {
                return this.$t("Resolved from child retry lineage")
            }

            if (source === 'run_order_fallback') {
                return this.$t("Resolved from durable run ordering fallback")
            }

            return source
        },

        historySnapshot(entry) {
            const details = []

            if (this.hasDetailValue(entry.command_status) || this.hasDetailValue(entry.command_outcome)) {
                const commandDetails = [this.$t('command')]

                if (this.hasDetailValue(entry.command_sequence)) {
                    commandDetails.push('#' + entry.command_sequence)
                }

                if (this.hasDetailValue(entry.command_status)) {
                    commandDetails.push(entry.command_status)
                }

                if (this.hasDetailValue(entry.command_outcome)) {
                    commandDetails.push(entry.command_outcome)
                }

                details.push(
                    commandDetails.join(' / ')
                )
            }

            if (this.hasDetailValue(entry.activity_status)) {
                details.push(this.$t('activity /') + ' ' + entry.activity_status)
            }

            if (entry.activity && this.hasDetailValue(entry.activity.last_heartbeat_at)) {
                details.push(this.$t('heartbeat /') + ' ' + this.timestamp(entry.activity.last_heartbeat_at))
            }

            if (entry.activity && this.hasDetailValue(entry.activity.last_heartbeat_progress)) {
                const progressLabel = this.heartbeatProgressLabel(entry.activity.last_heartbeat_progress)

                if (this.hasDetailValue(progressLabel)) {
                    details.push(this.$t('progress /') + ' ' + progressLabel)
                }
            }

            if (entry.timer && this.hasDetailValue(entry.timer.status)) {
                details.push(this.$t('timer /') + ' ' + entry.timer.status)
            }

            if (this.hasDetailValue(entry.child_status)) {
                details.push(this.$t('child /') + ' ' + entry.child_status)
            }

            if (this.hasDetailValue(entry.child_call_id)) {
                details.push(this.$t('child call /') + ' ' + entry.child_call_id)
            }

            if (entry.failure && this.hasDetailValue(entry.failure.propagation_kind)) {
                const handled = entry.failure.handled === true
                    ? this.$t('handled')
                    : (entry.failure.handled === false ? this.$t('unhandled') : null)

                details.push(
                    [this.$t('failure'), entry.failure.propagation_kind, handled]
                        .filter(Boolean)
                        .join(' / ')
                )

                if (this.hasDetailValue(entry.failure.failure_category)) {
                    details.push(this.$t('category /') + ' ' + entry.failure.failure_category)
                }

                if (entry.failure.non_retryable) {
                    details.push(this.$t('non-retryable'))
                }

                if (this.hasDetailValue(entry.failure.exception_type)) {
                    details.push(this.$t('exception type /') + ' ' + entry.failure.exception_type)
                }

                if (this.hasDetailValue(entry.failure.exception_resolved_class)) {
                    details.push(
                        this.$t('exception resolves /') + ' ' +
                        entry.failure.exception_resolved_class +
                        this.$t(' via ') +
                        (entry.failure.exception_resolution_source || this.$t('unknown'))
                    )
                }

                if (entry.failure.exception_replay_blocked === true) {
                    details.push(this.$t("exception replay blocked"))
                }
            }

            return details.join(' | ')
        },

        commandSource(command) {
            return command.principal_label || command.principal_id || command.caller_label || command.source || '-'
        },

        commandPrincipalDetail(command) {
            if (!command || (!this.hasDetailValue(command.principal_id) && !this.hasDetailValue(command.principal_type))) {
                return ''
            }

            const parts = []

            if (this.hasDetailValue(command.principal_type)) {
                parts.push(command.principal_type)
            }

            if (this.hasDetailValue(command.principal_id)) {
                parts.push(command.principal_id)
            }

            return parts.join(' / ')
        },

        linkedIntakeRows() {
            if (!this.flow || !Array.isArray(this.flow.linked_intakes)) {
                return []
            }

            return this.flow.linked_intakes
        },

        linkedIntakeModeLabel(intake) {
            if (!intake || !this.hasDetailValue(intake.mode)) {
                return '-'
            }

            return intake.mode.replace(/_/g, ' ')
        },

        linkedIntakeCommandRows(intake) {
            if (!intake || !Array.isArray(intake.commands)) {
                return []
            }

            return intake.commands
        },

        linkedIntakeCommandLabel(command) {
            if (!command) {
                return '-'
            }

            const parts = []

            if (this.hasDetailValue(command.sequence)) {
                parts.push('#' + command.sequence)
            }

            if (this.hasDetailValue(command.type)) {
                parts.push(command.type)
            }

            if (this.hasDetailValue(command.outcome)) {
                parts.push(command.outcome)
            } else if (this.hasDetailValue(command.status)) {
                parts.push(command.status)
            }

            if (this.hasDetailValue(command.target_name)) {
                parts.push(command.target_name)
            }

            return parts.length ? parts.join(' / ') : '-'
        },

        commandTargetDetail(command) {
            if (!command) {
                return ''
            }

            const requested = command.requested_run_id || null
            const resolved = command.resolved_run_id || null

            if (requested && resolved && requested !== resolved) {
                return this.$t('requested run {requested} -> resolved run {resolved}', { requested, resolved })
            }

            if (requested) {
                return this.$t('requested run {value}', { value: requested })
            }

            if (resolved && command.target_scope === 'instance') {
                return this.$t('resolved run {value}', { value: resolved })
            }

            return ''
        },

        commandSourceDetail(command) {
            const details = []
            const workflow = command.context && command.context.workflow
                ? command.context.workflow
                : null
            const intake = command.context && command.context.intake
                ? command.context.intake
                : null

            if (workflow) {
                const workflowDetails = []

                if (workflow.parent_instance_id) {
                    workflowDetails.push(this.$t('instance {value}', { value: workflow.parent_instance_id }))
                }

                if (workflow.parent_run_id) {
                    workflowDetails.push(this.$t('run {value}', { value: workflow.parent_run_id }))
                }

                if (workflow.sequence !== null && workflow.sequence !== undefined) {
                    workflowDetails.push(this.$t('step {value}', { value: workflow.sequence }))
                }

                if (workflow.child_call_id) {
                    workflowDetails.push(this.$t('child call {value}', { value: workflow.child_call_id }))
                }

                if (workflowDetails.length) {
                    details.push(workflowDetails.join(' / '))
                }
            }

            if (intake && intake.mode) {
                const intakeLabel = intake.mode.replace(/_/g, ' ')
                details.push(intake.group_id ? intakeLabel + ' / ' + intake.group_id : intakeLabel)
            }

            if (this.hasDetailValue(command.caller_label) && command.caller_label !== this.commandSource(command)) {
                details.push(this.$t('caller {value}', { value: command.caller_label }))
            }

            if (this.hasDetailValue(command.principal_id) && this.hasDetailValue(command.principal_label)) {
                details.push(this.$t('principal {value}', { value: command.principal_id }))
            }

            if (command.auth_status && command.auth_method) {
                details.push(command.auth_status + ' via ' + command.auth_method)
            } else if (command.auth_status) {
                details.push(command.auth_status)
            }

            const requestSummary = [command.request_method, command.request_path]
                .filter(Boolean)
                .join(' ')

            if (requestSummary) {
                details.push(requestSummary)
            }

            return details.join(' | ')
        },

        commandValidationMessages(command) {
            if (!command || !command.validation_errors) {
                return []
            }

            return Object.entries(command.validation_errors).flatMap(([field, messages]) => {
                if (!Array.isArray(messages)) {
                    return []
                }

                return messages.map((message) => `${field}: ${message}`)
            })
        },

        taskTarget(task) {
            if (this.hasDetailValue(task.activity_type)) {
                return task.activity_type
            }

            if (this.hasDetailValue(task.replay_blocked_condition_wait_id)) {
                const conditionLabel = this.hasDetailValue(task.replay_blocked_recorded_condition_key)
                    ? ' / ' + task.replay_blocked_recorded_condition_key
                    : ''

                return this.$t('condition wait') + conditionLabel + ' / ' + task.replay_blocked_condition_wait_id
            }

            if (this.hasDetailValue(task.condition_wait_id)) {
                const conditionLabel = this.hasDetailValue(task.condition_key)
                    ? ' / ' + task.condition_key
                    : ''

                if (this.hasDetailValue(task.timer_sequence)) {
                    return this.$t('condition timeout') + conditionLabel + ' #' + task.timer_sequence
                }

                return this.$t('condition timeout') + conditionLabel
            }

            if (this.hasDetailValue(task.timer_sequence)) {
                return this.$t('timer #{value}', { value: task.timer_sequence })
            }

            if (
                task.workflow_wait_kind === 'child'
                || this.hasDetailValue(task.child_call_id)
                || this.hasDetailValue(task.child_workflow_run_id)
            ) {
                return this.$t("child workflow")
            }

            if (this.hasDetailValue(task.workflow_update_id)) {
                return this.$t('update / {value}', { value: task.workflow_update_id })
            }

            if (this.hasDetailValue(task.workflow_signal_id)) {
                return this.$t('signal / {value}', { value: task.workflow_signal_id })
            }

            if (this.hasDetailValue(task.workflow_command_id)) {
                return this.$t('command / {value}', { value: task.workflow_command_id })
            }

            if (this.hasDetailValue(task.workflow_wait_kind)) {
                return String(task.workflow_wait_kind).replace(/_/g, ' ')
            }

            return this.$t("selected run")
        },

        taskTransportState(task) {
            const labels = {
                ready: this.stateLabel('ready'),
                scheduled: this.$t('Scheduled'),
                leased: this.stateLabel('leased'),
                lease_expired: this.$t("lease expired"),
                dispatch_overdue: this.$t("dispatch overdue"),
                dispatch_failed: this.$t("dispatch failed"),
                repair_backoff: this.$t("repair backoff"),
                replay_blocked: this.$t("replay blocked"),
                missing: this.stateLabel('missing'),
                completed: this.stateLabel('completed'),
                cancelled: this.stateLabel('cancelled'),
                failed: this.stateLabel('failed'),
            }

            return labels[task.transport_state] || task.transport_state || '-'
        },

        replayBlockedRecordedEvents(task) {
            if (!Array.isArray(task.replay_blocked_recorded_event_types)) {
                return []
            }

            return task.replay_blocked_recorded_event_types.map((eventType) => {
                if (eventType === 'NoTypedHistory') {
                    return this.$t("no typed history")
                }

                return eventType
            })
        },

        taskAvailability(task) {
            if (this.hasDetailValue(task.leased_at)) {
                return this.timestamp(task.leased_at)
            }

            if (task.transport_state === 'repair_backoff' && this.hasDetailValue(task.repair_available_at)) {
                return this.timestamp(task.repair_available_at)
            }

            if (this.hasDetailValue(task.available_at)) {
                return this.timestamp(task.available_at)
            }

            return '-'
        },

        taskChildIdentityRows(task) {
            if (
                !this.hasDetailValue(task.child_call_id)
                && !this.hasDetailValue(task.child_workflow_run_id)
            ) {
                return []
            }

            return this.childIdentityRows({
                run_id: task.child_workflow_run_id || null,
                child_call_id: task.child_call_id || null,
            })
        },

        currentChildIdentityRows() {
            const wait = this.waitRows().find((entry) => entry.kind === 'child' && this.isCurrentWait(entry))
                || this.waitRows().find((entry) => entry.kind === 'child' && entry.status === 'open')

            if (!wait) {
                return []
            }

            return this.childIdentityRows({
                instance_id: wait.target_name || null,
                run_id: wait.child_workflow_run_id || wait.resume_source_id || null,
                child_call_id: wait.child_call_id || null,
            })
        },

        childWaitIdentityRows(wait) {
            if (!wait || wait.kind !== 'child') {
                return []
            }

            return this.childIdentityRows({
                instance_id: wait.target_name || null,
                run_id: wait.child_workflow_run_id || wait.resume_source_id || null,
                child_call_id: wait.child_call_id || null,
            })
        },

        lineageIdentityRows(entry) {
            if (!entry) {
                return []
            }

            return this.childIdentityRows({
                instance_id: entry.instance_id || null,
                run_id: entry.run_id || null,
                child_call_id: entry.child_call_id || null,
                history_authority: entry.history_authority || null,
                diagnostic_only: entry.diagnostic_only === true,
            })
        },

        childIdentityRows(subject) {
            if (!subject) {
                return []
            }

            const details = []

            if (this.hasDetailValue(subject.instance_id)) {
                details.push(this.$t('instance /') + ' ' + subject.instance_id)
            }

            if (this.hasDetailValue(subject.run_id)) {
                details.push(this.$t('run /') + ' ' + subject.run_id)
            }

            if (this.hasDetailValue(subject.child_call_id)) {
                details.push(this.$t('child call /') + ' ' + subject.child_call_id)
            }

            if (subject.diagnostic_only === true) {
                details.push(this.$t('diagnostic only /') + ' ' + (subject.history_authority || this.$t('compatibility fallback')))
            }

            return details
        },

        lineageEntries() {
            if (this.flow.read_mode === 'bounded') {
                const entries = ['parents', 'children'].flatMap((direction) => (
                    this.flow.relationships?.[direction]?.relationships || []
                ).map((link) => ({
                    key: direction + '-' + link.link_id,
                    direction: direction === 'parents' ? 'parent' : 'child',
                    link_type: link.link_type,
                    display_id: link.run_id || link.instance_id || link.link_id,
                    instance_id: link.instance_id,
                    run_id: link.run_id,
                    status: link.status,
                    history_authority: 'relationship_metadata',
                    metadata_state: link.metadata_state,
                })))
                return this.labeledLineage(entries)
            }
            const parents = (this.flow.parents || []).map((parent) => ({
                key: 'parent-' + (parent.id || parent.parent_workflow_run_id || parent.parent_workflow_id),
                direction: 'parent',
                link_type: parent.link_type,
                display_id: parent.workflow_run_id
                    || parent.parent_workflow_run_id
                    || parent.workflow_instance_id
                    || parent.parent_workflow_id
                    || parent.child_call_id
                    || parent.id,
                instance_id: parent.workflow_instance_id || parent.parent_workflow_id || null,
                run_id: parent.workflow_run_id || parent.parent_workflow_run_id || null,
                run_number: parent.run_number,
                status: parent.status,
                status_bucket: parent.status_bucket,
                child_call_id: parent.child_call_id || null,
                history_authority: parent.history_authority || null,
                diagnostic_only: parent.diagnostic_only === true,
            }))

            const continued = (this.flow.continuedWorkflows || []).map((link) => ({
                key: 'continued-' + (link.id || link.child_workflow_run_id || link.child_workflow_id),
                direction: 'child',
                link_type: link.link_type,
                display_id: link.workflow_run_id
                    || link.child_workflow_run_id
                    || link.workflow_instance_id
                    || link.child_workflow_id
                    || link.child_call_id
                    || link.id,
                instance_id: link.workflow_instance_id || link.child_workflow_id || null,
                run_id: link.workflow_run_id || link.child_workflow_run_id || null,
                run_number: link.run_number,
                status: link.status,
                status_bucket: link.status_bucket,
                child_call_id: link.child_call_id || null,
                history_authority: link.history_authority || null,
                diagnostic_only: link.diagnostic_only === true,
            }))

            return this.labeledLineage([...parents, ...continued])
        },

        labeledLineage(entries) {
            return attachContinuationLineage(this.flow, entries).map((entry) => ({
                ...entry,
                label: this.lineageLabel(entry, entry.direction),
            }))
        },

        continuationBuildLabel(transition) {
            return this.$t("Continued onto {target} ({resolution}) from {source}", {
                source: transition.from_compatibility ?? this.$t("Unpinned"),
                target: transition.to_compatibility ?? this.$t("Unpinned"),
                resolution: transition.resolution === 'promoted' ? this.$t("promoted") : this.$t("inherited"),
            })
        },

        relationshipWindowSummary() {
            return ['parents', 'children'].map((direction) => {
                const page = this.flow.relationships?.[direction]
                return page ? this.$t(direction === 'parents' ? '{count} parents shown{more}' : '{count} children shown{more}', {
                    count: page.returned_count,
                    more: page.has_more ? this.$t(', more available in full details') : '',
                }) : null
            }).filter(Boolean).join(' / ')
        },

        isContinuedParent(parent) {
            return parent.link_type === 'continue_as_new'
                || (parent.parent_index && parent.parent_index > Number.MAX_SAFE_INTEGER)
        },

        lineageLabel(link, direction) {
            if (link.link_type === 'continue_as_new') {
                return direction === 'parent' ? this.$t("Continued from") : this.$t("Continued as")
            }

            if (link.link_type === 'redrive') {
                return direction === 'parent' ? this.$t("Redriven from") : this.$t("Redriven as")
            }

            return direction === 'parent' ? 'Parent' : 'Child'
        },

        async issueCommand(commandType) {
            if (commandType === 'query') {
                const result = await this.promptForQueryCommand(true)

                return result
                    ? this.handleCommandSuccess(commandType, result.interactiveCommand, result.response)
                    : null
            }

            if (commandType === 'signal') {
                const result = await this.promptForSignalCommand(true)

                return result
                    ? this.handleCommandSuccess(commandType, result.interactiveCommand, result.response)
                    : null
            }

            if (commandType === 'update') {
                const result = await this.promptForUpdateCommand(true)

                return result
                    ? this.handleCommandSuccess(commandType, result.interactiveCommand, result.response)
                    : null
            }

            const copy = {
                repair: {
                    title: this.$t("Repair run?"),
                    text: this.$t("This recreates the durable next task for the current active run when liveness shows repair is needed. It does not restart an activity that is already marked running. For scripted recovery, the matching CLI sweep is workflow:v2:repair-pass --run-id=<current-run-id>."),
                    confirmButtonText: this.$t("Repair run"),
                },
                cancel: {
                    title: this.$t("Cancel run?"),
                    text: this.$t('This immediately closes the current active run as Cancelled without cooperative cleanup. Previously completed external side effects are not undone.'),
                    confirmButtonText: this.$t("Cancel run"),
                },
                terminate: {
                    title: this.$t("Terminate run?"),
                    text: this.$t('This forcibly closes the current active run as Terminated and stops cooperative cleanup. Previously completed external side effects are not undone.'),
                    confirmButtonText: this.$t("Terminate run"),
                },
                archive: {
                    title: this.$t("Archive run?"),
                    text: this.$t("This marks the selected closed run as archived while preserving its durable history and command audit trail."),
                    confirmButtonText: this.$t("Archive run"),
                },
                redrive: {
                    title: this.$t("Redrive run?"),
                    text: this.$t("This starts a new run that reuses the failed run's completed steps and runs again from the step that failed. Completed activities are not run again."),
                    confirmButtonText: this.$t("Redrive run"),
                },
            }[commandType]
            // One id per confirmation, so a retry of the same click can't start a second run.
            const redriveRequestId = commandType === 'redrive' ? this.newRequestId() : null
            const body = redriveRequestId ? { request_id: redriveRequestId } : null

            const confirmed = await this.$dialog({
                title: copy.title,
                text: copy.text,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: copy.confirmButtonText,
                background: '#1c1c1c',
                showLoaderOnConfirm: true,
                allowOutsideClick: () => !Swal.isLoading(),
                preConfirm: async () => {
                    try {
                        return {
                            response: await this.submitInteractiveCommand(commandType, null, body),
                        }
                    } catch (error) {
                        showDialogValidationText(Swal, this.commandFailureMessage(error, commandType))

                        return false
                    }
                },
            })

            if (! confirmed.isConfirmed) {
                return
            }

            return this.handleCommandSuccess(commandType, null, confirmed.value.response)
        },

        async issueInteractiveCommand(commandType, interactiveCommand = null) {
            if ((commandType === 'query' || commandType === 'signal' || commandType === 'update') && !interactiveCommand) {
                return
            }

            try {
                const response = await this.submitInteractiveCommand(commandType, interactiveCommand)

                return this.handleCommandSuccess(commandType, interactiveCommand, response)
            } catch (error) {
                this.$dialog({
                    title: this.commandFailureTitle(error, commandType),
                    text: this.commandFailureMessage(error, commandType),
                    icon: 'error',
                    confirmButtonText: this.$t("Okay"),
                    background: '#1c1c1c',
                })
            }
        },

        newRequestId() {
            if (typeof crypto === 'undefined') {
                return null
            }
            if (typeof crypto.randomUUID === 'function') {
                return crypto.randomUUID()
            }
            if (typeof crypto.getRandomValues === 'function') {
                return 'waterline-' + Array.from(crypto.getRandomValues(new Uint8Array(16)),
                    (byte) => byte.toString(16).padStart(2, '0')).join('')
            }

            return null
        },

        submitInteractiveCommand(commandType, interactiveCommand = null, body = null) {
            return this.$http.post(
                this.commandEndpoint(commandType, interactiveCommand ? interactiveCommand.targetName : null),
                interactiveCommand ? this.commandRequestBody(interactiveCommand) : (body || {}),
                commandRequestOptions(interactiveCommand, browserTimeoutMilliseconds(Waterline)),
            )
        },

        async handleCommandSuccess(commandType, interactiveCommand, response) {
            if (commandType === 'query') {
                const queryName = response.data && response.data.query_name
                    ? response.data.query_name
                    : interactiveCommand.targetName

                this.showResult(response.data.result, 'Query Result: ' + queryName)

                return
            }

            const successor = commandType === 'redrive' && response.data
                ? this.canonicalRoute(this.flow.instance_id, response.data.run_id)
                : null

            if (successor && response.data.run_id) {
                await this.$router.push(successor)
            } else {
                await this.loadRouteFlow()
            }

            this.$dialog({
                title: this.$t("Command accepted"),
                text: this.commandSuccessMessage(commandType, response),
                icon: 'success',
                confirmButtonText: this.$t("Okay"),
                background: '#1c1c1c',
            })
        },

        commandSuccessMessage(commandType, response) {
            return {
                signal: this.$t("Waterline recorded the signal command durably."),
                update: response.data.wait_timed_out === true
                    ? this.$t("Waterline accepted the update command, waited for worker-applied completion, and returned the still-open lifecycle when that wait budget expired.")
                    : (response.data.update_status === 'accepted'
                        ? this.$t("Waterline accepted the update command and queued a workflow task to apply it.")
                        : this.$t("Waterline recorded the update command durably and the workflow worker applied it.")),
                repair: response.data.outcome === 'repair_dispatched'
                    ? this.$t("Waterline recreated the durable task and re-dispatched it.")
                    : this.$t("Waterline recorded the repair command, and no new task was needed."),
                cancel: this.$t("Waterline recorded the command durably."),
                terminate: this.$t("Waterline recorded the command durably."),
                redrive: this.$t("Waterline started a new run from the failed run's completed steps."),
                archive: response.data.outcome === 'archive_not_needed'
                    ? this.$t("Waterline recorded the archive command; the run was already archived.")
                    : this.$t("Waterline archived the selected run durably."),
            }[commandType] || this.$t("Waterline recorded the command durably.")
        },

        commandFailureTitle(error, commandType) {
            if (commandType === 'query') return this.$t("Query failed")
            if (ambiguousCommandError(error, commandType)) return this.$t("Command outcome unknown")
            return this.$t("Command rejected")
        },

        commandFailureMessage(error, commandType) {
            if (!error?.response && commandType === 'query') return this.$t("Query failed")
            if (ambiguousCommandError(error, commandType)) {
                return this.$t("The command outcome is unknown. Inspect the run before sending it again.")
            }
            const data = error.response?.data || {}
            const validationMessages = this.commandValidationMessages(data)
            if (validationMessages.length) return validationMessages.join(' ')
            const reason = data.blocked_reason || data.rejection_reason
            if (reason) return this.commandRejectionMessage(reason, commandType)
            return data.message || this.$t("Command was rejected.")
        },

        commandEndpoint(commandType, targetName = null) {
            const collection = commandType === 'query'
                ? 'queries'
                : commandType + 's'
            const suffix = targetName
                ? collection + '/' + encodeURIComponent(targetName)
                : commandType

            if (this.flow.instance_id) {
                const selectedRunId = this.flow.selected_run_id || this.flow.run_id || this.flow.id

                if (selectedRunId) {
                    return Waterline.basePath + '/api/instances/' + this.flow.instance_id + '/runs/' + selectedRunId + '/' + suffix
                }

                return Waterline.basePath + '/api/instances/' + this.flow.instance_id + '/' + suffix
            }

            return Waterline.basePath + '/api/flows/' + (this.flow.run_id || this.flow.id) + '/' + suffix
        },

        historyExportEndpoint() {
            if (!this.flow || this.flow.engine_source !== 'v2') {
                return null
            }

            if (this.flow.instance_id) {
                if (this.flow.is_current_run && this.flow.read_mode !== 'bounded') {
                    return Waterline.basePath + '/api/instances/' + this.flow.instance_id + '/history-export'
                }

                const selectedRunId = this.flow.selected_run_id || this.flow.run_id || this.flow.id

                if (!selectedRunId) {
                    return null
                }

                return Waterline.basePath + '/api/instances/' + this.flow.instance_id + '/runs/' + selectedRunId + '/history-export'
            }

            const runId = this.flow.run_id || this.flow.id

            return runId
                ? Waterline.basePath + '/api/flows/' + runId + '/history-export'
                : null
        },
    }
}
</script>

<style scoped>
.wl-flow-detail {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
    padding-bottom: 5rem;
}

.wl-flow-detail__summary-header {
    gap: 1rem;
}

.wl-flow-detail__headline {
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
    min-width: 0;
}

.wl-flow-detail__eyebrow {
    color: var(--wl-text-soft);
    font-family: SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', monospace;
    font-size: 0.72rem;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.wl-flow-detail__title {
    margin: 0;
    font-size: 1.7rem;
    font-weight: 600;
    letter-spacing: 0;
    overflow-wrap: anywhere;
    color: var(--wl-text);
}

.wl-flow-detail__headline-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.6rem;
}

.wl-flow-detail__status,
.wl-flow-detail__headline-pill,
.wl-flow-detail__collapse-link {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.45rem 0.7rem;
    border-radius: 999px;
    font-family: SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', monospace;
    font-size: 0.72rem;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.wl-flow-detail__status {
    background: color-mix(in srgb, var(--wl-accent) 14%, transparent);
    color: var(--wl-accent);
}

.wl-flow-detail__status.is-success {
    background: color-mix(in srgb, var(--wl-success) 16%, transparent);
    color: var(--wl-success);
}

.wl-flow-detail__status.is-danger {
    background: color-mix(in srgb, var(--wl-danger) 18%, transparent);
    color: var(--wl-danger);
}

.wl-flow-detail__status.is-warning {
    background: color-mix(in srgb, var(--wl-warning) 16%, transparent);
    color: var(--wl-warning);
}

.wl-flow-detail__status.is-muted {
    background: color-mix(in srgb, var(--wl-text) 8%, transparent);
    color: var(--wl-text-muted);
}

.wl-flow-detail__headline-pill,
.wl-flow-detail__collapse-link {
    background: color-mix(in srgb, var(--wl-text) 5%, transparent);
    color: var(--wl-text-muted);
    max-width: 100%;
}

.wl-flow-detail__collapse-link:hover {
    text-decoration: none;
    color: var(--wl-accent);
}

.wl-flow-detail__header-actions {
    gap: 0.6rem;
}

.wl-flow-detail__action-btn {
    margin-right: 0 !important;
}

.wl-flow-detail__summary-body > .row {
    display: grid;
    grid-template-columns: 12rem minmax(0, 1fr);
    gap: 1rem;
    margin: 0;
    padding: 0.85rem 0;
    border-top: 1px solid color-mix(in srgb, var(--wl-text) 6%, transparent);
}

.wl-flow-detail__summary-body > .row:first-child {
    border-top: 0;
    padding-top: 0;
}

.wl-flow-detail__summary-body > .row:last-child {
    padding-bottom: 0;
}

.wl-flow-detail__summary-body .col-md-2,
.wl-flow-detail__summary-body .col {
    padding: 0;
    max-width: none;
    flex: none;
}

.wl-flow-detail__summary-body .col-md-2 {
    color: var(--wl-text-soft);
    font-family: SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', monospace;
    font-size: 0.72rem;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.wl-flow-detail__summary-body .col {
    min-width: 0;
    overflow-wrap: anywhere;
}

.wl-flow-detail__summary-body pre {
    margin: 0;
    padding: 0.85rem 1rem;
    border-radius: 14px;
    background: color-mix(in srgb, var(--wl-text) 4%, var(--wl-surface));
    color: inherit;
}

.wl-flow-detail :deep(.vue-json-pretty) {
    font-family: SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', monospace;
    font-size: 0.86rem;
}

.wl-flow-detail .card-header {
    gap: 1rem;
}

.wl-flow-detail .card-header h5 {
    margin-bottom: 0.15rem;
}

.wl-flow-detail .card-header a[data-toggle="collapse"] {
    display: inline-flex;
    align-items: center;
    padding: 0.4rem 0.7rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--wl-text) 5%, transparent);
    color: var(--wl-text-muted);
    font-family: SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', monospace;
    font-size: 0.72rem;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.wl-flow-detail__section-toggle {
    display: inline-flex;
    align-items: center;
    flex: 0 0 auto;
    padding: 0.4rem 0.7rem;
    border: 0;
    border-radius: 999px;
    background: color-mix(in srgb, var(--wl-text) 5%, transparent);
    color: var(--wl-text-muted);
    font-family: SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', monospace;
    font-size: 0.72rem;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.wl-flow-detail__section-toggle:hover {
    color: var(--wl-accent);
}

.wl-flow-detail .card-header a[data-toggle="collapse"]:hover {
    color: var(--wl-accent);
    text-decoration: none;
}

.wl-flow-detail .card-body {
    padding: 1.15rem 1.25rem;
}

.wl-flow-detail .alert {
    border-radius: 14px;
    border: 1px solid color-mix(in srgb, var(--wl-text) 8%, transparent);
}

.wl-flow-detail .table-responsive,
.timeline-events-virtual,
.detail-table-scroll {
    overflow-x: auto;
    overscroll-behavior-x: contain;
}

.timeline-events-virtual {
    overflow-y: auto;
    overscroll-behavior: contain;
}

.detail-table {
    table-layout: fixed;
}

.detail-table th,
.detail-table td {
    vertical-align: top !important;
}

.detail-tasks-table {
    min-width: 1620px;
}

.detail-workflow-streams-table {
    min-width: 900px;
}

.workflow-stream-section {
    --wl-run-detail-fragment-offset: 6rem;

    scroll-margin-top: var(--wl-run-detail-fragment-offset);
}

.workflow-stream-section .text-danger {
    color: color-mix(in srgb, var(--wl-danger) 55%, var(--wl-text)) !important;
}

.workflow-stream-mobile-list {
    display: none;
}

.workflow-stream-mobile-row {
    margin: 0;
    padding: 1rem 1.25rem;
    border-top: 1px solid color-mix(in srgb, var(--wl-text) 8%, transparent);
}

.workflow-stream-mobile-row:first-child {
    border-top: 0;
}

.workflow-stream-mobile-row > div {
    display: grid;
    grid-template-columns: 6.5rem minmax(0, 1fr);
    gap: 0.75rem;
    padding: 0.35rem 0;
}

.workflow-stream-mobile-row dt {
    color: var(--wl-text-soft);
    font-family: SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', monospace;
    font-size: 0.72rem;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.workflow-stream-mobile-row dd {
    min-width: 0;
    margin: 0;
    overflow-wrap: anywhere;
}

.detail-tasks-table .task-col-type {
    width: 120px;
}

.detail-tasks-table .task-col-status {
    width: 120px;
}

.detail-tasks-table .task-col-transport {
    width: 185px;
}

.detail-tasks-table .task-col-target {
    width: 245px;
}

.detail-tasks-table .task-col-queue {
    width: 145px;
}

.detail-tasks-table .task-col-compatibility {
    width: 220px;
}

.detail-tasks-table .task-col-summary {
    width: 315px;
}

.detail-tasks-table .task-col-availability {
    width: 150px;
}

.detail-tasks-table .task-col-attempts {
    width: 120px;
}

.detail-cell-main,
.detail-nowrap {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.detail-cell-muted {
    overflow-wrap: anywhere;
}

#failureSummary {
    overflow-wrap: anywhere;
}

tr.table-warning > td {
    color: #212529;
}

@media (max-width: 768px) {
    .workflow-stream-section {
        --wl-run-detail-fragment-offset: 9rem;
    }

    .wl-flow-detail__title {
        font-size: 1.45rem;
    }

    .workflow-stream-section .card-header {
        align-items: stretch !important;
        flex-direction: column;
    }

    .wl-flow-detail__section-toggle {
        align-self: flex-start;
        max-width: 100%;
        text-align: left;
        white-space: normal;
    }

    .workflow-stream-desktop-table {
        display: none;
    }

    .workflow-stream-mobile-list {
        display: block;
    }

    .wl-flow-detail__summary-body > .row {
        grid-template-columns: minmax(0, 1fr);
        gap: 0.5rem;
    }

    .wl-flow-detail__header-actions {
        width: 100%;
        justify-content: flex-start !important;
    }
}

@media (max-width: 480px) {
    .workflow-stream-section {
        --wl-run-detail-fragment-offset: 13rem;
    }
}
</style>
