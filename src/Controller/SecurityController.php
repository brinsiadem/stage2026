<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/connect/google', name: 'app_google_connect')]
    public function connectGoogle(Request $request): RedirectResponse
    {
        [$clientId, $clientSecret] = $this->getGoogleCredentials();

        if ($clientId === '' || $clientSecret === '') {
            $this->addFlash('warning', 'Ajoutez GOOGLE_CLIENT_ID et GOOGLE_CLIENT_SECRET dans .env pour activer Google.');

            return $this->redirectToRoute('app_login');
        }

        $state = bin2hex(random_bytes(24));
        $request->getSession()->set('google_oauth_state', $state);

        $redirectUri = $this->getGoogleRedirectUri();
        $authorizationUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);

        return $this->redirect($authorizationUrl);
    }

    #[Route('/connect/google/check', name: 'app_google_check')]
    public function checkGoogle(
        Request $request,
        HttpClientInterface $httpClient,
        UserRepository $userRepository,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        Security $security,
    ): Response {
        [$clientId, $clientSecret] = $this->getGoogleCredentials();

        $expectedState = $request->getSession()->remove('google_oauth_state');
        $receivedState = $request->query->get('state');

        if (!$expectedState || !hash_equals($expectedState, (string) $receivedState)) {
            $this->addFlash('danger', 'Connexion Google refusee: verification de securite invalide.');

            return $this->redirectToRoute('app_login');
        }

        if ($request->query->has('error')) {
            $this->addFlash('warning', 'Connexion Google annulee.');

            return $this->redirectToRoute('app_login');
        }

        $code = $request->query->get('code');

        if (!is_string($code) || $code === '' || $clientId === '' || $clientSecret === '') {
            $this->addFlash('danger', 'Google n a pas retourne de code de connexion valide.');

            return $this->redirectToRoute('app_login');
        }

        try {
            $redirectUri = $this->getGoogleRedirectUri();
            $tokenData = $httpClient->request('POST', 'https://oauth2.googleapis.com/token', [
                'body' => [
                    'code' => $code,
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'redirect_uri' => $redirectUri,
                    'grant_type' => 'authorization_code',
                ],
            ])->toArray(false);

            $accessToken = $tokenData['access_token'] ?? null;

            if (!is_string($accessToken) || $accessToken === '') {
                throw new \RuntimeException('Missing Google access token.');
            }

            $googleUser = $httpClient->request('GET', 'https://openidconnect.googleapis.com/v1/userinfo', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                ],
            ])->toArray(false);
        } catch (ExceptionInterface|\RuntimeException $exception) {
            $this->addFlash('danger', 'Impossible de terminer la connexion Google. Verifiez vos identifiants OAuth.');

            return $this->redirectToRoute('app_login');
        }

        $email = $googleUser['email'] ?? null;

        if (!is_string($email) || $email === '') {
            $this->addFlash('danger', 'Google n a pas fourni d adresse email.');

            return $this->redirectToRoute('app_login');
        }

        if (($googleUser['email_verified'] ?? true) === false) {
            $this->addFlash('danger', 'Votre adresse email Google doit etre verifiee.');

            return $this->redirectToRoute('app_login');
        }

        $user = $userRepository->findOneBy(['email' => $email]);

        if (!$user instanceof User) {
            $user = new User();
            $user->setEmail($email);
            $user->setFirstname($this->normalizeGoogleName($googleUser['given_name'] ?? null, $email));
            $user->setLastname($this->normalizeGoogleName($googleUser['family_name'] ?? null, 'Google'));
            $user->setPassword($passwordHasher->hashPassword($user, bin2hex(random_bytes(32))));

            $entityManager->persist($user);
            $entityManager->flush();
        }

        $response = $security->login($user, 'form_login', 'main');

        return $response ?? $this->redirectToRoute('app_finance_dashboard');
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }

    /** @return array{0: string, 1: string} */
    private function getGoogleCredentials(): array
    {
        return [
            trim((string) ($_SERVER['GOOGLE_CLIENT_ID'] ?? $_ENV['GOOGLE_CLIENT_ID'] ?? '')),
            trim((string) ($_SERVER['GOOGLE_CLIENT_SECRET'] ?? $_ENV['GOOGLE_CLIENT_SECRET'] ?? '')),
        ];
    }

    private function getGoogleRedirectUri(): string
    {
        $configuredRedirectUri = trim((string) ($_SERVER['GOOGLE_REDIRECT_URI'] ?? $_ENV['GOOGLE_REDIRECT_URI'] ?? ''));

        if ($configuredRedirectUri !== '') {
            return $configuredRedirectUri;
        }

        return $this->generateUrl('app_google_check', [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function normalizeGoogleName(mixed $value, string $fallback): string
    {
        $name = is_string($value) ? trim($value) : '';

        if ($name === '') {
            $name = trim(strtok($fallback, '@') ?: $fallback);
        }

        return substr($name, 0, 80);
    }
}
