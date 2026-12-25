<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\EventListener;

use Jupi\DropzoneJsUploaderBundle\Exception\UploadAlreadyCompletedException;
use Jupi\DropzoneJsUploaderBundle\Service\CompletedUploads;
use Jupi\DropzoneJsUploaderBundle\Service\UploadManager;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * @internal
 */
final class CompletedUploadListener
{
    public function __construct(
        private readonly CompletedUploads $completedUploads,
    ) {
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $uploadId = $event->getRequest()->attributes->get(UploadManager::COMPLETED_ATTRIBUTE);

        if (\is_string($uploadId)) {
            $this->completedUploads->finish($uploadId, $event->getResponse());
        }
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if ($exception instanceof UploadAlreadyCompletedException) {
            $event->allowCustomResponseCode();
            $event->setResponse($exception->response);
        }
    }
}
