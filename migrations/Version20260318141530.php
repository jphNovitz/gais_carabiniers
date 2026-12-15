<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Keep the version for existing databases. Version20260318140509 contains
// exactly the same SQL and owns both the schema change and its rollback.
final class Version20260318141530 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep migration history without applying Version20260318140509 twice';
    }

    public function up(Schema $schema): void
    {
    }

    public function down(Schema $schema): void
    {
    }
}
