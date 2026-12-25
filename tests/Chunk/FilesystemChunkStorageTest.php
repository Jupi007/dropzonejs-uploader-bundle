<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Tests\Chunk;

use Jupi\DropzoneJsUploaderBundle\Chunk\FilesystemChunkStorage;
use Jupi\DropzoneJsUploaderBundle\Exception\UploadFailedException;
use Jupi\DropzoneJsUploaderBundle\Tests\Fixtures\UploadTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class FilesystemChunkStorageTest extends UploadTestCase
{
    private string $directory;
    private FilesystemChunkStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();

        // Doesn't exist yet, to check that it's created when needed
        $this->directory = $this->workspace.'/chunks';
        $this->storage = new FilesystemChunkStorage($this->directory);
    }

    #[DataProvider('provideContents')]
    public function testSequentialChunks(string $content): void
    {
        $chunks = str_split($content, self::CHUNK_SIZE) ?: [''];
        $path = null;

        foreach ($chunks as $index => $chunk) {
            self::assertNull($path);
            $path = $this->store($chunk, $index, \count($chunks));
        }

        $this->assertAssembled($content, $path);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideContents(): iterable
    {
        yield 'partial last chunk' => ['AAAABBBBCC'];
        yield 'full last chunk' => ['AAAABBBB'];
        yield 'single partial chunk' => ['AA'];
        yield 'single full chunk' => ['AAAA'];
        yield 'empty file' => [''];
    }

    public function testChunksCanArriveInAnyOrder(): void
    {
        self::assertNull($this->store('DD', 3, 4));
        self::assertNull($this->store('BBBB', 1, 4));
        self::assertNull($this->store('AAAA', 0, 4));
        $this->assertAssembled('AAAABBBBCCCCDD', $this->store('CCCC', 2, 4));
    }

    public function testRetriedChunkIsNotDuplicated(): void
    {
        self::assertNull($this->store('AAAA', 0, 3));
        self::assertNull($this->store('BBBB', 1, 3));
        self::assertNull($this->store('BBBB', 1, 3));
        $this->assertAssembled('AAAABBBBCC', $this->store('CC', 2, 3));
    }

    public function testCompletingChunkRetriedBeforeTheFileIsMoved(): void
    {
        $this->store('AAAA', 0, 2);
        $this->assertAssembled('AAAABB', $this->store('BB', 1, 2));

        // The controller failed before moving the file, so it gets another chance
        $this->assertAssembled('AAAABB', $this->store('BB', 1, 2));
    }

    public function testCompletingChunkRetriedAfterTheFileIsMoved(): void
    {
        $this->store('AAAA', 0, 2);
        $this->store('BB', 1, 2);
        $this->filesystem->remove($this->getPath());

        // Dropzone.js may retry several times
        $this->assertRejected(409, fn () => $this->store('BB', 1, 2));
        $this->assertRejected(409, fn () => $this->store('BB', 1, 2));

        self::assertNull($this->store('AAAA', 0, 2));
        $this->assertAssembled('AAAABB', $this->store('BB', 1, 2));
    }

    public function testFileCanBeSentAgainWithTheSameUuid(): void
    {
        // Dropzone.js keeps the same UUID when the user sends the file again
        for ($i = 0; $i < 2; ++$i) {
            self::assertNull($this->store('AAAA', 0, 2));
            $this->assertAssembled('AAAABB', $this->store('BB', 1, 2));
            $this->filesystem->remove($this->getPath());
        }
    }

    public function testChunkFromAnotherFileIsRejected(): void
    {
        self::assertNull($this->store('AAAA', 0, 2));
        $this->assertRejected(400, fn () => $this->store('BBBB', 1, 3));
        $this->assertAssembled('AAAABB', $this->store('BB', 1, 2));
    }

    public function testLostTempFileIsDetected(): void
    {
        self::assertNull($this->store('AAAA', 0, 2));
        $this->filesystem->remove($this->getPath());

        $this->assertRejected(409, fn () => $this->store('BB', 1, 2));
        $this->assertRejected(409, fn () => $this->store('BB', 1, 2));

        self::assertNull($this->store('AAAA', 0, 2));
        $this->assertAssembled('AAAABB', $this->store('BB', 1, 2));
    }

    public function testFilesAreOnlyReadableByTheirOwner(): void
    {
        $this->store('AAAA', 0, 2);

        self::assertSame(0600, fileperms($this->getPath()) & 0777);
        self::assertSame(0600, fileperms($this->getPath().'.json') & 0777);
    }

    public function testIdDependsOnTheDirectory(): void
    {
        $id = $this->storage->getId();

        self::assertNotSame('', $id);
        self::assertSame($id, (new FilesystemChunkStorage($this->directory))->getId());
        self::assertNotSame($id, (new FilesystemChunkStorage($this->workspace.'/other'))->getId());
    }

    public function testExpiredFilesAreRemoved(): void
    {
        [$expired, $recent, $unrelated] = $this->createOldFiles();

        $this->store('AAAA', 0, 2);

        self::assertFileDoesNotExist($expired);
        self::assertFileDoesNotExist($expired.'.json');
        self::assertFileExists($recent);
        self::assertFileExists($unrelated);
        self::assertFileExists($this->getPath());
    }

    public function testExpirationCanBeDisabled(): void
    {
        [$expired] = $this->createOldFiles();
        $this->storage = new FilesystemChunkStorage($this->directory, 0);

        $this->store('AAAA', 0, 2);

        self::assertFileExists($expired);
    }

    /**
     * @return array{string, string, string}
     */
    private function createOldFiles(): array
    {
        $expired = $this->directory.'/phpdropzonejs00000000-0000-4000-8000-000000000000';
        $recent = $this->directory.'/phpdropzonejs00000000-0000-4000-8000-000000000001';
        $unrelated = $this->directory.'/unrelated';

        $this->filesystem->mkdir($this->directory);
        $this->filesystem->touch([$expired, $expired.'.json', $unrelated], time() - 86500);
        $this->filesystem->touch($recent, time() - 86300);

        return [$expired, $recent, $unrelated];
    }

    private function store(string $content, int $index, int $totalChunkCount): ?string
    {
        return $this->storage->store($this->createChunk($content, $index, $totalChunkCount));
    }

    private function getPath(): string
    {
        return $this->directory.'/phpdropzonejs'.$this->createChunk('AAAA', 0, 2)->uploadId;
    }

    private function assertAssembled(string $expected, ?string $path): void
    {
        self::assertNotNull($path);
        self::assertStringEqualsFile($path, $expected);
    }

    private function assertRejected(int $statusCode, \Closure $callback): void
    {
        try {
            $callback();
        } catch (UploadFailedException $e) {
            self::assertSame($statusCode, $e->getStatusCode());

            return;
        }

        self::fail('The chunk should have been rejected.');
    }
}
