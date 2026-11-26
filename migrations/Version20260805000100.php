<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260805000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add temporary user bans';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('user') && !$schema->getTable('user')->hasColumn('banned_until')) {
            $this->addSql('ALTER TABLE `user` ADD banned_until DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('user') && $schema->getTable('user')->hasColumn('banned_until')) {
            $this->addSql('ALTER TABLE `user` DROP banned_until');
        }
    }
}
