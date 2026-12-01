<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Soporte de preparación previa y posterior por turno en preparaciones_agenda';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE preparaciones_agenda ADD tipo VARCHAR(12) NOT NULL DEFAULT 'posterior' CHECK (tipo IN ('previa', 'posterior'))");
        $this->addSql(<<<'SQL'
            DO $$ DECLARE nombre text; BEGIN
                SELECT c.conname INTO STRICT nombre
                FROM pg_constraint c
                JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
                WHERE c.conrelid = 'preparaciones_agenda'::regclass
                  AND c.contype = 'u'
                  AND array_length(c.conkey, 1) = 1
                  AND a.attname = 'turno_id';
                EXECUTE format('ALTER TABLE preparaciones_agenda DROP CONSTRAINT %I', nombre);
            END $$
            SQL);
        $this->addSql('ALTER TABLE preparaciones_agenda ADD CONSTRAINT preparaciones_agenda_turno_tipo_key UNIQUE (turno_id, tipo)');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Se deben conservar las preparaciones previas y posteriores y su historial.');
    }
}
