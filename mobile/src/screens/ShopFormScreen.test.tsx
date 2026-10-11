/** S146 : écran → vraie session / modules d'API / client ; fetch et natif simulés. */
import { Text } from 'react-native';
import { act, fireEvent, render, screen, userEvent } from '@testing-library/react-native';
import * as SecureStore from 'expo-secure-store';
import ShopFormScreen from '../../app/(app)/shop/[id]';
import { clearToken, getToken, setToken } from '../api/session';
import { SessionProvider, useSession } from '../session/SessionProvider';
import { t } from '../i18n';
import { champ } from '../testing/fields';
import { fetchCalls, installFetch, jsonResponse, ok } from '../testing/fetchMock';

jest.mock('../api/config', () => ({ API_BASE_URL: 'https://example.test/api/v10', API_KEY: 'cle-api-test', REQUEST_TIMEOUT_MS: 20_000 }));
const mockBack = jest.fn();
const mockNavigation = { setOptions: jest.fn() };
let mockId = '17';
jest.mock('expo-router', () => ({
  useLocalSearchParams: () => ({ id: mockId }),
  useNavigation: () => mockNavigation,
  useRouter: () => ({ back: mockBack }),
}));
jest.mock('expo-secure-store', () => ({ getItemAsync: jest.fn(), setItemAsync: jest.fn(), deleteItemAsync: jest.fn() }));
jest.mock('../push', () => ({ desabonnerAppareil: jest.fn() }));

const shop = { id: 17, name: 'Boutique pilote', contact_no: '2290197000000', address: 'Cotonou' };
let fetchMock: jest.Mock;
function Compte() {
  const { loading, user } = useSession();
  if (loading) return <Text>session en cours</Text>;
  return user ? <ShopFormScreen /> : <Text>session fermée</Text>;
}
function arbre() { return <SessionProvider><Compte /></SessionProvider>; }
async function ouvrir() { return render(arbre()); }
async function chargee() { await screen.findByDisplayValue(shop.name); }
function writes() { return fetchCalls(fetchMock).filter((c) => c.method !== 'GET'); }
function enregistrer() { return screen.getByRole('button', { name: t('common.save') }); }
function supprimer() { return screen.getByRole('button', { name: t('common.delete') }); }

beforeEach(async () => {
  jest.resetAllMocks();
  mockId = '17';
  jest.mocked(SecureStore.getItemAsync).mockResolvedValue(null);
  jest.mocked(SecureStore.setItemAsync).mockResolvedValue(undefined);
  jest.mocked(SecureStore.deleteItemAsync).mockResolvedValue(undefined);
  await clearToken();
  await setToken('jeton-pilote');
  fetchMock = installFetch();
  fetchMock.mockImplementation(async (url: string) => {
    if (url.endsWith('/profile')) return ok({ user: { id: 7, name: 'Compte pilote' } });
    if (url.includes('shops/edit/')) return ok({ shop });
    return ok([]);
  });
});

it('signale le chargement et interdit les écritures avant la réponse', async () => {
  const original = fetchMock.getMockImplementation()!;
  let resolve!: (value: Response) => void;
  fetchMock.mockImplementation((url: string) => url.includes('shops/edit/') ? new Promise<Response>((r) => { resolve = r; }) : original(url));
  await ouvrir();
  await screen.findByText(t('shops.name'));
  try {
    expect(screen.getByText(t('common.loading'))).toBeTruthy();
    expect(champ(t('shops.name'))).toHaveProp('editable', false);
    expect(enregistrer()).toBeDisabled();
    expect(supprimer()).toBeDisabled();
    expect(writes()).toEqual([]);
  } finally { await act(async () => resolve(ok({ shop }))); }
  await chargee();
  expect(enregistrer()).toBeEnabled();
});

it.each(['réseau', '503', '404'])('bloque le formulaire après un refus (%s) et réessaie uniquement la lecture', async (incident) => {
  const original = fetchMock.getMockImplementation()!;
  let refused = false;
  fetchMock.mockImplementation((url: string) => {
    if (url.includes('shops/edit/') && !refused) {
      refused = true;
      return incident === 'réseau' ? Promise.reject(new TypeError('offline')) : Promise.resolve(jsonResponse(Number(incident), { success: false, message: 'Lecture refusée.', data: [] }));
    }
    return original(url);
  });
  await ouvrir();
  await screen.findByRole('button', { name: t('common.retry') });
  expect(champ(t('shops.name'))).toHaveProp('editable', false);
  expect(enregistrer()).toBeDisabled();
  expect(supprimer()).toBeDisabled();
  await fireEvent.press(enregistrer());
  await fireEvent.press(supprimer());
  expect(writes()).toEqual([]);
  await fireEvent.press(screen.getByRole('button', { name: t('common.retry') }));
  await chargee();
  expect(champ(t('shops.name'))).toHaveProp('editable', true);
  expect(writes()).toEqual([]);
  expect(fetchCalls(fetchMock).map((c) => c.path)).toEqual(['profile', 'shops/edit/17', 'shops/edit/17']);
});

