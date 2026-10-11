/** S146 : écran → session, API et client réels ; fetch et navigation/native simulés. */
import type { ReactNode } from 'react';
import { Text } from 'react-native';
import { act, fireEvent, render, screen } from '@testing-library/react-native';
import * as SecureStore from 'expo-secure-store';
import ShopsScreen from '../../app/(app)/shops';
import { clearToken, setToken } from '../api/session';
import { SessionProvider, useSession } from '../session/SessionProvider';
import { t } from '../i18n';
import { fetchCalls, installFetch, jsonResponse, ok } from '../testing/fetchMock';

jest.mock('../api/config', () => ({ API_BASE_URL: 'https://example.test/api/v10', API_KEY: 'cle-api-test', REQUEST_TIMEOUT_MS: 20_000 }));
let mockFocused = true;
jest.mock('expo-router', () => ({
  Link: ({ children, asChild }: { children: ReactNode; asChild?: boolean }) => {
    const { Text: NativeText } = jest.requireActual<typeof import('react-native')>('react-native');
    return asChild ? children : <NativeText>{children}</NativeText>;
  },
  useFocusEffect: (callback: () => void | (() => void)) => {
    const React = jest.requireActual<typeof import('react')>('react');
    const focused = mockFocused;
    React.useEffect(() => focused ? callback() : undefined, [callback, focused]);
  },
}));
jest.mock('expo-secure-store', () => ({ getItemAsync: jest.fn(), setItemAsync: jest.fn(), deleteItemAsync: jest.fn() }));
jest.mock('../push', () => ({ desabonnerAppareil: jest.fn() }));

const shop = { id: 17, name: 'Boutique pilote', contact_no: '2290197000000', address: 'Cotonou' };
let fetchMock: jest.Mock;
function Compte() {
  const { loading, user } = useSession();
  if (loading) return <Text>session en cours</Text>;
  return user ? <ShopsScreen /> : <Text>session fermée</Text>;
}
function arbre() { return <SessionProvider><Compte /></SessionProvider>; }
function reads() { return fetchCalls(fetchMock).filter((c) => c.path.startsWith('shops/')); }
function deferred() {
  let resolve!: (value: Response) => void;
  const promise = new Promise<Response>((r) => { resolve = r; });
  return { promise, resolve };
}
function refreshControl() {
  // Le ScrollView natif du preset garde ce contrôle dans ses props.
  const native = screen.root?.queryAll((node) => !!node.props.refreshControl, { includeSelf: true })[0]?.props.refreshControl;
  if (!native) throw new Error('Contrôle natif de rafraîchissement absent.');
  return native;
}
async function refresh() {
  await act(async () => { await refreshControl().props.onRefresh(); });
}

beforeEach(async () => {
  jest.resetAllMocks(); mockFocused = true;
  jest.mocked(SecureStore.getItemAsync).mockResolvedValue(null);
  jest.mocked(SecureStore.setItemAsync).mockResolvedValue(undefined);
  jest.mocked(SecureStore.deleteItemAsync).mockResolvedValue(undefined);
  await clearToken(); await setToken('jeton-pilote');
  fetchMock = installFetch();
  fetchMock.mockImplementation(async (url: string) => url.endsWith('/profile') ? ok({ user: { id: 7, name: 'Compte pilote' } }) : ok({ shops: [shop] }));
});

it('attend une lecture confirmée avant de dire vide et garde la création accessible', async () => {
  const original = fetchMock.getMockImplementation()!; const pending = deferred();
  fetchMock.mockImplementation((url: string) => url.includes('shops/') ? pending.promise : original(url));
  await render(arbre()); await screen.findByText(t('shops.newShop'));
  try {
    expect(screen.getByText(t('common.loading'))).toBeTruthy();
    expect(screen.queryByText(t('shops.empty'))).toBeNull();
  } finally { await act(async () => pending.resolve(ok({ shops: [shop] }))); }
  expect(await screen.findByText(shop.name)).toBeTruthy();
  expect(reads()[0]).toMatchObject({ path: 'shops/index?page=1', method: 'GET', headers: { Authorization: 'Bearer jeton-pilote' } });
});

it('dit vide seulement après un succès vide', async () => {
  const original = fetchMock.getMockImplementation()!;
  fetchMock.mockImplementation((url: string) => url.includes('shops/') ? Promise.resolve(ok({ shops: [] })) : original(url));
  await render(arbre());
  expect(await screen.findByText(t('shops.empty'))).toBeTruthy();
  expect(screen.queryByText(t('common.loading'))).toBeNull();
});

it.each(['réseau', '503'])('reprend un premier refus (%s) par GET sans afficher une fausse liste vide', async (incident) => {
  const original = fetchMock.getMockImplementation()!; let first = true;
  fetchMock.mockImplementation((url: string) => {
    if (url.includes('shops/') && first) { first = false; return incident === 'réseau' ? Promise.reject(new TypeError('offline')) : Promise.resolve(jsonResponse(503, { message: 'Lecture refusée.' })); }
    return original(url);
  });
  await render(arbre());
  const retry = await screen.findByRole('button', { name: t('common.retry') });
  expect(screen.queryByText(t('shops.empty'))).toBeNull();
  await fireEvent.press(retry);
  expect(await screen.findByText(shop.name)).toBeTruthy();
  expect(reads().map((c) => [c.method, c.path])).toEqual([['GET', 'shops/index?page=1'], ['GET', 'shops/index?page=1']]);
});

