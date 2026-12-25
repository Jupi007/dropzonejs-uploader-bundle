<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Attribute;

use Jupi\DropzoneJsUploaderBundle\ValueResolver\DropzoneJsValueResolver;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;

/**
 * Maps the file sent by Dropzone.js to a nullable UploadedFile argument.
 *
 * The argument is null as long as some chunks of the file are still missing.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class MapDropzoneJsUpload extends ValueResolver
{
    /**
     * @param string|null $paramName   The "paramName" option of Dropzone.js, the bundle configuration is used when null
     * @param int|null    $maxFileSize In bytes, the bundle configuration is used when null
     */
    public function __construct(
        public readonly ?string $paramName = null,
        public readonly ?int $maxFileSize = null,
    ) {
        parent::__construct(DropzoneJsValueResolver::class);
    }
}
