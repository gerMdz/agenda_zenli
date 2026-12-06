<?php

declare(strict_types=1);

namespace App\Administracion;

use JsonException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Cliente HTTP mínimo sobre cURL para publicar tickets técnicos como Issues en GitHub.
 * Exige HTTPS estricto, desactiva redirecciones y usa un Fine-grained PAT acotado al repo.
 */
final readonly class ClienteCurlGitHub implements PublicadorIssuesGitHub
{
    private const MAXIMO_BYTES = 131_072;
    private const REPO_PATRON = '/\A[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+\z/';

    public function __construct(
        #[Autowire('%env(default:zenli.github_repo:ZENLI_GITHUB_REPO)%')] private string $repositorio,
        #[Autowire('%env(default:zenli.github_token:ZENLI_GITHUB_TOKEN)%')] private string $token,
    ) {
    }

    public function estaConfigurado(): bool
    {
        return preg_match(self::REPO_PATRON, trim($this->repositorio)) === 1
            && trim($this->token) !== '';
    }

    public function crearIssue(string $titulo, string $cuerpo, array $etiquetas): array
    {
        if (!$this->estaConfigurado()) {
            throw new RuntimeException('La integración con GitHub no está configurada en el servidor.');
        }

        $repo = trim($this->repositorio);
        $token = trim($this->token);
        $url = 'https://api.github.com/repos/'.$repo.'/issues';

        try {
            $payload = json_encode([
                'title' => $titulo,
                'body' => $cuerpo,
                'labels' => array_values($etiquetas),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $e) {
            throw new RuntimeException('No se pudo preparar el mensaje para GitHub.', previous: $e);
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('No se pudo inicializar la conexión con GitHub.');
        }

        $opciones = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'Accept: application/vnd.github+json',
                'Content-Type: application/json; charset=utf-8',
                'Authorization: Bearer '.$token,
                'X-GitHub-Api-Version: 2022-11-28',
            ],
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

        curl_setopt_array($ch, $opciones);
        $respuesta = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if (!is_string($respuesta) || $respuesta === '') {
            throw new RuntimeException('GitHub no respondió correctamente'.($error !== '' ? ': '.$error : '.'));
        }
        if (strlen($respuesta) > self::MAXIMO_BYTES) {
            throw new RuntimeException('La respuesta de GitHub excedió el tamaño permitido.');
        }

        try {
            $datos = json_decode($respuesta, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException(sprintf('GitHub devolvió una respuesta inválida (HTTP %d).', $codigo), previous: $e);
        }

        if ($codigo < 200 || $codigo >= 300) {
            $detalle = is_array($datos) && is_string($datos['message'] ?? null) ? ' ('.$datos['message'].')' : '';
            throw new RuntimeException(sprintf('GitHub rechazó la publicación con HTTP %d%s.', $codigo, $detalle));
        }

        $numero = is_array($datos) ? ($datos['number'] ?? null) : null;
        $htmlUrl = is_array($datos) ? ($datos['html_url'] ?? null) : null;
        if (!is_int($numero) || $numero <= 0 || !is_string($htmlUrl) || !str_starts_with($htmlUrl, 'https://github.com/')) {
            throw new RuntimeException('GitHub respondió sin número o enlace válido de issue.');
        }

        return [
            'numero' => $numero,
            'url' => $htmlUrl,
        ];
    }
}
