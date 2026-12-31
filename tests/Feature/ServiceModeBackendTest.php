<?php

declare(strict_types=1);

namespace Waterline\Tests\Feature;

use Composer\InstalledVersions;
use DurableWorkflow\Client;
use DurableWorkflow\Codec\AvroBinaryValue;
use DurableWorkflow\Codec\AvroMapValue;
use DurableWorkflow\Codec\AvroPayloadCodec;
use DurableWorkflow\Exception\ServerException;
use DurableWorkflow\Exception\TransportException;
use DurableWorkflow\Model\ClusterInfo;
use DurableWorkflow\Model\WorkflowExecution;
use DurableWorkflow\Model\WorkflowPage;
use DurableWorkflow\Transport\Transport;
use DurableWorkflow\Waterline\CI\SqlServerQualificationTls;
use Illuminate\Support\Carbon;
use Orchestra\Testbench\TestCase;
use function Orchestra\Testbench\artisan;
use Waterline\Support\Remote\RemoteBackend;
use Waterline\Support\ServiceModeRequirements;
use Waterline\Tests\Fixtures\FakeRemoteClient;
use Waterline\Waterline;
use Waterline\WaterlineServiceProvider;

require_once dirname(__DIR__, 2).'/scripts/ci/SqlServerQualificationTls.php';

final class ServiceModeBackendTest extends TestCase
{
    /** @var array<string, mixed> */
    private static array $installedVersions;

