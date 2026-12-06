<?php

declare(strict_types=1);

// Pruebas de tickets internos (profesional -> admin, admin -> admin_server / desarrollador)
// y publicación resiliente a GitHub Issues contra PostgreSQL real.
// Ejecutar con tests/tickets-postgresql.sh.

use App\Administracion\ClienteCurlGitHub;
use App\Administracion\PublicadorIssuesGitHub;
use App\Administracion\TicketsInternos;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require getenv('ZENLI_TEST_AUTOLOAD') ?: __DIR__.'/../vendor/autoload.php';

$socket = $argv[1] ?? '';
if (!preg_match('~\A/tmp/zenli-agenda-pg\.[A-Za-z0-9]+\z~', $socket)
    || !is_file($socket.'/datos/PG_VERSION') || !file_exists($socket.'/.s.PGSQL.5432')) {
    throw new RuntimeException('Ejecutá la prueba con tests/tickets-postgresql.sh.');
}

function verificar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

final class PublicadorGitHubFalso implements PublicadorIssuesGitHub
{
    public bool $configurado = true;
    public ?string $fallarCon = null;
    public int $siguienteNumero = 41;
    /** @var list<array{titulo: string, cuerpo: string, etiquetas: list<string>}> */
    public array $llamadas = [];

    public function estaConfigurado(): bool
    {
        return $this->configurado;
    }

    public function crearIssue(string $titulo, string $cuerpo, array $etiquetas): array
    {
        $this->llamadas[] = [
            'titulo' => $titulo,
            'cuerpo' => $cuerpo,
            'etiquetas' => $etiquetas,
        ];
        if ($this->fallarCon !== null) {
            throw new RuntimeException($this->fallarCon);
        }
        $numero = $this->siguienteNumero++;

        return [
            'numero' => $numero,
            'url' => 'https://github.com/gerMdz/agenda_zenli/issues/'.$numero,
        ];
    }
}

// Validación de formato de configuración del cliente cURL real.
verificar((new ClienteCurlGitHub('', ''))->estaConfigurado() === false, 'Sin repo ni token GitHub no está configurado.');
verificar((new ClienteCurlGitHub('repo-invalido', 'token'))->estaConfigurado() === false, 'Un repositorio sin formato owner/repo no se considera válido.');
verificar((new ClienteCurlGitHub('gerMdz/agenda_zenli', 'github_pat_ejemplo'))->estaConfigurado() === true, 'Con owner/repo y token GitHub figura configurado.');

$kernel = new Kernel('prod', false);
$kernel->boot();

/** @var EntityManagerInterface $entidades */
$entidades = $kernel->getContainer()->get('doctrine.orm.entity_manager');
$conexion = $entidades->getConnection();
$hash = password_hash('Clave Tickets 123', PASSWORD_BCRYPT, ['cost' => 10]);

$adminId = (string) $conexion->fetchOne(
    "INSERT INTO usuarios (email, password_hash, roles) VALUES ('admin.tickets@zenli.test', ?, '[\"ROLE_ADMIN\"]') RETURNING id::text",
    [$hash],
);
$proAId = (string) $conexion->fetchOne(
    "INSERT INTO usuarios (email, password_hash, roles) VALUES ('proa.tickets@zenli.test', ?, '[]') RETURNING id::text",
    [$hash],
);
$proAPerfil = (string) $conexion->fetchOne(
    "INSERT INTO profesionales (usuario_id, nombre, activa) VALUES (?, 'Nataly Test', true) RETURNING id::text",
    [$proAId],
);
$proBId = (string) $conexion->fetchOne(
    "INSERT INTO usuarios (email, password_hash, roles) VALUES ('prob.tickets@zenli.test', ?, '[]') RETURNING id::text",
    [$hash],
);
$proBPerfil = (string) $conexion->fetchOne(
    "INSERT INTO profesionales (usuario_id, nombre, activa) VALUES (?, 'Micaela Test', true) RETURNING id::text",
    [$proBId],
);

$admin = ['id' => $adminId, 'email' => 'admin.tickets@zenli.test', 'admin' => true, 'profesional_id' => null];
$proA = ['id' => $proAId, 'email' => 'proa.tickets@zenli.test', 'admin' => false, 'profesional_id' => $proAPerfil];
$proB = ['id' => $proBId, 'email' => 'prob.tickets@zenli.test', 'admin' => false, 'profesional_id' => $proBPerfil];

