<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\EventListener;

use Jupi\DropzoneJsUploaderBundle\Exception\UploadFailedException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

/**
 * Dropzone.js displays the body of the error responses, so it must only contain the message.
 *
 * @internal
 */
final class UploadFailedListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if (!$exception instanceof UploadFailedException) {
            return;
        }

        $event->setResponse(new Response($exception->getMessage(), $exception->getStatusCode(), [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]));
    }
}
