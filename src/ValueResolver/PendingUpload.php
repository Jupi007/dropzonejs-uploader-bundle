<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\ValueResolver;

/**
 * Takes the place of the controller argument until the upload is handled.
 *
 * @internal
 */
final class PendingUpload
{
    public function __construct(
        public readonly ?string $paramName,
        public readonly ?int $maxFileSize,
    ) {
    }
}