    private FakeRemoteClient $client;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$installedVersions = InstalledVersions::getRawData();
        $planned = self::$installedVersions;
        $planned['versions']['durable-workflow/sdk']['pretty_version'] = ServiceModeRequirements::SDK_QUALIFIED_VERSION;
        $planned['versions']['durable-workflow/sdk']['version'] = '2.1.0.0';
        InstalledVersions::reload($planned);
    }

    public static function tearDownAfterClass(): void
    {
        InstalledVersions::reload(self::$installedVersions);

        parent::tearDownAfterClass();
    }

    protected function getPackageProviders($app): array
    {
        return [WaterlineServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('app.key', 'base64:UTyp33UhGolgzCK5CJmT+hNHcA+dJyp3+oINtX+VoPI=');
        $app['config']->set('waterline.backend', 'service');
        $app['config']->set('waterline.service.endpoint', 'https://server.example');
        $app['config']->set('waterline.service.token', 'secret');
        $app['config']->set('waterline.service.namespace', 'orders');
        $app['config']->set('waterline.service.access_mode', 'read_only');
        $app['config']->set('waterline.middleware', []);
        $app['config']->set('waterline.api_middleware', []);

        if (($_ENV['DB_CONNECTION'] ?? getenv('DB_CONNECTION')) === 'sqlsrv') {
            foreach (SqlServerQualificationTls::laravelConfiguration() as $option => $value) {
                $app['config']->set("database.connections.sqlsrv.{$option}", $value);
            }
        }
    }

    protected function defineDatabaseMigrations(): void
    {
        artisan($this, 'migrate:fresh');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-08-12T12:00:15Z');
        Waterline::auth(static fn (): bool => true);
        $this->client = new FakeRemoteClient();
        $this->app->instance(RemoteBackend::class, new RemoteBackend($this->client));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function testOlderSdkExplicitBudgetIsRefusedBeforeAnyRemoteRequest(): void
    {
        foreach ((new \ReflectionMethod(Client::class, '__construct'))->getParameters() as $parameter) {
            if ($parameter->getName() === 'requestTimeoutSeconds') {
                $this->markTestSkipped('Legacy optional SDK control.');
            }
        }
        config()->set('waterline.service.request_timeout_seconds', 0.2);
        $this->app->forgetInstance(RemoteBackend::class);
        $this->app->scoped(RemoteBackend::class, static fn () => RemoteBackend::fromConfig());
        $this->getJson('/waterline/api/flows/running')->assertStatus(501)
            ->assertJsonPath('reason', 'backend_capability_unavailable')
            ->assertJsonPath('capability', 'control_request_timeout');
    }

    public function testWorkflowListAndSelectedRunUseTheSharedWaterlineContract(): void
    {
        $this->getJson('/waterline/api/flows/running')
            ->assertOk()
            ->assertJsonPath('data.0.instance_id', 'order-1')
            ->assertJsonPath('data.0.run_id', 'run-1')
            ->assertJsonPath('data.0.engine_source', 'service')
            ->assertJsonPath('operator_scope.namespace', 'orders')
            ->assertJsonPath('backend.transport', 'durable-workflow/sdk');

        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('instance_id', 'order-1')
            ->assertJsonPath('selected_run_id', 'run-1')
            ->assertJsonPath('timeline.0.event_type', 'WorkflowStarted')
            ->assertJsonPath('timeline.0.type', 'WorkflowStarted')
            ->assertJsonPath('timeline.0.recorded_at', '2026-07-22T12:00:00Z')
            ->assertJsonPath('timeline.0.id', 'run-1:history:1')
            ->assertJsonPath('run_navigation.0.is_selected_run', true)
            ->assertJsonPath('actionability.actions.query.allowed', true)
            ->assertJsonPath('actionability.actions.signal.allowed', false)
            ->assertJsonPath('actionability.actions.signal.reason', 'waterline_read_only')
            ->assertJsonPath('workflow_streams_mode', 'service')
            ->assertJsonPath('workflow_streams.0.stream_name', 'receipts')
            ->assertJsonPath('workflow_streams.0.status', 'errored')
            ->assertJsonPath('workflow_streams.0.last_offset', 4)
            ->assertJsonPath('workflow_streams.0.pending_items', 2)
            ->assertJsonPath('workflow_streams.0.error_reason', 'producer_failed')
            ->assertJsonPath('workflow_streams.0.supports_inbound_workflow_messaging', false)
            ->assertJsonPath('workflow_streams_state', 'available')
            ->assertJsonPath('workflow_streams_available', true)
            ->assertJsonPath('workflow_streams_unavailable_reason', null)
            ->assertJsonPath('backend.capabilities.workflow_streams', true)
            ->assertJsonPath('read_only', true);
    }

    public function testServiceDetailDisplaysOnlyTheHostsConfiguredApplicationContext(): void
    {
        config()->set('waterline.observability.workflow_types', [
            'orders.process' => [
                'classification' => 'business_operation',
                'fields' => ['order' => ['source' => 'search_attributes', 'key' => 'order']],
                'links' => ['order' => ['url' => 'https://app.example/orders/{order}']],
            ],
        ]);
        $this->client->workflowDescription = [
            'workflow_id' => 'order-1', 'run_id' => 'run-1', 'workflow_type' => 'orders.process',
            'status' => 'running', 'namespace' => 'orders',
            'search_attributes' => ['order' => '42/receipt', 'secret' => 'private'],
        ];
        $response = $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('workflow_classification', 'business_operation')
            ->assertJsonPath('application_context.state', 'configured')
            ->assertJsonPath('application_context.fields.0.value', '42/receipt')
            ->assertJsonPath('application_context.links.0.url', 'https://app.example/orders/42%2Freceipt')
            ->assertJsonCount(1, 'application_context.fields');
        self::assertStringNotContainsString('private', json_encode($response->json('application_context')));
    }

    public function testServiceWithoutWaitProjectionsReportsUnavailableInsteadOfAnEmptyKnownWaitSet(): void
    {
        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('current_waits_state', 'unavailable')
            ->assertJsonCount(0, 'current_waits');
    }

    public function testSelectedRunPresentsOnlyConfirmedWorkerSlotFindings(): void
    {
        $this->client->diagnostics = [
            'findings' => [
                ['code' => 'no_active_pollers', 'message' => 'Another diagnostic'],
                ['code' => 'eligible_worker_slots_busy', 'task_kind' => 'workflow',
                    'task_type' => 'orders.process', 'task_queue' => 'orders-ready', 'eligible_worker_count' => 2],
                ['code' => 'eligible_worker_slots_busy', 'task_kind' => 'activity',
                    'task_type' => 'Ship', 'task_queue' => 'shipping', 'eligible_worker_count' => null],
            ],
        ];

        $path = '/waterline/api/instances/order-1/runs/run-1?observation=complete';
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'run_diagnostics')
            ->assertJsonPath('run_diagnostics.0.code', 'eligible_worker_slots_busy')
            ->assertJsonPath('run_diagnostics.0.summary', 'All eligible workers on queue orders-ready reported zero free workflow slots.')
            ->assertJsonPath('run_diagnostics.0.evidence_summary', ['Task type orders.process', 'Eligible workers 2']);

        $this->client->diagnostics = ['task_queue' => ['stats' => ['approximate_backlog_count' => 8]]];
        $this->getJson($path)->assertOk()->assertJsonMissingPath('run_diagnostics');
    }

    public function testServiceSummaryPreservesRunTimingWithoutAssigningItToUnrelatedActivities(): void
    {
        Carbon::setTestNow('2026-10-06T15:00:00Z');
        $this->client->diagnostics = [
            'execution' => [
                'is_terminal' => false, 'wait_kind' => 'activity', 'wait_reason' => 'Waiting for activities.',
                'next_scheduled_event' => [
                    'task_id' => 'retry-task', 'task_type' => 'activity', 'task_status' => 'ready',
                    'available_at' => '2026-10-06T18:00:00Z',
                ],
            ],
            'pending_activities' => [
                ['activity_execution_id' => 'import', 'activity_type' => 'Import', 'status' => 'pending',
                    'attempt_count' => 2, 'schedule_to_close_deadline_at' => '2026-10-07T15:00:00Z'],
                ['activity_execution_id' => 'ship', 'activity_type' => 'Ship', 'status' => 'running',
                    'attempt_count' => 1, 'close_deadline_at' => '2026-10-06T14:59:00Z',
                    'current_attempt' => ['attempt_number' => 1]],
            ],
        ];
        $this->client->activities = [['id' => 'import', 'retry_policy' => ['max_attempts' => 5]]];

        try {
            $this->getJson('/waterline/api/instances/order-1/runs/run-1')
                ->assertOk()
                ->assertJsonPath('current_waits_state', 'partial')
                ->assertJsonPath('current_waits_count', null)
                ->assertJsonPath('current_waits_returned_count', 3)
                ->assertJsonPath('current_waits.0.state', 'planned')
                ->assertJsonPath('current_waits.0.next_scheduled_resume_at', '2026-10-06T18:00:00+00:00')
                ->assertJsonPath('current_waits.0.dependency_id', null)
                ->assertJsonPath('current_waits.1.dependency_id', 'import')
                ->assertJsonPath('current_waits.1.next_scheduled_resume_at', null)
                ->assertJsonPath('current_waits.1.state', 'resume_time_unknown')
                ->assertJsonPath('current_waits.1.attempt_number', 2)
                ->assertJsonPath('current_waits.1.attempt_limit', 5)
                ->assertJsonPath('current_waits.2.state', 'deadline_elapsed');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function testServiceTimerFireTimeIsNotAnExpiredDeadlineAndLeasedTasksDoNotPromiseAResume(): void
    {
        Carbon::setTestNow('2026-10-06T15:00:00Z');
        $this->client->diagnostics = ['execution' => [
            'wait_kind' => 'timer', 'next_scheduled_event' => [
                'task_status' => 'ready', 'available_at' => '2026-10-06T14:59:00Z',
                'wait_deadline_at' => '2026-10-06T14:59:00Z',
            ],
        ]];
        try {
            $this->getJson('/waterline/api/instances/order-1/runs/run-1')
                ->assertOk()
                ->assertJsonPath('current_waits.0.state', 'eligible')
                ->assertJsonPath('current_waits.0.deadline_at', null);
            $this->client->diagnostics['execution']['next_scheduled_event']['task_status'] = 'leased';
            $this->getJson('/waterline/api/instances/order-1/runs/run-1')
                ->assertOk()
                ->assertJsonPath('current_waits.0.state', 'resume_time_unknown')
                ->assertJsonPath('current_waits.0.next_scheduled_resume_at', null);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function testServicePrunedWaitsAreExplicitAndLargeDiagnosticInputsStayBounded(): void
    {
        $this->client->diagnostics = [
            'execution' => ['wait_kind' => 'signal'],
            'pending_activities' => array_map(static fn (int $id): array => [
                'activity_execution_id' => 'import-'.$id, 'activity_type' => 'Import', 'status' => 'pending',
            ], range(1, 60)),
        ];
        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonCount(50, 'current_waits')
            ->assertJsonPath('current_waits_truncated', true)
            ->assertJsonPath('current_waits_count', null);

        $this->client->diagnostics['details_pruned_at'] = '2026-10-01T00:00:00Z';
        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('current_waits_state', 'pruned')
            ->assertJsonCount(0, 'current_waits');
    }

    public function testSelectedRunPreservesTheServersCanonicalCancellationCascade(): void
    {
        $view = [
            'schema' => 'durable-workflow.cancellation-cascade/v1',
            'selected_run_id' => 'run-1',
            'root' => ['root_request_id' => 'root-request', 'cleanup_deadline_at' => '2026-10-02T00:00:30Z'],
            'runs' => [['run_id' => 'run-1', 'lifecycle' => 'cleaning_up', 'cleanup_recovery' => [
                ['history_event_id' => 17, 'attempt' => ['callback_stop_state' => 'unknown']],
            ]]],
            'edges' => [], 'inspection_complete' => false, 'truncated' => false,
            'findings' => [['code' => 'related_run_unavailable', 'run_id' => 'run-1', 'message' => 'A related run is unavailable.']],
        ];
        $this->client->diagnostics = ['cancellation_cascade_supported' => true, 'cancellation_cascade' => $view];
        $response = $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()->assertJsonPath('selected_run_id', 'run-1')
            ->assertJsonPath('cancellation_cascade_supported', true)
            ->assertJsonPath('cancellation_cascade', $view);
        $this->assertSame($view, $response->json('cancellation_cascade'));
        $this->assertSame($view, $this->client->diagnostics['cancellation_cascade']);
    }

    public function testSelectedRunRetainsTheServersExplicitUnsupportedCancellationDiagnostic(): void
    {
        $this->client->diagnostics = ['cancellation_cascade_supported' => false, 'cancellation_cascade' => null];
        $this->getJson('/waterline/api/instances/order-1/runs/run-1')->assertOk()
            ->assertJsonPath('cancellation_cascade_supported', false)->assertJsonPath('cancellation_cascade', null);
    }

    public function testServiceHistoryAddsDisplayFieldsWithoutChangingTheServerEvent(): void
    {
        $types = ['StartAccepted', 'WorkflowStarted', 'ActivityScheduled', 'ActivityStarted',
            'ActivityHeartbeatRecorded', 'ActivityCompleted', 'WorkflowCompleted'];
        $events = [];
        foreach ($types as $index => $type) {
            $events[] = [
                'sequence' => $index + 1,
                'event_type' => $type,
                'timestamp' => '2026-07-22T12:00:0'.$index.'Z',
                'principal' => ['type' => 'sdk', 'id' => 'worker-1'],
                'payload' => ['note' => '<untrusted payload>', 'sequence' => 99],
            ];
        }
        $this->client->history = ['events' => $events, 'next_page_token' => null];

        $response = $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('timeline_returned_count', 7);

        foreach ($events as $index => $event) {
            $response->assertJsonPath("timeline.$index.id", 'run-1:history:'.$event['sequence'])
                ->assertJsonPath("timeline.$index.type", $event['event_type'])
                ->assertJsonPath("timeline.$index.recorded_at", $event['timestamp']);
            foreach ($event as $key => $value) {
                $response->assertJsonPath("timeline.$index.$key", $value);
            }
        }

        $this->assertSame($events, $this->client->history['events']);
    }

    public function testServiceHistoryRetainsItsOpaqueCursorAndDoesNotInventATotal(): void
    {
        $events = [['sequence' => 1, 'event_type' => 'WorkflowStarted', 'payload' => []]];
        $this->client->historyPages = [
            '' => ['events' => $events, 'next_page_token' => 'opaque+/cursor='],
            'opaque+/cursor=' => ['events' => [
                ['sequence' => 2, 'event_type' => 'WorkflowCompleted', 'payload' => []],
            ], 'next_page_token' => null],
        ];

        $this->getJson('/waterline/api/instances/order-1/runs/run-1?history_limit=25')
            ->assertOk()->assertJsonPath('history_next_page_token', 'opaque+/cursor=')
            ->assertJsonPath('timeline_total_count', null)->assertJsonPath('history_event_count', null)
            ->assertJsonPath('timeline_returned_count', 1)->assertJsonPath('timeline_truncated', true)
            ->assertJsonPath('history_window_from_start', true)->assertJsonPath('history_start_page_token', null)
            ->assertJsonPath('timeline_window_direction', 'forward');

        $this->getJson('/waterline/api/instances/order-1/runs/run-1?history_limit=25&history_page_token='.rawurlencode('opaque+/cursor='))
            ->assertOk()->assertJsonPath('history_page_token', 'opaque+/cursor=')
            ->assertJsonPath('history_next_page_token', null)->assertJsonPath('timeline_total_count', null)
            ->assertJsonPath('history_window_from_start', false)->assertJsonPath('history_start_page_token', 'opaque+/cursor=')
            ->assertJsonPath('timeline.0.sequence', 2)->assertJsonPath('timeline_truncated', false);

        $calls = collect($this->client->calls)->where('method', 'workflowHistory')->values()->all();
        $this->assertCount(2, $calls);
        $this->assertSame(['workflowId' => 'order-1', 'runId' => 'run-1', 'pageSize' => 25, 'nextPageToken' => null], $calls[0]['arguments']);
        $this->assertSame(['workflowId' => 'order-1', 'runId' => 'run-1', 'pageSize' => 25, 'nextPageToken' => 'opaque+/cursor='], $calls[1]['arguments']);
        $this->assertSame($events, $this->client->historyPages['']['events']);
    }

    public function testRollingListReplaysOneFrozenWindowAndMovesItOnTheNextRequest(): void
    {
        $this->client->listPageCount = 3;
        $this->client->listCallWallClockSeconds = 1;
        $query = 'page=3&started_time=rolling&started_within_seconds=86400';
        $this->getJson('/waterline/api/flows/running?'.$query)->assertOk()
            ->assertJsonPath('time_windows.started_time.from', '2026-08-11T12:00:15.000000Z');
        $calls = collect($this->client->calls)->where('method', 'listWorkflows')->values();
        $this->assertCount(3, $calls);
        $expected = 'StartTime >= "2026-08-11T12:00:15.000000Z" AND StartTime < "2026-08-12T12:00:15.000000Z"';
        foreach ($calls as $call) {
            $this->assertSame($expected, $call['arguments']['query']);
            $this->assertSame(50, $call['arguments']['pageSize']);
        }
        Carbon::setTestNow('2026-08-13T12:00:15Z');
        $this->getJson('/waterline/api/flows/running?'.$query)->assertOk()
            ->assertJsonPath('time_windows.started_time.from', '2026-08-12T12:00:15.000000Z');
        $latest = collect($this->client->calls)->where('method', 'listWorkflows')->values()->slice(3);
        foreach ($latest as $call) {
            $this->assertSame('StartTime >= "2026-08-12T12:00:15.000000Z" AND StartTime < "2026-08-13T12:00:15.000000Z"', $call['arguments']['query']);
        }
    }

    public function testTimeWindowDoesNotSilentlyReplaceAFreeFormServiceQuery(): void
    {
        $this->getJson('/waterline/api/flows/running?started_time=rolling&started_within_seconds=86400&query=WorkflowId%20%3D%20%22one%22')
            ->assertUnprocessable()->assertJsonValidationErrors('query');
        $this->assertCount(0, collect($this->client->calls)->where('method', 'listWorkflows'));
    }

    public function testClassificationListsUseTheBackendVisibilityQueryWithoutPostFiltering(): void
    {
        config()->set('waterline.observability.workflow_types', [
            'orders.process' => ['classification' => 'business_operation'],
            'orders.retry' => ['classification' => 'business_operation'],
            'orders.maintenance' => ['classification' => 'maintenance'],
        ]);
        $this->getJson('/waterline/api/flows/running?classification=business_operation')
            ->assertOk()->assertJsonPath('classification_scope.workflow_types', ['orders.process', 'orders.retry'])
            ->assertJsonPath('classification_scope.available', true)
            ->assertJsonPath('operator_scope.namespace', 'orders');
        $calls = collect($this->client->calls)->where('method', 'listWorkflows')->values();
        $this->assertCount(1, $calls);
        $this->assertSame('WorkflowType IN ("orders.process", "orders.retry")', $calls[0]['arguments']['query']);
        $this->assertSame('running', $calls[0]['arguments']['status']);
        $this->getJson('/waterline/api/flows/running?classification=not_configured')
            ->assertUnprocessable()->assertJsonValidationErrors('classification');
        $this->assertCount(1, collect($this->client->calls)->where('method', 'listWorkflows'));
    }

    public function testServiceListConjoinsTypedQueryBeforePaginationAndRefusesUncomposableInput(): void
    {
        config()->set('waterline.observability.workflow_types', [
            'orders.process' => ['classification' => 'business_operation'],
        ]);
        $query = 'Amount > 1000 OR Region IN ("EU OR NA", "US")';
        $filters = ['classification' => 'business_operation', 'queue' => 'priority', 'query' => $query];
        $list = '/waterline/api/flows/running?';
        $this->getJson($list.http_build_query($filters))
            ->assertOk()->assertJsonPath('visibility_filters.applied.query', $query);

        $scope = ' AND TaskQueue = "priority" AND WorkflowType IN ("orders.process")';
        $calls = collect($this->client->calls)->where('method', 'listWorkflows')->values();
        $this->assertCount(1, $calls);
        $this->assertSame('Amount > 1000'.$scope.' OR Region IN ("EU OR NA", "US")'.$scope, $calls[0]['arguments']['query']);

        foreach (['phone-order', 'Amount > 1000 OR', 'Region = "US'] as $invalid) {
            $this->getJson($list.http_build_query(array_replace($filters, ['query' => $invalid])))
                ->assertUnprocessable()->assertJsonValidationErrors('query');
        }
        $this->assertCount(1, collect($this->client->calls)->where('method', 'listWorkflows'));
    }

    public function testServiceHistoryRequestsRemainBoundedForEveryDetailRoute(): void
    {
        foreach ([
            '/waterline/api/instances/order-1/runs/run-1?history_limit=50000' => 1000,
            '/waterline/api/instances/order-1?history_limit=all' => 200,
            '/waterline/api/flows/order-1?history_limit=-10' => 1,
        ] as $url => $expectedSize) {
            $this->getJson($url)->assertOk()->assertJsonPath('timeline_window_limit', $expectedSize);
            $call = collect($this->client->calls)->last(static fn (array $call): bool => $call['method'] === 'workflowHistory');
            $this->assertSame($expectedSize, $call['arguments']['pageSize']);
        }
    }

    public function testInvalidHistoryCursorsAreRejectedBeforeAnyRemoteRead(): void
    {
        $this->getJson('/waterline/api/instances/order-1/runs/run-1?history_page_token[]=bad')
            ->assertUnprocessable()->assertJsonValidationErrors('history_page_token');
        $this->getJson('/waterline/api/instances/order-1/runs/run-1?history_page_token='.str_repeat('x', 4097))
            ->assertUnprocessable()->assertJsonValidationErrors('history_page_token');
        $this->assertSame([], $this->client->calls);
    }

    public function testHistoryPaginationUsesTheInstalledPublishedSdkAndNamespace(): void
    {
        $transport = new class implements Transport
        {
            /** @var list<array<string, mixed>> */
            public array $requests = [];

            public function send(string $method, string $uri, array $headers, ?array $body = null): ?array
            {
                $this->requests[] = compact('method', 'uri', 'headers', 'body');
                $path = parse_url($uri, PHP_URL_PATH);
                if (str_ends_with($path, '/history')) {
                    return ['events' => [['sequence' => 201, 'event_type' => 'SignalReceived', 'payload' => []]], 'next_page_token' => 'next-cursor'];
                }
                if (str_ends_with($path, '/runs')) {
                    return ['runs' => []];
                }

                return [
                    'workflow_id' => 'order-1', 'run_id' => 'run-1', 'workflow_type' => 'orders.process',
                    'task_queue' => 'orders', 'namespace' => 'orders', 'status' => 'running', 'streams' => [],
                ];
            }
        };
        $this->app->instance(RemoteBackend::class, new RemoteBackend(new Client(
            'https://server.example', namespace: 'orders', transport: $transport, controlToken: 'secret',
        )));

        $this->getJson('/waterline/api/instances/order-1/runs/run-1?history_limit=200&history_page_token='.rawurlencode('opaque+/cursor='))
            ->assertOk()->assertJsonPath('history_next_page_token', 'next-cursor')
            ->assertJsonPath('timeline.0.sequence', 201)->assertJsonPath('timeline_total_count', null);

        $historyRequests = array_values(array_filter($transport->requests, static fn (array $request): bool => str_contains($request['uri'], '/history?')));
        $this->assertCount(1, $historyRequests);
        parse_str(parse_url($historyRequests[0]['uri'], PHP_URL_QUERY), $query);
        $this->assertSame(['page_size' => '200', 'next_page_token' => 'opaque+/cursor='], $query);
        $this->assertSame('orders', $historyRequests[0]['headers']['X-Namespace']);
        $this->assertStringEndsWith('/workflows/order-1/runs/run-1/history', parse_url($historyRequests[0]['uri'], PHP_URL_PATH));
    }

    public function testCompleteServiceRunShowsProtectedPayloadsWithTheObservationSdk(): void
    {
        if (! method_exists(Client::class, 'describeWorkflowForObservation')) {
            $this->markTestSkipped('Requires a PHP SDK with payload protection previews.');
        }

        $transport = new class implements Transport
        {
            public function send(string $method, string $uri, array $headers, ?array $body = null): ?array
            {
                $path = parse_url($uri, PHP_URL_PATH);
                if (str_ends_with($path, '/history')) {
                    return ['events' => []];
                }
                if (str_ends_with($path, '/runs')) {
                    return ['runs' => []];
                }
                if (! str_ends_with($path, '/runs/run-1')) {
                    return [];
                }
                $protected = ['codec' => 'avro', 'blob' => base64_encode("\xC3\x01\x0B\xA7\x0C\x3F\xD6\xC3\x11\xCA" . 'opaque')];

                return [
                    'workflow_id' => 'order-1', 'run_id' => 'run-1', 'workflow_type' => 'orders.process',
                    'namespace' => 'orders', 'status' => 'completed',
                    'input_envelope' => $protected, 'output_envelope' => $protected,
                ];
            }
        };
        $this->app->instance(RemoteBackend::class, new RemoteBackend(new Client(
            'https://server.example', namespace: 'orders', transport: $transport,
        )));

        $this->getJson('/waterline/api/instances/order-1/runs/run-1?observation=complete')
            ->assertOk()->assertJsonPath('selected_run_id', 'run-1')
            ->assertJsonPath('arguments.$type', 'protected')->assertJsonPath('arguments.version', 1)
            ->assertJsonPath('output.$type', 'protected')->assertJsonPath('output.version', 1)
            ->assertJsonMissingPath('input_envelope')->assertJsonMissingPath('output_envelope');
    }

    public function testServiceRunOpensWithoutTheValuesThatTheServerLeavesOut(): void
    {
        $transport = new class implements Transport
        {
            public function send(string $method, string $uri, array $headers, ?array $body = null): ?array
            {
                $path = parse_url($uri, PHP_URL_PATH);
                if (str_ends_with($path, '/history')) {
                    return ['events' => []];
                }
                if (str_ends_with($path, '/runs')) {
                    return ['runs' => []];
                }
                if (! str_ends_with($path, '/runs/run-1')) {
                    return [];
                }
                $deep = 'end';
                for ($level = 0; $level < 600; $level++) {
                    $deep = [$deep];
                }

                return [
                    'workflow_id' => 'order-1', 'run_id' => 'run-1', 'workflow_type' => 'orders.process',
                    'namespace' => 'orders', 'status' => 'completed', 'input' => null, 'output' => null,
                    'input_envelope' => ['codec' => 'avro', 'blob' => (new AvroPayloadCodec)->encode($deep)],
                    'output_envelope' => ['codec' => 'avro', 'blob' => (new AvroPayloadCodec)->encode('short')],
                    'payload_previews' => ['input_omitted' => true, 'output_omitted' => false],
                ];
            }
        };
        $this->app->instance(RemoteBackend::class, new RemoteBackend(new Client(
            'https://server.example', namespace: 'orders', transport: $transport,
        )));

        $this->getJson('/waterline/api/instances/order-1/runs/run-1?observation=complete')
            ->assertOk()->assertJsonPath('arguments', null)
            ->assertJsonPath('payload_previews.input_omitted', true)
            ->assertJsonPath('output', 'short');
    }

    public function testServiceRunShowsReusedAndFreshActivitiesFromTheActivityContract(): void
    {
        $this->client->activities = [
            [
                'id' => 'activity-reused',
                'type' => 'orders.price',
                'status' => 'completed',
                'history_authority' => 'typed_history',
                'reused_from_run_id' => 'run-source',
                'reused_activity_execution_id' => 'activity-source',
            ],
            [
                'id' => 'activity-fresh',
                'type' => 'orders.charge',
                'status' => 'completed',
                'history_authority' => 'typed_history',
                'reused_from_run_id' => null,
            ],
        ];

        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonCount(2, 'activities')
            ->assertJsonPath('activities.0.reused_from_run_id', 'run-source')
            ->assertJsonPath('activities.0.reused_activity_execution_id', 'activity-source')
            ->assertJsonPath('activities.1.reused_from_run_id', null);

        $this->assertTrue(collect($this->client->calls)->contains(
            static fn (array $call): bool => $call['method'] === 'workflowActivities'
                && $call['arguments']['workflowId'] === 'order-1'
                && $call['arguments']['runId'] === 'run-1',
        ));
    }

    public function testServiceRunToleratesAnOlderServerWithoutTheActivityRoute(): void
    {
        $this->client->failures['workflowActivities'] = new ServerException(
            'The requested route could not be found.',
            404,
            'route_not_found',
        );

        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('activities', [])
            ->assertJsonPath('timeline.0.event_type', 'WorkflowStarted');
    }

    public function testServiceRunShowsWhenTheRuntimeTruncatesActivities(): void
    {
        $this->client->activitiesTruncated = true;

        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('activities', [])
            ->assertJsonPath('activities_truncated', true)
            ->assertJsonPath('timeline.0.event_type', 'WorkflowStarted');
    }

    public function testServiceRunPreservesActivityRouteAuthorizationFailure(): void
    {
        $this->client->failures['workflowActivities'] = new ServerException(
            'Not authorized.',
            403,
            'authorization_failed',
        );

        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertForbidden()
            ->assertJsonPath('reason', 'authorization_failed');
    }

    public function testServiceHistoryPreservesAlreadyPresentedFieldsAndUnknownEvents(): void
    {
        $this->client->history = ['history_events' => [
            null,
            ['id' => 'durable-event', 'sequence' => 8, 'type' => 'FutureEvent',
                'recorded_at' => '2026-07-22T12:00:08Z', 'summary' => 'Preserve summary'],
        ]];

        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('timeline_returned_count', 1)
            ->assertJsonPath('timeline.0.id', 'durable-event')
            ->assertJsonPath('timeline.0.type', 'FutureEvent')
            ->assertJsonPath('timeline.0.summary', 'Preserve summary')
            ->assertJsonPath('timeline.0.recorded_at', '2026-07-22T12:00:08Z');
    }

    public function testSelectedRunPreservesDetailWhenTheRemoteWorkflowStreamsRouteIsUnsupported(): void
    {
        $this->client->failures['listWorkflowStreams'] = new ServerException(
            'The requested route could not be found.',
            404,
            'not_found',
        );

        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('instance_id', 'order-1')
            ->assertJsonPath('selected_run_id', 'run-1')
            ->assertJsonPath('status', 'running')
            ->assertJsonPath('timeline.0.event_type', 'WorkflowStarted')
            ->assertJsonPath('run_navigation.0.is_selected_run', true)
            ->assertJsonPath('tasks.0.id', 'task-1')
            ->assertJsonPath('workflow_streams', [])
            ->assertJsonPath('workflow_streams_mode', 'service')
            ->assertJsonPath('workflow_streams_state', 'unavailable')
            ->assertJsonPath('workflow_streams_available', false)
            ->assertJsonPath('workflow_streams_unavailable_reason', 'workflow_streams_route_unsupported')
            ->assertJsonPath('backend.capabilities.workflow_streams', false);
    }

    public function testSelectedRunDistinguishesSupportedEmptyWorkflowStreams(): void
    {
        $this->client->workflowStreams = [];

        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('workflow_streams', [])
            ->assertJsonPath('workflow_streams_mode', 'service')
            ->assertJsonPath('workflow_streams_state', 'available')
            ->assertJsonPath('workflow_streams_available', true)
            ->assertJsonPath('workflow_streams_unavailable_reason', null)
            ->assertJsonPath('backend.capabilities.workflow_streams', true);
    }

    public function testSelectedRunPreservesWorkflowStreamsAuthorizationFailures(): void
    {
        $this->client->failures['listWorkflowStreams'] = new ServerException(
            'The server token is not authorized to inspect Workflow Streams.',
            403,
            'authorization_failed',
            ['required_role' => 'operator'],
        );

        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertForbidden()
            ->assertJsonPath('error', 'remote_authorization_failed')
            ->assertJsonPath('reason', 'authorization_failed')
            ->assertJsonPath('remote_details.required_role', 'operator');
    }

    public function testSelectedRunPreservesWorkflowStreamsNamespaceFailures(): void
    {
        $this->client->failures['listWorkflowStreams'] = new ServerException(
            "Namespace 'orders' does not exist.",
            404,
            'namespace_not_found',
            ['namespace' => 'orders'],
        );

        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertNotFound()
            ->assertJsonPath('reason', 'namespace_not_found')
            ->assertJsonPath('remote_details.namespace', 'orders');
    }

    public function testSelectedRunPreservesWorkflowStreamsTransportFailures(): void
    {
        $this->client->failures['listWorkflowStreams'] = new TransportException('Connection reset.');

        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertStatus(502)
            ->assertJsonPath('error', 'remote_transport_failure')
            ->assertJsonPath('remote_status', 502);
    }

    public function testBoundedDashboardAndCapabilityChecksShareOneReadWithoutTheFullAudit(): void
    {
        config()->set('waterline.capacity_evidence.allowed_window_seconds', [300]);
        config()->set('waterline.capacity_evidence.default_window_seconds', 300);
        $response = ['namespace' => 'orders', 'dashboard' => [
            'flows' => 17,
            'operator_metrics' => [
                'history_audit_evaluation' => 'not_requested',
                'projections' => ['run_waits' => ['needs_rebuild' => null]],
                'capacity_evidence' => $this->serverCapacityEvidence([
                    300 => $this->serverCapacityWindow(300, 12, 8),
                ]),
            ],
        ]];
        $client = new class($response)
        {
            public array $calls = [];

            public function __construct(private readonly array $response) {}

            public function boundedOperatorDashboard(): array
            {
                $this->calls[] = 'bounded';

                return $this->response;
            }

            public function operatorDashboard(): array
            {
                $this->calls[] = 'full_dashboard';
                throw new \LogicException('A bounded dashboard must not fetch the full audit.');
            }

            public function operatorMetrics(): array
            {
                $this->calls[] = 'full_metrics';
                throw new \LogicException('Capability discovery must not fetch the full audit.');
            }
        };
        $backend = new RemoteBackend($client);
        $this->app->instance(RemoteBackend::class, $backend);

        $this->getJson('/waterline/api/stats')
            ->assertOk()
            ->assertJsonPath('flows', 17)
            ->assertJsonPath('operator_metrics.projections.run_waits.needs_rebuild', null)
            ->assertJsonPath('backend.capabilities.bounded_dashboard_summary', true)
            ->assertJsonPath('backend.capabilities.capacity_evidence', true);
        $this->assertTrue($backend->capabilities()['capacity_evidence']);
        $this->assertSame(['bounded'], $client->calls);
    }

    public function testClassificationUsesExactRemoteTypesAndSharesTheBoundedResponse(): void
    {
        config()->set('waterline.observability.workflow_types', [
            'orders.import' => ['classification' => 'business_operation'],
            'invoices.send' => ['classification' => 'business_operation'],
            'maintenance.scan' => ['classification' => 'maintenance'],
        ]);
        $client = new class
        {
            public array $calls = [];

            public function workflowTypeOperatorDashboard(array $types): array
            {
                $this->calls[] = $types;

                return ['namespace' => 'orders', 'dashboard' => [
                    'flows' => 3,
                    'workflow_scope' => ['namespace' => 'orders', 'workflow_types' => $types],
                    'time_windows' => ['total_runs' => 'all_retained_runs', 'generated_at' => '2026-10-06T12:00:00Z'],
                    'operator_metrics' => ['history_audit_evaluation' => 'not_requested'],
                ]];
            }

            public function operatorMetrics(): array
            {
                throw new \LogicException('Classification capability checks must reuse the bounded response.');
            }
        };
        $this->app->instance(RemoteBackend::class, new RemoteBackend($client));

        $this->getJson('/waterline/api/stats?classification=business_operation')
            ->assertOk()
            ->assertJsonPath('flows', 3)
            ->assertJsonPath('classification_scope.classification', 'business_operation')
            ->assertJsonPath('classification_scope.available', true)
            ->assertJsonPath('operator_scope.namespace', 'orders')
            ->assertJsonPath('time_windows.total_runs', 'all_retained_runs');
        $this->assertSame([['invoices.send', 'orders.import']], $client->calls);
    }

    public function testOlderSdkRefusesClassificationInsteadOfShowingUnfilteredCounts(): void
    {
        config()->set('waterline.observability.workflow_types', [
            'orders.import' => ['classification' => 'business_operation'],
        ]);

        $this->getJson('/waterline/api/stats?classification=business_operation')
            ->assertStatus(501)
            ->assertJsonPath('reason', 'backend_capability_unavailable')
            ->assertJsonPath('capability', 'workflow_type_dashboard')
            ->assertJsonPath('required_sdk_method', 'workflowTypeOperatorDashboard');
    }

    public function testBackendMustConfirmTheSelectedTypesBeforeFilteredCountsAreDisplayed(): void
    {
        config()->set('waterline.observability.workflow_types', [
            'orders.import' => ['classification' => 'business_operation'],
        ]);
        $client = new class
        {
            public int $calls = 0;

            public function workflowTypeOperatorDashboard(array $types): array
            {
                ++$this->calls;

                return ['namespace' => 'orders', 'dashboard' => [
                    'flows' => 501,
                    'operator_metrics' => ['history_audit_evaluation' => 'not_requested'],
                ]];
            }
        };
        $this->app->instance(RemoteBackend::class, new RemoteBackend($client));

        $this->getJson('/waterline/api/stats?classification=business_operation')
            ->assertStatus(501)
            ->assertJsonPath('capability', 'workflow_type_dashboard');
        $this->assertSame(1, $client->calls);
    }

    public function testMissingBoundedRouteFallsBackOnceAndDoesNotClaimBoundedReads(): void
    {
        $client = new class
        {
            public array $calls = [];

            public function boundedOperatorDashboard(): array
            {
                $this->calls[] = 'bounded';
                throw new ServerException('Not found', 404, 'not_found');
            }

            public function operatorDashboard(): array
            {
                $this->calls[] = 'full_dashboard';

                return ['dashboard' => ['flows' => 1]];
            }

            public function operatorMetrics(): array
            {
                $this->calls[] = 'full_metrics';

                return ['operator_metrics' => []];
            }
        };
        $backend = new RemoteBackend($client);

        $this->assertSame(1, $backend->operatorDashboard()['dashboard']['flows']);
        $this->assertFalse($backend->capabilities()['bounded_dashboard_summary']);
        $this->assertSame(['bounded', 'full_dashboard', 'full_metrics'], $client->calls);
    }

    public function testBoundedDashboardPermissionRefusalDoesNotFetchAnotherDashboard(): void
    {
        $refusal = new ServerException('Permission denied', 403, 'authorization_failed');
        $client = new class($refusal)
        {
            public function __construct(private readonly ServerException $refusal) {}

            public function boundedOperatorDashboard(): array
            {
                throw $this->refusal;
            }

            public function operatorDashboard(): array
            {
                throw new \LogicException('An authorization refusal must not trigger a fallback.');
            }
        };

        try {
            (new RemoteBackend($client))->operatorDashboard();
            $this->fail('A permission refusal must retain its original evidence.');
        } catch (ServerException $exception) {
            $this->assertSame($refusal, $exception);
        }
    }

    public function testWorkersQueuesHealthMetricsAndSchedulesUseRemoteContracts(): void
    {
        $this->getJson('/waterline/api/v2/health')
            ->assertOk()
            ->assertJsonPath('status', 'healthy')
            ->assertJsonCount(1, 'operator_metrics.workers.registrations')
            ->assertJsonPath('operator_metrics.workers.registrations.0.worker_id', 'worker-1')
            ->assertJsonCount(1, 'operator_metrics.workers.stale_registrations')
            ->assertJsonPath('operator_metrics.workers.stale_registrations.0.worker_id', 'worker-stale')
            ->assertJsonPath('operator_metrics.workers.registration_count', 2)
            ->assertJsonPath('operator_metrics.workers.active_registration_count', 1)
            ->assertJsonPath('operator_metrics.workers.stale_registration_count', 1)
            ->assertJsonPath('queue_visibility.task_queues.0.name', 'orders');

        $this->getJson('/waterline/api/stats')
            ->assertOk()
            ->assertJsonPath('operator_metrics.runs.total', 1)
            ->assertJsonPath('flows', 1)
            ->assertJsonPath('fleet_overview.current.running', 1)
            ->assertJsonPath('engine_source.resolved', 'service');

        $this->getJson('/waterline/api/v2/schedules')
            ->assertOk()
            ->assertJsonPath('data.0.id', 'nightly-orders')
            ->assertJsonPath('data.0.workflow_type', 'orders.process');
    }

    public function testCapacityEvidenceUsesTheOfficialRemoteMetricsContractWithoutLeakingExecutionIds(): void
    {
        $this->assertCapacityDashboardAvailability(true);
    }

    public function testCapacityEvidenceFallsBackToTheOlderServerMetricsContractWithoutLeakingExecutionIds(): void
    {
        $this->assertCapacityDashboardAvailability(false);
    }

    private function assertCapacityDashboardAvailability(bool $boundedAvailable): void
    {
        config()->set('waterline.capacity_evidence.allowed_window_seconds', [300, 3600]);
        config()->set('waterline.capacity_evidence.default_window_seconds', 3600);
        config()->set('waterline.capacity_evidence.plan', [
            'version' => 'cloud-test-v1',
            'limits' => ['workflow_starts_per_second' => 1],
        ]);
        $capacityEvidence = $this->serverCapacityEvidence([
            300 => $this->serverCapacityWindow(300, 12, 8),
            3600 => $this->serverCapacityWindow(3600, 44, 21),
        ]);
        $transport = new class($capacityEvidence, $boundedAvailable) implements Transport
        {
            /** @var list<array<string, mixed>> */
            public array $requests = [];

            /** @param array<string, mixed> $capacityEvidence */
            public function __construct(private readonly array $capacityEvidence, private readonly bool $boundedAvailable)
            {
            }

            public function send(string $method, string $uri, array $headers, ?array $body = null): ?array
            {
                $this->requests[] = compact('method', 'uri', 'headers', 'body');

                if (str_ends_with($uri, '/operator-dashboard/bounded')) {
                    if (! $this->boundedAvailable) {
                        throw new ServerException('Route unavailable', 404, 'not_found');
                    }

                    return [
                        'namespace' => 'orders',
                        'dashboard' => ['operator_metrics' => [
                            'history_audit_evaluation' => 'not_requested',
                            'runs' => ['total' => 1, 'running' => 1, 'failed' => 0],
                            'capacity_evidence' => $this->capacityEvidence,
                        ]],
                    ];
                }

                return [
                    'namespace' => 'orders',
                    'operator_metrics' => [
                        'runs' => ['total' => 1, 'running' => 1, 'failed' => 0],
                        'capacity_evidence' => $this->capacityEvidence,
                    ],
                ];
            }
        };
        $sdkClient = new Client(
            'https://server.example',
            namespace: 'orders',
            transport: $transport,
            controlToken: 'secret',
        );
        $this->app->instance(RemoteBackend::class, new RemoteBackend($sdkClient));

        $response = $this->getJson('/waterline/api/v2/capacity-evidence?window_seconds=300')
            ->assertOk()
            ->assertJsonPath('schema', 'waterline.namespace_capacity_evidence')
            ->assertJsonPath('generated_at', '2026-08-12T12:00:00.000000Z')
            ->assertJsonPath('freshness.strategy', 'namespace_snapshot_cache')
            ->assertJsonPath('freshness.max_age_seconds', 30)
            ->assertJsonPath('freshness.valid_until', '2026-08-12T12:00:30.000000Z')
            ->assertJsonPath('transport', 'service')
            ->assertJsonPath('scope.namespace', 'orders')
            ->assertJsonPath('observation_window.starts_at', '2026-08-12T11:55:00.000000Z')
            ->assertJsonPath('observation_window.ends_at', '2026-08-12T12:00:00.000000Z')
            ->assertJsonPath('observation_window.duration_seconds', 300)
            ->assertJsonPath('runtime_evidence.throughput.workflow_starts.value', 12)
            ->assertJsonPath('runtime_evidence.throughput.queries.value', 8)
            ->assertJsonPath('runtime_evidence.throughput.activity_dispatches.value', 7)
            ->assertJsonPath('runtime_evidence.concurrency.open_workflows.value', 1)
            ->assertJsonPath('recommendation_input.decision_guardrails.observation_windows_available', 2)
            ->assertJsonPath('recommendation_input.decision_guardrails.sustained_windows_observed', 2)
            ->assertJsonPath('recommendation_input.observation_window.duration_seconds', 300)
            ->assertJsonPath('commercial_boundary.automatic_plan_change', false)
            ->assertJsonPath('commercial_boundary.automatic_billing_change', false)
            ->assertJsonPath('commercial_boundary.automatic_infrastructure_change', false)
            ->assertJsonPath('backend.capabilities.capacity_evidence', true);

        $encoded = json_encode($response->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('remote-workflow-id', $encoded);
        $this->assertStringNotContainsString('remote-run-id', $encoded);
        $this->assertStringNotContainsString('remote-task-id', $encoded);
        $this->assertStringNotContainsString('remote-worker-id', $encoded);

        $keys = [];
        $payload = $response->json();
        array_walk_recursive($payload, static function (mixed $_value, string|int $key) use (&$keys): void {
            $keys[] = $key;
        });
        $this->assertSame([], array_values(array_intersect(
            ['workflow_id', 'run_id', 'task_id', 'worker_id'],
            $keys,
        )));

        $this->getJson('/waterline/api/v2/capacity-evidence?window_seconds=3600')
            ->assertOk()
            ->assertJsonPath('observation_window.duration_seconds', 3600)
            ->assertJsonPath('runtime_evidence.throughput.workflow_starts.value', 44)
            ->assertJsonPath('runtime_evidence.throughput.queries.value', 21);

        $this->assertSame($boundedAvailable ? [
            'https://server.example/api/system/operator-dashboard/bounded',
        ] : [
            'https://server.example/api/system/operator-dashboard/bounded',
            'https://server.example/api/system/operator-metrics',
        ], array_column($transport->requests, 'uri'));
        $this->assertSame('GET', $transport->requests[0]['method']);
        $this->assertSame('orders', $transport->requests[0]['headers']['X-Namespace']);
    }

    public function testCapacityEvidenceRejectsExpiredServerEvidenceWithoutRestampingIt(): void
    {
        Carbon::setTestNow('2026-08-12T12:00:32Z');
        config()->set('waterline.capacity_evidence.allowed_window_seconds', [3600]);
        $this->client->capacityEvidence = $this->serverCapacityEvidence([
            3600 => $this->serverCapacityWindow(3600, 12, 8),
        ]);

        $this->getJson('/waterline/api/v2/capacity-evidence?window_seconds=3600')
            ->assertStatus(501)
            ->assertJsonPath('reason', 'capacity_evidence_contract_unavailable')
            ->assertJsonPath('contract_failure', 'capacity_evidence_expired')
            ->assertJsonPath('backend.capabilities.capacity_evidence', false)
            ->assertJsonMissingPath('generated_at')
            ->assertJsonMissingPath('freshness')
            ->assertJsonMissingPath('runtime_evidence');
    }

    public function testCapacityEvidenceRejectsFutureDatedServerEvidenceWithoutRestampingIt(): void
    {
        Carbon::setTestNow('2026-08-12T11:59:58Z');
        config()->set('waterline.capacity_evidence.allowed_window_seconds', [3600]);
        $this->client->capacityEvidence = $this->serverCapacityEvidence([
            3600 => $this->serverCapacityWindow(3600, 12, 8),
        ]);

        $this->getJson('/waterline/api/v2/capacity-evidence?window_seconds=3600')
            ->assertStatus(501)
            ->assertJsonPath('reason', 'capacity_evidence_contract_unavailable')
            ->assertJsonPath('contract_failure', 'capacity_evidence_not_yet_valid')
            ->assertJsonPath('backend.capabilities.capacity_evidence', false)
            ->assertJsonMissingPath('generated_at')
            ->assertJsonMissingPath('freshness')
            ->assertJsonMissingPath('runtime_evidence');
    }

    public function testCapacityEvidenceAcceptsInclusiveFreshnessAndClockSkewBoundaries(): void
    {
        config()->set('waterline.capacity_evidence.allowed_window_seconds', [3600]);
        $this->client->capacityEvidence = $this->serverCapacityEvidence([
            3600 => $this->serverCapacityWindow(3600, 12, 8),
        ]);

        foreach ([
            '2026-08-12T11:59:59Z',
            '2026-08-12T12:00:00Z',
            '2026-08-12T12:00:30Z',
            '2026-08-12T12:00:31Z',
        ] as $requestTime) {
            Carbon::setTestNow($requestTime);

            $this->getJson('/waterline/api/v2/capacity-evidence?window_seconds=3600')
                ->assertOk()
                ->assertJsonPath('generated_at', '2026-08-12T12:00:00.000000Z')
                ->assertJsonPath('freshness.valid_until', '2026-08-12T12:00:30.000000Z')
                ->assertJsonPath('backend.capabilities.capacity_evidence', true);
        }
    }

    public function testCapacityEvidenceFailsExplicitlyWhenTheServerContractIsMissing(): void
    {
        $this->getJson('/waterline/api/v2/capacity-evidence?window_seconds=3600')
            ->assertStatus(501)
            ->assertJsonPath('reason', 'capacity_evidence_contract_unavailable')
            ->assertJsonPath('contract_failure', 'capacity_evidence_missing')
            ->assertJsonPath('required_contract.window_seconds', 3600)
            ->assertJsonPath('backend.capabilities.capacity_evidence', false)
            ->assertJsonMissingPath('runtime_evidence');
    }

    public function testCapacityEvidenceNeverRelabelsAVersionedFixedServerWindow(): void
    {
        $this->client->capacityEvidence = $this->serverCapacityEvidence([
            300 => $this->serverCapacityWindow(300, 12, 8),
        ]);

        $this->getJson('/waterline/api/v2/capacity-evidence?window_seconds=3600')
            ->assertStatus(501)
            ->assertJsonPath('reason', 'capacity_evidence_contract_unavailable')
            ->assertJsonPath('contract_failure', 'capacity_evidence_window_unsupported')
            ->assertJsonPath('backend.capabilities.capacity_evidence', false)
            ->assertJsonMissingPath('runtime_evidence');
    }

    public function testCapacityEvidenceRejectsAnIncompleteVersionedServerContract(): void
    {
        $window = $this->serverCapacityWindow(3600, 12, 8);
        unset($window['runtime_evidence']['reliability']['failures']);
        $this->client->capacityEvidence = $this->serverCapacityEvidence([3600 => $window]);

        $this->getJson('/waterline/api/v2/capacity-evidence?window_seconds=3600')
            ->assertStatus(501)
            ->assertJsonPath('reason', 'capacity_evidence_contract_unavailable')
            ->assertJsonPath('contract_failure', 'capacity_evidence_contract_incomplete')
            ->assertJsonPath('backend.capabilities.capacity_evidence', false)
            ->assertJsonMissingPath('runtime_evidence');
    }

    public function testCapacityEvidenceRejectsAdversarialMeasurementAndSustainedMetadata(): void
    {
        $mutations = [
            static function (array &$window): void {
                $window['runtime_evidence']['throughput']['workflow_starts'] = [];
            },
            static function (array &$window): void {
                $window['runtime_evidence']['latency']['execution']['samples_ms'] = [];
            },
            static function (array &$window): void {
                $window['runtime_evidence']['growth']['history_events']['value'] = '14';
            },
            static function (array &$window): void {
                unset($window['sustained_evidence']['minimum_windows_required_for_recommendation']);
            },
        ];

        foreach ($mutations as $mutate) {
            $window = $this->serverCapacityWindow(3600, 12, 8);
            $mutate($window);
            $client = new FakeRemoteClient();
            $client->capacityEvidence = $this->serverCapacityEvidence([3600 => $window]);
            $this->app->instance(RemoteBackend::class, new RemoteBackend($client));

            $this->getJson('/waterline/api/v2/capacity-evidence?window_seconds=3600')
                ->assertStatus(501)
                ->assertJsonPath('reason', 'capacity_evidence_contract_unavailable')
                ->assertJsonPath('contract_failure', 'capacity_evidence_contract_incomplete')
                ->assertJsonPath('backend.capabilities.capacity_evidence', false)
                ->assertJsonMissingPath('runtime_evidence');
        }
    }

    public function testCapacityEvidencePreservesRemoteAuthorizationFailures(): void
    {
        $this->client->failures['operatorMetrics'] = new ServerException(
            'The server token is not authorized for operator metrics.',
            403,
            'authorization_failed',
            ['required_role' => 'admin'],
        );

        $this->getJson('/waterline/api/v2/capacity-evidence?window_seconds=3600')
            ->assertForbidden()
            ->assertJsonPath('error', 'remote_authorization_failed')
            ->assertJsonPath('reason', 'authorization_failed')
            ->assertJsonPath('remote_details.required_role', 'admin');
    }

    public function testWorkerRegistrationRostersAreDisjointForEveryFleetShape(): void
    {
        $active = [[
            'worker_id' => 'worker-active',
            'namespace' => 'orders',
            'task_queue' => 'orders',
            'status' => 'active',
            'current_leases' => 2,
        ]];
        $stale = [[
            'worker_id' => 'worker-stale',
            'namespace' => 'orders',
            'task_queue' => 'orders',
            'status' => 'stale',
            'current_leases' => 13,
        ]];
        $scenarios = [
            'active-only' => [$active, []],
            'stale-only' => [[], $stale],
            'mixed' => [$active, $stale],
        ];

        foreach ($scenarios as $name => [$activeRows, $staleRows]) {
            // The unfiltered service response contains every registration,
            // including the rows returned again by the stale-only query.
            $this->client->activeWorkerRows = array_merge($activeRows, $staleRows);
            $this->client->staleWorkerRows = $staleRows;

            $workers = $this->getJson('/waterline/api/v2/health')
                ->assertOk()
                ->json('operator_metrics.workers');

            $this->assertIsArray($workers, $name);
            $this->assertSame(
                array_column($activeRows, 'worker_id'),
                array_column($workers['registrations'] ?? [], 'worker_id'),
                $name,
            );
            $this->assertSame(
                array_column($staleRows, 'worker_id'),
                array_column($workers['stale_registrations'] ?? [], 'worker_id'),
                $name,
            );
            $this->assertSame(count($activeRows) + count($staleRows), $workers['registration_count'], $name);
            $this->assertSame(count($activeRows), $workers['active_registration_count'], $name);
            $this->assertSame(count($staleRows), $workers['stale_registration_count'], $name);
        }
    }

    public function testSavedViewsUseTheWaterlineContractWithoutLoadingTheEmbeddedEngine(): void
    {
        $this->getJson('/waterline/api/saved-views?bucket=terminated')
            ->assertOk()
            ->assertJsonPath('filter_version', 8)
            ->assertJsonPath('supported_filter_versions', [6, 7, 8])
            ->assertJsonPath('filter_definition.fields.instance_id.label', 'Instance ID')
            ->assertJsonPath('filter_definition.fields.instance_id.service_mode_available', true)
            ->assertJsonPath('filter_definition.fields.repair_state.label', 'Repair State')
            ->assertJsonPath('filter_definition.fields.repair_state.filterable', false)
            ->assertJsonPath('filter_definition.fields.repair_state.saved_view_compatible', false)
            ->assertJsonPath('filter_definition.labels.service_mode_available', false)
            ->assertJsonPath('filter_definition.search_attributes.service_mode_available', false)
            ->assertJsonPath('filter_definition.actionability.schema', 'waterline.actionability');
    }

    public function testSavedViewFiltersNarrowTheAuthoritativeRemoteWorkflowList(): void
    {
        $this->client->workflowRows = [
            [
                'workflow_id' => 'order-1',
                'run_id' => 'run-1',
                'workflow_type' => 'orders.process',
                'task_queue' => 'orders',
                'status' => 'running',
                'status_bucket' => 'running',
                'started_at' => '2026-07-22T12:00:00Z',
            ],
            [
                'workflow_id' => 'invoice-1',
                'run_id' => 'run-2',
                'workflow_type' => 'invoices.process',
                'task_queue' => 'billing',
                'status' => 'running',
                'status_bucket' => 'running',
                'started_at' => '2026-07-22T12:01:00Z',
            ],
        ];

        $created = $this->postJson('/waterline/api/saved-views', [
            'name' => 'Order workflows',
            'bucket' => 'running',
            'filters' => [
                'workflow_type' => 'orders.process',
            ],
            'shared' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('service_mode_available', true)
            ->json();

        $this->getJson('/waterline/api/flows/running?view='.$created['id'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.instance_id', 'order-1')
            ->assertJsonPath('visibility_filters.saved_view.id', $created['id'])
            ->assertJsonPath('visibility_filters.saved_view_applied', true)
            ->assertJsonPath('visibility_filters.applied.workflow_type', 'orders.process')
            ->assertJsonPath('visibility_filters.unavailable', [])
            ->assertJsonPath('visibility_filters.capability.fully_applied', true)
            ->assertJsonPath('visibility_filters.capability_warning', null);

        $listCall = collect($this->client->calls)->last(
            static fn (array $call): bool => $call['method'] === 'listWorkflows',
        );

        $this->assertSame('orders.process', $listCall['arguments']['workflowType']);
    }

    public function testServiceTaskAttentionFilterIsSentToEveryAuthoritativePage(): void
    {
        $client = new class
        {
            public array $selections = [];

            public function clusterInfo(): ClusterInfo
            {
                return ClusterInfo::fromArray(['capabilities' => ['task_attention_workflow_list' => true]]);
            }

            public function listWorkflows(?string $workflowType, ?string $status, ?string $query, ?int $pageSize, ?string $nextPageToken, ?bool $taskAttention = null): WorkflowPage
            {
                $this->selections[] = [$nextPageToken, $taskAttention];
                $row = ['workflow_id' => $nextPageToken === null ? 'order-1' : 'order-2',
                    'run_id' => 'run-1', 'workflow_type' => 'orders.process', 'status' => 'running'];

                return new WorkflowPage([WorkflowExecution::fromArray($row)], $nextPageToken === null ? 'next' : null, 1, ['workflows' => [$row]]);
            }
        };
        $this->app->instance(RemoteBackend::class, new RemoteBackend($client));

        $created = $this->postJson('/waterline/api/saved-views', [
            'name' => 'Runs without task attention',
            'bucket' => 'running',
            'filters' => ['task_attention' => false],
        ])->assertCreated()->assertJsonPath('service_mode_available', true)->json();

        $this->getJson('/waterline/api/flows/running?view='.$created['id'].'&page=2')
            ->assertOk()
            ->assertJsonPath('data.0.instance_id', 'order-2')
            ->assertJsonPath('visibility_filters.applied.task_attention', false)
            ->assertJsonPath('visibility_filters.definition.fields.task_attention.filterable', true);
        $this->assertSame([[null, false], ['next', false]], $client->selections);
    }

    public function testUnavailableServiceModeFiltersAreRejectedOrReportedInsteadOfIgnored(): void
    {
        $this->postJson('/waterline/api/saved-views', [
            'name' => 'Repair blocked',
            'bucket' => 'running',
            'filters' => [
                'repair_state' => 'blocked',
            ],
            'shared' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.filters.0', 'The connected service cannot apply these workflow-list filters: repair_state.');

        $this->getJson('/waterline/api/flows/running?repair_state=blocked')
            ->assertOk()
            ->assertJsonPath('visibility_filters.applied', [])
            ->assertJsonPath('visibility_filters.unavailable.repair_state', 'blocked')
            ->assertJsonPath('visibility_filters.capability.fully_applied', false)
            ->assertJsonPath(
                'visibility_filters.capability_warning',
                'The connected service cannot apply these workflow-list filters: repair_state.',
            );
    }

    public function testUnhealthyRemoteHealthRetainsServerChecksAndStatus(): void
    {
        $this->client->failures['systemHealth'] = new ServerException(
            'The standalone server is unhealthy.',
            503,
            'health_check_failed',
            ['health' => [
                'status' => 'error',
                'healthy' => false,
                'checks' => [[
                    'name' => 'database',
                    'status' => 'error',
                    'message' => 'Database unavailable.',
                ]],
            ]],
        );

        $this->getJson('/waterline/api/v2/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('healthy', false)
            ->assertJsonPath('checks.0.name', 'database')
            ->assertJsonPath('checks.1.reason', 'health_check_failed');
    }

    public function testReadOnlyModeRefusesMutationsBeforeCallingTheServer(): void
    {
        $this->postJson('/waterline/api/instances/order-1/runs/run-1/signals/approve', [
            'arguments' => ['manager'],
        ])
            ->assertForbidden()
            ->assertJsonPath('reason', 'waterline_read_only')
            ->assertJsonPath('capability', 'signal');

        $this->postJson('/waterline/api/v2/schedules/nightly-orders/trigger')
            ->assertForbidden()
            ->assertJsonPath('reason', 'waterline_read_only');

        $methods = array_column($this->client->calls, 'method');
        $this->assertNotContains('signalWorkflow', $methods);
        $this->assertNotContains('triggerSchedule', $methods);
    }

    public function testOperatorModeEnablesSupportedCommands(): void
    {
        config()->set('waterline.service.access_mode', 'operator');

        $this->postJson('/waterline/api/instances/order-1/runs/run-1/signals/approve', [
            'arguments' => ['manager'],
        ])
            ->assertOk()
            ->assertJsonPath('command_status', 'accepted');

        $this->assertContains('signalWorkflow', array_column($this->client->calls, 'method'));
    }

    public function testRedriveForwardsTheSelectedFailedRunAndRequestId(): void
    {
        config()->set('waterline.service.access_mode', 'operator');

        $this->postJson('/waterline/api/instances/order-1/runs/run-1/redrive', [
            'request_id' => 'request-1',
        ])
            ->assertOk()
            ->assertJsonPath('outcome', 'redriven')
            ->assertJsonPath('run_id', 'run-2');

        $call = collect($this->client->calls)->firstWhere('method', 'redriveWorkflow');
        $this->assertSame([
            'workflowId' => 'order-1',
            'failedRunId' => 'run-1',
            'requestId' => 'request-1',
        ], $call['arguments'] ?? null);
    }

    public function testReadOnlyModeRefusesRedriveBeforeCallingTheServer(): void
    {
        $this->postJson('/waterline/api/instances/order-1/runs/run-1/redrive')
            ->assertForbidden()
            ->assertJsonPath('reason', 'waterline_read_only')
            ->assertJsonPath('capability', 'redrive');

        $this->assertNotContains('redriveWorkflow', array_column($this->client->calls, 'method'));
    }

    public function testAnSdkWithoutRedriveRefusesItAsAnUnavailableCapability(): void
    {
        config()->set('waterline.service.access_mode', 'operator');
        $this->app->instance(RemoteBackend::class, new RemoteBackend(new class {}));

        $this->postJson('/waterline/api/instances/order-1/runs/run-1/redrive')
            ->assertStatus(501)
            ->assertJsonPath('reason', 'backend_capability_unavailable')
            ->assertJsonPath('capability', 'redrive')
            ->assertJsonPath('required_sdk_method', 'redriveWorkflow');
    }

    public function testRunDetailOffersRedriveOnlyWhenTheServerSaysTheRunIsEligible(): void
    {
        config()->set('waterline.service.access_mode', 'operator');
        $base = $this->client->workflowDescription ?? null;
        $description = static function (array $actions): array {
            return [
                'workflow_id' => 'order-1',
                'run_id' => 'run-1',
                'workflow_type' => 'orders.process',
                'namespace' => 'orders',
                'task_queue' => 'orders',
                'status' => 'failed',
                'status_bucket' => 'failed',
                'is_terminal' => true,
                'started_at' => '2026-07-22T12:00:00Z',
                'actions' => $actions,
                'updates' => [],
                'commands' => [],
            ];
        };

        $this->client->workflowDescription = $description([
            'can_redrive' => true,
        ]);
        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('can_redrive', true)
            ->assertJsonPath('actionability.actions.redrive.allowed', true);

        $this->client->workflowDescription = $description([
            'can_redrive' => false,
            'redrive_blocked_reason' => 'already_redriven',
        ]);
        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('can_redrive', false)
            ->assertJsonPath('redrive_blocked_reason', 'already_redriven')
            ->assertJsonPath('actionability.actions.redrive.reason', 'already_redriven');

        // A server that does not report redrive eligibility never offers it.
        $this->client->workflowDescription = $description([]);
        $this->getJson('/waterline/api/instances/order-1/runs/run-1')
            ->assertOk()
            ->assertJsonPath('can_redrive', false)
            ->assertJsonPath('redrive_blocked_reason', 'server_action_unavailable');
        $this->client->workflowDescription = $base;
    }

    public function testRemoteAuthenticationAndAuthorizationFailuresStayExplicit(): void
    {
        $this->client->failure = new ServerException(
            'The server token is not authorized for this namespace.',
            403,
            'authorization_failed',
            ['required_role' => 'operator'],
        );

        $this->getJson('/waterline/api/flows/running')
            ->assertForbidden()
            ->assertJsonPath('error', 'remote_authorization_failed')
            ->assertJsonPath('reason', 'authorization_failed')
            ->assertJsonPath('remote_details.required_role', 'operator');
    }

    public function testUnavailableSdkCapabilitiesAreMachineReadable(): void
    {
        $this->app->instance(RemoteBackend::class, new RemoteBackend(new class {}));

        $this->getJson('/waterline/api/v2/health')
            ->assertStatus(501)
            ->assertJsonPath('reason', 'backend_capability_unavailable')
            ->assertJsonPath('capability', 'workers')
            ->assertJsonPath('required_sdk_method', 'listWorkers');
    }

    public function testUnsupportedProductCapabilitiesAreExplicitWithoutLoadingEmbeddedCode(): void
    {
        $this->app->instance(RemoteBackend::class, new RemoteBackend(new class {}));

        $this->getJson('/waterline/api/v2/services/endpoints')
            ->assertStatus(501)
            ->assertJsonPath('reason', 'backend_capability_unavailable')
            ->assertJsonPath('capability', 'services')
            ->assertJsonPath('backend.capabilities.services', false);
    }

    public function testReadOnlyCatalogRoutesForwardFiltersAndPreserveBoundedPagination(): void
    {
        $catalogWasLoaded = class_exists('Workflow\\V2\\Support\\ServiceCatalog', false);
        foreach (['endpoints', 'services', 'operations', 'calls'] as $kind) {
            $method = 'listServiceCatalog'.ucfirst($kind);
            $this->client->catalogResponses[$method] = [
                'data' => [['id' => $kind.'-2']], 'current_page' => 2, 'per_page' => 1,
                'total' => 3, 'last_page' => 3, 'namespace' => 'orders',
            ];
            $this->getJson('/waterline/api/v2/services/'.$kind.'?page=2&per_page=1')
                ->assertOk()->assertJsonPath('data.0.id', $kind.'-2')
                ->assertJsonPath('current_page', 2)->assertJsonPath('per_page', 1)
                ->assertJsonPath('total', 3)->assertJsonPath('last_page', 3)
                ->assertJsonPath('operator_scope.namespace', 'orders')
                ->assertJsonPath('backend.capabilities.services', true)
                ->assertJsonPath('backend.read_only', true);
            $this->assertSame(['filters' => ['page' => '2', 'per_page' => '1']],
                array_values(array_filter($this->client->calls, static fn (array $call): bool => $call['method'] === $method))[0]['arguments']);
        }

        $this->getJson('/waterline/api/v2/services/calls?scope=caller&status_bucket=open&endpoint_id=endpoint-1')
            ->assertOk();
        $calls = array_values(array_filter($this->client->calls, static fn (array $call): bool => $call['method'] === 'listServiceCatalogCalls'));
        $this->assertSame(['scope' => 'caller', 'status_bucket' => 'open', 'endpoint_id' => 'endpoint-1'], $calls[1]['arguments']['filters']);
        $this->assertSame($catalogWasLoaded, class_exists('Workflow\\V2\\Support\\ServiceCatalog', false));
    }

    public function testCatalogDetailsPreserveOriginalIdentityDeadlineAttemptsAndForeignReferences(): void
    {
        $catalogWasLoaded = class_exists('Workflow\\V2\\Support\\ServiceCatalog', false);
        foreach (['endpoints' => 'Endpoint', 'services' => 'Service', 'operations' => 'Operation', 'calls' => 'Call'] as $kind => $singular) {
            $method = 'describeServiceCatalog'.$singular;
            $this->client->catalogResponses[$method] = [
                'id' => 'original-'.$kind, 'call_deadline_at' => '2026-10-11T20:00:01.123456Z',
                'accepted_at' => '2026-10-11T20:00:00.123456Z', 'status' => 'failed',
                'outcome' => 'timed_out', 'failure_type' => 'ServiceCallTimedOut',
                'service_call_attempts' => [['attempt' => 2, 'status' => 'failed']],
                'linked_run_ref' => ['namespace' => 'foreign', 'workflow_run_id' => 'private-run', 'in_observer_namespace' => false],
                'payloads_in_observer_namespace' => false, 'output_payload_reference' => null,
                'related_has_more' => ['operations' => true],
            ];
            $this->getJson('/waterline/api/v2/services/'.$kind.'/original-'.$kind)
                ->assertOk()->assertJsonPath('id', 'original-'.$kind)
                ->assertJsonPath('call_deadline_at', '2026-10-11T20:00:01.123456Z')
                ->assertJsonPath('service_call_attempts.0.attempt', 2)
                ->assertJsonPath('failure_type', 'ServiceCallTimedOut')
                ->assertJsonPath('linked_run_ref.in_observer_namespace', false)
                ->assertJsonPath('output_payload_reference', null)
                ->assertJsonPath('related_has_more.operations', true)
                ->assertJsonPath('operator_scope.namespace', 'orders');
        }
        $this->assertNotContains('describeWorkflow', array_column($this->client->calls, 'method'));
        $this->assertSame($catalogWasLoaded, class_exists('Workflow\\V2\\Support\\ServiceCatalog', false));
    }

    public function testCatalogCannotOverrideObserverNamespaceOrDiscardDetailFilters(): void
    {
        $this->getJson('/waterline/api/v2/services/calls?namespace=foreign')->assertStatus(422);
        $this->getJson('/waterline/api/v2/services/calls/call-1?namespace=foreign')->assertStatus(422);
        $this->getJson('/waterline/api/v2/services/calls/call-1?scope=target')->assertStatus(422);
        $this->assertSame([], $this->client->calls);
        $this->postJson('/waterline/api/v2/services/calls')->assertStatus(405);
    }

    public function testConnectedCatalogCapabilityRefusalIsDistinctFromTransportAuthAndScopeFailures(): void
    {
        $this->client->failures['listServiceCatalogCalls'] = new ServerException(
            'The backend does not advertise catalog reads.', 501, 'backend_capability_unavailable', [
                'capability' => 'service_catalog_reads',
                'required_contract' => 'durable-workflow.v2.service-catalog-read.contract',
                'required_contract_version' => 1, 'advertised_contract' => null,
            ],
        );
        $this->getJson('/waterline/api/v2/services/calls')->assertStatus(501)
            ->assertJsonPath('reason', 'backend_capability_unavailable')
            ->assertJsonPath('required_contract_version', 1)
            ->assertJsonPath('required_sdk_method', 'listServiceCatalogCalls')
            ->assertJsonPath('backend.capabilities.services', false);

        foreach ([401 => 'authentication_failed', 403 => 'forbidden', 404 => 'catalog_object_not_found',
            422 => 'validation_failed', 503 => 'backend_unavailable'] as $status => $reason) {
            $this->client->failures['describeServiceCatalogCall'] = new ServerException('Original failure', $status, $reason);
            $this->getJson('/waterline/api/v2/services/calls/call-1')->assertStatus($status)
                ->assertJsonPath('reason', $reason)->assertJsonPath('remote_status', $status);
        }
    }

    public function testCatalogTerminalOutputPreservesFalseAndNullRatherThanReportingMissing(): void
    {
        foreach ([false, null, 0, '', ['result' => 'done']] as $output) {
            $this->client->catalogResponses['describeServiceCatalogCall'] = [
                'id' => 'call-1', 'status' => 'completed', 'outcome' => 'completed',
                'payloads_in_observer_namespace' => true, 'output_available' => true, 'output' => $output,
                'result_envelope' => ['codec' => 'avro', 'blob' => 'encoded-copy'],
                'metadata' => ['nexus_result' => ['codec' => 'avro', 'blob' => 'encoded-copy']],
            ];
            $this->getJson('/waterline/api/v2/services/calls/call-1')->assertOk()
                ->assertJsonPath('output_available', true)->assertJsonPath('output', $output)
                ->assertJsonMissingPath('result_envelope')->assertJsonMissingPath('metadata.nexus_result');
        }
    }

    public function testCatalogPayloadPreviewPreservesBinaryMapsAndLargeIntegerIdentity(): void
    {
        $this->client->catalogResponses['describeServiceCatalogCall'] = [
            'id' => 'call-1', 'output_available' => true,
            'output' => [AvroBinaryValue::fromBytes("\xff\x00"), AvroMapValue::fromPairs([
                ['0', PHP_INT_MAX], ['empty', AvroMapValue::fromPairs([])],
            ]), 7.0],
        ];
        $this->getJson('/waterline/api/v2/services/calls/call-1')->assertOk()
            ->assertJsonPath('output.0', ['$type' => 'bytes', 'base64' => '/wA='])
            ->assertJsonPath('output.1.entries.0.key', '0')
            ->assertJsonPath('output.1.entries.0.value', ['$type' => 'long', 'value' => (string) PHP_INT_MAX])
            ->assertJsonPath('output.1.entries.1.value', ['$type' => 'map', 'entries' => []])
            ->assertJsonPath('output.2', 7.0);
    }

    public function testTransportFailuresAreRenderedAsTypedRemoteErrors(): void
    {
        $this->client->failure = new TransportException('Connection refused.');

        $this->getJson('/waterline/api/flows/running')
            ->assertStatus(502)
            ->assertJsonPath('error', 'remote_transport_failure')
            ->assertJsonPath('remote_status', 502);
    }

    public function testDashboardPublishesBackendScopeAndAuthorizationState(): void
    {
        $content = $this->get('/waterline')
            ->assertOk()
            ->getContent();

        $bootstrap = $this->bootstrapConfig($content);

        $this->assertSame('service', $bootstrap['backend']['mode']);
        $this->assertSame('Standalone service', $bootstrap['backend']['label']);
        $this->assertSame('orders', $bootstrap['backend']['namespace']);
        $this->assertSame('read_only', $bootstrap['backend']['access_mode']);
        $this->assertTrue($bootstrap['backend']['read_only']);
        $this->assertSame('configured', $bootstrap['backend']['authentication']);
    }

    /**
     * @param array<int, array<string, mixed>> $windows
     * @return array<string, mixed>
     */
    private function serverCapacityEvidence(array $windows): array
    {
        return [
            'schema' => 'durable-workflow.v2.namespace-capacity-evidence',
            'schema_version' => 1,
            'generated_at' => '2026-08-12T12:00:00.000000Z',
            'freshness' => [
                'strategy' => 'namespace_snapshot_cache',
                'max_age_seconds' => 30,
                'valid_until' => '2026-08-12T12:00:30.000000Z',
            ],
            'namespace' => 'orders',
            'supported_window_seconds' => array_keys($windows),
            'windows' => $windows,
            'cardinality' => [
                'bounded' => true,
                'dimensions' => ['namespace'],
                'prohibited_dimensions' => ['workflow_id', 'run_id', 'task_id', 'worker_id'],
                'individual_execution_identifiers_included' => false,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function serverCapacityWindow(int $duration, int $workflowStarts, int $queries): array
    {
        $end = Carbon::parse('2026-08-12T12:00:00Z');
        $count = static fn (int $value): array => [
            'available' => true,
            'value' => $value,
            'unit' => 'count',
            'kind' => 'window_count',
            'source' => 'durable_workflow_service',
        ];
        $distribution = static fn (int $value): array => [
            'available' => true,
            'samples_ms' => [$value],
            'population_count' => 1,
            'sample_limit' => 10000,
            'sample_truncated' => false,
            'source' => 'durable_workflow_service',
        ];

        return [
            'observation_window' => [
                'starts_at' => $end->copy()->subSeconds($duration)->toJSON(),
                'ends_at' => $end->toJSON(),
                'duration_seconds' => $duration,
            ],
            'runtime_evidence' => [
                'throughput' => [
                    'workflow_starts' => $count($workflowStarts),
                    'workflow_completions' => $count(9),
                    'activity_dispatches' => $count(7),
                    'activity_completions' => $count(6),
                    'timers_scheduled' => $count(5),
                    'timers_fired' => $count(4),
                    'signals' => $count(3),
                    'queries' => $count($queries),
                    'updates' => $count(2),
                ],
                'latency' => [
                    'schedule_to_start' => $distribution(10),
                    'execution' => $distribution(20),
                    'replay' => $distribution(30),
                    'inspection' => [
                        'available' => false,
                        'source' => 'not_available',
                        'reason' => 'inspection_telemetry_unavailable',
                    ],
                ],
                'growth' => [
                    'history_events' => $count(14),
                    'history_payload_bytes' => [...$count(1024), 'unit' => 'bytes'],
                    'durable_payload_bytes' => [...$count(2048), 'unit' => 'bytes'],
                ],
                'reliability' => [
                    'retries' => $count(1),
                    'timeouts' => $count(0),
                    'failures' => $count(0),
                    'stale_heartbeats' => [...$count(0), 'kind' => 'gauge'],
                    'overload_or_throttling' => $count(0),
                ],
            ],
            'sustained_evidence' => [
                'observation_windows' => 2,
                'upgrade_breach_windows' => [],
                'downgrade_clear_windows' => ['workflow_starts_per_second' => 2],
                'minimum_windows_required_for_recommendation' => 3,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bootstrapConfig(string|false $content): array
    {
        $this->assertIsString($content);
        $this->assertMatchesRegularExpression('/data-waterline-config="[^"]+"/', $content);

        preg_match('/data-waterline-config="([^"]+)"/', $content, $matches);

        return json_decode(
            html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}
