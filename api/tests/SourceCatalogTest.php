<?php

namespace App\Tests;

use App\Entity\CampaignPromise;
use App\Entity\Controversy;
use App\Entity\ControversyItem;
use App\Entity\Source;
use App\Enum\CampaignPromiseStatus;
use App\Enum\ControversyItemType;
use App\Service\CanonicalUrl;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

class SourceCatalogTest extends WebTestCase
{
    private const TOKEN = 'test-api-token';

    public function testCanonicalUrlIgnoresHostCaseWwwAndTrailingSlash(): void
    {
        self::assertSame(
            CanonicalUrl::canonicalize('https://WWW.Example.com/article/'),
            CanonicalUrl::canonicalize('https://example.com/article'),
        );
        self::assertNotSame(
            CanonicalUrl::canonicalize('https://example.com/article?page=2'),
            CanonicalUrl::canonicalize('https://example.com/article'),
        );
    }

    public function testSameUrlOnTwoFactsReusesOneSource(): void
    {
        $client = static::createClient();
        $manager = $this->manager();
        $url = 'https://example.com/catalogue-'.uniqid();

        $controversy = $this->persistControversy('Affaire catalogue '.uniqid());
        $first = $this->persistItem($controversy, 'Premier fait');
        $second = $this->persistItem($controversy, 'Second fait');

        $source = (new Source())
            ->setUrl($url)
            ->setIsVisible(true);
        $first->addSource($source);
        $second->addSource($source);
        $manager->persist($source);
        $manager->flush();
        $sourceId = $source->getId();

        try {
            $manager->clear();
            $reloaded = $manager->getRepository(Source::class)->findBy(['url' => $url]);
            self::assertCount(1, $reloaded);
            self::assertSame((string) $sourceId, (string) $reloaded[0]->getId());

            $client->request('GET', '/api/controversy_items/'.$first->getId(), server: [
                'HTTP_ACCEPT' => 'application/ld+json',
            ]);
            self::assertResponseIsSuccessful();
            self::assertContains($url, $this->sourceUrls($client->getResponse()->getContent()));

            $client->request('GET', '/api/controversy_items/'.$second->getId(), server: [
                'HTTP_ACCEPT' => 'application/ld+json',
            ]);
            self::assertResponseIsSuccessful();
            self::assertContains($url, $this->sourceUrls($client->getResponse()->getContent()));
        } finally {
            $this->removeControversy($controversy->getId());
            $this->removeSource($sourceId);
        }
    }

    public function testUnlinkingOneFactKeepsSharedSource(): void
    {
        static::createClient();
        $manager = $this->manager();
        $url = 'https://example.com/partage-'.uniqid();

        $controversy = $this->persistControversy('Affaire partage '.uniqid());
        $first = $this->persistItem($controversy, 'Fait conservé');
        $second = $this->persistItem($controversy, 'Fait détaché');

        $source = (new Source())
            ->setUrl($url)
            ->setIsVisible(true);
        $first->addSource($source);
        $second->addSource($source);
        $manager->persist($source);
        $manager->flush();
        $sourceId = $source->getId();
        $secondId = $second->getId();

        try {
            $second->removeSource($source);
            $manager->flush();
            $manager->clear();

            $kept = $manager->find(Source::class, $sourceId);
            self::assertInstanceOf(Source::class, $kept);
            self::assertSame($url, $kept->getUrl());

            $detached = $manager->find(ControversyItem::class, $secondId);
            self::assertInstanceOf(ControversyItem::class, $detached);
            self::assertCount(0, $detached->getSources());
        } finally {
            $this->removeControversy($controversy->getId());
            $this->removeSource($sourceId);
        }
    }

    public function testApiPostReusesExistingCanonicalUrl(): void
    {
        $client = static::createClient();
        $manager = $this->manager();
        $suffix = uniqid();
        $url = 'https://example.com/reuse-'.$suffix;

        $controversy = $this->persistControversy('Affaire reuse '.$suffix);
        $item = $this->persistItem($controversy, 'Fait reuse');
        $itemIri = '/api/controversy_items/'.$item->getId();

        $existing = (new Source())
            ->setUrl($url)
            ->setIsVisible(true);
        $item->addSource($existing);
        $manager->persist($existing);
        $manager->flush();
        $existingId = $existing->getId();

        $other = $this->persistItem($controversy, 'Autre fait reuse');
        $otherIri = '/api/controversy_items/'.$other->getId();

        try {
            $client->request('POST', '/api/sources', server: [
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN,
            ], content: json_encode([
                'url' => 'https://WWW.Example.com/reuse-'.$suffix.'/',
                'isVisible' => true,
                'controversyItems' => [$otherIri],
            ], \JSON_THROW_ON_ERROR));

            self::assertResponseStatusCodeSame(201);
            $created = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
            self::assertIsArray($created);
            self::assertSame((string) $existingId, $created['id'] ?? null);

            $manager->clear();
            $rows = $manager->getRepository(Source::class)->findBy(['canonicalUrl' => CanonicalUrl::canonicalize($url)]);
            self::assertCount(1, $rows);

            $client->request('GET', $otherIri, server: [
                'HTTP_ACCEPT' => 'application/ld+json',
            ]);
            self::assertResponseIsSuccessful();
            self::assertContains($url, $this->sourceUrls($client->getResponse()->getContent()));
            self::assertNotSame('', $itemIri);
        } finally {
            $this->removeControversy($controversy->getId());
            $this->removeSource($existingId);
        }
    }

