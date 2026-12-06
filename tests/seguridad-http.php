<?php

declare(strict_types=1);

// Seguridad de la administración a través del kernel real (firewall, access_control, sesión y CSRF).
// Ejecutar con tests/seguridad-http.sh.

use App\Kernel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

require getenv('ZENLI_TEST_AUTOLOAD') ?: __DIR__.'/../vendor/autoload.php';

$sesiones = getenv('ZENLI_SESIONES');
if (!is_string($sesiones) || !is_dir($sesiones) || getenv('APP_ENV') !== 'prod') {
    throw new RuntimeException('Ejecutá la prueba con tests/seguridad-http.sh.');
}

function verificar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

final class Cliente
{
    public array $cookies = [];
    public string $csrf = '';
    public ?Response $ultima = null;

    public function __construct(private readonly Kernel $kernel, public readonly string $ip)
    {
    }

    /** @return array{0: int, 1: mixed} */
    public function pedir(string $metodo, string $ruta, ?array $cuerpo = null, bool $conCsrf = true, ?string $csrf = null): array
    {
        $servidor = ['REMOTE_ADDR' => $this->ip, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($conCsrf) {
            $servidor['HTTP_X_ZENLI_CSRF'] = $csrf ?? $this->csrf;
        }
        $peticion = Request::create($ruta, $metodo, [], $this->cookies, [], $servidor, $cuerpo === null ? null : json_encode($cuerpo));
        $respuesta = $this->kernel->handle($peticion);
        foreach ($respuesta->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }
        $this->kernel->terminate($peticion, $respuesta);
        $this->ultima = $respuesta;
        $datos = json_decode((string) $respuesta->getContent(), true);
        if (is_array($datos) && is_string($datos['csrf'] ?? null)) {
            $this->csrf = $datos['csrf'];
        }

        return [$respuesta->getStatusCode(), $datos];
    }

    public function ingresar(string $email, string $clave): int
    {
        if ($this->csrf === '') {
            $this->pedir('GET', '/api/admin/sesion');
        }

        return $this->pedir('POST', '/api/admin/sesion', ['email' => $email, 'clave' => $clave])[0];
    }
}

$kernel = new Kernel('prod', false);
$kernel->boot();
$conexion = $kernel->getContainer()->get('doctrine')->getConnection();
$clave = 'Clave de prueba segura 1';
$hash = password_hash($clave, PASSWORD_BCRYPT, ['cost' => 12]);
$ids = $conexion->fetchFirstColumn(
    "INSERT INTO usuarios (email, password_hash, roles) VALUES ('admin@zenli.test', ?, '[\"ROLE_ADMIN\"]'), ('otra@zenli.test', ?, '[\"ROLE_ADMIN\"]'), ('pro@zenli.test', ?, '[]') RETURNING id::text",
    [$hash, $hash, $hash],
);
[$adminId, $otraId, $proId] = $ids;
$perfilPro = (string) $conexion->fetchOne("INSERT INTO profesionales (usuario_id, nombre) VALUES (?, 'Profesional de prueba') RETURNING id", [$proId]);
$eventos = static fn (string $tipo, ?string $usuario = null): int => (int) $conexion->fetchOne(
    'SELECT count(*) FROM eventos_acceso WHERE tipo = ? AND (?::bigint IS NULL OR usuario_id = ?::bigint)', [$tipo, $usuario, $usuario],
);

// Ingreso, CSRF del ingreso y regeneración de la sesión.
$anonima = new Cliente($kernel, '203.0.113.10');
[$estado, $datos] = $anonima->pedir('GET', '/api/admin/sesion');
verificar($estado === 200 && $datos['usuario'] === null && strlen($datos['csrf']) > 20, 'La sesión anónima debe entregar un token CSRF.');
$rutaPasskey = '/api/admin/sesion/clave-acceso';
verificar($anonima->pedir('POST', $rutaPasskey.'/opciones', [], false)[0] === 403, 'El desafío WebAuthn exige CSRF.');
verificar($anonima->pedir('POST', $rutaPasskey, [], false)[0] === 403, 'El ingreso WebAuthn exige CSRF.');
verificar($anonima->pedir('POST', $rutaPasskey, [])[0] === 401, 'WebAuthn exige un desafío vigente.');
[$estado, $opciones] = $anonima->pedir('POST', $rutaPasskey.'/opciones', []);
verificar($estado === 200 && $opciones['userVerification'] === 'required' && strlen($opciones['challenge']) >= 43, 'WebAuthn exige verificar a la usuaria.');
verificar($anonima->pedir('POST', $rutaPasskey, ['id' => 'falsa'])[0] === 401, 'WebAuthn rechaza una respuesta incompleta.');

[$estado, $datos] = $anonima->pedir('POST', '/api/admin/sesion', ['email' => 'admin@zenli.test', 'clave' => $clave], false);
verificar($estado === 403 && $datos['error'] === 'La sesión del formulario venció. Recargá la página.', 'El ingreso exige CSRF y responde en JSON.');
verificar($anonima->pedir('POST', '/api/admin/sesion', ['email' => 'admin@zenli.test', 'clave' => $clave], true, 'incorrecto')[0] === 403, 'El ingreso exige un CSRF válido.');
[$estado, $datos] = $anonima->pedir('POST', '/api/admin/sesion', ['email' => 'admin@zenli.test', 'clave' => 'otra clave']);
verificar($estado === 401 && $datos['error'] === 'Correo o contraseña incorrectos.', 'Una contraseña incorrecta responde 401.');
verificar($anonima->pedir('POST', '/api/admin/sesion', ['email' => 'nadie@zenli.test', 'clave' => $clave])[1]['error'] === 'Correo o contraseña incorrectos.', 'Un correo inexistente responde igual.');
$admin = new Cliente($kernel, '203.0.113.11');
$admin->pedir('GET', '/api/admin/sesion');
$sesionAnterior = $admin->cookies;
$csrfAnterior = $admin->csrf;
[$estado, $datos] = $admin->pedir('POST', '/api/admin/sesion', ['email' => ' ADMIN@zenli.test ', 'clave' => $clave]);
verificar($estado === 200 && $datos['usuario'] === ['id' => $adminId, 'email' => 'admin@zenli.test', 'admin' => true, 'profesional_id' => null], 'La administradora ingresa con el correo normalizado.');
verificar($admin->cookies !== $sesionAnterior && $admin->csrf !== $csrfAnterior, 'Ingresar regenera la sesión y el token CSRF.');
$cookie = array_values(array_filter($admin->ultima->headers->getCookies(), static fn ($c) => $c->getName() === session_name()))[0] ?? null;
verificar($cookie !== null && $cookie->isHttpOnly() && $cookie->isSecure() && $cookie->getSameSite() === 'lax' && $cookie->getExpiresTime() === 0, 'La cookie de sesión es HttpOnly, Secure, SameSite=Lax y de navegador.');
verificar(str_starts_with((string) $conexion->fetchOne('SELECT password_hash FROM usuarios WHERE id = ?', [$adminId]), '$argon2id$'), 'El ingreso convierte el hash bcrypt a Argon2id.');
verificar($admin->pedir('GET', '/api/admin/agenda/configuracion')[0] === 200, 'La conversión del hash no cierra la sesión recién abierta.');
verificar($admin->pedir('PATCH', '/api/admin/portada/modo', ['solo_imagen' => false], true, $csrfAnterior)[0] === 403, 'El token anterior al ingreso deja de valer.');
verificar($admin->pedir('PATCH', '/api/admin/portada/modo', ['solo_imagen' => false])[0] === 200, 'El token nuevo permite escribir.');
verificar($conexion->fetchOne("SELECT host(ip) FROM eventos_acceso WHERE tipo = 'INGRESO' AND usuario_id = ?", [$adminId]) === '203.0.113.11', 'El ingreso queda auditado con la IP.');
fwrite(STDOUT, "Ingreso, CSRF y regeneración de sesión verificados.\n");

// Permisos de cada ruta: sin sesión, profesional, administradora y escrituras sin CSRF.
$profesional = new Cliente($kernel, '203.0.113.12');
verificar($profesional->ingresar('pro@zenli.test', $clave) === 200, 'La profesional ingresa.');
$agenda = [
    'GET /api/admin/claves-acceso', 'POST /api/admin/claves-acceso', 'POST /api/admin/claves-acceso/opciones', 'DELETE /api/admin/claves-acceso/{id}',
    'GET /api/admin/agenda', 'POST /api/admin/agenda/turnos', 'PUT /api/admin/agenda/turnos/{id}', 'DELETE /api/admin/agenda/turnos/{id}',
    'POST /api/admin/agenda/turnos/buscar', 'PUT /api/admin/agenda/turnos/{id}/asistencia',
    'GET /api/admin/agenda/turnos/horario-habitual', 'GET /api/admin/agenda/turnos/disponibilidad',
    'PUT /api/admin/agenda/preparaciones/{id}', 'DELETE /api/admin/agenda/preparaciones/{id}',
    'GET /api/admin/agenda/clientes', 'POST /api/admin/agenda/clientes',
    'GET /api/admin/agenda/clientes/{id}', 'PUT /api/admin/agenda/clientes/{id}', 'DELETE /api/admin/agenda/clientes/{id}',
    'POST /api/admin/agenda/clientes/buscar', 'POST /api/admin/agenda/clientes/{id}/reactivar', 'POST /api/admin/agenda/clientes/{id}/observaciones',
    'GET /api/admin/agenda/resumen',
    'GET /api/admin/agenda/mensajes', 'POST /api/admin/agenda/mensajes',
    'GET /api/admin/agenda/tickets', 'POST /api/admin/agenda/tickets',
    'GET /api/admin/agenda/tickets/{id}', 'POST /api/admin/agenda/tickets/{id}/respuestas',
];
$revisadas = 0;
$agendaRevisadas = [];
foreach ($kernel->getContainer()->get('router')->getRouteCollection() as $ruta) {
    $plantilla = $ruta->getPath();
    if (!str_starts_with($plantilla, '/api/admin') || str_starts_with($plantilla, '/api/admin/sesion')) {
        continue;
    }
    $idRuta = $plantilla === '/api/admin/claves-acceso/{id}' ? str_repeat('a', 64) : '999999';
    $url = strtr($plantilla, ['{id}' => $idRuta, '{claveId}' => str_repeat('a', 64), '{version}' => str_repeat('a', 64), '{fecha}' => '2099-06-18', '{seccion}' => 'hero']);
    foreach ($ruta->getMethods() as $metodo) {
        $clave_ruta = "$metodo $plantilla";
        $esAgenda = in_array($clave_ruta, $agenda, true);
        $anonimo = $anonima->pedir($metodo, $url)[0];
        verificar($anonimo === 401, "Sin sesión, $clave_ruta debe responder 401 y respondió $anonimo.");
        $deProfesional = $profesional->pedir($metodo, $url)[0];
        verificar($esAgenda ? !in_array($deProfesional, [401, 403], true) : $deProfesional === 403, "Para una profesional, $clave_ruta respondió $deProfesional.");
        if (!in_array($metodo, ['GET', 'HEAD'], true)) {
            [$sinToken, $error] = $admin->pedir($metodo, $url, null, false);
            verificar($sinToken === 403 && ($error['error'] ?? null) === 'La sesión del formulario venció. Recargá la página.', "Sin CSRF, $clave_ruta debe responder 403 y respondió $sinToken.");
        }
        $deAdmin = $admin->pedir($metodo, $url)[0];
        verificar(!in_array($deAdmin, [401, 403], true), "Para administración, $clave_ruta respondió $deAdmin.");
        $revisadas++;
        if ($esAgenda) {
            $agendaRevisadas[] = $clave_ruta;
        }
    }
}
sort($agenda);
sort($agendaRevisadas);
verificar($revisadas > 45 && $agendaRevisadas === $agenda, "La matriz debe cubrir todas las rutas ($revisadas revisadas).");
fwrite(STDOUT, "Permisos verificados en $revisadas combinaciones de ruta y método.\n");

$rutaFeriado = '/api/admin/agenda/feriados/2099-06-18';
$agendaFeriado = '/api/admin/agenda?fecha=2099-06-18';
verificar($admin->pedir('PUT', $rutaFeriado, ['activo' => true])[0] === 200, 'Administración marca el feriado.');
verificar($profesional->pedir('GET', $agendaFeriado)[1]['feriados'] === ['2099-06-18'], 'La profesional ve el feriado en su agenda.');
verificar($admin->pedir('PUT', $rutaFeriado, ['activo' => false])[0] === 200, 'Administración quita el feriado.');
verificar($profesional->pedir('GET', $agendaFeriado)[1]['feriados'] === [], 'La agenda deja de mostrar el feriado.');

// Demora creciente por cuenta y desbloqueo desde el panel y la consola.
$intentos = static fn (string $email): array => $conexion->fetchAssociative(
    "SELECT intentos, extract(epoch FROM bloqueado_hasta - statement_timestamp()) AS segundos FROM intentos_acceso_admin WHERE clave = encode(sha256(convert_to('cuenta:' || ?, 'UTF8')), 'hex')", [$email],
) ?: ['intentos' => 0, 'segundos' => null];
$atacante = new Cliente($kernel, '198.51.100.20');
for ($i = 1; $i <= 5; $i++) {
    verificar($atacante->ingresar('pro@zenli.test', 'clave equivocada') === 401, "El fallo $i responde 401.");
}
[$estado, $datos] = $atacante->pedir('POST', '/api/admin/sesion', ['email' => 'pro@zenli.test', 'clave' => $clave]);
$espera = (int) $atacante->ultima->headers->get('Retry-After');
verificar($estado === 429 && $espera > 0 && $espera <= 60 && $datos['error'] === 'Demasiados intentos. Probá nuevamente en 1 minuto.', 'El quinto fallo demora un minuto, aun con la contraseña correcta.');
verificar($intentos('pro@zenli.test')['intentos'] === 5, 'Durante la demora no se suman fallos.');
$perfiles = $admin->pedir('GET', '/api/admin/agenda/profesionales')[1]['profesionales'];
$perfil = array_values(array_filter($perfiles, static fn ($p) => $p['id'] === $perfilPro))[0];
verificar($perfil['usuario_id'] === $proId && is_string($perfil['demora_hasta']), 'El panel muestra la demora de la profesional.');
verificar($profesional->pedir('DELETE', "/api/admin/usuarios/$proId/bloqueo")[0] === 403, 'Una profesional no puede desbloquear cuentas.');
verificar($admin->pedir('DELETE', '/api/admin/usuarios/999999/bloqueo')[0] === 404, 'Desbloquear una cuenta inexistente responde 404.');
verificar($admin->pedir('DELETE', "/api/admin/usuarios/$proId/bloqueo")[0] === 200, 'La administración desbloquea la cuenta.');
verificar((int) $conexion->fetchOne("SELECT count(*) FROM eventos_acceso WHERE tipo = 'DESBLOQUEO' AND usuario_id = ? AND autor_id = ?", [$proId, $adminId]) === 1, 'El desbloqueo queda auditado con su autora.');
verificar($atacante->ingresar('pro@zenli.test', $clave) === 200, 'Tras el desbloqueo, la contraseña correcta ingresa.');
verificar($intentos('pro@zenli.test')['intentos'] === 0, 'Un ingreso correcto reinicia el contador.');
$atacante->pedir('DELETE', '/api/admin/sesion');
for ($i = 1; $i <= 5; $i++) {
    $atacante->ingresar('pro@zenli.test', 'clave equivocada');
}
$vencer = static fn (string $email) => $conexion->executeStatement(
    "UPDATE intentos_acceso_admin SET bloqueado_hasta = statement_timestamp() - interval '1 second' WHERE clave = encode(sha256(convert_to('cuenta:' || ?, 'UTF8')), 'hex')", [$email],
);
$vencer('pro@zenli.test');
verificar($atacante->ingresar('pro@zenli.test', 'clave equivocada') === 401, 'Vencida la demora, se puede volver a intentar.');
$estadoCuenta = $intentos('pro@zenli.test');
verificar($estadoCuenta['intentos'] === 6 && $estadoCuenta['segundos'] > 110 && $estadoCuenta['segundos'] <= 120, 'El sexto fallo duplica la demora a dos minutos.');
$conexion->executeStatement("UPDATE intentos_acceso_admin SET intentos = 40 WHERE clave = encode(sha256(convert_to('cuenta:pro@zenli.test', 'UTF8')), 'hex')");
$vencer('pro@zenli.test');
$atacante->ingresar('pro@zenli.test', 'clave equivocada');
$estadoCuenta = $intentos('pro@zenli.test');
verificar($estadoCuenta['segundos'] > 3590 && $estadoCuenta['segundos'] <= 3600, 'La demora no supera una hora.');
$consola = static function (string $email): int {
    exec(sprintf('php %s zenli:admin:desbloquear %s 2>&1', escapeshellarg(__DIR__.'/../bin/console'), escapeshellarg($email)), $salida, $codigo);

    return $codigo;
};
verificar($consola('pro@zenli.test') === 0 && $intentos('pro@zenli.test')['intentos'] === 0, 'La consola desbloquea la cuenta.');
verificar($consola('nadie@zenli.test') === 1, 'La consola informa una cuenta inexistente.');
verificar((int) $conexion->fetchOne("SELECT count(*) FROM eventos_acceso WHERE tipo = 'DESBLOQUEO' AND usuario_id = ? AND autor_id IS NULL", [$proId]) === 1, 'El desbloqueo por consola queda auditado sin autora.');
verificar($eventos('DEMORA', $proId) >= 1 && $eventos('FALLO', $proId) >= 11, 'Fallos y demoras quedan auditados.');
fwrite(STDOUT, "Demora creciente y desbloqueo verificados.\n");

// Demora por IP: muchos correos distintos desde el mismo origen.
$barrido = new Cliente($kernel, '192.0.2.50');
for ($i = 1; $i <= 20; $i++) {
    verificar($barrido->ingresar("inexistente$i@zenli.test", 'clave equivocada') === 401, 'Los correos inexistentes responden 401.');
}
verificar($barrido->ingresar('admin@zenli.test', $clave) === 429, 'Veinte fallos desde una IP demoran cualquier cuenta desde esa IP.');
verificar((new Cliente($kernel, '192.0.2.51'))->ingresar('admin@zenli.test', $clave) === 200, 'La demora por IP no afecta a otros orígenes.');
verificar((int) $conexion->fetchOne("SELECT count(*) FROM eventos_acceso WHERE tipo = 'FALLO' AND usuario_id IS NULL AND ip = '192.0.2.50'") === 20, 'Los fallos con correos inexistentes se auditan sin cuenta.');
fwrite(STDOUT, "Demora por IP verificada.\n");

// Cambios de la cuenta invalidan sus sesiones abiertas.
$otra = new Cliente($kernel, '203.0.113.13');
verificar($otra->ingresar('otra@zenli.test', $clave) === 200, 'La segunda administradora ingresa.');
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$otraId", ['activo' => true, 'clave' => 'Clave nueva y segura 2'])[0] === 200, 'Se cambia la contraseña de otra cuenta.');
verificar($otra->pedir('GET', '/api/admin/agenda/configuracion')[0] === 401, 'Cambiar la contraseña cierra las sesiones de esa cuenta.');
verificar($otra->ingresar('otra@zenli.test', 'Clave nueva y segura 2') === 200, 'La contraseña nueva ingresa.');
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$otraId", ['activo' => false, 'clave' => ''])[0] === 200, 'Se desactiva la cuenta.');
verificar($otra->pedir('GET', '/api/admin/agenda/configuracion')[0] === 401, 'Desactivar la cuenta cierra sus sesiones.');
verificar($otra->ingresar('otra@zenli.test', 'Clave nueva y segura 2') === 401, 'Una cuenta desactivada no ingresa.');
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$otraId", ['activo' => true, 'clave' => ''])[0] === 200, 'Se reactiva la cuenta.');
verificar($eventos('CLAVE_CAMBIADA', $otraId) === 1 && $eventos('CUENTA_DESACTIVADA', $otraId) === 1 && $eventos('CUENTA_ACTIVADA', $otraId) === 1, 'Los cambios de cuenta quedan auditados.');
verificar($profesional->pedir('GET', '/api/admin/agenda?fecha=2099-01-01')[0] === 200, 'La profesional sigue con su sesión.');
verificar($admin->pedir('PUT', "/api/admin/agenda/profesionales/$perfilPro/estado", ['activa' => false])[0] === 200, 'Se da de baja el perfil profesional.');
verificar($profesional->pedir('GET', '/api/admin/agenda?fecha=2099-01-01')[0] === 401, 'Dar de baja el perfil cierra la sesión de la profesional.');
$admin->pedir('PUT', "/api/admin/agenda/profesionales/$perfilPro/estado", ['activa' => true]);

// Cuenta de una profesional sin permisos de administración.
// Tras cerrarse una sesión se pide un token CSRF nuevo antes de volver a ingresar.
$ingresarPro = static function (string $clave) use ($profesional): int {
    $profesional->csrf = '';

    return $profesional->ingresar('pro@zenli.test', $clave);
};
$agendaPro = static fn (): int => $profesional->pedir('GET', '/api/admin/agenda?fecha=2099-01-01')[0];
$cuentaPro = static function () use ($admin, $perfilPro): array {
    $perfiles = $admin->pedir('GET', '/api/admin/agenda/profesionales')[1]['profesionales'];

    return array_values(array_filter($perfiles, static fn ($p) => $p['id'] === $perfilPro))[0];
};
verificar($ingresarPro($clave) === 200, 'La profesional ingresa con su contraseña.');
verificar($cuentaPro()['email'] === 'pro@zenli.test' && $cuentaPro()['cuenta_activa'] === true, 'El panel muestra el correo y el estado de la cuenta profesional.');
verificar($profesional->pedir('PATCH', "/api/admin/usuarios/$proId", ['activo' => true, 'clave' => 'Clave propia de prueba 9'])[0] === 403, 'Una profesional no puede editar cuentas.');
[$estado, $datos] = $admin->pedir('PATCH', "/api/admin/usuarios/$proId", ['activo' => true, 'clave' => 'corta']);
verificar($estado === 422 && $datos['error'] === 'La contraseña es muy corta: usá al menos 12 caracteres (faltan 7).', 'El aviso indica cuántos caracteres faltan.');
[$estado, $datos] = $admin->pedir('PATCH', "/api/admin/usuarios/$proId", ['activo' => true, 'clave' => str_repeat('ñ', 129)]);
verificar($estado === 422 && $datos['error'] === 'La contraseña es muy larga: usá como máximo 128 caracteres.', 'El aviso indica el máximo en caracteres.');
// 96 caracteres con tildes y eñes: supera los 72 bytes que admitía bcrypt.
$nuevaPro = str_repeat('Ñandú añejo ', 8);
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$proId", ['activo' => true, 'clave' => $nuevaPro])[0] === 200, 'Administración cambia la contraseña de la profesional.');
verificar($agendaPro() === 401, 'Cambiar la contraseña cierra la sesión de la profesional.');
verificar($ingresarPro($clave) === 401, 'La contraseña anterior deja de funcionar.');
verificar($ingresarPro($nuevaPro) === 200, 'La contraseña nueva ingresa.');
verificar(str_starts_with((string) $conexion->fetchOne('SELECT password_hash FROM usuarios WHERE id = ?', [$proId]), '$argon2id$'), 'El panel guarda la contraseña con Argon2id.');
verificar($ingresarPro(mb_strcut($nuevaPro, 0, 72, 'UTF-8')) === 401, 'La contraseña larga no se recorta a 72 bytes.');
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$proId", ['activo' => false, 'clave' => ''])[0] === 200, 'Administración desactiva la cuenta profesional.');
verificar($agendaPro() === 401, 'Desactivar la cuenta cierra la sesión de la profesional.');
verificar($ingresarPro($nuevaPro) === 401, 'Una cuenta profesional desactivada no ingresa.');
verificar($cuentaPro()['cuenta_activa'] === false && $cuentaPro()['activa'] === true, 'La cuenta queda desactivada sin dar de baja el perfil.');
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$proId", ['activo' => true, 'clave' => ''])[0] === 200, 'Administración reactiva la cuenta profesional.');
verificar($ingresarPro($nuevaPro) === 200, 'La cuenta reactivada vuelve a ingresar.');
verificar($eventos('CLAVE_CAMBIADA', $proId) === 1 && $eventos('CUENTA_DESACTIVADA', $proId) === 1 && $eventos('CUENTA_ACTIVADA', $proId) === 1, 'Los cambios de la cuenta profesional quedan auditados.');
$sinPerfil = (string) $conexion->fetchOne("INSERT INTO usuarios (email, password_hash, roles) VALUES ('suelta@zenli.test', ?, '[]') RETURNING id", [$hash]);
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$sinPerfil", ['activo' => false, 'clave' => ''])[0] === 409, 'Una cuenta sin administración ni perfil profesional no se gestiona.');
// Permisos de administración en cuentas profesionales y resguardos.
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$adminId", ['activo' => true, 'clave' => '', 'admin' => false])[0] === 422, 'Una administradora no puede quitarse sus propios permisos.');
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$otraId", ['activo' => true, 'clave' => '', 'admin' => false])[0] === 422, 'Una cuenta sin perfil profesional no puede perder permisos de administración.');
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$proId", ['activo' => true, 'clave' => '', 'admin' => true])[0] === 200, 'Administración otorga permisos de administración a una profesional.');
verificar($agendaPro() === 401, 'Cambiar permisos de administración cierra la sesión abierta de la profesional.');
verificar($ingresarPro($nuevaPro) === 200, 'La profesional promovida vuelve a ingresar.');
verificar($profesional->pedir('GET', '/api/admin/agenda/configuracion')[0] === 200, 'La profesional promovida accede a rutas administrativas.');
verificar($cuentaPro()['admin'] === true, 'El listado de profesionales refleja el permiso de administración.');
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$proId", ['activo' => true, 'clave' => '', 'admin' => false])[0] === 200, 'Administración revoca permisos de administración a una profesional.');
verificar($agendaPro() === 401, 'Revocar permisos de administración cierra la sesión abierta.');
verificar($ingresarPro($nuevaPro) === 200, 'La profesional vuelve a ingresar con su perfil.');
verificar($profesional->pedir('GET', '/api/admin/agenda/configuracion')[0] === 403, 'Tras revocar administración pierde acceso a rutas de admin.');
verificar($agendaPro() === 200, 'Tras revocar administración conserva acceso a su agenda.');
verificar($eventos('PERMISOS_CAMBIADOS', $proId) === 2, 'Ambos cambios de permisos quedan auditados.');

// Cambio de correo con unicidad e invalidación de sesión.
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$proId", ['activo' => true, 'clave' => '', 'email' => 'admin@zenli.test'])[0] === 409, 'No permite cambiar a un correo ya existente.');
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$proId", ['activo' => true, 'clave' => '', 'email' => 'Pro.Nueva@Zenli.Test'])[0] === 200, 'Administración cambia el correo de una profesional.');
verificar($agendaPro() === 401, 'Cambiar el correo cierra la sesión abierta de la cuenta.');
verificar($ingresarPro($nuevaPro) === 401, 'El correo anterior deja de ingresar.');
$profesional->csrf = '';
verificar($profesional->ingresar('pro.nueva@zenli.test', $nuevaPro) === 200, 'El correo nuevo ingresa normalizado en minúsculas.');
verificar($cuentaPro()['email'] === 'pro.nueva@zenli.test', 'El panel refleja el correo nuevo.');
verificar($eventos('EMAIL_CAMBIADO', $proId) === 1, 'El cambio de correo queda auditado.');
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$proId", ['activo' => true, 'clave' => $clave, 'email' => 'pro@zenli.test'])[0] === 200, 'Se restauran correo y contraseña iniciales.');

// Gestión administrativa de claves de acceso (passkeys) de otra cuenta.
$k1 = str_repeat('a', 64);
$k2 = str_repeat('b', 64);
$conexion->executeStatement("INSERT INTO claves_acceso (id, usuario_id, credencial) VALUES (?, ?, '{}'::jsonb), (?, ?, '{}'::jsonb)", [$k1, $proId, $k2, $proId]);
verificar($profesional->pedir('GET', "/api/admin/usuarios/$proId/claves-acceso")[0] === 401, 'La sesión anterior de la profesional está cerrada.');
verificar($ingresarPro($clave) === 200, 'La profesional reingresa con credenciales restauradas.');
verificar($profesional->pedir('GET', "/api/admin/usuarios/$proId/claves-acceso")[0] === 403, 'Una profesional no accede a la gestión administrativa de passkeys.');
verificar($profesional->pedir('DELETE', "/api/admin/usuarios/$proId/claves-acceso")[0] === 403, 'Una profesional no puede revocar passkeys por la ruta administrativa.');
verificar($admin->pedir('GET', "/api/admin/usuarios/$sinPerfil/claves-acceso")[0] === 404, 'Una cuenta no interna responde 404 en passkeys.');
verificar($cuentaPro()['claves_acceso'] === 2, 'El listado de profesionales informa la cantidad de claves de acceso.');
[$estado, $datosClaves] = $admin->pedir('GET', "/api/admin/usuarios/$proId/claves-acceso");
verificar($estado === 200 && count($datosClaves['claves']) === 2, 'Administración lista las passkeys de la cuenta profesional.');
[$estado, $datosClaves] = $admin->pedir('DELETE', "/api/admin/usuarios/$proId/claves-acceso/$k1");
verificar($estado === 200 && count($datosClaves['claves']) === 1, 'Administración revoca una passkey individual.');
[$estado, $datosClaves] = $admin->pedir('DELETE', "/api/admin/usuarios/$proId/claves-acceso");
verificar($estado === 200 && $datosClaves['revocadas'] === 1 && $datosClaves['claves'] === [], 'Administración revoca todas las passkeys restantes.');
verificar($cuentaPro()['claves_acceso'] === 0, 'El conteo de passkeys vuelve a cero.');
verificar((int) $conexion->fetchOne("SELECT count(*) FROM eventos_acceso WHERE tipo = 'PASSKEY_REVOCADA' AND usuario_id = ? AND autor_id = ?", [$proId, $adminId]) === 2, 'Las revocaciones administrativas de passkeys auditan cuenta afectada y autora.');
fwrite(STDOUT, "Cuentas profesionales gestionadas desde administración verificadas.\n");
fwrite(STDOUT, "Invalidación de sesiones por cambios de cuenta verificada.\n");

// Ingreso externo (Google / Facebook): estado sin configurar, rutas públicas y opt-in administrativo.
[$estado, $sesionAnonima] = $anonima->pedir('GET', '/api/admin/sesion');
verificar(
    $estado === 200
    && ($sesionAnonima['proveedores_oauth']['google'] ?? null) === false
    && ($sesionAnonima['proveedores_oauth']['facebook'] ?? null) === false,
    'Sin credenciales OAuth configuradas, la sesión informa ambos proveedores deshabilitados.',
);
verificar($anonima->pedir('GET', '/api/admin/sesion/oauth/google')[0] === 302 && $anonima->ultima->headers->get('Location') === '/admin?oauth_error=no_configurado', 'Iniciar Google sin configurar redirige con error controlado.');
verificar($anonima->pedir('GET', '/api/admin/sesion/oauth/facebook/callback')[0] === 302 && $anonima->ultima->headers->get('Location') === '/admin?oauth_error=no_configurado', 'Callback de Facebook sin configurar redirige con error controlado.');
verificar($admin->pedir('POST', '/api/admin/usuarios', ['email' => 'oauth.admin@zenli.test', 'clave' => 'Clave OAuth Admin 1', 'permite_google' => true, 'permite_facebook' => false])[0] === 201, 'Administración crea cuenta con opt-in de Google.');
$oauthAdminId = (string) $conexion->fetchOne("SELECT id::text FROM usuarios WHERE email = 'oauth.admin@zenli.test'");
$conexion->executeStatement("UPDATE usuarios SET google_sub = 'sub-admin-1', facebook_id = 'fb-admin-1' WHERE id = ?", [$oauthAdminId]);
verificar($eventos('OAUTH_CAMBIADO', $oauthAdminId) === 1, 'Crear una cuenta con ingreso externo habilitado audita OAUTH_CAMBIADO.');
[$estado, $respOAuth] = $admin->pedir('PATCH', "/api/admin/usuarios/$oauthAdminId", ['activo' => true, 'clave' => '', 'permite_google' => false, 'permite_facebook' => true]);
verificar($estado === 200, 'Administración modifica permisos de ingreso externo.');
$filaOAuth = $conexion->fetchAssociative('SELECT permite_google, permite_facebook, google_sub, facebook_id FROM usuarios WHERE id = ?', [$oauthAdminId]);
verificar(
    $filaOAuth['permite_google'] === false && $filaOAuth['permite_facebook'] === true
    && $filaOAuth['google_sub'] === null && $filaOAuth['facebook_id'] === 'fb-admin-1',
    'Deshabilitar Google limpia google_sub pero conserva facebook_id.',
);
verificar($eventos('OAUTH_CAMBIADO', $oauthAdminId) === 2, 'Cambiar los permisos OAuth audita OAUTH_CAMBIADO.');
verificar($admin->pedir('PATCH', "/api/admin/usuarios/$oauthAdminId", ['activo' => true, 'clave' => '', 'email' => 'oauth.renombrada@zenli.test'])[0] === 200, 'Cambiar el correo de una cuenta con OAuth funciona.');
verificar($conexion->fetchOne('SELECT facebook_id FROM usuarios WHERE id = ?', [$oauthAdminId]) === null, 'Cambiar el correo revoca también las vinculaciones externas previas.');
verificar($admin->pedir('POST', '/api/admin/agenda/cuentas-profesionales', [
    'profesional' => null, 'nombre' => 'Profesional OAuth', 'email' => 'pro.oauth@zenli.test',
    'clave' => 'Clave Pro OAuth 1', 'admin' => false, 'cuenta_existente' => false,
    'permite_google' => true, 'permite_facebook' => true,
])[0] === 201, 'Administración crea cuenta profesional con opt-in de Google y Facebook.');
[, $listadoPros] = $admin->pedir('GET', '/api/admin/agenda/profesionales');
$proOAuth = array_values(array_filter($listadoPros['profesionales'], static fn (array $p): bool => $p['email'] === 'pro.oauth@zenli.test'))[0] ?? null;
verificar($proOAuth !== null && $proOAuth['permite_google'] === true && $proOAuth['permite_facebook'] === true, 'El listado de profesionales expone los flags de ingreso externo.');
fwrite(STDOUT, "Opt-in administrativo y rutas base de OAuth verificados.\n");

// Preguntas frecuentes, SEO local, plantilla de recordatorio y resumen operativo.
verificar($anonima->pedir('GET', '/api/preguntas-frecuentes')[0] === 200, 'El listado público de preguntas frecuentes es accesible sin sesión.');
verificar($anonima->pedir('GET', '/api/admin/preguntas-frecuentes')[0] === 401, 'La gestión de preguntas frecuentes exige sesión.');
verificar($profesional->pedir('GET', '/api/admin/preguntas-frecuentes')[0] === 403, 'Una profesional sin administración no puede gestionar preguntas frecuentes.');
[$estadoFaqAdmin, $datosFaqAdmin] = $admin->pedir('GET', '/api/admin/preguntas-frecuentes');
verificar($estadoFaqAdmin === 200 && is_array($datosFaqAdmin['preguntas'] ?? null), 'Administración consulta preguntas frecuentes.');
[$estadoFaqCrear, $datosFaqCrear] = $admin->pedir('POST', '/api/admin/preguntas-frecuentes', [
    'pregunta' => '¿Cómo reservo?', 'respuesta' => 'Por WhatsApp.', 'visible' => true,
]);
$faqCreada = $datosFaqCrear['preguntas'][0] ?? null;
verificar($estadoFaqCrear === 201 && !empty($faqCreada['id']), 'Administración crea una pregunta frecuente.');
$respRobots = $kernel->handle(Symfony\Component\HttpFoundation\Request::create('/robots.txt', 'GET'));
verificar($respRobots->getStatusCode() === 200 && str_contains((string) $respRobots->getContent(), 'Sitemap:'), 'robots.txt responde 200 con Sitemap.');
$respSitemap = $kernel->handle(Symfony\Component\HttpFoundation\Request::create('/sitemap.xml', 'GET'));
verificar($respSitemap->getStatusCode() === 200 && str_contains((string) $respSitemap->getContent(), '<urlset'), 'sitemap.xml responde 200 con urlset.');
$respSeo = $kernel->handle(Symfony\Component\HttpFoundation\Request::create('/api/seo/metadatos', 'GET'));
verificar(
    $respSeo->getStatusCode() === 200
    && str_contains((string) $respSeo->getContent(), 'HealthAndBeautyBusiness')
    && str_contains((string) $respSeo->getContent(), 'FAQPage'),
    'Los metadatos SEO incluyen HealthAndBeautyBusiness y FAQPage cuando hay preguntas visibles.',
);
verificar($admin->pedir('DELETE', '/api/admin/preguntas-frecuentes/'.$faqCreada['id'])[0] === 200, 'Administración elimina la pregunta frecuente de prueba.');

verificar($anonima->pedir('PUT', '/api/admin/agenda/recordatorio', ['texto' => 'Hola {cliente}'])[0] === 401, 'La plantilla de recordatorio exige sesión.');
verificar($profesional->pedir('PUT', '/api/admin/agenda/recordatorio', ['texto' => 'Hola {cliente}'])[0] === 403, 'Solo administración puede editar la plantilla del centro.');
[$estadoRec, $datosRec] = $admin->pedir('PUT', '/api/admin/agenda/recordatorio', ['texto' => 'Hola {cliente}, te recordamos tu turno de {servicio} el {dia} a las {hora} hs.']);
verificar($estadoRec === 200 && str_contains($datosRec['plantilla_recordatorio'] ?? '', 'te recordamos'), 'Administración guarda la plantilla de recordatorio.');
verificar($admin->pedir('PUT', '/api/admin/agenda/recordatorio', ['texto' => ''])[0] === 200, 'Administración restaura la plantilla inicial.');

verificar($anonima->pedir('GET', '/api/admin/agenda/resumen?desde=2099-07-01&hasta=2099-07-31')[0] === 401, 'El resumen operativo exige sesión.');
[$estadoResAdmin, $datosResAdmin] = $admin->pedir('GET', '/api/admin/agenda/resumen?desde=2099-07-01&hasta=2099-07-31');
verificar($estadoResAdmin === 200 && ($datosResAdmin['alcance_propio'] ?? null) === false, 'Administración consulta el resumen operativo general.');
[$estadoResPro, $datosResPro] = $profesional->pedir('GET', '/api/admin/agenda/resumen?desde=2099-07-01&hasta=2099-07-31');
verificar($estadoResPro === 200 && ($datosResPro['alcance_propio'] ?? null) === true, 'Una profesional consulta el resumen operativo acotado a sus propios turnos.');

// Tickets, reclamos y pedidos (permisos por rol y CSRF).
verificar($anonima->pedir('GET', '/api/admin/agenda/tickets')[0] === 401, 'Los tickets exigen sesión.');
verificar($profesional->pedir('POST', '/api/admin/agenda/tickets', [
    'tipo' => 'pedido', 'destino' => 'admin', 'asunto' => 'Sin CSRF', 'descripcion' => 'Debe fallar sin token.',
], false)[0] === 403, 'Crear un ticket exige token CSRF.');
[$estadoTickPro, $datosTickPro] = $profesional->pedir('POST', '/api/admin/agenda/tickets', [
    'tipo' => 'pedido', 'destino' => 'admin', 'asunto' => 'Pedido de insumos', 'descripcion' => 'Faltan toallas en cabina.',
]);
$ticketProId = $datosTickPro['ticket']['id'] ?? null;
verificar($estadoTickPro === 201 && is_int($ticketProId), 'Una profesional puede crear un ticket dirigido a administración.');
verificar($profesional->pedir('POST', '/api/admin/agenda/tickets', [
    'tipo' => 'reclamo', 'destino' => 'admin_server', 'asunto' => 'No autorizado', 'descripcion' => 'No debe permitirse.',
])[0] === 403, 'Una profesional no puede crear tickets para admin_server.');
verificar($profesional->pedir('PATCH', "/api/admin/agenda/tickets/$ticketProId/estado", ['estado' => 'cerrado'])[0] === 403, 'Una profesional no puede cambiar el estado de un ticket.');
verificar($profesional->pedir('POST', "/api/admin/agenda/tickets/$ticketProId/github", [])[0] === 403, 'Una profesional no puede publicar tickets en GitHub.');
[$estadoTickAdmin, $datosTickAdmin] = $admin->pedir('POST', '/api/admin/agenda/tickets', [
    'tipo' => 'pedido', 'destino' => 'desarrollador', 'asunto' => 'Mejora de reportes', 'descripcion' => 'Agregar filtro adicional.',
]);
$ticketAdminId = $datosTickAdmin['ticket']['id'] ?? null;
verificar($estadoTickAdmin === 201 && is_int($ticketAdminId), 'Administración puede crear tickets para desarrollador.');
verificar($profesional->pedir('GET', "/api/admin/agenda/tickets/$ticketAdminId")[0] === 403, 'Una profesional no puede ver tickets técnicos de administración.');
verificar($admin->pedir('PATCH', "/api/admin/agenda/tickets/$ticketProId/estado", ['estado' => 'resuelto'])[0] === 200, 'Administración actualiza el estado del ticket del equipo.');
fwrite(STDOUT, "Permisos HTTP de preguntas frecuentes, SEO, plantilla de recordatorio, resumen operativo y tickets verificados.\n");

// Una hora sin actividad cierra la sesión.
$envejecer = static function (Cliente $cliente, int $segundos) use ($kernel): void {
    $conexion = $kernel->getContainer()->get('doctrine.dbal.default_connection');
    $sessId = $cliente->cookies[session_name()];
    $contenido = $conexion->fetchOne('SELECT sess_data FROM sesiones_php WHERE sess_id = :id', ['id' => $sessId]);
    if (is_resource($contenido)) {
        $contenido = stream_get_contents($contenido);
    }
    $nuevo = preg_replace('/s:1:"u";i:\d+;/', 's:1:"u";i:'.(time() - $segundos).';', (string) $contenido, 1, $reemplazos);
    verificar($reemplazos === 1, 'La sesión debe tener metadatos de último uso.');
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $nuevo);
    rewind($stream);
    $conexion->executeStatement(
        'UPDATE sesiones_php SET sess_data = :data WHERE sess_id = :id',
        ['data' => $stream, 'id' => $sessId],
        ['data' => \Doctrine\DBAL\ParameterType::BINARY],
    );
};
$inactiva = new Cliente($kernel, '203.0.113.14');
verificar($inactiva->ingresar('pro@zenli.test', $clave) === 200, 'La profesional vuelve a ingresar.');
$envejecer($inactiva, 3500);
verificar($inactiva->pedir('GET', '/api/admin/agenda?fecha=2099-01-01')[0] === 200, 'Menos de una hora sin actividad conserva la sesión.');
$envejecer($inactiva, 3601);
verificar($inactiva->pedir('GET', '/api/admin/agenda?fecha=2099-01-01')[0] === 401, 'Más de una hora sin actividad cierra la sesión.');
fwrite(STDOUT, "Cierre por inactividad verificado.\n");

// Salir invalida la sesión en el servidor, no solo en el navegador.
$copia = $admin->cookies;
[$estado, $datos] = $admin->pedir('DELETE', '/api/admin/sesion');
verificar($estado === 200 && $datos['usuario'] === null, 'Salir devuelve una sesión anónima.');
$robada = new Cliente($kernel, '203.0.113.15');
$robada->cookies = $copia;
verificar($robada->pedir('GET', '/api/admin/agenda/configuracion')[0] === 401, 'La cookie anterior a salir ya no sirve.');
verificar($eventos('SALIDA', $adminId) === 1, 'La salida queda auditada.');
fwrite(STDOUT, "Cierre de sesión verificado.\n");
