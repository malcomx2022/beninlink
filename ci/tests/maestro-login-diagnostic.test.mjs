import assert from 'node:assert/strict';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { test } from 'node:test';

const tool = path.resolve(import.meta.dirname, '../maestro-login-diagnostic.py');
const escape = (s) => s.replaceAll('&', '&amp;').replaceAll('"', '&quot;').replaceAll('<', '&lt;');
const node = (text, app = 'marchand') => `<node package="app.beninlink.${app}" resource-id="login-erreur" text="${escape(text)}"/>`;
function run(t, xml, app = 'mobile') {
  const dir = mkdtempSync(path.join(tmpdir(), 'beninlink-diagnostic-'));
  t.after(() => rmSync(dir, { recursive: true, force: true }));
  const input = path.join(dir, 'private.xml');
  const output = path.join(dir, 'public.json');
  if (xml !== null) writeFileSync(input, xml);
  const result = spawnSync('python3', [tool, app, input, output], {
    encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], timeout: 5000,
  });
  assert.equal(result.status, 0, result.stderr);
  const report = JSON.parse(readFileSync(output, 'utf8'));
  assert.deepEqual(Object.keys(report).sort(), ['app', 'code', 'schemaVersion']);
  assert.equal(report.app, app);
  assert.doesNotMatch(JSON.stringify(report) + result.stdout + result.stderr, /secret-factice|personne@exemple|clé-factice/);
  return report.code;
}

for (const [text, expected] of [
  ["Clé d'API invalide.", 'API_KEY_REJECTED'],
  ['Invalid API key.', 'API_KEY_REJECTED'],
  ["Les informations d'identification ne correspondent pas", 'CREDENTIALS_REJECTED'],
  ["Les informations d’identification ne correspondent pas", 'CREDENTIALS_REJECTED'],
  ['Credentials not match', 'CREDENTIALS_REJECTED'],
  ['Trop de tentatives de connexion. Veuillez réessayer dans 48 secondes.', 'RATE_LIMITED'],
  ['Too many login attempts. Please try again in 48 seconds.', 'RATE_LIMITED'],
  ['Connexion au serveur impossible.', 'NETWORK_ERROR'],
  ['La requête a expiré. Vérifiez votre connexion.', 'NETWORK_ERROR'],
  ['Réponse inattendue du serveur (HTTP 502).', 'HTTP_ERROR'],
  ['Erreur serveur (HTTP 500).', 'HTTP_ERROR'],
  ['Une erreur inattendue est survenue.', 'UNEXPECTED_APP_ERROR'],
  ['Une erreur inconnue : secret-factice personne@exemple clé-factice', 'OTHER_LOGIN_ERROR'],
]) {
  test(`classe un message sans l'exporter : ${expected}`, (t) => {
    assert.equal(run(t, `<hierarchy>${node(text)}</hierarchy>`), expected);
  });
}

test('ignore les champs du compte et lit les enfants du View livreur', (t) => {
  const xml = `<hierarchy><node package="app.beninlink.livreur" resource-id="login-identifiant" text="personne@exemple"/>
    <node package="app.beninlink.livreur" resource-id="login-mot-de-passe" text="secret-factice"/>
    <node package="app.beninlink.livreur" resource-id="app.beninlink.livreur:id/login-erreur" text="">
      <node text="Clé d'API invalide."/>
    </node></hierarchy>`;
  assert.equal(run(t, xml, 'mobile-livreur'), 'API_KEY_REJECTED');
});
test('une absence de message ne prouve pas la connexion', (t) => {
  assert.equal(run(t, '<hierarchy><node text="Tableau de bord"/></hierarchy>'), 'NO_LOGIN_ERROR_VISIBLE');
});
test('ignore un identifiant identique dans une autre application', (t) => {
  assert.equal(run(t, `<hierarchy>${node("Clé d'API invalide.", 'autre')}</hierarchy>`), 'NO_LOGIN_ERROR_VISIBLE');
});
test('refuse les cibles ambiguës', (t) => {
  assert.equal(run(t, `<hierarchy>${node("Clé d'API invalide.")}${node('secret-factice')}</hierarchy>`), 'AMBIGUOUS_LOGIN_ERROR');
});
for (const xml of [null, '<hierarchy><node', '<autre/>', '<!DOCTYPE hierarchy [<!ENTITY x "secret-factice">]><hierarchy/>', 'x'.repeat(2 * 1024 * 1024 + 1)]) {
  test('source absente/invalide/excessive : rapport fermé sans données', (t) => {
    assert.equal(run(t, xml), 'UI_UNREADABLE');
  });
}
