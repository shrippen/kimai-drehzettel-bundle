<?php

declare(strict_types=1);

namespace DrehzettelBundle\Migrations;

use App\Doctrine\AbstractMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261222000000 extends AbstractMigration
{
    private const TABLE = 'kimai2_ext_drehzettel_azv_day';

    public function getDescription(): string
    {
        return 'DrehzettelBundle: AZV days taken';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable(self::TABLE)) {
            return;
        }

        $table = $schema->createTable(self::TABLE);
        $table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
        $table->addColumn('engagement_id', 'integer', ['notnull' => true]);
        $table->addColumn('date', 'date_immutable', ['notnull' => true]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['engagement_id', 'date'], 'uniq_drehzettel_azv_day');
        $table->addForeignKeyConstraint('kimai2_ext_drehzettel_engagement', ['engagement_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_DREHZETTEL_AZV_DAY_ENGAGEMENT');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable(self::TABLE);
    }
}
