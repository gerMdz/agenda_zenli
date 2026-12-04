<?php

declare(strict_types=1);

use App\Administracion\AgendaAdministrativa;
use App\Administracion\ComunicacionAgenda;
use App\Administracion\HorariosProfesionales;
use App\Agenda\AgendaPostgresql;
use App\Agenda\Disponibilidad;
use App\Agenda\TurnoNoDisponible;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use DoctrineMigrations\Version20261118000100;
use DoctrineMigrations\Version20261118000200;
use Psr\Log\NullLogger;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

require getenv('ZENLI_TEST_AUTOLOAD') ?: __DIR__.'/../vendor/autoload.php';

spl_autoload_register(static function (string $clase): void {
    if (str_starts_with($clase, 'App\\')) {
        require __DIR__.'/../src/'.str_replace('\\', '/', substr($clase, 4)).'.php';
    }
});

$socket = $argv[1] ?? '';
if (!preg_match('~\A/tmp/zenli-agenda-pg\.[A-Za-z0-9]+\z~', $socket)
    || !is_file($socket.'/datos/PG_VERSION') || !file_exists($socket.'/.s.PGSQL.5432')) {
    throw new RuntimeException('Ejecutá la prueba con tests/agenda-postgresql.sh.');
}

function conectar(string $socket, string $nombre): Connection
{
    $conexion = DriverManager::getConnection([
        'driver' => 'pdo_pgsql',
        'host' => $socket,
        'user' => 'zenli_pruebas',
        'dbname' => 'postgres',
    ]);
    $conexion->executeStatement('SET application_name = '.$conexion->quote($nombre));
    $conexion->executeStatement("SET statement_timeout = '15s'");

    return $conexion;
}

function entidades(Connection $conexion): EntityManager
{
    App\Doctrine\InstanteType::registrar();
    $configuracion = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/../src/Entity'], true);
    $configuracion->enableNativeLazyObjects(true);

    return new EntityManager($conexion, $configuracion);
}

function verificar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$dia = new DateTimeImmutable('2099-06-03 10:10:00 America/Argentina/Mendoza');
$diaSemana = (int) $dia->format('N');
if (($argv[2] ?? null) === 'interna') {
    $conexion = conectar($socket, 'interna-competidor-'.getmypid());
    $entidades = entidades($conexion);
    $interna = new AgendaAdministrativa($entidades, new HorariosProfesionales($entidades));
    try {
        $interna->cargar(['servicio' => '101', 'espacio' => '103', 'profesionales' => [], 'inicio' => '2099-06-06T10:00', 'duracion' => 40, 'cliente' => 'Prueba'], '101');
        fwrite(STDOUT, "confirmada\n");
    } catch (TurnoNoDisponible) {
        fwrite(STDOUT, "no disponible\n");
    }
    exit;
}
if (isset($argv[2])) {
    $profesionalId = (int) $argv[2];
    $agenda = new AgendaPostgresql(conectar($socket, 'agenda-competidor-'.$profesionalId), new Disponibilidad());
    try {
        $agenda->confirmar(101, $profesionalId, $profesionalId, $dia, 60, 10, 10);
        fwrite(STDOUT, "confirmada\n");
    } catch (TurnoNoDisponible $error) {
        verificar($error->getPrevious() === null, 'El rechazo debe ocurrir al recalcular, antes de intentar el INSERT.');
        fwrite(STDOUT, "no disponible\n");
    }

    exit;
}

$conexion = conectar($socket, 'agenda-prueba');
$agenda = new AgendaPostgresql($conexion, new Disponibilidad());
foreach ([Version20261118000100::class, Version20261118000200::class] as $clase) {
    require __DIR__.'/../migrations/'.substr($clase, strrpos($clase, '\\') + 1).'.php';
    aplicarMigracion($conexion, $clase);
}

foreach (['20261119000100', '20261119000200', '20261119000300', '20261119000400', '20261119000500', '20261119000600', '20261119000700', '20261119000800', '20261119000900', '20261119001000', '20261119001100', '20261119001200', '20261120000100', '20261120000500', '20261121000100', '20261121000200', '20261121000400', '20261121000500', '20261122000100', '20261124000100', '20261124000200', '20261124000300', '20261128000200', '20261201000100', '20261201000300', '20261202000100', '20261202000200', '20261203000100', '20261203000200'] as $version) {
    require __DIR__.'/../migrations/Version'.$version.'.php';
    aplicarMigracion($conexion, 'DoctrineMigrations\\Version'.$version);
}

function contarAuditoria(Connection $conexion, string $tipo): int
{
    return (int) $conexion->fetchOne('SELECT count(*) FROM eventos_acceso WHERE tipo = ?', [$tipo]);
}

function aplicarMigracion(Connection $conexion, string $clase): void
{
    $migracion = new $clase($conexion, new NullLogger());
    $migracion->up(new Schema());
    $conexion->transactional(static function (Connection $conexion) use ($migracion): void {
        foreach ($migracion->getSql() as $consulta) {
            $conexion->executeStatement($consulta->getStatement(), $consulta->getParameters(), $consulta->getTypes());
        }
    });
}

// Columnas de portada (Version20261120000400 y Version20261121000300): la entidad Profesional mapea la tabla completa.
$conexion->executeStatement('ALTER TABLE profesionales ADD orden_portada INTEGER, ADD visible_portada BOOLEAN NOT NULL DEFAULT false');
$conexion->executeStatement("INSERT INTO profesionales (id, nombre, activa) VALUES (101, 'Prueba A', TRUE), (102, 'Prueba B', TRUE), (103, 'Inactiva', FALSE)");
$conexion->executeStatement("INSERT INTO clientes (id, nombre) VALUES (101, 'Cliente A'), (102, 'Cliente B')");
$conexion->executeStatement("INSERT INTO tratamientos (id, codigo, nombre) VALUES (101, 'PRUEBA', 'Tratamiento de prueba')");
$conexion->executeStatement("INSERT INTO servicios (id, codigo, nombre, duracion_minutos, publico) VALUES (101, 'PRUEBA', 'Servicio de prueba', 40, TRUE)");
$conexion->executeStatement('INSERT INTO servicio_sesiones (servicio_id, tratamiento_id, orden, participante_orden, duracion_minutos) VALUES (101, 101, 1, 1, 40)');
foreach ([101, 102, 103] as $id) {
    $conexion->executeStatement(
        "INSERT INTO horarios_profesionales (profesional_id, dia_semana, hora_inicio, hora_fin, vigente_desde) VALUES (?, ?, '10:00', '13:00', '2099-01-01')",
        [$id, $diaSemana],
    );
}
$conexion->executeStatement("INSERT INTO bloqueos (recurso_id, inicio, fin) SELECT id, '2099-06-03 12:00-03', '2099-06-03 13:00-03' FROM recursos WHERE codigo = 'ESPACIO_1'");
$conexion->executeStatement("INSERT INTO bloqueos (profesional_id, inicio, fin) VALUES (101, '2099-06-03 11:00-03', '2099-06-03 12:00-03')");

$consultar = static fn (): array => array_map(
    static fn ($turno): string => $turno->sesion->inicio->format('H:i').' '.$turno->profesionalId,
    $agenda->consultar(101, $dia, 60, 10, 10),
);
verificar($consultar() === ['10:10 101', '10:10 102', '11:10 102'], 'La lectura debe aplicar horarios, bloqueos y profesionales activos.');
$parejaId = (int) $conexion->fetchOne("SELECT id FROM servicios WHERE codigo = 'PAREJA'");
verificar($agenda->consultar($parejaId, $dia, 60, 10, 10) === [], 'El masaje en pareja no debe ofrecer turnos.');

$procesos = [];
$conexion->beginTransaction();
try {
    $conexion->fetchOne("SELECT id FROM recursos WHERE codigo = 'ESPACIO_1' FOR UPDATE");
    foreach ([101, 102] as $id) {
        $proceso = proc_open(
            [PHP_BINARY, __FILE__, $socket, (string) $id],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $canales,
        );
        verificar(is_resource($proceso), 'No se pudo iniciar una confirmación concurrente.');
        $procesos[] = [$proceso, $canales];
    }

    // Comprobar que ambos procesos llegaron al bloqueo antes de dejar avanzar a cualquiera.
    $observador = conectar($socket, 'agenda-observador');
    $limite = microtime(true) + 5;
    do {
        $esperando = (int) $observador->fetchOne(<<<'SQL'
            SELECT count(*) FROM pg_stat_activity
            WHERE application_name LIKE 'agenda-competidor-%' AND wait_event_type = 'Lock'
            SQL);
        if ($esperando === 2) {
            break;
        }
        usleep(20_000);
    } while (microtime(true) < $limite);
    verificar($esperando === 2, 'Las dos confirmaciones debían estar en curso simultáneamente.');
} finally {
    $conexion->rollBack();
}

$resultados = [];
foreach ($procesos as [$proceso, $canales]) {
    $resultados[] = trim(stream_get_contents($canales[1]));
    $errores = stream_get_contents($canales[2]);
    fclose($canales[1]);
    fclose($canales[2]);
    verificar(proc_close($proceso) === 0, 'Error en la confirmación concurrente: '.$errores);
}
sort($resultados);
verificar($resultados === ['confirmada', 'no disponible'], 'Solo una reserva puede ocupar el espacio.');
foreach ([
    'SELECT count(*) FROM reservas' => 'reserva',
    'SELECT count(*) FROM reserva_participantes' => 'participante',
    'SELECT count(*) FROM reserva_sesiones' => 'sesión',
    'SELECT count(*) FROM ocupaciones_profesionales' => 'ocupación profesional',
    'SELECT count(*) FROM ocupaciones_recursos' => 'ocupación del recurso',
    'SELECT count(*) FROM reservas_eventos' => 'evento',
] as $sql => $registro) {
    verificar((int) $conexion->fetchOne($sql) === 1, 'Debe persistir un único registro de '.$registro.'.');
}
verificar($consultar() === ['11:10 102'], 'El horario ocupado debe desaparecer para ambas profesionales.');
$contiguaId = $agenda->confirmar(101, 102, 102, $dia->modify('+1 hour'), 60, 10, 10);
verificar($consultar() === [], 'Debe poder confirmarse la ocupación contigua.');

