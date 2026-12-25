<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Request;

use Jupi\DropzoneJsUploaderBundle\Exception\BadDropzoneRequest;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

class DropzoneChunkedRequest
{
    private const UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

    private UploadedFile $file;
    private string $uuid;
    private int $chunkIndex;
    private int $chunkSize;
    private int $chunkByteOffset;
    private int $totalChunkCount;
    private int $totalFileSize;

    public function __construct(Request $request)
    {
        $this->file = $this->fetchRequestFile($request, 'file');

        $this->uuid = $this->fetchUuidRequestInput($request, 'dzuuid');
        $this->chunkIndex = $this->fetchIntRequestInput($request, 'dzchunkindex', min: 0);
        $this->chunkSize = $this->fetchIntRequestInput($request, 'dzchunksize', min: 1);
        $this->chunkByteOffset = $this->fetchIntRequestInput($request, 'dzchunkbyteoffset', min: 0);
        $this->totalChunkCount = $this->fetchIntRequestInput($request, 'dztotalchunkcount', min: 1);
        $this->totalFileSize = $this->fetchIntRequestInput($request, 'dztotalfilesize', min: 0);
    }

    /**
     * The UUID is used to build the temp file path, so it must never contain anything else than a UUID.
     */
    private function fetchUuidRequestInput(Request $request, string $key): string
    {
        $input = $this->fetchStringRequestInput($request, $key);

        if (1 !== preg_match(self::UUID_PATTERN, $input)) {
            throw new BadDropzoneRequest(\sprintf('The "%s" request input key is not a valid UUID.', $key));
        }

        return $input;
    }

    private function fetchStringRequestInput(Request $request, string $key): string
    {
        $input = $request->request->get($key);

        if (!\is_string($input)) {
            throw new BadDropzoneRequest(\sprintf('The "%s" request input key is missing.', $key));
        }

        return $input;
    }

    private function fetchIntRequestInput(Request $request, string $key, int $min): int
    {
        $input = $request->request->filter($key, filter: \FILTER_VALIDATE_INT, options: ['flags' => \FILTER_NULL_ON_FAILURE]);

        if (!\is_int($input)) {
            throw new BadDropzoneRequest(\sprintf('The "%s" request input key is missing.', $key));
        }

        if ($input < $min) {
            throw new BadDropzoneRequest(\sprintf('The "%s" request input key must be at least %d.', $key, $min));
        }

        return $input;
    }

    private function fetchRequestFile(Request $request, string $key): UploadedFile
    {
        $file = $request->files->get($key);

        if (!$file instanceof UploadedFile) {
            throw new BadDropzoneRequest(\sprintf('The "%s" request file is missing.', $key));
        }

        return $file;
    }

    public function getFile(): UploadedFile
    {
        return $this->file;
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getChunkIndex(): int
    {
        return $this->chunkIndex;
    }

    public function getChunkSize(): int
    {
        return $this->isLastChunk() ? $this->getLastChunkSize() : $this->chunkSize;
    }

    public function getDefaultChunkSize(): int
    {
        return $this->chunkSize;
    }

    public function getLastChunkSize(): int
    {
        // Dropzone.js sends an empty file as a single empty chunk
        if (0 === $this->totalFileSize) {
            return 0;
        }

        $remainder = $this->totalFileSize % $this->chunkSize;

        // The last chunk is a full one when the file size is an exact multiple of the chunk size
        return 0 === $remainder ? $this->chunkSize : $remainder;
    }

    public function getChunkByteOffset(): int
    {
        return $this->chunkByteOffset;
    }

    public function getTotalChunkCount(): int
    {
        return $this->totalChunkCount;
    }

    public function isFirstChunk(): bool
    {
        return 0 === $this->chunkIndex;
    }

    public function isLastChunk(): bool
    {
        return $this->chunkIndex + 1 === $this->totalChunkCount;
    }

    public function getTotalFileSize(): int
    {
        return $this->totalFileSize;
    }
}
