<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Enum\SourceProvider;
use App\Repository\SourceRepository;
use App\Security\ApiAccess;
use App\Service\CanonicalUrl;
use App\Service\ResolvedEmbed;
use App\State\SourceProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: SourceRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_source_canonical_url', columns: ['canonical_url'])]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    operations: [
        new Get(),
        new GetCollection(),
        new Post(security: ApiAccess::WRITE, processor: SourceProcessor::class),
        new Put(security: ApiAccess::WRITE),
        new Patch(security: ApiAccess::WRITE),
        new Delete(security: ApiAccess::WRITE),
    ],
    denormalizationContext: ['groups' => ['api:write']],
)]
class Source
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['controversy:read', 'promise:read'])]
    private ?Uuid $id = null;

    /**
     * @var Collection<int, ControversyItem>
     */
    #[ORM\ManyToMany(targetEntity: ControversyItem::class, inversedBy: 'sources')]
    #[ORM\JoinTable(name: 'source_controversy_item')]
    #[ORM\JoinColumn(name: 'source_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'controversy_item_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[Groups(['api:write'])]
    private Collection $controversyItems;

    /**
     * @var Collection<int, CampaignPromise>
     */
    #[ORM\ManyToMany(targetEntity: CampaignPromise::class, inversedBy: 'sources')]
    #[ORM\JoinTable(name: 'source_campaign_promise')]
    #[ORM\JoinColumn(name: 'source_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'campaign_promise_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[Groups(['api:write'])]
    private Collection $campaignPromises;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    #[Groups(['controversy:read', 'promise:read', 'api:write'])]
    private ?string $url = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $canonicalUrl = null;

    #[ORM\Column(length: 32, enumType: SourceProvider::class, options: ['default' => 'link'])]
    #[Groups(['controversy:read', 'promise:read'])]
    private SourceProvider $provider = SourceProvider::Link;

    #[ORM\Column(length: 64, nullable: true)]
    #[Groups(['controversy:read', 'promise:read'])]
    private ?string $externalId = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['controversy:read', 'promise:read'])]
    private ?string $title = null;

    #[ORM\Column(length: 2048, nullable: true)]
    #[Groups(['controversy:read', 'promise:read'])]
    private ?string $thumbnailUrl = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['controversy:read', 'promise:read'])]
    private ?string $authorName = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['controversy:read', 'promise:read'])]
    private ?string $embedText = null;

    #[ORM\Column]
    #[Assert\NotNull]
    #[Groups(['controversy:read', 'promise:read', 'api:write'])]
    private ?bool $isVisible = false;

    public function __construct()
    {
        $this->controversyItems = new ArrayCollection();
        $this->campaignPromises = new ArrayCollection();
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    /**
     * @return Collection<int, ControversyItem>
     */
    public function getControversyItems(): Collection
    {
        return $this->controversyItems;
    }

    /**
     * @param iterable<int, ControversyItem> $controversyItems
     */
    #[Groups(['api:write'])]
    public function setControversyItems(iterable $controversyItems): static
    {
        foreach ($this->controversyItems->toArray() as $existing) {
            $this->removeControversyItem($existing);
        }

        foreach ($controversyItems as $controversyItem) {
            $this->addControversyItem($controversyItem);
        }

        return $this;
    }

    public function addControversyItem(ControversyItem $controversyItem): static
    {
        if (!$this->controversyItems->contains($controversyItem)) {
            $this->controversyItems->add($controversyItem);
            $controversyItem->addSource($this);
        }

        return $this;
    }

    public function removeControversyItem(ControversyItem $controversyItem): static
    {
        if ($this->controversyItems->removeElement($controversyItem)) {
            $controversyItem->removeSource($this);
        }

        return $this;
    }

    public function getControversyItem(): ?ControversyItem
    {
        $item = $this->controversyItems->first();

        return $item instanceof ControversyItem ? $item : null;
    }

    #[Groups(['api:write'])]
    public function setControversyItem(?ControversyItem $controversyItem): static
    {
        if (null !== $controversyItem) {
            $this->addControversyItem($controversyItem);
        }

        return $this;
    }

    /**
     * @return Collection<int, CampaignPromise>
     */
    public function getCampaignPromises(): Collection
    {
        return $this->campaignPromises;
    }

    /**
     * @param iterable<int, CampaignPromise> $campaignPromises
     */
    #[Groups(['api:write'])]
    public function setCampaignPromises(iterable $campaignPromises): static
    {
        foreach ($this->campaignPromises->toArray() as $existing) {
            $this->removeCampaignPromise($existing);
        }

        foreach ($campaignPromises as $campaignPromise) {
            $this->addCampaignPromise($campaignPromise);
        }

        return $this;
    }

    public function addCampaignPromise(CampaignPromise $campaignPromise): static
    {
        if (!$this->campaignPromises->contains($campaignPromise)) {
            $this->campaignPromises->add($campaignPromise);
            $campaignPromise->addSource($this);
        }

        return $this;
    }

    public function removeCampaignPromise(CampaignPromise $campaignPromise): static
    {
        if ($this->campaignPromises->removeElement($campaignPromise)) {
            $campaignPromise->removeSource($this);
        }

        return $this;
    }

    public function getCampaignPromise(): ?CampaignPromise
    {
        $promise = $this->campaignPromises->first();

        return $promise instanceof CampaignPromise ? $promise : null;
    }

    #[Groups(['api:write'])]
    public function setCampaignPromise(?CampaignPromise $campaignPromise): static
    {
        if (null !== $campaignPromise) {
            $this->addCampaignPromise($campaignPromise);
        }

        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(string $url): static
    {
        $this->url = $url;
        $this->refreshCanonicalUrl();

        return $this;
    }

    #[Ignore]
    public function getCanonicalUrl(): ?string
    {
        return $this->canonicalUrl;
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function refreshCanonicalUrl(): void
    {
        if (null === $this->url || '' === trim($this->url)) {
            $this->canonicalUrl = $this->url;

            return;
        }

        $this->canonicalUrl = CanonicalUrl::canonicalize($this->url);
    }

    public function getProvider(): SourceProvider
    {
        return $this->provider;
    }

    public function setProvider(SourceProvider $provider): static
    {
        $this->provider = $provider;

        return $this;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function setExternalId(?string $externalId): static
    {
        $this->externalId = $externalId;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getThumbnailUrl(): ?string
    {
        return $this->thumbnailUrl;
    }

    public function setThumbnailUrl(?string $thumbnailUrl): static
    {
        $this->thumbnailUrl = $thumbnailUrl;

        return $this;
    }

    public function getAuthorName(): ?string
    {
        return $this->authorName;
    }

    public function setAuthorName(?string $authorName): static
    {
        $this->authorName = $authorName;

        return $this;
    }

    public function getEmbedText(): ?string
    {
        return $this->embedText;
    }

    public function setEmbedText(?string $embedText): static
    {
        $this->embedText = $embedText;

        return $this;
    }

    public function applyResolvedEmbed(ResolvedEmbed $embed): void
    {
        $this->provider = $embed->provider;
        $this->externalId = $embed->externalId;
        $this->title = $embed->title;
        $this->thumbnailUrl = $embed->thumbnailUrl;
        $this->authorName = $embed->authorName;
        $this->embedText = $embed->embedText;
    }

    public function isVisible(): ?bool
    {
        return $this->isVisible;
    }

    #[Groups(['controversy:read', 'promise:read'])]
    public function getIsVisible(): ?bool
    {
        return $this->isVisible;
    }

    #[Groups(['api:write'])]
    public function setIsVisible(bool $isVisible): static
    {
        $this->isVisible = $isVisible;

        return $this;
    }

    public function __toString(): string
    {
        return $this->url ?? 'Source';
    }
}
