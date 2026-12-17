<?php

declare(strict_types=1);

namespace SliQR\Ressources;

final class QrCodes extends Ressource
{
    /** @return list<array<string, mixed>> QR codes de l'espace, d'un dossier si demandé. */
    public function list(?string $folder = null): array
    {
        return $this->client->request('GET', '/qr-codes', ['folder' => $folder]);
    }

    /** @return array<string, mixed> */
    public function get(string $id): array
    {
        return $this->client->request('GET', '/qr-codes/' . self::seg($id));
    }

    /**
     * @param array<string, mixed> $qr name, type_id (url, wifi, vcard…), mode (dynamic|static), payload, folder, tags, design
     * @return array<string, mixed>
     */
    public function create(array $qr): array
    {
        return $this->client->request('POST', '/qr-codes', [], $qr);
    }

    /**
     * Un QR dynamique garde son image : seule la destination change.
     *
     * @param array<string, mixed> $qr
     * @return array<string, mixed>
     */
    public function update(string $id, array $qr): array
    {
        return $this->client->request('PATCH', '/qr-codes/' . self::seg($id), [], $qr);
    }

    /** Met le QR à la corbeille ; restore() l'en sort. */
    public function delete(string $id): void
    {
        $this->client->request('DELETE', '/qr-codes/' . self::seg($id));
    }

    /** @return array<string, mixed> */
    public function restore(string $id): array
    {
        return $this->client->request('POST', '/qr-codes/' . self::seg($id) . '/restauration');
    }
}
