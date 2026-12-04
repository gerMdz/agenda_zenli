<?php

declare(strict_types=1);

namespace App\Controller;

use App\Administracion\PreguntasFrecuentes;
use App\Administracion\SesionAdministrativa;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class PreguntasFrecuentesController
{
    public function __construct(
        private PreguntasFrecuentes $preguntas,
        private SesionAdministrativa $sesion,
    ) {
    }

    #[Route('/api/preguntas-frecuentes', methods: ['GET'])]
    public function publicas(): JsonResponse
    {
        return $this->respuesta(['preguntas' => $this->preguntas->listar(true)]);
    }

    #[Route('/api/admin/preguntas-frecuentes', methods: ['GET'])]
    public function listar(): JsonResponse
    {
        return $this->respuesta(['preguntas' => $this->preguntas->listar()]);
    }

    #[Route('/api/admin/preguntas-frecuentes', methods: ['POST'])]
    #[Route('/api/admin/preguntas-frecuentes/{id}', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['PUT'])]
    public function guardar(Request $peticion, ?int $id = null): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            $datos = $peticion->toArray();
            $this->preguntas->guardar($id, $datos, $usuario['id']);
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta([
                'error' => $error instanceof JsonException ? 'Revisá los datos de la pregunta.' : $error->getMessage(),
            ], 422);
        }

        return $this->respuesta(['preguntas' => $this->preguntas->listar()], $id === null ? 201 : 200);
    }

    #[Route('/api/admin/preguntas-frecuentes/{id}/visibilidad', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['PATCH'])]
    public function visibilidad(Request $peticion, int $id): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            $datos = $peticion->toArray();
            if (!isset($datos['visible']) || !is_bool($datos['visible'])) {
                throw new InvalidArgumentException('Elegí una visibilidad válida.');
            }
            $this->preguntas->visibilidad($id, $datos['visible'], $usuario['id']);
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta([
                'error' => $error instanceof JsonException ? 'Revisá los datos de la pregunta.' : $error->getMessage(),
            ], 422);
        }

        return $this->respuesta(['preguntas' => $this->preguntas->listar()]);
    }

    #[Route('/api/admin/preguntas-frecuentes/{id}/orden', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['PATCH'])]
    public function orden(Request $peticion, int $id): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            $direccion = $peticion->toArray()['direccion'] ?? null;
            if (!is_int($direccion)) {
                throw new InvalidArgumentException('La dirección del movimiento no es válida.');
            }

            return $this->respuesta(['preguntas' => $this->preguntas->mover($id, $direccion, $usuario['id'])]);
        } catch (JsonException) {
            return $this->respuesta(['error' => 'La dirección del movimiento no es válida.'], 400);
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        }
    }

    #[Route('/api/admin/preguntas-frecuentes/{id}', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['DELETE'])]
    public function eliminar(int $id): JsonResponse
    {
        try {
            $this->preguntas->eliminar($id);
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        }

        return $this->respuesta(['preguntas' => $this->preguntas->listar()]);
    }

    private function respuesta(array $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse($datos, $estado, ['Cache-Control' => 'no-store']);
    }
}