it.each(['invalide', '0'])('termine une route invalide (%s) sans lire ni écrire une boutique', async (id) => {
  mockId = id;
  await ouvrir();
  expect(await screen.findByText('Cette boutique est indisponible.')).toBeTruthy();
  expect(screen.queryByText(t('common.loading'))).toBeNull();
  expect(enregistrer()).toBeDisabled();
  expect(supprimer()).toBeDisabled();
  expect(fetchCalls(fetchMock).map((c) => c.path)).toEqual(['profile']);
});

it('réinitialise la route et ignore une réponse tardive de la boutique quittée', async () => {
  const original = fetchMock.getMockImplementation()!;
  let resolve!: (value: Response) => void;
  fetchMock.mockImplementation((url: string) => url.endsWith('shops/edit/17') ? new Promise<Response>((r) => { resolve = r; }) : original(url));
  const view = await ouvrir();
  await screen.findByText(t('shops.name'));
  const next = { ...shop, id: 18, name: 'Autre boutique' };
  fetchMock.mockImplementation(async (url: string) => url.endsWith('shops/edit/18') ? ok({ shop: next }) : original(url));
  try {
    mockId = '18';
    await view.rerender(arbre());
    expect(await screen.findByDisplayValue(next.name)).toBeTruthy();
  } finally { await act(async () => resolve(ok({ shop }))); }
  expect(champ(t('shops.name'))).toHaveProp('value', next.name);
  await fireEvent.press(enregistrer());
  expect(writes()).toHaveLength(1);
  expect(writes()[0]).toMatchObject({ method: 'PUT', path: 'shops/update/18', body: { name: next.name, status: 1 } });
});

it('oublie les saisies et la confirmation de la boutique précédente pendant la lecture d’une autre', async () => {
  const original = fetchMock.getMockImplementation()!;
  const view = await ouvrir(); await chargee();
  await fireEvent.changeText(champ(t('shops.name')), 'Saisie non enregistrée');
  await fireEvent.press(supprimer());
  let resolve!: (value: Response) => void;
  fetchMock.mockImplementation((url: string) => url.endsWith('shops/edit/18') ? new Promise<Response>((r) => { resolve = r; }) : original(url));
  mockId = '18';
  await view.rerender(arbre());
  try {
    expect(champ(t('shops.name'))).toHaveProp('value', '');
    expect(screen.queryByText(t('shops.confirmDelete'))).toBeNull();
    expect(enregistrer()).toBeDisabled();
    expect(supprimer()).toBeDisabled();
  } finally { await act(async () => resolve(ok({ shop: { ...shop, id: 18, name: 'Autre boutique' } }))); }
  expect(await screen.findByDisplayValue('Autre boutique')).toBeTruthy();
  expect(writes()).toEqual([]);
});

it('suspend la modification pendant la confirmation et la restaure après annulation', async () => {
  await ouvrir(); await chargee();
  await fireEvent.press(supprimer());
  expect(screen.getByText(t('shops.confirmDelete'))).toBeTruthy();
  expect(enregistrer()).toBeDisabled();
  expect(champ(t('shops.name'))).toHaveProp('editable', false);
  await fireEvent.press(enregistrer());
  expect(writes()).toEqual([]);
  await fireEvent.press(screen.getByRole('button', { name: t('common.cancel') }));
  expect(enregistrer()).toBeEnabled();
  expect(champ(t('shops.name'))).toHaveProp('editable', true);
});

it('conserve la boutique après un refus de suppression puis exige une nouvelle confirmation', async () => {
  const original = fetchMock.getMockImplementation()!;
  let refused = false;
  fetchMock.mockImplementation((url: string) => {
    if (url.endsWith('shops/delete/17') && !refused) { refused = true; return Promise.resolve(jsonResponse(503, { success: false, message: 'Suppression refusée.', data: [] })); }
    return original(url);
  });
  await ouvrir(); await chargee();
  await fireEvent.press(supprimer());
  await fireEvent.press(screen.getByRole('button', { name: t('common.confirm') }));
  expect(await screen.findByText('Suppression refusée.')).toBeTruthy();
  expect(mockBack).not.toHaveBeenCalled();
  expect(screen.queryByText(t('shops.confirmDelete'))).toBeNull();
  await fireEvent.press(supprimer());
  await fireEvent.press(screen.getByRole('button', { name: t('common.confirm') }));
  expect(writes().map((c) => ({ method: c.method, path: c.path }))).toEqual([{ method: 'DELETE', path: 'shops/delete/17' }, { method: 'DELETE', path: 'shops/delete/17' }]);
  expect(mockBack).toHaveBeenCalledTimes(1);
});

