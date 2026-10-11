import assert from 'node:assert/strict';
import { mkdtempSync, mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { test } from 'node:test';

const root = path.resolve(import.meta.dirname, '../..');
const runner = path.join(root, 'ci/maestro.sh');

// On exécute le vrai shell. Seul l'outil Android externe est simulé : ses appels,
// leur environnement et leurs codes de sortie restent observables.
function fixture(t) {
  const dir = mkdtempSync(path.join(tmpdir(), 'beninlink-maestro-'));
  t.after(() => rmSync(dir, { recursive: true, force: true }));
  const bin = path.join(dir, 'bin');
  mkdirSync(bin);
  const calls = path.join(dir, 'calls.jsonl');
  writeFileSync(path.join(bin, 'maestro'), `#!/usr/bin/env node
const fs = require('node:fs');
const args = process.argv.slice(2);
fs.appendFileSync(process.env.CALLS, JSON.stringify({ args, id: process.env.MAESTRO_IDENTIFIANT, password: process.env.MAESTRO_MOT_DE_PASSE }) + '\\n');
const output = args[args.indexOf('--output') + 1];
if (args.includes('--output')) { fs.mkdirSync(require('node:path').dirname(output), {recursive:true}); fs.writeFileSync(output, '<testsuites/>'); }
const writing = args.at(-1).includes('/flows/');
process.exit(Number(writing ? process.env.WRITE_EXIT || 0 : process.env.READ_EXIT || 0));
`, { mode: 0o755 });
  const env = { ...process.env, PATH: `${bin}:${process.env.PATH}`, CALLS: calls,
    MAESTRO_IDENTIFIANT: 'identifiant-factice', MAESTRO_MOT_DE_PASSE: 'mot-de-passe-factice' };
  const run = (args, overrides = {}) => spawnSync('bash', [runner, ...args], {
    cwd: root, env: { ...env, ...overrides }, encoding: 'utf8', timeout: 5000,
  });
  const invocations = () => {
    try { return readFileSync(calls, 'utf8').trim().split('\n').filter(Boolean).map(JSON.parse); }
    catch (e) { if (e.code === 'ENOENT') return []; throw e; }
  };
  return { run, invocations, output: path.join(dir, 'reports'), dir, bin };
}

test('refuse une configuration absente avant tout appel, sans afficher de secret', (t) => {
  const f = fixture(t);
  for (const missing of ['MAESTRO_IDENTIFIANT', 'MAESTRO_MOT_DE_PASSE']) {
    const result = f.run(['check'], { [missing]: '' });
    assert.notEqual(result.status, 0);
    assert.match(result.stderr, /Configuration du compte de recette incomplète/);
    assert.doesNotMatch(result.stdout + result.stderr, /identifiant-factice|mot-de-passe-factice/);
  }
  assert.deepEqual(f.invocations(), []);
});

test('le précontrôle valide ne lance pas Maestro', (t) => {
  const f = fixture(t);
  assert.equal(f.run(['check']).status, 0);
  assert.deepEqual(f.invocations(), []);
});

for (const app of ['mobile', 'mobile-livreur']) {
  test(`${app} : lecture seule par défaut, secrets hors des arguments`, (t) => {
    const f = fixture(t);
    assert.equal(f.run(['run', app, f.output]).status, 0);
    const calls = f.invocations();
    assert.equal(calls.length, 1);
    assert.equal(calls[0].args.at(-1), `${app}/.maestro`);
    assert.equal(calls[0].id, 'identifiant-factice');
    assert.equal(calls[0].password, 'mot-de-passe-factice');
    assert.doesNotMatch(JSON.stringify(calls[0].args), /identifiant-factice|mot-de-passe-factice/);
    assert.equal(readFileSync(path.join(f.output, 'lecture.xml'), 'utf8'), '<testsuites/>');
  });

  test(`${app} : une lecture refusée arrête les écritures et garde son échec`, (t) => {
    const f = fixture(t);
    assert.equal(f.run(['run', app, f.output, 'true'], { READ_EXIT: '7' }).status, 7);
    assert.equal(f.invocations().length, 1);
    assert.equal(readFileSync(path.join(f.output, 'lecture.xml'), 'utf8'), '<testsuites/>');
  });

  test(`${app} : écriture explicite, rapport distinct et échec propagé`, (t) => {
    const f = fixture(t);
    assert.equal(f.run(['run', app, f.output, 'true'], { WRITE_EXIT: '9' }).status, 9);
    const calls = f.invocations();
    assert.equal(calls.length, 2);
    assert.match(calls[1].args.at(-1), /\/flows\/10-/);
    const readReport = calls[0].args[calls[0].args.indexOf('--output') + 1];
    const writeReport = calls[1].args[calls[1].args.indexOf('--output') + 1];
    assert.notEqual(readReport, writeReport);
    assert.equal(readFileSync(readReport, 'utf8'), '<testsuites/>');
    assert.equal(readFileSync(writeReport, 'utf8'), '<testsuites/>');
  });
}

test('refuse un autre dossier ou une option d’écriture invalide avant Maestro', (t) => {
  const f = fixture(t);
  for (const [app, writing] of [['web', 'false'], ['mobile', 'oui']]) {
    assert.notEqual(f.run(['run', app, f.output, writing]).status, 0);
  }
  assert.deepEqual(f.invocations(), []);
});

for (const available of [true, false]) {
  test(`diagnostic ADB ${available ? 'disponible' : 'refusé'} : garde l'échec, nettoie le XML et ne publie aucun champ`, (t) => {
    const f = fixture(t);
    writeFileSync(path.join(f.bin, 'adb'), `#!/usr/bin/env node
const fs = require('node:fs');
const args = process.argv.slice(2);
if (process.env.ADB_REFUSE === 'true') process.exit(1);
if (args[0] === 'pull') fs.writeFileSync(args[2], '<hierarchy><node package="app.beninlink.marchand" resource-id="login-identifiant" text="identifiant-factice"/><node package="app.beninlink.marchand" resource-id="login-erreur" text="Clé d’API invalide."/></hierarchy>');
`, { mode: 0o755 });
    const result = f.run(['run', 'mobile', f.output, 'true'], {
      READ_EXIT: '7', ADB_REFUSE: String(!available), RUNNER_TEMP: f.dir,
    });
    assert.equal(result.status, 7);
    assert.equal(f.invocations().length, 1);
    const report = readFileSync(path.join(f.output, 'connexion-diagnostic.json'), 'utf8');
    assert.equal(JSON.parse(report).code, available ? 'API_KEY_REJECTED' : 'UI_UNREADABLE');
    assert.doesNotMatch(report + result.stdout + result.stderr, /identifiant-factice|mot-de-passe-factice/);
    assert.equal(readdirSync(f.dir).filter(name => name.startsWith('beninlink-login.')).length, 0);
  });
}
