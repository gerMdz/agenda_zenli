<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'tickets')]
class Ticket
{
    #[ORM\Id, ORM\Column(type: 'bigint'), ORM\GeneratedValue(strategy: 'IDENTITY')]
    public int|string|null $id = null;

    #[ORM\Column(length: 20)]
    public string $tipo;

    #[ORM\Column(length: 20)]
    public string $destino;

    #[ORM\Column(length: 20, options: ['default' => 'abierto'])]
    public string $estado = 'abierto';

    #[ORM\Column(length: 140)]
    public string $asunto;

    #[ORM\Column(length: 4000)]
    public string $descripcion;

    #[ORM\Column(name: 'creado_por', type: 'bigint')]
    public string $creadoPor;

    #[ORM\Column(name: 'creado_en', type: 'instante')]
    public DateTimeImmutable $creadoEn;

    #[ORM\Column(name: 'actualizado_por', type: 'bigint')]
    public string $actualizadoPor;

    #[ORM\Column(name: 'actualizado_en', type: 'instante')]
    public DateTimeImmutable $actualizadoEn;

    #[ORM\Column(name: 'resuelto_en', type: 'instante', nullable: true)]
    public ?DateTimeImmutable $resueltoEn = null;

    #[ORM\Column(name: 'github_issue_numero', type: 'integer', nullable: true)]
    public ?int $githubIssueNumero = null;

    #[ORM\Column(name: 'github_issue_url', length: 255, nullable: true)]
    public ?string $githubIssueUrl = null;

    #[ORM\Column(name: 'github_estado_sync', length: 20, options: ['default' => 'no_aplica'])]
    public string $githubEstadoSync = 'no_aplica';

    #[ORM\Column(name: 'github_ultimo_error', length: 300, nullable: true)]
    public ?string $githubUltimoError = null;

    #[ORM\Column(name: 'github_sincronizado_en', type: 'instante', nullable: true)]
    public ?DateTimeImmutable $githubSincronizadoEn = null;
}