it('rend une validation 422 corrigeable sans quitter le formulaire', async () => {
  const original = fetchMock.getMockImplementation()!;
  fetchMock.mockImplementation((url: string) => url.endsWith('shops/update/17') ? Promise.resolve(jsonResponse(422, { success: false, message: 'Corrigez la boutique.', data: { message: { contact_no: ['Numéro invalide.'] } } })) : original(url));
  await ouvrir(); await chargee();
  await fireEvent.press(enregistrer());
  expect(await screen.findByText('Numéro invalide.')).toBeTruthy();
  expect(champ(t('shops.phone'))).toHaveProp('editable', true);
  expect(mockBack).not.toHaveBeenCalled();
});

it('ferme la session sur un 401 pendant la lecture', async () => {
  const original = fetchMock.getMockImplementation()!;
  fetchMock.mockImplementation((url: string) => url.includes('shops/edit/') ? Promise.resolve(jsonResponse(401, { success: false, message: 'Session expirée.', data: [] })) : original(url));
  await ouvrir();
  expect(await screen.findByText('session fermée')).toBeTruthy();
  expect(await getToken()).toBeNull();
  expect(writes()).toEqual([]);
});

it('crée une boutique sans lecture préalable et envoie le statut serveur attendu', async () => {
  mockId = 'new';
  await ouvrir();
  await screen.findByText(t('shops.name'));
  await fireEvent.changeText(champ(t('shops.name')), ' Nouvelle boutique ');
  await fireEvent.changeText(champ(t('shops.phone')), '01 97 00 00 00');
  await fireEvent.changeText(champ(t('shops.address')), ' Cotonou ');
  await fireEvent.press(enregistrer());
  expect(fetchCalls(fetchMock).map((c) => c.path)).toEqual(['profile', 'shops/store']);
  expect(writes()[0]).toMatchObject({ method: 'POST', body: { name: 'Nouvelle boutique', contact_no: '0197000000', address: 'Cotonou', status: 1 } });
  expect(mockBack).toHaveBeenCalledTimes(1);
});

it('ne quitte pas la nouvelle boutique quand une ancienne modification se termine', async () => {
  const original = fetchMock.getMockImplementation()!;
  let resolve!: (value: Response) => void;
  fetchMock.mockImplementation((url: string) => {
    if (url.endsWith('shops/update/17')) return new Promise<Response>((r) => { resolve = r; });
    if (url.endsWith('shops/edit/18')) return Promise.resolve(ok({ shop: { ...shop, id: 18, name: 'Autre boutique' } }));
    return original(url);
  });
  const view = await ouvrir(); await chargee();
  await userEvent.setup().press(enregistrer());
  try {
    mockId = '18';
    await view.rerender(arbre());
    expect(await screen.findByDisplayValue('Autre boutique')).toBeTruthy();
  } finally { await act(async () => resolve(ok([]))); }
  expect(mockBack).not.toHaveBeenCalled();
  expect(writes()).toHaveLength(1);
  expect(writes()[0]?.path).toBe('shops/update/17');
});

it('bloque deux pressions dans le même tour et fige les champs pendant le PUT', async () => {
  const original = fetchMock.getMockImplementation()!;
  const resolves: ((value: Response) => void)[] = [];
  fetchMock.mockImplementation((url: string) => url.endsWith('shops/update/17') ? new Promise<Response>((r) => { resolves.push(r); }) : original(url));
  await ouvrir(); await chargee();
  // Deux activations accessibles natives avant que React ne désactive le bouton.
  const onClick = enregistrer().props.onClick as (event: { nativeEvent: object; currentTarget: number; target: number }) => void;
  expect(typeof onClick).toBe('function');
  const event = { nativeEvent: {}, currentTarget: 1, target: 1 };
  await act(async () => { onClick(event); onClick(event); });
  try {
    expect(writes()).toHaveLength(1);
    expect(champ(t('shops.name'))).toHaveProp('editable', false);
    expect(supprimer()).toBeDisabled();
  } finally { await act(async () => { for (const resolve of resolves) resolve(ok([])); }); }
  expect(mockBack).toHaveBeenCalledTimes(1);
});
