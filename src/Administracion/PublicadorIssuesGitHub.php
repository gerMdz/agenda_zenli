<?php

declare(strict_types=1);

namespace App\Administracion;

interface PublicadorIssuesGitHub
{
    public function estaConfigurado(): bool;

    /**
     * @param list<string> $etiquetas
     * @return array{numero: int, url: string}
     */
    public function crearIssue(string $titulo, string $cuerpo, array $etiquetas): array;
}
