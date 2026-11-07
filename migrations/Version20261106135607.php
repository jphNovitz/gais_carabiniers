<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261106135607 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add publication status to categories';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category ADD is_published TINYINT(1) DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category DROP is_published');
    }
}
