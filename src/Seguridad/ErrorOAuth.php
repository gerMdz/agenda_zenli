<?php

declare(strict_types=1);

namespace App\Seguridad;

use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Throwable;

final class ErrorOAuth extends AuthenticationException
{
    public const CODIGOS = [
        'cancelado',
        'no_autorizado',
        'invalido',
        'no_configurado',
        'demora',
        'error_proveedor',
    ];

    public readonly string $codigo;

    public function __construct(
        string $codigo,
        string $motivo = '',
        public readonly bool $registrarFallo = false,
        public readonly ?string $usuarioId = null,
        public readonly ?string $emailLimite = null,
        ?Throwable $previous = null,
    ) {
        $this->codigo = in_array($codigo, self::CODIGOS, true) ? $codigo : 'invalido';
        parent::__construct($motivo !== '' ? $motivo : $this->codigo, 0, $previous);
    }

    public function getMessageKey(): string
    {
        return $this->codigo;
    }
}
