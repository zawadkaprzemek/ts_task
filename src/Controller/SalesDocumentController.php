<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\SalesDocumentNotFound;
use App\Exception\SalesDocumentStateConflict;
use App\Message\Command\ApproveSalesDocument;
use App\Message\Command\CreateSalesDocument;
use App\Repository\SalesDocumentRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\WrappedExceptionsInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;

final class SalesDocumentController
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
        private readonly SalesDocumentRepository $repository,
    ) {
    }

    #[Route('/sales-documents', name: 'sales_document_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);

        if (empty($payload['contractor_id']) || empty($payload['created_by'])) {
            return new JsonResponse(['error' => 'Missing fields'], 400);
        }

        $ids = $this->resolveDocumentOwnership($payload);

        $envelope = $this->commandBus->dispatch(new CreateSalesDocument(
            contractorId: $ids['contractorId'],
            createdBy: $ids['createdBy'],
        ));

        $id = $envelope->last(HandledStamp::class)->getResult();

        return new JsonResponse(['id' => $id], 201);
    }

    /**
     * @return array{contractorId: int, createdBy: int}
     */
    private function resolveDocumentOwnership(array $payload): array
    {
        return [
            'contractorId' => (int) $payload['contractor_id'],
            'createdBy' => (int) $payload['created_by'],
        ];
    }

    #[Route('/sales-documents/{id}/approve', name: 'sales_document_approve', methods: ['POST'])]
    public function approve(int $id, Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true) ?? [];
        $approvedBy = (int) ($payload['approved_by'] ?? 0);

        try {
            $envelope = $this->commandBus->dispatch(new ApproveSalesDocument($id, $approvedBy));
            $resultId = $envelope->last(HandledStamp::class)->getResult();
        } catch (\Throwable $exception) {
            return $this->mapApprovalExceptionToResponse($exception);
        }

        $document = $this->repository->find($resultId);

        return new JsonResponse([
            'id' => $document->getId(),
            'type' => $document->getType()->value,
            'status' => $document->getStatus()->value,
            'parent_quote_id' => $document->getParentQuoteId(),
        ]);
    }

    private function mapApprovalExceptionToResponse(\Throwable $exception): JsonResponse
    {
        if ($this->containsExceptionOfType($exception, SalesDocumentNotFound::class)) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        }

        if ($this->containsExceptionOfType($exception, SalesDocumentStateConflict::class)) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_CONFLICT);
        }

        return new JsonResponse(['error' => 'Internal server error'], Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * @param class-string<\Throwable> $type
     */
    private function containsExceptionOfType(\Throwable $exception, string $type): bool
    {
        if ($exception instanceof $type) {
            return true;
        }

        if ($exception instanceof WrappedExceptionsInterface) {
            foreach ($exception->getWrappedExceptions(null, true) as $wrappedException) {
                if ($wrappedException instanceof $type) {
                    return true;
                }
            }
        }

        $previous = $exception->getPrevious();

        return $previous instanceof \Throwable && $this->containsExceptionOfType($previous, $type);
    }
}
