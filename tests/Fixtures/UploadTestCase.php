<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Tests\Fixtures;

use Jupi\DropzoneJsUploaderBundle\Chunk\Chunk;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

abstract class UploadTestCase extends TestCase
{
    protected const CHUNK_SIZE = 4;

    protected Filesystem $filesystem;
    protected string $uuid;
    protected string $workspace;

    protected function setUp(): void
    {
        $hex = bin2hex(random_bytes(16));

        $this->uuid = implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20)]);
        $this->workspace = sys_get_temp_dir().'/dropzone_tests_'.$hex;
        $this->filesystem = new Filesystem();
        $this->filesystem->mkdir($this->workspace);
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->workspace);
    }

    protected function createFile(string $content): UploadedFile
    {
        $path = $this->filesystem->tempnam($this->workspace, 'source');
        $this->filesystem->dumpFile($path, $content);

        return new UploadedFile($path, 'file.txt', test: true);
    }

    /**
     * @param array<string, string> $inputs
     */
    protected function createChunkRequest(UploadedFile $file, int $index, int $totalChunkCount, array $inputs = [], string $paramName = 'file', string $uri = '/upload'): Request
    {
        return Request::create($uri, 'POST', $inputs + [
            'dzuuid' => $this->uuid,
            'dzchunkindex' => (string) $index,
            'dzchunksize' => (string) self::CHUNK_SIZE,
            'dzchunkbyteoffset' => (string) ($index * self::CHUNK_SIZE),
            'dztotalchunkcount' => (string) $totalChunkCount,
        ], files: [$paramName => $file]);
    }

    /**
     * @param array<string, string> $inputs
     */
    protected function createChunk(string $content, int $index, int $totalChunkCount, array $inputs = []): Chunk
    {
        $file = $this->createFile($content);

        return Chunk::fromRequest($this->createChunkRequest($file, $index, $totalChunkCount, $inputs), $file);
    }
}