try {
    $conexion->executeStatement(<<<'SQL'
        UPDATE ocupaciones_recursos
        SET inicio = '2099-06-03 10:59:59-03'
        WHERE sesion_id = (SELECT id FROM reserva_sesiones WHERE reserva_id = ?)
        SQL, [$contiguaId]);
    throw new RuntimeException('PostgreSQL debe rechazar una ocupación superpuesta del espacio.');
} catch (DriverException $error) {
    verificar($error->getSQLState() === '23P01', 'La exclusión GiST debe detectar el solapamiento.');
}

fwrite(STDOUT, "PostgreSQL: dos confirmaciones concurrentes, un solo ganador y sin escrituras parciales.\n");



$conexion->executeStatement("INSERT INTO servicios_portada (id, nombre, descripcion_corta, actualizado_por, duracion_minima, profesionales_requeridos) VALUES (101, 'Sesión interna', 'Prueba', 'prueba', 30, 2), (102, 'Sin configurar', 'Prueba', 'prueba', NULL, NULL)");
$conexion->executeStatement("INSERT INTO usuarios (id, email, password_hash) VALUES (101, 'admin@example.test', 'prueba')");
$conexion->executeStatement("INSERT INTO profesionales (id, nombre) VALUES (104, 'Prueba C'), (105, 'Prueba D')");
$conexion->executeStatement("INSERT INTO recursos (id, codigo, nombre) VALUES (102, 'PRUEBA_2', 'Espacio dos'), (103, 'PRUEBA_3', 'Espacio tres')");
$entidades = entidades($conexion);
$horarios = new HorariosProfesionales($entidades);
$interna = new AgendaAdministrativa($entidades, $horarios);
$turno = [
    'servicio' => '101', 'espacio' => '102', 'profesionales' => ['101', '102'],
    'inicio' => '2099-06-03T12:10', 'duracion' => 40, 'cliente' => 'Cliente ficticio',
];
try {
    $interna->cargar(array_replace($turno, ['duracion' => 19]), '101');
    throw new RuntimeException('Se aceptó un turno menor de 20 minutos.');
} catch (InvalidArgumentException $error) {
    verificar(str_contains($error->getMessage(), '20 minutos'), 'El error explica la duración mínima.');
}
$minimoId = $interna->cargar(array_replace($turno, ['duracion' => 20]), '101');
$interna->cancelar($minimoId, '101', null, 1);
$interna->guardarPreparacion(['modo' => 'por_servicio', 'minutos' => 15, 'servicios' => ['101' => 5]]);
$fallbackId = $interna->cargar(array_replace($turno, ['servicio' => '102', 'inicio' => '2099-08-02T10:00', 'profesionales' => []]), '101');
$fallback = $interna->consultar('2099-08-02')['preparaciones'][0];
verificar(new DateTimeImmutable($fallback['fin']) == new DateTimeImmutable('2099-08-02 10:55 America/Argentina/Mendoza'), 'El servicio sin preparación individual usa el tiempo general.');
$interna->cancelar($fallbackId, '101', null, 1);
$interna->guardarPreparacion(['modo' => 'predeterminado']);
$generalId = $interna->cargar(array_replace($turno, ['inicio' => '2099-08-02T11:00', 'profesionales' => []]), '101');
verificar($interna->consultar('2099-08-02')['preparaciones'] === [], 'La preparación general sin configurar ocupa cero minutos.');
$interna->cancelar($generalId, '101', null, 1);
$interna->guardarPreparacion(['modo' => 'general', 'minutos' => 10]);
$pruebaPreparacion = $interna->cargar(array_replace($turno, ['inicio' => '2099-08-03T10:00', 'profesionales' => ['104']]), '101');
$preparaciones = $interna->consultar('2099-08-03')['preparaciones'] ?? [];
verificar(count($preparaciones) === 1 && $preparaciones[0]['turno_id'] === $pruebaPreparacion && new DateTimeImmutable($preparaciones[0]['inicio']) == new DateTimeImmutable('2099-08-03 10:40 America/Argentina/Mendoza'), 'La preparación debe ser independiente y posterior al turno.');
$prepId = $preparaciones[0]['id'];
verificar($interna->consultar('2099-08-03', '105')['preparaciones'] === [], 'La preparación de otra profesional debe ser privada.');
verificar((int) $conexion->fetchOne('SELECT count(*) FROM ocupaciones_profesionales WHERE turno_admin_id = ? AND fin > ?', [$pruebaPreparacion, '2099-08-03 10:40-03']) === 0, 'La preparación no ocupa a la profesional.');
try {
    $interna->cargar(array_replace($turno, ['inicio' => '2099-08-03T10:40', 'profesionales' => ['105']]), '101');
    throw new RuntimeException('La preparación no bloqueó el espacio.');
} catch (TurnoNoDisponible) {
}
try {
    $interna->modificarPreparacion($prepId, ['revision' => 1], '101', '105', true);
    throw new RuntimeException('Otra profesional eliminó la preparación.');
} catch (HttpException $error) {
    verificar($error->getStatusCode() === 404, 'La preparación ajena no debe revelarse.');
}
$interna->modificarPreparacion($prepId, ['inicio' => '2099-08-03T11:00', 'fin' => '2099-08-03T11:20', 'revision' => 1], '101', '104', false);
try {
    $interna->modificarPreparacion($prepId, ['revision' => 1], '101', '104', true);
    throw new RuntimeException('La revisión obsoleta fue aceptada.');
} catch (TurnoNoDisponible) {
}
$interna->cargar(array_replace($turno, ['inicio' => '2099-08-03T10:00', 'profesionales' => ['104'], 'revision' => 1]), '101', null, $pruebaPreparacion);
verificar($interna->consultar('2099-08-03')['preparaciones'][0]['revision'] === 2, 'Editar el turno debe conservar la preparación editada.');
$interna->modificarPreparacion($prepId, ['revision' => 2], '101', '104', true);
$interna->cargar(array_replace($turno, ['inicio' => '2099-08-03T10:00', 'profesionales' => ['104'], 'revision' => 2]), '101', null, $pruebaPreparacion);
verificar($interna->consultar('2099-08-03')['preparaciones'] === [], 'Editar el turno no debe recrear una preparación eliminada.');
$interna->cancelar($pruebaPreparacion, '101', null, 3);
$pruebaCancelacion = $interna->cargar(array_replace($turno, ['inicio' => '2099-08-04T10:00', 'profesionales' => ['104']]), '101');
$interna->cancelar($pruebaCancelacion, '101', null, 1);
verificar($interna->consultar('2099-08-04')['preparaciones'] === [], 'Cancelar debe liberar la preparación.');
verificar((int) $conexion->fetchOne("SELECT count(*) FROM eventos_turnos_administrativos WHERE turno_id = ? AND tipo IN ('PREP_EDITADA', 'PREP_ELIMINADA')", [$pruebaPreparacion]) === 2, 'Las modificaciones de preparación deben auditarse.');

// Preparación previa y posterior por servicio (con transición desde modo general y respaldo general).
$interna->guardarPreparacion(['modo' => 'general', 'minutos_previos' => 5, 'minutos_posteriores' => 10]);
$interna->guardarPreparacion([
    'servicio' => '101', 'minutos_previos' => 15, 'minutos_posteriores' => 20, 'activar_por_servicio' => true,
]);
$turnoDoblePrep = $interna->cargar(array_replace($turno, ['inicio' => '2099-08-06T10:00', 'profesionales' => ['104']]), '101');
$prepsDia = $interna->consultar('2099-08-06')['preparaciones'] ?? [];
verificar(count($prepsDia) === 2, 'El turno con tiempo previo y posterior debe crear dos preparaciones independientes.');
$prepPrevia = array_values(array_filter($prepsDia, static fn (array $p): bool => $p['tipo'] === 'previa'))[0] ?? null;
$prepPost = array_values(array_filter($prepsDia, static fn (array $p): bool => $p['tipo'] === 'posterior'))[0] ?? null;
verificar(
    $prepPrevia !== null && $prepPost !== null
    && new DateTimeImmutable($prepPrevia['inicio']) == new DateTimeImmutable('2099-08-06 09:45 America/Argentina/Mendoza')
    && new DateTimeImmutable($prepPrevia['fin']) == new DateTimeImmutable('2099-08-06 10:00 America/Argentina/Mendoza')
    && new DateTimeImmutable($prepPost['inicio']) == new DateTimeImmutable('2099-08-06 10:40 America/Argentina/Mendoza')
    && new DateTimeImmutable($prepPost['fin']) == new DateTimeImmutable('2099-08-06 11:00 America/Argentina/Mendoza'),
    'Los intervalos de preparación previa y posterior deben respetar la configuración del servicio.'
);
verificar((int) $conexion->fetchOne("SELECT count(*) FROM ocupaciones_profesionales WHERE turno_admin_id = ? AND (inicio < '2099-08-06 10:00-03' OR fin > '2099-08-06 10:40-03')", [$turnoDoblePrep]) === 0, 'Ni la preparación previa ni la posterior ocupan a la profesional.');
try {
    $interna->cargar(array_replace($turno, ['servicio' => '102', 'inicio' => '2099-08-06T09:15', 'duracion' => 35, 'profesionales' => ['105']]), '101');
    throw new RuntimeException('La preparación previa no bloqueó el espacio.');
} catch (TurnoNoDisponible) {
}
try {
    $interna->modificarPreparacion($prepPrevia['id'], ['inicio' => '2099-08-06T09:45', 'fin' => '2099-08-06T10:05', 'revision' => 1], '101', '104', false);
    throw new RuntimeException('Se permitió extender la preparación previa sobre el inicio del turno.');
} catch (InvalidArgumentException) {
}
$interna->modificarPreparacion($prepPrevia['id'], ['inicio' => '2099-08-06T09:30', 'fin' => '2099-08-06T09:50', 'revision' => 1], '101', '104', false);
try {
    $interna->cargar(array_replace($turno, ['inicio' => '2099-08-06T09:45', 'profesionales' => ['104'], 'revision' => 1]), '101', null, $turnoDoblePrep);
    throw new RuntimeException('Se permitió mover el turno superponiendo la preparación previa.');
} catch (TurnoNoDisponible) {
}
$interna->cancelar($turnoDoblePrep, '101', null, 1);
verificar($interna->consultar('2099-08-06')['preparaciones'] === [], 'Cancelar un turno debe liberar tanto su preparación previa como la posterior.');

