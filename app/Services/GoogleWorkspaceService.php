<?php

namespace App\Services;

use App\Contracts\GoogleWorkspaceAuthenticator;
use Google\Client;
use GuzzleHttp\Client as HttpClient;
use RuntimeException;

class GoogleWorkspaceService implements GoogleWorkspaceAuthenticator
{
    private Client $client;

    private string $clientId;

    private string $domain;

    private string $callback;

    /** @param array<string, mixed> $config */
    public function __construct(array $config)
    {
        $this->clientId = trim((string) ($config['client_id'] ?? ''));
        $clientSecret = (string) ($config['client_secret'] ?? '');
        $this->domain = strtolower(trim((string) ($config['workspace_domain'] ?? 'moe.gov.my')));
        $appUrl = rtrim((string) ($config['app_url'] ?? ''), '/');
        $parts = parse_url($appUrl);

        if ($this->clientId === '' || $clientSecret === '' || ! is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])
            || isset($parts['user'], $parts['pass'], $parts['query'], $parts['fragment'])
            || ! in_array($parts['path'] ?? '', ['', '/'], true)
            || ! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/D', $this->domain)) {
            throw new RuntimeException('Konfigurasi Google Workspace belum lengkap.');
        }

        $this->callback = $appUrl.'/auth/google/callback';
        $this->client = new Client();
        $this->client->setClientId($this->clientId);
        $this->client->setClientSecret($clientSecret);
        $this->client->setRedirectUri($this->callback);
        $this->client->setScopes(['openid', 'email', 'profile']);
        $this->client->setHttpClient(new HttpClient(['timeout' => 15, 'connect_timeout' => 5]));
    }

    public function begin(): array
    {
        $pending = [
            'state' => $this->random(),
            'nonce' => $this->random(),
            'verifier' => $this->random(),
            'created_at' => time(),
            'client_id' => $this->clientId,
        ];
        $parameters = [
            'client_id' => $this->clientId,
            'redirect_uri' => $this->callback,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $pending['state'],
            'nonce' => $pending['nonce'],
            'hd' => $this->domain,
            'prompt' => 'select_account',
            'code_challenge' => $this->base64Url(hash('sha256', $pending['verifier'], true)),
            'code_challenge_method' => 'S256',
        ];

        return [
            'pending' => $pending,
            'redirect_url' => 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986),
        ];
    }

    public function complete(string $code, string $state, array $pending): array
    {
        if ($code === '' || strlen($code) > 8192 || ! $this->validPending($pending)
            || ! hash_equals($pending['state'], $state)) {
            throw new RuntimeException('Permintaan log masuk tidak sah atau sudah luput.');
        }

        $token = $this->client->fetchAccessTokenWithAuthCode($code, $pending['verifier']);
        if (! is_array($token) || isset($token['error']) || ! is_string($token['id_token'] ?? null)) {
            throw new RuntimeException('Pengesahan Google gagal.');
        }
        $claims = $this->client->verifyIdToken($token['id_token']);
        if (! is_array($claims)) {
            throw new RuntimeException('Token Google tidak sah.');
        }

        return $this->validateClaims($claims, $pending['nonce']);
    }

    /** @param array<string, mixed> $claims */
    public function validateClaims(array $claims, string $nonce): array
    {
        $email = strtolower((string) ($claims['email'] ?? ''));
        $domain = strrchr($email, '@');

        if (($claims['aud'] ?? null) !== $this->clientId
            || ! in_array($claims['iss'] ?? null, ['https://accounts.google.com', 'accounts.google.com'], true)
            || ! is_int($claims['exp'] ?? null) || $claims['exp'] <= time()
            || ! is_int($claims['iat'] ?? null) || $claims['iat'] > time() + 60
            || (isset($claims['azp']) && $claims['azp'] !== $this->clientId)
            || ! is_string($claims['nonce'] ?? null) || ! hash_equals($nonce, $claims['nonce'])
            || ($claims['email_verified'] ?? null) !== true
            || ($claims['hd'] ?? null) !== $this->domain
            || ! is_string($claims['sub'] ?? null) || $claims['sub'] === '' || strlen($claims['sub']) > 255
            || ! filter_var($email, FILTER_VALIDATE_EMAIL) || $domain === false || substr($domain, 1) !== $this->domain) {
            throw new RuntimeException('Akaun Google Workspace tidak dibenarkan.');
        }

        return ['sub' => $claims['sub'], 'email' => $email];
    }

    /** @param array<string, mixed> $pending */
    private function validPending(array $pending): bool
    {
        return isset($pending['state'], $pending['nonce'], $pending['verifier'], $pending['created_at'], $pending['client_id'])
            && is_string($pending['state']) && is_string($pending['nonce']) && is_string($pending['verifier'])
            && is_int($pending['created_at']) && $pending['created_at'] <= time()
            && time() - $pending['created_at'] <= 600 && $pending['client_id'] === $this->clientId;
    }

    private function random(): string
    {
        return $this->base64Url(random_bytes(32));
    }

    private function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
