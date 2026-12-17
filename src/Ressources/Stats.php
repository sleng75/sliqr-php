<?php

declare(strict_types=1);

namespace SliQR\Ressources;

final class Stats extends Ressource
{
    /**
     * Synthèse des scans, clics et vues.
     *
     * @param array<string, scalar|array<scalar>> $params target_ref (référence ou liste), days (1 à 365, 30 par défaut), filtres
     * @return array<string, mixed>
     */
    public function summary(array $params = []): array
    {
        return $this->client->request('GET', '/summary', $params);
    }
}
