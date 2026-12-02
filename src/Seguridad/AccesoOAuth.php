<?php

declare(strict_types=1);

namespace App\Seguridad;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

/**
 * Autenticación opcional mediante Google (OIDC/OAuth 2.0 + PKCE) y Facebook (OAuth 2.0).
 *
 * Nunca crea cuentas nuevas: solo permite ingresar a cuentas internas ya existentes y activas
 * a las que administración les haya habilitado explícitamente el proveedor (`permite_google` o
 * `permite_facebook`). En el primer ingreso válido vincula el identificador inmutable del
 * proveedor (`google_sub` o `facebook_id`).
 */
final readonly class AccesoOAuth
{
    public const PROVEEDORES = ['google', 'facebook'];
    private const CLAVE_SESION = 'zenli.oauth.estado';
    private const VIGENCIA_SEGUNDOS = 600;

    public function __construct(
        private Connection $conexion,
        private ProveedorUsuarios $usuarios,
        private LimiteIngresos $limite,
        private AuditoriaAccesos $auditoria,
        private ClienteHttpOAuth $http,
        #[Autowire('%kernel.environment%')] private string $entorno,
        #[Autowire('%env(default:zenli.origen_claves_acceso:ZENLI_ORIGEN_CLAVES_ACCESO)%')] private string $origenConfigurado,
        #[Autowire('%env(default:zenli.oauth_google_client_id:ZENLI_OAUTH_GOOGLE_CLIENT_ID)%')] private string $googleClientId,
        #[Autowire('%env(default:zenli.oauth_google_client_secret:ZENLI_OAUTH_GOOGLE_CLIENT_SECRET)%')] private string $googleClientSecret,
        #[Autowire('%env(default:zenli.oauth_facebook_client_id:ZENLI_OAUTH_FACEBOOK_CLIENT_ID)%')] private string $facebookClientId,
        #[Autowire('%env(default:zenli.oauth_facebook_client_secret:ZENLI_OAUTH_FACEBOOK_CLIENT_SECRET)%')] private string $facebookClientSecret,
    ) {
    }

    /** @return array{google: bool, facebook: bool} */
    public function proveedoresHabilitados(): array
    {
        return [
            'google' => $this->estaConfigurado('google'),
            'facebook' => $this->estaConfigurado('facebook'),
        ];
    }

    public function estaConfigurado(string $proveedor): bool
    {
        return match ($proveedor) {
            'google' => trim($this->googleClientId) !== '' && trim($this->googleClientSecret) !== '',
            'facebook' => trim($this->facebookClientId) !== '' && trim($this->facebookClientSecret) !== '',
            default => false,
        };
    }

    public function iniciar(string $proveedor, Request $peticion): string
    {
        if (!in_array($proveedor, self::PROVEEDORES, true) || !$this->estaConfigurado($proveedor)) {
            throw new ErrorOAuth('no_configurado', 'El proveedor externo no está configurado.');
        }

        $origen = $this->origen($peticion);
        $redirectUri = $this->redirectUri($origen, $proveedor);
        $state = self::aleatorioUrlSeguro(32);
        $verifier = $proveedor === 'google' ? self::aleatorioUrlSeguro(32) : null;

        $peticion->getSession()->set(self::CLAVE_SESION, [
            'proveedor' => $proveedor,
            'state' => $state,
            'verifier' => $verifier,
            'origen' => $origen,
            'vence' => time() + self::VIGENCIA_SEGUNDOS,
        ]);

        if ($proveedor === 'google') {
            $challenge = self::base64Url(hash('sha256', (string) $verifier, true));

            return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
                'client_id' => trim($this->googleClientId),
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'scope' => 'openid email',
                'state' => $state,
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
                'prompt' => 'select_account',
            ], '', '&', PHP_QUERY_RFC3986);
        }

        return 'https://www.facebook.com/v21.0/dialog/oauth?'.http_build_query([
            'client_id' => trim($this->facebookClientId),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'email',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function autenticar(string $proveedor, Request $peticion): UsuarioSesion
    {
        if (!in_array($proveedor, self::PROVEEDORES, true) || !$this->estaConfigurado($proveedor)) {
            throw new ErrorOAuth('no_configurado', 'El proveedor externo no está configurado.');
        }

        $guardado = $peticion->hasSession() ? $peticion->getSession()->remove(self::CLAVE_SESION) : null;

        if ($peticion->query->has('error')) {
            throw new ErrorOAuth('cancelado', 'El usuario canceló o rechazó la autorización externa.');
        }

        $origen = $this->origen($peticion);
        $state = $peticion->query->get('state');
        $code = $peticion->query->get('code');

        if (!is_array($guardado)
            || ($guardado['proveedor'] ?? null) !== $proveedor
            || ($guardado['origen'] ?? null) !== $origen
            || !is_int($guardado['vence'] ?? null) || $guardado['vence'] <= time()
            || !is_string($guardado['state'] ?? null) || !is_string($state) || $state === ''
            || !hash_equals($guardado['state'], $state)
            || !is_string($code) || $code === '' || strlen($code) > 2048
        ) {
            throw new ErrorOAuth('invalido', 'La solicitud de ingreso externo venció o no es válida.');
        }

        $redirectUri = $this->redirectUri($origen, $proveedor);
        [$proveedorId, $email] = $proveedor === 'google'
            ? $this->obtenerPerfilGoogle($code, $redirectUri, (string) ($guardado['verifier'] ?? ''))
            : $this->obtenerPerfilFacebook($code, $redirectUri);

        $ip = $peticion->getClientIp();
        if ($this->limite->demora($email, $ip) > 0) {
            $this->auditoria->registrarPorEmail('DEMORA', $email);
            throw new ErrorOAuth('demora', 'Demasiados intentos recientes.');
        }

        $colPermite = $proveedor === 'google' ? 'permite_google' : 'permite_facebook';
        $colId = $proveedor === 'google' ? 'google_sub' : 'facebook_id';

        try {
            return $this->conexion->transactional(function () use ($colPermite, $colId, $proveedorId, $email, $ip): UsuarioSesion {
                $fila = $this->conexion->fetchAssociative(
                    "SELECT id::text AS id, email, {$colPermite} AS permite, {$colId} AS externo_id FROM usuarios WHERE {$colId} = ? FOR UPDATE",
                    [$proveedorId],
                );
                if ($fila === false) {
                    $fila = $this->conexion->fetchAssociative(
                        "SELECT id::text AS id, email, {$colPermite} AS permite, {$colId} AS externo_id FROM usuarios WHERE email = ? FOR UPDATE",
                        [$email],
                    );
                }
                if ($fila === false) {
                    throw new ErrorOAuth('no_autorizado', 'No existe una cuenta interna registrada con ese correo.', registrarFallo: true, emailLimite: $email);
                }

                $cuentaId = (string) $fila['id'];
                $emailCuenta = (string) $fila['email'];

                if ($emailCuenta !== $email && $this->limite->demora($emailCuenta, $ip) > 0) {
                    $this->auditoria->registrar('DEMORA', $cuentaId);
                    throw new ErrorOAuth('demora', 'Demasiados intentos recientes.');
                }

                if (!((bool) $fila['permite'])) {
                    throw new ErrorOAuth('no_autorizado', 'El ingreso con este proveedor no está habilitado para la cuenta.', registrarFallo: true, usuarioId: $cuentaId, emailLimite: $emailCuenta);
                }

                if ($fila['externo_id'] !== null && !hash_equals((string) $fila['externo_id'], $proveedorId)) {
                    throw new ErrorOAuth('no_autorizado', 'La cuenta ya está vinculada a otra identidad externa.', registrarFallo: true, usuarioId: $cuentaId, emailLimite: $emailCuenta);
                }

                try {
                    $cuenta = $this->usuarios->loadUserByIdentifier($emailCuenta);
                } catch (UserNotFoundException $e) {
                    throw new ErrorOAuth('no_autorizado', 'La cuenta está desactivada o sin perfil profesional activo.', registrarFallo: true, usuarioId: $cuentaId, emailLimite: $emailCuenta, previous: $e);
                }

                if ($fila['externo_id'] === null) {
                    $this->conexion->executeStatement(
                        "UPDATE usuarios SET {$colId} = ? WHERE id = ?",
                        [$proveedorId, $cuentaId],
                    );
                }

                return $cuenta;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new ErrorOAuth('no_autorizado', 'Esa identidad externa ya está asociada a otra cuenta.', registrarFallo: true, emailLimite: $email, previous: $e);
        }
    }

    /** @return array{0: string, 1: string} */
    private function obtenerPerfilGoogle(string $code, string $redirectUri, string $verifier): array
    {
        if ($verifier === '') {
            throw new ErrorOAuth('invalido', 'Falta el verificador PKCE.');
        }
        try {
            $token = $this->http->postFormulario('https://oauth2.googleapis.com/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'client_id' => trim($this->googleClientId),
                'client_secret' => trim($this->googleClientSecret),
                'redirect_uri' => $redirectUri,
                'code_verifier' => $verifier,
            ]);
            $accessToken = $token['access_token'] ?? null;
            if (!is_string($accessToken) || $accessToken === '') {
                throw new RuntimeException('Google no devolvió access_token.');
            }
            $perfil = $this->http->getJson('https://openidconnect.googleapis.com/v1/userinfo', [
                'Authorization' => 'Bearer '.$accessToken,
            ]);
        } catch (RuntimeException $e) {
            throw new ErrorOAuth('error_proveedor', $e->getMessage(), previous: $e);
        }

        $sub = $perfil['sub'] ?? null;
        $email = $perfil['email'] ?? null;
        $verificado = $perfil['email_verified'] ?? false;

        if ($verificado !== true || !is_string($sub) || trim($sub) === '' || strlen(trim($sub)) > 255
            || !is_string($email) || strlen(trim($email)) > 180 || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
            throw new ErrorOAuth('no_autorizado', 'Google no devolvió un correo verificado válido.');
        }

        return [trim($sub), strtolower(trim($email))];
    }

    /** @return array{0: string, 1: string} */
    private function obtenerPerfilFacebook(string $code, string $redirectUri): array
    {
        $clientSecret = trim($this->facebookClientSecret);
        try {
            $token = $this->http->postFormulario('https://graph.facebook.com/v21.0/oauth/access_token', [
                'client_id' => trim($this->facebookClientId),
                'client_secret' => $clientSecret,
                'redirect_uri' => $redirectUri,
                'code' => $code,
            ]);
            $accessToken = $token['access_token'] ?? null;
            if (!is_string($accessToken) || $accessToken === '') {
                throw new RuntimeException('Facebook no devolvió access_token.');
            }
            $proof = hash_hmac('sha256', $accessToken, $clientSecret);
            $perfil = $this->http->getJson(
                'https://graph.facebook.com/v21.0/me?'.http_build_query([
                    'fields' => 'id,email',
                    'appsecret_proof' => $proof,
                ], '', '&', PHP_QUERY_RFC3986),
                ['Authorization' => 'Bearer '.$accessToken],
            );
        } catch (RuntimeException $e) {
            throw new ErrorOAuth('error_proveedor', $e->getMessage(), previous: $e);
        }

        $id = $perfil['id'] ?? null;
        $email = $perfil['email'] ?? null;

        if (!is_string($id) || trim($id) === '' || strlen(trim($id)) > 255
            || !is_string($email) || strlen(trim($email)) > 180 || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
            throw new ErrorOAuth('no_autorizado', 'Facebook no devolvió un correo electrónico válido.');
        }

        return [trim($id), strtolower(trim($email))];
    }

    private function origen(Request $peticion): string
    {
        if ($this->entorno === 'dev' && $peticion->getHost() === 'localhost') {
            return $peticion->getSchemeAndHttpHost();
        }
        if (!preg_match('~\Ahttps://[a-z0-9.-]+(?::[0-9]+)?\z~D', $this->origenConfigurado)) {
            throw new ErrorOAuth('no_configurado', 'El origen configurado requiere HTTPS.');
        }

        return $this->origenConfigurado;
    }

    private function redirectUri(string $origen, string $proveedor): string
    {
        return $origen.'/api/admin/sesion/oauth/'.$proveedor.'/callback';
    }

    private static function aleatorioUrlSeguro(int $bytes): string
    {
        return self::base64Url(random_bytes($bytes));
    }

    private static function base64Url(string $binario): string
    {
        return rtrim(strtr(base64_encode($binario), '+/', '-_'), '=');
    }
}
