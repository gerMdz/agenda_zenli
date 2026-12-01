<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Agrega auditoría de cambio de correo y permisos en eventos_acceso';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE eventos_acceso DROP CONSTRAINT eventos_acceso_tipo_check, ADD CONSTRAINT eventos_acceso_tipo_check CHECK (tipo IN ('INGRESO', 'FALLO', 'DEMORA', 'SALIDA', 'DESBLOQUEO', 'CUENTA_CREADA', 'CUENTA_ACTIVADA', 'CUENTA_DESACTIVADA', 'CLAVE_CAMBIADA', 'EMAIL_CAMBIADO', 'PERMISOS_CAMBIADOS', 'CUENTA_VINCULADA', 'PASSKEY_CREADA', 'PASSKEY_REVOCADA'))");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Se debe conservar la auditoría de cambios de correo y permisos.');
    }
}
