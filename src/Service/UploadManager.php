<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Service;

use Jupi\DropzoneJsUploaderBundle\Chunk\Chunk;
use Jupi\DropzoneJsUploaderBundle\Chunk\ChunkStorageInterface;
use Jupi\DropzoneJsUploaderBundle\Exception\UploadAlreadyCompletedException;
use Jupi\DropzoneJsUploaderBundle\Exception\UploadFailedException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class UploadManager
{
    /**
     * The request attribute set to the ID of the upload completed by the request.
     *
     * @internal
     */
    public const COMPLETED_ATTRIBUTE = '_jupi_dropzone_js_uploader_completed';

    /**
     * The request attribute set to the value of the storage cookie.
     *
     * @internal
     */
    public const STORAGE_ATTRIBUTE = '_jupi_dropzone_js_uploader_storage';

    /**
     * @internal
     */
    public const STORAGE_COOKIE = 'jupi_dropzone_js_uploader';

    public function __construct(
        private readonly ChunkStorageInterface $chunkStorage,
        private readonly string $paramName = 'file',
        private readonly ?int $maxFileSize = null,
        private readonly ?CompletedUploads $completedUploads = null,
        private readonly ?TokenStorageInterface $tokenStorage = null,
    ) {
    }

    /**
     * @param string|null $paramName   Overrides the default one
     * @param int|null    $maxFileSize Overrides the default one, in bytes
     *
     * @return UploadedFile|null Null when some chunks of the file are still missing
     *
     * @throws UploadFailedException
     * @throws UploadAlreadyCompletedException
     */
    public function handle(Request $request, ?string $paramName = null, ?int $maxFileSize = null): ?UploadedFile
    {
        $paramName ??= $this->paramName;
        $file = $this->getFile($request, $paramName);
        $maxFileSize ??= $this->maxFileSize;

        if (!Chunk::isChunkedRequest($request)) {
            $this->checkFileSize((int) $file->getSize(), $maxFileSize);

            return $file;
        }

        $chunk = Chunk::fromRequest($request, $file, $this->getScope($request, $paramName));
        $this->checkFileSize($chunk->getMinimumFileSize(), $maxFileSize);

        $response = $this->completedUploads?->find($chunk->uploadId);

        if (null !== $response) {
            throw new UploadAlreadyCompletedException($response);
        }

        $this->checkStorage($request, $chunk);
        $path = $this->chunkStorage->store($chunk);

        if (null === $path) {
            return null;
        }

        $this->completedUploads?->start($chunk->uploadId);
        $request->attributes->set(self::COMPLETED_ATTRIBUTE, $chunk->uploadId);

        return new UploadedFile(
            path: $path,
            originalName: $file->getClientOriginalName(),
            mimeType: mime_content_type($path) ?: null,
            test: true,
        );
    }

    /**
     * Without this check, each server would accept a part of the chunks and the file would be silently lost.
     */
    private function checkStorage(Request $request, Chunk $chunk): void
    {
        $value = $chunk->uploadId.'.'.$this->chunkStorage->getId();
        $previous = $request->cookies->get(self::STORAGE_COOKIE);

        // The cookie may come from another file. The first chunk is always accepted, to be able to send the file again.
        if (
            $chunk->index > 0
            && \is_string($previous)
            && str_starts_with($previous, $chunk->uploadId.'.')
            && $previous !== $value
        ) {
            throw new UploadFailedException('The chunks were received by servers which don\'t share the same storage.', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $request->attributes->set(self::STORAGE_ATTRIBUTE, $value);
    }

    /**
     * Prevents a user from altering the upload of someone else, or from getting its response.
     */
    private function getScope(Request $request, string $paramName): string
    {
        return serialize([$this->tokenStorage?->getToken()?->getUserIdentifier(), $request->getPathInfo(), $paramName]);
    }

    private function getFile(Request $request, string $paramName): UploadedFile
    {
        $file = $request->files->get($paramName);

        if (!$file instanceof UploadedFile) {
            throw new UploadFailedException(\sprintf('The "%s" file is missing in the request.', $paramName));
        }

        if (!$file->isValid()) {
            throw new UploadFailedException($file->getErrorMessage(), match ($file->getError()) {
                \UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE => Response::HTTP_REQUEST_ENTITY_TOO_LARGE,
                \UPLOAD_ERR_NO_TMP_DIR, \UPLOAD_ERR_CANT_WRITE, \UPLOAD_ERR_EXTENSION => Response::HTTP_INTERNAL_SERVER_ERROR,
                default => Response::HTTP_BAD_REQUEST,
            });
        }

        return $file;
    }

    private function checkFileSize(int $size, ?int $maxFileSize): void
    {
        if (null !== $maxFileSize && $size > $maxFileSize) {
            throw new UploadFailedException(\sprintf('The file is too large, the maximum size is %d bytes.', $maxFileSize), Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }
    }
}