$github = new PublicadorGitHubFalso();
$servicio = new TicketsInternos($entidades, $github);

// 1. Flujo profesional -> admin (100% interno, jamás sale a GitHub).
$creadoEquipo = $servicio->crear([
    'tipo' => 'pedido',
    'destino' => 'admin',
    'asunto' => 'Necesitamos reponer aceites neutros',
    'descripcion' => 'Para el jueves nos queda menos de medio frasco en la sala principal.',
], $proA);

$idEquipo = (int) $creadoEquipo['ticket']['id'];
verificar($idEquipo > 0 && $creadoEquipo['ticket']['estado'] === 'abierto', 'La profesional crea un pedido interno abierto.');
verificar(!array_key_exists('github', $creadoEquipo['ticket']), 'La respuesta para profesional no expone metadatos técnicos de GitHub.');
verificar(count($github->llamadas) === 0, 'Un ticket profesional -> admin nunca se envía a GitHub.');

// Profesional no puede enviar a admin_server ni desarrollador.
$rechazadoTecnico = false;
try {
    $servicio->crear([
        'tipo' => 'reclamo',
        'destino' => 'admin_server',
        'asunto' => 'Intento no autorizado',
        'descripcion' => 'No debería poder enviarse a servidor.',
    ], $proA);
} catch (HttpExceptionInterface $e) {
    $rechazadoTecnico = $e->getStatusCode() === 403;
}
verificar($rechazadoTecnico, 'Una profesional sin administración recibe 403 si intenta crear ticket técnico.');

// Privacidad entre profesionales.
$listadoB = $servicio->listar($proB);
verificar($listadoB['tickets'] === [], 'Otra profesional no ve tickets ajenos.');
$rechazadoAjeno = false;
try {
    $servicio->detalle($idEquipo, $proB);
} catch (HttpExceptionInterface $e) {
    $rechazadoAjeno = $e->getStatusCode() === 403;
}
verificar($rechazadoAjeno, 'Otra profesional recibe 403 al consultar un ticket ajeno.');

// Administración lista, responde, cambia estado y NO puede publicar tickets del equipo en GitHub.
$listadoAdminEquipo = $servicio->listar($admin, 'admin', 'activos');
verificar(count($listadoAdminEquipo['tickets']) === 1 && $listadoAdminEquipo['tickets'][0]['id'] === $idEquipo, 'Administración ve el pedido del equipo.');
$conRespuesta = $servicio->responder($idEquipo, ['texto' => 'Listo, ya lo encargamos para mañana.'], $admin);
verificar(count($conRespuesta['respuestas']) === 1, 'Administración responde al pedido del equipo.');
$enCurso = $servicio->cambiarEstado($idEquipo, 'en_curso', $admin);
verificar($enCurso['ticket']['estado'] === 'en_curso' && $enCurso['ticket']['resuelto_en'] === null, 'Estado en_curso no marca fecha de resolución.');
$cerrado = $servicio->cambiarEstado($idEquipo, 'cerrado', $admin);
verificar($cerrado['ticket']['estado'] === 'cerrado' && $cerrado['ticket']['resuelto_en'] !== null, 'Estado cerrado registra resuelto_en.');

$rechazaRespuestaCerrado = false;
try {
    $servicio->responder($idEquipo, ['texto' => 'Intento responder cerrado'], $proA);
} catch (InvalidArgumentException) {
    $rechazaRespuestaCerrado = true;
}
verificar($rechazaRespuestaCerrado, 'La profesional no puede responder un ticket ya cerrado.');

$rechazaGhEquipo = false;
try {
    $servicio->publicarEnGitHub($idEquipo, $admin);
} catch (InvalidArgumentException) {
    $rechazaGhEquipo = true;
}
verificar($rechazaGhEquipo, 'Un ticket interno del equipo jamás puede publicarse en GitHub.');

// 2. Flujo admin -> admin_server (publicación automática en GitHub con etiqueta servidor y sin correos).
$creadoServidor = $servicio->crear([
    'tipo' => 'reclamo',
    'destino' => 'admin_server',
    'asunto' => 'Certificado TLS próximo a vencer',
    'descripcion' => 'Revisar la renovación automática en el VPS antes del viernes.',
], $admin);

