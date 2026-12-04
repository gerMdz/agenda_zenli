<?php

declare(strict_types=1);

namespace App\Administracion;

use App\Agenda\TurnoNoDisponible;
use App\Entity\Bloqueo;
use App\Entity\Espacio;
use App\Entity\EventoTurnoAdministrativo;
use App\Entity\OcupacionProfesional;
use App\Entity\OcupacionRecurso;
use App\Entity\PoliticaReserva;
use App\Entity\PreparacionAgenda;
use App\Entity\Profesional;
use App\Entity\PromocionPortada;
use App\Entity\ServicioPortada;
use App\Entity\TurnoAdministrativo;
use App\Entity\UsuarioInterno;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class AgendaAdministrativa
{
    private const POLITICA = 'preparacion_agenda_admin';
    private const POLITICA_RECORDATORIO = 'recordatorio_whatsapp';
    public const PLANTILLA_RECORDATORIO_INICIAL = 'Hola {cliente}, te recordamos tu turno en Zenli para {servicio} el {dia} a las {hora} hs. ¡Te esperamos!';
    private const ZONA = 'America/Argentina/Mendoza';
    private const INSTANTE = TransaccionEntidades::INSTANTE;
    private const AUDITORIA = 'Y-m-d H:i:s.uP';

    public function __construct(
        private EntityManagerInterface $entidades,
        private HorariosProfesionales $horarios,
    )
    {
    }

    public function consultar(string $fecha, ?string $propia = null, ?string $hasta = null, bool $incluirOcupaciones = false): array
    {
        $dia = self::fecha($fecha, 'Y-m-d');
        $ultimo = self::fecha($hasta ?? $fecha, 'Y-m-d');
        if ($ultimo < $dia || $ultimo > $dia->modify('+30 days')) {
            throw new InvalidArgumentException('El período debe tener entre 1 y 31 días.');
        }
        $periodo = ['hasta' => $ultimo->modify('+1 day'), 'desde' => $dia];
        $propio = $propia === null ? '' : <<<'DQL'
             AND EXISTS (SELECT propia.id FROM App\Entity\OcupacionProfesional propia WHERE propia.turno = t AND propia.profesional = :propia)
            DQL;

        $filas = $this->consulta(<<<DQL
            SELECT t.id AS id, t.servicioNombre AS servicio, t.clienteNombre AS cliente, t.clienteId AS cliente_id, t.inicio AS inicio, t.fin AS fin,
                   t.revision AS revision, t.asistencia AS asistencia, t.servicioId AS servicio_id, e.id AS espacio_id, e.nombre AS espacio,
                   t.profesionalesRequeridos AS profesionales_requeridos, t.senaPagada AS sena_pagada,
                   t.senaImporteCentavos AS sena_importe_centavos,
                   t.promocionId AS promocion_id, t.promocionNombre AS promocion_nombre
            FROM App\\Entity\\OcupacionRecurso o JOIN o.turno t JOIN o.espacio e
            WHERE t.inicio < :hasta AND t.fin > :desde AND t.canceladoEn IS NULL $propio
            ORDER BY t.inicio, t.id
            DQL, $periodo, $propia);
        $equipos = $this->equipos(array_column($filas, 'id'));
        $clienteIds = array_values(array_filter(array_unique(array_column($filas, 'cliente_id'))));
        $clientesDatos = empty($clienteIds) ? [] : $this->entidades->getConnection()->fetchAllAssociative(
            "SELECT id::text, telefono, no_contactar FROM clientes WHERE id::text IN (?)",
            [$clienteIds],
            [ArrayParameterType::STRING],
        );
        $clientesMapa = [];
        foreach ($clientesDatos as $cd) {
            $clientesMapa[$cd['id']] = $cd;
        }

        $observacionesMapa = [];
        $visitasMapa = [];
        if (!empty($clienteIds)) {
            $obs = $this->entidades->getConnection()->fetchAllAssociative(
                "SELECT cliente_id::text, texto FROM (
                    SELECT cliente_id, texto, ROW_NUMBER() OVER (PARTITION BY cliente_id ORDER BY id DESC) as rn
                    FROM observaciones_clientes WHERE cliente_id::text IN (?)
                ) sub WHERE rn = 1",
                [$clienteIds],
                [ArrayParameterType::STRING],
            );
            foreach ($obs as $o) {
                $observacionesMapa[$o['cliente_id']] = $o['texto'];
            }

            $vis = $this->entidades->getConnection()->fetchAllAssociative(
                "SELECT cliente_id::text, servicio_nombre, to_char(inicio AT TIME ZONE 'America/Argentina/Mendoza', 'DD/MM/YYYY') as fecha
                 FROM (
                    SELECT cliente_id, servicio_nombre, inicio,
                           ROW_NUMBER() OVER (PARTITION BY cliente_id ORDER BY inicio DESC) as rn
                    FROM turnos_administrativos
                    WHERE cliente_id::text IN (:ids) AND cancelado_en IS NULL AND asistencia = 'atendido' AND inicio < :ahora
                 ) sub WHERE rn = 1",
                ['ids' => $clienteIds, 'ahora' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM)],
                ['ids' => ArrayParameterType::STRING, 'ahora' => ParameterType::STRING],
            );
            foreach ($vis as $v) {
                $visitasMapa[$v['cliente_id']] = $v['fecha'].' · '.$v['servicio_nombre'];
            }
        }

        $turnos = [];
        foreach ($filas as $fila) {
            $equipo = $equipos[$fila['id']]['ids'] ?? [];
            $requeridos = $fila['profesionales_requeridos'];
            $clienteIdStr = self::texto($fila['cliente_id']);
            $clienteInfo = $clienteIdStr !== null ? ($clientesMapa[$clienteIdStr] ?? null) : null;
            $turnos[] = [
                'id' => (string) $fila['id'], 'servicio' => $fila['servicio'], 'cliente' => $fila['cliente'], 'cliente_id' => $clienteIdStr,
                'cliente_telefono' => $clienteInfo['telefono'] ?? null,
                'cliente_no_contactar' => (bool) ($clienteInfo['no_contactar'] ?? false),
                'cliente_observacion' => $clienteIdStr !== null ? ($observacionesMapa[$clienteIdStr] ?? null) : null,
                'cliente_ultima_visita' => $clienteIdStr !== null ? ($visitasMapa[$clienteIdStr] ?? null) : null,
                'inicio' => $fila['inicio']->format(DATE_ATOM), 'fin' => $fila['fin']->format(DATE_ATOM),
                'revision' => $fila['revision'], 'asistencia' => $fila['asistencia'], 'servicio_id' => self::texto($fila['servicio_id']),
                'espacio_id' => (string) $fila['espacio_id'], 'espacio' => $fila['espacio'], 'equipo' => $equipo,
                'duracion' => (int) round(($fila['fin']->getTimestamp() - $fila['inicio']->getTimestamp()) / 60),
                'profesionales' => implode(', ', $equipos[$fila['id']]['nombres'] ?? []),
                'profesionales_requeridos' => $requeridos, 'sena_pagada' => $fila['sena_pagada'],
                'sena_importe_centavos' => self::texto($fila['sena_importe_centavos']),
                'promocion_id' => self::texto($fila['promocion_id']),
                'promocion_nombre' => $fila['promocion_nombre'],
                'equipo_incompleto' => $requeridos === null || count($equipo) < $requeridos,
                'editable' => $propia === null || $equipo === [$propia],
            ];
        }

        $zona = new DateTimeZone(self::ZONA);
        $medianoche = static fn (DateTimeImmutable $instante): bool => $instante->setTimezone($zona)->format('H:i:s.u') === '00:00:00.000000';
        $bloqueos = array_map(static fn (array $b): array => [
            'id' => (string) $b['id'], 'inicio' => $b['inicio']->format(DATE_ATOM), 'fin' => $b['fin']->format(DATE_ATOM),
            'profesional_id' => (string) $b['profesional_id'], 'profesionales' => $b['profesionales'],
            'todo_el_dia' => $medianoche($b['inicio']) && $medianoche($b['fin']),
        ], $this->consulta(<<<'DQL'
            SELECT b.id AS id, b.inicio AS inicio, b.fin AS fin, p.id AS profesional_id, p.nombre AS profesionales
            FROM App\Entity\Bloqueo b JOIN b.profesional p
            WHERE b.gestionHorarios = true AND b.inicio < :hasta AND b.fin > :desde
            DQL.($propia === null ? '' : ' AND p.id = :propia').' ORDER BY b.inicio, b.id', $periodo, $propia));

        $bloqueosEspacios = array_map(static fn (array $b): array => [
            'id' => (string) $b['id'], 'inicio' => $b['inicio']->format(DATE_ATOM), 'fin' => $b['fin']->format(DATE_ATOM),
            'espacio_id' => (string) $b['espacio_id'], 'espacio' => $b['espacio'], 'motivo' => $b['motivo'],
            'todo_el_dia' => $medianoche($b['inicio']) && $medianoche($b['fin']),
        ], $this->consulta(<<<'DQL'
            SELECT b.id AS id, b.inicio AS inicio, b.fin AS fin, b.motivo AS motivo, e.id AS espacio_id, e.nombre AS espacio
            FROM App\Entity\Bloqueo b JOIN b.espacio e
            WHERE e.activo = true AND b.inicio < :hasta AND b.fin > :desde
            ORDER BY b.inicio, b.id
            DQL, $periodo, null));

        $filas = $this->consulta(<<<DQL
            SELECT pa.id AS id, pa.tipo AS tipo, t.id AS turno_id, e.id AS espacio_id, e.nombre AS espacio, o.inicio AS inicio, o.fin AS fin,
                   pa.revision AS revision
            FROM App\\Entity\\OcupacionRecurso o JOIN o.preparacion pa JOIN pa.turno t JOIN o.espacio e
            WHERE pa.eliminada = false AND t.canceladoEn IS NULL AND o.inicio < :hasta AND o.fin > :desde $propio
            ORDER BY o.inicio, pa.id
            DQL, $periodo, $propia);
        $equiposPreparacion = $propia === null ? [] : $this->equipos(array_column($filas, 'turno_id'));
        $preparaciones = array_map(static fn (array $p): array => [
            'id' => (string) $p['id'], 'tipo' => $p['tipo'], 'turno_id' => (string) $p['turno_id'], 'espacio_id' => (string) $p['espacio_id'],
            'espacio' => $p['espacio'], 'inicio' => $p['inicio']->format(DATE_ATOM), 'fin' => $p['fin']->format(DATE_ATOM),
            'revision' => $p['revision'],
            'editable' => $propia === null || count($equiposPreparacion[$p['turno_id']]['ids'] ?? []) === 1,
        ], $filas);

        $servicios = $this->entidades->createQuery(<<<'DQL'
            SELECT s.id AS id, s.nombre AS nombre, s.duracionMinima AS duracion_minima, s.profesionalesRequeridos AS profesionales_requeridos,
                   s.vigente AS vigente
            FROM App\Entity\ServicioPortada s ORDER BY s.orden, s.nombre
            DQL)->getArrayResult();
        $promociones = $this->entidades->createQuery(<<<'DQL'
            SELECT p.id AS id, p.nombre AS nombre, p.visible AS visible, p.vigente AS vigente
            FROM App\Entity\PromocionPortada p
            WHERE p.eliminado = false
            ORDER BY p.orden, p.nombre, p.id
            DQL)->getArrayResult();
        $espaciosPorServicio = [];
        foreach ($this->entidades->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT spe.servicio_id, spe.recurso_id::text AS recurso_id
            FROM servicios_portada_espacios spe
            JOIN recursos r ON r.id = spe.recurso_id
            ORDER BY r.nombre, r.id
            SQL) as $fila) {
            $espaciosPorServicio[(string) $fila['servicio_id']][] = $fila['recurso_id'];
        }
        $profesionales = $this->consulta(
            'SELECT p.id AS id, p.nombre AS nombre, IDENTITY(p.usuario) AS usuario FROM App\Entity\Profesional p WHERE p.activa = true'
            .($propia === null ? '' : ' AND p.id = :propia').' ORDER BY p.nombre',
            [],
            $propia,
        );
        $serviciosPorProfesional = [];
        foreach ($this->entidades->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT ps.profesional_id::text AS profesional_id, ps.servicio_id::text AS servicio_id
            FROM profesionales_servicios ps
            JOIN servicios_portada s ON s.id = ps.servicio_id
            ORDER BY s.orden, s.nombre, s.id
            SQL) as $fila) {
            $serviciosPorProfesional[$fila['profesional_id']][] = $fila['servicio_id'];
        }

        $agenda = [
            'servicios' => array_map(
                static fn (array $s): array => ['id' => (string) $s['id']] + $s + ['espacios_ids' => $espaciosPorServicio[(string) $s['id']] ?? []],
                $servicios,
            ),
            'promociones' => array_map(
                static fn (array $p): array => [
                    'id' => (string) $p['id'],
                    'nombre' => $p['nombre'],
                    'visible' => (bool) $p['visible'],
                    'vigente' => (bool) $p['vigente'],
                ],
                $promociones,
            ),
            'profesionales' => array_map(static fn (array $p): array => [
                'id' => (string) $p['id'], 'nombre' => $p['nombre'], 'tiene_cuenta' => $p['usuario'] === null ? 0 : 1,
                'servicios_ids' => $serviciosPorProfesional[(string) $p['id']] ?? [],
            ], $profesionales),
            'espacios' => $this->espacios(),
            'preparacion' => $this->preparacion(),
            'preparaciones' => $preparaciones,
            'turnos' => $turnos,
            'bloqueos' => $bloqueos,
            'bloqueos_espacios' => $bloqueosEspacios,
            'feriados' => $this->entidades->getConnection()->fetchFirstColumn(
                "SELECT to_char(fecha, 'YYYY-MM-DD') FROM feriados_agenda WHERE activo AND fecha BETWEEN ? AND ? ORDER BY fecha",
                [$dia->format('Y-m-d'), $ultimo->format('Y-m-d')],
            ),
            'plantilla_recordatorio' => $this->plantillaRecordatorio(),
        ];
        if ($incluirOcupaciones) {
            $agenda['ocupaciones_espacios'] = $this->ocupacionesEspacios($periodo['desde'], $periodo['hasta']);
        }

        return $agenda;
    }

    private function ocupacionesEspacios(DateTimeImmutable $desde, DateTimeImmutable $hasta): array
    {
        // Ocupaciones anónimas para orientar la consulta sin conexión, incluso en la vista profesional.
        $filas = $this->entidades->getConnection()->fetchAllAssociative(<<<'SQL'
            WITH periodo AS (SELECT tstzrange(CAST(? AS timestamptz), CAST(? AS timestamptz), '[)') AS rango),
                 ocupaciones AS (
                    SELECT recurso_id, inicio, fin FROM ocupaciones_recursos
                    UNION ALL
                    SELECT recurso_id, inicio, fin FROM bloqueos WHERE recurso_id IS NOT NULL
                 ),
                 espacios AS (
                    SELECT r.id, range_agg(tstzrange(o.inicio, o.fin, '[)') * p.rango) AS rangos
                    FROM ocupaciones o JOIN recursos r ON r.id = o.recurso_id AND r.activo
                    CROSS JOIN periodo p
                    WHERE o.inicio < upper(p.rango) AND o.fin > lower(p.rango)
                    GROUP BY r.id
                 )
            SELECT e.id::text AS espacio_id, lower(tramo.rango) AS inicio, upper(tramo.rango) AS fin
            FROM espacios e CROSS JOIN LATERAL unnest(e.rangos) AS tramo(rango)
            ORDER BY e.id, inicio
            SQL, [$desde->format(DATE_ATOM), $hasta->format(DATE_ATOM)]);

        return array_map(static fn (array $fila): array => [
            'espacio_id' => $fila['espacio_id'],
            'inicio' => (new DateTimeImmutable($fila['inicio']))->format(DATE_ATOM),
            'fin' => (new DateTimeImmutable($fila['fin']))->format(DATE_ATOM),
        ], $filas);
    }

    /** @return array{turnos: list<array>, hay_mas: bool} */
    public function buscarTurnos(string $nombre, ?string $propia): array
    {
        $nombre = trim($nombre);
        if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 150 || str_contains($nombre, "\0")) {
            throw new InvalidArgumentException('Ingresá entre 2 y 150 caracteres del nombre del cliente.');
        }

        $alcance = $propia === null ? '' : <<<'SQL'
            AND EXISTS (SELECT 1 FROM ocupaciones_profesionales p
                        WHERE p.turno_admin_id = t.id AND p.profesional_id = :propia)
            SQL;
        $parametros = ['nombre' => $nombre];
        if ($propia !== null) {
            $parametros['propia'] = $propia;
        }
        $turnos = $this->entidades->getConnection()->fetchAllAssociative(<<<SQL
            SELECT t.id::text AS id, t.cliente_id::text AS cliente_id, t.cliente_nombre AS cliente, t.servicio_nombre AS servicio,
                   t.inicio, t.fin, t.asistencia, t.promocion_id::text AS promocion_id, t.promocion_nombre,
                   c.telefono AS cliente_telefono, COALESCE(c.no_contactar, FALSE) AS cliente_no_contactar
            FROM turnos_administrativos t
            LEFT JOIN clientes c ON c.id = t.cliente_id
            WHERE t.cancelado_en IS NULL
              AND strpos(lower(translate(t.cliente_nombre, 'áéíóúüÁÉÍÓÚÜÑ', 'aeiouuAEIOUUñ')),
                         lower(translate(:nombre, 'áéíóúüÁÉÍÓÚÜÑ', 'aeiouuAEIOUUñ'))) > 0
              $alcance
            ORDER BY t.inicio DESC, t.id DESC
            LIMIT 51
            SQL, $parametros);

        $clienteIds = array_values(array_filter(array_unique(array_column($turnos, 'cliente_id'))));
        $observacionesMapa = [];
        $visitasMapa = [];
        if (!empty($clienteIds)) {
            $obs = $this->entidades->getConnection()->fetchAllAssociative(
                "SELECT cliente_id::text, texto FROM (
                    SELECT cliente_id, texto, ROW_NUMBER() OVER (PARTITION BY cliente_id ORDER BY id DESC) as rn
                    FROM observaciones_clientes WHERE cliente_id::text IN (?)
                ) sub WHERE rn = 1",
                [$clienteIds],
                [ArrayParameterType::STRING],
            );
            foreach ($obs as $o) {
                $observacionesMapa[$o['cliente_id']] = $o['texto'];
            }

            $vis = $this->entidades->getConnection()->fetchAllAssociative(
                "SELECT cliente_id::text, servicio_nombre, to_char(inicio AT TIME ZONE 'America/Argentina/Mendoza', 'DD/MM/YYYY') as fecha
                 FROM (
                    SELECT cliente_id, servicio_nombre, inicio,
                           ROW_NUMBER() OVER (PARTITION BY cliente_id ORDER BY inicio DESC) as rn
                    FROM turnos_administrativos
                    WHERE cliente_id::text IN (:ids) AND cancelado_en IS NULL AND asistencia = 'atendido' AND inicio < :ahora
                 ) sub WHERE rn = 1",
                ['ids' => $clienteIds, 'ahora' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM)],
                ['ids' => ArrayParameterType::STRING, 'ahora' => ParameterType::STRING],
            );
            foreach ($vis as $v) {
                $visitasMapa[$v['cliente_id']] = $v['fecha'].' · '.$v['servicio_nombre'];
            }
        }

        return ['turnos' => array_map(static function (array $turno) use ($observacionesMapa, $visitasMapa): array {
            $turno['inicio'] = (new DateTimeImmutable($turno['inicio']))->format(DATE_ATOM);
            $turno['fin'] = (new DateTimeImmutable($turno['fin']))->format(DATE_ATOM);
            $cid = $turno['cliente_id'];
            $turno['cliente_observacion'] = $cid !== null ? ($observacionesMapa[$cid] ?? null) : null;
            $turno['cliente_ultima_visita'] = $cid !== null ? ($visitasMapa[$cid] ?? null) : null;

            return $turno;
        }, array_slice($turnos, 0, 50)), 'hay_mas' => count($turnos) > 50];
    }

    public function guardarFeriado(string $fecha, mixed $activo, string $autor): void
    {
        self::fecha($fecha, 'Y-m-d');
        if (!is_bool($activo)) {
            throw new InvalidArgumentException('Indicá si la fecha se marca como feriado.');
        }

        $this->entidades->getConnection()->executeStatement(<<<'SQL'
            INSERT INTO feriados_agenda (fecha, activo, creado_por, actualizado_por)
            VALUES (?, ?, ?, ?)
            ON CONFLICT (fecha) DO UPDATE
            SET activo = EXCLUDED.activo, actualizado_por = EXCLUDED.actualizado_por, actualizado_en = now()
            WHERE feriados_agenda.activo IS DISTINCT FROM EXCLUDED.activo
            SQL, [$fecha, $activo, $autor, $autor], [ParameterType::STRING, ParameterType::BOOLEAN]);
    }

    public function configuracion(): array
    {
        $profesionales = $this->entidades->createQuery(<<<'DQL'
            SELECT p.id AS id, p.nombre AS nombre, IDENTITY(p.usuario) AS usuario, u.roles AS roles
            FROM App\Entity\Profesional p LEFT JOIN p.usuario u
            WHERE p.activa = true ORDER BY p.nombre
            DQL)->getArrayResult();

        return [
            'profesionales' => array_map(static fn (array $p): array => [
                'id' => (string) $p['id'], 'nombre' => $p['nombre'], 'tiene_cuenta' => $p['usuario'] === null ? 0 : 1,
                'admin' => $p['roles'] !== null && UsuarioInterno::rolesAdministrativos($p['roles']) ? 1 : 0,
            ], $profesionales),
            'espacios' => $this->espacios(true, true),
            'preparacion' => $this->preparacion(),
            'preparacion_auditoria' => $this->auditoriaPreparacion(),
        ];
    }

    private function espacios(bool $conAuditoria = false, bool $incluirInactivos = false): array
    {
        $columnas = 'e.id AS id, e.nombre AS nombre, e.detalle AS detalle';
        if ($conAuditoria) {
            $columnas .= ', e.activo AS activo, e.creadoPor AS creado_por, e.creadoEn AS creado_en, e.actualizadoPor AS actualizado_por, e.actualizadoEn AS actualizado_en';
        }
        $filtro = $incluirInactivos ? '' : ' WHERE e.activo = true';
        $orden = $incluirInactivos ? 'e.activo DESC, e.nombre ASC, e.id ASC' : 'e.nombre ASC, e.id ASC';
        $filas = $this->entidades->createQuery("SELECT $columnas FROM App\\Entity\\Espacio e$filtro ORDER BY $orden")
            ->getArrayResult();
        if (!$conAuditoria) {
            return array_map(static fn (array $e): array => ['id' => (string) $e['id']] + $e, $filas);
        }
        $conexion = $this->entidades->getConnection();
        $autores = new NombresAutores($conexion);
        $ids = [];
        foreach ($filas as $e) {
            $ids[] = $e['creado_por'];
            $ids[] = $e['actualizado_por'];
        }
        $mapa = $autores->resolver($ids);
        $bloqueosPorEspacio = [];
        foreach ($conexion->fetchAllAssociative(
            'SELECT recurso_id::text AS recurso_id, COUNT(*)::int AS total FROM bloqueos WHERE recurso_id IS NOT NULL AND fin > now() GROUP BY recurso_id',
        ) as $fila) {
            $bloqueosPorEspacio[$fila['recurso_id']] = (int) $fila['total'];
        }

        return array_map(static fn (array $e): array => [
            'id' => (string) $e['id'],
            'nombre' => $e['nombre'],
            'detalle' => $e['detalle'],
            'activo' => (bool) $e['activo'],
            'bloqueos_activos' => $bloqueosPorEspacio[(string) $e['id']] ?? 0,
            'auditoria' => $autores->auditoria($e['creado_por'], $e['creado_en'], $e['actualizado_por'], $e['actualizado_en'], $mapa),
        ], $filas);
    }

    private function auditoriaPreparacion(): ?array
    {
        $fila = $this->entidades->createQuery('SELECT p.actualizadoPor AS actualizado_por, p.actualizadoEn AS actualizado_en FROM App\Entity\PoliticaReserva p WHERE p.clave = :clave')
            ->setParameter('clave', self::POLITICA)->getOneOrNullResult();
        if ($fila === null) {
            return null;
        }
        $autores = new NombresAutores($this->entidades->getConnection());
        $mapa = $autores->resolver([$fila['actualizado_por']]);

        return $autores->ultimaModificacion($fila['actualizado_por'], $fila['actualizado_en'], $mapa);
    }

    public function guardarEspacio(array $datos, ?string $id, ?string $autor = null): void
    {
        $nombre = $datos['nombre'] ?? null;
        $detalle = $datos['detalle'] ?? '';
        if (!is_string($nombre) || preg_match('/\A[^\x00]{1,120}\z/u', trim($nombre)) !== 1
            || !is_string($detalle) || preg_match('/\A[^\x00]{0,1000}\z/u', trim($detalle)) !== 1) {
            throw new InvalidArgumentException('Ingresá un nombre y un detalle de hasta 1000 caracteres.');
        }
        $ahora = new DateTimeImmutable();
        if ($id === null) {
            $espacio = new Espacio();
            $espacio->codigo = 'ESP_'.bin2hex(random_bytes(12));
            $espacio->creadoPor = $autor;
            $espacio->creadoEn = $ahora;
            $this->entidades->persist($espacio);
        } else {
            $espacio = $this->entidades->createQuery('SELECT e FROM App\Entity\Espacio e WHERE e.id = :id')
                ->setParameter('id', self::id($id))->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult()
                ?? throw new HttpException(404, 'El espacio ya no está disponible.');
        }
        $espacio->nombre = trim($nombre);
        $espacio->detalle = trim($detalle);
        $espacio->actualizadoPor = $autor;
        $espacio->actualizadoEn = $ahora;
        $this->entidades->flush();
    }

    public function cambiarEstadoEspacio(string $id, bool $activo, ?string $autor = null): void
    {
        $id = self::id($id);
        TransaccionEntidades::ejecutar($this->entidades, function () use ($id, $activo, $autor): void {
            // Bloquea la fila del espacio en `recursos` (mismo orden que cargar/confirmar/modificarPreparacion).
            $espacio = $this->bloquearEspacio($id, false) ?? throw new HttpException(404, 'El espacio no existe.');
            if (!$activo) {
                $conexion = $this->entidades->getConnection();
                $ocupacion = $conexion->fetchAssociative(<<<'SQL'
                    SELECT COALESCE(t.inicio, s.inicio, o.inicio) AS turno_inicio
                    FROM ocupaciones_recursos o
                    LEFT JOIN turnos_administrativos t ON t.id = o.turno_admin_id
                    LEFT JOIN reserva_sesiones s ON s.id = o.sesion_id
                    WHERE o.recurso_id = ? AND o.fin > statement_timestamp()
                    ORDER BY o.inicio LIMIT 1
                    SQL, [$id]);
                if ($ocupacion !== false) {
                    $fecha = (new DateTimeImmutable($ocupacion['turno_inicio']))
                        ->setTimezone(new DateTimeZone(self::ZONA))->format('d/m/Y H:i');
                    throw new TurnoNoDisponible("El espacio tiene turnos o preparaciones en curso o futuros (el próximo es el $fecha). Movelos o cancelalos antes de desactivarlo.");
                }
            }
            $espacio->activo = $activo;
            $espacio->actualizadoPor = $autor;
            $espacio->actualizadoEn = new DateTimeImmutable();
        });
    }

    public function bloqueosEspacio(string $id): array
    {
        $id = self::id($id);
        $espacio = $this->entidades->createQuery('SELECT e FROM App\Entity\Espacio e WHERE e.id = :id')
            ->setParameter('id', $id)->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
        if (!$espacio instanceof Espacio) {
            throw new HttpException(404, 'El espacio no existe.');
        }
        $filas = $this->entidades->createQuery(<<<'DQL'
            SELECT b.id AS id, b.inicio AS inicio, b.fin AS fin, b.motivo AS motivo,
                   b.creadoPor AS creado_por, b.creadoEn AS creado_en
            FROM App\Entity\Bloqueo b
            WHERE b.espacio = :id
            ORDER BY b.inicio DESC, b.id DESC
            DQL)->setParameter('id', $id)->setMaxResults(100)->getArrayResult();

        $autores = new NombresAutores($this->entidades->getConnection());
        $mapa = $autores->resolver(array_column($filas, 'creado_por'));
        $zona = new DateTimeZone(self::ZONA);
        $ahora = new DateTimeImmutable();

        return [
            'espacio' => [
                'id' => (string) $espacio->id,
                'nombre' => $espacio->nombre,
                'activo' => $espacio->activo,
            ],
            'bloqueos' => array_map(static function (array $b) use ($zona, $ahora, $mapa): array {
                $inicioLocal = $b['inicio']->setTimezone($zona);
                $finLocal = $b['fin']->setTimezone($zona);
                $todoElDia = $inicioLocal->format('H:i:s.u') === '00:00:00.000000'
                    && $finLocal->format('H:i:s.u') === '00:00:00.000000'
                    && $finLocal->format('Y-m-d') === $inicioLocal->modify('+1 day')->format('Y-m-d');
                $horaFin = $todoElDia || $finLocal->format('Y-m-d') > $inicioLocal->format('Y-m-d')
                    ? '24:00'
                    : $finLocal->format('H:i');

                return [
                    'id' => (string) $b['id'],
                    'fecha' => $inicioLocal->format('Y-m-d'),
                    'inicio' => $b['inicio']->format(DATE_ATOM),
                    'fin' => $b['fin']->format(DATE_ATOM),
                    'todo_el_dia' => $todoElDia,
                    'hora_inicio' => $inicioLocal->format('H:i'),
                    'hora_fin' => $horaFin,
                    'motivo' => $b['motivo'],
                    'pasado' => $b['fin'] <= $ahora,
                    'creado_por' => $b['creado_por'] === null ? null : ($mapa[(string) $b['creado_por']] ?? null),
                    'creado_en' => $b['creado_en']?->format(DATE_ATOM),
                ];
            }, $filas),
        ];
    }

    public function agregarBloqueoEspacio(string $id, array $datos, ?string $autor = null): string
    {
        $id = self::id($id);
        $fecha = self::fecha($datos['fecha'] ?? null, 'Y-m-d');
        $todoElDia = $datos['todo_el_dia'] ?? false;
        if (!is_bool($todoElDia)) {
            throw new InvalidArgumentException('Indicá si el bloqueo abarca todo el día.');
        }
        $zona = new DateTimeZone(self::ZONA);
        if ($todoElDia) {
            $inicio = $fecha;
            $fin = $fecha->modify('+1 day');
        } else {
            $horaInicio = self::horaBloqueo($datos['hora_inicio'] ?? null, false);
            $horaFin = self::horaBloqueo($datos['hora_fin'] ?? null, true);
            if ($horaFin <= $horaInicio) {
                throw new InvalidArgumentException('La hora de fin debe ser posterior al inicio.');
            }
            $inicio = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $fecha->format('Y-m-d').' '.$horaInicio, $zona);
            $fin = str_starts_with($horaFin, '24:')
                ? $fecha->modify('+1 day')
                : DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $fecha->format('Y-m-d').' '.$horaFin, $zona);
            if ($inicio === false || $fin === false) {
                throw new InvalidArgumentException('Ingresá horarios válidos para el bloqueo.');
            }
        }
        $motivo = $datos['motivo'] ?? '';
        if (!is_string($motivo) || preg_match('/\A[^\x00]{0,200}\z/u', trim($motivo)) !== 1) {
            throw new InvalidArgumentException('El motivo del bloqueo puede tener hasta 200 caracteres.');
        }
        $motivoLimpio = trim($motivo);

        return TransaccionEntidades::ejecutar($this->entidades, function () use ($id, $inicio, $fin, $motivoLimpio, $autor, $zona): string {
            $espacio = $this->bloquearEspacio($id, false) ?? throw new HttpException(404, 'El espacio no existe.');
            if (!$espacio->activo) {
                throw new InvalidArgumentException('Solo podés bloquear espacios activos.');
            }
            $conexion = $this->entidades->getConnection();
            $conflicto = $conexion->fetchAssociative(<<<'SQL'
                SELECT COALESCE(t.inicio, s.inicio, o.inicio) AS turno_inicio
                FROM ocupaciones_recursos o
                LEFT JOIN turnos_administrativos t ON t.id = o.turno_admin_id
                LEFT JOIN reserva_sesiones s ON s.id = o.sesion_id
                WHERE o.recurso_id = ? AND o.fin > ? AND o.inicio < ?
                ORDER BY o.inicio LIMIT 1
                SQL, [$id, $inicio->format(DATE_ATOM), $fin->format(DATE_ATOM)]);
            if ($conflicto !== false) {
                $fechaConflicto = (new DateTimeImmutable($conflicto['turno_inicio']))
                    ->setTimezone($zona)->format('d/m/Y H:i');
                throw new TurnoNoDisponible("Ya hay un turno o preparación el $fechaConflicto en este espacio. Movelo o cancelalo antes de bloquearlo.");
            }
            $superpuesto = $conexion->fetchOne(
                'SELECT 1 FROM bloqueos WHERE recurso_id = ? AND fin > ? AND inicio < ? LIMIT 1',
                [$id, $inicio->format(DATE_ATOM), $fin->format(DATE_ATOM)],
            );
            if ($superpuesto !== false) {
                throw new TurnoNoDisponible('Ya existe un bloqueo de este espacio en ese horario.');
            }
            $bloqueo = new Bloqueo();
            $bloqueo->espacio = $espacio;
            $bloqueo->inicio = $inicio;
            $bloqueo->fin = $fin;
            $bloqueo->motivo = $motivoLimpio === '' ? null : $motivoLimpio;
            $bloqueo->creadoPor = $autor;
            $bloqueo->creadoEn = new DateTimeImmutable();
            $bloqueo->gestionHorarios = false;
            $this->entidades->persist($bloqueo);
            $this->entidades->flush();

            return (string) $bloqueo->id;
        });
    }

    public function eliminarBloqueoEspacio(string $bloqueoId): string
    {
        $bloqueoId = self::id($bloqueoId);

        return TransaccionEntidades::ejecutar($this->entidades, function () use ($bloqueoId): string {
            $bloqueo = $this->entidades->createQuery('SELECT b FROM App\Entity\Bloqueo b WHERE b.id = :id AND b.espacio IS NOT NULL')
                ->setParameter('id', $bloqueoId)->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
            if (!$bloqueo instanceof Bloqueo || $bloqueo->espacio === null) {
                throw new HttpException(404, 'El bloqueo del espacio no existe.');
            }
            $espacioId = (string) $bloqueo->espacio->id;
            $this->entidades->remove($bloqueo);

            return $espacioId;
        });
    }

    private static function horaBloqueo(mixed $valor, bool $permitirMedianoche): string
    {
        if (!is_string($valor)) {
            throw new InvalidArgumentException('Ingresá horarios válidos para el bloqueo.');
        }
        if ($permitirMedianoche && in_array($valor, ['24:00', '24:00:00'], true)) {
            return '24:00:00';
        }
        if (preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/', $valor) !== 1) {
            throw new InvalidArgumentException('Ingresá horarios válidos en formato de 24 horas.');
        }

        return strlen($valor) === 5 ? $valor.':00' : $valor;
    }

    public function guardarPreparacion(array $datos, ?string $autor = null): void
    {
        TransaccionEntidades::ejecutar($this->entidades, function () use ($datos, $autor): void {
            // Serializa los cambios de política y los ajustes individuales de cada servicio.
            $this->entidades->getConnection()->executeStatement('LOCK TABLE politicas_reservas IN SHARE ROW EXCLUSIVE MODE');
            $registro = $this->entidades->createQuery('SELECT p FROM App\Entity\PoliticaReserva p WHERE p.clave = :clave')
                ->setParameter('clave', self::POLITICA)->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
            $actual = $registro?->valor ?? [];
            $servicios = (array) ($actual['servicios'] ?? []);
            $serviciosPrevios = (array) ($actual['servicios_previos'] ?? []);
            if (array_key_exists('servicio', $datos)) {
                $servicio = self::id($datos['servicio']);
                $activarPorServicio = ($datos['activar_por_servicio'] ?? false) === true;
                if (($actual['modo'] ?? null) !== 'por_servicio') {
                    if (!$activarPorServicio) {
                        throw new InvalidArgumentException('Activá la preparación individual desde Preparación.');
                    }
                    $modoActual = $actual['modo'] ?? 'predeterminado';
                    $actual = [
                        'modo' => 'por_servicio',
                        'minutos' => $modoActual === 'predeterminado' ? 0 : (int) ($actual['minutos'] ?? 0),
                        'minutos_previos' => $modoActual === 'predeterminado' ? 0 : (int) ($actual['minutos_previos'] ?? 0),
                    ];
                }
                $tienePosterior = array_key_exists('minutos', $datos) || array_key_exists('minutos_posteriores', $datos);
                $tienePrevio = array_key_exists('minutos_previos', $datos);
                if ((!$tienePosterior && !$tienePrevio) || $this->entidades->find(ServicioPortada::class, $servicio) === null) {
                    throw new InvalidArgumentException('Elegí un servicio del catálogo e indicá su preparación.');
                }
                if ($tienePosterior) {
                    $valorPosterior = array_key_exists('minutos_posteriores', $datos) ? $datos['minutos_posteriores'] : $datos['minutos'];
                    if ($valorPosterior === null) {
                        unset($servicios[$servicio]);
                    } else {
                        $servicios[$servicio] = self::minutos($valorPosterior, 0);
                    }
                }
                if ($tienePrevio) {
                    if ($datos['minutos_previos'] === null) {
                        unset($serviciosPrevios[$servicio]);
                    } else {
                        $serviciosPrevios[$servicio] = self::minutos($datos['minutos_previos'], 0);
                    }
                }
                $politica = [
                    'modo' => 'por_servicio',
                    'minutos' => (int) ($actual['minutos'] ?? 0),
                    'minutos_previos' => (int) ($actual['minutos_previos'] ?? 0),
                ];
            } else {
                $modo = $datos['modo'] ?? null;
                $valorPosterior = array_key_exists('minutos_posteriores', $datos)
                    ? $datos['minutos_posteriores']
                    : ($datos['minutos'] ?? ($modo === 'por_servicio' ? 0 : null));
                $valorPrevio = array_key_exists('minutos_previos', $datos) ? $datos['minutos_previos'] : 0;
                $politica = match ($modo) {
                    'predeterminado' => ['modo' => $modo, 'minutos' => 0, 'minutos_previos' => 0],
                    'general' => ['modo' => $modo, 'minutos' => self::minutos($valorPosterior, 0), 'minutos_previos' => self::minutos($valorPrevio, 0)],
                    'por_servicio' => ['modo' => $modo, 'minutos' => self::minutos($valorPosterior, 0), 'minutos_previos' => self::minutos($valorPrevio, 0)],
                    default => throw new InvalidArgumentException('Elegí cómo se define la preparación.'),
                };
                if ($modo === 'por_servicio') {
                    $clavePosteriores = array_key_exists('servicios_posteriores', $datos) ? 'servicios_posteriores' : (array_key_exists('servicios', $datos) ? 'servicios' : null);
                    $tieneMapaPrevios = array_key_exists('servicios_previos', $datos);
                    if ($clavePosteriores !== null || $tieneMapaPrevios) {
                        $idsServicios = $this->entidades->createQuery('SELECT s.id FROM App\Entity\ServicioPortada s')->getSingleColumnResult();
                        if ($clavePosteriores !== null) {
                            if (!is_array($datos[$clavePosteriores])) {
                                throw new InvalidArgumentException('Revisá los tiempos de preparación por servicio.');
                            }
                            $servicios = [];
                            foreach ($idsServicios as $id) {
                                if (isset($datos[$clavePosteriores][$id])) {
                                    $servicios[$id] = self::minutos($datos[$clavePosteriores][$id], 0);
                                }
                            }
                        }
                        if ($tieneMapaPrevios) {
                            if (!is_array($datos['servicios_previos'])) {
                                throw new InvalidArgumentException('Revisá los tiempos previos de preparación por servicio.');
                            }
                            $serviciosPrevios = [];
                            foreach ($idsServicios as $id) {
                                if (isset($datos['servicios_previos'][$id])) {
                                    $serviciosPrevios[$id] = self::minutos($datos['servicios_previos'][$id], 0);
                                }
                            }
                        }
                    }
                }
            }
            if ($registro === null) {
                $registro = new PoliticaReserva();
                $registro->clave = self::POLITICA;
                $this->entidades->persist($registro);
            }
            $registro->valor = $politica;
            $registro->valor['servicios'] = (object) $servicios;
            $registro->valor['servicios_previos'] = (object) $serviciosPrevios;
            $registro->actualizadoPor = $autor;
            $registro->actualizadoEn = new DateTimeImmutable();
        });
    }

    public function plantillaRecordatorio(): string
    {
        $politica = $this->entidades->createQuery('SELECT p.valor AS valor FROM App\Entity\PoliticaReserva p WHERE p.clave = :clave')
            ->setParameter('clave', self::POLITICA_RECORDATORIO)->getOneOrNullResult()['valor'] ?? null;
        $texto = is_array($politica) && is_string($politica['texto'] ?? null) ? trim($politica['texto']) : '';

        return $texto !== '' ? $texto : self::PLANTILLA_RECORDATORIO_INICIAL;
    }

    public function guardarPlantillaRecordatorio(mixed $texto, ?string $autor = null): string
    {
        if (!is_string($texto) || str_contains($texto, "\0")) {
            throw new InvalidArgumentException('Ingresá un texto válido para el recordatorio.');
        }
        $limpio = trim(str_replace("\r\n", "\n", $texto));
        if ($limpio === '') {
            $limpio = self::PLANTILLA_RECORDATORIO_INICIAL;
        } elseif (mb_strlen($limpio) < 4 || mb_strlen($limpio) > 600) {
            throw new InvalidArgumentException('La plantilla debe tener entre 4 y 600 caracteres (o quedar vacía para restaurar el texto inicial).');
        }

        TransaccionEntidades::ejecutar($this->entidades, function () use ($limpio, $autor): void {
            $this->entidades->getConnection()->executeStatement('LOCK TABLE politicas_reservas IN SHARE ROW EXCLUSIVE MODE');
            $registro = $this->entidades->createQuery('SELECT p FROM App\Entity\PoliticaReserva p WHERE p.clave = :clave')
                ->setParameter('clave', self::POLITICA_RECORDATORIO)->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
            if ($registro === null) {
                $registro = new PoliticaReserva();
                $registro->clave = self::POLITICA_RECORDATORIO;
                $this->entidades->persist($registro);
            }
            $registro->valor = ['texto' => $limpio];
            $registro->actualizadoPor = $autor;
            $registro->actualizadoEn = new DateTimeImmutable();
        });

        return $limpio;
    }

    public function resumenOperativo(string $desdeTexto, string $hastaTexto, ?string $propia = null, ?string $filtroProfesional = null): array
    {
        $desde = self::fecha($desdeTexto, 'Y-m-d');
        $hasta = self::fecha($hastaTexto, 'Y-m-d');
        if ($hasta < $desde || $hasta > $desde->modify('+365 days')) {
            throw new InvalidArgumentException('El período del resumen debe tener entre 1 y 366 días.');
        }
        $profesionalFiltro = $propia ?? ($filtroProfesional !== null ? self::id($filtroProfesional) : null);

        $conexion = $this->entidades->getConnection();
        $parametros = [
            'desde' => $desde->format(DATE_ATOM),
            'hasta' => $hasta->modify('+1 day')->format(DATE_ATOM),
        ];
        $filtroSql = '';
        if ($profesionalFiltro !== null) {
            $parametros['profesional'] = $profesionalFiltro;
            $filtroSql = <<<'SQL'
                 AND (
                    EXISTS (
                        SELECT 1 FROM ocupaciones_profesionales op
                        WHERE op.turno_admin_id = t.id AND op.profesional_id = :profesional
                    )
                    OR (t.cancelado_en IS NOT NULL AND EXISTS (
                        SELECT 1 FROM eventos_turnos_administrativos e
                        CROSS JOIN LATERAL jsonb_array_elements_text(e.estado_anterior::jsonb -> 'profesionales') AS equipo(id)
                        WHERE e.turno_id = t.id AND e.tipo = 'CANCELADO' AND equipo.id = :profesional
                    ))
                 )
                SQL;
        }

        $filas = $conexion->fetchAllAssociative(<<<SQL
            SELECT t.id::text AS id, t.servicio_nombre, t.promocion_nombre, t.inicio, t.fin,
                   t.asistencia, t.cancelado_en, t.sena_pagada, t.sena_importe_centavos
            FROM turnos_administrativos t
            WHERE t.inicio >= :desde AND t.inicio < :hasta $filtroSql
            ORDER BY t.inicio, t.id
            SQL, $parametros);

        $totales = [
            'total' => 0,
            'activos' => 0,
            'atendidos' => 0,
            'programados' => 0,
            'ausentes' => 0,
            'cancelados' => 0,
            'con_promocion' => 0,
            'senas_pagadas' => 0,
            'senas_pendientes' => 0,
            'sena_importe_pagado_centavos' => 0,
            'sena_importe_pendiente_centavos' => 0,
            'minutos_atendidos' => 0,
            'minutos_activos' => 0,
        ];
        $porServicio = [];
        $porPromocion = [];
        $activosPorId = [];

        foreach ($filas as $fila) {
            $totales['total']++;
            $servicio = $fila['servicio_nombre'];
            if (!isset($porServicio[$servicio])) {
                $porServicio[$servicio] = [
                    'servicio' => $servicio,
                    'total' => 0,
                    'activos' => 0,
                    'atendidos' => 0,
                    'programados' => 0,
                    'ausentes' => 0,
                    'cancelados' => 0,
                    'minutos_activos' => 0,
                ];
            }
            $porServicio[$servicio]['total']++;

            if ($fila['cancelado_en'] !== null) {
                $totales['cancelados']++;
                $porServicio[$servicio]['cancelados']++;
                continue;
            }

            $minutos = max(0, (int) round(((new DateTimeImmutable($fila['fin']))->getTimestamp() - (new DateTimeImmutable($fila['inicio']))->getTimestamp()) / 60));
            $asistencia = $fila['asistencia'];
            $totales['activos']++;
            $totales['minutos_activos'] += $minutos;
            $porServicio[$servicio]['activos']++;
            $porServicio[$servicio]['minutos_activos'] += $minutos;

            if ($asistencia === 'atendido') {
                $totales['atendidos']++;
                $totales['minutos_atendidos'] += $minutos;
                $porServicio[$servicio]['atendidos']++;
            } elseif ($asistencia === 'ausente') {
                $totales['ausentes']++;
                $porServicio[$servicio]['ausentes']++;
            } else {
                $totales['programados']++;
                $porServicio[$servicio]['programados']++;
            }

            $promo = is_string($fila['promocion_nombre']) ? trim($fila['promocion_nombre']) : '';
            if ($promo !== '') {
                $totales['con_promocion']++;
                if (!isset($porPromocion[$promo])) {
                    $porPromocion[$promo] = ['promocion' => $promo, 'cantidad' => 0, 'atendidos' => 0];
                }
                $porPromocion[$promo]['cantidad']++;
                if ($asistencia === 'atendido') {
                    $porPromocion[$promo]['atendidos']++;
                }
            }

            $senaPagada = (bool) $fila['sena_pagada'];
            $importe = $fila['sena_importe_centavos'] !== null ? (int) $fila['sena_importe_centavos'] : 0;
            if ($senaPagada) {
                $totales['senas_pagadas']++;
                if ($importe > 0) {
                    $totales['sena_importe_pagado_centavos'] += $importe;
                }
            } elseif ($importe > 0) {
                $totales['senas_pendientes']++;
                $totales['sena_importe_pendiente_centavos'] += $importe;
            }

            $activosPorId[$fila['id']] = ['asistencia' => $asistencia, 'minutos' => $minutos];
        }

        $porProfesional = [];
        if ($activosPorId !== []) {
            $idsActivos = array_keys($activosPorId);
            $ocupaciones = $conexion->fetchAllAssociative(<<<'SQL'
                SELECT op.turno_admin_id::text AS turno_id, p.id::text AS profesional_id, p.nombre
                FROM ocupaciones_profesionales op
                JOIN profesionales p ON p.id = op.profesional_id
                WHERE op.turno_admin_id::text IN (?)
                ORDER BY p.nombre, p.id
                SQL, [$idsActivos], [ArrayParameterType::STRING]);

            $turnosConProfesional = [];
            foreach ($ocupaciones as $oc) {
                $turnosConProfesional[$oc['turno_id']] = true;
                if ($profesionalFiltro !== null && $oc['profesional_id'] !== $profesionalFiltro) {
                    continue;
                }
                $pid = $oc['profesional_id'];
                if (!isset($porProfesional[$pid])) {
                    $porProfesional[$pid] = [
                        'profesional_id' => $pid,
                        'nombre' => $oc['nombre'],
                        'activos' => 0,
                        'atendidos' => 0,
                        'programados' => 0,
                        'ausentes' => 0,
                        'minutos_activos' => 0,
                    ];
                }
                $info = $activosPorId[$oc['turno_id']];
                $porProfesional[$pid]['activos']++;
                $porProfesional[$pid]['minutos_activos'] += $info['minutos'];
                if ($info['asistencia'] === 'atendido') {
                    $porProfesional[$pid]['atendidos']++;
                } elseif ($info['asistencia'] === 'ausente') {
                    $porProfesional[$pid]['ausentes']++;
                } else {
                    $porProfesional[$pid]['programados']++;
                }
            }

            if ($profesionalFiltro === null) {
                foreach ($activosPorId as $turnoId => $info) {
                    if (isset($turnosConProfesional[$turnoId])) {
                        continue;
                    }
                    if (!isset($porProfesional['sin_asignar'])) {
                        $porProfesional['sin_asignar'] = [
                            'profesional_id' => null,
                            'nombre' => 'Sin asignar',
                            'activos' => 0,
                            'atendidos' => 0,
                            'programados' => 0,
                            'ausentes' => 0,
                            'minutos_activos' => 0,
                        ];
                    }
                    $porProfesional['sin_asignar']['activos']++;
                    $porProfesional['sin_asignar']['minutos_activos'] += $info['minutos'];
                    if ($info['asistencia'] === 'atendido') {
                        $porProfesional['sin_asignar']['atendidos']++;
                    } elseif ($info['asistencia'] === 'ausente') {
                        $porProfesional['sin_asignar']['ausentes']++;
                    } else {
                        $porProfesional['sin_asignar']['programados']++;
                    }
                }
            }
        }

        $listaServicios = array_values($porServicio);
        usort($listaServicios, static fn (array $a, array $b): int => $b['activos'] <=> $a['activos'] ?: strcmp($a['servicio'], $b['servicio']));
        $listaPromociones = array_values($porPromocion);
        usort($listaPromociones, static fn (array $a, array $b): int => $b['cantidad'] <=> $a['cantidad'] ?: strcmp($a['promocion'], $b['promocion']));
        $listaProfesionales = array_values($porProfesional);
        usort($listaProfesionales, static fn (array $a, array $b): int => $b['activos'] <=> $a['activos'] ?: strcmp($a['nombre'], $b['nombre']));

        $profesionalesFiltro = $this->consulta(
            'SELECT p.id AS id, p.nombre AS nombre FROM App\Entity\Profesional p WHERE p.activa = true'
            .($propia === null ? '' : ' AND p.id = :propia').' ORDER BY p.nombre, p.id',
            [],
            $propia,
        );

        return [
            'desde' => $desde->format('Y-m-d'),
            'hasta' => $hasta->format('Y-m-d'),
            'profesional_id' => $profesionalFiltro,
            'alcance_propio' => $propia !== null,
            'profesionales_filtro' => array_map(static fn (array $p): array => [
                'id' => (string) $p['id'],
                'nombre' => $p['nombre'],
            ], $profesionalesFiltro),
            'totales' => $totales,
            'por_servicio' => $listaServicios,
            'por_promocion' => $listaPromociones,
            'por_profesional' => $listaProfesionales,
        ];
    }

    public function cargar(array $datos, string $autor, ?string $propia = null, ?string $editar = null): string
    {
        $servicio = self::id($datos['servicio'] ?? null);
        $espacio = self::id($datos['espacio'] ?? null);
        $equipo = $datos['profesionales'] ?? null;
        if (!is_array($equipo) || !array_is_list($equipo) || count($equipo) > 100) {
            throw new InvalidArgumentException('Revisá la selección de profesionales.');
        }
        $equipo = array_values(array_unique(array_map(self::id(...), $equipo)));
        usort($equipo, self::compararIds(...));
        if ($propia !== null && $equipo !== [$propia]) {
            throw new HttpException(403, 'Solo podés asignarte turnos a vos misma.');
        }
        $revision = $datos['revision'] ?? null;
        $cliente = $datos['cliente'] ?? null;
        $clienteId = isset($datos['cliente_id']) ? self::id($datos['cliente_id']) : null;
        if (!is_string($cliente) || trim($cliente) === '' || preg_match('/\A[^\x00]{1,150}\z/u', trim($cliente)) !== 1) {
            throw new InvalidArgumentException('Ingresá un nombre de cliente válido.');
        }
        $inicio = self::fecha($datos['inicio'] ?? null, 'Y-m-d\TH:i');
        $duracion = self::minutos($datos['duracion'] ?? null, 1);
        $pagada = $datos['sena_pagada'] ?? null;
        $importe = $datos['sena_importe_centavos'] ?? null;
        if ((array_key_exists('sena_pagada', $datos) && !is_bool($pagada))
            || ($importe !== null && (!is_string($importe) || preg_match('/\A(?:0|[1-9][0-9]{0,17})\z/', $importe) !== 1))) {
            throw new InvalidArgumentException('Ingresá una seña válida en centavos.');
        }

        $tienePromocion = array_key_exists('promocion_id', $datos) || array_key_exists('promocion_nombre', $datos);
        $promocionIdRaw = $datos['promocion_id'] ?? null;
        $promocionId = null;
        if ($promocionIdRaw !== null && $promocionIdRaw !== '') {
            if (is_int($promocionIdRaw)) {
                $promocionIdRaw = (string) $promocionIdRaw;
            }
            if (!is_string($promocionIdRaw) || preg_match('/\A[1-9][0-9]{0,9}\z/', $promocionIdRaw) !== 1 || (int) $promocionIdRaw > 2147483647) {
                throw new InvalidArgumentException('Elegí una promoción válida.');
            }
            $promocionId = $promocionIdRaw;
        }
        $promocionNombreRaw = $datos['promocion_nombre'] ?? null;
        $promocionNombre = null;
        if ($promocionNombreRaw !== null) {
            if (!is_string($promocionNombreRaw)) {
                throw new InvalidArgumentException('Ingresá un nombre de promoción válido.');
            }
            $promocionLimpia = trim($promocionNombreRaw);
            if ($promocionLimpia !== '') {
                if (preg_match('/\A[^\x00]{1,100}\z/u', $promocionLimpia) !== 1) {
                    throw new InvalidArgumentException('La promoción puede tener hasta 100 caracteres.');
                }
                $promocionNombre = $promocionLimpia;
            }
        }

        $operacion = $datos['operacion'] ?? null;
        if ($operacion !== null && ($editar !== null || !is_string($operacion)
            || preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/', $operacion) !== 1)) {
            throw new InvalidArgumentException('El identificador del alta no es válido.');
        }
        $huella = $operacion === null ? null : hash('sha256', serialize([
            $servicio, $espacio, $equipo, trim($cliente), $inicio->format(DATE_ATOM), $duracion, $pagada, $importe,
            ...($clienteId === null ? [] : [$clienteId]),
            ...($promocionId === null && $promocionNombre === null ? [] : [$promocionId, $promocionNombre]),
        ]));

        return $this->conConcurrencia(fn (): string => TransaccionEntidades::ejecutar($this->entidades, function () use ($servicio, $espacio, $equipo, $cliente, $clienteId, $inicio, $duracion, $autor, $propia, $editar, $revision, $datos, $pagada, $importe, $tienePromocion, $promocionId, $promocionNombre, $operacion, $huella): string {
            $conexion = $this->entidades->getConnection();
            if ($operacion !== null) {
                $conexion->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["alta-turno:$autor:$operacion"]);
                $alta = $conexion->fetchAssociative(
                    'SELECT huella, turno_id FROM altas_turnos_sincronizadas WHERE usuario_id = ? AND operacion = ?',
                    [$autor, $operacion],
                );
                if ($alta !== false) {
                    if ($alta['huella'] !== $huella) {
                        throw new TurnoNoDisponible('Este identificador ya se usó para otro turno.');
                    }

                    return (string) $alta['turno_id'];
                }
                if ($inicio < new DateTimeImmutable()) {
                    throw new TurnoNoDisponible('El horario del turno pendiente ya pasó.');
                }
            }
            // Orden de bloqueos compartido con AgendaPostgresql, HorariosProfesionales y RepositorioPerfilesProfesionales:
            // turno (si edita) -> recursos -> servicios_portada -> promociones_portada -> profesionales (id asc) -> clientes.
            $anterior = $editar === null ? null : $this->bloquearEditable($editar, $propia, $revision);
            if ($duracion < 20 && ($anterior === null || $anterior['turno']->fin->getTimestamp() - $anterior['turno']->inicio->getTimestamp() !== $duracion * 60)) {
                throw new InvalidArgumentException('La duración mínima del turno es de 20 minutos.');
            }
            $recurso = $this->bloquearEspacio($espacio, true) ?? throw new InvalidArgumentException('Elegí un espacio activo.');
            $configuracion = $this->entidades->createQuery('SELECT s FROM App\Entity\ServicioPortada s WHERE s.id = :id')
                ->setParameter('id', $servicio)->setLockMode(LockMode::PESSIMISTIC_READ)
                ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
            if (!$configuracion instanceof ServicioPortada) {
                throw new InvalidArgumentException('Elegí un servicio del catálogo.');
            }
            $mismoServicio = $anterior !== null && (string) $anterior['turno']->servicioId === $servicio;
            if (!$configuracion->vigente && !$mismoServicio) {
                throw new InvalidArgumentException('El servicio elegido no está vigente para nuevos turnos.');
            }
            $promocionIdFinal = null;
            $promocionNombreFinal = null;
            if (!$tienePromocion && $anterior !== null) {
                $promocionIdFinal = $anterior['turno']->promocionId;
                $promocionNombreFinal = $anterior['turno']->promocionNombre;
            } elseif ($promocionId !== null) {
                $mismaPromocion = $anterior !== null && (string) $anterior['turno']->promocionId === $promocionId;
                $promoEntidad = $this->entidades->createQuery('SELECT p FROM App\Entity\PromocionPortada p WHERE p.id = :id AND p.eliminado = false')
                    ->setParameter('id', (int) $promocionId)->setLockMode(LockMode::PESSIMISTIC_READ)
                    ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
                if (!$promoEntidad instanceof PromocionPortada) {
                    if ($mismaPromocion) {
                        $promocionIdFinal = $anterior['turno']->promocionId;
                        $promocionNombreFinal = $anterior['turno']->promocionNombre;
                    } else {
                        throw new InvalidArgumentException('Elegí una promoción del catálogo.');
                    }
                } else {
                    if (!$promoEntidad->vigente && !$mismaPromocion) {
                        throw new InvalidArgumentException('La promoción elegida no está vigente para nuevos turnos.');
                    }
                    $promocionIdFinal = $promoEntidad->id;
                    $promocionNombreFinal = $mismaPromocion
                        ? ($anterior['turno']->promocionNombre ?? $promoEntidad->nombre)
                        : $promoEntidad->nombre;
                }
            } elseif ($promocionNombre !== null) {
                $promocionIdFinal = null;
                $promocionNombreFinal = $promocionNombre;
            }
            $espaciosHabilitados = $conexion->fetchFirstColumn(
                'SELECT recurso_id::text FROM servicios_portada_espacios WHERE servicio_id = ?',
                [$servicio],
            );
            if ($espaciosHabilitados !== [] && !in_array($espacio, $espaciosHabilitados, true)) {
                throw new InvalidArgumentException('El espacio elegido no está habilitado para este servicio.');
            }
            $perfiles = [];
            foreach ($equipo as $profesional) {
                $perfiles[$profesional] = $this->bloquearProfesionalActiva($profesional)
                    ?? throw new InvalidArgumentException('Seleccioná profesionales activas.');
            }
            if ($equipo !== []) {
                $placeholders = implode(', ', array_fill(0, count($equipo), '?'));
                $serviciosPorProf = [];
                foreach ($conexion->fetchAllAssociative(
                    "SELECT profesional_id::text AS profesional_id, servicio_id::text AS servicio_id FROM profesionales_servicios WHERE profesional_id IN ($placeholders)",
                    $equipo,
                ) as $filaServicio) {
                    $serviciosPorProf[$filaServicio['profesional_id']][] = $filaServicio['servicio_id'];
                }
                foreach ($equipo as $profesional) {
                    $habilitados = $serviciosPorProf[$profesional] ?? [];
                    if ($habilitados !== [] && !in_array($servicio, $habilitados, true)) {
                        $nombreProf = $perfiles[$profesional]->nombre();
                        throw new InvalidArgumentException("$nombreProf no está habilitada para realizar este servicio.");
                    }
                }
            }
            $idAnterior = self::texto($anterior['turno']->clienteId ?? null);
            if (!array_key_exists('cliente_id', $datos)) {
                $clienteId = $idAnterior;
            }
            if ($clienteId !== null) {
                $cliente = $clienteId === $idAnterior
                    ? $anterior['turno']->clienteNombre
                    : (new ClientesAgenda($conexion))->nombreParaVincular($clienteId, $autor, $propia);
            }
            $politica = $this->preparacion();
            [$minutosPrevios, $minutosPosteriores] = self::tiemposPreparacion($politica, $servicio);

            $fin = $inicio->modify("+$duracion minutes");
            $inicioEspacio = $inicio;
            if ($anterior !== null) {
                foreach ($anterior['ocupaciones_preparacion'] as $ocupacionPrep) {
                    $tipoPrep = $ocupacionPrep->preparacion?->tipo ?? 'posterior';
                    $incompatible = (string) $ocupacionPrep->espacio->id !== $espacio
                        || ($tipoPrep === 'previa' ? $ocupacionPrep->fin > $inicio : $ocupacionPrep->inicio < $fin);
                    if ($incompatible) {
                        throw new TurnoNoDisponible($tipoPrep === 'previa'
                            ? 'La preparación previa existente no es compatible con el turno. Modificala primero.'
                            : 'La preparación existente no es compatible con el turno. Modificala primero.');
                    }
                }
            }
            $this->verificarLibre(true, $espacio, $inicio, $fin, $editar);
            if ($editar === null && $minutosPrevios > 0) {
                $this->verificarLibre(true, $espacio, $inicio->modify("-$minutosPrevios minutes"), $inicio, null);
            }
            if ($editar === null && $minutosPosteriores > 0) {
                $this->verificarLibre(true, $espacio, $fin, $fin->modify("+$minutosPosteriores minutes"), null);
            }
            if ($anterior !== null) {
                $ocupacionAnterior = $anterior['espacios'][0] ?? null;
                if ($ocupacionAnterior !== null && $ocupacionAnterior->inicio < $anterior['turno']->inicio) {
                    if ((string) $ocupacionAnterior->espacio->id !== $espacio || $inicio != $anterior['turno']->inicio) {
                        throw new TurnoNoDisponible('El turno tiene preparación histórica; no se puede desplazar automáticamente.');
                    }
                    $inicioEspacio = $ocupacionAnterior->inicio;
                }
            }
            $iniciosProfesionales = [];
            foreach ($equipo as $profesional) {
                if (!$this->horarios->permite($profesional, $inicio, $fin)) {
                    throw new TurnoNoDisponible('Una profesional asignada no está disponible durante el turno; revisá sus horarios y bloqueos.');
                }
                $inicioProfesional = $inicio;
                foreach ($anterior['ocupaciones_profesionales'] ?? [] as $ocupacionProfesional) {
                    if ($ocupacionProfesional->profesional->id() === $profesional && $ocupacionProfesional->inicio < $anterior['turno']->inicio) {
                        if ($inicio != $anterior['turno']->inicio) {
                            throw new TurnoNoDisponible('El turno tiene ocupaciones históricas; no se pueden desplazar automáticamente.');
                        }
                        $inicioProfesional = $ocupacionProfesional->inicio;
                    }
                }
                $iniciosProfesionales[$profesional] = $inicioProfesional;
                $this->verificarLibre(false, $profesional, $inicioProfesional, $fin, $editar);
            }

            if ($anterior === null) {
                $turno = new TurnoAdministrativo();
                $turno->creadoPor = $autor;
                $this->entidades->persist($turno);
            } else {
                $turno = $anterior['turno'];
                $this->registrarEvento($turno, $autor, 'EDITADO', self::instantanea($anterior));
                $this->liberar($anterior);
                ++$turno->revision;
            }
            $turno->servicioId = (int) $servicio;
            $turno->servicioNombre = $configuracion->nombre;
            $turno->clienteId = $clienteId;
            $turno->clienteNombre = trim($cliente);
            $turno->inicio = $inicio;
            $turno->fin = $fin;
            $turno->profesionalesRequeridos = $configuracion->profesionalesRequeridos;
            $turno->senaPagada = array_key_exists('sena_pagada', $datos) ? $pagada : ($anterior !== null && $turno->senaPagada);
            if (array_key_exists('sena_importe_centavos', $datos)) {
                $turno->senaImporteCentavos = $importe;
            }
            $turno->promocionId = $promocionIdFinal;
            $turno->promocionNombre = $promocionNombreFinal;

            $this->ocuparEspacio($recurso, $inicioEspacio, $fin, turno: $turno);
            foreach ($equipo as $profesional) {
                $ocupacion = new OcupacionProfesional();
                $ocupacion->turno = $turno;
                $ocupacion->profesional = $perfiles[$profesional];
                $ocupacion->inicio = $iniciosProfesionales[$profesional];
                $ocupacion->fin = $fin;
                $this->entidades->persist($ocupacion);
            }
            if ($anterior === null) {
                if ($minutosPrevios > 0) {
                    $prepPrevia = new PreparacionAgenda();
                    $prepPrevia->turno = $turno;
                    $prepPrevia->tipo = 'previa';
                    $prepPrevia->eliminada = false;
                    $this->entidades->persist($prepPrevia);
                    $this->ocuparEspacio($recurso, $inicio->modify("-$minutosPrevios minutes"), $inicio, preparacion: $prepPrevia);
                }
                if ($minutosPosteriores > 0) {
                    $prepPosterior = new PreparacionAgenda();
                    $prepPosterior->turno = $turno;
                    $prepPosterior->tipo = 'posterior';
                    $prepPosterior->eliminada = false;
                    $this->entidades->persist($prepPosterior);
                    $this->ocuparEspacio($recurso, $fin, $fin->modify("+$minutosPosteriores minutes"), preparacion: $prepPosterior);
                }
            }
            $this->entidades->flush();

            if ($operacion !== null) {
                $conexion->insert('altas_turnos_sincronizadas', [
                    'usuario_id' => $autor, 'operacion' => $operacion, 'huella' => $huella, 'turno_id' => $turno->id,
                ]);
            }

            return (string) $turno->id;
        }));
    }

    public function registrarAsistencia(string $id, mixed $asistencia, string $autor, ?string $propia, mixed $revision): void
    {
        if (!in_array($asistencia, ['programado', 'atendido', 'ausente'], true)) {
            throw new InvalidArgumentException('Elegí un estado de asistencia válido.');
        }

        TransaccionEntidades::ejecutar($this->entidades, function () use ($id, $asistencia, $autor, $propia, $revision): void {
            $anterior = $this->bloquearEditable($id, $propia, $revision);
            $turno = $anterior['turno'];
            if ($turno->asistencia === $asistencia) {
                return;
            }
            if ($asistencia !== 'programado' && $turno->inicio > new DateTimeImmutable()) {
                throw new TurnoNoDisponible('Podés registrar la asistencia desde la hora de inicio del turno.');
            }
            $this->registrarEvento($turno, $autor, 'ASISTENCIA', self::instantanea($anterior));
            $turno->asistencia = $asistencia;
            ++$turno->revision;
        });
    }

    public function cancelar(string $id, string $autor, ?string $propia, mixed $revision): void
    {
        TransaccionEntidades::ejecutar($this->entidades, function () use ($id, $autor, $propia, $revision): void {
            $anterior = $this->bloquearEditable($id, $propia, $revision);
            $turno = $anterior['turno'];
            $this->registrarEvento($turno, $autor, 'CANCELADO', self::instantanea($anterior));
            foreach ($anterior['ocupaciones_preparacion'] as $ocupacionPrep) {
                $this->entidades->remove($ocupacionPrep);
            }
            foreach ($anterior['preparaciones'] as $preparacion) {
                if (!$preparacion->eliminada) {
                    $preparacion->eliminada = true;
                    ++$preparacion->revision;
                }
            }
            $this->liberar($anterior);
            $turno->canceladoEn = new DateTimeImmutable();
            ++$turno->revision;
        });
    }

    public function modificarPreparacion(string $id, array $datos, string $autor, ?string $propia, bool $eliminar): void
    {
        self::id($id);
        $inicio = $eliminar ? null : self::fecha($datos['inicio'] ?? null, 'Y-m-d\TH:i');
        $fin = $eliminar ? null : self::fecha($datos['fin'] ?? null, 'Y-m-d\TH:i');
        if (!$eliminar && $fin <= $inicio) {
            throw new InvalidArgumentException('Ingresá un intervalo de preparación válido.');
        }
        $this->conConcurrencia(fn () => TransaccionEntidades::ejecutar($this->entidades, function () use ($id, $datos, $autor, $propia, $eliminar, $inicio, $fin): void {
            $noDisponible = new HttpException(404, 'La preparación ya no está disponible.');
            $turnoId = $this->entidades->createQuery('SELECT IDENTITY(p.turno) FROM App\Entity\PreparacionAgenda p WHERE p.id = :id')
                ->setParameter('id', $id)->getOneOrNullResult(Query::HYDRATE_SINGLE_SCALAR) ?? throw $noDisponible;
            $turno = $this->bloquearTurno((string) $turnoId) ?? throw $noDisponible;
            $equipo = self::idsEquipo($this->ocupacionesProfesionales($turno));
            if ($propia !== null && !in_array($propia, $equipo, true)) {
                throw $noDisponible;
            }
            if ($propia !== null && $equipo !== [$propia]) {
                throw new HttpException(403, 'Este turno solo puede modificarlo administración.');
            }
            $ocupacion = $this->entidades->createQuery(<<<'DQL'
                SELECT o, p FROM App\Entity\OcupacionRecurso o JOIN o.preparacion p
                WHERE p.id = :id AND p.eliminada = false
                DQL)->setParameter('id', $id)->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult() ?? throw $noDisponible;
            $preparacion = $ocupacion->preparacion;
            if (($datos['revision'] ?? null) !== $preparacion->revision) {
                throw new TurnoNoDisponible('La preparación cambió. Volvé a cargar la agenda.');
            }
            $recurso = $this->bloquearEspacio((string) $ocupacion->espacio->id, false);
            if (!$eliminar) {
                if ($preparacion->tipo === 'previa' && $fin > $turno->inicio) {
                    throw new InvalidArgumentException('La preparación previa debe finalizar antes del inicio del turno.');
                }
                if ($preparacion->tipo === 'posterior' && $inicio < $turno->fin) {
                    throw new InvalidArgumentException('La preparación posterior debe comenzar después del turno.');
                }
            }
            $this->registrarEvento($turno, $autor, $eliminar ? 'PREP_ELIMINADA' : 'PREP_EDITADA', [
                'id' => $preparacion->id, 'tipo' => $preparacion->tipo, 'revision' => $preparacion->revision, 'recurso_id' => $recurso->id,
                'inicio' => $ocupacion->inicio->format(self::AUDITORIA), 'fin' => $ocupacion->fin->format(self::AUDITORIA),
            ]);
            $this->entidades->remove($ocupacion);
            $this->entidades->flush();
            if (!$eliminar) {
                $this->verificarLibre(true, (string) $recurso->id, $inicio, $fin, null);
                $this->ocuparEspacio($recurso, $inicio, $fin, preparacion: $preparacion);
            }
            ++$preparacion->revision;
            $preparacion->eliminada = $eliminar;
        }));
    }

    /**
     * Bloquea el turno y carga su estado actual. Las ocupaciones, la preparación y la auditoría
     * se leen después del bloqueo para que coincidan con lo que se va a modificar.
     *
     * @return array{turno: TurnoAdministrativo, profesionales: list<string>, espacios: list<OcupacionRecurso>, ocupaciones_profesionales: list<OcupacionProfesional>, preparaciones: list<PreparacionAgenda>, ocupaciones_preparacion: list<OcupacionRecurso>}
     */
    private function bloquearEditable(string $id, ?string $propia, mixed $revision): array
    {
        self::id($id);
        $turno = $this->bloquearTurno($id) ?? throw new HttpException(404, 'El turno ya no está disponible.');
        $ocupacionesProfesionales = $this->ocupacionesProfesionales($turno);
        $equipo = self::idsEquipo($ocupacionesProfesionales);
        if ($propia !== null && !in_array($propia, $equipo, true)) {
            throw new HttpException(404, 'El turno ya no está disponible.');
        }
        if ($propia !== null && $equipo !== [$propia]) {
            throw new HttpException(403, 'Este turno solo puede modificarlo administración.');
        }
        if ($revision !== $turno->revision) {
            throw new TurnoNoDisponible('El turno cambió. Volvé a cargar la agenda antes de modificarlo.');
        }
        $preparaciones = $this->entidades->createQuery('SELECT p FROM App\Entity\PreparacionAgenda p WHERE p.turno = :turno ORDER BY p.id')
            ->setParameter('turno', $turno)->setHint(Query::HINT_REFRESH, true)->getResult();
        $ocupacionesPreparacion = $preparaciones === [] ? [] : $this->entidades->createQuery(
            'SELECT o FROM App\Entity\OcupacionRecurso o WHERE o.preparacion IN (:preparaciones) ORDER BY o.id'
        )->setParameter('preparaciones', $preparaciones)->setHint(Query::HINT_REFRESH, true)->getResult();

        return [
            'turno' => $turno,
            'profesionales' => $equipo,
            'espacios' => $this->entidades->createQuery('SELECT o FROM App\Entity\OcupacionRecurso o WHERE o.turno = :turno ORDER BY o.id')
                ->setParameter('turno', $turno)->setHint(Query::HINT_REFRESH, true)->getResult(),
            'ocupaciones_profesionales' => $ocupacionesProfesionales,
            'preparaciones' => $preparaciones,
            'ocupaciones_preparacion' => $ocupacionesPreparacion,
        ];
    }

    private function bloquearTurno(string $id): ?TurnoAdministrativo
    {
        return $this->entidades->createQuery('SELECT t FROM App\Entity\TurnoAdministrativo t WHERE t.id = :id AND t.canceladoEn IS NULL')
            ->setParameter('id', $id)->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    /** Bloquea la fila del espacio: es el bloqueo que comparten turnos internos y reservas públicas. */
    private function bloquearEspacio(string $id, bool $soloActivo): ?Espacio
    {
        return $this->entidades->createQuery('SELECT e FROM App\Entity\Espacio e WHERE e.id = :id'.($soloActivo ? ' AND e.activo = true' : ''))
            ->setParameter('id', $id)->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    /** Bloquea la fila de la profesional activa para serializar asignaciones concurrentes entre espacios distintos. */
    private function bloquearProfesionalActiva(string $id): ?Profesional
    {
        return $this->entidades->createQuery('SELECT p FROM App\Entity\Profesional p WHERE p.id = :id AND p.activa = true')
            ->setParameter('id', $id)->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    /** @return list<OcupacionProfesional> */
    private function ocupacionesProfesionales(TurnoAdministrativo $turno): array
    {
        return $this->entidades->createQuery('SELECT o FROM App\Entity\OcupacionProfesional o WHERE o.turno = :turno ORDER BY o.id')
            ->setParameter('turno', $turno)->setHint(Query::HINT_REFRESH, true)->getResult();
    }

    private function ocuparEspacio(Espacio $espacio, DateTimeImmutable $inicio, DateTimeImmutable $fin, ?TurnoAdministrativo $turno = null, ?PreparacionAgenda $preparacion = null): void
    {
        $ocupacion = new OcupacionRecurso();
        $ocupacion->turno = $turno;
        $ocupacion->preparacion = $preparacion;
        $ocupacion->espacio = $espacio;
        $ocupacion->inicio = $inicio;
        $ocupacion->fin = $fin;
        $this->entidades->persist($ocupacion);
    }

    private function registrarEvento(TurnoAdministrativo $turno, string $autor, string $tipo, array $anterior): void
    {
        $evento = new EventoTurnoAdministrativo();
        $evento->turno = $turno;
        $evento->autorId = $autor;
        $evento->tipo = $tipo;
        $evento->estadoAnterior = $anterior;
        $this->entidades->persist($evento);
    }

    /** Elimina las ocupaciones propias del turno y confirma la eliminación antes de crear las nuevas. */
    private function liberar(array $anterior): void
    {
        foreach ([...$anterior['espacios'], ...$anterior['ocupaciones_profesionales']] as $ocupacion) {
            $this->entidades->remove($ocupacion);
        }
        $this->entidades->flush();
    }

    /** Estado anterior del turno para la auditoría, con las mismas claves que la fila de la tabla. */
    private static function instantanea(array $anterior): array
    {
        $turno = $anterior['turno'];
        $fecha = static fn (?DateTimeInterface $valor): ?string => $valor?->format(self::AUDITORIA);
        $ocupacion = static fn (OcupacionRecurso $o): array => [
            'recurso_id' => $o->espacio->id, 'inicio' => $fecha($o->inicio), 'fin' => $fecha($o->fin),
        ];
        $ocupacionPorPrep = [];
        foreach ($anterior['ocupaciones_preparacion'] as $o) {
            if ($o->preparacion !== null) {
                $ocupacionPorPrep[(string) $o->preparacion->id] = $o;
            }
        }
        $preparaciones = [];
        $preparacionPrincipal = null;
        foreach ($anterior['preparaciones'] as $prep) {
            $oc = $ocupacionPorPrep[(string) $prep->id] ?? null;
            $item = [
                'id' => $prep->id, 'tipo' => $prep->tipo, 'revision' => $prep->revision, 'eliminada' => $prep->eliminada,
            ] + ($oc === null ? ['recurso_id' => null, 'inicio' => null, 'fin' => null] : $ocupacion($oc));
            $preparaciones[] = $item;
            if ($preparacionPrincipal === null || $prep->tipo === 'posterior') {
                $preparacionPrincipal = $item;
            }
        }

        return [
            'id' => $turno->id, 'servicio_id' => $turno->servicioId, 'servicio_nombre' => $turno->servicioNombre,
            'cliente_nombre' => $turno->clienteNombre, 'cliente_id' => $turno->clienteId, 'inicio' => $fecha($turno->inicio), 'fin' => $fecha($turno->fin),
            'creado_por' => $turno->creadoPor, 'creado_en' => $fecha($turno->creadoEn), 'cancelado_en' => $fecha($turno->canceladoEn),
            'revision' => $turno->revision, 'asistencia' => $turno->asistencia, 'profesionales_requeridos' => $turno->profesionalesRequeridos,
            'sena_pagada' => $turno->senaPagada, 'sena_importe_centavos' => $turno->senaImporteCentavos,
            'promocion_id' => $turno->promocionId, 'promocion_nombre' => $turno->promocionNombre,
            'profesionales' => $anterior['profesionales'],
            'espacios' => array_map($ocupacion, $anterior['espacios']),
            'ocupaciones_profesionales' => array_map(static fn (OcupacionProfesional $o): array => [
                'profesional_id' => (int) $o->profesional->id(), 'inicio' => $fecha($o->inicio), 'fin' => $fecha($o->fin),
            ], $anterior['ocupaciones_profesionales']),
            'preparacion' => $preparacionPrincipal,
            'preparaciones' => $preparaciones,
        ];
    }

    private function verificarLibre(bool $espacio, string $id, DateTimeImmutable $desde, DateTimeImmutable $hasta, ?string $editar): void
    {
        [$ocupaciones, $campo] = $espacio ? [OcupacionRecurso::class, 'espacio'] : [OcupacionProfesional::class, 'profesional'];
        // Las ocupaciones sin turno interno (reservas públicas y preparaciones) siempre cuentan.
        $ocupado = $this->entidades->createQuery("SELECT o.id FROM $ocupaciones o WHERE o.$campo = :id AND o.fin > :desde AND o.inicio < :hasta AND (o.turno IS NULL OR o.turno <> :editar)")
            ->setParameter('editar', $editar ?? '0');
        $bloqueado = $this->entidades->createQuery("SELECT b.id FROM App\\Entity\\Bloqueo b WHERE b.$campo = :id AND b.fin > :desde AND b.inicio < :hasta");
        foreach ([$ocupado, $bloqueado] as $consulta) {
            $consulta->setParameter('id', $id)->setParameter('desde', $desde, self::INSTANTE)
                ->setParameter('hasta', $hasta, self::INSTANTE)->setMaxResults(1);
            if ($consulta->getOneOrNullResult() !== null) {
                throw new TurnoNoDisponible($espacio
                    ? 'El espacio tiene una ocupación o bloqueo en ese horario.'
                    : 'Una profesional asignada tiene una ocupación o bloqueo en ese horario.');
            }
        }
    }

    private function preparacion(): ?array
    {
        // La hidratación escalar simple no aplica el tipo json; la de arrays sí.
        $politica = $this->entidades->createQuery('SELECT p.valor AS valor FROM App\Entity\PoliticaReserva p WHERE p.clave = :clave')
            ->setParameter('clave', self::POLITICA)->getOneOrNullResult()['valor'] ?? null;
        if ($politica === null) {
            return null;
        }
        $esPredeterminado = ($politica['modo'] ?? null) === 'predeterminado';
        $politica['minutos'] = $esPredeterminado ? 0 : (int) ($politica['minutos'] ?? 0);
        $politica['minutos_previos'] = $esPredeterminado ? 0 : (int) ($politica['minutos_previos'] ?? 0);
        $politica['minutos_posteriores'] = $politica['minutos'];
        if (($politica['modo'] ?? null) !== 'por_servicio') {
            unset($politica['servicios'], $politica['servicios_previos']);
        } else {
            $politica['servicios'] = (array) ($politica['servicios'] ?? []);
            $politica['servicios_previos'] = (array) ($politica['servicios_previos'] ?? []);
        }

        return $politica;
    }

    /** @return array{0: int, 1: int} [minutosPrevios, minutosPosteriores] */
    private static function tiemposPreparacion(?array $politica, string $servicio): array
    {
        if ($politica === null || ($politica['modo'] ?? null) === 'predeterminado') {
            return [0, 0];
        }
        $previoGeneral = (int) ($politica['minutos_previos'] ?? 0);
        $posteriorGeneral = (int) ($politica['minutos'] ?? 0);
        if (($politica['modo'] ?? null) === 'general') {
            return [$previoGeneral, $posteriorGeneral];
        }

        $previos = array_key_exists($servicio, $politica['servicios_previos'] ?? [])
            ? (int) $politica['servicios_previos'][$servicio]
            : $previoGeneral;
        $posteriores = array_key_exists($servicio, $politica['servicios'] ?? [])
            ? (int) $politica['servicios'][$servicio]
            : $posteriorGeneral;

        return [$previos, $posteriores];
    }

    /**
     * Profesionales de cada turno: ids en orden numérico y nombres en el orden de la base.
     *
     * @return array<string, array{ids: list<string>, nombres: list<string>}>
     */
    private function equipos(array $turnos): array
    {
        if ($turnos === []) {
            return [];
        }
        $equipos = [];
        foreach ($this->entidades->createQuery(<<<'DQL'
            SELECT IDENTITY(o.turno) AS turno, p.id AS id, p.nombre AS nombre
            FROM App\Entity\OcupacionProfesional o JOIN o.profesional p
            WHERE o.turno IN (:turnos) ORDER BY p.nombre, p.id
            DQL)->setParameter('turnos', array_values(array_unique($turnos)))->getArrayResult() as $fila) {
            $equipos[$fila['turno']]['ids'][] = (string) $fila['id'];
            $equipos[$fila['turno']]['nombres'][] = $fila['nombre'];
        }
        foreach ($equipos as &$equipo) {
            usort($equipo['ids'], self::compararIds(...));
        }

        return $equipos;
    }

    /** @param list<OcupacionProfesional> $ocupaciones */
    private static function idsEquipo(array $ocupaciones): array
    {
        $ids = array_map(static fn (OcupacionProfesional $o): string => $o->profesional->id(), $ocupaciones);
        usort($ids, self::compararIds(...));

        return $ids;
    }

    private static function compararIds(string $a, string $b): int
    {
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }

    /** Ejecuta una consulta del período, con el filtro opcional de la profesional propia. */
    private function consulta(string $dql, array $periodo, ?string $propia): array
    {
        $consulta = $this->entidades->createQuery($dql);
        foreach ($periodo as $nombre => $instante) {
            $consulta->setParameter($nombre, $instante, self::INSTANTE);
        }
        if ($propia !== null) {
            $consulta->setParameter('propia', $propia);
        }

        return $consulta->getArrayResult();
    }

    /** Traduce los rechazos concurrentes de PostgreSQL (exclusión GiST o interbloqueo). */
    private function conConcurrencia(callable $operacion): mixed
    {
        try {
            return $operacion();
        } catch (DriverException $error) {
            if (in_array($error->getSQLState(), ['23P01', '40P01'], true)) {
                throw new TurnoNoDisponible('Hay una ocupación concurrente. Revisá el horario e intentá nuevamente.', previous: $error);
            }
            throw $error;
        }
    }

    private static function texto(int|string|null $valor): ?string
    {
        return $valor === null ? null : (string) $valor;
    }

    private static function fecha(mixed $valor, string $formato): DateTimeImmutable
    {
        $fecha = is_string($valor) ? DateTimeImmutable::createFromFormat('!'.$formato, $valor, new DateTimeZone(self::ZONA)) : false;
        if ($fecha === false || $fecha->format($formato) !== $valor) {
            throw new InvalidArgumentException('Ingresá una fecha y hora válidas.');
        }

        return $fecha;
    }

    private static function id(mixed $id): string
    {
        if (!is_string($id) || preg_match('/\A[1-9][0-9]{0,17}\z/', $id) !== 1) {
            throw new InvalidArgumentException('Revisá la selección de servicio, espacio y profesionales.');
        }

        return $id;
    }

    private static function minutos(mixed $valor, int $minimo): int
    {
        if (!is_int($valor) || $valor < $minimo || $valor > 1440) {
            throw new InvalidArgumentException('Ingresá los minutos como un número entero válido.');
        }

        return $valor;
    }
}
