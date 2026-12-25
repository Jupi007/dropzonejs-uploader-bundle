<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Tests;

use Jupi\DropzoneJsUploaderBundle\Tests\Fixtures\TestKernel;
use Jupi\DropzoneJsUploaderBundle\Tests\Fixtures\UploadTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class BundleTest extends UploadTestCase
{
    private ?TestKernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        parent::tearDown();
    }

    public function testControllerResponseIsKept(): void
    {
        $response = $this->boot()->handle($this->createRequest('/upload', $this->createFile('content')));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('{"content":"content"}', $response->getContent());
        self::assertSame('kept', $response->headers->get('X-Custom'));
    }

    public function testChunkedUpload(): void
    {
        $kernel = $this->boot();

        $response = $kernel->handle($this->createChunkRequest($this->createFile('AAAA'), 0, 2));
        self::assertSame('{"content":null}', $response->getContent());
        self::assertCount(1, glob($this->workspace.'/chunks/phpdropzonejs*.json') ?: []);

        $response = $kernel->handle($this->createChunkRequest($this->createFile('BB'), 1, 2));
        self::assertSame('{"content":"AAAABB"}', $response->getContent());
    }

    public function testSuccessfulResponseIsSentAgain(): void
    {
        $kernel = $this->boot();
        $this->sendChunks($kernel);

        // The client didn't get the response: it retries the last chunk, then the user sends the whole file again
        foreach ([1, 0, 1] as $index) {
            $response = $this->sendChunk($kernel, $index);

            self::assertSame(201, $response->getStatusCode());
            self::assertSame('{"id":1}', $response->getContent());
            self::assertSame('application/json', $response->headers->get('Content-Type'));
        }

        self::assertSame(1, $kernel->processed);
    }

    public function testFailedControllerIsNotReportedAsSuccessful(): void
    {
        $kernel = $this->boot();
        $kernel->failNext = true;

        self::assertSame(500, $this->sendChunks($kernel)->getStatusCode());

        // Dropzone.js may retry several times
        for ($i = 0; $i < 3; ++$i) {
            self::assertSame(409, $this->sendChunk($kernel, 1)->getStatusCode());
        }

        self::assertSame('{"id":1}', $this->sendChunks($kernel)->getContent());
    }

    public function testFileIsNotProcessedTwiceAtTheSameTime(): void
    {
        $kernel = $this->boot();
        $retry = null;
        $kernel->whileProcessing = function () use ($kernel, &$retry): void {
            $retry = $this->sendChunk($kernel, 1);
        };

        self::assertSame('{"id":1}', $this->sendChunks($kernel)->getContent());
        self::assertInstanceOf(Response::class, $retry);
        self::assertSame(409, $retry->getStatusCode());
        self::assertSame(1, $kernel->processed);
        self::assertSame('{"id":1}', $this->sendChunk($kernel, 1)->getContent());
    }

    public function testServersWithoutSharedStorageAreDetected(): void
    {
        $first = $this->boot(['temp_dir' => $this->workspace.'/first'], 'first');
        $second = $this->boot(['temp_dir' => $this->workspace.'/second'], 'second');

        $cookie = $this->sendChunk($first, 0)->headers->getCookies()[0];
        self::assertSame('/move', $cookie->getPath());
        self::assertTrue($cookie->isHttpOnly());
        $cookies = [$cookie->getName() => (string) $cookie->getValue()];

        $response = $this->sendChunk($second, 1, $cookies);
        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('don\'t share the same storage', (string) $response->getContent());

        // The upload isn't broken if the chunk is retried on the right server
        self::assertSame(201, $this->sendChunk($first, 1, $cookies)->getStatusCode());
    }

    public function testServersWithoutSharedStorageAreDetectedWithSeveralFiles(): void
    {
        $first = $this->boot(['temp_dir' => $this->workspace.'/first'], 'first');
        $second = $this->boot(['temp_dir' => $this->workspace.'/second'], 'second');
        $uuids = [$this->uuid, '3f2b8c1e-5d4a-4c6b-9e7f-0a1b2c3d4e5f'];
        $cookies = [];

        foreach ($uuids as $uuid) {
            $this->uuid = $uuid;
            $cookie = $this->sendChunk($first, 0, $cookies)->headers->getCookies()[0];
            $cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        foreach ($uuids as $uuid) {
            $this->uuid = $uuid;
            self::assertSame(500, $this->sendChunk($second, 1, $cookies)->getStatusCode());
        }
    }

    public function testStorageCookieIsRemovedOnceTheFileIsComplete(): void
    {
        $kernel = $this->boot();

        $cookie = $this->sendChunk($kernel, 0)->headers->getCookies()[0];
        self::assertFalse($cookie->isCleared());
        self::assertGreaterThan(time(), $cookie->getExpiresTime());

        $removed = $this->sendChunk($kernel, 1)->headers->getCookies()[0];
        self::assertTrue($removed->isCleared());
        self::assertSame($cookie->getName(), $removed->getName());
        self::assertSame($cookie->getPath(), $removed->getPath());
    }

    public function testRedirectionIsSentAgain(): void
    {
        $kernel = $this->boot();
        $this->sendChunk($kernel, 0, uri: '/redirect');

        for ($i = 0; $i < 2; ++$i) {
            $response = $this->sendChunk($kernel, 1, uri: '/redirect');

            self::assertSame(303, $response->getStatusCode());
            self::assertSame('/done', $response->headers->get('Location'));
        }

        self::assertSame(1, $kernel->processed);
    }

    public function testAssembledFileIsRemovedAtTheEndOfTheRequest(): void
    {
        $kernel = $this->boot();
        $kernel->handle($this->createChunkRequest($this->createFile('AAAA'), 0, 2));
        $request = $this->createChunkRequest($this->createFile('BB'), 1, 2);
        $response = $kernel->handle($request);

        self::assertCount(1, $this->findAssembledFiles());
        $kernel->terminate($request, $response);
        self::assertCount(0, $this->findAssembledFiles());
    }

    /**
     * @return list<string>
     */
    private function findAssembledFiles(): array
    {
        return array_values(preg_grep('/\.[0-9a-f]{16}\z/', glob($this->workspace.'/chunks/*') ?: []) ?: []);
    }

    private function sendChunks(TestKernel $kernel): Response
    {
        self::assertSame('{"done":false}', $this->sendChunk($kernel, 0)->getContent());

        return $this->sendChunk($kernel, 1);
    }

    /**
     * @param array<string, string> $cookies
     */
    private function sendChunk(TestKernel $kernel, int $index, array $cookies = [], string $uri = '/move'): Response
    {
        $request = $this->createChunkRequest($this->createFile(['AAAA', 'BB'][$index]), $index, 2, uri: $uri);
        $request->cookies->add($cookies);

        return $kernel->handle($request);
    }

    public function testFailureIsRenderedAsPlainText(): void
    {
        $response = $this->boot()->handle(Request::create('/upload', 'POST'));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('The "file" file is missing in the request.', $response->getContent());
        self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
    }

    public function testBundleConfiguration(): void
    {
        $kernel = $this->boot(['param_name' => 'document', 'max_file_size' => 5]);

        self::assertSame(201, $kernel->handle($this->createRequest('/upload', $this->createFile('12345'), 'document'))->getStatusCode());
        self::assertSame(413, $kernel->handle($this->createRequest('/upload', $this->createFile('123456'), 'document'))->getStatusCode());
        self::assertSame(400, $kernel->handle($this->createRequest('/upload', $this->createFile('12345')))->getStatusCode());
    }

    public function testAttributeOverridesTheConfiguration(): void
    {
        $kernel = $this->boot();

        self::assertSame(200, $kernel->handle($this->createRequest('/picture', $this->createFile('123'), 'picture'))->getStatusCode());
        self::assertSame(413, $kernel->handle($this->createRequest('/picture', $this->createFile('1234'), 'picture'))->getStatusCode());
    }

    public function testArgumentMustBeNullable(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The "$file" argument must be typed');

        $this->boot()->handle($this->createRequest('/not-nullable', $this->createFile('content')), catch: false);
    }

    public function testNothingIsStoredWhenTheAccessIsDenied(): void
    {
        $kernel = $this->boot(security: true);

        $response = $kernel->handle($this->createChunkRequest($this->createFile('AAAA'), 0, 2, uri: '/denied/docs'));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame([], $response->headers->getCookies());
        self::assertSame([], glob($this->workspace.'/chunks/*'));

        // The access is checked first, even if the upload is invalid
        self::assertSame(403, $kernel->handle(Request::create('/denied/docs', 'POST'))->getStatusCode());
    }

    public function testUploadIsHandledWhenTheAccessIsGranted(): void
    {
        $kernel = $this->boot(security: true);

        $response = $kernel->handle($this->createChunkRequest($this->createFile('AAAA'), 0, 2, uri: '/granted/docs'));
        self::assertSame('{"folder":"docs","content":null}', $response->getContent());

        $response = $kernel->handle($this->createChunkRequest($this->createFile('BB'), 1, 2, uri: '/granted/docs'));
        self::assertSame('{"folder":"docs","content":"AAAABB"}', $response->getContent());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function boot(array $config = [], string $name = 'app', bool $security = false): TestKernel
    {
        return $this->kernel = new TestKernel($this->workspace, $config, $name, $security);
    }

    private function createRequest(string $uri, UploadedFile $file, string $paramName = 'file'): Request
    {
        return Request::create($uri, 'POST', files: [$paramName => $file]);
    }
}
