<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Tests\Fixtures;

use Jupi\DropzoneJsUploaderBundle\Attribute\MapDropzoneJsUpload;
use Jupi\DropzoneJsUploaderBundle\JupiDropzoneJsUploaderBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public int $processed = 0;
    public bool $failNext = false;
    public ?\Closure $whileProcessing = null;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly string $workspace, private readonly array $config = [], private readonly string $name = 'app', private readonly bool $security = false)
    {
        parent::__construct('test_'.$name, false);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new JupiDropzoneJsUploaderBundle();

        if ($this->security) {
            yield new SecurityBundle();
        }
    }

    public function getProjectDir(): string
    {
        return $this->workspace;
    }

    public function getCacheDir(): string
    {
        return $this->workspace.'/cache_'.$this->name;
    }

    public function getLogDir(): string
    {
        return $this->workspace.'/log';
    }

    public function upload(#[MapDropzoneJsUpload] ?UploadedFile $file): JsonResponse
    {
        return new JsonResponse(['content' => $file?->getContent()], 201, ['X-Custom' => 'kept']);
    }

    public function move(#[MapDropzoneJsUpload] ?UploadedFile $file): JsonResponse
    {
        if (null === $file) {
            return new JsonResponse(['done' => false]);
        }

        if (null !== $this->whileProcessing) {
            ($this->whileProcessing)();
        }

        $file->move($this->workspace.'/moved');

        if ($this->failNext) {
            $this->failNext = false;

            throw new \RuntimeException('Unable to save the file.');
        }

        return new JsonResponse(['id' => ++$this->processed], 201);
    }

    public function redirect(#[MapDropzoneJsUpload] ?UploadedFile $file): Response
    {
        $response = $this->move($file);

        return null === $file ? $response : new RedirectResponse('/done', 303);
    }

    public function picture(#[MapDropzoneJsUpload(paramName: 'picture', maxFileSize: 3)] ?UploadedFile $file): JsonResponse
    {
        return new JsonResponse(['content' => $file?->getContent()]);
    }

    public function notNullable(#[MapDropzoneJsUpload] UploadedFile $file): JsonResponse
    {
        return new JsonResponse();
    }

    #[IsGranted('IS_AUTHENTICATED', subject: 'folder', statusCode: 403)]
    public function denied(string $folder, #[MapDropzoneJsUpload] ?UploadedFile $file): JsonResponse
    {
        return new JsonResponse();
    }

    #[IsGranted('PUBLIC_ACCESS', subject: 'folder', statusCode: 403)]
    public function granted(string $folder, #[MapDropzoneJsUpload] ?UploadedFile $file): JsonResponse
    {
        return new JsonResponse(['folder' => $folder, 'content' => $file?->getContent()]);
    }

    public function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'secret', 'http_method_override' => false]);
        $container->extension('jupi_dropzone_js_uploader', $this->config + ['temp_dir' => $this->workspace.'/chunks']);
        $container->services()->set('logger', NullLogger::class);

        if ($this->security) {
            $container->extension('security', ['firewalls' => ['main' => ['security' => false]]]);
        }
    }

    public function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('upload', '/upload')->controller('kernel::upload');
        $routes->add('move', '/move')->controller('kernel::move');
        $routes->add('redirect', '/redirect')->controller('kernel::redirect');
        $routes->add('picture', '/picture')->controller('kernel::picture');
        $routes->add('not_nullable', '/not-nullable')->controller('kernel::notNullable');
        $routes->add('denied', '/denied/{folder}')->controller('kernel::denied');
        $routes->add('granted', '/granted/{folder}')->controller('kernel::granted');
    }
}
