<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Chunk;

use Jupi\DropzoneJsUploaderBundle\Exception\UploadFailedException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

/**
 * A validated chunk of a file.
 *
 * The "dztotalfilesize" input is ignored on purpose: it's the size of the original file, which isn't the one
 * being sent when Dropzone.js transforms it, to resize an image for example.
 */
final readonly class Chunk
{
    private const UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

    /**
     * @param string $uploadId          Identifies the upload. Always a SHA-256 hash, so it's safe to use it inside a path
     * @param int    $index             Starts from 0
     * @param int    $size              The size of this chunk
     * @param int    $byteOffset        The position of this chunk inside the file
     * @param int    $standardChunkSize The size of every chunk of the file, except the last one which may be smaller
     */
    private function __construct(
        public UploadedFile $file,
        public string $uploadId,
        public int $index,
        public int $size,
        public int $byteOffset,
        public int $standardChunkSize,
        public int $totalChunkCount,
    ) {
    }

    public static function isChunkedRequest(Request $request): bool
    {
        return $request->request->has('dzuuid');
    }

    /**
     * @param string $scope The chunks sent with the same UUID but another scope belong to another upload
     *
     * @throws UploadFailedException
     */
    public static function fromRequest(Request $request, UploadedFile $file, string $scope = ''): self
    {
        $uuid = $request->request->get('dzuuid');

        if (!\is_string($uuid) || 1 !== preg_match(self::UUID_PATTERN, $uuid)) {
            throw new UploadFailedException('The "dzuuid" request input is not a valid UUID.');
        }

        $index = self::getInt($request, 'dzchunkindex', min: 0);
        $standardChunkSize = self::getInt($request, 'dzchunksize', min: 1);
        $byteOffset = self::getInt($request, 'dzchunkbyteoffset', min: 0);
        $totalChunkCount = self::getInt($request, 'dztotalchunkcount', min: 1);

        if ($totalChunkCount > intdiv(\PHP_INT_MAX, $standardChunkSize)) {
            throw new UploadFailedException('There are too many chunks.');
        }

        if ($index >= $totalChunkCount) {
            throw new UploadFailedException('The chunk index is out of range.');
        }

        if ($byteOffset !== $index * $standardChunkSize) {
            throw new UploadFailedException('The chunk byte offset doesn\'t match the chunk index.');
        }

        $size = (int) $file->getSize();
        $isLast = $index === $totalChunkCount - 1;
        // Dropzone.js sends an empty file as a single empty chunk
        $isSizeValid = $size === $standardChunkSize || ($isLast && $size < $standardChunkSize && ($size > 0 || 1 === $totalChunkCount));

        if (!$isSizeValid) {
            throw new UploadFailedException(\sprintf('Chunk size doesn\'t match the expected one. Expected %d, current %d.', $standardChunkSize, $size));
        }

        return new self($file, hash('sha256', $scope."\0".strtolower($uuid)), $index, $size, $byteOffset, $standardChunkSize, $totalChunkCount);
    }

    public function isLast(): bool
    {
        return $this->index === $this->totalChunkCount - 1;
    }

    /**
     * The exact size of the file is only known by its last chunk.
     */
    public function getMinimumFileSize(): int
    {
        return ($this->totalChunkCount - 1) * $this->standardChunkSize + ($this->isLast() ? $this->size : 0);
    }

    private static function getInt(Request $request, string $key, int $min): int
    {
        $input = $request->request->filter($key, filter: \FILTER_VALIDATE_INT, options: ['flags' => \FILTER_NULL_ON_FAILURE]);

        if (!\is_int($input) || $input < $min) {
            throw new UploadFailedException(\sprintf('The "%s" request input must be an integer greater than or equal to %d.', $key, $min));
        }

        return $input;
    }
}
