<?php

declare(strict_types=1);

namespace App\Controller;

use App\Seguridad\AccesoOAuth;
use App\Seguridad\ErrorOAuth;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/sesion/oauth')]
final readonly class OAuthAdministracionController
{
    public function __construct(private AccesoOAuth $oauth)
    {
    }

    #[Route('/{proveedor}', requirements: ['proveedor' => 'google|facebook'], methods: ['GET'])]
    public function iniciar(string $proveedor, Request $peticion): RedirectResponse
    {
        try {
            $url = $this->oauth->iniciar($proveedor, $peticion);
        } catch (ErrorOAuth $error) {
            return new RedirectResponse('/admin?oauth_error='.$error->codigo, Response::HTTP_FOUND, ['Cache-Control' => 'no-store']);
        }

        return new RedirectResponse($url, Response::HTTP_FOUND, ['Cache-Control' => 'no-store']);
    }

    /** El callback es interceptado por AutenticadorOAuthAdministrativo antes de llegar aquí. */
    #[Route('/{proveedor}/callback', requirements: ['proveedor' => 'google|facebook'], methods: ['GET'])]
    public function callback(): RedirectResponse
    {
        return new RedirectResponse('/admin?oauth_error=invalido', Response::HTTP_FOUND, ['Cache-Control' => 'no-store']);
    }
}
