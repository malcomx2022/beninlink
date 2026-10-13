/** Les dates de colis suivent le fuseau du contrat serveur, au Bénin. */
const parcelTimeZone = 'Africa/Porto-Novo';

export function formatDate(value: string | null | undefined, withTime = false): string {
  if (!value) return '—';
  // Une date civile est une date, sans conversion de fuseau. Un timestamp base
  // sans indicatif est déjà au fuseau serveur (UTC+1), contrairement à l'ISO UTC.
  const dateOnly = /^\d{4}-\d{2}-\d{2}$/.test(value);
  const databaseTime = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value);
  if (!dateOnly && !databaseTime && !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/.test(value)) return '—';
  const input = dateOnly ? `${value}T12:00:00+01:00` : databaseTime ? `${value.replace(' ', 'T')}+01:00` : value;
  const date = new Date(input);
  if (!Number.isFinite(date.getTime())) return '—';
  // Date accepte le 30 février en le reportant en mars : refuser cette entrée.
  const year = Number(value.slice(0, 4));
  const month = Number(value.slice(5, 7));
  const day = Number(value.slice(8, 10));
  if (day < 1 || day > new Date(Date.UTC(year, month, 0)).getUTCDate() || month < 1 || month > 12) return '—';
  const formatted = new Intl.DateTimeFormat('fr-FR', {
    timeZone: parcelTimeZone, day: '2-digit', month: '2-digit', year: 'numeric',
    ...(withTime && !dateOnly ? { hour: '2-digit', minute: '2-digit', hour12: false } : {}),
  }).format(date);
  return formatted;
}
