<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Exception;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The message is displayed to the user by Dropzone.js.
 */
final class UploadFailedException extends HttpException
{
    public function __construct(string $message, int $statusCode = Response::HTTP_BAD_REQUEST, ?\Throwable $previous = null)
    {
        parent::__construct($statusCode, $message, $previous);
    }
}
