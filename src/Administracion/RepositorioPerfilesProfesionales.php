<?php

declare(strict_types=1);

namespace App\Administracion;

use App\Entity\Profesional;
use App\Entity\UsuarioInterno;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class RepositorioPerfilesProfesionales
{
    public function __construct(private EntityManagerInterface $entidades) {}

    /** @param list<string>|null $serviciosIds */
    public function crear(string $nombre, ?string $autor = null, ?array $serviciosIds = null): string
    {
        return TransaccionEntidades::ejecutar($this->entidades, function () use ($nombre, $autor, $serviciosIds): string {
            $conexion = $this->entidades->getConnection();
            if ($serviciosIds !== null && $serviciosIds !== []) {
                $this->bloquearServiciosExistentes($conexion, $serviciosIds);
            }
            $profesional = new Profesional($nombre, $autor);
            $this->entidades->persist($profesional);
            $this->entidades->flush();
            if ($serviciosIds !== null && $serviciosIds !== []) {
                $this->reemplazarServicios($conexion, $profesional->id(), $serviciosIds);
            }

            return $profesional->id();
        });
    }

    public function listar(): array
    {
        // Se leen solo las columnas necesarias: la cuenta interna no se carga completa en memoria.
        $profesionales = $this->entidades->createQuery(<<<'DQL'
            SELECT p.id AS id, p.nombre AS nombre, p.activa AS activa, u.id AS usuario_id, u.email AS email, u.activo AS cuenta_activa, u.roles AS roles,
                   u.permiteGoogle AS permite_google, u.permiteFacebook AS permite_facebook, u.googleSub AS google_sub, u.facebookId AS facebook_id,
                   p.creadoPor AS creado_por, p.creadoEn AS creado_en, p.actualizadoPor AS actualizado_por, p.actualizadoEn AS actualizado_en
            FROM App\Entity\Profesional p LEFT JOIN p.usuario u ORDER BY p.nombre, p.id
            DQL)->getArrayResult();

        $conexion = $this->entidades->getConnection();
        $autores = new NombresAutores($conexion);
        $ids = [];
        foreach ($profesionales as $p) {
            $ids[] = $p['creado_por'];
            $ids[] = $p['actualizado_por'];
        }
        $mapa = $autores->resolver($ids);

        $clavesPorUsuario = [];
        $usuarioIds = array_values(array_unique(array_filter(array_map(
            static fn (array $p): ?string => $p['usuario_id'] === null ? null : (string) $p['usuario_id'],
            $profesionales,
        ))));
        if ($usuarioIds !== []) {
            $placeholders = implode(', ', array_fill(0, count($usuarioIds), '?'));
            foreach ($conexion->fetchAllAssociative(
                "SELECT usuario_id::text AS usuario_id, COUNT(*)::int AS total FROM claves_acceso WHERE usuario_id IN ($placeholders) GROUP BY usuario_id",
                $usuarioIds,
            ) as $filaClave) {
                $clavesPorUsuario[$filaClave['usuario_id']] = (int) $filaClave['total'];
            }
        }

        $serviciosPorProfesional = [];
        foreach ($conexion->fetchAllAssociative(<<<'SQL'
            SELECT ps.profesional_id::text AS profesional_id, ps.servicio_id::text AS servicio_id
            FROM profesionales_servicios ps
            JOIN servicios_portada s ON s.id = ps.servicio_id
            ORDER BY s.orden, s.nombre, s.id
            SQL) as $filaServicio) {
            $serviciosPorProfesional[$filaServicio['profesional_id']][] = $filaServicio['servicio_id'];
        }

        return array_map(static fn (array $p): array => [
            'id' => (string) $p['id'], 'nombre' => $p['nombre'], 'activa' => $p['activa'],
            'tiene_cuenta' => $p['usuario_id'] !== null,
            'admin' => $p['roles'] !== null && UsuarioInterno::rolesAdministrativos($p['roles']),
            'usuario_id' => $p['usuario_id'] === null ? null : (string) $p['usuario_id'],
            'email' => $p['email'],
            'cuenta_activa' => $p['cuenta_activa'],
            'permite_google' => (bool) ($p['permite_google'] ?? false),
            'permite_facebook' => (bool) ($p['permite_facebook'] ?? false),
            'google_vinculado' => $p['google_sub'] !== null,
            'facebook_vinculado' => $p['facebook_id'] !== null,
            'claves_acceso' => $p['usuario_id'] === null ? 0 : ($clavesPorUsuario[(string) $p['usuario_id']] ?? 0),
            'servicios_ids' => $serviciosPorProfesional[(string) $p['id']] ?? [],
            'auditoria' => $autores->auditoria($p['creado_por'], $p['creado_en'], $p['actualizado_por'], $p['actualizado_en'], $mapa),
        ], $profesionales);
    }

    /** @param list<string>|null $serviciosIds */
    public function renombrar(string $id, string $nombre, ?string $autor = null, ?array $serviciosIds = null): void
    {
        $conexion = $this->entidades->getConnection();
        TransaccionEntidades::ejecutar($this->entidades, function () use ($conexion, $id, $nombre, $autor, $serviciosIds): void {
            // Orden de bloqueos compartido con AgendaAdministrativa: servicios_portada (FOR SHARE) -> profesionales (FOR UPDATE).
            if ($serviciosIds !== null && $serviciosIds !== []) {
                $this->bloquearServiciosExistentes($conexion, $serviciosIds);
            }
            $profesional = $this->buscar($id, true);
            $profesional->renombrar($nombre, $autor);
            if ($serviciosIds !== null) {
                $this->reemplazarServicios($conexion, $id, $serviciosIds);
            }
        });
    }

    public function cambiarEstado(string $id, bool $activa, ?string $autor = null): void
    {
        $conexion = $this->entidades->getConnection();
        TransaccionEntidades::ejecutar($this->entidades, function () use ($conexion, $id, $activa, $autor): void {
            $conexion->executeStatement('LOCK TABLE recursos IN EXCLUSIVE MODE');
            $profesional = $this->buscar($id, true);
            if (!$activa && $conexion->fetchOne('SELECT 1 FROM ocupaciones_profesionales WHERE profesional_id = ? AND fin > statement_timestamp() LIMIT 1', [$id]) !== false) {
                throw new HttpException(409, 'La profesional tiene ocupaciones en curso o futuras.');
            }
            $profesional->cambiarEstado($activa, $autor);
        });
    }

    /** @param list<string> $serviciosIds */
    private function bloquearServiciosExistentes(Connection $conexion, array $serviciosIds): void
    {
        $ordenados = array_map('intval', $serviciosIds);
        sort($ordenados, SORT_NUMERIC);
        $placeholders = implode(', ', array_fill(0, count($ordenados), '?'));
        $existentes = $conexion->fetchFirstColumn(
            "SELECT id FROM servicios_portada WHERE id IN ($placeholders) ORDER BY id FOR SHARE",
            $ordenados,
        );
        if (count($existentes) !== count($ordenados)) {
            throw new InvalidArgumentException('Elegí servicios válidos del catálogo.');
        }
    }

    /** @param list<string> $serviciosIds */
    private function reemplazarServicios(Connection $conexion, string $profesionalId, array $serviciosIds): void
    {
        $conexion->executeStatement('DELETE FROM profesionales_servicios WHERE profesional_id = ?', [$profesionalId]);
        foreach ($serviciosIds as $servicioId) {
            $conexion->executeStatement(
                'INSERT INTO profesionales_servicios (profesional_id, servicio_id) VALUES (?, ?)',
                [$profesionalId, (int) $servicioId],
            );
        }
    }

    private function buscar(string $id, bool $bloquear = false): Profesional
    {
        $profesional = $this->entidades->find(Profesional::class, $id);
        if ($profesional === null) {
            throw new HttpException(404, 'La profesional no existe.');
        }
        $this->entidades->refresh($profesional, $bloquear ? LockMode::PESSIMISTIC_WRITE : null);

        return $profesional;
    }
}