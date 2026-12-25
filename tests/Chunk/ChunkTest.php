<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Tests\Chunk;

use Jupi\DropzoneJsUploaderBundle\Chunk\Chunk;
use Jupi\DropzoneJsUploaderBundle\Exception\UploadFailedException;
use Jupi\DropzoneJsUploaderBundle\Tests\Fixtures\UploadTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class ChunkTest extends UploadTestCase
{
    public function testFirstChunk(): void
    {
        $chunk = $this->createChunk('AAAA', 0, 3);

        self::assertSame(0, $chunk->index);
        self::assertSame(0, $chunk->byteOffset);
        self::assertSame(4, $chunk->size);
        self::assertFalse($chunk->isLast());
        self::assertSame(8, $chunk->getMinimumFileSize());
    }

    #[DataProvider('provideLastChunks')]
    public function testLastChunk(string $content, int $totalChunkCount, int $expectedFileSize): void
    {
        $chunk = $this->createChunk($content, $totalChunkCount - 1, $totalChunkCount);

        self::assertTrue($chunk->isLast());
        self::assertSame(\strlen($content), $chunk->size);
        self::assertSame($expectedFileSize, $chunk->getMinimumFileSize());
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function provideLastChunks(): iterable
    {
        yield 'partial chunk' => ['CC', 3, 10];
        yield 'full chunk' => ['CCCC', 3, 12];
        yield 'only one chunk' => ['AA', 1, 2];
        yield 'empty file' => ['', 1, 0];
    }

    public function testUppercaseUuidIsAccepted(): void
    {
        $chunk = $this->createChunk('AAAA', 0, 2, ['dzuuid' => strtoupper($this->uuid)]);

        self::assertSame($this->createChunk('AAAA', 0, 2)->uploadId, $chunk->uploadId);
    }

    public function testUploadIdDependsOnTheScope(): void
    {
        $file = $this->createFile('AAAA');
        $request = $this->createChunkRequest($file, 0, 2);
        $uploadId = Chunk::fromRequest($request, $file, 'alice')->uploadId;

        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $uploadId);
        self::assertSame($uploadId, Chunk::fromRequest($request, $file, 'alice')->uploadId);
        self::assertNotSame($uploadId, Chunk::fromRequest($request, $file, 'bob')->uploadId);
    }

    public function testSizeOfTheOriginalFileIsIgnored(): void
    {
        // When Dropzone.js resizes an image, it still sends the size of the original one
        self::assertSame(6, $this->createChunk('BB', 1, 2, ['dztotalfilesize' => '999'])->getMinimumFileSize());
    }

    #[DataProvider('provideInvalidUuids')]
    public function testInvalidUuidIsRejected(string $uuid): void
    {
        $this->expectException(UploadFailedException::class);
        $this->expectExceptionMessage('The "dzuuid" request input is not a valid UUID.');

        $this->createChunk('AAAA', 0, 2, ['dzuuid' => $uuid]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidUuids(): iterable
    {
        $uuid = '3f2b8c1e-5d4a-4c6b-9e7f-0a1b2c3d4e5f';

        yield 'empty' => [''];
        yield 'not a UUID' => ['abc'];
        yield 'subdirectory' => ['/a'];
        yield 'path traversal' => ['/../../public/evil.php'];
        yield 'path traversal after a UUID' => [$uuid.'/../../evil.php'];
        yield 'path traversal before a UUID' => ['/../'.$uuid];
        yield 'trailing newline' => [$uuid."\n"];
        yield 'null byte' => [$uuid."\0"];
    }

    /**
     * @param array<string, string> $inputs
     */
    #[DataProvider('provideInvalidInputs')]
    public function testInvalidInputsAreRejected(array $inputs): void
    {
        $this->expectException(UploadFailedException::class);

        $this->createChunk('AAAA', 0, 2, $inputs);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function provideInvalidInputs(): iterable
    {
        yield 'not an integer' => [['dzchunkindex' => 'abc']];
        yield 'negative chunk index' => [['dzchunkindex' => '-1']];
        yield 'chunk index out of range' => [['dzchunkindex' => '2', 'dzchunkbyteoffset' => '8']];
        yield 'zero chunk size' => [['dzchunksize' => '0']];
        yield 'zero chunk count' => [['dztotalchunkcount' => '0']];
        yield 'negative byte offset' => [['dzchunkbyteoffset' => '-1']];
        yield 'wrong byte offset' => [['dzchunkindex' => '1', 'dzchunkbyteoffset' => '3']];
        yield 'integer overflow' => [['dztotalchunkcount' => (string) \PHP_INT_MAX]];
    }

    public function testMissingInputIsRejected(): void
    {
        $this->expectException(UploadFailedException::class);
        $this->expectExceptionMessage('dzchunkindex');

        Chunk::fromRequest(Request::create('/', 'POST', ['dzuuid' => $this->uuid]), $this->createFile('AAAA'));
    }

    #[DataProvider('provideInvalidSizes')]
    public function testInvalidSizeIsRejected(string $content, int $index): void
    {
        $this->expectException(UploadFailedException::class);
        $this->expectExceptionMessage('Chunk size doesn\'t match the expected one.');

        $this->createChunk($content, $index, 2);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideInvalidSizes(): iterable
    {
        yield 'first chunk too small' => ['AA', 0];
        yield 'first chunk too big' => ['AAAAA', 0];
        yield 'last chunk too big' => ['BBBBB', 1];
        yield 'empty last chunk' => ['', 1];
    }
}
