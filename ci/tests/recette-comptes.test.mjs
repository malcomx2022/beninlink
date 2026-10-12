import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { test } from 'node:test';
import { collect, prepare, sshQuote } from '../recette-comptes.mjs';

test('transport SDK : apostrophes, retours ligne et substitutions restent des données', () => {
  const password = "factice'\"$(exit 73)`exit 74`\n%texte";
  const masks = [];
  const payload = prepare({
    MAESTRO_MARCHAND_IDENTIFIANT: ' uid-factice ', MAESTRO_MARCHAND_MOT_DE_PASSE: password,
    MAESTRO_LIVREUR_IDENTIFIANT: 'uid-livreur', MAESTRO_LIVREUR_MOT_DE_PASSE: password,
  }, (value) => masks.push(value));
  const transport = spawnSync('bash', ['-c', `export RECETTE_ACTORS=${sshQuote(payload)}\nprintf '%s' "$RECETTE_ACTORS"`], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
  assert.equal(transport.status, 0);
  assert.equal(transport.stdout, payload);
  assert.equal(JSON.parse(payload).mobile.password, password);
  assert.equal(JSON.parse(payload).mobile.unique_id, 'uid-factice');
  assert.deepEqual(masks, [payload.replaceAll('%', '%25'), sshQuote(payload).replaceAll('%', '%25')]);
});

test('paire incomplète : refuse sans publier ni transmettre la première paire', () => {
  const masks = [];
  assert.throws(() => prepare({ MAESTRO_MARCHAND_IDENTIFIANT: 'factice', MAESTRO_MARCHAND_MOT_DE_PASSE: 'secret-factice' }, (value) => masks.push(value)), /incomplète/);
  assert.deepEqual(masks, []);
});

test('collecte : uniquement les deux codes, sans bruit du transport', () => {
  const report = { schemaVersion: 1, apps: { mobile: 'INVALID_CREDENTIALS', 'mobile-livreur': 'READY' } };
  assert.deepEqual(collect(`bannière SSH\nBENINLINK_RECETTE=${JSON.stringify(report)}\nfin\n`), report);
});

test('collecte : refuse les champs privés, acteurs libres, codes inconnus et sorties ambiguës', () => {
  for (const report of [
    { schemaVersion: 1, apps: { mobile: 'READY', 'mobile-livreur': 'READY' }, unique_id: 'factice' },
    { schemaVersion: 1, apps: { mobile: 'READY', 'mobile-livreur': 'READY', admin: 'READY' } },
    { schemaVersion: 1, apps: { mobile: 'secret-factice', 'mobile-livreur': 'READY' } },
    { schemaVersion: 1, apps: null },
  ]) assert.throws(() => collect(`BENINLINK_RECETTE=${JSON.stringify(report)}`));
  assert.throws(() => collect('erreur privée'));
  assert.throws(() => collect('BENINLINK_RECETTE={}\nBENINLINK_RECETTE={}'));
});
