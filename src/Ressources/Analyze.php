<?php

declare(strict_types=1);

namespace SliQR\Ressources;

/** Bouclier : vérifier un lien avant de le suivre ou de le relayer. */
final class Analyze extends Ressource
{
    /**
     * Verdict instantané, sans requête vers le lien. Compté comme une analyse.
     *
     * @return array{blocked: bool, host: ?string, reason: ?string, reports_recent: int}
     */
    public function quick(string $url): array
    {
        return $this->client->request('POST', '/analyze', [], ['url' => $url]);
    }

    /**
     * Verdict approfondi : suit les redirections, interroge les listes de menaces.
     * `level` vaut safe, caution ou danger. Compté comme une analyse.
     *
     * @return array<string, mixed>
     */
    public function deep(string $url): array
    {
        return $this->client->request('POST', '/analyze/approfondie', [], ['url' => $url]);
    }
}
