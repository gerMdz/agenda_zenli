<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tabla profesionales_servicios para asociar servicios habilitados por profesional';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE profesionales_servicios (
                profesional_id BIGINT NOT NULL REFERENCES profesionales(id) ON DELETE CASCADE,
                servicio_id INT NOT NULL REFERENCES servicios_portada(id) ON DELETE CASCADE,
                PRIMARY KEY (profesional_id, servicio_id)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_profesionales_servicios_servicio ON profesionales_servicios (servicio_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS profesionales_servicios');
    }
}
