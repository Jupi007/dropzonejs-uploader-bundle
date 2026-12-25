<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\EventListener;

use Jupi\DropzoneJsUploaderBundle\Service\UploadManager;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Tells the client where the chunks are stored, to detect the servers which don't share their storage.
 *
 * @internal
 */
final class StorageCookieListener
{
    public function __invoke(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $value = $request->attributes->get(UploadManager::STORAGE_ATTRIBUTE);

        if (\is_string($value)) {
            $event->getResponse()->headers->setCookie(Cookie::create(
                UploadManager::STORAGE_COOKIE,
                $value,
                path: $request->getBaseUrl().$request->getPathInfo(),
                secure: $request->isSecure(),
            ));
        }
    }
}
