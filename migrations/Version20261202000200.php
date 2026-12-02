<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Habilita ingreso opcional por Google y Facebook con opt-in por cuenta y vinculación de identidad externa';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE usuarios
                ADD permite_google BOOLEAN NOT NULL DEFAULT FALSE,
                ADD permite_facebook BOOLEAN NOT NULL DEFAULT FALSE,
                ADD google_sub VARCHAR(255) UNIQUE,
                ADD facebook_id VARCHAR(255) UNIQUE
            SQL);

        $this->addSql("ALTER TABLE eventos_acceso DROP CONSTRAINT eventos_acceso_tipo_check, ADD CONSTRAINT eventos_acceso_tipo_check CHECK (tipo IN ('INGRESO', 'FALLO', 'DEMORA', 'SALIDA', 'DESBLOQUEO', 'CUENTA_CREADA', 'CUENTA_ACTIVADA', 'CUENTA_DESACTIVADA', 'CLAVE_CAMBIADA', 'EMAIL_CAMBIADO', 'PERMISOS_CAMBIADOS', 'CUENTA_VINCULADA', 'PASSKEY_CREADA', 'PASSKEY_REVOCADA', 'OAUTH_CAMBIADO'))");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Se deben conservar las vinculaciones de ingreso externo y su auditoría.');
    }
}
