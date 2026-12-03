<?php

declare(strict_types=1);

namespace App\Administracion;

use App\Entity\ServicioPortada;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ServiciosPortada
{
    private Connection $conexion;

    public function __construct(private EntityManagerInterface $entidades)
    {
        $this->conexion = $entidades->getConnection();
    }

    public function listar(): array
    {
        return $this->mapearFilas($this->consulta());
    }

    public function obtener(int $id)
    {
        $servicio = $this->buscar($id);

        return $servicio === null ? false : $this->mapearFilas([$servicio])[0];
    }

    /** @return list<array{id: int, nombre: string, descripcion_corta: string, detalle: string, orden: int, imagen_version: ?string}> */
    public function listarVisibles(): array
    {
        return array_map(fn (ServicioPortada $servicio): array => $this->fila($servicio, true), $this->consulta(true));
    }

    public function imagen(int $id, string $version): array|false
    {
        return $this->conexion->fetchAssociative(
            "SELECT encode(imagen, 'base64') AS contenido, imagen_tipo FROM servicios_portada WHERE id = ? AND imagen_version = ?",
            [$id, $version],
        );
    }

    /** @param array<string, mixed> $fichaWeb */
    public function crear(
        string $nombre,
        string $descripcionCorta,
        string $detalle,
        ?UploadedFile $archivo,
        string $autor,
        array $fichaWeb = [],
    ): int {
        if (str_contains($nombre, "\0") || str_contains($descripcionCorta, "\0") || str_contains($detalle, "\0")) {
            throw new InvalidArgumentException('Revisá los textos ingresados del servicio.');
        }
        $nombre = trim($nombre);
        $descripcionCorta = trim($descripcionCorta);
        $detalle = trim($detalle);

        if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 100) {
            throw new InvalidArgumentException('El nombre debe tener entre 2 y 100 caracteres.');
        }
        if ($descripcionCorta !== '' && (mb_strlen($descripcionCorta) < 5 || mb_strlen($descripcionCorta) > 255)) {
            throw new InvalidArgumentException('La descripción corta debe tener entre 5 y 255 caracteres.');
        }
        if (mb_strlen($detalle) > 5000) {
            throw new InvalidArgumentException('El detalle extenso no puede superar los 5000 caracteres.');
        }
        $web = $this->normalizarFichaWeb($fichaWeb);

        $maxOrden = $this->entidades->createQuery('SELECT MAX(s.orden) FROM App\Entity\ServicioPortada s')->getSingleScalarResult();
        $nuevoOrden = (int) $maxOrden + 1;

        $contenido = null;
        $tipo = null;
        $version = null;

        if ($archivo !== null) {
            if (!$archivo->isValid() || $archivo->getSize() > 4 * 1024 * 1024) {
                throw new InvalidArgumentException('Elegí una sola imagen de hasta 4 MB.');
            }
            $datos = @getimagesize($archivo->getPathname());
            if ($datos === false || !in_array($datos['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
                || $datos[0] < 1 || $datos[1] < 1 || $datos[0] > 6000 || $datos[1] > 6000) {
                throw new InvalidArgumentException('Subí una imagen JPG, PNG o WebP de hasta 6000 píxeles por lado.');
            }
            $bytes = $archivo->getContent();
            $contenido = base64_encode($bytes);
            $tipo = $datos['mime'];
            $version = hash('sha256', $bytes);
        }

        return $this->conexion->transactional(function () use ($nombre, $descripcionCorta, $detalle, $web, $nuevoOrden, $autor, $contenido, $tipo, $version): int {
            $servicio = new ServicioPortada();
            $servicio->nombre = $nombre;
            $servicio->descripcionCorta = $descripcionCorta;
            if ($descripcionCorta === '') {
                $servicio->visible = false;
            }
            $servicio->detalle = $detalle;
            $this->aplicarFichaWeb($servicio, $web);
            $servicio->orden = $nuevoOrden;
            $servicio->imagenVersion = $version;
            $this->auditar($servicio, $autor, true);
            $this->entidades->persist($servicio);
            $this->entidades->flush();
            if ($contenido !== null) {
                $this->guardarImagen($servicio->id, $contenido, $tipo);
            }
            return $servicio->id;
        });
    }

    /** @param array<string, mixed> $fichaWeb */
    public function actualizar(
        int $id,
        ?string $nombre,
        string $descripcionCorta,
        string $detalle,
        ?UploadedFile $archivo,
        bool $eliminarImagen,
        string $autor,
        array $fichaWeb = [],
    ): void {
        $servicio = $this->buscar($id);
        if ($servicio === null) {
            throw new InvalidArgumentException('El servicio no existe.');
        }
        if (($nombre !== null && str_contains($nombre, "\0")) || str_contains($descripcionCorta, "\0") || str_contains($detalle, "\0")) {
            throw new InvalidArgumentException('Revisá los textos ingresados del servicio.');
        }

        $nombre = $nombre === null ? null : trim($nombre);
        $descripcionCorta = trim($descripcionCorta);
        $detalle = trim($detalle);

        if ($nombre !== null && (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 100)) {
            throw new InvalidArgumentException('El nombre debe tener entre 2 y 100 caracteres.');
        }
        if (mb_strlen($descripcionCorta) < 5 || mb_strlen($descripcionCorta) > 255) {
            throw new InvalidArgumentException('La descripción corta debe tener entre 5 y 255 caracteres.');
        }
        if (mb_strlen($detalle) > 5000) {
            throw new InvalidArgumentException('El detalle extenso no puede superar los 5000 caracteres.');
        }
        $web = $this->normalizarFichaWeb($fichaWeb);

        $contenido = null;
        $tipo = null;
        $version = null;

        if ($eliminarImagen) {
            $servicio->imagenVersion = null;
        } elseif ($archivo !== null) {
            if (!$archivo->isValid() || $archivo->getSize() > 4 * 1024 * 1024) {
                throw new InvalidArgumentException('Elegí una sola imagen de hasta 4 MB.');
            }
            $datos = @getimagesize($archivo->getPathname());
            if ($datos === false || !in_array($datos['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
                || $datos[0] < 1 || $datos[1] < 1 || $datos[0] > 6000 || $datos[1] > 6000) {
                throw new InvalidArgumentException('Subí una imagen JPG, PNG o WebP de hasta 6000 píxeles por lado.');
            }
            $bytes = $archivo->getContent();
            $contenido = base64_encode($bytes);
            $tipo = $datos['mime'];
            $version = hash('sha256', $bytes);
            $servicio->imagenVersion = $version;
        }

        $this->conexion->transactional(function () use ($servicio, $nombre, $descripcionCorta, $detalle, $web, $autor, $eliminarImagen, $contenido, $tipo): void {
            if ($nombre !== null) {
                $servicio->nombre = $nombre;
            }
            $servicio->descripcionCorta = $descripcionCorta;
            $servicio->detalle = $detalle;
            $this->aplicarFichaWeb($servicio, $web);
            $this->auditar($servicio, $autor);
            $this->entidades->flush();
            if ($eliminarImagen || $contenido !== null) {
                $this->guardarImagen($servicio->id, $contenido, $tipo);
            }
        });
    }

    public function eliminar(int $id, string $autor): void
    {
        $servicio = $this->buscar($id);
        if ($servicio === null) {
            throw new InvalidArgumentException('El servicio no existe.');
        }

        $this->entidades->remove($servicio);
        $this->entidades->flush();
    }

    public function mover(int $id, int $direccion, string $autor): array
    {
        if (!in_array($direccion, [-1, 1], true)) {
            throw new InvalidArgumentException('La dirección del movimiento no es válida.');
        }

        return $this->conexion->transactional(function (Connection $conexion) use ($id, $direccion, $autor): array {
            $conexion->executeStatement('LOCK TABLE servicios_portada IN SHARE ROW EXCLUSIVE MODE');
            $lista = $this->consulta();
            $indice = array_search($id, array_map(static fn (ServicioPortada $servicio): int => $servicio->id, $lista), true);
            if ($indice === false) {
                throw new InvalidArgumentException('El servicio no existe.');
            }
            $destino = $indice + $direccion;
            if ($destino < 0 || $destino >= count($lista)) {
                throw new InvalidArgumentException('El servicio no se puede mover en esa dirección.');
            }
            [$lista[$indice], $lista[$destino]] = [$lista[$destino], $lista[$indice]];
            foreach ($lista as $orden => $servicio) {
                if ($servicio->orden !== $orden || $orden === $indice || $orden === $destino) {
                    $servicio->orden = $orden;
                    $this->auditar($servicio, $autor);
                }
            }
            $this->entidades->flush();
            return $this->mapearFilas($lista);
        });
    }

    public function cambiarVisibilidad(int $id, bool $visible, string $autor): void
    {
        $this->conexion->transactional(function () use ($id, $visible, $autor): void {
            $servicio = $this->entidades->createQuery('SELECT s FROM App\Entity\ServicioPortada s WHERE s.id = :id')
                ->setParameter('id', $id)->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
            if (!$servicio instanceof ServicioPortada) {
                throw new InvalidArgumentException('El servicio no existe.');
            }
            if ($visible && !$servicio->vigente) {
                throw new InvalidArgumentException('Marcá el servicio como vigente antes de mostrarlo en la portada.');
            }
            if ($visible && mb_strlen($servicio->descripcionCorta) < 5) {
                throw new InvalidArgumentException('Completá la descripción del servicio antes de mostrarlo en la portada.');
            }
            $servicio->visible = $visible;
            $this->auditar($servicio, $autor);
            $this->entidades->flush();
        });
    }

    public function cambiarVigencia(int $id, bool $vigente, string $autor): void
    {
        $this->conexion->transactional(function () use ($id, $vigente, $autor): void {
            // Bloqueo PESSIMISTIC_WRITE en servicios_portada para serializar con AgendaAdministrativa::cargar() (PESSIMISTIC_READ).
            $servicio = $this->entidades->createQuery('SELECT s FROM App\Entity\ServicioPortada s WHERE s.id = :id')
                ->setParameter('id', $id)->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
            if (!$servicio instanceof ServicioPortada) {
                throw new InvalidArgumentException('El servicio no existe.');
            }
            $servicio->vigente = $vigente;
            if (!$vigente) {
                $servicio->visible = false;
            }
            $this->auditar($servicio, $autor);
            $this->entidades->flush();
        });
    }

    /** @param list<string>|null $espaciosIds */
    public function configurar(
        int $id,
        ?int $duracionMinima,
        ?int $profesionalesRequeridos,
        string $autor,
        ?string $nombre = null,
        ?array $espaciosIds = null,
    ): void {
        if (($duracionMinima !== null && ($duracionMinima < 1 || $duracionMinima > 2147483647))
            || ($profesionalesRequeridos !== null && ($profesionalesRequeridos < 1 || $profesionalesRequeridos > 2147483647))) {
            throw new InvalidArgumentException('La duración y la cantidad de profesionales deben ser enteros positivos o null.');
        }
        if ($nombre !== null) {
            $nombre = trim($nombre);
            if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 100) {
                throw new InvalidArgumentException('El nombre debe tener entre 2 y 100 caracteres.');
            }
        }
        $espaciosUnicos = null;
        if ($espaciosIds !== null) {
            if (count($espaciosIds) > 100) {
                throw new InvalidArgumentException('Elegí una lista válida de espacios habilitados.');
            }
            $espaciosUnicos = [];
            foreach ($espaciosIds as $espacioId) {
                if (!is_string($espacioId) || preg_match('/\A[1-9][0-9]{0,17}\z/', $espacioId) !== 1) {
                    throw new InvalidArgumentException('Elegí espacios habilitados válidos.');
                }
                $espaciosUnicos[$espacioId] = $espacioId;
            }
            $espaciosUnicos = array_values($espaciosUnicos);
        }

        $this->conexion->transactional(function () use ($id, $duracionMinima, $profesionalesRequeridos, $autor, $nombre, $espaciosUnicos): void {
            // Bloqueo PESSIMISTIC_WRITE en servicios_portada para serializar con AgendaAdministrativa::cargar() (PESSIMISTIC_READ).
            // La validación sobre recursos es SELECT simple (sin bloqueo de fila), manteniendo el orden global sin ciclos.
            $servicio = $this->entidades->createQuery('SELECT s FROM App\Entity\ServicioPortada s WHERE s.id = :id')
                ->setParameter('id', $id)->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
            if (!$servicio instanceof ServicioPortada) {
                throw new InvalidArgumentException('El servicio no existe.');
            }
            if ($espaciosUnicos !== null) {
                if ($espaciosUnicos !== []) {
                    $activos = $this->conexion->fetchFirstColumn(
                        'SELECT id::text FROM recursos WHERE activo AND id IN (?)',
                        [array_map('intval', $espaciosUnicos)],
                        [ArrayParameterType::INTEGER],
                    );
                    if (count($activos) !== count($espaciosUnicos)) {
                        throw new InvalidArgumentException('Elegí solo espacios activos válidos.');
                    }
                }
                $this->conexion->executeStatement('DELETE FROM servicios_portada_espacios WHERE servicio_id = ?', [$id]);
                foreach ($espaciosUnicos as $recursoId) {
                    $this->conexion->executeStatement(
                        'INSERT INTO servicios_portada_espacios (servicio_id, recurso_id) VALUES (?, ?)',
                        [$id, $recursoId],
                    );
                }
            }
            if ($nombre !== null) {
                $servicio->nombre = $nombre;
            }
            $servicio->duracionMinima = $duracionMinima;
            $servicio->profesionalesRequeridos = $profesionalesRequeridos;
            $this->auditar($servicio, $autor);
            $this->entidades->flush();
        });
    }

    private function consulta(bool $visibles = false): array
    {
        $query = $this->entidades->createQuery('SELECT s FROM App\Entity\ServicioPortada s'.($visibles ? ' WHERE s.visible = true AND s.vigente = true' : '').' ORDER BY s.orden ASC, s.id ASC');
        $query->setHint(Query::HINT_REFRESH, true);
        return $query->getResult();
    }

    private function buscar(int $id): ?ServicioPortada
    {
        $servicio = $this->entidades->find(ServicioPortada::class, $id);
        if ($servicio !== null) {
            $this->entidades->refresh($servicio);
        }
        return $servicio;
    }

    /** @param list<ServicioPortada> $servicios */
    private function mapearFilas(array $servicios): array
    {
        $autores = new NombresAutores($this->conexion);
        $ids = [];
        $servicioIds = [];
        foreach ($servicios as $servicio) {
            $ids[] = $servicio->creadoPor;
            $ids[] = $servicio->actualizadoPor;
            $servicioIds[] = $servicio->id;
        }
        $mapa = $autores->resolver($ids);
        $espacios = $this->espaciosPorServicios($servicioIds);

        return array_map(
            fn (ServicioPortada $servicio): array => $this->fila($servicio, false, $autores, $mapa, $espacios[$servicio->id] ?? []),
            $servicios,
        );
    }

    /**
     * @param list<int> $servicioIds
     * @return array<int, list<string>>
     */
    private function espaciosPorServicios(array $servicioIds): array
    {
        if ($servicioIds === []) {
            return [];
        }
        $mapa = [];
        foreach ($this->conexion->fetchAllAssociative(<<<'SQL'
            SELECT spe.servicio_id, spe.recurso_id::text AS recurso_id
            FROM servicios_portada_espacios spe
            JOIN recursos r ON r.id = spe.recurso_id
            WHERE spe.servicio_id IN (?)
            ORDER BY r.nombre, r.id
            SQL, [$servicioIds], [ArrayParameterType::INTEGER]) as $fila) {
            $mapa[(int) $fila['servicio_id']][] = $fila['recurso_id'];
        }

        return $mapa;
    }

    /** @param list<string> $espaciosIds */
    private function fila(ServicioPortada $servicio, bool $publica = false, ?NombresAutores $autores = null, array $mapa = [], array $espaciosIds = []): array
    {
        $fila = [
            'id' => $servicio->id,
            'nombre' => $servicio->nombre,
            'titulo_web' => $servicio->tituloWeb,
            'subtitulo_web' => $servicio->subtituloWeb,
            'descripcion_corta' => $servicio->descripcionCorta,
            'detalle' => $servicio->detalle,
            'beneficios' => $servicio->beneficios,
            'indicaciones' => $servicio->indicaciones,
            'duracion_web' => $servicio->duracionWeb,
            'precio_web' => $servicio->precioWeb,
            'orden' => $servicio->orden,
            'imagen_version' => $servicio->imagenVersion,
            'duracion_minima' => $servicio->duracionMinima,
            'profesionales_requeridos' => $servicio->profesionalesRequeridos,
            'configuracion_completa' => $servicio->duracionMinima !== null && $servicio->profesionalesRequeridos !== null,
        ];
        if (!$publica) {
            $fila += [
                'visible' => $servicio->visible,
                'vigente' => $servicio->vigente,
                'espacios_ids' => $espaciosIds,
                'actualizado_por' => $servicio->actualizadoPor,
                'actualizado_en' => $servicio->actualizadoEn->format('Y-m-d H:i:s.uP'),
                'auditoria' => ($autores ?? new NombresAutores($this->conexion))->auditoria(
                    $servicio->creadoPor,
                    $servicio->creadoEn,
                    $servicio->actualizadoPor,
                    $servicio->actualizadoEn,
                    $mapa,
                ),
            ];
        }
        return $fila;
    }

    /**
     * @param array<string, mixed> $fichaWeb
     * @return array<string, ?string>
     */
    private function normalizarFichaWeb(array $fichaWeb): array
    {
        $reglas = [
            'titulo_web' => [2, 120, 'El título para la web debe tener entre 2 y 120 caracteres.'],
            'subtitulo_web' => [0, 160, 'El subtítulo para la web no puede superar los 160 caracteres.'],
            'beneficios' => [0, 3000, 'Los beneficios no pueden superar los 3000 caracteres.'],
            'indicaciones' => [0, 3000, 'Las aclaraciones y recomendaciones no pueden superar los 3000 caracteres.'],
            'duracion_web' => [0, 80, 'La duración informada para la web no puede superar los 80 caracteres.'],
            'precio_web' => [0, 80, 'La referencia de valor para la web no puede superar los 80 caracteres.'],
        ];
        $resultado = [];
        foreach ($reglas as $campo => [$min, $max, $error]) {
            if (!array_key_exists($campo, $fichaWeb)) {
                continue;
            }
            $valor = $fichaWeb[$campo];
            if ($valor === null) {
                $resultado[$campo] = null;
                continue;
            }
            if (!is_string($valor) || str_contains($valor, "\0")) {
                throw new InvalidArgumentException($error);
            }
            $limpio = trim($valor);
            if ($limpio === '') {
                $resultado[$campo] = null;
                continue;
            }
            $largo = mb_strlen($limpio);
            if ($largo < $min || $largo > $max) {
                throw new InvalidArgumentException($error);
            }
            $resultado[$campo] = $limpio;
        }
        return $resultado;
    }

    /** @param array<string, ?string> $web */
    private function aplicarFichaWeb(ServicioPortada $servicio, array $web): void
    {
        if (array_key_exists('titulo_web', $web)) {
            $servicio->tituloWeb = $web['titulo_web'];
        }
        if (array_key_exists('subtitulo_web', $web)) {
            $servicio->subtituloWeb = $web['subtitulo_web'];
        }
        if (array_key_exists('beneficios', $web)) {
            $servicio->beneficios = $web['beneficios'];
        }
        if (array_key_exists('indicaciones', $web)) {
            $servicio->indicaciones = $web['indicaciones'];
        }
        if (array_key_exists('duracion_web', $web)) {
            $servicio->duracionWeb = $web['duracion_web'];
        }
        if (array_key_exists('precio_web', $web)) {
            $servicio->precioWeb = $web['precio_web'];
        }
    }

    private function auditar(ServicioPortada $servicio, string $autor, bool $creacion = false): void
    {
        $ahora = new DateTimeImmutable();
        if ($creacion) {
            $servicio->creadoPor = $autor;
            $servicio->creadoEn = $ahora;
        }
        $servicio->actualizadoPor = $autor;
        $servicio->actualizadoEn = $ahora;
    }

    private function guardarImagen(int $id, ?string $contenido, ?string $tipo): void
    {
        $this->conexion->executeStatement("UPDATE servicios_portada SET imagen = decode(?, 'base64'), imagen_tipo = ? WHERE id = ?", [$contenido, $tipo, $id]);
    }
}
