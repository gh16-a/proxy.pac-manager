<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE app_user (id SERIAL NOT NULL PRIMARY KEY, email VARCHAR(180) NOT NULL UNIQUE, password VARCHAR(255) NOT NULL, roles JSON NOT NULL)');
        $this->addSql('CREATE TABLE proxy_server (id SERIAL NOT NULL PRIMARY KEY, name VARCHAR(100) NOT NULL, host VARCHAR(255) NOT NULL, port INT NOT NULL, active BOOLEAN NOT NULL, comment VARCHAR(255) DEFAULT NULL)');
        $this->addSql('CREATE TABLE pac_rule (id SERIAL NOT NULL PRIMARY KEY, pattern VARCHAR(255) NOT NULL, priority INT NOT NULL, proxy_id INT NOT NULL)');
        $this->addSql('CREATE INDEX idx_pac_rule_proxy ON pac_rule (proxy_id)');
        $this->addSql('ALTER TABLE pac_rule ADD CONSTRAINT fk_pac_rule_proxy FOREIGN KEY (proxy_id) REFERENCES proxy_server (id) NOT DEFERRABLE INITIALLY IMMEDIATE ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pac_rule DROP CONSTRAINT fk_pac_rule_proxy');
        $this->addSql('DROP TABLE pac_rule');
        $this->addSql('DROP TABLE proxy_server');
        $this->addSql('DROP TABLE app_user');
    }
}
