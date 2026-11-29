<?php

declare(strict_types=1);

namespace Waterline\Support;

use Workflow\V2\Models\WorkflowRun;

final class ProtectedPayloadPreview
{
    // Avro Single Object header for ProtectedValue v1, per the shared wire contract.
    private const FRAME = "\xC3\x01\x0B\xA7\x0C\x3F\xD6\xC3\x11\xCA";

    /** @return array{'$type': 'protected', version: int}|null */
    public static function fromEnvelope(array $envelope): ?array
    {
        $blob = $envelope['blob'] ?? null;
        if (($envelope['codec'] ?? null) !== 'avro' || ! is_string($blob)) {
            return null;
        }
        $prefix = base64_decode(substr($blob, 0, 16), true);

        return is_string($prefix) && str_starts_with($prefix, self::FRAME)
            ? ['$type' => 'protected', 'version' => 1]
            : null;
    }

    /** @return array{'$type': 'protected', version: int}|null */
    public static function forRun(WorkflowRun $run): ?array
    {
        $version = $run->getAttributes()['payload_protection_version'] ?? null;

        return $version === null ? null : ['$type' => 'protected', 'version' => (int) $version];
    }
}
