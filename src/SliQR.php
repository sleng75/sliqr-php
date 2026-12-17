<?php

declare(strict_types=1);

namespace SliQR;

use SliQR\Ressources\Analyze;
use SliQR\Ressources\Links;
use SliQR\Ressources\QrCodes;
use SliQR\Ressources\Stats;
use SliQR\Ressources\Webhooks;

/**
 * Client de l'API SliQR CODE.
 *
 *     $sliqr = new \SliQR\SliQR(getenv('SLIQR_API_KEY'));
 *     $lien = $sliqr->links->create(['slug' => 'promo', 'destination_url' => 'https://exemple.bf']);
 *
 * Les ressources sont rendues en tableaux associatifs, tels que l'API les décrit.
 */
final class SliQR
{
    /** Adresse publique de l'API : la passerelle, qui compte et limite les appels. */
    public const ADRESSE_API = 'https://sliqrcode.com/_svc/gateway/v1';
    public const VERSION = '0.1.0';

    public readonly string $baseUrl;
    /** Vrai pour une clé de test : les appels agissent dans le bac à sable de l'espace. */
    public readonly bool $sandbox;

    public readonly QrCodes $qrCodes;
    public readonly Links $links;
    public readonly Analyze $analyze;
    public readonly Stats $stats;
    public readonly Webhooks $webhooks;

    private readonly string $apiKey;
    private readonly int $timeout;
    private readonly int $maxRetries;
    /** @var callable(string, string, array<string, string>, ?string): array{0: int, 1: array<string, string>, 2: string} */
    private $transport;

    /**
     * @param string $apiKey Clé `sliqr_live_…` (production) ou `sliqr_test_…` (bac à sable).
     * @param array{base_url?: string, timeout?: int, max_retries?: int, transport?: callable} $options
     *   - `timeout` : délai d'une requête, en secondes (30) ;
     *   - `max_retries` : nouvelles tentatives après un 429 court ou une 5xx, lectures et suppressions seulement (2) ;
     *   - `transport` : fonction `(méthode, url, en-têtes, corps) => [statut, en-têtes, corps]`, pour les tests.
     */
    public function __construct(string $apiKey, array $options = [])
    {
        $apiKey = trim($apiKey);
        if (!preg_match('/^sliqr_(live|test)_\S+$/', $apiKey)) {
            throw new SliQRException('clé API attendue : sliqr_live_… ou sliqr_test_…');
        }
        $this->apiKey = $apiKey;
        $this->sandbox = str_starts_with($apiKey, 'sliqr_test_');
        $this->baseUrl = rtrim($options['base_url'] ?? self::ADRESSE_API, '/');
        $this->timeout = (int) ($options['timeout'] ?? 30);
        $this->maxRetries = max(0, (int) ($options['max_retries'] ?? 2));
        $this->transport = $options['transport'] ?? [self::class, 'curl'];

        $this->qrCodes = new QrCodes($this);
        $this->links = new Links($this);
        $this->analyze = new Analyze($this);
        $this->stats = new Stats($this);
        $this->webhooks = new Webhooks($this);
    }

    /**
     * Appel brut, pour une route que le SDK ne couvre pas encore.
     *
     * @param array<string, scalar|array<scalar>|null> $query
     */
    public function request(string $method, string $path, array $query = [], mixed $body = null): mixed
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        $params = [];
        foreach ($query as $k => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $params[$k] = is_array($v) ? implode(',', $v) : (is_bool($v) ? ($v ? 'true' : 'false') : (string) $v);
        }
        if ($params !== []) {
            $url .= '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        }
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'X-SliQR-SDK' => 'php/' . self::VERSION,
        ];
        $corps = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $corps = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
        $rejouable = $method === 'GET' || $method === 'DELETE';

        for ($essai = 0; ; $essai++) {
            try {
                [$status, $repHeaders, $texte] = ($this->transport)($method, $url, $headers, $corps, $this->timeout);
            } catch (SliQRException $e) {
                if ($rejouable && $essai < $this->maxRetries) {
                    usleep(500_000 * 2 ** $essai);
                    continue;
                }
                throw $e;
            }
            $decode = null;
            if ($texte !== '') {
                try {
                    $decode = json_decode($texte, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    $decode = $texte;
                }
            }
            if ($status >= 200 && $status < 300) {
                return $decode;
            }
            $ra = array_change_key_case($repHeaders)['retry-after'] ?? null;
            $retryAfter = $ra !== null && is_numeric($ra) ? (int) $ra : null;
            $reessayer = $rejouable && $essai < $this->maxRetries && ($status === 429 || $status >= 500);
            // Un quota du mois (Retry-After lointain) ne se rattrape pas en attendant.
            if ($reessayer && ($retryAfter === null || $retryAfter <= 60)) {
                usleep($retryAfter !== null ? $retryAfter * 1_000_000 : 500_000 * 2 ** $essai);
                continue;
            }
            throw new SliQRException(SliQRException::messageDe($decode, $status), $status, $decode, $retryAfter);
        }
    }

    /**
     * Transport par défaut, avec l'extension curl.
     *
     * @param array<string, string> $headers
     * @return array{0: int, 1: array<string, string>, 2: string}
     */
    public static function curl(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        $ch = curl_init($url);
        $repHeaders = [];
        $lignes = [];
        foreach ($headers as $k => $v) {
            $lignes[] = "{$k}: {$v}";
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $lignes,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $ligne) use (&$repHeaders): int {
                $p = strpos($ligne, ':');
                if ($p !== false) {
                    $repHeaders[strtolower(trim(substr($ligne, 0, $p)))] = trim(substr($ligne, $p + 1));
                }
                return strlen($ligne);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $texte = curl_exec($ch);
        if ($texte === false) {
            $erreur = curl_error($ch);
            curl_close($ch);
            throw new SliQRException("réseau : {$erreur}");
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$status, $repHeaders, (string) $texte];
    }
}
