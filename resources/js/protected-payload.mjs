// Avro Single Object header for ProtectedValue v1.
const protectedFrame = '\xc3\x01\x0b\xa7\x0c\x3f\xd6\xc3\x11\xca';

export function isProtectedPayload(value) {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
        return false;
    }
    if (Object.keys(value).length === 2 && value.$type === 'protected'
        && Number.isSafeInteger(value.version) && value.version > 0) {
        return true;
    }
    if (value.codec !== 'avro' || typeof value.blob !== 'string') {
        return false;
    }
    try {
        return atob(value.blob.slice(0, 16)).startsWith(protectedFrame);
    } catch {
        return false;
    }
}

export function formatPayloadForDisplay(value, protectedLabel) {
    return JSON.stringify(value, (_, item) => isProtectedPayload(item) ? protectedLabel : item, 2);
}
