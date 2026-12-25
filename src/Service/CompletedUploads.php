<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Service;

use Jupi\DropzoneJsUploaderBundle\Exception\UploadFailedException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures that an assembled file is only processed once, even if the client doesn't receive the response and retries.
 *
 * @internal
 */
final class CompletedUploads
{
    private const KEY_PREFIX = 'jupi_dropzone_js_uploader.';
    private const TTL = 86400;
    // Only reached when the process crashed, otherwise the upload is either saved or released. It must be longer than
    // the slowest controllers, which may transfer big files to a remote storage.
    private const PROCESSING_TTL = 3600;
    private const PROCESSING = 'processing';
    private const HEADERS = ['Content-Type', 'Location'];

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * @return Response|null The response already sent, or null if the upload isn't complete
     *
     * @throws UploadFailedException When the file is being processed by another request
     */
    public function find(string $uploadId): ?Response
    {
        $data = $this->cache->getItem(self::KEY_PREFIX.$uploadId)->get();

        if (self::PROCESSING === $data) {
            throw new UploadFailedException('This file is still being processed, please try again later.', Response::HTTP_CONFLICT);
        }

        if (!\is_array($data)) {
            return null;
        }

        /** @var array{string, int, array<string, string|null>} $data */
        return new Response(...$data);
    }

    public function start(string $uploadId): void
    {
        $item = $this->cache->getItem(self::KEY_PREFIX.$uploadId);
        $item->set(self::PROCESSING);
        $item->expiresAfter(self::PROCESSING_TTL);
        $this->cache->save($item);
    }

    /**
     * Only the successful responses are kept, the client may try again after the other ones.
     * A redirection is successful too: the browser follows it, and Dropzone.js only sees the final response.
     */
    public function finish(string $uploadId, Response $response): void
    {
        $content = $response->getContent();

        if ((!$response->isSuccessful() && !$response->isRedirect()) || false === $content) {
            $this->cache->deleteItem(self::KEY_PREFIX.$uploadId);

            return;
        }

        $headers = [];
        foreach (self::HEADERS as $name) {
            if ($response->headers->has($name)) {
                $headers[$name] = $response->headers->get($name);
            }
        }

        $item = $this->cache->getItem(self::KEY_PREFIX.$uploadId);
        $item->set([$content, $response->getStatusCode(), $headers]);
        $item->expiresAfter(self::TTL);
        $this->cache->save($item);
    }
}
