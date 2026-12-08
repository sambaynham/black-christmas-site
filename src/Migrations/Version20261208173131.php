<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208173131 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Move existing Spotify track URIs to provider-specific track sources.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE track_source ALTER checked_at DROP NOT NULL');
        $this->addSql('ALTER TABLE track_source RENAME COLUMN url TO uri');
        $this->addSql(<<<'SQL'
            INSERT INTO track_source (track_id, provider, storefront, external_id, uri)
            SELECT id, 'spotify', '',
                substring(spotify_track_uri FROM '^spotify:track:([A-Za-z0-9]{22})$'),
                spotify_track_uri
            FROM track
            WHERE spotify_track_uri IS NOT NULL
            ON CONFLICT (track_id, provider, storefront) DO UPDATE
                SET external_id = EXCLUDED.external_id, uri = EXCLUDED.uri
            SQL);
        $this->addSql('ALTER TABLE track DROP spotify_track_uri');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE track ADD spotify_track_uri TEXT DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE track
            SET spotify_track_uri = source.uri
            FROM track_source source
            WHERE track.id = source.track_id AND source.provider = 'spotify' AND source.storefront = ''
            SQL);
        $this->addSql("DELETE FROM track_source WHERE provider = 'spotify'");
        $this->addSql('ALTER TABLE track_source ALTER checked_at SET NOT NULL');
        $this->addSql('ALTER TABLE track_source RENAME COLUMN uri TO url');
    }
}
