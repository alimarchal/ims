#!/usr/bin/env node
/**
 * Unit test of the sound engine (resources/js/lib/sound.ts) with a mocked AudioContext. No test runner needed:
 *   node scripts/test-sound.mjs
 * Bundles the module with Vite (same alias as the app), runs assertions with node:assert.
 */
import assert from 'node:assert/strict';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { build } from 'vite';

const root = new URL('..', import.meta.url).pathname;
const dir = mkdtempSync(join(tmpdir(), 'ims-sound-'));
await build({
    root,
    configFile: false,
    logLevel: 'silent',
    resolve: { alias: { '@': join(root, 'resources/js') } },
    build: { outDir: dir, emptyOutDir: true, minify: false, lib: { entry: join(root, 'resources/js/lib/sound.ts'), formats: ['es'], fileName: 'sound' } },
});
globalThis.localStorage = { _: {}, getItem(k) { return this._[k] ?? null; }, setItem(k, v) { this._[k] = v; } };
globalThis.window = globalThis;
globalThis.addEventListener = () => {};
globalThis.removeEventListener = () => {};
const { SoundEngine, EARCONS, SOUND_LEVELS } = await import(join(dir, 'sound.js'));

function fakeCtx(state = 'running') {
    const made = { osc: [], resumed: 0 };
    const param = () => ({ value: 0, setValueAtTime() {}, exponentialRampToValueAtTime() {} });
    const ctx = {
        state,
        currentTime: 0,
        destination: {},
        resume() { made.resumed += 1; ctx.state = 'running'; return Promise.resolve(); },
        createOscillator() { const o = { type: '', frequency: { value: 0 }, connect() {}, start() {}, stop() {} }; made.osc.push(o); return o; },
        createGain() { return { gain: param(), connect() {} }; },
    };
    return { ctx, made };
}
let clock = 0;
const engine = (prefs, ctxState) => {
    const f = fakeCtx(ctxState);
    clock += 10_000;
    return { e: new SoundEngine(() => f.ctx, () => clock, prefs), ...f };
};
const tests = [];
const test = (name, fn) => tests.push([name, fn]);

test('five distinct earcons exist and differ', () => {
    assert.deepEqual([...SOUND_LEVELS].sort(), ['error', 'info', 'success', 'urgent', 'warning']);
    const sigs = new Set(SOUND_LEVELS.map((l) => JSON.stringify(EARCONS[l])));
    assert.equal(sigs.size, 5);
    assert.equal(EARCONS.success.length, 2);
    assert.ok(EARCONS.success[1].f > EARCONS.success[0].f, 'success rises');
    assert.equal(EARCONS.error.length, 2);
    assert.ok(EARCONS.error[0].f < 200, 'error is low');
    assert.equal(EARCONS.info.length, 1);
    assert.equal(EARCONS.urgent.length, 3);
});
test('plays one oscillator per note', () => {
    const { e, made } = engine({}, 'running');
    e.unlock();
    for (const l of SOUND_LEVELS) { clock += 1000; assert.ok(e.play(l)); }
    assert.equal(made.osc.length, 2 + 2 + 2 + 1 + 3);
});
test('muted engine stays silent but "test" still plays', () => {
    const { e, made } = engine({ sound_enabled: false }, 'running');
    e.unlock();
    assert.equal(e.play('success', 'own'), false);
    assert.equal(e.play('urgent', 'live'), false);
    assert.equal(made.osc.length, 0);
    assert.equal(e.play('success', 'test'), true);
    assert.equal(made.osc.length, 2);
});
test('volume 0 and muted levels are silent', () => {
    const { e } = engine({ volume: 0 }, 'running');
    e.unlock();
    assert.equal(e.play('error'), false);
    const m = engine({ muted_levels: ['info'] }, 'running');
    m.e.unlock();
    assert.equal(m.e.play('info'), false);
    clock += 1000;
    assert.equal(m.e.play('error'), true);
});
test('quiet mode: only error and urgent', () => {
    const { e } = engine({ quiet_mode: true }, 'running');
    e.unlock();
    assert.equal(e.play('success', 'own'), false);
    assert.equal(e.play('info', 'live'), false);
    assert.equal(e.play('warning'), false);
    clock += 1000;
    assert.equal(e.play('error'), true);
    assert.ok(e.log.at(-1).gain < 0.2, 'half volume');
    clock += 1000;
    assert.equal(e.play('urgent'), true);
});
test('autoplay policy: nothing plays before a user gesture on a suspended context', () => {
    const { e, made } = engine({}, 'suspended');
    assert.equal(e.play('success'), false);
    assert.equal(made.osc.length, 0);
    e.unlock();
    assert.equal(made.resumed >= 1, true);
    assert.equal(e.isUnlocked, true);
    clock += 1000;
    assert.equal(e.play('success'), true);
});
test('bursts are throttled (one chirp per 350 ms) but urgent cuts through', () => {
    const { e, made } = engine({}, 'running');
    e.unlock();
    assert.equal(e.play('info'), true);
    clock += 100;
    assert.equal(e.play('info'), false);
    assert.equal(e.play('success'), false);
    assert.equal(e.play('urgent'), true);
    assert.equal(made.osc.length, 1 + 3);
});
test('configure clamps volume and notifies subscribers', () => {
    const { e } = engine({}, 'running');
    let n = 0;
    e.subscribe(() => n++);
    e.configure({ volume: 250 });
    assert.equal(e.preferences.volume, 100);
    e.configure({ volume: -5, muted_levels: ['info', 'nonsense'] });
    assert.equal(e.preferences.volume, 0);
    assert.deepEqual(e.preferences.muted_levels, ['info']);
    assert.equal(n, 2);
});
test('missing Web Audio support never throws', () => {
    const e = new SoundEngine(() => null, () => 1e6, {});
    e.unlock();
    assert.equal(e.play('error'), false);
});

let failed = 0;
for (const [name, fn] of tests) {
    try { fn(); console.log(`ok   ${name}`); } catch (err) { failed++; console.log(`FAIL ${name}\n     ${err.message}`); }
}
console.log(failed ? `${failed} failed` : `${tests.length} passed`);
process.exit(failed ? 1 : 0);
