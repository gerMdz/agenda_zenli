<?php

declare(strict_types=1);

use App\Administracion\AgendaAdministrativa;
use App\Administracion\HorariosProfesionales;
use App\Administracion\RepositorioPerfilesProfesionales;
use App\Agenda\AgendaPostgresql;
use App\Agenda\Disponibilidad;
use App\Agenda\TurnoNoDisponible;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Psr\Log\NullLogger;
use Symfony\Component\HttpKernel\Exception\HttpException;

require getenv('ZENLI_TEST_AUTOLOAD') ?: __DIR__.'/../vendor/autoload.php';

spl_autoload_register(static function (string $clase): void {
    if (str_starts_with($clase, 'App\\')) {
        require __DIR__.'/../src/'.str_replace('\\', '/', substr($clase, 4)).'.php';
    }
});

$socket = $argv[1] ?? '';
if (!preg_match('~\A/tmp/zenli-concurrencia-pg\.[A-Za-z0-9]+\z~', $socket)
    || !is_file($socket.'/datos/PG_VERSION') || !file_exists($socket.'/.s.PGSQL.5432')) {
    throw new RuntimeException('Ejecutá la prueba con tests/concurrencia-postgresql.sh.');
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
    $conexion->executeStatement("SET deadlock_timeout = '200ms'");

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

// Modo proceso hijo: ejecuta una operación concurrente identificada por $argv[2].
if (isset($argv[2])) {
    $modo = $argv[2];
    $arg = $argv[3] ?? '';
    $conexion = conectar($socket, 'conc-'.$modo.'-'.getmypid());
    $entidades = entidades($conexion);
    $horarios = new HorariosProfesionales($entidades);
    $interna = new AgendaAdministrativa($entidades, $horarios);
    $perfiles = new RepositorioPerfilesProfesionales($entidades);
    $publica = new AgendaPostgresql($conexion, new Disponibilidad());

    try {
        switch ($modo) {
            case 'baja-profesional':
                $perfiles->cambiarEstado($arg, false, '101');
                fwrite(STDOUT, "baja:ok\n");
                break;

            case 'alta-para-baja':
                $interna->cargar([
                    'servicio' => '101', 'espacio' => '102', 'profesionales' => [$arg],
                    'inicio' => '2099-07-14T10:00', 'duracion' => 40, 'cliente' => 'Cliente baja',
                ], '101');
                fwrite(STDOUT, "alta:ok\n");
                break;

            case 'guardar-sin-franjas':
                [$profId, $revision] = explode(':', $arg);
                $horarios->guardar($profId, [
                    'por_franjas' => true, 'revision' => (int) $revision, 'franjas' => [],
                ], '101');
                fwrite(STDOUT, "horario:ok\n");
                break;

            case 'confirmar-publica':
                [$profId, $clienteId, $fechaIso] = explode('|', $arg);
                $publica->confirmar(101, (int) $clienteId, (int) $profId, new DateTimeImmutable($fechaIso), 60, 10, 10);
                fwrite(STDOUT, "reserva:ok\n");
                break;

            case 'agregar-bloqueo':
                [$profId, $fecha] = explode('|', $arg);
                $horarios->agregarBloqueo($profId, [
                    'fecha' => $fecha, 'hora_inicio' => '10:00', 'hora_fin' => '11:00',
                ], '101');
                fwrite(STDOUT, "bloqueo:ok\n");
                break;

            case 'alta-en-bloqueo':
                [$profId, $fecha] = explode('|', $arg);
                $interna->cargar([
                    'servicio' => '101', 'espacio' => '102', 'profesionales' => [$profId],
                    'inicio' => $fecha.'T10:10', 'duracion' => 40, 'cliente' => 'Cliente bloqueo',
                ], '101');
                fwrite(STDOUT, "alta:ok\n");
                break;

            case 'editar-preparacion':
                [$prepId, $inicio, $fin] = explode('|', $arg);
                $interna->modificarPreparacion($prepId, [
                    'inicio' => $inicio, 'fin' => $fin, 'revision' => 1,
                ], '101', null, false);
                fwrite(STDOUT, "prep:ok\n");
                break;

            case 'alta-equipo':
                [$espacio, $profs, $inicio] = explode('|', $arg);
                $interna->cargar([
                    'servicio' => '101', 'espacio' => $espacio, 'profesionales' => explode(',', $profs),
                    'inicio' => $inicio, 'duracion' => 40, 'cliente' => 'Cliente equipo',
                ], '101');
                fwrite(STDOUT, "equipo:ok\n");
                break;

            case 'alta-con-cliente':
                [$espacio, $profId, $clienteId, $inicio] = explode('|', $arg);
                $interna->cargar([
                    'servicio' => '101', 'espacio' => $espacio, 'profesionales' => [$profId],
                    'cliente_id' => $clienteId, 'cliente' => 'Cliente A',
                    'inicio' => $inicio, 'duracion' => 40,
                ], '101');
                fwrite(STDOUT, "interna:ok\n");
                break;

            default:
                throw new RuntimeException('Modo desconocido: '.$modo);
        }
    } catch (TurnoNoDisponible $error) {
        $sinErrorSql = $error->getPrevious() === null ? 'limpio' : 'sql';
        fwrite(STDOUT, $modo.':no_disponible:'.$sinErrorSql."\n");
    } catch (InvalidArgumentException $error) {
        fwrite(STDOUT, $modo.':invalido:'.$error->getMessage()."\n");
    } catch (HttpException $error) {
        fwrite(STDOUT, $modo.':http'.$error->getStatusCode()."\n");
    }

    exit;
}

/**
 * Lanza procesos hijos mientras el coordinador sostiene un bloqueo en PostgreSQL,
 * espera a que todos queden en espera real de bloqueo (`pg_stat_activity`) y los libera juntos.
 *
 * @param list<array{0: string, 1: string}> $tareas
 * @return list<string>
 */
function competir(Connection $conexion, string $socket, string $sqlBarrera, array $tareas, bool $escalonar = false): array
{
    $procesos = [];
    $observador = conectar($socket, 'conc-observador');
    $conexion->beginTransaction();
    try {
        $conexion->executeStatement($sqlBarrera);
        $esperar = static function (int $esperados) use ($observador): void {
            $limite = microtime(true) + 6;
            do {
                $esperando = (int) $observador->fetchOne(<<<'SQL'
                    SELECT count(*) FROM pg_stat_activity
                    WHERE application_name LIKE 'conc-%' AND application_name <> 'conc-observador'
                      AND wait_event_type = 'Lock'
                    SQL);
                if ($esperando === $esperados) {
                    return;
                }
                usleep(20_000);
            } while (microtime(true) < $limite);
            throw new RuntimeException("Se esperaban $esperados competidores bloqueados simultáneamente y hubo $esperando.");
        };

        foreach ($tareas as $indice => [$modo, $arg]) {
            $proceso = proc_open(
                [PHP_BINARY, __FILE__, $socket, $modo, $arg],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $canales,
            );
            verificar(is_resource($proceso), "No se pudo iniciar el competidor $modo.");
            $procesos[] = [$proceso, $canales, $modo];
            if ($escalonar) {
                $esperar($indice + 1);
            }
        }
        if (!$escalonar) {
            $esperar(count($tareas));
        }
    } finally {
        $conexion->rollBack();
    }

    $salidas = [];
    foreach ($procesos as [$proceso, $canales, $modo]) {
        $salida = trim(stream_get_contents($canales[1]));
        $errores = trim(stream_get_contents($canales[2]));
        fclose($canales[1]);
        fclose($canales[2]);
        $codigo = proc_close($proceso);
        verificar($codigo === 0 && $errores === '', "Fallo inesperado en competidor $modo (exit=$codigo): $errores");
        $salidas[] = $salida;
    }

    return $salidas;
}

$conexion = conectar($socket, 'conc-coordinador');

// Aplicar el esquema real completo de migraciones en orden cronológico.
$archivos = glob(__DIR__.'/../migrations/Version*.php');
sort($archivos, SORT_STRING);
foreach ($archivos as $archivo) {
    require $archivo;
    $clase = 'DoctrineMigrations\\'.basename($archivo, '.php');
    $migracion = new $clase($conexion, new NullLogger());
    $migracion->up(new Schema());
    $conexion->transactional(static function (Connection $conexion) use ($migracion): void {
        foreach ($migracion->getSql() as $consulta) {
            $conexion->executeStatement($consulta->getStatement(), $consulta->getParameters(), $consulta->getTypes());
        }
    });
}

// Datos base de prueba.
$conexion->executeStatement("INSERT INTO usuarios (id, email, password_hash, roles) VALUES (101, 'admin@example.test', 'prueba', '[\"ROLE_ADMIN\"]')");
$conexion->executeStatement("INSERT INTO profesionales (id, nombre, activa, horario_por_franjas) VALUES (101, 'Prof A', TRUE, TRUE), (102, 'Prof B', TRUE, TRUE), (104, 'Prof C', TRUE, FALSE), (105, 'Prof D', TRUE, FALSE)");
$conexion->executeStatement("INSERT INTO clientes (id, nombre) VALUES (101, 'Cliente A'), (102, 'Cliente B')");
$conexion->executeStatement("INSERT INTO tratamientos (id, codigo, nombre) VALUES (101, 'PRUEBA', 'Tratamiento de prueba')");
$conexion->executeStatement("INSERT INTO servicios (id, codigo, nombre, duracion_minutos, publico) VALUES (101, 'PRUEBA', 'Servicio de prueba', 40, TRUE)");
$conexion->executeStatement('INSERT INTO servicio_sesiones (servicio_id, tratamiento_id, orden, participante_orden, duracion_minutos) VALUES (101, 101, 1, 1, 40)');
$conexion->executeStatement("INSERT INTO servicios_portada (id, nombre, descripcion_corta, actualizado_por, duracion_minima, profesionales_requeridos) VALUES (101, 'Masaje prueba', 'Prueba', 'prueba', 30, 1)");
$conexion->executeStatement("INSERT INTO recursos (id, codigo, nombre) VALUES (102, 'SALA_2', 'Sala dos'), (103, 'SALA_3', 'Sala tres')");

$espacio1Id = (string) $conexion->fetchOne("SELECT id FROM recursos WHERE codigo = 'ESPACIO_1'");
$entidades = entidades($conexion);
$horarios = new HorariosProfesionales($entidades);
$interna = new AgendaAdministrativa($entidades, $horarios);
$perfilesRepo = new RepositorioPerfilesProfesionales($entidades);
$interna->guardarPreparacion(['modo' => 'general', 'minutos_previos' => 0, 'minutos_posteriores' => 10]);

// Miércoles (isodow = 3): 2099-07-15, 2099-07-22, 2099-07-29, 2099-08-05.
foreach ([101, 102] as $profId) {
    $conexion->executeStatement(
        "INSERT INTO horarios_profesionales (profesional_id, dia_semana, hora_inicio, hora_fin, vigente_desde) VALUES (?, 3, '10:00', '13:00', '2099-01-01')",
        [$profId],
    );
}

// =========================================================================
// 1. Baja de profesional vs. alta de turno interno (ambos sentidos)
// =========================================================================
$ganadores1 = [];
foreach ([
    [['baja-profesional', '104'], ['alta-para-baja', '104']],
    [['alta-para-baja', '104'], ['baja-profesional', '104']],
] as $par) {
    $res1 = competir($conexion, $socket, 'SELECT id FROM recursos WHERE id = 102 FOR UPDATE', $par, escalonar: true);
    $activa104 = (bool) $conexion->fetchOne('SELECT activa FROM profesionales WHERE id = 104');
    $ocups104 = (int) $conexion->fetchOne("SELECT count(*) FROM ocupaciones_profesionales WHERE profesional_id = 104 AND inicio >= '2099-07-14 00:00-03' AND inicio < '2099-07-15 00:00-03'");
    $bajaGano = in_array('baja:ok', $res1, true)
        && in_array('alta-para-baja:invalido:Seleccioná profesionales activas.', $res1, true)
        && !$activa104 && $ocups104 === 0;
    $altaGano = in_array('alta:ok', $res1, true)
        && in_array('baja-profesional:http409', $res1, true)
        && $activa104 && $ocups104 === 1;
    verificar($bajaGano xor $altaGano, 'Carrera baja profesional vs alta turno inconsistente: '.implode(', ', $res1));
    $ganadores1[] = $bajaGano ? 'baja' : 'alta';
    if (!$activa104) {
        $perfilesRepo->cambiarEstado('104', true, '101');
    } else {
        $turnoId104 = $interna->consultar('2099-07-14')['turnos'][0]['id'];
        $interna->cancelar($turnoId104, '101', null, 1);
    }
}
verificar(count(array_unique($ganadores1)) === 2, 'Debían ejercitarse ambos desenlaces de baja vs alta: '.implode(', ', $ganadores1));
fwrite(STDOUT, "Concurrencia 1/7 OK: baja de profesional vs. alta de turno (ambos sentidos verificados).\n");

// =========================================================================
// 2. Cambio de horarios vs. confirmación pública (ambos sentidos)
// =========================================================================
$ganadores2 = [];
foreach ([
    ['2099-07-15', [['guardar-sin-franjas', null], ['confirmar-publica', '101|101|2099-07-15 10:10:00 America/Argentina/Mendoza']]],
    ['2099-08-05', [['confirmar-publica', '101|101|2099-08-05 10:10:00 America/Argentina/Mendoza'], ['guardar-sin-franjas', null]]],
] as [$fecha2, $par]) {
    $rev101 = (int) $conexion->fetchOne('SELECT horarios_revision FROM profesionales WHERE id = 101');
    $tareas2 = array_map(static fn (array $t): array => $t[0] === 'guardar-sin-franjas' ? [$t[0], "101:$rev101"] : $t, $par);
    $res2 = competir($conexion, $socket, "SELECT id FROM recursos WHERE codigo = 'ESPACIO_1' FOR UPDATE", $tareas2, escalonar: true);
    $franjas101 = (int) $conexion->fetchOne('SELECT count(*) FROM horarios_profesionales WHERE profesional_id = 101');
    $reservasDia = (int) $conexion->fetchOne(
        'SELECT count(*) FROM ocupaciones_profesionales WHERE profesional_id = 101 AND inicio >= ?::timestamptz AND inicio < (?::timestamptz + interval \'1 day\')',
        ["$fecha2 00:00-03", "$fecha2 00:00-03"],
    );
    $horarioGano = in_array('horario:ok', $res2, true)
        && in_array('confirmar-publica:no_disponible:limpio', $res2, true)
        && $franjas101 === 0 && $reservasDia === 0;
    $reservaGano = in_array('reserva:ok', $res2, true)
        && in_array('guardar-sin-franjas:no_disponible:limpio', $res2, true)
        && $franjas101 === 1 && $reservasDia === 1;
    verificar($horarioGano xor $reservaGano, 'Carrera horarios vs reserva pública inconsistente: '.implode(', ', $res2));
    $ganadores2[] = $horarioGano ? 'horario' : 'reserva';
    if ($horarioGano) {
        // Restaurar la franja semanal de 101 para la segunda dirección.
        $horarios->guardar('101', [
            'por_franjas' => true,
            'revision' => (int) $conexion->fetchOne('SELECT horarios_revision FROM profesionales WHERE id = 101'),
            'franjas' => [['tipo' => 'semanal', 'dia_semana' => 3, 'vigente_desde' => '2099-01-01', 'hora_inicio' => '10:00', 'hora_fin' => '13:00']],
        ], '101');
    }
}
verificar(count(array_unique($ganadores2)) === 2, 'Debían ejercitarse ambos desenlaces de horarios vs reserva pública: '.implode(', ', $ganadores2));
fwrite(STDOUT, "Concurrencia 2/7 OK: cambio de horarios vs. confirmación pública (ambos sentidos verificados).\n");

// =========================================================================
// 3. Bloqueo personal vs. alta de turno interno (ambos sentidos)
// =========================================================================
$ganadores3 = [];
foreach ([
    ['2099-07-16', [['agregar-bloqueo', '104|2099-07-16'], ['alta-en-bloqueo', '104|2099-07-16']]],
    ['2099-07-17', [['alta-en-bloqueo', '104|2099-07-17'], ['agregar-bloqueo', '104|2099-07-17']]],
] as [$fecha3, $par]) {
    $res3 = competir($conexion, $socket, 'SELECT id FROM recursos WHERE id = 102 FOR UPDATE', $par, escalonar: true);
    $bloqueosDia = (int) $conexion->fetchOne(
        'SELECT count(*) FROM bloqueos WHERE profesional_id = 104 AND inicio >= ?::timestamptz AND inicio < (?::timestamptz + interval \'1 day\')',
        ["$fecha3 00:00-03", "$fecha3 00:00-03"],
    );
    $turnosDia = (int) $conexion->fetchOne(
        'SELECT count(*) FROM ocupaciones_profesionales WHERE profesional_id = 104 AND inicio >= ?::timestamptz AND inicio < (?::timestamptz + interval \'1 day\')',
        ["$fecha3 00:00-03", "$fecha3 00:00-03"],
    );
    $bloqueoGano = in_array('bloqueo:ok', $res3, true)
        && in_array('alta-en-bloqueo:no_disponible:limpio', $res3, true)
        && $bloqueosDia === 1 && $turnosDia === 0;
    $altaBloqGano = in_array('alta:ok', $res3, true)
        && in_array('agregar-bloqueo:no_disponible:limpio', $res3, true)
        && $bloqueosDia === 0 && $turnosDia === 1;
    verificar($bloqueoGano xor $altaBloqGano, 'Carrera bloqueo vs alta turno inconsistente: '.implode(', ', $res3));
    $ganadores3[] = $bloqueoGano ? 'bloqueo' : 'alta';
}
verificar(count(array_unique($ganadores3)) === 2, 'Debían ejercitarse ambos desenlaces de bloqueo vs alta turno: '.implode(', ', $ganadores3));
fwrite(STDOUT, "Concurrencia 3/7 OK: bloqueo personal vs. alta de turno interno (ambos sentidos verificados).\n");

// =========================================================================
// 4. Edición de preparación posterior vs. reserva pública sobre ESPACIO_1 (ambos sentidos)
// =========================================================================
$ganadores4 = [];
foreach ([
    ['2099-07-22', true],
    ['2099-08-12', false],
] as [$fecha4, $prepPrimero]) {
    $turnoPrepId = $interna->cargar([
        'servicio' => '101', 'espacio' => $espacio1Id, 'profesionales' => ['104'],
        'inicio' => $fecha4.'T09:00', 'duracion' => 40, 'cliente' => 'Cliente prep',
    ], '101');
    $prepId = $interna->consultar($fecha4)['preparaciones'][0]['id'];
    $tareaPrep = ['editar-preparacion', "$prepId|{$fecha4}T09:40|{$fecha4}T10:15"];
    $tareaReserva = ['confirmar-publica', "102|102|$fecha4 10:10:00 America/Argentina/Mendoza"];
    $res4 = competir(
        $conexion,
        $socket,
        "SELECT id FROM recursos WHERE codigo = 'ESPACIO_1' FOR UPDATE",
        $prepPrimero ? [$tareaPrep, $tareaReserva] : [$tareaReserva, $tareaPrep],
        escalonar: true,
    );
    $prepActual = $interna->consultar($fecha4)['preparaciones'][0];
    $eventosPrep = (int) $conexion->fetchOne("SELECT count(*) FROM eventos_turnos_administrativos WHERE turno_id = ? AND tipo = 'PREP_EDITADA'", [$turnoPrepId]);
    $reservasDia = (int) $conexion->fetchOne(
        'SELECT count(*) FROM reservas WHERE inicio >= ?::timestamptz AND inicio < (?::timestamptz + interval \'1 day\')',
        ["$fecha4 00:00-03", "$fecha4 00:00-03"],
    );
    $prepGano = in_array('prep:ok', $res4, true)
        && in_array('confirmar-publica:no_disponible:limpio', $res4, true)
        && $prepActual['revision'] === 2
        && new DateTimeImmutable($prepActual['fin']) == new DateTimeImmutable("$fecha4 10:15 America/Argentina/Mendoza")
        && $eventosPrep === 1 && $reservasDia === 0;
    $reservaPrepGano = in_array('reserva:ok', $res4, true)
        && in_array('editar-preparacion:no_disponible:limpio', $res4, true)
        && $prepActual['revision'] === 1
        && new DateTimeImmutable($prepActual['fin']) == new DateTimeImmutable("$fecha4 09:50 America/Argentina/Mendoza")
        && $eventosPrep === 0 && $reservasDia === 1;
    verificar($prepGano xor $reservaPrepGano, 'Carrera preparación vs reserva pública inconsistente: '.implode(', ', $res4));
    $ganadores4[] = $prepGano ? 'prep' : 'reserva';
}
verificar(count(array_unique($ganadores4)) === 2, 'Debían ejercitarse ambos desenlaces de preparación vs reserva pública: '.implode(', ', $ganadores4));
fwrite(STDOUT, "Concurrencia 4/7 OK: edición de preparación vs. reserva pública (ambos sentidos verificados).\n");

// =========================================================================
// 5. Dos altas internas en espacios distintos con equipo en orden invertido
// =========================================================================
$res5 = competir($conexion, $socket, 'SELECT id FROM profesionales WHERE id = 104 FOR UPDATE', [
    ['alta-equipo', '102|104,105|2099-07-23T10:00'],
    ['alta-equipo', '103|105,104|2099-07-23T10:00'],
]);
sort($res5);
verificar(
    $res5 === ['alta-equipo:no_disponible:limpio', 'equipo:ok'],
    'Dos altas en salas distintas con mismo equipo deben serializar sin 23P01 ni deadlock: '.implode(', ', $res5),
);
$ocups23 = (int) $conexion->fetchOne("SELECT count(*) FROM ocupaciones_profesionales WHERE inicio >= '2099-07-23 00:00-03' AND inicio < '2099-07-24 00:00-03'");
verificar($ocups23 === 2, 'Solo debe persistir el equipo ganador (2 ocupaciones profesionales).');
fwrite(STDOUT, "Concurrencia 5/7 OK: equipos en orden invertido en salas distintas sin deadlock ni 23P01.\n");

// =========================================================================
// 6. Reserva pública vs. turno interno vinculado a la MISMA ficha de cliente (sin AB-BA deadlock)
// =========================================================================
$res6 = competir($conexion, $socket, "SELECT id FROM recursos WHERE codigo = 'ESPACIO_1' FOR UPDATE", [
    ['confirmar-publica', '102|101|2099-07-29 10:10:00 America/Argentina/Mendoza'],
    ['alta-con-cliente', "$espacio1Id|104|101|2099-07-29T10:00"],
]);
$pub6Gano = in_array('reserva:ok', $res6, true) && in_array('alta-con-cliente:no_disponible:limpio', $res6, true);
$int6Gano = in_array('interna:ok', $res6, true) && in_array('confirmar-publica:no_disponible:limpio', $res6, true);
verificar($pub6Gano xor $int6Gano, 'Carrera reserva pública vs turno interno con misma ficha de cliente falló: '.implode(', ', $res6));
fwrite(STDOUT, "Concurrencia 6/7 OK: reserva pública vs. turno interno con mismo cliente sin deadlock (".implode(' | ', $res6).").\n");

// =========================================================================
// 7. Reserva pública en ESPACIO_1 vs. turno interno en SALA_2 con la MISMA profesional (102)
// =========================================================================
$res7 = competir($conexion, $socket, 'SELECT id FROM profesionales WHERE id = 102 FOR UPDATE', [
    ['confirmar-publica', '102|102|2099-07-29 11:10:00 America/Argentina/Mendoza'],
    ['alta-con-cliente', '102|102|101|2099-07-29T11:10'],
]);
$pub7Gano = in_array('reserva:ok', $res7, true) && in_array('alta-con-cliente:no_disponible:limpio', $res7, true);
$int7Gano = in_array('interna:ok', $res7, true) && in_array('confirmar-publica:no_disponible:limpio', $res7, true);
verificar($pub7Gano xor $int7Gano, 'Carrera misma profesional en salas distintas (pública vs interna) falló: '.implode(', ', $res7));
fwrite(STDOUT, "Concurrencia 7/7 OK: reserva pública y turno interno en salas distintas con misma profesional sin 23P01 (".implode(' | ', $res7).").\n");
