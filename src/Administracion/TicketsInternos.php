<?php

declare(strict_types=1);

namespace App\Administracion;

use App\Entity\Ticket;
use App\Entity\TicketRespuesta;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Gestión simple de tickets, reclamos y pedidos internos:
 * - Profesional -> Administración (100% interno y privado)
 * - Administración -> Servidor (admin_server) / Desarrollo (desarrollador)
 *   con publicación automática y reintentable como Issue en GitHub.
 */
final readonly class TicketsInternos
{
    public const TIPOS = ['pedido', 'reclamo', 'ticket'];
    public const DESTINOS = ['admin', 'admin_server', 'desarrollador'];
    public const DESTINOS_TECNICOS = ['admin_server', 'desarrollador'];
    public const ESTADOS = ['abierto', 'en_curso', 'resuelto', 'cerrado'];
    private const ZONA_MENDOZA = 'America/Argentina/Mendoza';

    public function __construct(
        private EntityManagerInterface $entidades,
        private PublicadorIssuesGitHub $github,
    ) {
    }

    /**
     * @param array{id: string, email: string, admin: bool, profesional_id: ?string} $usuario
     * @return array<string, mixed>
     */
    public function listar(array $usuario, ?string $destino = null, ?string $estado = null): array
    {
        $esAdmin = $usuario['admin'];
        $condiciones = [];
        $parametros = [];

        if (!$esAdmin) {
            $condiciones[] = 't.destino = :destinoPropio';
            $condiciones[] = 't.creadoPor = :creadoPropio';
            $parametros['destinoPropio'] = 'admin';
            $parametros['creadoPropio'] = $usuario['id'];
        } elseif ($destino !== null && $destino !== '' && $destino !== 'todos') {
            if ($destino === 'tecnicos') {
                $condiciones[] = 't.destino IN (:destinosTecnicos)';
                $parametros['destinosTecnicos'] = self::DESTINOS_TECNICOS;
            } elseif (in_array($destino, self::DESTINOS, true)) {
                $condiciones[] = 't.destino = :destinoFiltro';
                $parametros['destinoFiltro'] = $destino;
            } else {
                throw new InvalidArgumentException('El filtro de destino no es válido.');
            }
        }

        if ($estado !== null && $estado !== '' && $estado !== 'todos') {
            if ($estado === 'activos') {
                $condiciones[] = 't.estado IN (:estadosActivos)';
                $parametros['estadosActivos'] = ['abierto', 'en_curso'];
            } elseif ($estado === 'finalizados') {
                $condiciones[] = 't.estado IN (:estadosFinalizados)';
                $parametros['estadosFinalizados'] = ['resuelto', 'cerrado'];
            } elseif (in_array($estado, self::ESTADOS, true)) {
                $condiciones[] = 't.estado = :estadoFiltro';
                $parametros['estadoFiltro'] = $estado;
            } else {
                throw new InvalidArgumentException('El filtro de estado no es válido.');
            }
        }

        $dql = 'SELECT t FROM App\Entity\Ticket t';
        if ($condiciones !== []) {
            $dql .= ' WHERE '.implode(' AND ', $condiciones);
        }
        $dql .= ' ORDER BY t.creadoEn DESC, t.id DESC';

        $consulta = $this->entidades->createQuery($dql)->setMaxResults(200);
        foreach ($parametros as $clave => $valor) {
            $consulta->setParameter($clave, $valor);
        }

        /** @var list<Ticket> $tickets */
        $tickets = $consulta->getResult();
        $idsTickets = [];
        $idsAutores = [];
        foreach ($tickets as $ticket) {
            $idsTickets[] = (int) $ticket->id;
            $idsAutores[] = $ticket->creadoPor;
            $idsAutores[] = $ticket->actualizadoPor;
        }

        $conteosRespuestas = [];
        if ($idsTickets !== []) {
            $filasConteo = $this->entidades->getConnection()->fetchAllAssociative(
                'SELECT ticket_id::text AS id, COUNT(*)::int AS total FROM tickets_respuestas WHERE ticket_id = ANY(?::bigint[]) GROUP BY ticket_id',
                ['{'.implode(',', $idsTickets).'}'],
            );
            foreach ($filasConteo as $fila) {
                $conteosRespuestas[(string) $fila['id']] = (int) $fila['total'];
            }
        }

        $autores = new NombresAutores($this->entidades->getConnection());
        $mapaAutores = $autores->resolver($idsAutores);

        $items = [];
        foreach ($tickets as $ticket) {
            $idTexto = (string) $ticket->id;
            $items[] = $this->serializarTicket(
                $ticket,
                $esAdmin,
                $autores,
                $mapaAutores,
                $conteosRespuestas[$idTexto] ?? 0,
            );
        }

        return [
            'tickets' => $items,
            'github_configurado' => $esAdmin ? $this->github->estaConfigurado() : false,
            'puede_crear_tecnicos' => $esAdmin,
            'puede_gestionar' => $esAdmin,
        ];
    }

    /**
     * @param array{id: string, email: string, admin: bool, profesional_id: ?string} $usuario
     * @return array<string, mixed>
     */
    public function detalle(int $id, array $usuario): array
    {
        $ticket = $this->buscarConPermiso($id, $usuario);

        /** @var list<TicketRespuesta> $respuestas */
        $respuestas = $this->entidades->createQuery(
            'SELECT r FROM App\Entity\TicketRespuesta r WHERE r.ticket = :ticket ORDER BY r.creadoEn ASC, r.id ASC',
        )->setParameter('ticket', $ticket)->getResult();

        $idsAutores = [$ticket->creadoPor, $ticket->actualizadoPor];
        foreach ($respuestas as $respuesta) {
            $idsAutores[] = $respuesta->autorId;
        }
        $autores = new NombresAutores($this->entidades->getConnection());
        $mapaAutores = $autores->resolver($idsAutores);

        $listaRespuestas = [];
        foreach ($respuestas as $respuesta) {
            $listaRespuestas[] = [
                'id' => (int) $respuesta->id,
                'autor' => $autores->etiqueta($respuesta->autorId, $mapaAutores) ?? 'Equipo',
                'propia' => (string) $respuesta->autorId === $usuario['id'],
                'texto' => $respuesta->texto,
                'creado_en' => NombresAutores::instante($respuesta->creadoEn),
            ];
        }

        return [
            'ticket' => $this->serializarTicket($ticket, $usuario['admin'], $autores, $mapaAutores, count($listaRespuestas)),
            'respuestas' => $listaRespuestas,
            'github_configurado' => $usuario['admin'] ? $this->github->estaConfigurado() : false,
        ];
    }

    /**
     * @param array<string, mixed> $datos
     * @param array{id: string, email: string, admin: bool, profesional_id: ?string} $usuario
     * @return array<string, mixed>
     */
    public function crear(array $datos, array $usuario): array
    {
        $tipo = $datos['tipo'] ?? null;
        $destino = $datos['destino'] ?? null;
        $asunto = $datos['asunto'] ?? null;
        $descripcion = $datos['descripcion'] ?? null;

        if (!is_string($tipo) || !in_array($tipo, self::TIPOS, true)) {
            throw new InvalidArgumentException('Elegí un tipo válido (pedido, reclamo o ticket).');
        }
        if (!is_string($destino) || !in_array($destino, self::DESTINOS, true)) {
            throw new InvalidArgumentException('Elegí un destino válido.');
        }

        if (!$usuario['admin']) {
            if ($destino !== 'admin') {
                throw new HttpException(403, 'Solo administración puede enviar tickets a servidor o desarrollo.');
            }
        } elseif ($destino === 'admin') {
            throw new InvalidArgumentException('Desde administración los tickets se dirigen a servidor o desarrollo.');
        }

        if (!is_string($asunto) || !is_string($descripcion) || str_contains($asunto, "\0") || str_contains($descripcion, "\0")) {
            throw new InvalidArgumentException('Completá el asunto y la descripción.');
        }

        $asunto = trim((string) preg_replace('/\s+/', ' ', $asunto));
        $descripcion = trim(str_replace(["\r\n", "\r"], "\n", $descripcion));

        if (mb_strlen($asunto) < 4 || mb_strlen($asunto) > 140) {
            throw new InvalidArgumentException('El asunto debe tener entre 4 y 140 caracteres.');
        }
        if (mb_strlen($descripcion) < 4 || mb_strlen($descripcion) > 4000) {
            throw new InvalidArgumentException('La descripción debe tener entre 4 y 4000 caracteres.');
        }

        $esTecnico = in_array($destino, self::DESTINOS_TECNICOS, true);
        $ticketId = TransaccionEntidades::ejecutar($this->entidades, function () use ($tipo, $destino, $asunto, $descripcion, $usuario, $esTecnico): int {
            $ahora = new DateTimeImmutable((string) $this->entidades->getConnection()->fetchOne('SELECT statement_timestamp()'));
            $ticket = new Ticket();
            $ticket->tipo = $tipo;
            $ticket->destino = $destino;
            $ticket->estado = 'abierto';
            $ticket->asunto = $asunto;
            $ticket->descripcion = $descripcion;
            $ticket->creadoPor = $usuario['id'];
            $ticket->creadoEn = $ahora;
            $ticket->actualizadoPor = $usuario['id'];
            $ticket->actualizadoEn = $ahora;
            $ticket->githubEstadoSync = $esTecnico ? 'pendiente' : 'no_aplica';

            $this->entidades->persist($ticket);
            $this->entidades->flush();

            return (int) $ticket->id;
        });

        // Publicación automática fuera de la transacción de base de datos: nunca se pierde el ticket si GitHub falla.
        if ($esTecnico && $this->github->estaConfigurado()) {
            $this->intentarPublicacionGitHub($ticketId, $usuario['id'], false);
        }

        return $this->detalle($ticketId, $usuario);
    }

    /**
     * @param array<string, mixed> $datos
     * @param array{id: string, email: string, admin: bool, profesional_id: ?string} $usuario
     * @return array<string, mixed>
     */
    public function responder(int $id, array $datos, array $usuario): array
    {
        $texto = $datos['texto'] ?? null;
        if (!is_string($texto) || str_contains($texto, "\0")) {
            throw new InvalidArgumentException('Escribí una respuesta.');
        }
        $texto = trim(str_replace(["\r\n", "\r"], "\n", $texto));
        if (mb_strlen($texto) < 2 || mb_strlen($texto) > 2000) {
            throw new InvalidArgumentException('La respuesta debe tener entre 2 y 2000 caracteres.');
        }

        TransaccionEntidades::ejecutar($this->entidades, function () use ($id, $texto, $usuario): void {
            $ticket = $this->buscarConPermiso($id, $usuario, true);
            if (!$usuario['admin'] && $ticket->estado === 'cerrado') {
                throw new InvalidArgumentException('Este ticket está cerrado y ya no admite respuestas.');
            }
            $ahora = new DateTimeImmutable((string) $this->entidades->getConnection()->fetchOne('SELECT statement_timestamp()'));

            $respuesta = new TicketRespuesta();
            $respuesta->ticket = $ticket;
            $respuesta->autorId = $usuario['id'];
            $respuesta->texto = $texto;
            $respuesta->creadoEn = $ahora;

            $ticket->actualizadoPor = $usuario['id'];
            $ticket->actualizadoEn = $ahora;

            $this->entidades->persist($respuesta);
        });

        return $this->detalle($id, $usuario);
    }

    /**
     * @param array{id: string, email: string, admin: bool, profesional_id: ?string} $usuario
     * @return array<string, mixed>
     */
    public function cambiarEstado(int $id, string $estado, array $usuario): array
    {
        if (!$usuario['admin']) {
            throw new HttpException(403, 'Solo administración puede cambiar el estado de un ticket.');
        }
        if (!in_array($estado, self::ESTADOS, true)) {
            throw new InvalidArgumentException('Elegí un estado válido (abierto, en_curso, resuelto o cerrado).');
        }

        TransaccionEntidades::ejecutar($this->entidades, function () use ($id, $estado, $usuario): void {
            $ticket = $this->entidades->find(Ticket::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (!$ticket instanceof Ticket) {
                throw new HttpException(404, 'El ticket indicado no existe.');
            }
            $ahora = new DateTimeImmutable((string) $this->entidades->getConnection()->fetchOne('SELECT statement_timestamp()'));
            $ticket->estado = $estado;
            $ticket->actualizadoPor = $usuario['id'];
            $ticket->actualizadoEn = $ahora;
            if (in_array($estado, ['resuelto', 'cerrado'], true)) {
                $ticket->resueltoEn ??= $ahora;
            } else {
                $ticket->resueltoEn = null;
            }
        });

        return $this->detalle($id, $usuario);
    }

    /**
     * Publica o reintenta publicar un ticket técnico (`admin_server` / `desarrollador`) en GitHub Issues.
     *
     * @param array{id: string, email: string, admin: bool, profesional_id: ?string} $usuario
     * @return array<string, mixed>
     */
    public function publicarEnGitHub(int $id, array $usuario): array
    {
        if (!$usuario['admin']) {
            throw new HttpException(403, 'Solo administración puede publicar tickets en GitHub.');
        }

        $ticket = $this->entidades->find(Ticket::class, $id);
        if (!$ticket instanceof Ticket) {
            throw new HttpException(404, 'El ticket indicado no existe.');
        }
        if (!in_array($ticket->destino, self::DESTINOS_TECNICOS, true)) {
            throw new InvalidArgumentException('Los tickets internos del equipo no se publican en GitHub.');
        }
        if ($ticket->githubIssueNumero !== null) {
            throw new HttpException(409, 'Este ticket ya tiene una issue publicada en GitHub.');
        }
        if (!$this->github->estaConfigurado()) {
            throw new InvalidArgumentException('La integración con GitHub no está configurada en el servidor (ZENLI_GITHUB_REPO y ZENLI_GITHUB_TOKEN).');
        }

        $this->intentarPublicacionGitHub($id, $usuario['id'], true);

        return $this->detalle($id, $usuario);
    }

    private function intentarPublicacionGitHub(int $id, string $autorId, bool $propagarError): void
    {
        $instantanea = TransaccionEntidades::ejecutar($this->entidades, function () use ($id): ?array {
            $ticket = $this->entidades->find(Ticket::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (!$ticket instanceof Ticket || !in_array($ticket->destino, self::DESTINOS_TECNICOS, true) || $ticket->githubIssueNumero !== null) {
                return null;
            }

            return [
                'id' => (int) $ticket->id,
                'tipo' => $ticket->tipo,
                'destino' => $ticket->destino,
                'asunto' => $ticket->asunto,
                'descripcion' => $ticket->descripcion,
                'creado_en' => $ticket->creadoEn,
            ];
        });

        if ($instantanea === null) {
            return;
        }

        $titulo = self::tituloIssueGitHub($instantanea['destino'], $instantanea['asunto']);
        $cuerpo = self::cuerpoIssueGitHub(
            $instantanea['id'],
            $instantanea['destino'],
            $instantanea['tipo'],
            $instantanea['creado_en'],
            $instantanea['descripcion'],
        );
        $etiquetas = self::etiquetasIssueGitHub($instantanea['destino'], $instantanea['tipo']);

        try {
            $issue = $this->github->crearIssue($titulo, $cuerpo, $etiquetas);
        } catch (Throwable $error) {
            $mensaje = self::limpiarMensajeError($error->getMessage());
            TransaccionEntidades::ejecutar($this->entidades, function () use ($id, $autorId, $mensaje): void {
                $ticket = $this->entidades->find(Ticket::class, $id, LockMode::PESSIMISTIC_WRITE);
                if (!$ticket instanceof Ticket || $ticket->githubIssueNumero !== null) {
                    return;
                }
                $ahora = new DateTimeImmutable((string) $this->entidades->getConnection()->fetchOne('SELECT statement_timestamp()'));
                $ticket->githubEstadoSync = 'error';
                $ticket->githubUltimoError = $mensaje;
                $ticket->actualizadoPor = $autorId;
                $ticket->actualizadoEn = $ahora;
            });

            if ($propagarError) {
                throw new HttpException(502, $mensaje);
            }

            return;
        }

        TransaccionEntidades::ejecutar($this->entidades, function () use ($id, $autorId, $issue): void {
            $ticket = $this->entidades->find(Ticket::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (!$ticket instanceof Ticket) {
                return;
            }
            $ahora = new DateTimeImmutable((string) $this->entidades->getConnection()->fetchOne('SELECT statement_timestamp()'));
            $ticket->githubIssueNumero = $issue['numero'];
            $ticket->githubIssueUrl = $issue['url'];
            $ticket->githubEstadoSync = 'publicado';
            $ticket->githubUltimoError = null;
            $ticket->githubSincronizadoEn = $ahora;
            $ticket->actualizadoPor = $autorId;
            $ticket->actualizadoEn = $ahora;
        });
    }

    /**
     * @param array{id: string, email: string, admin: bool, profesional_id: ?string} $usuario
     */
    private function buscarConPermiso(int $id, array $usuario, bool $bloquear = false): Ticket
    {
        $ticket = $bloquear
            ? $this->entidades->find(Ticket::class, $id, LockMode::PESSIMISTIC_WRITE)
            : $this->entidades->find(Ticket::class, $id);

        if (!$ticket instanceof Ticket) {
            throw new HttpException(404, 'El ticket indicado no existe.');
        }

        if (!$usuario['admin'] && ($ticket->destino !== 'admin' || (string) $ticket->creadoPor !== $usuario['id'])) {
            throw new HttpException(403, 'No tenés permiso para ver este ticket.');
        }

        return $ticket;
    }

    /**
     * @param array<string, string> $mapaAutores
     * @return array<string, mixed>
     */
    private function serializarTicket(
        Ticket $ticket,
        bool $esAdmin,
        NombresAutores $autores,
        array $mapaAutores,
        int $cantidadRespuestas,
    ): array {
        $datos = [
            'id' => (int) $ticket->id,
            'tipo' => $ticket->tipo,
            'destino' => $ticket->destino,
            'estado' => $ticket->estado,
            'asunto' => $ticket->asunto,
            'descripcion' => $ticket->descripcion,
            'creado_por' => $autores->etiqueta($ticket->creadoPor, $mapaAutores) ?? 'Equipo',
            'creado_en' => NombresAutores::instante($ticket->creadoEn),
            'actualizado_en' => NombresAutores::instante($ticket->actualizadoEn),
            'resuelto_en' => NombresAutores::instante($ticket->resueltoEn),
            'respuestas_cantidad' => $cantidadRespuestas,
        ];

        if ($esAdmin) {
            $datos['actualizado_por'] = $autores->etiqueta($ticket->actualizadoPor, $mapaAutores);
            $datos['github'] = [
                'estado' => $ticket->githubEstadoSync,
                'issue_numero' => $ticket->githubIssueNumero,
                'issue_url' => $ticket->githubIssueUrl,
                'ultimo_error' => $ticket->githubUltimoError,
                'sincronizado_en' => NombresAutores::instante($ticket->githubSincronizadoEn),
            ];
        }

        return $datos;
    }

    private static function tituloIssueGitHub(string $destino, string $asunto): string
    {
        $prefijo = $destino === 'admin_server' ? '[Servidor] ' : '[Desarrollo] ';

        return $prefijo.$asunto;
    }

    /** @return list<string> */
    private static function etiquetasIssueGitHub(string $destino, string $tipo): array
    {
        return [
            'origen:panel',
            $destino === 'admin_server' ? 'servidor' : 'desarrollo',
            $tipo,
        ];
    }

    private static function cuerpoIssueGitHub(
        int $id,
        string $destino,
        string $tipo,
        DateTimeImmutable $creadoEn,
        string $descripcion,
    ): string {
        $etiquetaDestino = $destino === 'admin_server' ? 'Servidor (`admin_server`)' : 'Desarrollo (`desarrollador`)';
        $etiquetaTipo = match ($tipo) {
            'reclamo' => 'Reclamo',
            'pedido' => 'Pedido',
            default => 'Ticket',
        };
        $fechaLocal = $creadoEn->setTimezone(new DateTimeZone(self::ZONA_MENDOZA))->format('d/m/Y H:i');

        return implode("\n", [
            sprintf('- **Ticket interno:** #%d', $id),
            sprintf('- **Destino:** %s', $etiquetaDestino),
            sprintf('- **Tipo:** %s', $etiquetaTipo),
            sprintf('- **Fecha (Mendoza):** %s', $fechaLocal),
            '',
            '---',
            '',
            $descripcion,
        ]);
    }

    private static function limpiarMensajeError(string $mensaje): string
    {
        $limpio = trim((string) preg_replace('/\s+/', ' ', $mensaje));
        if ($limpio === '') {
            return 'No se pudo publicar la issue en GitHub.';
        }

        return mb_substr($limpio, 0, 290);
    }
}
