<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'API v2: public user id, idempotency keys and the tables for shared limits and locks';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('fos_user')->addColumn('api_id', 'string', ['length' => 36, 'notnull' => false]);

        $table = $schema->createTable('api_idempotency_key');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('user_id', 'integer');
        $table->addColumn('room_id', 'integer', ['notnull' => false]);
        $table->addColumn('key_hash', 'string', ['length' => 64]);
        $table->addColumn('request_hash', 'string', ['length' => 64]);
        $table->addColumn('created_at', 'datetime_immutable');
        $table->addColumn('expires_at', 'datetime_immutable');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['user_id', 'key_hash'], 'uniq_api_idempotency_user_key');
        $table->addIndex(['room_id'], 'idx_api_idempotency_room');
        $table->addIndex(['expires_at'], 'idx_api_idempotency_expires_at');
        $table->addForeignKeyConstraint('fos_user', ['user_id'], ['id'], ['onDelete' => 'CASCADE'], 'fk_api_idempotency_user');
        $table->addForeignKeyConstraint('rooms', ['room_id'], ['id'], ['onDelete' => 'SET NULL'], 'fk_api_idempotency_room');

        // Layout given by Symfony\Component\Cache\Adapter\DoctrineDbalAdapter
        if (!$schema->hasTable('cache_items')) {
            $isMySql = $this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
            $table   = $schema->createTable('cache_items');
            $table->addColumn('item_id', $isMySql ? 'binary' : 'string', ['length' => 255]);
            $table->addColumn('item_data', 'blob', ['length' => 16777215]);
            $table->addColumn('item_lifetime', 'integer', ['unsigned' => true, 'notnull' => false]);
            $table->addColumn('item_time', 'integer', ['unsigned' => true]);
            $table->setPrimaryKey(['item_id']);
        }

        // Layout given by Symfony\Component\Lock\Store\DoctrineDbalStore
        if (!$schema->hasTable('lock_keys')) {
            $table = $schema->createTable('lock_keys');
            $table->addColumn('key_id', 'string', ['length' => 64]);
            $table->addColumn('key_token', 'string', ['length' => 44]);
            $table->addColumn('key_expiration', 'integer', ['unsigned' => true]);
            $table->setPrimaryKey(['key_id']);
        }
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('api_idempotency_key');
        $schema->getTable('fos_user')->dropColumn('api_id');
        foreach (['cache_items', 'lock_keys'] as $name) {
            if ($schema->hasTable($name)) {
                $schema->dropTable($name);
            }
        }
    }
}
