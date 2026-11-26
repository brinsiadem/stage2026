<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260731000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remove credit, score and salary fields from SmartFinance';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('credit_score')) {
            $this->addSql('DROP TABLE credit_score');
        }

        if ($schema->hasTable('loan_simulation')) {
            $this->addSql('DROP TABLE loan_simulation');
        }

        if ($schema->hasTable('user') && $schema->getTable('user')->hasColumn('salary')) {
            $this->addSql('ALTER TABLE `user` DROP salary');
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('user') && !$schema->getTable('user')->hasColumn('salary')) {
            $this->addSql('ALTER TABLE `user` ADD salary NUMERIC(12, 2) NOT NULL DEFAULT 0');
        }
    }
}
