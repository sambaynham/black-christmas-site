<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207140914 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE playlist ADD slug VARCHAR(100) DEFAULT (\'playlist-\' || gen_random_uuid()::text) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_D782112D989D9B62 ON playlist (slug)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX UNIQ_D782112D989D9B62');
        $this->addSql('ALTER TABLE playlist DROP slug');
    }
}
