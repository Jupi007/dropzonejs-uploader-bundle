<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle\Tests\Service;

use Jupi\DropzoneJsUploaderBundle\Service\UploadManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class UploadManagerTest extends TestCase
{
    private const CHUNK_SIZE = 4;

    private Filesystem $filesystem;
    private RequestStack $requestStack;
    private UploadManager $manager;
    private string $uuid;
    private string $sourceDir;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->requestStack = new RequestStack();
        $this->manager = new UploadManager($this->requestStack, new NullLogger());

        $hex = bin2hex(random_bytes(16));
        $this->uuid = implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20)]);

        $this->sourceDir = sys_get_temp_dir().'/dropzone_tests_'.$hex;
        $this->filesystem->mkdir($this->sourceDir);
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove([$this->sourceDir, $this->getTempFilePath()]);
    }

    public function testSingleRequest(): void
    {
        $this->pushRequest([], $this->createFile('content'));

        $file = $this->manager->handleCurrentRequest();

        self::assertSame('content', $file?->getContent());
        self::assertFalse($this->manager->isUploadFailed());
    }

    public function testMissingFileFails(): void
    {
        $this->pushRequest([], null);

        self::assertNull($this->manager->handleCurrentRequest());
        self::assertTrue($this->manager->isUploadFailed());
    }

    #[DataProvider('provideContents')]
    public function testChunkedUpload(string $content): void
    {
        $chunks = str_split($content, self::CHUNK_SIZE) ?: [''];
        $lastIndex = \count($chunks) - 1;

        foreach ($chunks as $index => $chunk) {
            $file = $this->sendChunk($chunk, $index, \count($chunks), \strlen($content));

            self::assertFalse($this->manager->isUploadFailed(), $this->manager->getUploadFailedMessage());

            if ($index < $lastIndex) {
                self::assertNull($file);
            } else {
                self::assertInstanceOf(UploadedFile::class, $file);
                self::assertTrue($file->isValid());
                self::assertSame($content, $file->getContent());
                self::assertSame('file.txt', $file->getClientOriginalName());
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideContents(): iterable
    {
        yield 'partial last chunk' => ['AAAABBBBCC'];
        yield 'exact multiple of the chunk size' => ['AAAABBBB'];
        yield 'single partial chunk' => ['AA'];
        yield 'single full chunk' => ['AAAA'];
        yield 'empty file' => [''];
    }

    public function testUnexpectedChunkSizeFails(): void
    {
        self::assertNull($this->sendChunk('AA', 0, 2, 6));
        self::assertTrue($this->manager->isUploadFailed());
        self::assertFileDoesNotExist($this->getTempFilePath());
    }

    public function testZeroChunkSizeFails(): void
    {
        self::assertNull($this->sendChunk('AAAA', 0, 1, 4, ['dzchunksize' => '0']));
        self::assertTrue($this->manager->isUploadFailed());
    }

    public function testPathTraversalIsRejected(): void
    {
        // "<uuid>/x" makes the "phpdropzonejs<uuid>" directory, then "<uuid>/../<dir>/evil.php" goes through it
        self::assertNull($this->sendChunk('evil', 1, 3, 12, ['dzuuid' => $this->uuid.'/x']));
        self::assertTrue($this->manager->isUploadFailed());
        self::assertFileDoesNotExist($this->getTempFilePath());

        $traversal = $this->uuid.'/../'.basename($this->sourceDir).'/evil.php';

        self::assertNull($this->sendChunk('evil', 1, 3, 12, ['dzuuid' => $traversal]));
        self::assertTrue($this->manager->isUploadFailed());
        self::assertFileDoesNotExist($this->sourceDir.'/evil.php');
    }

    /**
     * @param array<string, string> $inputs
     */
    private function sendChunk(string $content, int $index, int $count, int $totalSize, array $inputs = []): ?UploadedFile
    {
        $this->manager->reset();
        $this->pushRequest($inputs + [
            'dzuuid' => $this->uuid,
            'dzchunkindex' => (string) $index,
            'dzchunksize' => (string) self::CHUNK_SIZE,
            'dzchunkbyteoffset' => (string) ($index * self::CHUNK_SIZE),
            'dztotalchunkcount' => (string) $count,
            'dztotalfilesize' => (string) $totalSize,
        ], $this->createFile($content));

        return $this->manager->handleCurrentRequest();
    }

    /**
     * @param array<string, string> $inputs
     */
    private function pushRequest(array $inputs, ?UploadedFile $file): void
    {
        $this->requestStack->push(Request::create('/', 'POST', $inputs, files: null === $file ? [] : ['file' => $file]));
    }

    private function createFile(string $content): UploadedFile
    {
        $path = $this->filesystem->tempnam($this->sourceDir, 'chunk');
        $this->filesystem->dumpFile($path, $content);

        return new UploadedFile($path, 'file.txt', test: true);
    }

    private function getTempFilePath(): string
    {
        return sys_get_temp_dir().'/phpdropzonejs'.$this->uuid;
    }
}
