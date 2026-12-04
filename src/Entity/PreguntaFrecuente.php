<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'preguntas_frecuentes')]
class PreguntaFrecuente
{
    #[ORM\Id, ORM\Column(type: 'integer'), ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column(length: 240)]
    public string $pregunta;

    #[ORM\Column(type: 'text')]
    public string $respuesta;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    public bool $visible = true;

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    public int $orden = 0;

    #[ORM\Column(name: 'creado_por', type: 'bigint')]
    public string $creadoPor;

    #[ORM\Column(name: 'creado_en', type: 'instante')]
    public DateTimeImmutable $creadoEn;

    #[ORM\Column(name: 'actualizado_por', type: 'bigint')]
    public string $actualizadoPor;

    #[ORM\Column(name: 'actualizado_en', type: 'instante')]
    public DateTimeImmutable $actualizadoEn;
}
