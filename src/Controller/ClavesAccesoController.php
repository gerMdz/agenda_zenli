<?php

declare(strict_types=1);

namespace App\Controller;

use App\Administracion\SesionAdministrativa;
use App\Administracion\UsuariosAdministrativos;
use App\Seguridad\ClavesAcceso;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Webauthn\Exception\WebauthnException;

#[Route('/api/admin')]
final readonly class ClavesAccesoController
{
    public function __construct(
        private ClavesAcceso $claves,
        private SesionAdministrativa $sesion,
        private UsuariosAdministrativos $usuarios,
        private ?LoggerInterface $logger = null,
    ) {
    }

    #[Route('/sesion/clave-acceso/opciones', methods: ['POST'])]
    public function opcionesIngreso(Request $peticion): JsonResponse
    {
        try {
            return self::respuesta($this->claves->opcionesIngreso($peticion));
        } catch (HttpException $error) {
            return self::error($error);
        }
    }

    #[Route('/claves-acceso', methods: ['GET'])]
    public function listar(): JsonResponse
    {
        return self::respuesta(['claves' => $this->claves->listar($this->sesion->actual()['id'])]);
    }

    #[Route('/claves-acceso/opciones', methods: ['POST'])]
    public function opcionesAlta(Request $peticion): JsonResponse
    {
        try {
            $clave = $peticion->toArray()['clave'] ?? null;
            if (!is_string($clave) || $clave === '') {
                return self::respuesta(['error' => 'Ingresá tu contraseña de Zenli.'], 422);
            }

            return self::respuesta($this->claves->opcionesAlta($peticion, $this->sesion->cuenta(), $clave));
        } catch (HttpException $error) {
            return self::error($error);
        } catch (JsonException) {
            return self::respuesta(['error' => 'Ingresá tu contraseña de Zenli.'], 422);
        }
    }

    #[Route('/claves-acceso', methods: ['POST'])]
    public function registrar(Request $peticion): JsonResponse
    {
        try {
            $this->claves->registrar($peticion, $this->sesion->cuenta());

            return self::respuesta(['claves' => $this->claves->listar($this->sesion->actual()['id'])], 201);
        } catch (HttpException $error) {
            return self::error($error);
        } catch (InvalidArgumentException|ExceptionInterface|WebauthnException $error) {
            $this->logger?->warning('Registro de clave de acceso rechazado.', [
                'tipo' => $error::class,
                'motivo' => $error->getMessage(),
            ]);

            return self::respuesta(['error' => 'No se pudo registrar la clave. Volvé a iniciar el proceso.'], 422);
        }
    }

    #[Route('/claves-acceso/{id}', requirements: ['id' => '[0-9a-f]{64}'], methods: ['DELETE'])]
    public function revocar(string $id): JsonResponse
    {
        $cuenta = $this->sesion->actual()['id'];
        try {
            $this->claves->revocar($cuenta, $id);

            return self::respuesta(['claves' => $this->claves->listar($cuenta)]);
        } catch (HttpException $error) {
            return self::error($error);
        }
    }

    /** Lista las claves de acceso (passkeys) de una cuenta interna para gestión administrativa. */
    #[Route('/usuarios/{id}/claves-acceso', requirements: ['id' => '[1-9][0-9]{0,18}'], methods: ['GET'])]
    public function listarDeUsuario(string $id): JsonResponse
    {
        if (!$this->usuarios->esCuentaInterna($id)) {
            return self::respuesta(['error' => 'La cuenta no existe.'], 404);
        }

        return self::respuesta(['claves' => $this->claves->listar($id)]);
    }

    /** Revoca todas las claves de acceso de una cuenta (ej. ante pérdida o cambio de teléfono). */
    #[Route('/usuarios/{id}/claves-acceso', requirements: ['id' => '[1-9][0-9]{0,18}'], methods: ['DELETE'])]
    public function revocarTodasDeUsuario(string $id): JsonResponse
    {
        if (!$this->usuarios->esCuentaInterna($id)) {
            return self::respuesta(['error' => 'La cuenta no existe.'], 404);
        }
        $revocadas = $this->claves->revocarTodas($id, $this->sesion->actual()['id']);

        return self::respuesta(['claves' => [], 'revocadas' => $revocadas]);
    }

    /** Revoca una clave de acceso puntual de una cuenta interna desde administración. */
    #[Route('/usuarios/{id}/claves-acceso/{claveId}', requirements: ['id' => '[1-9][0-9]{0,18}', 'claveId' => '[0-9a-f]{64}'], methods: ['DELETE'])]
    public function revocarDeUsuario(string $id, string $claveId): JsonResponse
    {
        if (!$this->usuarios->esCuentaInterna($id)) {
            return self::respuesta(['error' => 'La cuenta no existe.'], 404);
        }
        try {
            $this->claves->revocar($id, $claveId, $this->sesion->actual()['id']);
        } catch (HttpException $error) {
            return self::error($error);
        }

        return self::respuesta(['claves' => $this->claves->listar($id)]);
    }

    private static function error(HttpException $error): JsonResponse
    {
        return new JsonResponse(['error' => $error->getMessage()], $error->getStatusCode(), $error->getHeaders() + ['Cache-Control' => 'no-store']);
    }

    private static function respuesta(array $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse($datos, $estado, ['Cache-Control' => 'no-store']);
    }
}
