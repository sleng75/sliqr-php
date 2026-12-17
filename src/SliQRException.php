<?php

declare(strict_types=1);

namespace SliQR;

/**
 * Erreur rendue par l'API SliQR, ou par le transport (réseau, délai).
 * `getStatus()` vaut 0 quand aucune réponse n'est arrivée.
 */
final class SliQRException extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $status = 0,
        private readonly mixed $body = null,
        private readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $status);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /** Corps de la réponse, décodé s'il est en JSON. */
    public function getBody(): mixed
    {
        return $this->body;
    }

    /** Secondes à attendre avant de réessayer (en-tête Retry-After), si l'API l'indique. */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }

    public function isAuthentication(): bool
    {
        return $this->status === 401;
    }

    public function isForbidden(): bool
    {
        return $this->status === 403;
    }

    public function isRateLimited(): bool
    {
        return $this->status === 429;
    }

    /** Message lisible tiré d'un corps d'erreur (`message` texte ou liste). */
    public static function messageDe(mixed $body, int $status): string
    {
        if (is_array($body) && isset($body['message'])) {
            $m = $body['message'];
            if (is_string($m) && $m !== '') {
                return $m;
            }
            if (is_array($m) && $m !== []) {
                return implode(' ; ', array_map('strval', $m));
            }
        }
        if (is_string($body) && trim($body) !== '') {
            return mb_substr(trim($body), 0, 300);
        }
        return $status > 0 ? "HTTP {$status}" : 'requête impossible';
    }
}
