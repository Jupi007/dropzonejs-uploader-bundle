<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Chunk;

use Jupi\DropzoneJsUploaderBundle\Exception\UploadFailedException;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;

/**
 * Assembles the chunks of an upload inside a temp file, whatever the order they arrive in.
 *
 * Next to each temp file, a JSON file records which chunks have been received. It's also used as a lock,
 * and outlives the upload until it expires, to recognize the chunks sent again once the file is complete.
 *
 * Once complete, the temp file is renamed before the lock is released: it belongs to a single request, and the chunks
 * sent afterwards can't alter it.
 *
 * @phpstan-type State array{chunkSize: int, totalChunkCount: int, received: list<int>, completedBy: int|null}
 */
final class FilesystemChunkStorage implements ChunkStorageInterface
{
    private const FILE_PREFIX = 'phpdropzonejs';
    // The files of the previous versions are named after a UUID, and the assembled ones have a random suffix
    private const FILE_PATTERN = '/\A'.self::FILE_PREFIX.'([0-9a-f]{64}|[0-9a-f-]{36})(\.json|\.[0-9a-f]{16})?\z/i';

    private readonly Filesystem $filesystem;

    /**
     * @param string|null $directory The system temp dir is used when null
     * @param int         $ttl       In seconds, 0 to never remove the files left inside the directory
     */
    public function __construct(
        private readonly ?string $directory = null,
        private readonly int $ttl = 86400,
    ) {
        $this->filesystem = new Filesystem();
    }

    public function store(Chunk $chunk): ?string
    {
        $directory = $this->getDirectory();

        $path = $directory.\DIRECTORY_SEPARATOR.self::FILE_PREFIX.$chunk->uploadId;
        $assembledPath = null;
        $stateFile = $this->open($path.'.json', 'c+');

        try {
            if (!flock($stateFile, \LOCK_EX)) {
                throw new IOException('Unable to lock the upload.', path: $path);
            }

            $state = $this->readState($stateFile);

            if (null !== $state) {
                $state = $this->checkState($state, $chunk, $path);
            }

            $isNew = null === $state;
            $state ??= [
                'chunkSize' => $chunk->standardChunkSize,
                'totalChunkCount' => $chunk->totalChunkCount,
                'received' => [],
                'completedBy' => null,
            ];

            $this->writeChunk($chunk, $path, $isNew);

            if (!\in_array($chunk->index, $state['received'], true)) {
                $state['received'][] = $chunk->index;
            }

            if (\count($state['received']) === $chunk->totalChunkCount) {
                $state['completedBy'] = $chunk->index;
                $assembledPath = $path.'.'.bin2hex(random_bytes(8));
                $this->filesystem->rename($path, $assembledPath);
            }

            $this->writeState($stateFile, $state);
        } finally {
            // Also releases the lock
            fclose($stateFile);
        }

        if ($isNew) {
            $this->removeExpiredFiles($directory);
        }

        return $assembledPath;
    }

    public function getId(): string
    {
        // The system temp dir may be shared with other users, who can't read the files of each other
        $user = \function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
        $path = $this->getDirectory().\DIRECTORY_SEPARATOR.self::FILE_PREFIX.'-id-'.$user;
        $file = $this->open($path, 'c+');

        try {
            if (!flock($file, \LOCK_EX)) {
                throw new IOException('Unable to lock the storage ID.', path: $path);
            }

            $id = stream_get_contents($file);

            if (false === $id || '' === $id) {
                $id = bin2hex(random_bytes(8));

                if (\strlen($id) !== fwrite($file, $id) || !fflush($file)) {
                    throw new IOException('Unable to save the storage ID.', path: $path);
                }
            }

            return $id;
        } finally {
            fclose($file);
        }
    }

    private function getDirectory(): string
    {
        $directory = $this->directory ?? sys_get_temp_dir();
        $this->filesystem->mkdir($directory);

        return $directory;
    }

    /**
     * The state is kept when a chunk is rejected: Dropzone.js may retry it several times, and it must be rejected each time.
     *
     * @param State $state
     *
     * @return State|null Null when the chunk starts a new upload of the same file
     */
    private function checkState(array $state, Chunk $chunk, string $path): ?array
    {
        clearstatcache(true, $path);

        if (!is_file($path)) {
            if (null === $state['completedBy']) {
                // The whole file is being sent again
                if (0 === $chunk->index) {
                    return null;
                }

                throw new UploadFailedException('The previous chunks are no longer available, the whole file must be sent again.', Response::HTTP_CONFLICT);
            }

            // The client sends again the chunk which completed the file, so it didn't get a successful response.
            // As the file has already been given to the application, the client must not be told that everything went well.
            if ($chunk->totalChunkCount > 1 && $state['completedBy'] === $chunk->index) {
                throw new UploadFailedException('The file could not be processed, it must be sent again.', Response::HTTP_CONFLICT);
            }

            return null;
        }

        if ($state['chunkSize'] !== $chunk->standardChunkSize || $state['totalChunkCount'] !== $chunk->totalChunkCount) {
            // The file is being sent again, and its size has changed since the previous attempt was interrupted
            if (0 === $chunk->index) {
                return null;
            }

            throw new UploadFailedException('The chunk doesn\'t match the previous ones.');
        }

        return $state;
    }

    private function writeChunk(Chunk $chunk, string $path, bool $truncate): void
    {
        $source = $this->open($chunk->file->getPathname(), 'r');
        $target = $this->open($path, $truncate ? 'w' : 'c');

        try {
            if (
                0 !== fseek($target, $chunk->byteOffset)
                || stream_copy_to_stream($source, $target) !== $chunk->size
                || !fflush($target)
            ) {
                throw new IOException('Unable to write the chunk.', path: $path);
            }
        } finally {
            fclose($source);
            fclose($target);
        }
    }

    /**
     * @param resource $stateFile
     *
     * @return State|null
     */
    private function readState($stateFile): ?array
    {
        $content = stream_get_contents($stateFile, offset: 0);

        /** @var State|null $state */
        $state = \is_string($content) ? json_decode($content, true) : null;

        return $state;
    }

    /**
     * @param resource $stateFile
     * @param State    $state
     */
    private function writeState($stateFile, array $state): void
    {
        $content = json_encode($state, \JSON_THROW_ON_ERROR);

        if (!ftruncate($stateFile, 0) || !rewind($stateFile) || \strlen($content) !== fwrite($stateFile, $content) || !fflush($stateFile)) {
            throw new IOException('Unable to save the upload state.');
        }
    }

    private function removeExpiredFiles(string $directory): void
    {
        if (0 === $this->ttl) {
            return;
        }

        $expiredBefore = time() - $this->ttl;

        // Errors are ignored: another request may remove the same files, or they may belong to another user
        foreach (@scandir($directory) ?: [] as $name) {
            if (1 !== preg_match(self::FILE_PATTERN, $name)) {
                continue;
            }

            $path = $directory.\DIRECTORY_SEPARATOR.$name;
            $modifiedAt = @filemtime($path);

            if (false !== $modifiedAt && $modifiedAt < $expiredBefore) {
                @unlink($path);
            }
        }
    }

    /**
     * @return resource
     */
    private function open(string $path, string $mode)
    {
        $file = @fopen($path, $mode.'b');

        if (false === $file) {
            throw new IOException(\sprintf('Unable to open "%s".', $path), path: $path);
        }

        // Like the files uploaded through PHP, they must not be readable by the other users of the system
        if ('r' !== $mode) {
            @chmod($path, 0600);
        }

        return $file;
    }
}
