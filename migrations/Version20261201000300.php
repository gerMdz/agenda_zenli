<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tabla servicios_portada_espacios para restringir servicios a espacios habilitados';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE servicios_portada_espacios (
                servicio_id INT NOT NULL REFERENCES servicios_portada(id) ON DELETE CASCADE,
                recurso_id BIGINT NOT NULL REFERENCES recursos(id) ON DELETE CASCADE,
                PRIMARY KEY (servicio_id, recurso_id)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_servicios_portada_espacios_recurso ON servicios_portada_espacios (recurso_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS servicios_portada_espacios');
    }
}
