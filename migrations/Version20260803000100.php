<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260803000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add profile image to users';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('user') && !$schema->getTable('user')->hasColumn('profile_image_name')) {
            $this->addSql('ALTER TABLE `user` ADD profile_image_name VARCHAR(255) DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('user') && $schema->getTable('user')->hasColumn('profile_image_name')) {
            $this->addSql('ALTER TABLE `user` DROP profile_image_name');
        }
    }
}
