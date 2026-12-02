<?php

declare(strict_types=1);

// Pruebas de seguridad del flujo OAuth 2.0 (Google + PKCE y Facebook + appsecret_proof).
// Ejecutar con tests/oauth-postgresql.sh.

use App\Seguridad\AccesoOAuth;
use App\Seguridad\AuditoriaAccesos;
use App\Seguridad\AutenticadorOAuthAdministrativo;
use App\Seguridad\ClienteHttpOAuth;
use App\Seguridad\ErrorOAuth;
use App\Seguridad\LimiteIngresos;
use App\Seguridad\ProveedorUsuarios;
use App\Seguridad\UsuarioSesion;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

require getenv('ZENLI_TEST_AUTOLOAD') ?: __DIR__.'/../vendor/autoload.php';

$socket = $argv[1] ?? '';
if (!preg_match('~\A/tmp/zenli-agenda-pg\.[A-Za-z0-9]+\z~', $socket)
    || !is_file($socket.'/datos/PG_VERSION') || !file_exists($socket.'/.s.PGSQL.5432')) {
    throw new RuntimeException('Ejecutá la prueba con tests/oauth-postgresql.sh.');
}

function verificar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

final class ClienteHttpFalso implements ClienteHttpOAuth
{
    /** @var list<array{tipo: string, url: string, datos: array<string, string>}> */
    public array $llamadas = [];
    /** @var array<string, mixed> */
    public array $respuestaToken = [];
    /** @var array<string, mixed> */
    public array $respuestaPerfil = [];

    public function postFormulario(string $url, array $campos): array
    {
        $this->llamadas[] = ['tipo' => 'POST', 'url' => $url, 'datos' => $campos];

        return $this->respuestaToken;
    }

    public function getJson(string $url, array $encabezados = []): array
    {
        $this->llamadas[] = ['tipo' => 'GET', 'url' => $url, 'datos' => $encabezados];

        return $this->respuestaPerfil;
    }
}

$conexion = DriverManager::getConnection([
    'driver' => 'pdo_pgsql', 'host' => $socket, 'user' => 'zenli_pruebas', 'dbname' => 'postgres',
]);
$pila = new RequestStack();
$auditoria = new AuditoriaAccesos($conexion, $pila);
$limite = new LimiteIngresos($conexion);
$proveedores = new ProveedorUsuarios($conexion);
$http = new ClienteHttpFalso();

$googleId = 'google-client-id-prueba';
$googleSecret = 'google-client-secret-prueba';
$fbId = 'fb-client-id-prueba';
$fbSecret = 'fb-client-secret-prueba';

$oauth = new AccesoOAuth(
    $conexion, $proveedores, $limite, $auditoria, $http,
    'prod', 'https://zenli.ar', $googleId, $googleSecret, $fbId, $fbSecret,
);
$autenticador = new AutenticadorOAuthAdministrativo($oauth, $limite, $auditoria);

verificar($oauth->proveedoresHabilitados() === ['google' => true, 'facebook' => true], 'Debe detectar ambos proveedores configurados.');

$hash = password_hash('Clave OAuth Prueba 1', PASSWORD_BCRYPT, ['cost' => 10]);
$adminId = (string) $conexion->fetchOne(
    "INSERT INTO usuarios (email, password_hash, roles, permite_google, permite_facebook) VALUES ('admin.oauth@zenli.test', ?, '[\"ROLE_ADMIN\"]', true, false) RETURNING id::text",
    [$hash],
);
$proId = (string) $conexion->fetchOne(
    "INSERT INTO usuarios (email, password_hash, roles, permite_google, permite_facebook) VALUES ('pro.oauth@zenli.test', ?, '[]', false, true) RETURNING id::text",
    [$hash],
);
$proPerfilId = (string) $conexion->fetchOne(
    "INSERT INTO profesionales (usuario_id, nombre, activa) VALUES (?, 'Profesional OAuth', true) RETURNING id::text",
    [$proId],
);
$sinOptInId = (string) $conexion->fetchOne(
    "INSERT INTO usuarios (email, password_hash, roles, permite_google, permite_facebook) VALUES ('sinoptin@zenli.test', ?, '[\"ROLE_ADMIN\"]', false, false) RETURNING id::text",
    [$hash],
);

