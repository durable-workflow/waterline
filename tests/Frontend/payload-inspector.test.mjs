import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { formatPayloadForDisplay, isProtectedPayload } from '../../resources/js/protected-payload.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const componentPath = path.join(root, 'resources/js/components/PayloadInspector.vue');

function componentOptions() {
    const source = fs.readFileSync(componentPath, 'utf8');
    const script = source.match(/<script>([\s\S]*?)<\/script>/)?.[1];

    assert.ok(script, 'PayloadInspector must expose an options script.');

    return Function('formatPayloadForDisplay', 'isProtectedPayload', script
        .replace(/import [^;]+;/, '')
        .replace('export default', 'return'))(formatPayloadForDisplay, isProtectedPayload);
}

test('unsupported v2 codec envelopes remain raw diagnostics', () => {
    const component = componentOptions();
    const state = {
        decoded: null,
        rawValue: null,
    };

    component.methods.decodeEnvelope.call(state, {
        codec: 'unsupported-codec',
        blob: 'opaque-payload',
    });

    assert.equal(state.decoded, null);
    assert.equal(state.rawValue, 'opaque-payload');
});

test('protected markers and raw v1 frames are presented without their contents', () => {
    const component = componentOptions();
    const marker = { $type: 'protected', version: 1 };
    const blob = Buffer.from('c3010ba70c3fd6c311ca000000', 'hex').toString('base64');
    const envelope = { codec: 'avro', blob };
    for (const payload of [marker, envelope]) {
        const state = { payload, isProtected: component.computed.isProtected.call({ payload }) };
        assert.equal(state.isProtected, true);
        component.methods.decodePayload.call(state);
        assert.equal(state.decoded, null);
        assert.equal(state.rawValue, null);
        assert.equal(formatPayloadForDisplay({ result: payload, status: 'completed' }, 'Protected payload'),
            '{\n  "result": "Protected payload",\n  "status": "completed"\n}');
    }
    assert.equal(isProtectedPayload({ codec: 'legacy', blob }), false);
    assert.equal(isProtectedPayload({ codec: 'avro', blob: 'not-base64' }), false);
    assert.equal(isProtectedPayload({ ...marker, ordinary: true }), false);
});
