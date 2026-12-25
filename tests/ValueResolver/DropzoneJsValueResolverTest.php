<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Tests\ValueResolver;

use Jupi\DropzoneJsUploaderBundle\Attribute\MapDropzoneJsUpload;
use Jupi\DropzoneJsUploaderBundle\Service\UploadManager;
use Jupi\DropzoneJsUploaderBundle\ValueResolver\DropzoneJsValueResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

final class DropzoneJsValueResolverTest extends TestCase
{
    private Request $request;
    private UploadedFile $file;
    private UploadManager $manager;
    private DropzoneJsValueResolver $resolver;

    protected function setUp(): void
    {
        $this->file = new UploadedFile(__FILE__, 'file.txt', test: true);
        $this->request = Request::create('/', 'POST', files: ['file' => $this->file]);

        $requestStack = new RequestStack();
        $requestStack->push($this->request);

        $this->manager = new UploadManager($requestStack, new NullLogger());
        $this->resolver = new DropzoneJsValueResolver($this->manager);
    }

    public function testArgumentWithAttributeIsResolved(): void
    {
        self::assertSame([$this->file], $this->resolve(UploadedFile::class, [new MapDropzoneJsUpload()]));
        self::assertTrue($this->manager->isCurrentRequestHandled());
    }

    public function testArgumentWithoutAttributeIsIgnored(): void
    {
        self::assertSame([], $this->resolve(UploadedFile::class, []));
        self::assertFalse($this->manager->isCurrentRequestHandled());
    }

    public function testArgumentWithAnotherTypeIsIgnored(): void
    {
        self::assertSame([], $this->resolve('string', [new MapDropzoneJsUpload()]));
        self::assertFalse($this->manager->isCurrentRequestHandled());
    }

    /**
     * @param list<object> $attributes
     *
     * @return array<mixed>
     */
    private function resolve(string $type, array $attributes): array
    {
        return [...$this->resolver->resolve($this->request, new ArgumentMetadata('file', $type, false, false, null, true, $attributes))];
    }
}