$turnoRespaldo = $interna->cargar(array_replace($turno, ['servicio' => '102', 'inicio' => '2099-08-06T14:00', 'profesionales' => ['104']]), '101');
$prepsRespaldo = $interna->consultar('2099-08-06')['preparaciones'] ?? [];
verificar(
    count($prepsRespaldo) === 2
    && new DateTimeImmutable($prepsRespaldo[0]['inicio']) == new DateTimeImmutable('2099-08-06 13:55 America/Argentina/Mendoza')
    && new DateTimeImmutable($prepsRespaldo[1]['fin']) == new DateTimeImmutable('2099-08-06 14:50 America/Argentina/Mendoza'),
    'Un servicio sin tiempos individuales debe heredar los minutos previos y posteriores generales.'
);
$interna->cancelar($turnoRespaldo, '101', null, 1);
$interna->guardarPreparacion(['servicio' => '101', 'minutos_previos' => null, 'minutos_posteriores' => null]);
$interna->guardarPreparacion(['modo' => 'general', 'minutos' => 10]);

$legado = $interna->cargar(array_replace($turno, ['inicio' => '2099-08-05T10:00', 'profesionales' => ['104']]), '101');
$conexion->executeStatement('DELETE FROM ocupaciones_recursos WHERE preparacion_id IN (SELECT id FROM preparaciones_agenda WHERE turno_id = ?)', [$legado]);
$conexion->executeStatement('DELETE FROM preparaciones_agenda WHERE turno_id = ?', [$legado]);
$conexion->executeStatement("UPDATE ocupaciones_recursos SET inicio = '2099-08-05 09:50-03' WHERE turno_admin_id = ?", [$legado]);
$conexion->executeStatement("UPDATE ocupaciones_profesionales SET inicio = '2099-08-05 09:50-03' WHERE turno_admin_id = ?", [$legado]);
$interna->cargar(array_replace($turno, ['inicio' => '2099-08-05T10:00', 'profesionales' => ['104'], 'revision' => 1]), '101', null, $legado);
verificar((int) $conexion->fetchOne("SELECT count(*) FROM ocupaciones_profesionales WHERE turno_admin_id = ? AND inicio = '2099-08-05 09:50-03'", [$legado]) === 1, 'La ocupación profesional histórica debe conservarse.');
verificar((int) $conexion->fetchOne("SELECT count(*) FROM ocupaciones_recursos WHERE turno_admin_id = ? AND inicio = '2099-08-05 09:50-03'", [$legado]) === 1, 'La ocupación histórica del espacio debe conservarse.');
$interna->cancelar($legado, '101', null, 2);
$horarios->agregarBloqueo('104', ['fecha' => '2099-07-10', 'todo_el_dia' => true], '101');
$horarios->agregarBloqueo('104', ['fecha' => '2099-07-11', 'hora_inicio' => '10:00', 'hora_fin' => '11:00'], '101');
verificar((int) $conexion->fetchOne("SELECT count(*) FROM bloqueos WHERE profesional_id = 104 AND gestion_horarios AND recurso_id IS NULL AND inicio >= '2099-07-10 00:00-03' AND inicio < '2099-07-12 00:00-03'") === 2, 'Los bloqueos personales no deben asociarse a una sala.');
verificar($interna->consultar('2099-07-11', '105')['bloqueos'] === [], 'El bloqueo por hora no debe exponerse a otra profesional.');
$porHora = array_replace($turno, ['profesionales' => ['105'], 'inicio' => '2099-07-11T10:00']);
$porHoraId = $interna->cargar($porHora, '101');
$interna->cancelar($porHoraId, '101', null, 1);
try {
    $interna->cargar(array_replace($porHora, ['profesionales' => ['104']]), '101');
    throw new RuntimeException('El bloqueo por hora permitió agendar a la profesional bloqueada.');
} catch (TurnoNoDisponible $error) {
    verificar(str_contains($error->getMessage(), 'profesional'), 'El bloqueo por hora debe identificar a la profesional.');
}
$contiguo = $interna->cargar(array_replace($porHora, ['profesionales' => ['104'], 'inicio' => '2099-07-11T11:10']), '101');
$interna->cancelar($contiguo, '101', null, 1);
$contiguo = $interna->cargar(array_replace($porHora, ['profesionales' => ['104'], 'inicio' => '2099-07-11T11:00']), '101');
$interna->cancelar($contiguo, '101', null, 1);
$aislado = array_replace($turno, ['profesionales' => ['105'], 'inicio' => '2099-07-10T10:00']);
$aisladoId = $interna->cargar($aislado, '101');
try {
    $interna->cargar(array_replace($aislado, ['espacio' => '103']), '101');
    throw new RuntimeException('La ocupación de la profesional no fue detectada.');
} catch (TurnoNoDisponible $error) {
    verificar(str_contains($error->getMessage(), 'profesional') && !str_contains($error->getMessage(), 'espacio'), 'El conflicto debe identificar a la profesional: '.$error->getMessage());
}
try {
    $interna->cargar(array_replace($aislado, ['profesionales' => []]), '101');
    throw new RuntimeException('La ocupación del espacio no fue detectada.');
} catch (TurnoNoDisponible $error) {
    verificar(str_contains($error->getMessage(), 'espacio') && !str_contains($error->getMessage(), 'profesional'), 'El conflicto debe identificar el espacio.');
}
$interna->cancelar($aisladoId, '101', null, 1);
try {
    $interna->cargar(array_replace($aislado, ['profesionales' => ['104']]), '101');
    throw new RuntimeException('El bloqueo de la profesional no fue detectado.');
} catch (TurnoNoDisponible $error) {
    verificar(str_contains($error->getMessage(), 'profesional') && !str_contains($error->getMessage(), 'espacio'), 'El bloqueo debe identificar a la profesional.');
}
$conexion->executeStatement("INSERT INTO bloqueos (recurso_id, inicio, fin) VALUES (102, '2099-07-10 10:00-03', '2099-07-10 11:00-03')");
try {
    $interna->cargar($aislado, '101');
    throw new RuntimeException('El bloqueo del espacio no fue detectado.');
} catch (TurnoNoDisponible $error) {
    verificar(str_contains($error->getMessage(), 'espacio') && !str_contains($error->getMessage(), 'profesional'), 'El bloqueo debe identificar el espacio.');
}
$conexion->executeStatement("DELETE FROM bloqueos WHERE recurso_id = 102 AND inicio = '2099-07-10 10:00-03'");
$conexion->executeStatement("INSERT INTO servicios_portada (id, nombre, descripcion_corta, actualizado_por, duracion_minima, profesionales_requeridos) VALUES (103, 'Mínimos de prueba', 'Prueba', 'prueba', 120, 1)");
foreach ([30, 45, 60, 90] as $duracion) {
    $datosMinimos = array_replace($turno, ['servicio' => '103', 'profesionales' => [], 'duracion' => $duracion]);
    $minimosId = $interna->cargar($datosMinimos, '101');
    $consultado = $interna->consultar('2099-06-03')['turnos'][0];
    verificar($consultado['duracion'] === $duracion && $consultado['equipo_incompleto'], 'Cada duración debe admitirse aun por debajo del mínimo configurado.');
    $interna->cargar(array_replace($datosMinimos, ['duracion' => 30, 'revision' => 1]), '101', null, $minimosId);
    $interna->cancelar($minimosId, '101', null, 2);
}
$datosEquipo = array_replace($turno, ['servicio' => '103', 'duracion' => 30]);
$equipoId = $interna->cargar($datosEquipo, '101');
$consultado = $interna->consultar('2099-06-03')['turnos'][0];
verificar(!$consultado['equipo_incompleto'] && count($consultado['equipo']) === 2, 'Un equipo superior al mínimo debe aceptarse sin alerta.');
verificar((int) $conexion->fetchOne('SELECT count(*) FROM ocupaciones_profesionales WHERE turno_admin_id = ?', [$equipoId]) === 2, 'Todas las profesionales adicionales deben quedar ocupadas.');
$interna->cargar(array_replace($datosEquipo, ['revision' => 1]), '101', null, $equipoId);
$interna->cancelar($equipoId, '101', null, 2);
$pendiente = array_replace($turno, ['profesionales' => [], 'inicio' => '2099-06-05T10:00', 'sena_pagada' => true, 'sena_importe_centavos' => '12345']);
$pendienteId = $interna->cargar($pendiente, '101');
$sinEquipo = $interna->consultar('2099-06-05')['turnos'][0];
verificar($sinEquipo['equipo'] === [] && $sinEquipo['equipo_incompleto'] && $sinEquipo['sena_pagada'] && $sinEquipo['sena_importe_centavos'] === '12345', 'El turno sin equipo y su seña deben aparecer en administración.');
verificar($interna->consultar('2099-06-05', '104')['turnos'] === [], 'El turno sin asignar no debe exponerse a profesionales.');
try {
    $interna->cargar(array_replace($pendiente, ['profesionales' => ['104']]), '101');
    throw new RuntimeException('El turno sin equipo no ocupó el espacio.');
} catch (TurnoNoDisponible) {
}
$sinConfigId = $interna->cargar(array_replace($pendiente, ['servicio' => '102', 'espacio' => '103']), '101');
verificar($conexion->fetchOne('SELECT profesionales_requeridos FROM turnos_administrativos WHERE id = ?', [$sinConfigId]) === null, 'El servicio sin configuración conserva la cantidad de profesionales sin definir.');
$interna->cancelar($sinConfigId, '101', null, 1);
$interna->cargar(array_replace($pendiente, ['profesionales' => ['104'], 'revision' => 1, 'sena_pagada' => false]), '101', null, $pendienteId);
$parcial = $interna->consultar('2099-06-05', '104')['turnos'][0];
verificar($parcial['equipo_incompleto'] && !$parcial['sena_pagada'], 'La asignación parcial conserva la alerta y actualiza la seña.');
$evento = json_decode($conexion->fetchOne('SELECT estado_anterior FROM eventos_turnos_administrativos WHERE turno_id = ?', [$pendienteId]), true, flags: JSON_THROW_ON_ERROR);
verificar((string) $evento['sena_importe_centavos'] === '12345' && $evento['profesionales'] === [], 'La auditoría conserva la seña y el equipo anteriores.');
try {
    $interna->cargar(array_replace($pendiente, ['profesionales' => ['104', '105'], 'revision' => 2]), '101', '104', $pendienteId);
    throw new RuntimeException('Una profesional asignó a otra profesional.');
} catch (HttpException $error) {
    verificar($error->getStatusCode() === 403, 'Solo administración puede asignar a otra profesional.');
}
$interna->cargar(array_replace($pendiente, ['profesionales' => ['104', '105'], 'revision' => 2]), '101', null, $pendienteId);
verificar(!$interna->consultar('2099-06-05')['turnos'][0]['equipo_incompleto'], 'La asignación completa elimina la alerta.');
$interna->cancelar($pendienteId, '101', null, 3);

