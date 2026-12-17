<?php

declare(strict_types=1);

namespace SliQR\Ressources;

final class Links extends Ressource
{
    /**
     * @param array{q?: string, etiquette?: string, favori?: bool} $filtres
     * @return list<array<string, mixed>>
     */
    public function list(array $filtres = []): array
    {
        return $this->client->request('GET', '/links', $filtres);
    }

    /** @return array<string, mixed> */
    public function get(string $id): array
    {
        return $this->client->request('GET', '/links/' . self::seg($id));
    }

    /**
     * @param array<string, mixed> $lien slug et destination_url requis ; domain, utm, password, expires_at, click_limit…
     * @return array<string, mixed>
     */
    public function create(array $lien): array
    {
        return $this->client->request('POST', '/links', [], $lien);
    }

    /**
     * @param array<string, mixed> $lien
     * @return array<string, mixed>
     */
    public function update(string $id, array $lien): array
    {
        return $this->client->request('PATCH', '/links/' . self::seg($id), [], $lien);
    }

    public function delete(string $id): void
    {
        $this->client->request('DELETE', '/links/' . self::seg($id));
    }
}
