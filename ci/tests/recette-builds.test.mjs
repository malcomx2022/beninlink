import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, mkdtempSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { test } from 'node:test';
import { artifactUrl, diagnose, prepare, record, verify } from '../recette-builds.mjs';

// Git et les fichiers sont réels. Seules les métadonnées EAS/archives sont fictives.
const ids = ['11111111-1111-4111-8111-111111111111', '22222222-2222-4222-8222-222222222222'];
const apps = ['mobile', 'mobile-livreur'];
function fixture(t) {
  const dir = mkdtempSync(path.join(tmpdir(), 'beninlink-builds-'));
  t.after(() => rmSync(dir, { recursive: true, force: true }));
  const repo = path.join(dir, 'repo'); mkdirSync(repo);
  const git = (...args) => execFileSync('git', ['-C', repo, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
  git('init'); git('config', 'user.name', 'Test recette'); git('config', 'user.email', 'recette@example.test');
  for (const [i, app] of apps.entries()) {
    mkdirSync(path.join(repo, app));
    writeFileSync(path.join(repo, app, '.gitignore'), 'node_modules/\n.env\n.env.*\n!.env.example\nandroid/\nios/\n');
    writeFileSync(path.join(repo, app, 'app.json'), JSON.stringify({ expo: {
      slug: i === 0 ? 'beninlink-marchand' : 'beninlink-livreur',
      android: { package: i === 0 ? 'app.beninlink.marchand' : 'app.beninlink.livreur' },
      plugins: ['plugin-courant'], extra: { router: { test: 'conserver' } },
    } }));
    writeFileSync(path.join(repo, app, 'eas.json'), JSON.stringify({ build: {
      recette: { distribution: 'internal', android: { buildType: 'apk' }, env: { EXPO_PUBLIC_API_URL: 'https://recette.beninlink.app/api/v10' } },
      production: { env: { EXPO_PUBLIC_API_URL: 'https://beninlink.app/api/v10' } },
    } }));
    for (const name of ['package.json', 'package-lock.json']) writeFileSync(path.join(repo, app, name), '{"version":"1.0.0"}\n');
  }
  git('add', '.'); git('commit', '-m', 'source courante'); const source = git('rev-parse', 'HEAD');
  git('update-ref', 'refs/remotes/origin/main', source);
  for (const [i, app] of apps.entries()) {
    const filename = path.join(repo, app, 'app.json'); const appConfig = JSON.parse(readFileSync(filename));
    Object.assign(appConfig.expo, { owner: 'equipe-pilote', projectId: 'non-canonique', plugins: ['plugin-ancien'], extra: { eas: { projectId: ids[i] } } });
    appConfig.expo.android.permissions = ['android.permission.RECORD_AUDIO'];
    writeFileSync(filename, JSON.stringify(appConfig));
  }
  git('add', '.'); git('commit', '-m', 'trace EAS ancienne'); const config = git('rev-parse', 'HEAD');
  git('checkout', '--detach', source);
  const target = path.join(dir, 'build'); const proof = path.join(dir, 'preparation.json');
  const start = () => prepare(repo, source, config, target, proof);
  return { dir, repo, git, source, config, target, proof, start };
}
function easData(f) {
  return { id: '33333333-3333-4333-8333-333333333333', status: 'FINISHED', platform: 'ANDROID',
    distribution: 'INTERNAL', buildProfile: 'recette', gitCommitHash: f.source,
    appIdentifier: 'app.beninlink.marchand', app: { id: ids[0], slug: 'beninlink-marchand', ownerAccount: { name: 'equipe-pilote' } },
    artifacts: { buildUrl: 'https://expo.dev/artifacts/eas/exemple.apk' }, completedAt: '2026-10-11T15:00:00Z',
    initiatingActor: { displayName: 'DONNEE_PERSONNELLE_A_EXCLURE' }, logFiles: ['URL_PRIVEE_A_EXCLURE'],
  };
}
function collect(f, build, app = 'mobile') {
  const metadata = path.join(f.dir, 'eas-prive.json');
  const apk = path.join(f.dir, 'app.apk');
  const output = path.join(f.dir, 'rapport.json');
  writeFileSync(metadata, JSON.stringify(build)); writeFileSync(apk, Buffer.from([0x50, 0x4b, 0x03, 0x04, 0, 1, 2, 3]));
  return { output, run: () => record(f.target, f.proof, app, metadata, apk, output) };
}

test('prépare deux projets distincts sans copier plugins/permissions/projectId obsolètes et garde les locks', (t) => {
  const f = fixture(t); const original = f.git('status', '--porcelain');
  const proof = f.start();
  assert.equal(f.git('status', '--porcelain'), original);
  for (const [i, app] of apps.entries()) {
    const config = JSON.parse(readFileSync(path.join(f.target, app, 'app.json')));
    assert.equal(config.expo.owner, 'equipe-pilote');
    assert.equal(config.expo.extra.eas.projectId, ids[i]);
    assert.deepEqual(config.expo.plugins, ['plugin-courant']);
    assert.deepEqual(config.expo.extra.router, { test: 'conserver' });
    assert.equal(config.expo.projectId, undefined); assert.equal(config.expo.android.permissions, undefined);
    assert.equal(JSON.parse(readFileSync(path.join(f.target, app, 'eas.json'))).build.recette.environment, 'preview');
    assert.equal(readFileSync(path.join(f.target, app, 'package-lock.json'), 'utf8'), '{"version":"1.0.0"}\n');
  }
  assert.deepEqual(verify(f.target, f.proof), proof);
  assert.match(readFileSync(`${f.proof}.patch`, 'utf8'), /projectId/);
});

test('refuse une ancienne source ou un SHA incomplet avant création du checkout', (t) => {
  const f = fixture(t);
  for (const source of [f.config, f.source.slice(0, 7), 'main']) assert.throws(() => prepare(f.repo, source, f.config, f.target, f.proof));
  assert.equal(existsSync(f.target), false); assert.equal(existsSync(f.proof), false);
});

test('refuse les preuves dans le checkout et la réutilisation d’un dossier existant', (t) => {
  const f = fixture(t);
  assert.throws(() => prepare(f.repo, f.source, f.config, f.target, path.join(f.target, 'preuve.json')));
  mkdirSync(f.target);
  assert.throws(f.start, /existe déjà/);
});

for (const file of ['mobile/app.json', 'mobile/eas.json', 'mobile/package-lock.json', 'mobile/package.json', 'autre-code.ts']) {
  test(`refuse une modification après préparation : ${file}`, (t) => {
    const f = fixture(t); f.start(); writeFileSync(path.join(f.target, file), '{}\n');
    assert.throws(() => verify(f.target, f.proof));
  });
}

for (const file of ['mobile/.env', 'mobile-livreur/.env.local', 'mobile/android/fichier.gradle']) {
  test(`refuse un fichier ignoré qui pourrait changer le build : ${file}`, (t) => {
    const f = fixture(t); f.start(); mkdirSync(path.dirname(path.join(f.target, file)), { recursive: true });
    writeFileSync(path.join(f.target, file), 'factice');
    assert.throws(() => verify(f.target, f.proof), /ignoré/);
  });
}

test('refuse une preuve de lock falsifiée même si son fichier correspond', (t) => {
  const f = fixture(t); const proof = f.start();
  proof.apps.mobile.files['package-lock.json'] = 'hash-falsifie'; writeFileSync(f.proof, JSON.stringify(proof));
  assert.throws(() => verify(f.target, f.proof), /Dépendances/);
});

test('collecte le format EAS CLI objet ou tableau, sans acteur ni logs privés', (t) => {
  const f = fixture(t); f.start(); const c = collect(f, [easData(f)]); const report = c.run();
  assert.equal(artifactUrl(f.target, f.proof, 'mobile', path.join(f.dir, 'eas-prive.json')), report.apkUrl);
  assert.equal(report.buildId, easData(f).id); assert.equal(report.sourceSha, f.source);
  assert.match(report.apkSha256, /^[a-f0-9]{64}$/); assert.equal(report.apkBytes, 8);
  assert.doesNotMatch(readFileSync(c.output, 'utf8'), /DONNEE_PERSONNELLE|URL_PRIVEE|initiatingActor|logFiles/);
  rmSync(c.output); collect(f, easData(f)).run();
});

test('collecte le build livreur avec son propre projet et son identifiant natif', (t) => {
  const f = fixture(t); f.start(); const build = easData(f);
  build.app = { ...build.app, id: ids[1], slug: 'beninlink-livreur' };
  build.appIdentifier = 'app.beninlink.livreur';
  const result = collect(f, build, 'mobile-livreur').run();
  assert.equal(result.app, 'mobile-livreur'); assert.equal(result.projectId, ids[1]);
});

for (const [label, change] of [
  ['build en attente', b => { b.status = 'IN_PROGRESS'; }],
  ['autre source', b => { b.gitCommitHash = '0'.repeat(40); }],
  ['production', b => { b.buildProfile = 'production'; }],
  ['iOS', b => { b.platform = 'IOS'; }],
  ['mauvais projet', b => { b.app.id = ids[1]; }],
  ['mauvais propriétaire', b => { b.app.ownerAccount.name = 'autre-equipe'; }],
  ['mauvaise app', b => { b.appIdentifier = 'app.beninlink.livreur'; }],
  ['lien privé', b => { b.artifacts.buildUrl += '?token=NE_PAS_PUBLIER'; }],
  ['autre hôte', b => { b.artifacts.buildUrl = 'https://autre.test/fichier.apk'; }],
  ['date absente', b => { delete b.completedAt; }],
]) {
  test(`refuse des métadonnées EAS incompatibles : ${label}`, (t) => {
    const f = fixture(t); f.start(); const data = easData(f); change(data); const c = collect(f, data);
    assert.throws(c.run); assert.equal(existsSync(c.output), false);
  });
}

test('refuse plusieurs builds et un APK local inexploitable', (t) => {
  const f = fixture(t); f.start(); const c = collect(f, [easData(f), easData(f)]);
  assert.throws(c.run, /Un seul build/);
  const next = collect(f, easData(f)); writeFileSync(path.join(f.dir, 'app.apk'), 'ceci-n-est-pas-un-apk');
  assert.throws(next.run, /Archive APK/); assert.equal(existsSync(c.output), false);
});

const PRIVATE_TRAPS = ['TOKEN_NE_JAMAIS_PUBLIER_123', 'MOT_DE_PASSE_PRIVE_456', 'URL_SIGNEE_PRIVEE_789'];
function diagnostic(f, log, raw = { error: { message: '' }, token: PRIVATE_TRAPS[0] }, suffix = '') {
  const easFile = path.join(f.dir, `eas-prive${suffix}.json`);
  const logFile = path.join(f.dir, `eas-prive${suffix}.log`);
  const output = path.join(f.dir, `diagnostic${suffix}.json`);
  writeFileSync(easFile, typeof raw === 'string' ? raw : JSON.stringify(raw));
  writeFileSync(logFile, `${log}\nEXPO_TOKEN=${PRIVATE_TRAPS[0]}\npassword=${PRIVATE_TRAPS[1]}\nhttps://private.test/log?token=${PRIVATE_TRAPS[2]}\n`);
  return { easFile, logFile, output, run: () => diagnose(f.target, f.proof, 'mobile', easFile, logFile, output) };
}

for (const [code, message] of [
  ['EAS_AUTH', 'The EXPO_TOKEN is invalid or expired.'],
  ['EAS_AUTH', 'You must be logged in to use this command.'],
  ['EAS_AUTH', 'The specified token is not valid.'],
  ['EAS_PERMISSION', "You don't have the required permissions to perform this operation."],
  ['EAS_PERMISSION', 'Entity not authorized: AppEntity.'],
  ['EAS_QUOTA', 'You have reached the limit of Android builds on the Free plan.'],
  ['EAS_CREDENTIALS', 'Generating a new Keystore is not supported in --non-interactive mode.'],
  ['EAS_CREDENTIALS', 'Build credentials are missing.'],
  ['EAS_CREDENTIALS', 'Credentials are not available for this project.'],
  ['EAS_CONFIG', 'The Android package name in your app.json needs to be defined.'],
  ['EAS_NETWORK', 'fetch failed: ECONNRESET'],
  ['EAS_NATIVE_BUILD', 'Gradle build failed with unknown error.'],
  ['EAS_UNKNOWN', 'Unrecognized error with sensitive details.'],
  ['EAS_UNKNOWN', 'Running eas build --freeze-credentials: unrecognized error.'],
]) {
  test(`diagnostic fermé ${code}, sans publier de message ni de secret`, (t) => {
    const f = fixture(t); f.start(); const d = diagnostic(f, message);
    const report = d.run();
    assert.deepEqual(report, { schemaVersion: 1, app: 'mobile', sourceSha: f.source, code });
    const published = readFileSync(d.output, 'utf8');
    for (const value of [...PRIVATE_TRAPS, message]) assert.equal(published.includes(value), false);
    assert.doesNotMatch(published, /password|token|private\.test|error|message|logFiles|initiatingActor/i);
    assert.equal(readFileSync(d.logFile, 'utf8').includes(PRIVATE_TRAPS[0]), true, 'le fixture privé contient réellement le piège');
  });
}

test('les erreurs JSON et un JSON inexploitable restent privés', (t) => {
  const f = fixture(t); f.start();
  const d = diagnostic(f, '', { error: { message: `credentials missing: ${PRIVATE_TRAPS[1]}` }, env: { EXPO_TOKEN: PRIVATE_TRAPS[0] } });
  assert.equal(d.run().code, 'EAS_CREDENTIALS');
  const invalide = diagnostic(f, '', `JSON brisé ${PRIVATE_TRAPS[0]}`, '-invalide');
  assert.equal(invalide.run().code, 'EAS_UNKNOWN');
  for (const output of [d.output, invalide.output]) {
    for (const trap of PRIVATE_TRAPS) assert.equal(readFileSync(output, 'utf8').includes(trap), false);
  }
});

test('ne classe pas les mots de diagnostic cachés dans un acteur ou des variables JSON', (t) => {
  const f = fixture(t); f.start();
  const d = diagnostic(f, '', { initiatingActor: { displayName: 'EXPO_TOKEN invalid' }, env: { text: 'credentials missing' } });
  assert.equal(d.run().code, 'EAS_UNKNOWN');
});

test('publie une page construite seulement pour un build vérifié de la bonne source', (t) => {
  const f = fixture(t); f.start(); const build = easData(f); build.status = 'ERRORED';
  build.error = { errorCode: 'BUILD_FAILED', message: PRIVATE_TRAPS[0] };
  build.logFiles = [`https://private.test/${PRIVATE_TRAPS[1]}`];
  build.buildPage = `https://private.test/${PRIVATE_TRAPS[2]}`;
  const d = diagnostic(f, '', [build]); const report = d.run();
  assert.equal(report.code, 'EAS_NATIVE_BUILD'); assert.equal(report.buildId, build.id);
  assert.equal(report.projectId, ids[0]); assert.equal(report.platform, 'ANDROID');
  assert.equal(report.buildPage, `https://expo.dev/accounts/equipe-pilote/projects/beninlink-marchand/builds/${build.id}`);
  assert.deepEqual(Object.keys(report).sort(), ['app', 'buildId', 'buildPage', 'code', 'platform', 'projectId', 'schemaVersion', 'sourceSha'].sort());
  for (const trap of PRIVATE_TRAPS) assert.equal(readFileSync(d.output, 'utf8').includes(trap), false);
});

for (const [label, change] of [
  ['identifiant non UUID', b => { b.id = PRIVATE_TRAPS[0]; }],
  ['autre plateforme', b => { b.platform = 'IOS'; }],
  ['autre projet', b => { b.app.id = ids[1]; }],
  ['autre propriétaire', b => { b.app.ownerAccount.name = 'autre-equipe'; }],
  ['autre app', b => { b.appIdentifier = 'app.beninlink.livreur'; }],
  ['source manquante', b => { delete b.gitCommitHash; }],
  ['autre source', b => { b.gitCommitHash = '0'.repeat(40); }],
  ['profil production', b => { b.buildProfile = 'production'; }],
  ['distribution publique', b => { b.distribution = 'STORE'; }],
]) {
  test(`ne publie aucune identité de build non vérifié : ${label}`, (t) => {
    const f = fixture(t); f.start(); const build = easData(f); build.status = 'ERRORED'; change(build);
    assert.deepEqual(diagnostic(f, '', build).run(), { schemaVersion: 1, app: 'mobile', sourceSha: f.source, code: 'EAS_UNKNOWN' });
  });
}

test('la CLI diagnose ne publie que le rapport fermé et tait ses erreurs internes', (t) => {
  const f = fixture(t); f.start(); const d = diagnostic(f, `Credentials missing; password=${PRIVATE_TRAPS[1]}`);
  const script = path.resolve('ci/recette-builds.mjs');
  const stdout = execFileSync(process.execPath, [script, 'diagnose', f.target, f.proof, 'mobile', d.easFile, d.logFile, d.output], { encoding: 'utf8' });
  assert.equal(JSON.parse(stdout).code, 'EAS_CREDENTIALS');
  for (const trap of PRIVATE_TRAPS) assert.equal(stdout.includes(trap), false);
  try {
    execFileSync(process.execPath, [script, 'diagnose', f.target, `${f.proof}-${PRIVATE_TRAPS[0]}`, 'mobile', d.easFile, d.logFile, d.output], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
    assert.fail('preuve inexistante acceptée');
  } catch (error) {
    assert.equal(error.status, 1);
    assert.match(error.stderr, /Diagnostic EAS indisponible/);
    for (const trap of PRIVATE_TRAPS) assert.equal(error.stderr.includes(trap), false);
  }
});

test('le workflow diagnostique les fichiers privés sans les archiver', () => {
  const workflow = readFileSync('.github/workflows/eas-recette.yml', 'utf8');
  assert.match(workflow, /recette-builds\.mjs" diagnose .*eas-prive\.json.*eas-prive\.log.*diagnostic\.json/);
  assert.match(workflow, /if: failure\(\) && steps\.eas-build\.outcome == 'failure'/);
  const published = workflow.slice(workflow.indexOf('- name: Diagnostic EAS sans données privées'));
  assert.match(published, /path: \$\{\{ runner\.temp \}\}\/recette\/diagnostic\.json/);
  assert.doesNotMatch(published, /(?:path:|^\s+\$\{\{ runner\.temp \}\}\/recette\/).*eas-prive/m);
});