$idServidor = (int) $creadoServidor['ticket']['id'];
verificar($creadoServidor['ticket']['github']['estado'] === 'publicado', 'Ticket a admin_server se publica automáticamente en GitHub.');
verificar($creadoServidor['ticket']['github']['issue_numero'] === 41, 'Se guarda el número de issue devuelto por GitHub.');
verificar(count($github->llamadas) === 1, 'Se realizó exactamente una llamada a GitHub.');
verificar($github->llamadas[0]['titulo'] === '[Servidor] Certificado TLS próximo a vencer', 'Título de issue lleva prefijo [Servidor].');
verificar($github->llamadas[0]['etiquetas'] === ['origen:panel', 'servidor', 'reclamo'], 'Etiquetas de admin_server correctas.');
verificar(!str_contains($github->llamadas[0]['cuerpo'], 'admin.tickets@zenli.test'), 'La issue de GitHub no filtra correos electrónicos.');

// Idempotencia: reintentar sobre una issue ya publicada devuelve 409 y no duplica.
$rechazaDuplicado = false;
try {
    $servicio->publicarEnGitHub($idServidor, $admin);
} catch (HttpExceptionInterface $e) {
    $rechazaDuplicado = $e->getStatusCode() === 409;
}
verificar($rechazaDuplicado && count($github->llamadas) === 1, 'No permite duplicar una issue ya publicada en GitHub.');

// 3. Flujo admin -> desarrollador (publicación automática con etiqueta desarrollo).
$creadoDev = $servicio->crear([
    'tipo' => 'pedido',
    'destino' => 'desarrollador',
    'asunto' => 'Exportar resumen mensual a CSV',
    'descripcion' => 'Nos serviría un botón adicional en el resumen operativo.',
], $admin);

verificar($creadoDev['ticket']['github']['estado'] === 'publicado' && $creadoDev['ticket']['github']['issue_numero'] === 42, 'Ticket a desarrollador se publica en GitHub.');
verificar($github->llamadas[1]['titulo'] === '[Desarrollo] Exportar resumen mensual a CSV', 'Título de issue lleva prefijo [Desarrollo].');
verificar($github->llamadas[1]['etiquetas'] === ['origen:panel', 'desarrollo', 'pedido'], 'Etiquetas de desarrollador correctas.');

// 4. Resiliencia ante falla de red de GitHub + reintento posterior exitoso.
$github->fallarCon = 'GitHub rechazó la publicación con HTTP 503.';
$creadoFallido = $servicio->crear([
    'tipo' => 'ticket',
    'destino' => 'admin_server',
    'asunto' => 'Revisar espacio en disco de backups',
    'descripcion' => 'Verificar cuánto espacio queda libre en /var/backups.',
], $admin);

$idFallido = (int) $creadoFallido['ticket']['id'];
verificar($idFallido > 0 && $creadoFallido['ticket']['github']['estado'] === 'error', 'Aunque GitHub falle, el ticket se guarda en PostgreSQL con estado error.');
verificar(str_contains((string) $creadoFallido['ticket']['github']['ultimo_error'], '503'), 'Se registra el motivo resumido del error.');

$github->fallarCon = null;
$reintentado = $servicio->publicarEnGitHub($idFallido, $admin);
verificar($reintentado['ticket']['github']['estado'] === 'publicado' && $reintentado['ticket']['github']['issue_numero'] === 43, 'El reintento manual publica la issue y limpia el error.');
verificar($reintentado['ticket']['github']['ultimo_error'] === null, 'Tras publicar correctamente, ultimo_error queda vacío.');

// 5. Sin configuración de GitHub en entorno local: guarda en estado pendiente sin romper.
$github->configurado = false;
$creadoLocal = $servicio->crear([
    'tipo' => 'pedido',
    'destino' => 'desarrollador',
    'asunto' => 'Prueba en entorno local sin token',
    'descripcion' => 'Debe guardarse pendiente sin intentar salir a internet.',
], $admin);
verificar($creadoLocal['ticket']['github']['estado'] === 'pendiente', 'Sin token configurado, el ticket técnico queda en estado pendiente.');

$kernel->shutdown();
fwrite(STDOUT, "Tickets internos (3 flujos, permisos, privacidad e integración GitHub Issues) verificados.\n");