$crearSesion = static fn (): Session => new Session(new MockArraySessionStorage());
$ejecutarCallback = static function (string $proveedor, Session $sesion, array $query, string $ip = '203.0.113.50') use ($autenticador, $pila): array {
    $req = Request::create('/api/admin/sesion/oauth/'.$proveedor.'/callback', 'GET', $query, server: ['REMOTE_ADDR' => $ip]);
    $req->setSession($sesion);
    $pila->push($req);
    verificar($autenticador->supports($req), 'El autenticador debe interceptar el callback OAuth.');
    try {
        $passport = $autenticador->authenticate($req);
        $usuario = $passport->getUser();
        verificar($usuario instanceof UsuarioSesion, 'El pasaporte debe entregar UsuarioSesion.');
        $resp = $autenticador->onAuthenticationSuccess($req, new UsernamePasswordToken($usuario, 'administracion', $usuario->getRoles()), 'administracion');

        return [true, $usuario, $resp];
    } catch (ErrorOAuth $error) {
        $resp = $autenticador->onAuthenticationFailure($req, $error);

        return [false, $error, $resp];
    } finally {
        $pila->pop();
    }
};

// 1. Google OAuth 2.0 + PKCE: inicio, verificación de parámetros y vinculación en primer ingreso.
$sesion1 = $crearSesion();
$reqInicio = Request::create('/api/admin/sesion/oauth/google', 'GET', server: ['REMOTE_ADDR' => '203.0.113.50']);
$reqInicio->setSession($sesion1);
$urlGoogle = $oauth->iniciar('google', $reqInicio);
parse_str((string) parse_url($urlGoogle, PHP_URL_QUERY), $paramsGoogle);
verificar(str_starts_with($urlGoogle, 'https://accounts.google.com/o/oauth2/v2/auth?'), 'Debe construir la URL oficial de autorización de Google.');
verificar($paramsGoogle['client_id'] === $googleId && $paramsGoogle['code_challenge_method'] === 'S256' && $paramsGoogle['scope'] === 'openid email', 'Debe incluir PKCE S256 y scope mínimo.');
verificar($paramsGoogle['redirect_uri'] === 'https://zenli.ar/api/admin/sesion/oauth/google/callback', 'Debe usar el redirect_uri del origen HTTPS configurado.');

// 1a. State inválido rechazado y estado consumido.
$sesionInvalida = $crearSesion();
$reqInicioInvalido = Request::create('/api/admin/sesion/oauth/google', 'GET');
$reqInicioInvalido->setSession($sesionInvalida);
$oauth->iniciar('google', $reqInicioInvalido);
[$ok, $err, $resp] = $ejecutarCallback('google', $sesionInvalida, ['state' => 'state-falso', 'code' => 'codigo-1']);
verificar(!$ok && $err->codigo === 'invalido' && $resp->headers->get('Location') === '/admin?oauth_error=invalido', 'Debe rechazar un state inválido.');

// 1b. Cancelación del usuario en Google.
$sesionCancelada = $crearSesion();
$reqCancel = Request::create('/api/admin/sesion/oauth/google', 'GET');
$reqCancel->setSession($sesionCancelada);
$oauth->iniciar('google', $reqCancel);
[$ok, $err, $resp] = $ejecutarCallback('google', $sesionCancelada, ['error' => 'access_denied']);
verificar(!$ok && $err->codigo === 'cancelado' && $resp->headers->get('Location') === '/admin?oauth_error=cancelado', 'Debe mapear la cancelación del usuario.');

// 1c. Ingreso válido con Google para cuenta con opt-in habilitado.
$http->llamadas = [];
$http->respuestaToken = ['access_token' => 'tok-google-1'];
$http->respuestaPerfil = ['sub' => 'google-sub-admin-01', 'email' => 'ADMIN.OAUTH@zenli.test', 'email_verified' => true];
[$ok, $usuario, $resp] = $ejecutarCallback('google', $sesion1, ['state' => $paramsGoogle['state'], 'code' => 'codigo-google-ok']);
verificar($ok && $usuario->id === $adminId && $usuario->admin === true, 'Debe autenticar a la cuenta administradora con permite_google=true.');
verificar($resp->getStatusCode() === 302 && $resp->headers->get('Location') === '/admin/agenda' && str_contains((string) $resp->headers->get('Cache-Control'), 'no-store'), 'Debe redirigir a /admin/agenda con no-store.');
verificar(count($http->llamadas) === 2 && isset($http->llamadas[0]['datos']['code_verifier']) && $http->llamadas[0]['datos']['code_verifier'] !== '', 'Debe enviar code_verifier en el intercambio de token de Google.');
verificar($conexion->fetchOne('SELECT google_sub FROM usuarios WHERE id = ?', [$adminId]) === 'google-sub-admin-01', 'Debe vincular google_sub en el primer ingreso.');
verificar((int) $conexion->fetchOne("SELECT count(*) FROM eventos_acceso WHERE tipo = 'INGRESO' AND usuario_id = ?", [$adminId]) === 1, 'Debe auditar INGRESO.');

