<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Amplía la ficha web de servicios y promociones separando el contenido comercial del catálogo operativo de agenda';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE servicios_portada
                ADD titulo_web VARCHAR(120),
                ADD subtitulo_web VARCHAR(160),
                ADD beneficios TEXT,
                ADD indicaciones TEXT,
                ADD duracion_web VARCHAR(80),
                ADD precio_web VARCHAR(80)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE promociones_portada
                ADD titulo_web VARCHAR(120),
                ADD etiqueta_web VARCHAR(60),
                ADD vigencia_texto VARCHAR(120),
                ADD detalle TEXT,
                ADD condiciones TEXT
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Se deben conservar los contenidos comerciales cargados para la web en servicios y promociones.');
    }
}
