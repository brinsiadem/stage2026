<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260803000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add budgets, recurring transactions, currencies and integration fields';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('user')) {
            if (!$schema->getTable('user')->hasColumn('preferred_currency')) {
                $this->addSql("ALTER TABLE `user` ADD preferred_currency VARCHAR(3) NOT NULL DEFAULT 'TND'");
            }

            if (!$schema->getTable('user')->hasColumn('phone_number')) {
                $this->addSql('ALTER TABLE `user` ADD phone_number VARCHAR(30) DEFAULT NULL');
            }
        }

        if ($schema->hasTable('income') && !$schema->getTable('income')->hasColumn('currency')) {
            $this->addSql("ALTER TABLE income ADD currency VARCHAR(3) NOT NULL DEFAULT 'TND'");
        }

        if ($schema->hasTable('expense') && !$schema->getTable('expense')->hasColumn('currency')) {
            $this->addSql("ALTER TABLE expense ADD currency VARCHAR(3) NOT NULL DEFAULT 'TND'");
        }

        if (!$schema->hasTable('budget')) {
            $this->addSql('CREATE TABLE budget (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, category VARCHAR(80) NOT NULL, monthly_limit NUMERIC(12, 2) NOT NULL, month DATE NOT NULL COMMENT \'(DC2Type:date_immutable)\', currency VARCHAR(3) NOT NULL, INDEX IDX_7A44F93FA76ED395 (user_id), UNIQUE INDEX UNIQ_BUDGET_USER_CATEGORY_MONTH (user_id, category, month), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
            $this->addSql('ALTER TABLE budget ADD CONSTRAINT FK_7A44F93FA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id)');
        }

        if (!$schema->hasTable('recurring_transaction')) {
            $this->addSql('CREATE TABLE recurring_transaction (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, type VARCHAR(12) NOT NULL, amount NUMERIC(12, 2) NOT NULL, category VARCHAR(80) NOT NULL, description VARCHAR(255) DEFAULT NULL, frequency VARCHAR(20) NOT NULL, next_run_at DATE NOT NULL, active TINYINT(1) NOT NULL, currency VARCHAR(3) NOT NULL, INDEX IDX_5F5DE2C3A76ED395 (user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
            $this->addSql('ALTER TABLE recurring_transaction ADD CONSTRAINT FK_5F5DE2C3A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id)');
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('recurring_transaction')) {
            $this->addSql('DROP TABLE recurring_transaction');
        }

        if ($schema->hasTable('budget')) {
            $this->addSql('DROP TABLE budget');
        }

        if ($schema->hasTable('expense') && $schema->getTable('expense')->hasColumn('currency')) {
            $this->addSql('ALTER TABLE expense DROP currency');
        }

        if ($schema->hasTable('income') && $schema->getTable('income')->hasColumn('currency')) {
            $this->addSql('ALTER TABLE income DROP currency');
        }

        if ($schema->hasTable('user')) {
            if ($schema->getTable('user')->hasColumn('phone_number')) {
                $this->addSql('ALTER TABLE `user` DROP phone_number');
            }

            if ($schema->getTable('user')->hasColumn('preferred_currency')) {
                $this->addSql('ALTER TABLE `user` DROP preferred_currency');
            }
        }
    }
}
