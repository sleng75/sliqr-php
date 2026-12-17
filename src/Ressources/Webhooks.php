<?php

declare(strict_types=1);

namespace SliQR\Ressources;

final class Webhooks extends Ressource
{
    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        return $this->client->request('GET', '/webhooks');
    }

    /**
     * Le secret de signature (`secret`) n'est lisible que dans cette réponse : conservez-le.
     *
     * @param array{name: string, url: string, events?: list<string>} $webhook
     * @return array<string, mixed>
     */
    public function create(array $webhook): array
    {
        return $this->client->request('POST', '/webhooks', [], $webhook);
    }

    /**
     * @param array{name?: string, url?: string, events?: list<string>, active?: bool} $webhook
     * @return array<string, mixed>
     */
    public function update(string $id, array $webhook): array
    {
        return $this->client->request('PATCH', '/webhooks/' . self::seg($id), [], $webhook);
    }

    public function delete(string $id): void
    {
        $this->client->request('DELETE', '/webhooks/' . self::seg($id));
    }

    /** @return array<string, mixed> Nouveau secret ; l'ancien cesse de valoir. */
    public function rotateSecret(string $id): array
    {
        return $this->client->request('POST', '/webhooks/' . self::seg($id) . '/secret');
    }

    /** @return list<array<string, mixed>> Dernières tentatives de livraison. */
    public function deliveries(string $id): array
    {
        return $this->client->request('GET', '/webhooks/' . self::seg($id) . '/livraisons');
    }
}
