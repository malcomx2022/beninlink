import { appendFileSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const apps = ['mobile', 'mobile-livreur'];
const codes = new Set(['INVALID_CREDENTIALS', 'ROLE_MISMATCH', 'ACCOUNT_INACTIVE', 'READY', 'UNAVAILABLE']);
// Format du SDK drone-ssh 1.8.4 : export NAME=escapeArg(VALUE).
export const sshQuote = (value) => "'" + value.replaceAll("'", "'\\''") + "'";
const commandEscape = (value) => value.replaceAll('%', '%25').replaceAll('\r', '%0D').replaceAll('\n', '%0A');

export function prepare(env, mask) {
  const pairs = {};
  for (const [app, role] of [['mobile', 'MARCHAND'], ['mobile-livreur', 'LIVREUR']]) {
    const id = env[`MAESTRO_${role}_IDENTIFIANT`]?.trim();
    const password = env[`MAESTRO_${role}_MOT_DE_PASSE`];
    if (!id || !password || id.length > 4096 || password.length > 4096) {
      throw new Error('Configuration du compte de recette incomplète');
    }
    pairs[app] = { unique_id: id, password };
  }
  const payload = JSON.stringify(pairs);
  // Les secrets simples sont masqués par Actions ; les représentations JSON et
  // shell doivent aussi l'être, sans être publiées comme journal de diagnostic.
  mask(commandEscape(payload));
  mask(commandEscape(sshQuote(payload)));
  return payload;
}

export function collect(stdout) {
  const lines = stdout.split(/\r?\n/).filter((line) => line.startsWith('BENINLINK_RECETTE='));
  if (lines.length !== 1) throw new Error('Résultat du contrôle indisponible');
  const result = JSON.parse(lines[0].slice('BENINLINK_RECETTE='.length));
  if (result.schemaVersion !== 1 || !result.apps ||
      Object.keys(result).sort().join(',') !== 'apps,schemaVersion' ||
      Object.keys(result.apps).join(',') !== apps.join(',') ||
      apps.some((app) => !codes.has(result.apps[app]))) {
    throw new Error('Résultat du contrôle invalide');
  }
  return { schemaVersion: 1, apps: Object.fromEntries(apps.map((app) => [app, result.apps[app]])) };
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  try {
    if (process.argv[2] === 'prepare') {
      for (const name of ['RECETTE_SSH_HOST', 'RECETTE_SSH_USER', 'RECETTE_SSH_KEY']) {
        if (!process.env[name]) throw new Error('Configuration SSH de recette incomplète');
      }
      const payload = prepare(process.env, (value) => process.stdout.write(`::add-mask::${value}\n`));
      const php = readFileSync(new URL('./recette-comptes.php', import.meta.url), 'utf8').replace(/^<\?php\s*/, '');
      appendFileSync(process.env.GITHUB_ENV, `RECETTE_ACTORS=${payload}\nRECETTE_PHP=${Buffer.from(php).toString('base64')}\n`);
    } else if (process.argv[2] === 'collect' && process.argv[3]) {
      const result = collect(process.env.RECETTE_STDOUT ?? '');
      writeFileSync(process.argv[3], JSON.stringify(result, null, 2) + '\n', { mode: 0o600 });
      for (const app of apps) process.stdout.write(`${app}: ${result.apps[app]}\n`);
      if (apps.some((app) => result.apps[app] !== 'READY')) process.exitCode = 1;
    } else throw new Error('Commande de contrôle invalide');
  } catch {
    process.stderr.write('Contrôle de recette indisponible : vérifier la configuration ou le résultat.\n');
    process.exitCode = 1;
  }
}