// 1d. Rechaza un sub distinto para el mismo correo una vez vinculado.
$sesionSuplantacion = $crearSesion();
$reqSup = Request::create('/api/admin/sesion/oauth/google', 'GET');
$reqSup->setSession($sesionSuplantacion);
parse_str((string) parse_url($oauth->iniciar('google', $reqSup), PHP_URL_QUERY), $pSup);
$http->respuestaPerfil = ['sub' => 'otro-google-sub-999', 'email' => 'admin.oauth@zenli.test', 'email_verified' => true];
[$ok, $err] = $ejecutarCallback('google', $sesionSuplantacion, ['state' => $pSup['state'], 'code' => 'codigo-sup']);
verificar(!$ok && $err->codigo === 'no_autorizado', 'No debe aceptar otro google_sub para una cuenta ya vinculada.');

// 1e. Rechaza correo sin verificar en Google.
$sesionNoVerif = $crearSesion();
$reqNV = Request::create('/api/admin/sesion/oauth/google', 'GET');
$reqNV->setSession($sesionNoVerif);
parse_str((string) parse_url($oauth->iniciar('google', $reqNV), PHP_URL_QUERY), $pNV);
$http->respuestaPerfil = ['sub' => 'google-sub-admin-01', 'email' => 'admin.oauth@zenli.test', 'email_verified' => false];
[$ok, $err] = $ejecutarCallback('google', $sesionNoVerif, ['state' => $pNV['state'], 'code' => 'codigo-nv']);
verificar(!$ok && $err->codigo === 'no_autorizado', 'Debe rechazar correos no verificados por Google.');

// 2. Opt-in estricto y prohibición de alta automática.
$sesionSinOptIn = $crearSesion();
$reqSO = Request::create('/api/admin/sesion/oauth/google', 'GET');
$reqSO->setSession($sesionSinOptIn);
parse_str((string) parse_url($oauth->iniciar('google', $reqSO), PHP_URL_QUERY), $pSO);
$http->respuestaPerfil = ['sub' => 'google-sub-sin-optin', 'email' => 'sinoptin@zenli.test', 'email_verified' => true];
[$ok, $err] = $ejecutarCallback('google', $sesionSinOptIn, ['state' => $pSO['state'], 'code' => 'codigo-so']);
verificar(!$ok && $err->codigo === 'no_autorizado', 'Debe rechazar cuentas existentes sin opt-in habilitado.');
verificar((int) $conexion->fetchOne("SELECT count(*) FROM eventos_acceso WHERE tipo = 'FALLO' AND usuario_id = ?", [$sinOptInId]) === 1, 'El rechazo por falta de opt-in debe quedar auditado fuera de la transacción revertida.');

$totalAntes = (int) $conexion->fetchOne('SELECT count(*) FROM usuarios');
$sesionDesconocido = $crearSesion();
$reqDesc = Request::create('/api/admin/sesion/oauth/google', 'GET');
$reqDesc->setSession($sesionDesconocido);
parse_str((string) parse_url($oauth->iniciar('google', $reqDesc), PHP_URL_QUERY), $pDesc);
$http->respuestaPerfil = ['sub' => 'google-sub-nuevo', 'email' => 'desconocido@zenli.test', 'email_verified' => true];
[$ok, $err] = $ejecutarCallback('google', $sesionDesconocido, ['state' => $pDesc['state'], 'code' => 'codigo-desc']);
verificar(!$ok && $err->codigo === 'no_autorizado', 'Debe rechazar correos que no existen en Zenli.');
verificar((int) $conexion->fetchOne('SELECT count(*) FROM usuarios') === $totalAntes, 'Nunca debe crear cuentas automáticamente.');

