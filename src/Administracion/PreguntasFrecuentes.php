<?php

declare(strict_types=1);

namespace App\Administracion;

use App\Entity\PreguntaFrecuente;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

final readonly class PreguntasFrecuentes
{
    public function __construct(private EntityManagerInterface $entidades)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listar(bool $publicas = false): array
    {
        $columnas = 'p.id AS id, p.pregunta AS pregunta, p.respuesta AS respuesta, p.orden AS orden';
        if (!$publicas) {
            $columnas .= ', p.visible AS visible, p.creadoPor AS creado_por, p.creadoEn AS creado_en, p.actualizadoPor AS actualizado_por, p.actualizadoEn AS actualizado_en';
        }
        $dql = "SELECT $columnas FROM App\\Entity\\PreguntaFrecuente p";
        if ($publicas) {
            $dql .= ' WHERE p.visible = true';
        }
        $filas = $this->entidades->createQuery($dql.' ORDER BY p.orden ASC, p.id ASC')->getArrayResult();

        if (!$publicas) {
            $autores = new NombresAutores($this->entidades->getConnection());
            $ids = [];
            foreach ($filas as $fila) {
                $ids[] = $fila['creado_por'] ?? null;
                $ids[] = $fila['actualizado_por'] ?? null;
            }
            $mapa = $autores->resolver($ids);
            foreach ($filas as &$fila) {
                $fila['auditoria'] = $autores->auditoria(
                    $fila['creado_por'] ?? null,
                    $fila['creado_en'] ?? null,
                    $fila['actualizado_por'] ?? null,
                    $fila['actualizado_en'] ?? null,
                    $mapa,
                );
                unset($fila['creado_por'], $fila['creado_en']);
                if (isset($fila['actualizado_en']) && $fila['actualizado_en'] instanceof \DateTimeInterface) {
                    $fila['actualizado_en'] = $fila['actualizado_en']->format('Y-m-d H:i:s.uP');
                }
            }
            unset($fila);
        }

        return $filas;
    }

    public function guardar(?int $id, array $datos, string $autor): void
    {
        $pregunta = $datos['pregunta'] ?? null;
        $respuesta = $datos['respuesta'] ?? null;
        if (!is_string($pregunta) || !is_string($respuesta) || str_contains($pregunta, "\0") || str_contains($respuesta, "\0")) {
            throw new InvalidArgumentException('Completá la pregunta y la respuesta.');
        }

        $pregunta = trim(preg_replace('/\s+/', ' ', $pregunta));
        $respuesta = trim(str_replace(["\r\n", "\r"], "\n", $respuesta));

        if (mb_strlen($pregunta) < 4 || mb_strlen($pregunta) > 240) {
            throw new InvalidArgumentException('La pregunta debe tener entre 4 y 240 caracteres.');
        }
        if (mb_strlen($respuesta) < 4 || mb_strlen($respuesta) > 2500) {
            throw new InvalidArgumentException('La respuesta debe tener entre 4 y 2500 caracteres.');
        }

        $visible = null;
        if (array_key_exists('visible', $datos)) {
            if (!is_bool($datos['visible'])) {
                throw new InvalidArgumentException('Indicá si la pregunta queda visible u oculta.');
            }
            $visible = $datos['visible'];
        }

        $conexion = $this->entidades->getConnection();
        if ($id === null) {
            $conexion->transactional(function () use ($conexion, $pregunta, $respuesta, $visible, $autor): void {
                $conexion->executeStatement('LOCK TABLE preguntas_frecuentes IN SHARE ROW EXCLUSIVE MODE');
                $maximo = $this->entidades->createQuery('SELECT MAX(p.orden) FROM App\Entity\PreguntaFrecuente p')->getSingleScalarResult();
                $ahora = new DateTimeImmutable((string) $conexion->fetchOne('SELECT statement_timestamp()'));
                $item = new PreguntaFrecuente();
                $item->pregunta = $pregunta;
                $item->respuesta = $respuesta;
                $item->visible = $visible ?? true;
                $item->orden = $maximo === null ? 0 : (int) $maximo + 1;
                $item->creadoPor = $autor;
                $item->creadoEn = $ahora;
                $item->actualizadoPor = $autor;
                $item->actualizadoEn = $ahora;
                $this->entidades->persist($item);
                $this->entidades->flush();
            });
            return;
        }

        $conexion->transactional(function () use ($conexion, $id, $pregunta, $respuesta, $visible, $autor): void {
            $ahora = new DateTimeImmutable((string) $conexion->fetchOne('SELECT statement_timestamp()'));
            $asignaciones = ['p.pregunta = :pregunta', 'p.respuesta = :respuesta', 'p.actualizadoPor = :autor', 'p.actualizadoEn = :fecha'];
            if ($visible !== null) {
                $asignaciones[] = 'p.visible = :visible';
            }
            $consulta = $this->entidades->createQuery('UPDATE App\Entity\PreguntaFrecuente p SET '.implode(', ', $asignaciones).' WHERE p.id = :id')
                ->setParameter('pregunta', $pregunta)
                ->setParameter('respuesta', $respuesta)
                ->setParameter('autor', $autor)
                ->setParameter('fecha', $ahora)
                ->setParameter('id', $id);
            if ($visible !== null) {
                $consulta->setParameter('visible', $visible);
            }
            if ($consulta->execute() === 0) {
                throw new InvalidArgumentException('La pregunta indicada no existe.');
            }
        });
    }

    public function visibilidad(int $id, bool $visible, string $autor): void
    {
        $conexion = $this->entidades->getConnection();
        $conexion->transactional(function () use ($conexion, $id, $visible, $autor): void {
            $ahora = new DateTimeImmutable((string) $conexion->fetchOne('SELECT statement_timestamp()'));
            $actualizadas = $this->entidades->createQuery('UPDATE App\Entity\PreguntaFrecuente p SET p.visible = :visible, p.actualizadoPor = :autor, p.actualizadoEn = :fecha WHERE p.id = :id')
                ->setParameter('visible', $visible)
                ->setParameter('autor', $autor)
                ->setParameter('fecha', $ahora)
                ->setParameter('id', $id)
                ->execute();
            if ($actualizadas === 0) {
                throw new InvalidArgumentException('La pregunta indicada no existe.');
            }
        });
    }

    /** @return list<array<string, mixed>> */
    public function mover(int $id, int $direccion, string $autor): array
    {
        if (!in_array($direccion, [-1, 1], true)) {
            throw new InvalidArgumentException('La dirección del movimiento no es válida.');
        }

        $conexion = $this->entidades->getConnection();
        $conexion->transactional(function () use ($conexion, $id, $direccion, $autor): void {
            $conexion->executeStatement('LOCK TABLE preguntas_frecuentes IN SHARE ROW EXCLUSIVE MODE');
            $filas = $conexion->fetchAllAssociative('SELECT id FROM preguntas_frecuentes ORDER BY orden ASC, id ASC');
            $ids = array_map(static fn (array $f): int => (int) $f['id'], $filas);
            $indice = array_search($id, $ids, true);
            if ($indice === false) {
                throw new InvalidArgumentException('La pregunta indicada no existe.');
            }
            $destino = $indice + $direccion;
            if ($destino < 0 || $destino >= count($ids)) {
                return;
            }
            [$ids[$indice], $ids[$destino]] = [$ids[$destino], $ids[$indice]];
            foreach ($ids as $pos => $filaId) {
                $conexion->executeStatement(
                    'UPDATE preguntas_frecuentes SET orden = ?, actualizado_por = ?, actualizado_en = statement_timestamp() WHERE id = ?',
                    [$pos, $autor, $filaId],
                );
            }
        });

        return $this->listar();
    }

    public function eliminar(int $id): void
    {
        $conexion = $this->entidades->getConnection();
        $conexion->transactional(function () use ($conexion, $id): void {
            $conexion->executeStatement('LOCK TABLE preguntas_frecuentes IN SHARE ROW EXCLUSIVE MODE');
            $eliminadas = $conexion->executeStatement('DELETE FROM preguntas_frecuentes WHERE id = ?', [$id]);
            if ($eliminadas === 0) {
                throw new InvalidArgumentException('La pregunta indicada no existe.');
            }
            $filas = $conexion->fetchAllAssociative('SELECT id FROM preguntas_frecuentes ORDER BY orden ASC, id ASC');
            foreach ($filas as $pos => $fila) {
                $conexion->executeStatement('UPDATE preguntas_frecuentes SET orden = ? WHERE id = ?', [$pos, (int) $fila['id']]);
            }
        });
    }
}
