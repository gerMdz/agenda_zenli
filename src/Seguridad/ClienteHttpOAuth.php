<?php

declare(strict_types=1);

namespace App\Seguridad;

interface ClienteHttpOAuth
{
    /**
     * @param array<string, string> $campos
     * @return array<string, mixed>
     */
    public function postFormulario(string $url, array $campos): array;

    /**
     * @param array<string, string> $encabezados
     * @return array<string, mixed>
     */
    public function getJson(string $url, array $encabezados = []): array;
}
