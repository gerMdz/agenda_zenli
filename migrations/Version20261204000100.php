<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Preguntas frecuentes del sitio público y visibilidad de su sección en portada';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE configuracion_portada ADD preguntas_visible BOOLEAN NOT NULL DEFAULT TRUE');
        $this->addSql(<<<'SQL'
            CREATE TABLE preguntas_frecuentes (
                id SERIAL PRIMARY KEY,
                pregunta VARCHAR(240) NOT NULL CHECK (char_length(btrim(pregunta)) >= 4),
                respuesta TEXT NOT NULL CHECK (char_length(btrim(respuesta)) >= 4),
                visible BOOLEAN NOT NULL DEFAULT TRUE,
                orden INTEGER NOT NULL DEFAULT 0 CHECK (orden >= 0),
                creado_por BIGINT NOT NULL REFERENCES usuarios(id),
                creado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                actualizado_por BIGINT NOT NULL REFERENCES usuarios(id),
                actualizado_en TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            SQL);
        $this->addSql('CREATE INDEX idx_preguntas_frecuentes_orden ON preguntas_frecuentes (orden, id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE preguntas_frecuentes');
        $this->addSql('ALTER TABLE configuracion_portada DROP preguntas_visible');
    }
}
