<?php

declare(strict_types=1);

namespace Waterline\Support;

use DateTimeInterface;
use Illuminate\Validation\ValidationException;

/**
 * Translates Waterline visibility filters to the standalone service contract.
 *
 * Service lists must stay authoritative and paginated by the remote backend, so
 * fields that cannot be expressed by the SDK workflow-list contract are exposed
 * as unavailable instead of being post-filtered or silently ignored.
 */
final class ServiceVisibilityFilters
{
    private const CAPABILITY_VERSION = 1;

    private const FIELD_QUERY_NAMES = [
        'instance_id' => 'WorkflowId',
        'run_id' => 'RunId',
        'compatibility' => 'BuildId',
        'queue' => 'TaskQueue',
        'status' => 'Status',
        'status_bucket' => 'Status',
    ];

    private const DIRECT_FIELDS = [
        'workflow_type',
    ];

    private const SCOPE_FIELDS = [
        'namespace',
    ];

    /**
     * @return list<string>
     */
    public static function supportedFields(bool $taskAttentionAvailable = false): array
    {
        return [
            ...self::DIRECT_FIELDS,
            ...self::SCOPE_FIELDS,
            ...WorkflowTimeWindow::FIELDS,
            ActionabilityVisibilityFilters::QUERY_FIELD,
            ...array_keys(self::FIELD_QUERY_NAMES),
            ...($taskAttentionAvailable ? [TaskAttention::FIELD] : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function definition(bool $taskAttentionAvailable = false): array
    {
        $definition = ActionabilityVisibilityFilters::definition($taskAttentionAvailable, visibilityQueryAvailable: true);
        $fields = is_array($definition['fields'] ?? null) ? $definition['fields'] : [];
        $supported = self::supportedFields($taskAttentionAvailable);
        $unavailable = [];

        foreach ($fields as $name => $field) {
            if (! is_string($name) || ! is_array($field)) {
                continue;
            }

            $available = in_array($name, $supported, true);
            $fields[$name] = self::withAvailability(
                $field,
                $available,
                $available ? match (true) {
                    in_array($name, self::SCOPE_FIELDS, true) => 'sdk_namespace_scope',
                    $name === 'workflow_type', $name === TaskAttention::FIELD => $name,
                    default => 'visibility_query',
                } : null,
            );

            if (! $available) {
                $unavailable[] = $name;
            }
        }

        $definition['fields'] = $fields;
        $definition['labels'] = self::withAvailability(
            is_array($definition['labels'] ?? null) ? $definition['labels'] : [],
            false,
        );
        $definition['search_attributes'] = self::withAvailability(
            is_array($definition['search_attributes'] ?? null) ? $definition['search_attributes'] : [],
            false,
        );

        $indexedMetadata = is_array($definition['indexed_metadata'] ?? null)
            ? $definition['indexed_metadata']
            : [];
        foreach ($indexedMetadata as $name => $metadata) {
            if (! is_string($name) || ! is_array($metadata)) {
                continue;
            }

            $indexedMetadata[$name] = self::withAvailability(
                $metadata,
                false,
            );
        }
        $definition['indexed_metadata'] = $indexedMetadata;

        if (is_array($definition['actionability'] ?? null)) {
            $definition['actionability']['unavailable_filter_fields'] = array_values(array_filter(
                $definition['actionability']['filter_fields'] ?? [],
                'is_string',
            ));
            $definition['actionability']['filter_fields'] = [];
            $definition['actionability']['service_mode_available'] = false;
        }

        $definition['service_mode'] = [
            'capability_version' => self::CAPABILITY_VERSION,
            'backend_contract' => 'durable-workflow/sdk.workflow-list',
            'authoritative_filtering' => true,
            'supported_fields' => $supported,
            'unavailable_fields' => array_values($unavailable),
            'unavailable_maps' => ['labels', 'search_attributes'],
        ];

        return $definition;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{
     *     applied_filters: array<string, mixed>,
     *     unavailable_filters: array<string, mixed>,
     *     workflow_type: string|null,
     *     query: string|null,
     *     query_error: string|null,
     *     warning: string|null,
     *     capability: array<string, mixed>
     * }
     */
    public static function plan(array $filters, string $bucket, ?string $genericQuery = null, ?array $workflowTypes = null, ?DateTimeInterface $at = null, bool $taskAttentionAvailable = false): array
    {
        $normalized = ActionabilityVisibilityFilters::normalize($filters);
        $genericQuery ??= $normalized[ActionabilityVisibilityFilters::QUERY_FIELD] ?? null;
        unset($normalized[ActionabilityVisibilityFilters::QUERY_FIELD]);
        $applied = [];
        $unavailable = [];
        $predicates = [];
        $window = ($normalized['started_time'] ?? 'any') === 'any'
            ? null : WorkflowTimeWindow::evaluate($normalized, $at ?? now());
        if ($window !== null) {
            $predicates[] = 'StartTime >= '.self::literal($window['from']);
            $predicates[] = 'StartTime < '.self::literal($window['before']);
        }

        foreach ($normalized as $field => $value) {
            if (in_array($field, WorkflowTimeWindow::FIELDS, true)) {
                $applied[$field] = $value;
                continue;
            }
            if (in_array($field, self::DIRECT_FIELDS, true) || ($field === TaskAttention::FIELD && $taskAttentionAvailable)) {
                $applied[$field] = $value;

                continue;
            }

            if (in_array($field, self::SCOPE_FIELDS, true)) {
                if ($value === BackendConfiguration::namespace()) {
                    $applied[$field] = $value;
                } else {
                    $unavailable[$field] = $value;
                }

                continue;
            }

            if (isset(self::FIELD_QUERY_NAMES[$field])) {
                $applied[$field] = $value;

                if ($field !== 'status_bucket' || $value !== $bucket) {
                    $predicates[] = self::FIELD_QUERY_NAMES[$field].' = '.self::literal((string) $value);
                }

                continue;
            }

            $unavailable[$field] = $value;
        }

        if (isset($unavailable['search_attributes']) && is_array($unavailable['search_attributes'])) {
            ksort($unavailable['search_attributes']);
        }

        $genericQuery = is_string($genericQuery) && trim($genericQuery) !== ''
            ? trim($genericQuery)
            : null;
        if ($window !== null && $genericQuery !== null) {
            throw ValidationException::withMessages(['query' => 'Clear the free-form query before applying a start-time window.']);
        }
        if ($workflowTypes !== null) {
            $predicates[] = $workflowTypes === []
                ? 'WorkflowType = ""'
                : 'WorkflowType IN ('.implode(', ', array_map(static fn (string $type): string => self::literal($type), $workflowTypes)).')';
        }

        $query = $predicates === [] ? null : implode(' AND ', $predicates);
        $queryError = null;
        if ($genericQuery !== null) {
            if ($query === null) {
                $query = $genericQuery;
            } elseif (! self::looksLikePredicate($genericQuery)) {
                $queryError = 'Use a visibility predicate such as WorkflowId = "orders-123" when combining query text with other visibility filters.';
            } else {
                $groups = self::queryAlternatives($genericQuery);
                if ($groups === null) {
                    $queryError = 'Visibility query predicates must use: Field = literal.';
                } else {
                    // AND binds more tightly than OR in the Server grammar.
                    $query = implode(' OR ', array_map(static fn (string $group): string => $group.' AND '.$query, $groups));
                }
            }

            if ($queryError === null) {
                $applied['query'] = $genericQuery;
            } else {
                $unavailable['query'] = $genericQuery;
            }
        }

        $warning = self::warning($unavailable);

        return [
            'time_window' => $window,
            'applied_filters' => $applied,
            'unavailable_filters' => $unavailable,
            'workflow_type' => is_string($applied['workflow_type'] ?? null)
                ? $applied['workflow_type']
                : null,
            'query' => $query,
            'query_error' => $queryError,
            'warning' => $warning,
            'capability' => [
                'version' => self::CAPABILITY_VERSION,
                'backend_contract' => 'durable-workflow/sdk.workflow-list',
                'authoritative_filtering' => true,
                'fully_applied' => $unavailable === [],
                'supported_fields' => self::supportedFields($taskAttentionAvailable),
                'unavailable_fields' => self::filterNames($unavailable),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $view
     * @return array<string, mixed>
     */
    public static function annotateSavedView(array $view, bool $taskAttentionAvailable = false): array
    {
        $filters = is_array($view['filters'] ?? null) ? $view['filters'] : [];
        $bucket = is_string($view['bucket'] ?? null) ? $view['bucket'] : '';
        $plan = self::plan($filters, $bucket, taskAttentionAvailable: $taskAttentionAvailable);
        $versionSupported = ($view['filter_version_supported'] ?? true) === true;
        $available = $versionSupported && $plan['unavailable_filters'] === [];
        $warning = ! $versionSupported
            ? ($view['filter_version_message'] ?? 'This saved view uses an unsupported visibility filter version.')
            : $plan['warning'];

        $view['service_mode_available'] = $available;
        $view['service_mode_warning'] = $warning;
        $view['service_mode'] = [
            'available' => $available,
            'applied_filters' => $plan['applied_filters'],
            'unavailable_filters' => $plan['unavailable_filters'],
            'warning' => $warning,
            'capability' => $plan['capability'],
        ];

        return $view;
    }

    /**
     * @param array<string, mixed> $filters
     */
    public static function assertSavable(array $filters, string $bucket, bool $taskAttentionAvailable = false): void
    {
        $plan = self::plan($filters, $bucket, taskAttentionAvailable: $taskAttentionAvailable);

        if ($plan['unavailable_filters'] === []) {
            return;
        }

        throw ValidationException::withMessages([
            'filters' => [$plan['warning']],
        ]);
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    private static function withAvailability(
        array $definition,
        bool $available,
        ?string $contract = null,
    ): array {
        $definition['filterable'] = $available;
        $definition['saved_view_compatible'] = $available;
        $definition['service_mode_available'] = $available;
        $definition['service_mode_contract'] = $contract;
        $definition['service_mode_unavailable_reason'] = $available
            ? null
            : 'The standalone workflow-list contract cannot apply this filter authoritatively.';

        return $definition;
    }

    private static function looksLikePredicate(string $query): bool
    {
        return preg_match('/\b[A-Za-z][A-Za-z0-9_]*\s*(?:=|!=|>=|<=|>|<)\s*/', $query) === 1
            || preg_match('/\b[A-Za-z][A-Za-z0-9_]*\s+IN\s*\(/i', $query) === 1
            || preg_match('/(?:^|\bAND\s+)NOT\s+[A-Za-z][A-Za-z0-9_]*\b/i', $query) === 1;
    }

    /**
     * Split top-level OR the same way as the Server. Keep predicates verbatim
     * for the Server to parse and bind, including quotes and literal lists.
     *
     * @return list<string>|null
     */
    private static function queryAlternatives(string $query): ?array
    {
        $alternatives = [];
        $quote = null;
        $depth = 0;
        $start = 0;
        $length = strlen($query);
        for ($offset = 0; $offset < $length; $offset++) {
            $character = $query[$offset];
            if ($quote !== null) {
                if ($character === '\\') {
                    $offset++;
                } elseif ($character === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($character === '"' || $character === "'") {
                $quote = $character;
            } elseif ($character === '(') {
                $depth++;
            } elseif ($character === ')') {
                if (--$depth < 0) {
                    return null;
                }
            } elseif ($depth === 0 && preg_match('/\G(?<![A-Za-z0-9_])OR(?![A-Za-z0-9_])/i', $query, offset: $offset) === 1) {
                $alternatives[] = trim(substr($query, $start, $offset - $start));
                $offset++;
                $start = $offset + 1;
            }
        }

        $alternatives[] = trim(substr($query, $start));

        return $quote === null && $depth === 0 && ! in_array('', $alternatives, true) ? $alternatives : null;
    }

    private static function literal(string $value): string
    {
        return json_encode(
            $value,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @param array<string, mixed> $unavailable
     */
    private static function warning(array $unavailable): ?string
    {
        $fields = self::filterNames($unavailable);

        if ($fields === []) {
            return null;
        }

        return sprintf(
            'The connected service cannot apply these workflow-list filters: %s.',
            implode(', ', $fields),
        );
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<string>
     */
    private static function filterNames(array $filters): array
    {
        $names = [];

        foreach ($filters as $field => $value) {
            if (is_array($value)) {
                foreach (array_keys($value) as $key) {
                    $names[] = $field.'.'.$key;
                }

                continue;
            }

            $names[] = (string) $field;
        }

        sort($names);

        return $names;
    }
}
