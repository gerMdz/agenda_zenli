<?php

declare(strict_types=1);

namespace App\Seguridad;

use JsonException;
use RuntimeException;

/**
 * Cliente HTTP mínimo sobre cURL para intercambio de códigos OAuth 2.0 y lectura de perfil.
 * Exige HTTPS estricto, desactiva redirecciones y aplica tiempos límite acotados.
 */
final readonly class ClienteCurlOAuth implements ClienteHttpOAuth
{
    private const MAXIMO_BYTES = 131_072;

    public function postFormulario(string $url, array $campos): array
    {
        return $this->ejecutar($url, 'POST', [
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query($campos, '', '&', PHP_QUERY_RFC3986));
    }

    public function getJson(string $url, array $encabezados = []): array
    {
        $lista = ['Accept: application/json'];
        foreach ($encabezados as $nombre => $valor) {
            $lista[] = $nombre.': '.$valor;
        }

        return $this->ejecutar($url, 'GET', $lista, null);
    }

    /**
     * @param list<string> $encabezados
     * @return array<string, mixed>
     */
    private function ejecutar(string $url, string $metodo, array $encabezados, ?string $cuerpo): array
    {
        if (!str_starts_with($url, 'https://')) {
            throw new RuntimeException('Las solicitudes OAuth deben usar HTTPS.');
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('No se pudo inicializar la conexión OAuth.');
        }

        $opciones = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $encabezados,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => 'Zenli/1.0',
        ];
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $opciones[CURLOPT_PROTOCOLS_STR] = 'https';
        } elseif (defined('CURLPROTO_HTTPS')) {
            $opciones[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        if ($metodo === 'POST') {
            $opciones[CURLOPT_POST] = true;
            $opciones[CURLOPT_POSTFIELDS] = $cuerpo ?? '';
        }

        curl_setopt_array($ch, $opciones);
        $respuesta = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if (!is_string($respuesta) || $respuesta === '') {
            throw new RuntimeException('El proveedor externo no respondió correctamente: '.$error);
        }
        if (strlen($respuesta) > self::MAXIMO_BYTES) {
            throw new RuntimeException('La respuesta del proveedor externo excedió el tamaño permitido.');
        }
        if ($codigo < 200 || $codigo >= 300) {
            throw new RuntimeException(sprintf('El proveedor externo respondió HTTP %d.', $codigo));
        }

        try {
            $datos = json_decode($respuesta, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('La respuesta del proveedor externo no es JSON válido.', previous: $e);
        }
        if (!is_array($datos)) {
            throw new RuntimeException('La respuesta del proveedor externo tiene un formato inesperado.');
        }

        return $datos;
    }
}
