<?php

declare(strict_types=1);

namespace App\Exception;

final class SalesDocumentNotFound extends \RuntimeException
{
    public static function withId(int $documentId): self
    {
        return new self("Document {$documentId} not found");
    }
}
