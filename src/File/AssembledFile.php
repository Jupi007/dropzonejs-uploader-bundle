<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\File;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * A file assembled from the chunks sent by Dropzone.js.
 */
final class AssembledFile extends UploadedFile
{
    public function __construct(string $path, string $originalName)
    {
        // PHP only knows the chunks as uploaded files, not the assembled one. The test mode skips
        // is_uploaded_file() and move_uploaded_file(), which would reject it.
        parent::__construct($path, $originalName, mime_content_type($path) ?: null, test: true);
    }
}