// 3. Facebook OAuth 2.0 + appsecret_proof para profesional activa.
$sesionFb = $crearSesion();
$reqFb = Request::create('/api/admin/sesion/oauth/facebook', 'GET');
$reqFb->setSession($sesionFb);
$urlFb = $oauth->iniciar('facebook', $reqFb);
parse_str((string) parse_url($urlFb, PHP_URL_QUERY), $paramsFb);
verificar(str_starts_with($urlFb, 'https://www.facebook.com/v21.0/dialog/oauth?'), 'Debe construir la URL oficial de Facebook.');
verificar($paramsFb['scope'] === 'email', 'Debe solicitar solo scope email a Facebook.');

$http->llamadas = [];
$http->respuestaToken = ['access_token' => 'tok-fb-pro-1'];
$http->respuestaPerfil = ['id' => 'fb-id-pro-01', 'email' => 'pro.oauth@zenli.test'];
[$ok, $usuarioFb] = $ejecutarCallback('facebook', $sesionFb, ['state' => $paramsFb['state'], 'code' => 'codigo-fb-ok']);
verificar($ok && $usuarioFb->id === $proId && $usuarioFb->admin === false && $usuarioFb->profesionalId === $proPerfilId, 'Debe autenticar a la profesional con permite_facebook=true.');
$proofEsperado = hash_hmac('sha256', 'tok-fb-pro-1', $fbSecret);
verificar(count($http->llamadas) === 2 && str_contains($http->llamadas[1]['url'], 'appsecret_proof='.$proofEsperado), 'Debe enviar appsecret_proof HMAC-SHA256 a Graph API.');
verificar($conexion->fetchOne('SELECT facebook_id FROM usuarios WHERE id = ?', [$proId]) === 'fb-id-pro-01', 'Debe vincular facebook_id en el primer ingreso.');

// 3b. Facebook sin correo devuelto debe rechazarse.
$sesionFbSinMail = $crearSesion();
$reqFbSM = Request::create('/api/admin/sesion/oauth/facebook', 'GET');
$reqFbSM->setSession($sesionFbSinMail);
parse_str((string) parse_url($oauth->iniciar('facebook', $reqFbSM), PHP_URL_QUERY), $pFbSM);
$http->respuestaPerfil = ['id' => 'fb-id-sin-mail'];
[$ok, $err] = $ejecutarCallback('facebook', $sesionFbSinMail, ['state' => $pFbSM['state'], 'code' => 'codigo-fb-sm']);
verificar(!$ok && $err->codigo === 'no_autorizado', 'Debe rechazar perfiles de Facebook sin correo electrónico.');

// 4. Baja de perfil profesional o desactivación de cuenta revocan inmediatamente el acceso OAuth.
$conexion->executeStatement('UPDATE profesionales SET activa = false WHERE id = ?', [$proPerfilId]);
$sesionBaja = $crearSesion();
$reqBaja = Request::create('/api/admin/sesion/oauth/facebook', 'GET');
$reqBaja->setSession($sesionBaja);
parse_str((string) parse_url($oauth->iniciar('facebook', $reqBaja), PHP_URL_QUERY), $pBaja);
$http->respuestaPerfil = ['id' => 'fb-id-pro-01', 'email' => 'pro.oauth@zenli.test'];
[$ok, $err] = $ejecutarCallback('facebook', $sesionBaja, ['state' => $pBaja['state'], 'code' => 'codigo-baja']);
verificar(!$ok && $err->codigo === 'no_autorizado', 'Una profesional dada de baja no puede ingresar por Facebook aunque esté vinculada.');

$conexion->executeStatement('UPDATE usuarios SET activo = false WHERE id = ?', [$adminId]);
$sesionInactiva = $crearSesion();
$reqInac = Request::create('/api/admin/sesion/oauth/google', 'GET');
$reqInac->setSession($sesionInactiva);
parse_str((string) parse_url($oauth->iniciar('google', $reqInac), PHP_URL_QUERY), $pInac);
$http->respuestaPerfil = ['sub' => 'google-sub-admin-01', 'email' => 'admin.oauth@zenli.test', 'email_verified' => true];
[$ok, $err] = $ejecutarCallback('google', $sesionInactiva, ['state' => $pInac['state'], 'code' => 'codigo-inac']);
verificar(!$ok && $err->codigo === 'no_autorizado', 'Una cuenta desactivada no puede ingresar por Google aunque esté vinculada.');

fwrite(STDOUT, "OAuth 2.0 (Google PKCE y Facebook appsecret_proof) verificado.\n");
