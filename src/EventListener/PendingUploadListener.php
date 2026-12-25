<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\EventListener;

use Jupi\DropzoneJsUploaderBundle\Service\UploadManager;
use Jupi\DropzoneJsUploaderBundle\ValueResolver\PendingUpload;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;

/**
 * Handles the upload once the attributes of the controller, such as #[IsGranted], have been checked.
 *
 * @internal
 */
final class PendingUploadListener
{
    public function __construct(
        private readonly UploadManager $uploadManager,
    ) {
    }

    public function __invoke(ControllerArgumentsEvent $event): void
    {
        $arguments = $event->getArguments();

        foreach ($arguments as $i => $argument) {
            if ($argument instanceof PendingUpload) {
                $arguments[$i] = $this->uploadManager->handle($event->getRequest(), $argument->paramName, $argument->maxFileSize);
            }
        }

        $event->setArguments($arguments);
    }
}
