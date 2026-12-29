<?php

namespace App\Service;

use App\Entity\CampaignPromise;
use App\Entity\ControversyItem;
use App\Entity\Source;
use App\Repository\SourceRepository;

final class SourceCatalog
{
    public function __construct(private readonly SourceRepository $sources)
    {
    }

    public function findExisting(Source $source): ?Source
    {
        $url = $source->getUrl();
        if (null === $url || '' === trim($url)) {
            return null;
        }

        $existing = $this->sources->findOneByCanonicalUrl(CanonicalUrl::canonicalize($url));
        if (!$existing instanceof Source) {
            return null;
        }

        if (null !== $source->getId() && $existing->getId()?->equals($source->getId())) {
            return null;
        }

        return $existing;
    }

    public function reusePosted(Source $incoming): Source
    {
        $existing = $this->findExisting($incoming);
        if (!$existing instanceof Source) {
            return $incoming;
        }

        foreach ($incoming->getControversyItems()->toArray() as $item) {
            $existing->addControversyItem($item);
            $item->removeSource($incoming);
        }

        foreach ($incoming->getCampaignPromises()->toArray() as $promise) {
            $existing->addCampaignPromise($promise);
            $promise->removeSource($incoming);
        }

        if (true === $incoming->isVisible()) {
            $existing->setIsVisible(true);
        }

        return $existing;
    }

    public function deduplicateItemSources(ControversyItem $item): void
    {
        $this->replaceDuplicates(
            $item->getSources()->toArray(),
            static function (Source $from, Source $to) use ($item): void {
                $item->removeSource($from);
                $item->addSource($to);
            },
        );
    }

    public function deduplicatePromiseSources(CampaignPromise $promise): void
    {
        $this->replaceDuplicates(
            $promise->getSources()->toArray(),
            static function (Source $from, Source $to) use ($promise): void {
                $promise->removeSource($from);
                $promise->addSource($to);
            },
        );
    }

    /**
     * @param list<Source> $sources
     * @param callable(Source, Source): void $replace
     */
    private function replaceDuplicates(array $sources, callable $replace): void
    {
        /** @var array<string, Source> $seen */
        $seen = [];

        foreach ($sources as $source) {
            $url = $source->getUrl();
            if (null === $url || '' === trim($url)) {
                continue;
            }

            $canonical = CanonicalUrl::canonicalize($url);
            $kept = $seen[$canonical] ?? $this->findExisting($source);
            if ($kept instanceof Source && $kept !== $source) {
                $replace($source, $kept);
                $seen[$canonical] = $kept;
                continue;
            }

            $seen[$canonical] = $source;
        }
    }
}
