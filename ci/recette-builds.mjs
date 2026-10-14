#!/usr/bin/env node
// Préparation Git et collecte EAS hors ligne. Aucun secret lu, aucun build lancé.
import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const APPS = {
  mobile: { slug: 'beninlink-marchand', identifier: 'app.beninlink.marchand' },
  'mobile-livreur': { slug: 'beninlink-livreur', identifier: 'app.beninlink.livreur' },
};
const API_URL = 'https://recette.beninlink.app/api/v10';
const SHA = /^[a-f0-9]{40}$/;
const UUID = /^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/;
function requireThat(condition, message) { if (!condition) throw new Error(message); }
function git(repo, ...args) {
  return execFileSync('git', ['-C', repo, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trimEnd();
}
function json(file) { return JSON.parse(readFileSync(file, 'utf8')); }
function bytesHash(bytes) { return createHash('sha256').update(bytes).digest('hex'); }
function fileHash(file) { return bytesHash(readFileSync(file)); }
function outside(file, directory) {
  const relative = path.relative(path.resolve(directory), path.resolve(file));
  requireThat(relative.startsWith(`..${path.sep}`) || path.isAbsolute(relative), 'Les preuves doivent être hors du checkout de build.');
}
function writeJson(file, value) {
  writeFileSync(file, `${JSON.stringify(value, null, 2)}\n`, { flag: 'wx', mode: 0o600 });
}
function readAt(repo, sha, file) { return JSON.parse(git(repo, 'show', `${sha}:${file}`)); }

function expected(repo, sourceSha, configSha) {
  requireThat(SHA.test(sourceSha) && SHA.test(configSha), 'Deux SHA Git complets attendus.');
  requireThat(git(repo, 'rev-parse', `${sourceSha}^{commit}`) === sourceSha, 'Source Git indisponible.');
  requireThat(git(repo, 'rev-parse', `${configSha}^{commit}`) === configSha, 'Configuration Git indisponible.');
  const apps = {};
  for (const [app, identity] of Object.entries(APPS)) {
    const current = readAt(repo, sourceSha, `${app}/app.json`);
    const traced = readAt(repo, configSha, `${app}/app.json`);
    const eas = readAt(repo, sourceSha, `${app}/eas.json`);
    requireThat(current.expo?.slug === identity.slug && current.expo?.android?.package === identity.identifier, 'Identité native inattendue.');
    requireThat(traced.expo?.slug === identity.slug, 'Configuration EAS associée à une autre app.');
    const owner = traced.expo?.owner;
    const projectId = traced.expo?.extra?.eas?.projectId;
    requireThat(typeof owner === 'string' && /^[a-zA-Z0-9_-]+$/.test(owner) && UUID.test(projectId ?? ''), 'Lien EAS incomplet ou invalide.');
    requireThat(!current.expo.owner || current.expo.owner === owner, 'Le propriétaire EAS courant diffère de la trace.');
    requireThat(!current.expo.extra?.eas?.projectId || current.expo.extra.eas.projectId === projectId, 'Le projet EAS courant diffère de la trace.');
    const profile = eas.build?.recette;
    requireThat(profile?.distribution === 'internal' && profile?.android?.buildType === 'apk' && profile?.env?.EXPO_PUBLIC_API_URL === API_URL, 'Profil recette APK/API inattendu.');
    requireThat(!Object.hasOwn(profile.env, 'EXPO_PUBLIC_API_KEY'), 'La clé API doit rester dans les variables EAS.');
    current.expo.owner = owner;
    current.expo.extra = { ...current.expo.extra, eas: { ...current.expo.extra?.eas, projectId } };
    profile.environment = 'preview';
    apps[app] = { owner, projectId, ...identity, files: {
      'app.json': `${JSON.stringify(current, null, 2)}\n`,
      'eas.json': `${JSON.stringify(eas, null, 2)}\n`,
    } };
  }
  requireThat(apps.mobile.projectId !== apps['mobile-livreur'].projectId, 'Les deux apps doivent avoir des projets EAS distincts.');
  return apps;
}

export function prepare(repo, sourceSha, configSha, target, proofFile) {
  // Tout valider avant de créer/modifier un checkout.
  const apps = expected(repo, sourceSha, configSha);
  requireThat(git(repo, 'rev-parse', 'refs/remotes/origin/main') === sourceSha, 'La source doit être le main récupéré : git fetch origin avant préparation.');
  requireThat(!existsSync(target), 'Le checkout de destination existe déjà.');
  outside(target, repo); outside(proofFile, target);
  requireThat(!existsSync(proofFile) && !existsSync(`${proofFile}.patch`), 'Les fichiers de preuve existent déjà.');
  git(repo, 'worktree', 'add', '--detach', path.resolve(target), sourceSha);
  const manifest = { schemaVersion: 1, sourceSha, configSha, apps: {} };
  for (const [app, info] of Object.entries(apps)) {
    const files = {};
    for (const [name, contents] of Object.entries(info.files)) {
      writeFileSync(path.join(target, app, name), contents);
      files[name] = bytesHash(contents);
    }
    for (const name of ['package.json', 'package-lock.json']) files[name] = fileHash(path.join(target, app, name));
    manifest.apps[app] = { owner: info.owner, projectId: info.projectId, slug: info.slug, appIdentifier: info.identifier, files };
  }
  writeJson(proofFile, manifest);
  const patch = git(target, 'diff', '--', ...Object.keys(APPS).flatMap(app => [`${app}/app.json`, `${app}/eas.json`]));
  writeFileSync(`${proofFile}.patch`, `${patch}\n`, { flag: 'wx', mode: 0o600 });
  verify(target, proofFile);
  return manifest;
}

export function verify(target, proofFile) {
  outside(proofFile, target);
  const manifest = json(proofFile);
  requireThat(manifest.schemaVersion === 1, 'Format de preuve inconnu.');
  const apps = expected(target, manifest.sourceSha, manifest.configSha);
  requireThat(git(target, 'rev-parse', 'HEAD') === manifest.sourceSha, 'Le checkout ne correspond plus à la source préparée.');
  const allowed = new Set(Object.keys(APPS).flatMap(app => [`${app}/app.json`, `${app}/eas.json`]));
  for (const entry of git(target, 'status', '--porcelain=v1', '--untracked-files=all').split('\n').filter(Boolean)) {
    const file = entry.slice(3);
    requireThat(allowed.has(file), 'Le checkout contient une modification hors configuration EAS autorisée.');
  }
  for (const [app, info] of Object.entries(apps)) {
    const proof = manifest.apps?.[app];
    requireThat(proof?.owner === info.owner && proof?.projectId === info.projectId && proof?.slug === info.slug && proof?.appIdentifier === info.identifier, 'Identité de la preuve incohérente.');
    for (const [name, contents] of Object.entries(info.files)) {
      const hash = bytesHash(contents);
      requireThat(proof.files?.[name] === hash && fileHash(path.join(target, app, name)) === hash, 'Configuration préparée modifiée depuis sa preuve.');
    }
    for (const name of ['package.json', 'package-lock.json']) {
      const original = execFileSync('git', ['-C', target, 'show', `${manifest.sourceSha}:${app}/${name}`], { stdio: ['ignore', 'pipe', 'pipe'] });
      const hash = bytesHash(original);
      requireThat(proof.files?.[name] === hash && fileHash(path.join(target, app, name)) === hash, 'Dépendances différentes de la source Git.');
    }
    const ignored = git(target, 'ls-files', '--others', '--ignored', '--exclude-standard', '--', `${app}/.env`, `${app}/.env.*`, `${app}/android`, `${app}/ios`);
    requireThat(!ignored, 'Environnement local ou dossier natif ignoré présent dans le checkout de build.');
  }
  return manifest;
}

function validatedBuild(target, proofFile, app, easFile) {
  requireThat(Object.hasOwn(APPS, app), 'App inconnue.');
  outside(easFile, target);
  const manifest = verify(target, proofFile);
  const raw = json(easFile);
  const build = Array.isArray(raw) ? (requireThat(raw.length === 1, 'Un seul build EAS attendu.'), raw[0]) : raw;
  const identity = manifest.apps[app];
  requireThat(build?.status === 'FINISHED' && build?.platform === 'ANDROID' && build?.distribution === 'INTERNAL' && build?.buildProfile === 'recette', 'Build Android recette FINISHED attendu.');
  requireThat(build.gitCommitHash === manifest.sourceSha, 'SHA source EAS différent du checkout préparé.');
  requireThat(UUID.test(build.id ?? '') && build.app?.id === identity.projectId && build.app?.slug === identity.slug && build.app?.ownerAccount?.name === identity.owner && build.appIdentifier === identity.appIdentifier, 'Build EAS associé à une autre app ou un autre projet.');
  const url = new URL(build.artifacts?.buildUrl);
  requireThat(url.origin === 'https://expo.dev' && url.pathname.startsWith('/artifacts/eas/') && url.pathname.endsWith('.apk') && !url.username && !url.password && !url.search && !url.hash, 'Lien public APK EAS attendu, sans paramètre sensible.');
  requireThat(typeof build.completedAt === 'string' && Number.isFinite(Date.parse(build.completedAt)), 'Date de fin EAS absente ou invalide.');
  return { manifest, build, identity, url };
}

export function artifactUrl(target, proofFile, app, easFile) {
  return validatedBuild(target, proofFile, app, easFile).url.href;
}

export function record(target, proofFile, app, easFile, apkFile, outputFile) {
  outside(apkFile, target); outside(outputFile, target);
  requireThat(!existsSync(outputFile), 'Le rapport de build existe déjà.');
  const { manifest, build, identity, url } = validatedBuild(target, proofFile, app, easFile);
  const bytes = readFileSync(apkFile);
  requireThat(bytes.length > 4 && bytes[0] === 0x50 && bytes[1] === 0x4b && bytes[2] === 0x03 && bytes[3] === 0x04, 'Archive APK locale attendue.');
  // Liste explicite : ni initiatingActor, ni logFiles, ni environnements exportés.
  const report = {
    schemaVersion: 1, app, sourceSha: manifest.sourceSha, configSha: manifest.configSha,
    projectId: identity.projectId, owner: identity.owner, appIdentifier: identity.appIdentifier,
    buildId: build.id, status: build.status, completedAt: build.completedAt,
    buildPage: `https://expo.dev/accounts/${identity.owner}/projects/${identity.slug}/builds/${build.id}`,
    apkUrl: url.href, apkSha256: bytesHash(bytes), apkBytes: bytes.length, files: identity.files,
  };
  writeJson(outputFile, report);
  return report;
}

// Les sorties EAS peuvent porter jetons, URL signées, acteurs et variables.
// Elles ne servent qu'à choisir un code fermé ; aucune portion n'est publiée.
const EAS_FAILURES = [
  ['EAS_AUTH', /(?:expo[_ -]?token[^\n]{0,120}(?:invalid|expired|not valid)|(?:invalid|expired)[^\n]{0,80}expo[_ -]?token|invalid_token|(?:access|authentication|specified) token[^\n]{0,80}(?:invalid|expired|not valid)|not logged in|must be logged in|authentication (?:failed|required)|unauthenticated)/i],
  ['EAS_PERMISSION', /(?:not authorized|not authorised|permission(?:s)? (?:denied|required)|(?:do not|don't|does not|doesn't) have[^\n]{0,80}permission|forbidden|access denied)/i],
  ['EAS_QUOTA', /(?:build (?:quota|limit)|(?:maximum|monthly|month|quota|limit)[^\n]{0,100}(?:builds|exceeded)|(?:free|starter|production) plan[^\n]{0,100}(?:builds|limit)|too many (?:builds|concurrent))/i],
  ['EAS_CREDENTIALS', /(?:credentials?[^\n]{0,120}(?:missing|invalid|not configured|not available|not set up|non.interactive|cannot|could not|not found)|(?:missing|invalid)[^\n]{0,80}credentials?|(?:keystore|signing key)[^\n]{0,120}(?:missing|invalid|not found|non.interactive|generat|not configured)|(?:generat|create)[^\n]{0,100}(?:keystore|credentials)|freeze.credentials[^\n]{0,80}(?:failed|invalid|missing|cannot|requires))/i],
  ['EAS_CONFIG', /(?:invalid[^\n]{0,80}(?:app\.json|app\.config|eas\.json|build profile|project)|(?:app\.json|app\.config|eas\.json|build profile|projectId|android\.package)[^\n]{0,120}(?:invalid|missing|not found|required|must be|needs to be)|(?:environment variable|api key)[^\n]{0,100}(?:missing|not set|not defined|not configured)|config(?:uration)? validation|failed to (?:read|resolve) (?:app|project) config)/i],
  ['EAS_NETWORK', /(?:ENOTFOUND|ECONNRESET|ECONNREFUSED|ETIMEDOUT|EAI_AGAIN|network request failed|fetch failed|socket hang up|connection timed out|unable to (?:connect|resolve)|request[^\n]{0,80}timed out)/i],
  ['EAS_NATIVE_BUILD', /(?:gradle build failed|gradle[^\n]{0,80}(?:failed|failure)|build failed|BUILD_FAILED|build process failed)/i],
];

function privateText(file) {
  try { return readFileSync(file, 'utf8').slice(0, 2 * 1024 * 1024); }
  catch { return ''; }
}

/** Diagnostic d'un échec : liste explicite, sans messages/logs EAS ni URL fournie. */
export function diagnose(target, proofFile, app, easFile, logFile, outputFile) {
  requireThat(Object.hasOwn(APPS, app), 'App inconnue.');
  for (const file of [easFile, logFile, outputFile]) outside(file, target);
  const manifest = verify(target, proofFile);
  let raw;
  try { raw = JSON.parse(privateText(easFile)); } catch { /* La CLI échoue parfois avant le JSON. */ }
  const build = Array.isArray(raw) && raw.length === 1 ? raw[0] : raw && !Array.isArray(raw) ? raw : null;
  // Ne pas scanner acteurs/environnements arbitraires de l'objet JSON.
  const errors = build ? JSON.stringify({ error: build.error, errors: build.errors, message: build.message }) : '';
  const text = `${privateText(logFile)}\n${errors}`;
  const identity = manifest.apps[app];
  const sameBuild = build?.platform === 'ANDROID' && UUID.test(build.id ?? '')
    && build.gitCommitHash === manifest.sourceSha && build.distribution === 'INTERNAL'
    && build.buildProfile === 'recette' && build.app?.id === identity.projectId
    && build.app?.slug === identity.slug && build.app?.ownerAccount?.name === identity.owner
    && build.appIdentifier === identity.appIdentifier;
  const code = EAS_FAILURES.find(([, pattern]) => pattern.test(text))?.[0]
    ?? (sameBuild && build.status === 'ERRORED' ? 'EAS_NATIVE_BUILD' : 'EAS_UNKNOWN');
  const report = { schemaVersion: 1, app, sourceSha: manifest.sourceSha, code };
  if (sameBuild) Object.assign(report, {
    buildId: build.id, projectId: identity.projectId, platform: 'ANDROID',
    buildPage: `https://expo.dev/accounts/${identity.owner}/projects/${identity.slug}/builds/${build.id}`,
  });
  writeJson(outputFile, report);
  return report;
}

if (process.argv[1] && import.meta.url === pathToFileURL(path.resolve(process.argv[1])).href) {
  try {
    const [command, ...args] = process.argv.slice(2);
    if (command === 'prepare' && args.length === 4) {
      const [sourceSha, configSha, target, proof] = args;
      prepare(git(process.cwd(), 'rev-parse', '--show-toplevel'), sourceSha, configSha, target, proof);
    } else if (command === 'verify' && args.length === 2) verify(...args);
    else if (command === 'url' && args.length === 4) console.log(artifactUrl(...args));
    else if (command === 'record' && args.length === 6) record(...args);
    else if (command === 'diagnose' && args.length === 6) console.log(JSON.stringify(diagnose(...args)));
    else throw new Error('Usage : recette-builds.mjs prepare SOURCE CONFIG CHECKOUT PREUVE | verify CHECKOUT PREUVE | url CHECKOUT PREUVE APP EAS_JSON | record CHECKOUT PREUVE APP EAS_JSON APK RAPPORT | diagnose CHECKOUT PREUVE APP EAS_JSON EAS_LOG RAPPORT');
    if (command !== 'url' && command !== 'diagnose') console.log('Contrôle de recette réussi.');
  } catch (error) {
    // Ne pas rendre le contenu brut d'un JSON/CLI externe dans un journal public.
    const message = process.argv[2] === 'diagnose' ? 'Diagnostic EAS indisponible.'
      : error instanceof SyntaxError || error instanceof TypeError || error.status !== undefined ? 'Données ou objets Git indisponibles/inexploitables.' : error.message;
    console.error(`Échec du contrôle de recette : ${message}`);
    process.exitCode = 1;
  }
}
