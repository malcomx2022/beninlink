/** Lot 16 : garde du parcours Android d'inscription vide.
 * Vrai écran → vrais modules auth/client ; aucune requête ni navigation OTP.
 */
import { fireEvent, render, screen } from '@testing-library/react-native';

import SignUpScreen from '../../app/(auth)/signup';
import { t } from '../i18n';
import { installFetch } from '../testing/fetchMock';

const mockReplace = jest.fn();
jest.mock('expo-router', () => ({ useRouter: () => ({ replace: mockReplace }) }));
jest.mock('react-native-safe-area-context', () => ({
  useSafeAreaInsets: () => ({ top: 0, bottom: 24, left: 0, right: 0 }),
}));
jest.mock('../api/config', () => ({
  API_BASE_URL: 'https://example.test/api/v10',
  API_KEY: 'cle-api-test',
  REQUEST_TIMEOUT_MS: 20_000,
}));

it('reste sur l’inscription vide, affiche les refus et ne demande ni création ni SMS', async () => {
  const fetchMock = installFetch();
  mockReplace.mockReset();
  await render(<SignUpScreen />);

  await fireEvent.press(screen.getByRole('button', { name: t('auth.createAccount') }));

  expect(await screen.findByText(t('auth.signupCorrectionHint'))).toBeTruthy();
  expect(screen.getAllByText(t('errors.requiredField')).length).toBeGreaterThan(0);
  expect(screen.getByRole('button', { name: t('auth.createAccount') })).toBeTruthy();
  expect(fetchMock).not.toHaveBeenCalled();
  expect(mockReplace).not.toHaveBeenCalled();
});
