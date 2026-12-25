<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Jupi\DropzoneJsUploaderBundle\Chunk\ChunkStorageInterface;
use Jupi\DropzoneJsUploaderBundle\Chunk\FilesystemChunkStorage;
use Jupi\DropzoneJsUploaderBundle\EventListener\AssembledFileListener;
use Jupi\DropzoneJsUploaderBundle\EventListener\CompletedUploadListener;
use Jupi\DropzoneJsUploaderBundle\EventListener\PendingUploadListener;
use Jupi\DropzoneJsUploaderBundle\EventListener\StorageCookieListener;
use Jupi\DropzoneJsUploaderBundle\EventListener\UploadFailedListener;
use Jupi\DropzoneJsUploaderBundle\Service\CompletedUploads;
use Jupi\DropzoneJsUploaderBundle\Service\UploadManager;
use Jupi\DropzoneJsUploaderBundle\ValueResolver\DropzoneJsValueResolver;
use Symfony\Component\HttpKernel\KernelEvents;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(FilesystemChunkStorage::class)
        ->args([
            param('jupi_dropzone_js_uploader.temp_dir'),
            param('jupi_dropzone_js_uploader.upload_ttl'),
        ]);

    $services->alias(ChunkStorageInterface::class, FilesystemChunkStorage::class);

    $services->set(CompletedUploads::class)
        ->args([service('cache.app')]);

    // Isn't an error, so it's handled before the exception is logged (0)
    $services->set(CompletedUploadListener::class)
        ->args([service(CompletedUploads::class)])
        ->tag('kernel.event_listener', ['event' => KernelEvents::RESPONSE, 'method' => 'onKernelResponse'])
        ->tag('kernel.event_listener', ['event' => KernelEvents::EXCEPTION, 'method' => 'onKernelException', 'priority' => 64]);

    $services->set(StorageCookieListener::class)
        ->tag('kernel.event_listener', ['event' => KernelEvents::RESPONSE]);

    // After the listeners of the application, which may still need the file
    $services->set(AssembledFileListener::class)
        ->tag('kernel.event_listener', ['event' => KernelEvents::TERMINATE, 'priority' => -2048]);

    $services->set(UploadManager::class)
        ->args([
            service(ChunkStorageInterface::class),
            param('jupi_dropzone_js_uploader.param_name'),
            param('jupi_dropzone_js_uploader.max_file_size'),
            service(CompletedUploads::class),
            service('security.token_storage')->nullOnInvalid(),
        ]);

    $services->set(DropzoneJsValueResolver::class)
        ->tag('controller.targeted_value_resolver', ['name' => DropzoneJsValueResolver::class]);

    // After the attributes like #[IsGranted] (-10000, or above 0 before Symfony 8.1), same priority as #[MapUploadedFile]
    $services->set(PendingUploadListener::class)
        ->args([service(UploadManager::class)])
        ->tag('kernel.event_listener', ['event' => KernelEvents::CONTROLLER_ARGUMENTS, 'priority' => -10100]);

    // After the exception has been logged (0), but before Symfony renders its own error page (-128)
    $services->set(UploadFailedListener::class)
        ->tag('kernel.event_listener', ['event' => KernelEvents::EXCEPTION, 'priority' => -64]);
};
