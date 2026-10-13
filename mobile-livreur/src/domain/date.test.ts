import { formatDate } from './date';

describe('dates du colis en français au fuseau du contrat serveur', () => {
  it('garde le jour civil quelle que soit la zone de l’appareil', () => {
    expect(formatDate('2026-10-13')).toBe('13/10/2026');
    expect(formatDate('2026-10-13 00:00:00')).toBe('13/10/2026');
  });

  it('convertit un évènement ISO UTC au Bénin, y compris à minuit', () => {
    expect(formatDate('2026-10-12T23:30:00.000000Z', true)).toMatch(/^13\/10\/2026.*00:30$/);
    expect(formatDate('2026-10-13 08:45:00', true)).toMatch(/^13\/10\/2026.*08:45$/);
  });

  it('ne montre pas Invalid Date ni une date déplacée pour une valeur absente ou invalide', () => {
    for (const value of [null, undefined, '', 'inconnu', '2026-02-30', '2026-13-01', '2026-00-01']) {
      expect(formatDate(value)).toBe('—');
    }
    expect(formatDate('2028-02-29')).toBe('29/02/2028');
  });
});
