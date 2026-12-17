<?php

declare(strict_types=1);

namespace SliQR\Ressources;

use SliQR\SliQR;

abstract class Ressource
{
    public function __construct(protected readonly SliQR $client)
    {
    }

    protected static function seg(string $id): string
    {
        return rawurlencode($id);
    }
}
