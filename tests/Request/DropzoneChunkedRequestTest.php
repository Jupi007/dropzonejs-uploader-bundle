<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Tests\Request;

use Jupi\DropzoneJsUploaderBundle\Exception\BadDropzoneRequest;
use Jupi\DropzoneJsUploaderBundle\Request\DropzoneChunkedRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

final class DropzoneChunkedRequestTest extends TestCase
{
    private const UUID = '3f2b8c1e-5d4a-4c6b-9e7f-0a1b2c3d4e5f';

    public function testValidRequest(): void
    {
        $request = $this->createRequest(['dzchunkindex' => '1']);

        self::assertSame(self::UUID, $request->getUuid());
        self::assertSame(1, $request->getChunkIndex());
        self::assertFalse($request->isFirstChunk());
        self::assertTrue($request->isLastChunk());
    }

    public function testUppercaseUuidIsAccepted(): void
    {
        $uuid = strtoupper(self::UUID);

        self::assertSame($uuid, $this->createRequest(['dzuuid' => $uuid])->getUuid());
    }

    #[DataProvider('provideInvalidUuids')]
    public function testInvalidUuidIsRejected(string $uuid): void
    {
        $this->expectException(BadDropzoneRequest::class);
        $this->expectExceptionMessage('The "dzuuid" request input key is not a valid UUID.');

        $this->createRequest(['dzuuid' => $uuid]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidUuids(): iterable
    {
        yield 'empty' => [''];
        yield 'not a UUID' => ['abc'];
        yield 'subdirectory' => ['/a'];
        yield 'path traversal' => ['/../../public/evil.php'];
        yield 'path traversal after a UUID' => [self::UUID.'/../../evil.php'];
        yield 'path traversal before a UUID' => ['/../'.self::UUID];
        yield 'trailing newline' => [self::UUID."\n"];
        yield 'null byte' => [self::UUID."\0"];
    }

    #[DataProvider('provideOutOfRangeIntegers')]
    public function testOutOfRangeIntegerIsRejected(string $key, string $value): void
    {
        $this->expectException(BadDropzoneRequest::class);
        $this->expectExceptionMessage(\sprintf('The "%s" request input key must be at least', $key));

        $this->createRequest([$key => $value]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideOutOfRangeIntegers(): iterable
    {
        yield 'negative chunk index' => ['dzchunkindex', '-1'];
        yield 'zero chunk size' => ['dzchunksize', '0'];
        yield 'negative chunk size' => ['dzchunksize', '-4'];
        yield 'negative byte offset' => ['dzchunkbyteoffset', '-1'];
        yield 'zero chunk count' => ['dztotalchunkcount', '0'];
        yield 'negative file size' => ['dztotalfilesize', '-1'];
    }

    #[DataProvider('provideLastChunkSizes')]
    public function testLastChunkSize(int $totalFileSize, int $totalChunkCount, int $expected): void
    {
        $request = $this->createRequest([
            'dzchunkindex' => (string) ($totalChunkCount - 1),
            'dztotalchunkcount' => (string) $totalChunkCount,
            'dztotalfilesize' => (string) $totalFileSize,
        ]);

        self::assertSame($expected, $request->getLastChunkSize());
        self::assertSame($expected, $request->getChunkSize());
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function provideLastChunkSizes(): iterable
    {
        yield 'partial last chunk' => [6, 2, 2];
        yield 'exact multiple of the chunk size' => [8, 2, 4];
        yield 'file smaller than a chunk' => [3, 1, 3];
        yield 'file of exactly one chunk' => [4, 1, 4];
        yield 'empty file' => [0, 1, 0];
    }

    /**
     * @param array<string, string> $inputs
     */
    private function createRequest(array $inputs): DropzoneChunkedRequest
    {
        return new DropzoneChunkedRequest(Request::create('/', 'POST', $inputs + [
            'dzuuid' => self::UUID,
            'dzchunkindex' => '0',
            'dzchunksize' => '4',
            'dzchunkbyteoffset' => '0',
            'dztotalchunkcount' => '2',
            'dztotalfilesize' => '6',
        ], files: ['file' => new UploadedFile(__FILE__, 'file.txt', test: true)]));
    }
}
