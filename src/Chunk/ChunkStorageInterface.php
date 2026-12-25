<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Chunk;

use Jupi\DropzoneJsUploaderBundle\Exception\UploadFailedException;

interface ChunkStorageInterface
{
    /**
     * Stores a chunk, and assembles the file once they have all been received.
     *
     * The chunks may arrive in any order, at the same time, and more than once.
     *
     * The assembled file must only be returned once, and the chunks received afterwards must not alter it: they start
     * a new upload. It's removed at the end of the request, unless the application has moved it.
     *
     * @return string|null The local path of the assembled file, or null when some chunks are still missing
     *
     * @throws UploadFailedException When the chunk can't be accepted
     */
    public function store(Chunk $chunk): ?string;

    /**
     * Identifies the place where the chunks are stored.
     *
     * It must be the same on all the servers which share the storage, and different on the ones which don't.
     * It's sent to the client, so it must not be a sensitive value.
     */
    public function getId(): string;
}
