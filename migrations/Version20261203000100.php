<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Agrega vigencia a servicios y promociones, y permite asociar una promoción a los turnos internos';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE servicios_portada ADD vigente BOOLEAN NOT NULL DEFAULT TRUE');
        $this->addSql('ALTER TABLE promociones_portada ADD vigente BOOLEAN NOT NULL DEFAULT TRUE');
        $this->addSql(<<<'SQL'
            ALTER TABLE turnos_administrativos
                ADD promocion_id INT REFERENCES promociones_portada(id) ON DELETE SET NULL,
                ADD promocion_nombre VARCHAR(100)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Se deben conservar la vigencia del catálogo y las promociones registradas en turnos.');
    }
}
