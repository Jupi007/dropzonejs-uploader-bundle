<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\EventListener;

use Jupi\DropzoneJsUploaderBundle\Service\UploadManager;
use Symfony\Component\HttpKernel\Event\TerminateEvent;

/**
 * Removes the assembled file at the end of the request if it hasn't been moved, like PHP does with the uploaded files.
 *
 * @internal
 */
final class AssembledFileListener
{
    public function __invoke(TerminateEvent $event): void
    {
        $path = $event->getRequest()->attributes->get(UploadManager::ASSEMBLED_ATTRIBUTE);

        if (\is_string($path) && is_file($path)) {
            // When it fails, the file is removed once it has expired
            @unlink($path);
        }
    }
}
