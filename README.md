# SDK PHP de l'API SliQR CODE

Client PHP 8.1+, sans dépendance autre que les extensions `curl` et `json`.
Il couvre :

- les QR codes ;
- les liens courts ;
- l'analyse de liens (Bouclier) ;
- les statistiques ;
- les webhooks.

## Installation

```
composer require sliqr/sdk
```

## Clé API

Créez une clé dans l'Espace Pro, page **Développeurs** :

- `sliqr_live_…` agit sur les données de l'espace ;
- `sliqr_test_…` agit dans son **bac à sable** : un espace à part, jamais
  facturé, plafonné à 1 000 appels par mois.

Gardez la clé côté serveur, par exemple dans une variable d'environnement.

## Démarrage

```php
use SliQR\SliQR;
use SliQR\SliQRException;

$sliqr = new SliQR(getenv('SLIQR_API_KEY'));

$lien = $sliqr->links->create(['slug' => 'promo-noel', 'destination_url' => 'https://exemple.bf/noel']);

$qr = $sliqr->qrCodes->create([
    'name' => 'Affiche Noël', 'type_id' => 'url', 'mode' => 'dynamic', 'payload' => 'https://exemple.bf/noel',
]);

// Bouclier : vérifier un lien avant de le relayer
$verdict = $sliqr->analyze->deep('http://lien-suspect.example/login');
if ($verdict['level'] === 'danger') { /* ne pas ouvrir */ }

$stats = $sliqr->stats->summary(['target_ref' => $qr['reference'], 'days' => 7]);
```

Les ressources sont rendues en tableaux associatifs, avec les champs que
l'API décrit.

| Ressource | Méthodes |
|---|---|
| `qrCodes` | `list($dossier)`, `get($id)`, `create($qr)`, `update($id, $qr)`, `delete($id)` (corbeille), `restore($id)` |
| `links` | `list(['q' => …])`, `get($id)`, `create($lien)`, `update($id, $lien)`, `delete($id)` |
| `analyze` | `quick($url)` (instantané), `deep($url)` (redirections, listes de menaces, âge du domaine) |
| `stats` | `summary(['target_ref' => …, 'days' => …])` |
| `webhooks` | `list()`, `create([...])`, `update($id, [...])`, `delete($id)`, `rotateSecret($id)`, `deliveries($id)` |

Pour une route que le SDK ne couvre pas, utilisez
`$sliqr->request('GET', '/folder-tree')`.

## Erreurs, débit et quotas

Chaque refus lève une `SliQRException`, qui porte :

- `getStatus()` : le code HTTP, ou 0 sans réponse ;
- `getBody()` : le corps de la réponse ;
- `getRetryAfter()` : les secondes à attendre, quand l'API les indique ;
- `isAuthentication()`, `isForbidden()`, `isRateLimited()` : raccourcis pour les cas courants.

**Nouvelles tentatives.** Après un 429 court ou une erreur 5xx, le SDK
réessaie deux fois, mais seulement les lectures et les suppressions. Une
création n'est jamais rejouée.

**Quota du mois.** Quand il est atteint, l'API répond 429 jusqu'au mois
suivant, et le SDK ne réessaie pas.

Options du constructeur :

| Option | Rôle | Par défaut |
|---|---|---|
| `base_url` | Adresse de l'API | `https://sliqrcode.com/_svc/gateway/v1` |
| `timeout` | Délai d'une requête, en secondes | 30 |
| `max_retries` | Nouvelles tentatives | 2 |
| `transport` | Fonction d'envoi des requêtes, pour les tests | extension `curl` |

## Recevoir les webhooks

```php
use SliQR\Webhook;

$corps = file_get_contents('php://input');
try {
    $evt = Webhook::constructEvent(
        getenv('SLIQR_WEBHOOK_SECRET'),
        $corps,
        $_SERVER['HTTP_X_SLIQR_TIMESTAMP'] ?? null,
        $_SERVER['HTTP_X_SLIQR_SIGNATURE'] ?? null,
    );
} catch (\SliQR\SliQRException) {
    http_response_code(400);
    exit;
}
if ($evt['event'] === 'scan') { /* … */ }
http_response_code(204);
```

Un envoi de plus de 5 minutes est refusé : un envoi intercepté ne peut pas
être rejoué plus tard.

## Tests

```
php tests/run.php
```

## Documentation et licence

Toutes les routes de l'API : https://sliqrcode.com/developpeurs

Licence MIT. L'utilisation de l'API reste soumise aux conditions d'utilisation
de SliQR CODE et à l'offre de votre espace.
