<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203000400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Visibilidad configurable para todas las secciones de la portada (hero, método, equipo y nuestro espacio)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE configuracion_portada
                ADD hero_visible BOOLEAN NOT NULL DEFAULT TRUE,
                ADD metodo_visible BOOLEAN NOT NULL DEFAULT TRUE,
                ADD equipo_visible BOOLEAN NOT NULL DEFAULT TRUE,
                ADD nosotras_visible BOOLEAN NOT NULL DEFAULT TRUE
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE configuracion_portada DROP hero_visible, DROP metodo_visible, DROP equipo_visible, DROP nosotras_visible');
    }
}
