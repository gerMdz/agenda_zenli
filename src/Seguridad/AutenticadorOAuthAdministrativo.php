<?php

declare(strict_types=1);

namespace App\Seguridad;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Completa el callback OAuth 2.0 en GET /api/admin/sesion/oauth/{google|facebook}/callback.
 *
 * Al integrarse como autenticador del firewall, Symfony invalida la sesión previa
 * (`session_fixation_strategy: invalidate`) antes de guardar el token autenticado.
 */
final class AutenticadorOAuthAdministrativo extends AbstractAuthenticator
{
    private const PATRON_CALLBACK = '#\A/api/admin/sesion/oauth/(google|facebook)/callback\z#';

    public function __construct(
        private readonly AccesoOAuth $oauth,
        private readonly LimiteIngresos $limite,
        private readonly AuditoriaAccesos $auditoria,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $request->isMethod('GET') && preg_match(self::PATRON_CALLBACK, $request->getPathInfo()) === 1;
    }

    public function authenticate(Request $request): Passport
    {
        preg_match(self::PATRON_CALLBACK, $request->getPathInfo(), $coincidencias);
        $proveedor = $coincidencias[1] ?? '';

        $cuenta = $this->oauth->autenticar($proveedor, $request);

        return new SelfValidatingPassport(new UserBadge($cuenta->email, static fn () => $cuenta));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $usuario = $token->getUser();
        if ($usuario instanceof UsuarioSesion) {
            $this->limite->registrarExito($usuario->email);
            $this->auditoria->registrar('INGRESO', $usuario->id);
        }

        return new RedirectResponse('/admin/agenda', Response::HTTP_FOUND, ['Cache-Control' => 'no-store']);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $codigo = 'invalido';
        if ($exception instanceof ErrorOAuth) {
            $codigo = $exception->codigo;
            if ($exception->registrarFallo) {
                if ($exception->emailLimite !== null) {
                    $this->limite->registrarFallo($exception->emailLimite, $request->getClientIp());
                }
                if ($exception->usuarioId !== null) {
                    $this->auditoria->registrar('FALLO', $exception->usuarioId);
                } elseif ($exception->emailLimite !== null) {
                    $this->auditoria->registrarPorEmail('FALLO', $exception->emailLimite);
                }
            }
        }

        $this->logger?->warning('Ingreso OAuth rechazado.', [
            'codigo' => $codigo,
            'motivo' => $exception->getMessage(),
        ]);

        return new RedirectResponse('/admin?oauth_error='.$codigo, Response::HTTP_FOUND, ['Cache-Control' => 'no-store']);
    }
}