$conexion->beginTransaction();
try {
    $conexion->fetchOne('SELECT id FROM recursos WHERE id = 103 FOR UPDATE');
    $procesosInternos = [];
    for ($i = 0; $i < 2; ++$i) {
        $proceso = proc_open([PHP_BINARY, __FILE__, $socket, 'interna'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canales);
        verificar(is_resource($proceso), 'No se pudo iniciar el turno concurrente.');
        $procesosInternos[] = [$proceso, $canales];
    }
    $observadorInterno = conectar($socket, 'interna-observador');
    $limite = microtime(true) + 5;
    do {
        $esperando = (int) $observadorInterno->fetchOne("SELECT count(*) FROM pg_stat_activity WHERE application_name LIKE 'interna-competidor-%' AND wait_event_type = 'Lock'");
        if ($esperando === 2) {
            break;
        }
        usleep(20_000);
    } while (microtime(true) < $limite);
    verificar($esperando === 2, 'Los turnos internos deben competir por el bloqueo del espacio.');
} finally {
    $conexion->rollBack();
}
$resultadosInternos = [];
foreach ($procesosInternos as [$proceso, $canales]) {
    $resultadosInternos[] = trim(stream_get_contents($canales[1]));
    $errores = stream_get_contents($canales[2]);
    fclose($canales[1]);
    fclose($canales[2]);
    verificar(proc_close($proceso) === 0, 'Error en turno concurrente: '.$errores);
}
sort($resultadosInternos);
verificar($resultadosInternos === ['confirmada', 'no disponible'], 'Solo un turno sin profesionales puede ocupar el espacio.');
$concurrenteId = $interna->consultar('2099-06-06')['turnos'][0]['id'];
$interna->cancelar($concurrenteId, '101', null, 1);
$id = $interna->cargar($turno, '101');
verificar((int) $conexion->fetchOne('SELECT count(*) FROM ocupaciones_profesionales WHERE turno_admin_id = ?', [$id]) === 2, 'Un turno de equipo debe ocupar a ambas profesionales.');
verificar((int) $conexion->fetchOne('SELECT count(*) FROM ocupaciones_recursos WHERE turno_admin_id = ?', [$id]) === 1, 'El equipo usa un solo espacio.');
verificar($interna->consultar('2099-06-03')['turnos'][0]['profesionales'] === 'Prueba A, Prueba B', 'La agenda debe listar al equipo completo.');

foreach ([
    ['espacio' => '103', 'profesionales' => ['102']],
    ['profesionales' => ['104']],
    ['espacio' => '103', 'inicio' => '2099-06-03T13:10'],
] as $cambios) {
    try {
        $interna->cargar(array_replace($turno, $cambios), '101');
        throw new RuntimeException('La agenda aceptó un turno con conflicto de espacio, profesional o franja.');
    } catch (TurnoNoDisponible) {
    }
}
$interna->guardarPreparacion(['modo' => 'por_servicio', 'servicios' => ['101' => 0]]);
$interna->cargar(array_replace($turno, ['espacio' => '103', 'profesionales' => ['104']]), '101');
verificar(count($interna->consultar('2099-06-03')['turnos']) === 2, 'Otro espacio y otra profesional permiten cargar un turno simultáneo.');
fwrite(STDOUT, "PostgreSQL: agenda interna, preparación, equipo, horarios y espacios verificados.\n");

$individual = $interna->consultar('2099-06-03', '104')['turnos'];
verificar(count($individual) === 1 && $individual[0]['editable'], 'Una profesional solo ve sus turnos y puede editar el individual.');
$compartido = $interna->consultar('2099-06-03', '101')['turnos'];
verificar(count($compartido) === 1 && !$compartido[0]['editable'], 'Un turno en equipo es de solo lectura para la profesional.');
try {
    $interna->cancelar($id, '101', '102', 1);
    throw new RuntimeException('Se permitió cancelar un turno compartido.');
} catch (HttpException $error) {
    verificar($error->getStatusCode() === 403, 'La edición de un equipo requiere administración.');
}
try {
    $interna->cargar(array_replace($turno, ['espacio' => '103', 'revision' => 1]), '101', null, $id);
    throw new RuntimeException('Se permitió mover un turno a un espacio ocupado.');
} catch (TurnoNoDisponible) {
    verificar($interna->consultar('2099-06-03', '101')['turnos'][0]['espacio_id'] === '102', 'El intento fallido debe conservar el turno original.');
}
try {
    $interna->cargar(array_replace($turno, ['inicio' => '2099-06-03T12:15', 'revision' => 1]), '101', null, $id);
    throw new RuntimeException('Se permitió superponer el turno con su preparación.');
} catch (TurnoNoDisponible) {
}
$interna->cargar(array_replace($turno, ['revision' => 1]), '101', null, $id);
verificar((int) $interna->consultar('2099-06-03', '101')['turnos'][0]['revision'] === 2, 'La edición valida el equipo sin chocar con su propia ocupación.');
$interna->cancelar($id, '101', null, 2);
verificar($interna->consultar('2099-06-03', '101')['turnos'] === [], 'Cancelar debe retirar el turno activo.');
verificar((int) $conexion->fetchOne('SELECT count(*) FROM eventos_turnos_administrativos WHERE turno_id = ?', [$id]) === 2, 'Se conserva el historial de cambios.');
verificar((int) $conexion->fetchOne('SELECT count(*) FROM ocupaciones_profesionales WHERE turno_admin_id = ?', [$id]) === 0, 'La cancelación libera a todo el equipo.');
$interna->cargar($turno, '101');

$comunicacion = new ComunicacionAgenda($entidades, new App\Seguridad\AuditoriaAccesos($conexion, new Symfony\Component\HttpFoundation\RequestStack()));
$comunicacion->vincularCuenta('101', 'profesional@example.test', 'Clave local de prueba 1');
$comunicacion->vincularCuenta('102', 'otra@example.test', 'Clave local de prueba 2');
$remitente = (string) $conexion->fetchOne('SELECT usuario_id FROM profesionales WHERE id = 101');
$destinataria = (string) $conexion->fetchOne('SELECT usuario_id FROM profesionales WHERE id = 102');
$comunicacion->enviar($remitente, $destinataria, 'Mensaje de prueba');
verificar($comunicacion->consultar($destinataria)['mensajes'][0]['texto'] === 'Mensaje de prueba', 'La destinataria puede ver el mensaje.');
verificar($comunicacion->consultar('101')['mensajes'] === [], 'Una cuenta ajena al mensaje no puede leerlo.');
fwrite(STDOUT, "PostgreSQL: edición, cancelación, alcance profesional y mensajes privados verificados.\n");

// El firewall autentica con ProveedorUsuarios y el hasher Argon2id; acá se prueba qué cuenta carga.
$proveedor = new App\Seguridad\ProveedorUsuarios($conexion);
$ingresar = static function (string $email, string $clave) use ($proveedor): App\Seguridad\UsuarioSesion {
    $cuenta = $proveedor->loadUserByIdentifier($email);
    verificar(password_verify($clave, $cuenta->getPassword()), 'La contraseña de la cuenta vinculada debe verificarse.');

    return $cuenta;
};
$cuenta = $ingresar('profesional@example.test', 'Clave local de prueba 1');
verificar($cuenta->profesionalId === '101', 'La sesión usa la profesional vinculada.');
verificar($cuenta->getRoles() === ['ROLE_PROFESIONAL'], 'Los permisos de administración siguen separados.');
verificar(contarAuditoria($conexion, 'CUENTA_VINCULADA') === 2, 'Vincular cuentas queda auditado.');

verificar(count($interna->consultar('2099-06-01', null, '2099-06-30')['turnos']) === 2, 'El mes incluye turnos fuera del primer día.');
verificar(count($interna->consultar('2099-06-01', '102', '2099-06-07')['turnos']) === 1, 'La semana conserva el alcance profesional.');
verificar($interna->consultar('2099-06-04', null, '2099-06-30')['turnos'] === [], 'El período excluye los turnos fuera de rango.');
try {
    $interna->consultar('2099-06-01', null, '2099-07-02');
    throw new RuntimeException('La consulta aceptó más de 31 días.');
} catch (InvalidArgumentException) {
}

$comunicacion->vincularCuenta(null, 'dual@example.test', 'Clave local de prueba 3', true, 'Profesional administradora');
$dual = $ingresar('dual@example.test', 'Clave local de prueba 3');
verificar($dual->admin && is_string($dual->profesionalId) && $dual->getRoles() === ['ROLE_ADMIN', 'ROLE_PROFESIONAL'], 'La misma sesión conserva administración e identidad profesional.');

$comunicacion->vincularCuenta('104', 'dual-existente@example.test', 'Clave local de prueba 4', true);
$conexion->executeStatement("INSERT INTO usuarios (email, password_hash, roles) VALUES ('existente@example.test', 'prueba', '[\"ROLE_ADMIN\"]')");
$comunicacion->vincularCuenta(null, 'existente@example.test', null, nombre: 'Profesional con cuenta existente', cuentaExistente: true);
verificar($conexion->fetchOne("SELECT p.nombre FROM profesionales p JOIN usuarios u ON u.id = p.usuario_id WHERE u.email = 'existente@example.test'") === 'Profesional con cuenta existente', 'Se vincula la cuenta administradora existente.');
fwrite(STDOUT, "PostgreSQL: vistas por período, creación de profesionales y cuenta de rol doble verificadas.\n");

$interna->guardarEspacio(['nombre' => 'Cabina nueva', 'detalle' => 'Camilla ajustable'], null);
$nuevoEspacio = array_values(array_filter($interna->configuracion()['espacios'], static fn (array $espacio): bool => $espacio['nombre'] === 'Cabina nueva'))[0];
verificar($nuevoEspacio['detalle'] === 'Camilla ajustable', 'El espacio permite guardar su detalle.');
$interna->guardarEspacio(['nombre' => 'Cabina principal', 'detalle' => 'Entrada a la derecha'], '102');
$espacioEditado = array_values(array_filter($interna->configuracion()['espacios'], static fn (array $espacio): bool => $espacio['id'] === '102'))[0];
verificar($espacioEditado['nombre'] === 'Cabina principal' && $espacioEditado['detalle'] === 'Entrada a la derecha', 'Se puede editar un espacio existente.');
verificar((int) $conexion->fetchOne('SELECT count(*) FROM ocupaciones_recursos WHERE recurso_id = 102 AND turno_admin_id IS NOT NULL') === 1, 'Editar el espacio conserva la ocupación del turno.');

verificar($conexion->fetchOne("SELECT nombre FROM recursos WHERE codigo = 'ESPACIO_1'") === 'Sala principal', 'Se reemplaza el nombre inicial de la sala.');
$ocasional = $dual->profesionalId;
verificar(!$horarios->consultar($ocasional)['por_franjas'], 'Una profesional nueva admite agendado manual inicialmente.');
$pauta = [
    'por_franjas' => true,
    'revision' => 0,
    'franjas' => [
        ['tipo' => 'puntual', 'vigente_desde' => '2099-06-04', 'hora_inicio' => '09:00', 'hora_fin' => '11:00'],
        ['tipo' => 'semanal', 'vigente_desde' => '2099-06-01', 'dia_semana' => 4, 'hora_inicio' => '15:00', 'hora_fin' => '18:00'],
    ],
];
$horarios->guardar($ocasional, $pauta);
$turnoOcasional = array_replace($turno, [
    'espacio' => '103', 'profesionales' => [$ocasional], 'inicio' => '2099-06-04T10:00',
]);
$idOcasional = $interna->cargar($turnoOcasional, '101');
try {
    $interna->cargar(array_replace($turnoOcasional, ['inicio' => '2099-06-11T10:00']), '101');
    throw new RuntimeException('Una franja puntual se repitió otra semana.');
} catch (TurnoNoDisponible) {
}
$interna->cargar(array_replace($turnoOcasional, ['inicio' => '2099-06-11T15:30']), '101');

try {
    $horarios->guardar($ocasional, array_replace($pauta, ['revision' => 1, 'franjas' => [$pauta['franjas'][1]]]));
    throw new RuntimeException('Se retiró una franja con un turno futuro.');
} catch (TurnoNoDisponible) {
    verificar(count($horarios->consultar($ocasional)['franjas']) === 2, 'El cambio con conflicto conserva las franjas originales.');
}
$interna->cancelar($idOcasional, '101', null, 1);
$horarios->guardar($ocasional, array_replace($pauta, ['revision' => 1, 'franjas' => [$pauta['franjas'][1]]]));
verificar(count($horarios->consultar($ocasional)['franjas']) === 1, 'Se puede retirar la franja después de cancelar el turno.');
$horarios->guardar('1', ['por_franjas' => true, 'revision' => 0, 'franjas' => []]);
try {
    $interna->cargar(array_replace($turnoOcasional, ['profesionales' => ['1']]), '101');
    throw new RuntimeException('Una profesional restringida sin franjas quedó disponible.');
} catch (TurnoNoDisponible) {
}
fwrite(STDOUT, "PostgreSQL: horarios semanales, puntuales y cambios sin afectar turnos verificados.\n");

$especial = ['tipo' => 'especial', 'fecha' => '2099-06-18', 'hora_inicio' => '09:00', 'hora_fin' => '11:00'];
$pautaSemanal = array_replace($pauta, ['revision' => 2, 'franjas' => [$pauta['franjas'][1]], 'excepciones' => [$especial]]);
$horarios->guardar($ocasional, $pautaSemanal);
try {
    $interna->cargar(array_replace($turnoOcasional, ['inicio' => '2099-06-18T15:30']), '101');
    throw new RuntimeException('El horario especial no reemplazó la franja semanal de la fecha.');
} catch (TurnoNoDisponible) {
}
$interna->guardarFeriado('2099-06-18', true, '101');
$interna->cargar(array_replace($turnoOcasional, ['inicio' => '2099-06-18T10:00']), '101');
verificar($interna->consultar('2099-06-18', $ocasional)['feriados'] === ['2099-06-18'], 'El feriado se muestra en la agenda propia y permite cargar un turno.');
$interna->cargar(array_replace($turnoOcasional, ['inicio' => '2099-06-25T15:30']), '101');
try {
    $horarios->agregarBloqueo($ocasional, ['fecha' => '2099-06-18', 'todo_el_dia' => true], '101');
    throw new RuntimeException('Se guardó un bloqueo que pisa un turno.');
} catch (TurnoNoDisponible $error) {
    verificar(str_contains($error->getMessage(), '18/06/2099 10:00'), 'El aviso identifica la fecha y hora del turno.');
    verificar($interna->consultar('2099-06-18')['bloqueos'] === [], 'El bloqueo con conflicto se revierte.');
}
$horarios->agregarBloqueo($ocasional, ['fecha' => '2099-06-18', 'hora_inicio' => '10:40', 'hora_fin' => '11:00'], '101');
$horarios->agregarBloqueo('104', ['fecha' => '2099-06-19', 'todo_el_dia' => true], '101');
verificar(count($interna->consultar('2099-06-18')['bloqueos']) === 1, 'El bloqueo aparece junto a los turnos.');
verificar($interna->consultar('2099-06-19', '104')['bloqueos'][0]['todo_el_dia'] === true, 'Un bloqueo de día completo aparece en la agenda propia.');
verificar($interna->consultar('2099-06-19', $ocasional)['bloqueos'] === [], 'No se exponen bloqueos de otras profesionales.');
try {
    $interna->cargar(array_replace($turnoOcasional, ['inicio' => '2099-06-19T14:00', 'profesionales' => ['104']]), '101');
    throw new RuntimeException('El bloqueo de día completo permitió agendar un turno en modo manual.');
} catch (TurnoNoDisponible) {
}
fwrite(STDOUT, "PostgreSQL: excepciones por fecha y bloqueos sin cliente verificados.\n");

$interna->cargar(array_replace($turnoOcasional, [
    'espacio' => '102', 'inicio' => '2099-06-18T09:20', 'profesionales' => ['104'],
]), '101');
$conexion->executeStatement(<<<'SQL'
    INSERT INTO bloqueos (recurso_id, inicio, fin) VALUES (102, '2099-06-18 09:00-03', '2099-06-18 09:10-03')
    SQL);
$libres = $horarios->disponibilidad($ocasional, '2099-06-18');
verificar($libres['hay_franjas'], 'El horario especial define la franja del día.');
$porSala = array_column($libres['espacios'], 'huecos', 'id');
$horas = static fn (array $huecos): array => array_map(static fn (array $hueco): array =>
    array_map(static fn (string $instante): string => (new DateTimeImmutable($instante))
        ->setTimezone(new DateTimeZone('America/Argentina/Mendoza'))->format('H:i'), $hueco), $huecos);
verificar($horas($porSala[102]) === [['inicio' => '09:10', 'fin' => '09:20']], 'El espacio descuenta su bloqueo y el turno de otra profesional.');
verificar($horas($porSala[103]) === [['inicio' => '09:00', 'fin' => '10:00']], 'Otro espacio sigue libre, descontando la ocupación y el bloqueo de la profesional.');
$libresManual = $horarios->disponibilidad('104', '2099-06-18');
verificar($libresManual['jornada_manual'] && $horas(array_column($libresManual['espacios'], 'huecos', 'id')[103])[0] === ['inicio' => '00:00', 'fin' => '09:20'], 'El modo manual calcula huecos desde el inicio de la fecha sin horario especial.');
$bloqueadoManual = $horarios->disponibilidad('104', '2099-06-19');
verificar($bloqueadoManual['jornada_manual'] && !array_filter(array_column($bloqueadoManual['espacios'], 'huecos')), 'El bloqueo de todo el día elimina los huecos de la fecha.');
fwrite(STDOUT, "PostgreSQL: huecos privados por profesional y espacio verificados.\n");

// Relación servicio <-> espacios habilitados
$conexion->executeStatement('INSERT INTO servicios_portada_espacios (servicio_id, recurso_id) VALUES (101, 102)');
$serviciosConsultados = array_column($interna->consultar('2099-06-18')['servicios'], 'espacios_ids', 'id');
verificar($serviciosConsultados['101'] === ['102'], 'consultar() debe exponer espacios_ids del servicio restringido.');
verificar($serviciosConsultados['102'] === [], 'consultar() debe devolver espacios_ids vacío si el servicio no tiene restricción.');

$turnoRestringido = [
    'cliente' => 'Turno sala específica', 'servicio' => '101', 'espacio' => '103',
    'profesionales' => ['104'], 'inicio' => '2099-06-22T10:00', 'duracion' => 45,
];
try {
    $interna->cargar($turnoRestringido, '101');
    throw new RuntimeException('No debe permitir agendar un servicio en un espacio no habilitado.');
} catch (InvalidArgumentException $error) {
    verificar(str_contains($error->getMessage(), 'no está habilitado'), 'El mensaje debe explicar la incompatibilidad del espacio.');
}

$turnoEnSalaHabilitada = $interna->cargar(array_replace($turnoRestringido, ['espacio' => '102']), '101');
$revInicial = (int) $conexion->fetchOne('SELECT revision FROM turnos_administrativos WHERE id = ?', [$turnoEnSalaHabilitada]);
try {
    $interna->cargar(array_replace($turnoRestringido, ['espacio' => '103', 'revision' => $revInicial]), '101', null, $turnoEnSalaHabilitada);
    throw new RuntimeException('No debe permitir mover un turno editado a un espacio no habilitado para su servicio.');
} catch (InvalidArgumentException) {
}

// Servicio sin restricción (102) sigue pudiendo agendarse en cualquier espacio (103)
$interna->cargar(array_replace($turnoRestringido, ['servicio' => '102', 'espacio' => '103', 'inicio' => '2099-06-22T14:00']), '101');

// Disponibilidad filtrada por servicio
$dispRestringida = $horarios->disponibilidad($ocasional, '2099-06-18', '101');
verificar(array_column($dispRestringida['espacios'], 'id') === ['102'], 'disponibilidad() filtrada por servicio restringido solo debe listar espacios habilitados.');
$dispSinRestriccion = $horarios->disponibilidad($ocasional, '2099-06-18', '102');
verificar(count($dispSinRestriccion['espacios']) >= 2, 'disponibilidad() para servicio sin restricción debe listar todos los espacios activos.');
try {
    $horarios->disponibilidad($ocasional, '2099-06-18', '999999');
    throw new RuntimeException('disponibilidad() debe rechazar un servicio inexistente.');
} catch (InvalidArgumentException) {
}

// Si el único espacio habilitado pasa a inactivo, el servicio NO debe caer a otros espacios
$conexion->executeStatement('INSERT INTO servicios_portada_espacios (servicio_id, recurso_id) VALUES (103, 102)');
$conexion->executeStatement('UPDATE recursos SET activo = false WHERE id = 102');
try {
    verificar($horarios->disponibilidad($ocasional, '2099-06-18', '103')['espacios'] === [], 'Si los espacios habilitados están inactivos, no debe ofrecer otros espacios.');
    try {
        $interna->cargar(array_replace($turnoRestringido, ['servicio' => '103', 'espacio' => '103', 'inicio' => '2099-06-22T12:00']), '101');
        throw new RuntimeException('No debe permitir agendar en otro espacio cuando los habilitados están inactivos.');
    } catch (InvalidArgumentException) {
    }
} finally {
    $conexion->executeStatement('UPDATE recursos SET activo = true WHERE id = 102');
}
fwrite(STDOUT, "PostgreSQL: restricción de espacios habilitados por servicio verificada.\n");

// Desactivar / reactivar espacios y bloqueos de espacio por mantenimiento
try {
    $interna->cambiarEstadoEspacio('102', false, '101');
    throw new RuntimeException('No debe permitir desactivar un espacio con turnos futuros.');
} catch (TurnoNoDisponible $error) {
    verificar(str_contains($error->getMessage(), 'turnos o preparaciones'), 'Debe explicar que el espacio tiene turnos o preparaciones pendientes.');
}
verificar((bool) $conexion->fetchOne('SELECT activo FROM recursos WHERE id = 102') === true, 'El espacio con turnos futuros debe seguir activo.');

$interna->guardarEspacio(['nombre' => 'Sala Mantenimiento', 'detalle' => 'Para pruebas de estado y bloqueos'], null, '101');
$espacioMantId = (string) $conexion->fetchOne("SELECT id FROM recursos WHERE nombre = 'Sala Mantenimiento'");
verificar($espacioMantId !== '', 'Debe crearse el espacio de prueba.');

$interna->cambiarEstadoEspacio($espacioMantId, false, '101');
verificar(!in_array($espacioMantId, array_column($interna->consultar('2099-06-25')['espacios'], 'id'), true), 'El espacio inactivo no debe aparecer en consultar().');
$espacioEnConfig = array_values(array_filter(
    $interna->configuracion()['espacios'],
    static fn (array $e): bool => $e['id'] === $espacioMantId,
))[0] ?? null;
verificar($espacioEnConfig !== null && $espacioEnConfig['activo'] === false, 'configuracion() debe listar el espacio inactivo con activo = false.');
try {
    $interna->cargar([
        'cliente' => 'Turno en inactivo', 'servicio' => '102', 'espacio' => $espacioMantId,
        'profesionales' => ['104'], 'inicio' => '2099-06-25T10:00', 'duracion' => 60,
    ], '101');
    throw new RuntimeException('No debe permitir agendar en un espacio inactivo.');
} catch (InvalidArgumentException) {
}
try {
    $interna->agregarBloqueoEspacio($espacioMantId, [
        'fecha' => '2099-06-25', 'todo_el_dia' => false, 'hora_inicio' => '10:00', 'hora_fin' => '12:00',
    ], '101');
    throw new RuntimeException('No debe permitir bloquear un espacio inactivo.');
} catch (InvalidArgumentException) {
}

$interna->cambiarEstadoEspacio($espacioMantId, true, '101');
verificar(in_array($espacioMantId, array_column($interna->consultar('2099-06-25')['espacios'], 'id'), true), 'Al reactivar el espacio vuelve a aparecer en consultar().');

// Bloqueo de espacio rechazado si se superpone con un turno existente en espacio 102 (2099-06-22 10:00-10:45)
try {
    $interna->agregarBloqueoEspacio('102', [
        'fecha' => '2099-06-22', 'todo_el_dia' => false, 'hora_inicio' => '09:30', 'hora_fin' => '11:00', 'motivo' => 'Pintura',
    ], '101');
    throw new RuntimeException('No debe permitir bloquear un espacio si ya tiene un turno o preparación.');
} catch (TurnoNoDisponible) {
}

$bloqueoParcialId = $interna->agregarBloqueoEspacio($espacioMantId, [
    'fecha' => '2099-06-25', 'todo_el_dia' => false, 'hora_inicio' => '10:00', 'hora_fin' => '12:00', 'motivo' => 'Pintura y aire',
], '101');
$bloqueoDiaId = $interna->agregarBloqueoEspacio($espacioMantId, [
    'fecha' => '2099-06-26', 'todo_el_dia' => true, 'motivo' => 'Mantenimiento general',
], '101');

// Bloqueo superpuesto en el mismo espacio debe rechazarse
try {
    $interna->agregarBloqueoEspacio($espacioMantId, [
        'fecha' => '2099-06-25', 'todo_el_dia' => false, 'hora_inicio' => '11:00', 'hora_fin' => '13:00',
    ], '101');
    throw new RuntimeException('No debe permitir bloqueos superpuestos en el mismo espacio.');
} catch (TurnoNoDisponible) {
}

$listadoBloqueos = $interna->bloqueosEspacio($espacioMantId);
verificar(count($listadoBloqueos['bloqueos']) === 2, 'bloqueosEspacio() debe devolver ambos bloqueos registrados.');
$bloqueosPorId = array_column($listadoBloqueos['bloqueos'], null, 'id');
verificar(
    $bloqueosPorId[$bloqueoParcialId]['todo_el_dia'] === false
    && $bloqueosPorId[$bloqueoParcialId]['hora_inicio'] === '10:00'
    && $bloqueosPorId[$bloqueoParcialId]['hora_fin'] === '12:00'
    && $bloqueosPorId[$bloqueoParcialId]['motivo'] === 'Pintura y aire'
    && $bloqueosPorId[$bloqueoParcialId]['pasado'] === false,
    'El bloqueo parcial debe conservar horario, motivo y estado vigente.',
);
verificar(
    $bloqueosPorId[$bloqueoDiaId]['todo_el_dia'] === true
    && $bloqueosPorId[$bloqueoDiaId]['motivo'] === 'Mantenimiento general',
    'El bloqueo de todo el día debe marcarse correctamente.',
);

$espacioConConteo = array_values(array_filter(
    $interna->configuracion()['espacios'],
    static fn (array $e): bool => $e['id'] === $espacioMantId,
))[0] ?? null;
verificar(($espacioConConteo['bloqueos_activos'] ?? 0) === 2, 'configuracion() debe contar los bloqueos activos del espacio.');

$consultaBloqueos = $interna->consultar('2099-06-25', null, '2099-06-26')['bloqueos_espacios'];
$idsConsultados = array_column($consultaBloqueos, 'id');
verificar(in_array($bloqueoParcialId, $idsConsultados, true) && in_array($bloqueoDiaId, $idsConsultados, true), 'consultar() debe devolver los bloqueos de espacios activos del período.');

// Un turno en el horario bloqueado debe rechazarse y los huecos deben descontar el bloqueo
try {
    $interna->cargar([
        'cliente' => 'Turno sobre mantenimiento', 'servicio' => '102', 'espacio' => $espacioMantId,
        'profesionales' => ['104'], 'inicio' => '2099-06-25T10:30', 'duracion' => 60,
    ], '101');
    throw new RuntimeException('No debe permitir cargar un turno durante un bloqueo del espacio.');
} catch (TurnoNoDisponible) {
}

$huecosParcial = array_column($horarios->disponibilidad('104', '2099-06-25')['espacios'], 'huecos', 'id')[$espacioMantId] ?? [];
verificar(
    $horas($huecosParcial) === [['inicio' => '00:00', 'fin' => '10:00'], ['inicio' => '12:00', 'fin' => '00:00']],
    'disponibilidad() debe descontar el tramo bloqueado del espacio.',
);
$dispDiaCompleto = array_column($horarios->disponibilidad('104', '2099-06-26')['espacios'], 'huecos', 'id');
verificar($dispDiaCompleto[$espacioMantId] === [], 'Un bloqueo de todo el día debe dejar sin huecos a ese espacio.');
verificar(count($dispDiaCompleto['103'] ?? []) > 0, 'Un bloqueo de espacio no debe bloquear otros espacios activos.');

// eliminarBloqueoEspacio() nunca debe borrar un bloqueo de profesional
$bloqueoProfId = (string) $conexion->fetchOne('SELECT id FROM bloqueos WHERE profesional_id IS NOT NULL LIMIT 1');
verificar($bloqueoProfId !== '', 'Debe existir un bloqueo de profesional de prueba.');
try {
    $interna->eliminarBloqueoEspacio($bloqueoProfId);
    throw new RuntimeException('eliminarBloqueoEspacio() no debe eliminar bloqueos de profesionales.');
} catch (HttpException $error) {
    verificar($error->getStatusCode() === 404, 'Intentar eliminar un bloqueo de profesional por ruta de espacio debe responder 404.');
}

$espacioDevuelto = $interna->eliminarBloqueoEspacio($bloqueoParcialId);
verificar($espacioDevuelto === $espacioMantId, 'eliminarBloqueoEspacio() debe devolver el id del espacio.');
$interna->cargar([
    'cliente' => 'Turno tras liberar espacio', 'servicio' => '102', 'espacio' => $espacioMantId,
    'profesionales' => ['104'], 'inicio' => '2099-06-25T10:30', 'duracion' => 60,
], '101');
$espacioTrasBorrar = array_values(array_filter(
    $interna->configuracion()['espacios'],
    static fn (array $e): bool => $e['id'] === $espacioMantId,
))[0] ?? null;
verificar(($espacioTrasBorrar['bloqueos_activos'] ?? 0) === 1, 'Tras eliminar un bloqueo debe actualizarse el contador bloqueos_activos.');
fwrite(STDOUT, "PostgreSQL: estado de espacios y bloqueos por mantenimiento verificados.\n");

// Relación profesional <-> servicios (especialidades)
$conexion->executeStatement('INSERT INTO profesionales_servicios (profesional_id, servicio_id) VALUES (104, 102)');
$profsConsultadas = array_column($interna->consultar('2099-06-24')['profesionales'], 'servicios_ids', 'id');
verificar($profsConsultadas['104'] === ['102'], 'consultar() debe exponer servicios_ids de la profesional con especialidades.');
verificar($profsConsultadas['101'] === [], 'consultar() debe devolver servicios_ids vacío cuando la profesional no tiene restricción.');

$turnoEspBase = [
    'cliente' => 'Cliente especialidad', 'servicio' => '101', 'espacio' => '102',
    'profesionales' => ['104'], 'inicio' => '2099-06-24T10:00', 'duracion' => 45,
];
try {
    $interna->cargar($turnoEspBase, '101');
    throw new RuntimeException('No debe permitir agendar una profesional en un servicio no habilitado.');
} catch (InvalidArgumentException $error) {
    verificar(str_contains($error->getMessage(), 'no está habilitada'), 'El mensaje debe explicar la incompatibilidad de especialidad.');
}

// En equipo, si una integrante no está habilitada también debe rechazarse
try {
    $interna->cargar(array_replace($turnoEspBase, ['profesionales' => ['101', '104']]), '101');
    throw new RuntimeException('No debe permitir un equipo donde una integrante no está habilitada para el servicio.');
} catch (InvalidArgumentException) {
}

// Profesional habilitada para el servicio 102 sí puede agendarse
$turnoHabilitadoId = $interna->cargar(array_replace($turnoEspBase, ['servicio' => '102', 'espacio' => '103']), '101');
$revHabilitado = (int) $conexion->fetchOne('SELECT revision FROM turnos_administrativos WHERE id = ?', [$turnoHabilitadoId]);
try {
    $interna->cargar(array_replace($turnoEspBase, ['servicio' => '101', 'espacio' => '102', 'revision' => $revHabilitado]), '101', null, $turnoHabilitadoId);
    throw new RuntimeException('Al editar no debe permitir cambiar a un servicio para el cual la profesional no está habilitada.');
} catch (InvalidArgumentException) {
}

// Profesional sin restricción (101) y turno sin asignar (profesionales vacío) siguen admitidos en servicio 101
$interna->cargar(array_replace($turnoEspBase, ['profesionales' => ['101'], 'inicio' => '2099-06-24T11:30']), '101');
$interna->cargar(array_replace($turnoEspBase, ['profesionales' => [], 'inicio' => '2099-06-24T13:00']), '101');

// Disponibilidad refleja habilitada_para_servicio
$dispNoHabilitada = $horarios->disponibilidad('104', '2099-06-24', '101');
verificar(
    $dispNoHabilitada['habilitada_para_servicio'] === false && $dispNoHabilitada['espacios'] === [],
    'disponibilidad() debe indicar habilitada_para_servicio = false y devolver espacios vacíos si la profesional no realiza ese servicio.',
);
$dispHabilitada = $horarios->disponibilidad('104', '2099-06-24', '102');
verificar(
    $dispHabilitada['habilitada_para_servicio'] === true && count($dispHabilitada['espacios']) > 0,
    'disponibilidad() debe devolver habilitada_para_servicio = true y espacios disponibles cuando la profesional realiza el servicio.',
);
$dispSinRestriccionProf = $horarios->disponibilidad('101', '2099-06-24', '101');
verificar(
    $dispSinRestriccionProf['habilitada_para_servicio'] === true,
    'Una profesional sin restricciones debe quedar habilitada para cualquier servicio.',
);
fwrite(STDOUT, "PostgreSQL: especialidades por profesional (profesionales_servicios) verificadas.\n");

// Promociones en turnos y vigencia de servicios/promociones en agenda
$conexion->executeStatement(<<<'SQL'
    INSERT INTO promociones_portada (id, nombre, descripcion, visible, vigente, eliminado, orden, actualizado_por)
    VALUES
        (201, 'Promo web vigente', 'Descripción', TRUE, TRUE, FALSE, 1, 'prueba'),
        (202, 'Promo solo agenda', 'Descripción', FALSE, TRUE, FALSE, 2, 'prueba'),
        (203, 'Promo vencida', 'Descripción', FALSE, FALSE, FALSE, 3, 'prueba'),
        (204, 'Promo eliminada', 'Descripción', FALSE, FALSE, TRUE, 4, 'prueba')
    SQL);
$consultaPromo = $interna->consultar('2099-06-26');
$idsPromosConsultadas = array_column($consultaPromo['promociones'], 'id');
verificar($idsPromosConsultadas === ['201', '202', '203'], 'consultar() debe devolver promociones no eliminadas con su vigencia y visibilidad.');
verificar($consultaPromo['servicios'][0]['vigente'] === true, 'consultar() debe incluir la propiedad vigente en servicios.');

// Turno con promoción visible y vigente
$turnoPromoWeb = $interna->cargar([
    'cliente' => 'Cliente Promo Web', 'servicio' => '101', 'espacio' => '102',
    'profesionales' => [], 'inicio' => '2099-06-26T10:00', 'duracion' => 45,
    'promocion_id' => '201', 'promocion_nombre' => null,
], '101');
// Turno con promoción oculta en web pero vigente (solo agenda)
$turnoPromoAgenda = $interna->cargar([
    'cliente' => 'Cliente Promo Solo Agenda', 'servicio' => '101', 'espacio' => '102',
    'profesionales' => [], 'inicio' => '2099-06-26T11:30', 'duracion' => 45,
    'promocion_id' => '202', 'promocion_nombre' => null,
], '101');
// Turno con promoción del momento (texto libre, sin promocion_id)
$turnoPromoMomento = $interna->cargar([
    'cliente' => 'Cliente Promo Momento', 'servicio' => '101', 'espacio' => '102',
    'profesionales' => [], 'inicio' => '2099-06-26T13:00', 'duracion' => 45,
    'promocion_id' => null, 'promocion_nombre' => 'Descuento cumpleañera',
], '101');

$turnosDiaPromo = array_column($interna->consultar('2099-06-26')['turnos'], null, 'id');
verificar($turnosDiaPromo[$turnoPromoWeb]['promocion_id'] === '201' && $turnosDiaPromo[$turnoPromoWeb]['promocion_nombre'] === 'Promo web vigente', 'Debe guardar promoción de catálogo vigente.');
verificar($turnosDiaPromo[$turnoPromoAgenda]['promocion_id'] === '202' && $turnosDiaPromo[$turnoPromoAgenda]['promocion_nombre'] === 'Promo solo agenda', 'Debe permitir aplicar una promoción oculta en web pero vigente.');
verificar($turnosDiaPromo[$turnoPromoMomento]['promocion_id'] === null && $turnosDiaPromo[$turnoPromoMomento]['promocion_nombre'] === 'Descuento cumpleañera', 'Debe guardar promoción del momento en texto libre.');

// buscarTurnos() también devuelve promoción
$busquedaPromo = $interna->buscarTurnos('Cliente Promo Momento', null);
verificar(($busquedaPromo['turnos'][0]['promocion_nombre'] ?? null) === 'Descuento cumpleañera', 'buscarTurnos() debe incluir promocion_nombre.');

// Rechazar promoción no vigente o eliminada en turno nuevo
foreach (['203', '204'] as $promoInvalida) {
    try {
        $interna->cargar([
            'cliente' => 'Cliente Promo Inválida', 'servicio' => '101', 'espacio' => '102',
            'profesionales' => [], 'inicio' => '2099-06-26T15:00', 'duracion' => 45,
            'promocion_id' => $promoInvalida, 'promocion_nombre' => null,
        ], '101');
        throw new RuntimeException('No debe permitir crear un turno con una promoción no vigente o eliminada.');
    } catch (InvalidArgumentException) {
    }
}

// Si la promoción del turno luego pasa a no vigente, editar el turno manteniendo la misma promoción debe funcionar, pero cambiar a otra no vigente no.
$conexion->executeStatement('UPDATE promociones_portada SET vigente = FALSE, visible = FALSE WHERE id = 201');
$revPromoWeb = (int) $conexion->fetchOne('SELECT revision FROM turnos_administrativos WHERE id = ?', [$turnoPromoWeb]);
$interna->cargar([
    'cliente' => 'Cliente Promo Web Editado', 'servicio' => '101', 'espacio' => '102',
    'profesionales' => [], 'inicio' => '2099-06-26T10:00', 'duracion' => 45,
    'promocion_id' => '201', 'promocion_nombre' => null, 'revision' => $revPromoWeb,
], '101', null, $turnoPromoWeb);
// Omitir claves de promoción al editar debe preservar la promoción existente
$revPromoWeb2 = (int) $conexion->fetchOne('SELECT revision FROM turnos_administrativos WHERE id = ?', [$turnoPromoWeb]);
$interna->cargar([
    'cliente' => 'Cliente Promo Web Conservado', 'servicio' => '101', 'espacio' => '102',
    'profesionales' => [], 'inicio' => '2099-06-26T10:00', 'duracion' => 45,
    'revision' => $revPromoWeb2,
], '101', null, $turnoPromoWeb);
$turnoConservado = array_column($interna->consultar('2099-06-26')['turnos'], null, 'id')[$turnoPromoWeb];
verificar($turnoConservado['promocion_id'] === '201' && $turnoConservado['promocion_nombre'] === 'Promo web vigente', 'Omitir claves de promoción al editar debe conservar la promoción del turno.');

// Servicio no vigente: rechaza turnos nuevos y cambios hacia él, pero permite editar un turno que ya lo tenía
$conexion->executeStatement('UPDATE servicios_portada SET vigente = FALSE, visible = FALSE WHERE id = 101');
try {
    $interna->cargar([
        'cliente' => 'Cliente Servicio No Vigente', 'servicio' => '101', 'espacio' => '102',
        'profesionales' => [], 'inicio' => '2099-06-26T16:00', 'duracion' => 45,
    ], '101');
    throw new RuntimeException('No debe permitir crear un turno con un servicio no vigente.');
} catch (InvalidArgumentException $error) {
    verificar(str_contains($error->getMessage(), 'no está vigente'), 'El mensaje debe indicar que el servicio no está vigente.');
}
$revServicioExistente = (int) $conexion->fetchOne('SELECT revision FROM turnos_administrativos WHERE id = ?', [$turnoPromoMomento]);
$interna->cargar([
    'cliente' => 'Cliente Promo Momento Editado', 'servicio' => '101', 'espacio' => '102',
    'profesionales' => [], 'inicio' => '2099-06-26T13:00', 'duracion' => 45,
    'promocion_id' => null, 'promocion_nombre' => 'Descuento cumpleañera', 'revision' => $revServicioExistente,
], '101', null, $turnoPromoMomento);
$conexion->executeStatement('UPDATE servicios_portada SET vigente = TRUE WHERE id = 101');
fwrite(STDOUT, "PostgreSQL: promociones en turnos y vigencia de servicios/promociones verificadas.\n");

// Plantilla editable de recordatorio WhatsApp
verificar(
    $interna->plantillaRecordatorio() === App\Administracion\AgendaAdministrativa::PLANTILLA_RECORDATORIO_INICIAL,
    'La plantilla inicial de recordatorio debe coincidir con la constante por defecto.',
);
verificar(
    ($interna->consultar('2099-06-26')['plantilla_recordatorio'] ?? null) === App\Administracion\AgendaAdministrativa::PLANTILLA_RECORDATORIO_INICIAL,
    'consultar() debe incluir plantilla_recordatorio.',
);
$plantillaNueva = 'Hola {cliente}, te esperamos en Zenli el {dia} a las {hora} hs para {servicio} con {profesional}.';
verificar(
    $interna->guardarPlantillaRecordatorio($plantillaNueva, '101') === $plantillaNueva,
    'guardarPlantillaRecordatorio() debe guardar y devolver la plantilla personalizada.',
);
verificar(
    $interna->plantillaRecordatorio() === $plantillaNueva,
    'plantillaRecordatorio() debe leer la plantilla persistida en politicas_reservas.',
);
try {
    $interna->guardarPlantillaRecordatorio('abc', '101');
    throw new RuntimeException('No debe aceptar plantillas demasiado cortas.');
} catch (InvalidArgumentException) {
}
verificar(
    $interna->guardarPlantillaRecordatorio('   ', '101') === App\Administracion\AgendaAdministrativa::PLANTILLA_RECORDATORIO_INICIAL,
    'Guardar texto vacío debe restaurar la plantilla predeterminada.',
);
fwrite(STDOUT, "PostgreSQL: plantilla editable de recordatorio verificada.\n");

// Historial rápido enriquecido en ClientesAgenda::ficha() y Resumen operativo con alcance por profesional
$clientesAgenda = new App\Administracion\ClientesAgenda($conexion);
$cuentaAdmin = ['id' => '101', 'admin' => true, 'profesional_id' => null];
$clienteResumen = $clientesAgenda->guardar(null, ['nombre' => 'Cliente Resumen Operativo', 'telefono' => '+5492615000111'], $cuentaAdmin);
$turnoResumen1 = $interna->cargar([
    'cliente' => 'Cliente Resumen Operativo', 'cliente_id' => $clienteResumen, 'servicio' => '101', 'espacio' => '102',
    'profesionales' => ['101'], 'inicio' => '2099-11-04T10:00', 'duracion' => 60,
    'sena_pagada' => true, 'sena_importe_centavos' => '1500000',
    'promocion_id' => null, 'promocion_nombre' => 'Promo Invierno',
], '101');
$conexion->executeStatement("UPDATE turnos_administrativos SET asistencia = 'atendido' WHERE id = ?", [$turnoResumen1]);

$turnoResumen2 = $interna->cargar([
    'cliente' => 'Cliente Resumen Operativo', 'cliente_id' => $clienteResumen, 'servicio' => '102', 'espacio' => '102',
    'profesionales' => ['102'], 'inicio' => '2099-11-11T10:00', 'duracion' => 45,
    'sena_pagada' => false, 'sena_importe_centavos' => '1000000',
], '101');
$conexion->executeStatement("UPDATE turnos_administrativos SET asistencia = 'ausente' WHERE id = ?", [$turnoResumen2]);

$turnoResumen3 = $interna->cargar([
    'cliente' => 'Cliente Resumen Operativo', 'cliente_id' => $clienteResumen, 'servicio' => '101', 'espacio' => '102',
    'profesionales' => ['101'], 'inicio' => '2099-11-18T10:00', 'duracion' => 60,
], '101');
$revR3 = (int) $conexion->fetchOne('SELECT revision FROM turnos_administrativos WHERE id = ?', [$turnoResumen3]);
$interna->cancelar($turnoResumen3, '101', null, $revR3);

$fichaEnriquecida = $clientesAgenda->ficha($clienteResumen, $cuentaAdmin);
verificar(
    $fichaEnriquecida['resumen']['total'] === 3
    && $fichaEnriquecida['resumen']['atendidos'] === 1
    && $fichaEnriquecida['resumen']['ausentes'] === 1
    && $fichaEnriquecida['resumen']['cancelados'] === 1
    && $fichaEnriquecida['resumen']['programados'] === 0,
    'ClientesAgenda::ficha() debe calcular correctamente el resumen de turnos del cliente.',
);
$turnosFichaPorId = array_column($fichaEnriquecida['turnos'], null, 'id');
verificar(
    $turnosFichaPorId[$turnoResumen1]['promocion_nombre'] === 'Promo Invierno'
    && $turnosFichaPorId[$turnoResumen1]['sena_pagada'] === true
    && $turnosFichaPorId[$turnoResumen1]['sena_importe_centavos'] === 1500000
    && $turnosFichaPorId[$turnoResumen1]['profesionales'] !== '',
    'ClientesAgenda::ficha() debe incluir profesionales, promoción y seña en cada turno.',
);

$resumenGeneral = $interna->resumenOperativo('2099-11-01', '2099-11-30');
verificar(
    $resumenGeneral['totales']['total'] === 3
    && $resumenGeneral['totales']['activos'] === 2
    && $resumenGeneral['totales']['atendidos'] === 1
    && $resumenGeneral['totales']['ausentes'] === 1
    && $resumenGeneral['totales']['cancelados'] === 1
    && $resumenGeneral['totales']['con_promocion'] === 1
    && $resumenGeneral['totales']['senas_pagadas'] === 1
    && $resumenGeneral['totales']['senas_pendientes'] === 1
    && $resumenGeneral['totales']['sena_importe_pagado_centavos'] === 1500000
    && $resumenGeneral['totales']['sena_importe_pendiente_centavos'] === 1000000
    && $resumenGeneral['totales']['minutos_atendidos'] === 60
    && $resumenGeneral['totales']['minutos_activos'] === 105
    && count($resumenGeneral['por_servicio']) === 2
    && count($resumenGeneral['por_promocion']) === 1
    && $resumenGeneral['por_promocion'][0]['promocion'] === 'Promo Invierno'
    && count($resumenGeneral['por_profesional']) === 2,
    'resumenOperativo() general debe calcular totales, señas, promociones y desgloses con precisión.',
);

// Alcance estricto por profesional: aunque pase otro profesional en filtro, solo ve los suyos (incluyendo sus cancelados)
$resumenPropio = $interna->resumenOperativo('2099-11-01', '2099-11-30', '101', '102');
verificar(
    $resumenPropio['alcance_propio'] === true
    && $resumenPropio['profesional_id'] === '101'
    && $resumenPropio['totales']['total'] === 2
    && $resumenPropio['totales']['atendidos'] === 1
    && $resumenPropio['totales']['cancelados'] === 1
    && $resumenPropio['totales']['ausentes'] === 0
    && count($resumenPropio['por_profesional']) === 1
    && $resumenPropio['por_profesional'][0]['profesional_id'] === '101',
    'resumenOperativo() para una profesional debe ignorar filtros ajenos y acotarse estrictamente a sus turnos.',
);

try {
    $interna->resumenOperativo('2099-01-01', '2100-06-01');
    throw new RuntimeException('No debe permitir períodos mayores a 366 días en el resumen operativo.');
} catch (InvalidArgumentException) {
}
fwrite(STDOUT, "PostgreSQL: historial rápido enriquecido y resumen operativo verificados.\n");



