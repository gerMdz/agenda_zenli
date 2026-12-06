<?php

declare(strict_types=1);

namespace App\Controller;

use App\Administracion\SesionAdministrativa;
use App\Administracion\TicketsInternos;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/agenda/tickets')]
final readonly class TicketsController
{
    public function __construct(
        private TicketsInternos $tickets,
        private SesionAdministrativa $sesion,
    ) {
    }

    #[Route('', methods: ['GET'])]
    public function listar(Request $peticion): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            return $this->respuesta($this->tickets->listar(
                $usuario,
                $peticion->query->has('destino') ? $peticion->query->getString('destino') : null,
                $peticion->query->has('estado') ? $peticion->query->getString('estado') : null,
            ));
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        }
    }

    #[Route('', methods: ['POST'])]
    public function crear(Request $peticion): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            return $this->respuesta($this->tickets->crear($peticion->toArray(), $usuario), 201);
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta([
                'error' => $error instanceof JsonException ? 'Revisá los datos del ticket.' : $error->getMessage(),
            ], 422);
        } catch (HttpExceptionInterface $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }
    }

    #[Route('/{id}', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['GET'])]
    public function detalle(int $id): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            return $this->respuesta($this->tickets->detalle($id, $usuario));
        } catch (HttpExceptionInterface $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }
    }

    #[Route('/{id}/respuestas', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['POST'])]
    public function responder(Request $peticion, int $id): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            return $this->respuesta($this->tickets->responder($id, $peticion->toArray(), $usuario), 201);
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta([
                'error' => $error instanceof JsonException ? 'Revisá el texto de la respuesta.' : $error->getMessage(),
            ], 422);
        } catch (HttpExceptionInterface $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }
    }

    #[Route('/{id}/estado', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['PATCH'])]
    public function estado(Request $peticion, int $id): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            $estado = $peticion->toArray()['estado'] ?? null;
            if (!is_string($estado)) {
                throw new InvalidArgumentException('Elegí un estado válido.');
            }

            return $this->respuesta($this->tickets->cambiarEstado($id, $estado, $usuario));
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta([
                'error' => $error instanceof JsonException ? 'Revisá el estado elegido.' : $error->getMessage(),
            ], 422);
        } catch (HttpExceptionInterface $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }
    }

    #[Route('/{id}/github', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['POST'])]
    public function publicarEnGitHub(int $id): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            return $this->respuesta($this->tickets->publicarEnGitHub($id, $usuario));
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        } catch (HttpExceptionInterface $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }
    }

    private function respuesta(array $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse($datos, $estado, ['Cache-Control' => 'no-store']);
    }
}
