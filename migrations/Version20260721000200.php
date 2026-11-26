<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260721000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Synchronize SmartFinance schema with Doctrine mapping and Messenger transport';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE expense CHANGE description description VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE expense DROP INDEX idx_2d3a8da3a76ed395, ADD INDEX IDX_2D3A8DA6A76ED395 (user_id)');
        $this->addSql('ALTER TABLE goal CHANGE deadline deadline DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE goal DROP INDEX idx_5c2cd4bfa76ed395, ADD INDEX IDX_FCDCEB2EA76ED395 (user_id)');
        $this->addSql('ALTER TABLE income CHANGE description description VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE income DROP INDEX idx_a5f067d3a76ed395, ADD INDEX IDX_3FA862D0A76ED395 (user_id)');
        $this->addSql('ALTER TABLE notification CHANGE created_at created_at DATETIME NOT NULL');
        $this->addSql('ALTER TABLE user CHANGE roles roles JSON NOT NULL, CHANGE profession profession VARCHAR(120) DEFAULT NULL, CHANGE birthdate birthdate DATE DEFAULT NULL, CHANGE created_at created_at DATETIME NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE messenger_messages');
        $this->addSql('ALTER TABLE expense RENAME INDEX IDX_2D3A8DA6A76ED395 TO idx_2d3a8da3a76ed395');
        $this->addSql('ALTER TABLE goal RENAME INDEX IDX_FCDCEB2EA76ED395 TO idx_5c2cd4bfa76ed395');
        $this->addSql('ALTER TABLE income RENAME INDEX IDX_3FA862D0A76ED395 TO idx_a5f067d3a76ed395');
    }
}
