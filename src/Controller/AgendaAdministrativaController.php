<?php

declare(strict_types=1);

namespace App\Controller;

use App\Administracion\AgendaAdministrativa;
use App\Administracion\ComunicacionAgenda;
use App\Administracion\HorariosProfesionales;
use App\Administracion\PerfilesProfesionales;
use App\Administracion\SesionAdministrativa;
use App\Agenda\TurnoNoDisponible;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/agenda')]
final readonly class AgendaAdministrativaController
{
    public function __construct(
        private SesionAdministrativa $sesion,
        private AgendaAdministrativa $agenda,
        private ComunicacionAgenda $comunicacion,
        private HorariosProfesionales $horarios,
        private PerfilesProfesionales $perfiles,
    ) {
    }

    #[Route('', methods: ['GET'])]
    public function consultar(Request $peticion): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            return $this->respuesta($this->agenda->consultar(
                $peticion->query->getString('fecha'),
                self::agendaPropia($usuario),
                $peticion->query->has('hasta') ? $peticion->query->getString('hasta') : null,
                $peticion->query->getBoolean('ocupacion_espacios'),
            ));
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        }
    }

    #[Route('/configuracion', methods: ['GET'])]
    public function configuracion(Request $peticion): JsonResponse
    {

        return $this->respuesta($this->agenda->configuracion());
    }

    #[Route('/feriados/{fecha}', requirements: ['fecha' => '[0-9]{4}-[0-9]{2}-[0-9]{2}'], methods: ['PUT'])]
    public function guardarFeriado(Request $peticion, string $fecha): JsonResponse
    {
        try {
            $this->agenda->guardarFeriado($fecha, $peticion->toArray()['activo'] ?? null, $this->sesion->actual()['id']);
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error instanceof JsonException ? 'Revisá los datos del feriado.' : $error->getMessage()], 422);
        }

        return $this->respuesta(['guardado' => true]);
    }

    #[Route('/profesionales/{id}/horarios', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['GET', 'PUT'])]
    #[Route('/profesionales/{id}/bloqueos', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['POST'])]
    public function horarios(Request $peticion, string $id): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            if (!$peticion->isMethod('GET')) {
                if ($peticion->isMethod('POST')) {
                    $this->horarios->agregarBloqueo($id, $peticion->toArray(), $usuario['id']);

                    return $this->respuesta(['guardado' => true], 201);
                }
                $this->horarios->guardar($id, $peticion->toArray(), $usuario['id']);
            }

            return $this->respuesta($this->horarios->consultar($id));
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error instanceof JsonException ? 'Revisá los datos de los horarios.' : $error->getMessage()], 422);
        } catch (TurnoNoDisponible $error) {
            return $this->respuesta(['error' => $error->getMessage()], 409);
        } catch (HttpException $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }
    }

    #[Route('/espacios', methods: ['POST'])]
    #[Route('/espacios/{id}', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['PUT'])]
    public function guardarEspacio(Request $peticion, ?string $id = null): JsonResponse
    {
        try {
            $this->agenda->guardarEspacio($peticion->toArray(), $id, $this->sesion->actual()['id']);
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error instanceof JsonException ? 'Revisá los datos del espacio.' : $error->getMessage()], 422);
        } catch (HttpException $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }

        return $this->respuesta($this->agenda->configuracion(), $id === null ? 201 : 200);
    }

    #[Route('/espacios/{id}/estado', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['PUT'])]
    public function cambiarEstadoEspacio(Request $peticion, string $id): JsonResponse
    {
        try {
            $activo = $peticion->toArray()['activo'] ?? null;
            if (!is_bool($activo)) {
                throw new InvalidArgumentException('Indicá si el espacio queda activo o inactivo.');
            }
            $this->agenda->cambiarEstadoEspacio($id, $activo, $this->sesion->actual()['id']);
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error instanceof JsonException ? 'Revisá los datos del espacio.' : $error->getMessage()], 422);
        } catch (TurnoNoDisponible $error) {
            return $this->respuesta(['error' => $error->getMessage()], 409);
        } catch (HttpException $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }

        return $this->respuesta($this->agenda->configuracion());
    }

    #[Route('/espacios/{id}/bloqueos', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['GET', 'POST'])]
    public function bloqueosEspacio(Request $peticion, string $id): JsonResponse
    {
        try {
            if ($peticion->isMethod('POST')) {
                $this->agenda->agregarBloqueoEspacio($id, $peticion->toArray(), $this->sesion->actual()['id']);

                return $this->respuesta($this->agenda->bloqueosEspacio($id), 201);
            }

            return $this->respuesta($this->agenda->bloqueosEspacio($id));
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error instanceof JsonException ? 'Revisá los datos del bloqueo.' : $error->getMessage()], 422);
        } catch (TurnoNoDisponible $error) {
            return $this->respuesta(['error' => $error->getMessage()], 409);
        } catch (HttpException $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }
    }

    #[Route('/espacios/bloqueos/{id}', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['DELETE'])]
    public function eliminarBloqueoEspacio(string $id): JsonResponse
    {
        try {
            $espacioId = $this->agenda->eliminarBloqueoEspacio($id);
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        } catch (HttpException $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }

        return $this->respuesta($this->agenda->bloqueosEspacio($espacioId));
    }

    #[Route('/preparacion', methods: ['PUT'])]
    public function guardarPreparacion(Request $peticion): JsonResponse
    {
        try {
            $this->agenda->guardarPreparacion($peticion->toArray(), $this->sesion->actual()['id']);
        } catch (JsonException) {
            return $this->respuesta(['error' => 'Revisá los datos de preparación.'], 422);
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        }

        return $this->respuesta(['guardado' => true]);
    }

    #[Route('/recordatorio', methods: ['PUT'])]
    public function guardarRecordatorio(Request $peticion): JsonResponse
    {
        try {
            $datos = $peticion->toArray();
            if (!array_key_exists('texto', $datos)) {
                throw new InvalidArgumentException('Enviá el texto de la plantilla.');
            }
            $plantilla = $this->agenda->guardarPlantillaRecordatorio($datos['texto'], $this->sesion->actual()['id']);
        } catch (JsonException) {
            return $this->respuesta(['error' => 'Revisá el texto del recordatorio.'], 422);
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        }

        return $this->respuesta(['plantilla_recordatorio' => $plantilla]);
    }

    #[Route('/resumen', methods: ['GET'])]
    public function resumen(Request $peticion): JsonResponse
    {
        $usuario = $this->sesion->actual();
        $filtroProf = $peticion->query->has('profesional') ? trim($peticion->query->getString('profesional')) : null;
        if ($filtroProf === '') {
            $filtroProf = null;
        }
        try {
            return $this->respuesta($this->agenda->resumenOperativo(
                $peticion->query->getString('desde'),
                $peticion->query->getString('hasta'),
                self::agendaPropia($usuario),
                $filtroProf,
            ));
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        }
    }

    #[Route('/turnos', methods: ['POST'])]
    public function cargar(Request $peticion): JsonResponse
    {
        return $this->modificarTurno($peticion);
    }

    #[Route('/turnos/buscar', methods: ['POST'])]
    public function buscarTurnos(Request $peticion): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            $nombre = $peticion->toArray()['nombre'] ?? null;
            if (!is_string($nombre)) {
                throw new InvalidArgumentException('Ingresá el nombre del cliente.');
            }

            return $this->respuesta($this->agenda->buscarTurnos($nombre, self::agendaPropia($usuario)));
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error instanceof JsonException ? 'Revisá los datos de búsqueda.' : $error->getMessage()], 422);
        }
    }

    #[Route('/turnos/{id}/asistencia', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['PUT'])]
    public function registrarAsistencia(Request $peticion, string $id): JsonResponse
    {
        $usuario = $this->sesion->actual();
        try {
            $datos = $peticion->toArray();
            $this->agenda->registrarAsistencia($id, $datos['asistencia'] ?? null, $usuario['id'], self::agendaPropia($usuario), $datos['revision'] ?? null);
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error instanceof JsonException ? 'Revisá los datos del turno.' : $error->getMessage()], 422);
        } catch (TurnoNoDisponible $error) {
            return $this->respuesta(['error' => $error->getMessage()], 409);
        } catch (HttpException $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }

        return $this->respuesta(['guardado' => true]);
    }

    #[Route('/preparaciones/{id}', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['PUT', 'DELETE'])]
    public function modificarPreparacion(Request $peticion, string $id): JsonResponse
    {
        $autor = $this->sesion->actual();
        try {
            $this->agenda->modificarPreparacion($id, $peticion->toArray(), $autor['id'], self::agendaPropia($autor), $peticion->isMethod('DELETE'));
            return $this->respuesta(['guardado' => true]);
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error instanceof JsonException ? 'Revisá los datos de preparación.' : $error->getMessage()], 422);
        } catch (TurnoNoDisponible $error) {
            return $this->respuesta(['error' => $error->getMessage()], 409);
        } catch (HttpException $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }
    }

    #[Route('/turnos/{id}', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['PUT', 'DELETE'])]
    public function actualizar(Request $peticion, string $id): JsonResponse
    {
        return $this->modificarTurno($peticion, $id);
    }

    private function modificarTurno(Request $peticion, ?string $id = null): JsonResponse
    {
        $autor = $this->sesion->actual();
        try {
            $datos = $peticion->toArray();
            $propia = self::agendaPropia($autor);
            if ($id !== null && $peticion->isMethod('DELETE')) {
                $this->agenda->cancelar($id, $autor['id'], $propia, $datos['revision'] ?? null);

                return $this->respuesta(['cancelado' => true]);
            }
            return $this->respuesta(['id' => $this->agenda->cargar($datos, $autor['id'], $propia, $id)], $id === null ? 201 : 200);
        } catch (JsonException) {
            return $this->respuesta(['error' => 'Revisá los datos del turno.'], 422);
        } catch (TurnoNoDisponible $error) {
            return $this->respuesta(['error' => $error->getMessage()], 409);
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        } catch (HttpException $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }
    }

    #[Route('/mensajes', methods: ['GET', 'POST'])]
    public function mensajes(Request $peticion): JsonResponse
    {
        $usuario = $this->sesion->actual();
        if ($peticion->isMethod('POST')) {
            try {
                $datos = $peticion->toArray();
                $this->comunicacion->enviar($usuario['id'], $datos['destinatario'] ?? null, $datos['texto'] ?? null);
            } catch (JsonException) {
                return $this->respuesta(['error' => 'Revisá los datos del mensaje.'], 422);
            } catch (InvalidArgumentException $error) {
                return $this->respuesta(['error' => $error->getMessage()], 422);
            }
        }

        return $this->respuesta($this->comunicacion->consultar($usuario['id']));
    }

    #[Route('/cuentas-profesionales', methods: ['POST'])]
    public function vincularCuenta(Request $peticion): JsonResponse
    {
        try {
            $datos = $peticion->toArray();
            $this->comunicacion->vincularCuenta(
                $datos['profesional'] ?? null, $datos['email'] ?? null, $datos['clave'] ?? null,
                $datos['admin'] ?? false, $datos['nombre'] ?? null, $datos['cuenta_existente'] ?? false,
                $this->sesion->actual()['id'],
                $datos['permite_google'] ?? false,
                $datos['permite_facebook'] ?? false,
            );
        } catch (JsonException) {
            return $this->respuesta(['error' => 'Revisá los datos de la cuenta.'], 422);
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        } catch (UniqueConstraintViolationException) {
            return $this->respuesta(['error' => 'Ya existe una cuenta con ese correo.'], 409);
        }

        return $this->respuesta(['creada' => true], 201);
    }

    #[Route('/profesionales', methods: ['GET', 'POST'])]
    public function crearProfesional(Request $peticion): JsonResponse
    {
        if ($peticion->isMethod('GET')) {
            return $this->respuesta(['profesionales' => $this->perfiles->listar()]);
        }
        try {
            $datos = $peticion->toArray();
            $serviciosIds = array_key_exists('servicios_ids', $datos) ? $datos['servicios_ids'] : null;
            $id = $this->perfiles->crear($datos['nombre'] ?? null, $this->sesion->actual()['id'], $serviciosIds);
        } catch (JsonException) {
            return $this->respuesta(['error' => 'Revisá los datos del perfil profesional.'], 422);
        } catch (InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error->getMessage()], 422);
        }

        return $this->respuesta(['id' => $id], 201);
    }

    #[Route('/profesionales/{id}', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['PUT'])]
    #[Route('/profesionales/{id}/estado', requirements: ['id' => '[1-9][0-9]{0,17}'], methods: ['PUT'])]
    public function modificarProfesional(Request $peticion, string $id): JsonResponse
    {
        $autor = $this->sesion->actual()['id'];
        try {
            $datos = $peticion->toArray();
            if (str_ends_with($peticion->getPathInfo(), '/estado')) {
                $this->perfiles->cambiarEstado($id, $datos['activa'] ?? null, $autor);
            } else {
                $serviciosIds = array_key_exists('servicios_ids', $datos) ? $datos['servicios_ids'] : null;
                $this->perfiles->renombrar($id, $datos['nombre'] ?? null, $autor, $serviciosIds);
            }
        } catch (JsonException|InvalidArgumentException $error) {
            return $this->respuesta(['error' => $error instanceof JsonException ? 'Revisá los datos del perfil profesional.' : $error->getMessage()], 422);
        } catch (HttpException $error) {
            return $this->respuesta(['error' => $error->getMessage()], $error->getStatusCode());
        }

        return $this->respuesta(['guardado' => true]);
    }

    private static function agendaPropia(array $usuario): ?string
    {
        return $usuario['admin'] ? null : $usuario['profesional_id'];
    }

    private function respuesta(array $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse($datos, $estado, ['Cache-Control' => 'no-store']);
    }
}
