<?php

declare(strict_types=1);

namespace App\Repository;

use App\Administracion\ConfiguracionPortada;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ConfiguracionPortadaRepository
{
    public function __construct(private EntityManagerInterface $entidades)
    {
    }

    public function consultar(): array
    {
        return $this->entidades->createQuery('SELECT p.telefono AS telefono, p.imagenVersion AS imagen_version, p.instagram AS instagram, p.facebook AS facebook, p.direccion AS direccion, p.horarios AS horarios, p.soloImagen AS solo_imagen, p.heroVisible AS hero_visible, p.metodoVisible AS metodo_visible, p.serviciosVisible AS servicios_visible, p.promocionesVisible AS promociones_visible, p.equipoVisible AS equipo_visible, p.nosotrasVisible AS nosotras_visible, p.preguntasVisible AS preguntas_visible, p.ubicacionVisible AS ubicacion_visible, p.horariosVisible AS horarios_visible, p.consultasVisible AS consultas_visible, p.seccionesContenido AS secciones_contenido FROM App\Entity\ConfiguracionPortada p WHERE p.id = 1')->getOneOrNullResult() ?? [];
    }

    /** @return array<string, string> */
    public function imagenesSecciones(): array
    {
        $filas = $this->entidades->getConnection()->fetchAllAssociative('SELECT seccion, imagen_version FROM portada_imagenes_secciones');
        $mapa = [];
        foreach ($filas as $fila) {
            $mapa[(string) $fila['seccion']] = trim((string) $fila['imagen_version']);
        }

        return $mapa;
    }

    public function consultarAuditoria(): ?array
    {
        $fila = $this->entidades->createQuery('SELECT p.actualizadoPor AS actualizado_por, p.actualizadoEn AS actualizado_en FROM App\Entity\ConfiguracionPortada p WHERE p.id = 1')->getOneOrNullResult();
        if ($fila === null) {
            return null;
        }
        $autores = new \App\Administracion\NombresAutores($this->entidades->getConnection());
        $mapa = $autores->resolver([$fila['actualizado_por']]);

        return $autores->ultimaModificacion($fila['actualizado_por'], $fila['actualizado_en'], $mapa);
    }

    public function imagen(string $version): array|false
    {
        return $this->entidades->getConnection()->fetchAssociative("SELECT encode(imagen, 'base64') AS contenido, imagen_tipo FROM configuracion_portada WHERE id = 1 AND imagen_version = ?", [$version]);
    }

    public function imagenSeccion(string $seccion, string $version): array|false
    {
        return $this->entidades->getConnection()->fetchAssociative(
            "SELECT encode(imagen, 'base64') AS contenido, imagen_tipo FROM portada_imagenes_secciones WHERE seccion = ? AND imagen_version = ?",
            [$seccion, $version],
        );
    }

    public function actualizar(array $campos, string $autor, ?array $imagen = null): void
    {
        $conexion = $this->entidades->getConnection();
        $conexion->transactional(function () use ($conexion, $campos, $autor, $imagen): void {
            $conexion->executeStatement('INSERT INTO configuracion_portada (id, telefono, actualizado_por, direccion, horarios) VALUES (1, ?, ?, ?, ?) ON CONFLICT (id) DO NOTHING', [ConfiguracionPortada::TELEFONO_INICIAL, $autor, ConfiguracionPortada::DIRECCION_INICIAL, ConfiguracionPortada::HORARIOS_INICIALES]);
            $fecha = new \DateTimeImmutable($conexion->fetchOne('SELECT statement_timestamp()'));
            $asignaciones = ['p.actualizadoPor = :autor', 'p.actualizadoEn = :fecha'];
            foreach ($campos as $campo => $valor) {
                $asignaciones[] = "p.$campo = :$campo";
            }
            $consulta = $this->entidades->createQuery('UPDATE App\Entity\ConfiguracionPortada p SET '.implode(', ', $asignaciones).' WHERE p.id = 1')
                ->setParameter('autor', $autor)->setParameter('fecha', $fecha);
            foreach ($campos as $campo => $valor) {
                $consulta->setParameter($campo, $valor);
            }
            $consulta->execute();
            if ($imagen !== null) {
                $conexion->executeStatement("UPDATE configuracion_portada SET imagen = decode(?, 'base64'), imagen_tipo = ?, imagen_version = ? WHERE id = 1", $imagen);
            }
        });
    }

    /**
     * @param array<string, string> $textos
     * @param ?array{0: string, 1: string, 2: string} $imagen
     */
    public function actualizarSeccion(
        string $seccion,
        array $textos,
        bool $restaurarTextos,
        string $autor,
        ?array $imagen = null,
        bool $eliminarImagen = false,
    ): void {
        $conexion = $this->entidades->getConnection();
        $conexion->transactional(function () use ($conexion, $seccion, $textos, $restaurarTextos, $autor, $imagen, $eliminarImagen): void {
            $conexion->executeStatement(
                'INSERT INTO configuracion_portada (id, telefono, actualizado_por, direccion, horarios) VALUES (1, ?, ?, ?, ?) ON CONFLICT (id) DO NOTHING',
                [ConfiguracionPortada::TELEFONO_INICIAL, $autor, ConfiguracionPortada::DIRECCION_INICIAL, ConfiguracionPortada::HORARIOS_INICIALES],
            );
            $actualRaw = $conexion->fetchOne('SELECT secciones_contenido::text FROM configuracion_portada WHERE id = 1 FOR UPDATE');
            $actual = is_string($actualRaw) ? json_decode($actualRaw, true) : [];
            if (!is_array($actual)) {
                $actual = [];
            }

            if ($restaurarTextos || $textos === []) {
                unset($actual[$seccion]);
            } else {
                $actual[$seccion] = $textos;
            }

            $json = json_encode($actual === [] ? (object) [] : $actual, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $conexion->executeStatement(
                'UPDATE configuracion_portada SET secciones_contenido = ?::jsonb, actualizado_por = ?, actualizado_en = statement_timestamp() WHERE id = 1',
                [$json, $autor],
            );

            if ($seccion === 'hero') {
                if ($imagen !== null) {
                    $conexion->executeStatement("UPDATE configuracion_portada SET imagen = decode(?, 'base64'), imagen_tipo = ?, imagen_version = ? WHERE id = 1", $imagen);
                } elseif ($eliminarImagen) {
                    $conexion->executeStatement('UPDATE configuracion_portada SET imagen = NULL, imagen_tipo = NULL, imagen_version = NULL WHERE id = 1');
                }
            } elseif (in_array($seccion, ConfiguracionPortada::SECCIONES_CON_IMAGEN_PROPIA, true)) {
                if ($imagen !== null) {
                    $conexion->executeStatement(
                        "INSERT INTO portada_imagenes_secciones (seccion, imagen, imagen_tipo, imagen_version, actualizado_por, actualizado_en)
                         VALUES (?, decode(?, 'base64'), ?, ?, ?, statement_timestamp())
                         ON CONFLICT (seccion) DO UPDATE
                         SET imagen = EXCLUDED.imagen,
                             imagen_tipo = EXCLUDED.imagen_tipo,
                             imagen_version = EXCLUDED.imagen_version,
                             actualizado_por = EXCLUDED.actualizado_por,
                             actualizado_en = EXCLUDED.actualizado_en",
                        [$seccion, $imagen[0], $imagen[1], $imagen[2], $autor],
                    );
                } elseif ($eliminarImagen) {
                    $conexion->executeStatement('DELETE FROM portada_imagenes_secciones WHERE seccion = ?', [$seccion]);
                }
            }
        });
    }
}