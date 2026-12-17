<?php

declare(strict_types=1);

namespace SliQR;

/**
 * Vérification des webhooks SliQR.
 *
 * Chaque envoi porte `X-SliQR-Timestamp` et `X-SliQR-Signature: sha256=<hex>`,
 * où `<hex>` = HMAC-SHA256(secret, "<timestamp>.<corps brut>"). Vérifiez le
 * corps brut (`file_get_contents('php://input')`), avant tout json_decode.
 */
final class Webhook
{
    public const EN_TETE_HORODATAGE = 'X-SliQR-Timestamp';
    public const EN_TETE_SIGNATURE = 'X-SliQR-Signature';

    public static function sign(string $secret, string $body, int $timestamp): string
    {
        return 'sha256=' . hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    /** Vrai si l'envoi vient de SliQR, n'a pas été modifié et a moins de `$tolerance` secondes. */
    public static function verify(
        string $secret,
        string $body,
        ?string $timestamp,
        ?string $signature,
        int $tolerance = 300,
        ?int $now = null,
    ): bool {
        if ($secret === '' || $signature === null || $timestamp === null || !ctype_digit($timestamp)) {
            return false;
        }
        $ts = (int) $timestamp;
        if (abs(($now ?? time()) - $ts) > $tolerance) {
            return false;
        }
        return hash_equals(self::sign($secret, $body, $ts), trim($signature));
    }

    /**
     * Vérifie puis décode un envoi. Lève une exception si la signature ne tient pas :
     * répondez alors 400 sans rien traiter.
     *
     * @return array{event: string, data: array<string, mixed>}
     */
    public static function constructEvent(
        string $secret,
        string $body,
        ?string $timestamp,
        ?string $signature,
        int $tolerance = 300,
        ?int $now = null,
    ): array {
        if (!self::verify($secret, $body, $timestamp, $signature, $tolerance, $now)) {
            throw new SliQRException('signature de webhook invalide ou trop ancienne', 400);
        }
        return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }
}
