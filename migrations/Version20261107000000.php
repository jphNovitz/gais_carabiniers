<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261107000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add creation date to FAQs and initialize FAQ timestamps';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE faq ADD created_at DATETIME DEFAULT NULL');
        $this->addSql('UPDATE faq SET created_at = COALESCE(updated_at, NOW()), updated_at = COALESCE(updated_at, NOW())');
        $this->addSql('ALTER TABLE faq CHANGE created_at created_at DATETIME NOT NULL, CHANGE updated_at updated_at DATETIME NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE faq DROP created_at, CHANGE updated_at updated_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)'");
    }
}
