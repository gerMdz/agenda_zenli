<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'tickets_respuestas')]
class TicketRespuesta
{
    #[ORM\Id, ORM\Column(type: 'bigint'), ORM\GeneratedValue(strategy: 'IDENTITY')]
    public int|string|null $id = null;

    #[ORM\ManyToOne(targetEntity: Ticket::class)]
    #[ORM\JoinColumn(name: 'ticket_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    public Ticket $ticket;

    #[ORM\Column(name: 'autor_id', type: 'bigint')]
    public string $autorId;

    #[ORM\Column(length: 2000)]
    public string $texto;

    #[ORM\Column(name: 'creado_en', type: 'instante')]
    public DateTimeImmutable $creadoEn;
}
