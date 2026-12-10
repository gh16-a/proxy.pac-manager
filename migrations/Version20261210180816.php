<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210180816 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Seed default DIRECT rules for private IPv4 subnets';
    }

    public function up(Schema $schema): void
    {
        if (($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? getenv('APP_ENV')) === 'test') {
            return;
        }

        $subnets = [
            ['pattern' => '127.0.0.0/8',    'priority' => 10, 'comment' => 'Loopback'],
            ['pattern' => '10.0.0.0/8',     'priority' => 10, 'comment' => 'Private network (Class A)'],
            ['pattern' => '172.16.0.0/12',  'priority' => 10, 'comment' => 'Private network (Class B)'],
            ['pattern' => '192.168.0.0/16', 'priority' => 10, 'comment' => 'Private network (Class C)'],
            ['pattern' => '169.254.0.0/16', 'priority' => 10, 'comment' => 'Link-local (APIPA)'],
        ];

        foreach ($subnets as $subnet) {
            // Вставляем только если такого паттерна ещё нет в таблице
            $exists = (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM pac_rule WHERE pattern = :pattern',
                ['pattern' => $subnet['pattern']]
            );

            if ($exists === 0) {
                $this->addSql(
                    'INSERT INTO pac_rule (id, proxy_id, pattern, priority, updated_at)
                     VALUES (nextval(\'pac_rule_id_seq\'), NULL, :pattern, :priority, NOW())',
                    [
                        'pattern'  => $subnet['pattern'],
                        'priority' => $subnet['priority'],
                    ]
                );
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            "DELETE FROM pac_rule WHERE proxy_id IS NULL AND pattern IN ('127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '169.254.0.0/16')"
        );
    }
}
