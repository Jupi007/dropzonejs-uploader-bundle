<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Tests\Service;

use Jupi\DropzoneJsUploaderBundle\Chunk\Chunk;
use Jupi\DropzoneJsUploaderBundle\Chunk\ChunkStorageInterface;
use Jupi\DropzoneJsUploaderBundle\Chunk\FilesystemChunkStorage;
use Jupi\DropzoneJsUploaderBundle\Exception\UploadFailedException;
use Jupi\DropzoneJsUploaderBundle\File\AssembledFile;
use Jupi\DropzoneJsUploaderBundle\Service\UploadManager;
use Jupi\DropzoneJsUploaderBundle\Tests\Fixtures\UploadTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class UploadManagerTest extends UploadTestCase
{
    public function testSingleRequest(): void
    {
        $file = $this->createFile('content');

        self::assertSame($file, $this->createManager()->handle($this->createSingleRequest($file)));
    }

    public function testPendingChunk(): void
    {
        self::assertNull($this->createManager()->handle($this->createChunkRequest($this->createFile('AAAA'), 0, 2)));
    }

    public function testCompletingChunk(): void
    {
        $path = $this->workspace.'/assembled';
        $this->filesystem->dumpFile($path, 'AAAABB');

        $file = $this->createManager($path)->handle($this->createChunkRequest($this->createFile('BB'), 1, 2));

        self::assertInstanceOf(AssembledFile::class, $file);
        self::assertSame($path, $file->getPathname());
        self::assertSame('file.txt', $file->getClientOriginalName());
        self::assertSame('text/plain', $file->getClientMimeType());
        self::assertTrue($file->isValid());
    }

    public function testParamName(): void
    {
        $file = $this->createFile('content');
        $manager = new UploadManager($this->createStorage(null), 'document');

        self::assertSame($file, $manager->handle($this->createSingleRequest($file, 'document')));
        self::assertSame($file, $manager->handle($this->createSingleRequest($file, 'picture'), 'picture'));
    }

    public function testMissingFile(): void
    {
        $this->assertRejected(400, Request::create('/', 'POST'));
    }

    #[DataProvider('provideUploadErrors')]
    public function testUploadError(int $error, int $statusCode): void
    {
        $file = new UploadedFile('', 'file.txt', error: $error, test: true);

        $this->assertRejected($statusCode, $this->createSingleRequest($file));
        $this->assertRejected($statusCode, $this->createChunkRequest($file, 0, 2));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function provideUploadErrors(): iterable
    {
        yield 'too large' => [\UPLOAD_ERR_INI_SIZE, 413];
        yield 'partial' => [\UPLOAD_ERR_PARTIAL, 400];
        yield 'server misconfiguration' => [\UPLOAD_ERR_NO_TMP_DIR, 500];
    }

    public function testMaxFileSize(): void
    {
        $manager = new UploadManager($this->createStorage(null), maxFileSize: 6);

        self::assertNotNull($manager->handle($this->createSingleRequest($this->createFile('123456'))));
        self::assertNull($manager->handle($this->createChunkRequest($this->createFile('BB'), 1, 2)));

        $this->assertRejected(413, $this->createSingleRequest($this->createFile('1234567')), $manager);
        $this->assertRejected(413, $this->createChunkRequest($this->createFile('BBB'), 1, 2), $manager);
        // Rejected from the first chunk when there are too many of them
        $this->assertRejected(413, $this->createChunkRequest($this->createFile('AAAA'), 0, 3), $manager);

        self::assertNotNull($manager->handle($this->createSingleRequest($this->createFile('1234567')), maxFileSize: 7));
    }

    public function testUploadsOfDifferentUsersAreIsolated(): void
    {
        $tokenStorage = new TokenStorage();
        $manager = new UploadManager(new FilesystemChunkStorage($this->workspace.'/chunks'), tokenStorage: $tokenStorage);
        $send = function (string $user, string $content, int $index) use ($tokenStorage, $manager): ?UploadedFile {
            $tokenStorage->setToken(new UsernamePasswordToken(new InMemoryUser($user, null), 'main'));

            return $manager->handle($this->createChunkRequest($this->createFile($content), $index, 2));
        };

        self::assertNull($send('alice', 'AAAA', 0));
        self::assertNull($send('bob', 'EVIL', 1));
        self::assertNull($send('bob', 'EVIL', 1));
        self::assertSame('AAAABB', $send('alice', 'BB', 1)?->getContent());
    }

    public function testStorageErrorDoesNotLeakThePath(): void
    {
        // A file can't be used as a directory
        $path = $this->workspace.'/not-a-directory';
        $this->filesystem->dumpFile($path, '');
        $manager = new UploadManager(new FilesystemChunkStorage($path));

        try {
            $manager->handle($this->createChunkRequest($this->createFile('AAAA'), 0, 2));
            self::fail('The upload should have been rejected.');
        } catch (UploadFailedException $e) {
            self::assertSame(500, $e->getStatusCode());
            self::assertStringNotContainsString($path, $e->getMessage());
            self::assertInstanceOf(IOException::class, $e->getPrevious());
        }
    }

    private function createSingleRequest(UploadedFile $file, string $paramName = 'file'): Request
    {
        return Request::create('/', 'POST', files: [$paramName => $file]);
    }

    private function createManager(?string $assembledPath = null): UploadManager
    {
        return new UploadManager($this->createStorage($assembledPath));
    }

    private function createStorage(?string $assembledPath): ChunkStorageInterface
    {
        return new class($assembledPath) implements ChunkStorageInterface {
            public function __construct(private readonly ?string $path)
            {
            }

            public function store(Chunk $chunk): ?string
            {
                return $this->path;
            }

            public function getId(): string
            {
                return 'test';
            }
        };
    }

    private function assertRejected(int $statusCode, Request $request, ?UploadManager $manager = null): void
    {
        try {
            ($manager ?? $this->createManager())->handle($request);
        } catch (UploadFailedException $e) {
            self::assertSame($statusCode, $e->getStatusCode());

            return;
        }

        self::fail('The upload should have been rejected.');
    }
}
