<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Service\CanonicalUrl;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sources become a shared catalog: one row per canonical URL, linked to many facts and promises.
 */
final class Version20261229021500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Turn sources into a shared catalog with unique canonical URLs';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE source ADD canonical_url TEXT DEFAULT NULL');
        $this->addSql('CREATE TABLE source_controversy_item (source_id UUID NOT NULL, controversy_item_id UUID NOT NULL, PRIMARY KEY (source_id, controversy_item_id))');
        $this->addSql('CREATE INDEX IDX_3DC110A8953C1C61 ON source_controversy_item (source_id)');
        $this->addSql('CREATE INDEX IDX_3DC110A8B6CD0A ON source_controversy_item (controversy_item_id)');
        $this->addSql('CREATE TABLE source_campaign_promise (source_id UUID NOT NULL, campaign_promise_id UUID NOT NULL, PRIMARY KEY (source_id, campaign_promise_id))');
        $this->addSql('CREATE INDEX IDX_A4C2791A953C1C61 ON source_campaign_promise (source_id)');
        $this->addSql('CREATE INDEX IDX_A4C2791AEB5A66B9 ON source_campaign_promise (campaign_promise_id)');
        $this->addSql('ALTER TABLE source_controversy_item ADD CONSTRAINT FK_3DC110A8953C1C61 FOREIGN KEY (source_id) REFERENCES source (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE source_controversy_item ADD CONSTRAINT FK_3DC110A8B6CD0A FOREIGN KEY (controversy_item_id) REFERENCES controversy_item (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE source_campaign_promise ADD CONSTRAINT FK_A4C2791A953C1C61 FOREIGN KEY (source_id) REFERENCES source (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE source_campaign_promise ADD CONSTRAINT FK_A4C2791AEB5A66B9 FOREIGN KEY (campaign_promise_id) REFERENCES campaign_promise (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function postUp(Schema $schema): void
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, url, is_visible, title, thumbnail_url, author_name, embed_text, provider, external_id, controversy_item_id, campaign_promise_id FROM source');

        foreach ($rows as $row) {
            $canonical = CanonicalUrl::canonicalize((string) $row['url']);
            $this->connection->update('source', ['canonical_url' => $canonical], ['id' => $row['id']]);

            if (null !== $row['controversy_item_id']) {
                $this->connection->executeStatement(
                    'INSERT INTO source_controversy_item (source_id, controversy_item_id) VALUES (:source_id, :item_id) ON CONFLICT DO NOTHING',
                    ['source_id' => $row['id'], 'item_id' => $row['controversy_item_id']],
                );
            }

            if (null !== $row['campaign_promise_id']) {
                $this->connection->executeStatement(
                    'INSERT INTO source_campaign_promise (source_id, campaign_promise_id) VALUES (:source_id, :promise_id) ON CONFLICT DO NOTHING',
                    ['source_id' => $row['id'], 'promise_id' => $row['campaign_promise_id']],
                );
            }
        }

        $groups = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, canonical_url, is_visible, title, thumbnail_url, author_name, embed_text, provider, external_id FROM source ORDER BY id ASC') as $row) {
            $groups[(string) $row['canonical_url']][] = $row;
        }

        foreach ($groups as $members) {
            if (\count($members) < 2) {
                continue;
            }

            $keeper = $this->chooseKeeper($members);
            foreach ($members as $member) {
                if ($member['id'] === $keeper['id']) {
                    continue;
                }

                $this->connection->executeStatement(
                    'INSERT INTO source_controversy_item (source_id, controversy_item_id) SELECT :keeper, controversy_item_id FROM source_controversy_item WHERE source_id = :duplicate ON CONFLICT DO NOTHING',
                    ['keeper' => $keeper['id'], 'duplicate' => $member['id']],
                );
                $this->connection->executeStatement(
                    'INSERT INTO source_campaign_promise (source_id, campaign_promise_id) SELECT :keeper, campaign_promise_id FROM source_campaign_promise WHERE source_id = :duplicate ON CONFLICT DO NOTHING',
                    ['keeper' => $keeper['id'], 'duplicate' => $member['id']],
                );

                $updates = [];
                if (!$this->asBool($keeper['is_visible']) && $this->asBool($member['is_visible'])) {
                    $updates['is_visible'] = true;
                    $keeper['is_visible'] = true;
                }
                foreach (['title', 'thumbnail_url', 'author_name', 'embed_text', 'external_id'] as $field) {
                    if (($keeper[$field] ?? null) === null && ($member[$field] ?? null) !== null) {
                        $updates[$field] = $member[$field];
                        $keeper[$field] = $member[$field];
                    }
                }
                if (($keeper['provider'] ?? 'link') === 'link' && ($member['provider'] ?? 'link') !== 'link') {
                    $updates['provider'] = $member['provider'];
                    $keeper['provider'] = $member['provider'];
                }
                if ([] !== $updates) {
                    $this->connection->update('source', $updates, ['id' => $keeper['id']]);
                }

                $this->connection->delete('source', ['id' => $member['id']]);
            }
        }

        $this->connection->executeStatement('ALTER TABLE source ALTER canonical_url SET NOT NULL');
        $this->connection->executeStatement('CREATE UNIQUE INDEX uniq_source_canonical_url ON source (canonical_url)');
        $this->connection->executeStatement('ALTER TABLE source DROP CONSTRAINT fk_5f8a7f73b6cd0a');
        $this->connection->executeStatement('ALTER TABLE source DROP CONSTRAINT fk_5f8a7f73eb5a66b9');
        $this->connection->executeStatement('DROP INDEX idx_5f8a7f73eb5a66b9');
        $this->connection->executeStatement('DROP INDEX idx_5f8a7f73b6cd0a');
        $this->connection->executeStatement('ALTER TABLE source DROP controversy_item_id');
        $this->connection->executeStatement('ALTER TABLE source DROP campaign_promise_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE source ADD controversy_item_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE source ADD campaign_promise_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE source ADD CONSTRAINT FK_5F8A7F73B6CD0A FOREIGN KEY (controversy_item_id) REFERENCES controversy_item (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE source ADD CONSTRAINT FK_5F8A7F73EB5A66B9 FOREIGN KEY (campaign_promise_id) REFERENCES campaign_promise (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_5F8A7F73B6CD0A ON source (controversy_item_id)');
        $this->addSql('CREATE INDEX IDX_5F8A7F73EB5A66B9 ON source (campaign_promise_id)');
    }

    public function postDown(Schema $schema): void
    {
        $this->connection->executeStatement(
            'UPDATE source SET controversy_item_id = links.controversy_item_id FROM (SELECT DISTINCT ON (source_id) source_id, controversy_item_id FROM source_controversy_item ORDER BY source_id, controversy_item_id) AS links WHERE source.id = links.source_id',
        );
        $this->connection->executeStatement(
            'UPDATE source SET campaign_promise_id = links.campaign_promise_id FROM (SELECT DISTINCT ON (source_id) source_id, campaign_promise_id FROM source_campaign_promise ORDER BY source_id, campaign_promise_id) AS links WHERE source.id = links.source_id',
        );
        $this->connection->executeStatement('ALTER TABLE source_controversy_item DROP CONSTRAINT FK_3DC110A8953C1C61');
        $this->connection->executeStatement('ALTER TABLE source_controversy_item DROP CONSTRAINT FK_3DC110A8B6CD0A');
        $this->connection->executeStatement('ALTER TABLE source_campaign_promise DROP CONSTRAINT FK_A4C2791A953C1C61');
        $this->connection->executeStatement('ALTER TABLE source_campaign_promise DROP CONSTRAINT FK_A4C2791AEB5A66B9');
        $this->connection->executeStatement('DROP TABLE source_controversy_item');
        $this->connection->executeStatement('DROP TABLE source_campaign_promise');
        $this->connection->executeStatement('DROP INDEX uniq_source_canonical_url');
        $this->connection->executeStatement('ALTER TABLE source DROP canonical_url');
    }

    /**
     * @param list<array<string, mixed>> $members
     *
     * @return array<string, mixed>
     */
    private function chooseKeeper(array $members): array
    {
        usort($members, function (array $left, array $right): int {
            $visible = ((int) $this->asBool($right['is_visible'])) <=> ((int) $this->asBool($left['is_visible']));
            if (0 !== $visible) {
                return $visible;
            }

            $titled = ((int) (null !== ($right['title'] ?? null))) <=> ((int) (null !== ($left['title'] ?? null)));
            if (0 !== $titled) {
                return $titled;
            }

            return strcmp((string) $left['id'], (string) $right['id']);
        });

        return $members[0];
    }

    private function asBool(mixed $value): bool
    {
        return true === $value || 1 === $value || '1' === $value || 't' === $value || 'true' === $value;
    }
}
