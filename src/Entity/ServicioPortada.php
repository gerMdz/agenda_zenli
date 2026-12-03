<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'servicios_portada')]
class ServicioPortada
{
    #[ORM\Id, ORM\Column(type: 'integer'), ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column(length: 100)]
    public string $nombre;

    #[ORM\Column(name: 'titulo_web', length: 120, nullable: true)]
    public ?string $tituloWeb = null;

    #[ORM\Column(name: 'subtitulo_web', length: 160, nullable: true)]
    public ?string $subtituloWeb = null;

    #[ORM\Column(name: 'descripcion_corta', length: 255)]
    public string $descripcionCorta;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $detalle = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $beneficios = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $indicaciones = null;

    #[ORM\Column(name: 'duracion_web', length: 80, nullable: true)]
    public ?string $duracionWeb = null;

    #[ORM\Column(name: 'precio_web', length: 80, nullable: true)]
    public ?string $precioWeb = null;

    #[ORM\Column(type: 'integer')]
    public int $orden = 0;

    #[ORM\Column(type: 'boolean')]
    public bool $visible = true;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    public bool $vigente = true;

    #[ORM\Column(name: 'imagen_version', length: 64, nullable: true)]
    public ?string $imagenVersion = null;

    #[ORM\Column(name: 'creado_por', length: 100, nullable: true)]
    public ?string $creadoPor = null;

    #[ORM\Column(name: 'creado_en', type: 'instante', nullable: true)]
    public ?DateTimeImmutable $creadoEn = null;

    #[ORM\Column(name: 'actualizado_por', length: 100)]
    public string $actualizadoPor;

    #[ORM\Column(name: 'actualizado_en', type: 'instante')]
    public DateTimeImmutable $actualizadoEn;

    #[ORM\Column(name: 'duracion_minima', type: 'integer', nullable: true)]
    public ?int $duracionMinima = null;

    #[ORM\Column(name: 'profesionales_requeridos', type: 'integer', nullable: true)]
    public ?int $profesionalesRequeridos = null;
}