it('conserve la liste confirmée pendant une actualisation puis accepte sa suppression', async () => {
  const original = fetchMock.getMockImplementation()!;
  await render(arbre()); await screen.findByText(shop.name);
  const pending = deferred();
  fetchMock.mockImplementation((url: string) => url.includes('shops/') ? pending.promise : original(url));
  try {
    // Ne pas attendre le GET : le geste déclenche une lecture encore en cours.
    await act(async () => { refreshControl().props.onRefresh(); });
    expect(screen.getByText(shop.name)).toBeTruthy();
    expect(refreshControl().props.refreshing).toBe(true);
  } finally { await act(async () => pending.resolve(ok({ shops: [] }))); }
  expect(await screen.findByText(t('shops.empty'))).toBeTruthy();
  expect(screen.queryByText(shop.name)).toBeNull();
  expect(refreshControl().props.refreshing).toBe(false);
});

it('conserve les boutiques après un refus d’actualisation et propose une reprise', async () => {
  const original = fetchMock.getMockImplementation()!;
  await render(arbre()); await screen.findByText(shop.name);
  fetchMock.mockImplementation((url: string) => url.includes('shops/') ? Promise.resolve(jsonResponse(503, { message: 'Lecture refusée.' })) : original(url));
  await refresh();
  expect(await screen.findByText('Lecture refusée.')).toBeTruthy();
  expect(screen.getByText(shop.name)).toBeTruthy();
  fetchMock.mockImplementation(original);
  await fireEvent.press(screen.getByRole('button', { name: t('common.retry') }));
  expect(screen.queryByText('Lecture refusée.')).toBeNull();
  expect(screen.getByText(shop.name)).toBeTruthy();
});

it.each(['succès', 'erreur'])('ignore une ancienne lecture (%s) après retour du formulaire', async (result) => {
  const original = fetchMock.getMockImplementation()!; const pending = deferred();
  fetchMock.mockImplementation((url: string) => url.includes('shops/') ? pending.promise : original(url));
  const view = await render(arbre()); await screen.findByText(t('shops.newShop'));
  try {
    mockFocused = false; await view.rerender(arbre());
    const updated = { ...shop, name: 'Boutique modifiée' };
    fetchMock.mockImplementation((url: string) => url.includes('shops/') ? Promise.resolve(ok({ shops: [updated] })) : original(url));
    mockFocused = true; await view.rerender(arbre());
    expect(await screen.findByText(updated.name)).toBeTruthy();
  } finally { await act(async () => pending.resolve(result === 'succès' ? ok({ shops: [shop] }) : jsonResponse(503, { message: 'Ancienne erreur.' }))); }
  expect(screen.getByText('Boutique modifiée')).toBeTruthy();
  expect(screen.queryByText(shop.name)).toBeNull();
  expect(screen.queryByText('Ancienne erreur.')).toBeNull();
  expect(reads()).toHaveLength(2);
});

it('ignore une actualisation dépassée par une lecture plus récente', async () => {
  const original = fetchMock.getMockImplementation()!;
  await render(arbre()); await screen.findByText(shop.name);
  const pending = deferred();
  fetchMock.mockImplementation((url: string) => url.includes('shops/') ? pending.promise : original(url));
  try {
    await act(async () => { refreshControl().props.onRefresh(); });
    fetchMock.mockImplementation((url: string) => url.includes('shops/') ? Promise.resolve(ok({ shops: [{ ...shop, name: 'Boutique récente' }] })) : original(url));
    await refresh(); expect(await screen.findByText('Boutique récente')).toBeTruthy();
  } finally { await act(async () => pending.resolve(ok({ shops: [shop] }))); }
  expect(screen.getByText('Boutique récente')).toBeTruthy();
  expect(screen.queryByText(shop.name)).toBeNull();
});

it('parcourt toutes les pages du contrat S78', async () => {
  const original = fetchMock.getMockImplementation()!;
  fetchMock.mockImplementation((url: string) => {
    if (!url.includes('shops/')) return original(url);
    const page = Number(new URL(url).searchParams.get('page'));
    return Promise.resolve(ok({ shops: [{ ...shop, id: page, name: `Boutique page ${page}` }] }, { page: { current: page, per_page: 10, last: 2, total: 2 } }));
  });
  await render(arbre()); await screen.findByText('Boutique page 2');
  expect(screen.getByText('Boutique page 1')).toBeTruthy();
  expect(reads().map((c) => c.path)).toEqual(['shops/index?page=1', 'shops/index?page=2']);
});

it('ne présente pas une première page comme complète après le refus de la suivante', async () => {
  const original = fetchMock.getMockImplementation()!;
  fetchMock.mockImplementation((url: string) => {
    if (!url.includes('shops/')) return original(url);
    return Promise.resolve(url.endsWith('page=1') ? ok({ shops: [shop] }, { page: { current: 1, per_page: 10, last: 2, total: 2 } }) : jsonResponse(503, { message: 'Deuxième page refusée.' }));
  });
  await render(arbre());
  expect(await screen.findByText('Deuxième page refusée.')).toBeTruthy();
  expect(screen.queryByText(shop.name)).toBeNull();
  expect(screen.queryByText(t('shops.empty'))).toBeNull();
  expect(screen.getByRole('button', { name: t('common.retry') })).toBeTruthy();
});

it('ferme la session après un 401 du serveur (S144)', async () => {
  const original = fetchMock.getMockImplementation()!;
  fetchMock.mockImplementation((url: string) => url.includes('shops/') ? Promise.resolve(jsonResponse(401, { message: 'Non authentifié.' })) : original(url));
  await render(arbre());
  expect(await screen.findByText('session fermée')).toBeTruthy();
  expect(SecureStore.deleteItemAsync).toHaveBeenCalledWith('beninlink.merchant.token');
});
