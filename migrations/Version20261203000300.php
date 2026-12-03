<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Personalización de textos e imágenes por sección del sitio público';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE configuracion_portada
                ADD secciones_contenido JSONB NOT NULL DEFAULT '{}'::jsonb
                CHECK (jsonb_typeof(secciones_contenido) = 'object')
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE portada_imagenes_secciones (
                seccion VARCHAR(32) PRIMARY KEY CHECK (seccion IN ('metodo', 'nosotras', 'solo_imagen')),
                imagen BYTEA NOT NULL,
                imagen_tipo VARCHAR(20) NOT NULL CHECK (imagen_tipo IN ('image/png', 'image/jpeg', 'image/webp')),
                imagen_version CHAR(64) NOT NULL,
                actualizado_por BIGINT NOT NULL REFERENCES usuarios(id),
                actualizado_en TIMESTAMPTZ NOT NULL DEFAULT now(),
                CHECK (octet_length(imagen) BETWEEN 1 AND 4194304)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Se deben conservar los textos e imágenes personalizados de las secciones del sitio.');
    }
}
