<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261212132929 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE app_user ALTER id DROP DEFAULT');
        $this->addSql('ALTER INDEX IF EXISTS app_user_email_key RENAME TO UNIQ_88BDF3E9E7927C74');
        $this->addSql('ALTER TABLE pac_rule ALTER id DROP DEFAULT');
        $this->addSql('ALTER INDEX IF EXISTS idx_pac_rule_proxy RENAME TO IDX_B70C5F96DB26A4E');
        $this->addSql('ALTER TABLE proxy_server ALTER id DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER INDEX IF EXISTS UNIQ_88BDF3E9E7927C74 RENAME TO app_user_email_key');
        $this->addSql('ALTER INDEX IF EXISTS IDX_B70C5F96DB26A4E RENAME TO idx_pac_rule_proxy');
    }
}
