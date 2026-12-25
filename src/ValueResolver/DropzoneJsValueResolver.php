<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\ValueResolver;

use Jupi\DropzoneJsUploaderBundle\Attribute\MapDropzoneJsUpload;
use Jupi\DropzoneJsUploaderBundle\Service\UploadManager;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * @internal
 */
final class DropzoneJsValueResolver implements ValueResolverInterface
{
    public function __construct(
        private readonly UploadManager $uploadManager,
    ) {
    }

    /**
     * @return iterable<UploadedFile|null>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $attribute = $argument->getAttributesOfType(MapDropzoneJsUpload::class)[0] ?? null;

        if (null === $attribute) {
            return [];
        }

        // Checked for every upload, otherwise the mistake would only be noticed once a file is big enough to be chunked
        if (UploadedFile::class !== $argument->getType() || !$argument->isNullable()) {
            throw new \LogicException(\sprintf('The "$%s" argument must be typed "?%s" to use the #[%s] attribute.', $argument->getName(), UploadedFile::class, MapDropzoneJsUpload::class));
        }

        return [$this->uploadManager->handle($request, $attribute->paramName, $attribute->maxFileSize)];
    }
}
