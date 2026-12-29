<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Source;
use App\Service\SourceCatalog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @implements ProcessorInterface<Source, Source|void>
 */
final class SourceProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private readonly ProcessorInterface $persistProcessor,
        private readonly SourceCatalog $catalog,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if ($data instanceof Source && $operation instanceof Post) {
            $incoming = $data;
            $data = $this->catalog->reusePosted($incoming);
            if ($data !== $incoming && $this->entityManager->contains($incoming)) {
                $this->entityManager->detach($incoming);
            }
        }

        return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
    }
}
