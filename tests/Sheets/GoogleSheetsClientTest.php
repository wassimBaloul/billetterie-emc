<?php

namespace App\Tests\Sheets;

use App\Service\Sheets\GoogleSheetsClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Le client Google est testé sans réseau : on vérifie les requêtes envoyées, pas Google. */
final class GoogleSheetsClientTest extends TestCase
{
    private string $keyFile;
    private string $publicKey;
    /** @var list<array{method:string, url:string, options:array<string,mixed>}> */
    private array $requests = [];

    protected function setUp(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $this->publicKey = openssl_pkey_get_details($key)['key'];
        $this->keyFile = tempnam(sys_get_temp_dir(), 'sa').'.json';
        file_put_contents($this->keyFile, json_encode([
            'client_email' => 'robot@projet.iam.gserviceaccount.com',
            'private_key' => $private,
            'token_uri' => 'https://oauth2.example/token',
        ]));
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
    }

    /** @param list<string> $existingTabs */
    private function client(array $existingTabs, int $failOn = 0): GoogleSheetsClient
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($existingTabs, $failOn): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];
            if ($failOn && \count($this->requests) === $failOn) {
                return new MockResponse(json_encode(['error' => ['message' => 'The caller does not have permission']]), ['http_code' => 403]);
            }
            if (str_starts_with($url, 'https://oauth2.example/token')) {
                return new MockResponse(json_encode(['access_token' => 'tok-123']));
            }
            if ('GET' === $method) {
                return new MockResponse(json_encode(['sheets' => array_map(fn (string $t): array => ['properties' => ['title' => $t]], $existingTabs)]));
            }

            return new MockResponse('{}');
        });

        return new GoogleSheetsClient($http, 'SHEET-ID', $this->keyFile);
    }

    public function testNotConfiguredWithoutKeyFileOrId(): void
    {
        $http = new MockHttpClient();
        self::assertFalse((new GoogleSheetsClient($http, '', $this->keyFile))->isConfigured());
        self::assertFalse((new GoogleSheetsClient($http, 'X', '/nonexistent.json'))->isConfigured());
        self::assertTrue((new GoogleSheetsClient($http, 'X', $this->keyFile))->isConfigured());
    }

    public function testExistingTabIsWrittenRawThenTailCleared(): void
    {
        $this->client(['Ventes'])->replaceTab('Ventes', [['Billet', 'Prix'], [1, 100.0], ['=HYPERLINK("x")', 5]]);

        [$token, $meta, $put, $clear] = $this->requests;
        self::assertSame('https://oauth2.example/token', $token['url']);
        self::assertSame('GET', $meta['method']);
        self::assertSame('PUT', $put['method']);
        self::assertStringContainsString('/spreadsheets/SHEET-ID/values/%27Ventes%27!A1', $put['url']);
        self::assertStringContainsString('valueInputOption=RAW', $put['url'], 'RAW : jamais de formule interprétée');
        self::assertSame(['values' => [['Billet', 'Prix'], [1, 100.0], ['=HYPERLINK("x")', 5]]], json_decode($put['options']['body'], true));
        self::assertContains('Authorization: Bearer tok-123', $put['options']['headers']);
        self::assertSame('POST', $clear['method']);
        self::assertStringContainsString('%27Ventes%27%21A4%3AZZ:clear', $clear['url'], 'efface à partir de la ligne 4');
        self::assertCount(4, $this->requests);
    }

    public function testMissingTabIsCreatedAndMetadataReadOnce(): void
    {
        $client = $this->client(['Autre']);
        $client->replaceTab('Ventes', [['a']]);
        $client->replaceTab('Synthèse', [['b']]);

        self::assertSame(1, \count(array_filter($this->requests, fn (array $r): bool => 'GET' === $r['method'])), 'métadonnées lues une fois');
        $adds = array_filter($this->requests, fn (array $r): bool => str_ends_with($r['url'], ':batchUpdate'));
        self::assertCount(2, $adds);
        self::assertSame('Ventes', json_decode(array_values($adds)[0]['options']['body'], true)['requests'][0]['addSheet']['properties']['title']);
        // Un seul jeton pour toute la synchronisation.
        self::assertCount(1, array_filter($this->requests, fn (array $r): bool => str_starts_with($r['url'], 'https://oauth2.example/token')));
    }

    public function testJwtIsSignedWithTheServiceAccountKey(): void
    {
        $this->client(['Ventes'])->replaceTab('Ventes', [['a']]);

        parse_str($this->requests[0]['options']['body'], $form);
        self::assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $form['grant_type']);
        [$h, $c, $s] = explode('.', $form['assertion']);
        $b = static fn (string $v): string => base64_decode(strtr($v, '-_', '+/'));
        $claims = json_decode($b($c), true);
        self::assertSame('robot@projet.iam.gserviceaccount.com', $claims['iss']);
        self::assertSame('https://www.googleapis.com/auth/spreadsheets', $claims['scope']);
        self::assertSame('https://oauth2.example/token', $claims['aud']);
        self::assertSame(1, openssl_verify($h.'.'.$c, $b($s), $this->publicKey, \OPENSSL_ALGO_SHA256));
    }

    public function testApiErrorIsReportedWithoutLeakingSecrets(): void
    {
        try {
            $this->client(['Ventes'], failOn: 3)->replaceTab('Ventes', [['a']]);
            self::fail('Une exception était attendue.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('HTTP 403', $e->getMessage());
            self::assertStringContainsString('does not have permission', $e->getMessage());
            self::assertStringNotContainsString('PRIVATE KEY', $e->getMessage());
            self::assertStringNotContainsString('tok-123', $e->getMessage());
        }
    }
}
