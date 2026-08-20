<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Enum\SalesDocumentStatus;
use App\Exception\SalesDocumentNotFound;
use App\Exception\SalesDocumentStateConflict;
use App\Message\Command\RejectSalesDocument;
use App\Repository\SalesDocumentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final class RejectSalesDocumentHandler
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SalesDocumentRepository $repository,
    ) {
    }

    public function __invoke(RejectSalesDocument $command): void
    {
        $document = $this->repository->find($command->documentId);
        if ($document === null) {
            throw SalesDocumentNotFound::withId($command->documentId);
        }

        if ($document->getStatus() !== SalesDocumentStatus::Draft) {
            throw new SalesDocumentStateConflict('Document cannot be rejected in its current status');
        }

        $document->setStatus(SalesDocumentStatus::Rejected);

        $this->entityManager->flush();
    }
}
