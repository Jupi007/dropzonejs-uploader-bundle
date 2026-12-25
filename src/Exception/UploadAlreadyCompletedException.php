<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Exception;

use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown when a chunk is sent again although the file has already been successfully processed.
 */
final class UploadAlreadyCompletedException extends \RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct('This upload has already been successfully processed.');
    }
}
