<?php

namespace App\Service\Sheets;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Client minimal de l'API Google Sheets v4, authentifié par un compte de service (jeton JWT signé RS256).
 * Aucune bibliothèque Google : trois appels HTTP suffisent et restent faciles à tester.
 *
 * La clé du compte de service est un fichier JSON hors dépôt (voir INSTALL.md) ; son contenu n'est
 * jamais journalisé ni repris dans les messages d'erreur.
 */
final class GoogleSheetsClient implements SheetsClientInterface
{
    private const API = 'https://sheets.googleapis.com/v4/spreadsheets/';
    private const SCOPE = 'https://www.googleapis.com/auth/spreadsheets';
    private const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';

    private ?string $accessToken = null;
    /** @var list<string>|null */
    private ?array $knownTabs = null;

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $spreadsheetId = '',
        private readonly string $keyFile = '',
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== $this->spreadsheetId && '' !== $this->keyFile && is_file($this->keyFile);
    }

    public function replaceTab(string $tab, array $rows): void
    {
        $this->ensureTab($tab);

        $range = rawurlencode(sprintf("'%s'", $tab));
        $base = self::API.rawurlencode($this->spreadsheetId);

        // On écrit d'abord, puis on efface ce qui dépasse : l'onglet n'est jamais vide entre les deux.
        $this->call('PUT', $base.'/values/'.$range.'!A1', [
            'query' => ['valueInputOption' => 'RAW'],
            'json' => ['values' => $rows],
        ]);
        $this->call('POST', $base.'/values/'.rawurlencode(sprintf("'%s'!A%d:ZZ", $tab, \count($rows) + 1)).':clear', ['json' => new \stdClass()]);
    }

    private function ensureTab(string $tab): void
    {
        $base = self::API.rawurlencode($this->spreadsheetId);
        if (null === $this->knownTabs) {
            $meta = $this->call('GET', $base, ['query' => ['fields' => 'sheets.properties.title']])->toArray();
            $this->knownTabs = array_map(static fn (array $s): string => (string) $s['properties']['title'], $meta['sheets'] ?? []);
        }
        if (!\in_array($tab, $this->knownTabs, true)) {
            $this->call('POST', $base.':batchUpdate', [
                'json' => ['requests' => [['addSheet' => ['properties' => ['title' => $tab]]]]],
            ]);
            $this->knownTabs[] = $tab;
        }
    }

    /** @param array<string, mixed> $options */
    private function call(string $method, string $url, array $options = []): ResponseInterface
    {
        $options['headers'] = ['Authorization' => 'Bearer '.$this->token()];
        $response = $this->http->request($method, $url, $options);
        $this->assertOk($response, $method.' '.parse_url($url, \PHP_URL_PATH));

        return $response;
    }

    private function token(): string
    {
        if (null !== $this->accessToken) {
            return $this->accessToken;
        }

        $key = json_decode((string) @file_get_contents($this->keyFile), true);
        if (!\is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
            throw new \RuntimeException('Clé du compte de service illisible ou incomplète (client_email, private_key).');
        }
        $tokenUri = (string) ($key['token_uri'] ?? self::DEFAULT_TOKEN_URI);

        $now = time();
        $header = self::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], \JSON_THROW_ON_ERROR));
        $claims = self::b64(json_encode([
            'iss' => $key['client_email'],
            'scope' => self::SCOPE,
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ], \JSON_THROW_ON_ERROR));
        $signature = '';
        if (!openssl_sign($header.'.'.$claims, $signature, (string) $key['private_key'], \OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Signature du jeton impossible : clé privée invalide.');
        }

        $response = $this->http->request('POST', $tokenUri, ['body' => [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $header.'.'.$claims.'.'.self::b64($signature),
        ]]);
        $this->assertOk($response, 'obtention du jeton Google');

        return $this->accessToken = (string) $response->toArray()['access_token'];
    }

    private function assertOk(ResponseInterface $response, string $what): void
    {
        $status = $response->getStatusCode();
        if ($status >= 400) {
            $detail = json_decode($response->getContent(false), true)['error']['message'] ?? '';
            throw new \RuntimeException(sprintf('Google Sheets a refusé la requête (%s) : HTTP %d %s', $what, $status, \is_string($detail) ? $detail : ''));
        }
    }

    private static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