    public function testPromiseAndFactCanShareOneSource(): void
    {
        $client = static::createClient();
        $manager = $this->manager();
        $url = 'https://example.com/promesse-fait-'.uniqid();

        $controversy = $this->persistControversy('Affaire mixte '.uniqid());
        $item = $this->persistItem($controversy, 'Fait mixte');
        $promise = (new CampaignPromise())
            ->setTitle('Promesse mixte '.uniqid())
            ->setQuote('Citation de test.')
            ->setStatus(CampaignPromiseStatus::InProgress)
            ->setIsVisible(true);
        $manager->persist($promise);

        $source = (new Source())
            ->setUrl($url)
            ->setIsVisible(true);
        $item->addSource($source);
        $promise->addSource($source);
        $manager->persist($source);
        $manager->flush();
        $sourceId = $source->getId();
        $promiseId = $promise->getId();

        try {
            $client->request('GET', '/api/campaign_promises/'.$promiseId, server: [
                'HTTP_ACCEPT' => 'application/ld+json',
            ]);
            self::assertResponseIsSuccessful();
            self::assertContains($url, $this->sourceUrls($client->getResponse()->getContent()));

            $client->request('GET', '/api/controversy_items/'.$item->getId(), server: [
                'HTTP_ACCEPT' => 'application/ld+json',
            ]);
            self::assertResponseIsSuccessful();
            self::assertContains($url, $this->sourceUrls($client->getResponse()->getContent()));
        } finally {
            $this->removePromise($promiseId);
            $this->removeControversy($controversy->getId());
            $this->removeSource($sourceId);
        }
    }

    private function persistControversy(string $name): Controversy
    {
        $manager = $this->manager();
        $controversy = (new Controversy())
            ->setName($name)
            ->setShortDescription('Fiche de test')
            ->setIsVisible(true);
        $manager->persist($controversy);
        $manager->flush();

        return $controversy;
    }

    private function persistItem(Controversy $controversy, string $title): ControversyItem
    {
        $manager = $this->manager();
        $controversy = $manager->find(Controversy::class, $controversy->getId());
        self::assertInstanceOf(Controversy::class, $controversy);

        $item = (new ControversyItem())
            ->setType(ControversyItemType::Fact)
            ->setTitle($title)
            ->setDate(new \DateTime('2026-01-15'))
            ->setIsVisible(true);
        $controversy->addControversyItem($item);
        $manager->flush();

        return $item;
    }

    /**
     * @return list<string>
     */
    private function sourceUrls(?string $content): array
    {
        self::assertIsString($content);
        $decoded = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        $urls = [];
        $collect = static function (mixed $value) use (&$collect, &$urls): void {
            if (!\is_array($value)) {
                return;
            }

            if (isset($value['url']) && \is_string($value['url'])) {
                $urls[] = $value['url'];
            }

            foreach ($value as $child) {
                $collect($child);
            }
        };
        $collect($decoded);

        return $urls;
    }

    private function removeControversy(?Uuid $id): void
    {
        if (null === $id) {
            return;
        }

        $manager = $this->manager();
        $controversy = $manager->find(Controversy::class, $id);
        if (!$controversy instanceof Controversy) {
            return;
        }

        $manager->remove($controversy);
        $manager->flush();
    }

    private function removePromise(?Uuid $id): void
    {
        if (null === $id) {
            return;
        }

        $manager = $this->manager();
        $promise = $manager->find(CampaignPromise::class, $id);
        if (!$promise instanceof CampaignPromise) {
            return;
        }

        $manager->remove($promise);
        $manager->flush();
    }

    private function removeSource(?Uuid $id): void
    {
        if (null === $id) {
            return;
        }

        $manager = $this->manager();
        $source = $manager->find(Source::class, $id);
        if (!$source instanceof Source) {
            return;
        }

        $manager->remove($source);
        $manager->flush();
    }

    private function manager(): EntityManagerInterface
    {
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }
}
