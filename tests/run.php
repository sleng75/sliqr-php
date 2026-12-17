<?php

declare(strict_types=1);

/*
 * Tests du SDK PHP, sans dépendance : `php tests/run.php`.
 * Le transport est remplacé par une fonction qui enregistre les appels.
 */

spl_autoload_register(static function (string $classe): void {
    if (str_starts_with($classe, 'SliQR\\')) {
        require __DIR__ . '/../src/' . str_replace('\\', '/', substr($classe, 6)) . '.php';
    }
});

use SliQR\SliQR;
use SliQR\SliQRException;
use SliQR\Webhook;

$echecs = 0;
$total = 0;
function verifier(string $nom, bool $ok): void
{
    global $echecs, $total;
    $total++;
    if (!$ok) {
        $echecs++;
        fwrite(STDERR, "ÉCHEC : {$nom}\n");
    }
}

/** @param list<array{0: int, 1?: array<string, string>, 2?: mixed}> $reponses */
function faux(array $reponses, array &$appels): callable
{
    return static function (string $m, string $url, array $h, ?string $corps) use ($reponses, &$appels): array {
        $appels[] = compact('m', 'url', 'h', 'corps');
        $r = $reponses[min(count($appels) - 1, count($reponses) - 1)];
        $b = $r[2] ?? '';
        return [$r[0], $r[1] ?? [], is_string($b) ? $b : json_encode($b)];
    };
}

$CLE = 'sliqr_live_abc123';

// Clé mal formée
try {
    new SliQR('abc');
    verifier('clé refusée', false);
} catch (SliQRException) {
    verifier('clé refusée', true);
}

// Création d'un lien : passerelle, Bearer, JSON
$appels = [];
$s = new SliQR($CLE, ['transport' => faux([[201, [], ['id' => 'l1', 'slug' => 'promo']]], $appels)]);
$lien = $s->links->create(['slug' => 'promo', 'destination_url' => 'https://exemple.bf']);
verifier('lien créé', $lien['id'] === 'l1');
verifier('adresse', $appels[0]['url'] === SliQR::ADRESSE_API . '/links');
verifier('bearer', $appels[0]['h']['Authorization'] === "Bearer {$CLE}");
verifier('corps', json_decode($appels[0]['corps'], true) === ['slug' => 'promo', 'destination_url' => 'https://exemple.bf']);
verifier('pas de bac à sable', $s->sandbox === false);
verifier('bac à sable', (new SliQR('sliqr_test_x', ['transport' => faux([[200]], $appels)]))->sandbox === true);

// Paramètres et identifiants encodés
$appels = [];
$s = new SliQR($CLE, ['base_url' => 'https://essai.bf/v1/', 'transport' => faux([[200, [], ['total' => 3]], [200, [], []]], $appels)]);
$s->stats->summary(['target_ref' => ['QR-1', 'QR-2'], 'days' => 7]);
verifier('requête', $appels[0]['url'] === 'https://essai.bf/v1/summary?target_ref=QR-1%2CQR-2&days=7');
$s->qrCodes->get('a/b');
verifier('identifiant', $appels[1]['url'] === 'https://essai.bf/v1/qr-codes/a%2Fb');

// Bouclier
$appels = [];
$s = new SliQR($CLE, ['transport' => faux([[200, [], ['blocked' => true, 'host' => 'x.tk', 'reason' => 'phishing', 'reports_recent' => 2]]], $appels)]);
verifier('analyse', $s->analyze->quick('http://x.tk/login')['blocked'] === true && $appels[0]['url'] === SliQR::ADRESSE_API . '/analyze');

// Lecture rejouée après un 429 court ; création jamais rejouée
$appels = [];
$s = new SliQR($CLE, ['transport' => faux([[429, ['Retry-After' => '0'], ['message' => 'trop']], [200, [], []]], $appels)]);
verifier('lecture rejouée', $s->links->list() === [] && count($appels) === 2);
$appels = [];
$s = new SliQR($CLE, ['transport' => faux([[503, [], ['message' => 'indisponible']]], $appels)]);
try {
    $s->qrCodes->create(['name' => 'x']);
    verifier('création refusée', false);
} catch (SliQRException $e) {
    verifier('création non rejouée', $e->getStatus() === 503 && count($appels) === 1);
}

// Quota du mois : pas de nouvelle tentative
$appels = [];
$s = new SliQR($CLE, ['transport' => faux([[429, ['retry-after' => '86400'], ['message' => 'quota du mois atteint']]], $appels)]);
try {
    $s->links->list();
    verifier('quota', false);
} catch (SliQRException $e) {
    verifier('quota', $e->isRateLimited() && $e->getRetryAfter() === 86400 && $e->getMessage() === 'quota du mois atteint' && count($appels) === 1);
}

// Message de validation
$appels = [];
$s = new SliQR($CLE, ['transport' => faux([[400, [], ['statusCode' => 400, 'message' => ['slug requis', 'url invalide']]]], $appels)]);
try {
    $s->links->create(['slug' => '', 'destination_url' => '']);
    verifier('validation', false);
} catch (SliQRException $e) {
    verifier('validation', $e->getMessage() === 'slug requis ; url invalide');
}

// Webhooks : même calcul que le service notifier
$secret = 'whsec_essai';
$corps = json_encode(['event' => 'scan', 'data' => ['target_ref' => 'QR-1']]);
$ts = 1759662000;
$sig = 'sha256=' . hash_hmac('sha256', "{$ts}.{$corps}", $secret);
verifier('signature acceptée', Webhook::verify($secret, $corps, (string) $ts, $sig, 300, $ts + 10));
verifier('événement lu', Webhook::constructEvent($secret, $corps, (string) $ts, $sig, 300, $ts)['event'] === 'scan');
verifier('corps modifié', !Webhook::verify($secret, $corps . ' ', (string) $ts, $sig, 300, $ts));
verifier('autre secret', !Webhook::verify('whsec_autre', $corps, (string) $ts, $sig, 300, $ts));
verifier('trop vieux', !Webhook::verify($secret, $corps, (string) $ts, $sig, 300, $ts + 301));
verifier('sans horodatage', !Webhook::verify($secret, $corps, null, $sig, 300, $ts));

echo $echecs === 0 ? "{$total} vérifications réussies\n" : "{$echecs} échec(s) sur {$total}\n";
exit($echecs === 0 ? 0 : 1);
