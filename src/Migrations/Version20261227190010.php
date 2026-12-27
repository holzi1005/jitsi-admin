<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227190010 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'API v2: give every existing user a public id';
    }

    public function up(Schema $schema): void
    {
        $uuid = $this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform ? 'UUID()' : 'gen_random_uuid()';
        $this->addSql('UPDATE fos_user SET api_id = ' . $uuid . ' WHERE api_id IS NULL');

        $table = $schema->getTable('fos_user');
        $table->modifyColumn('api_id', ['notnull' => true]);
        $table->addUniqueIndex(['api_id'], 'uniq_fos_user_api_id');
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('fos_user');
        $table->dropIndex('uniq_fos_user_api_id');
        $table->modifyColumn('api_id', ['notnull' => false]);
    }
}
