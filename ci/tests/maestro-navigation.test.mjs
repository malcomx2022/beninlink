import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, writeFileSync, readFileSync, rmSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { resolve, join } from 'node:path';
import { spawnSync } from 'node:child_process';

const script = resolve('ci/maestro-navigation.sh');
function run(app, enabled = true, failure = false) {
  const dir = mkdtempSync(join(tmpdir(), 'navigation-maestro-'));
  const calls = join(dir, 'calls');
  writeFileSync(join(dir, 'adb'), `#!/usr/bin/env bash
printf '%s\\n' "$*" >> "$NAVIGATION_CALLS"
if [[ "$*" == *enable-exclusive* ]]; then exit ${failure ? 7 : 0}; fi
printf '%s\\n' '${enabled ? '[x]' : '[ ]'} com.android.internal.systemui.navbar.threebutton'
`, { mode: 0o755 });
  try {
    const result = spawnSync('bash', [script, app], { encoding: 'utf8', env: { ...process.env, PATH: `${dir}:${process.env.PATH}`, NAVIGATION_CALLS: calls } });
    return { ...result, calls: existsSync(calls) ? readFileSync(calls, 'utf8') : '' };
  } finally { rmSync(dir, { recursive: true, force: true }); }
}

test('marchand : confirme les trois boutons après une activation ADB réussie', () => {
  const result = run('mobile');
  assert.equal(result.status, 0);
  assert.match(result.stdout, /trois boutons activée/);
  assert.match(result.calls, /enable-exclusive --user 0 --category com.android.internal.systemui.navbar.threebutton/);
});
test('refuse une activation non confirmée et propage un refus ADB', () => {
  const missing = run('mobile', false);
  assert.equal(missing.status, 1);
  assert.doesNotMatch(missing.stdout, /activée/);
  const failure = run('mobile', true, true);
  assert.equal(failure.status, 7);
  assert.doesNotMatch(failure.calls, /overlay list/);
});
test('livreur : ne modifie pas la navigation ; une autre app est refusée avant ADB', () => {
  const courier = run('mobile-livreur');
  assert.equal(courier.status, 0);
  assert.equal(courier.calls, '');
  const unknown = run('autre');
  assert.equal(unknown.status, 2);
  assert.equal(unknown.calls, '');
});
test('le runner appelle le script Bash en une seule ligne', () => {
  const workflow = readFileSync(resolve('.github/workflows/maestro.yml'), 'utf8');
  const block = workflow.split('          script: |')[1].split('\n\n')[0];
  assert.match(block, /bash ci\/maestro-navigation\.sh "\$APP"/);
  assert.doesNotMatch(block, /if \[\[|case |enable-exclusive/);
});
