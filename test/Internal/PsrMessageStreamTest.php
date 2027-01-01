<?php declare(strict_types=1);

namespace Amp\Http\Client\Psr7\Internal;

use Amp\ByteStream\ReadableBuffer;
use Amp\ByteStream\ReadableIterableStream;
use Amp\Pipeline\Pipeline;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Amp\Http\Client\Psr7\Internal\PsrMessageStream
 */
class PsrMessageStreamTest extends TestCase
{
    public function testToStringReturnsContentFromStream(): void
    {
        $inputStream = new ReadableBuffer('abcd');
        $requestStream = new PsrMessageStream($inputStream);

        self::assertSame('abcd', (string) $requestStream);
    }

    public function testReadAfterCloseThrowsException(): void
    {
        $inputStream = new ReadableBuffer('a');

        $requestStream = new PsrMessageStream($inputStream);
        $requestStream->close();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Stream is closed');

        $requestStream->read(1);
    }

    public function testReadAfterDetachThrowsException(): void
    {
        $inputStream = new ReadableBuffer('a');

        $requestStream = new PsrMessageStream($inputStream);
        $requestStream->detach();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Stream is closed');

        $requestStream->read(1);
    }

    public function testEofBeforeReadReturnsFalse(): void
    {
        $inputStream = new ReadableBuffer('');
        $requestStream = new PsrMessageStream($inputStream);

        self::assertFalse($requestStream->eof());
    }

    public function testEofAfterPartialReadReturnsFalse(): void
    {
        $inputStream = new ReadableBuffer('ab');

        $requestStream = new PsrMessageStream($inputStream);
        $requestStream->read(1);

        self::assertFalse($requestStream->eof());
    }

    public function testEofAfterFullReadReturnsTrue(): void
    {
        $inputStream = new ReadableBuffer('a');

        $requestStream = new PsrMessageStream($inputStream);
        $requestStream->read(2);

        self::assertTrue($requestStream->eof());
    }

    public function testTell(): void
    {
        $inputStream = new ReadableBuffer('abcdef');
        $requestStream = new PsrMessageStream($inputStream);

        $requestStream->read(1);
        self::assertSame(1, $requestStream->tell());

        $requestStream->read(2);
        self::assertSame(3, $requestStream->tell());

        $requestStream->read(3);
        self::assertSame(6, $requestStream->tell());

        self::assertFalse($requestStream->eof());

        self::assertSame('', $requestStream->read(8192));
        self::assertSame(6, $requestStream->tell());
        self::assertTrue($requestStream->eof());
        self::assertFalse($requestStream->isReadable());

    }

    public function testPartialReadsAcrossChunks(): void
    {
        $stream = new PsrMessageStream(new ReadableIterableStream(['abcdefgh', 'ijklmn']));

        self::assertSame('a', $stream->read(1));
        self::assertSame('', $stream->read(0));
        self::assertSame('bc', $stream->read(2));
        self::assertSame('defghij', $stream->read(7));
        self::assertSame(10, $stream->tell());
        self::assertSame('klmn', $stream->read(8));
        self::assertTrue($stream->eof());
        self::assertSame(14, $stream->tell());
    }

    public function testGetContentsAfterPartialReads(): void
    {
        $stream = new PsrMessageStream(new ReadableIterableStream(['abcdefgh', 'ijkl']));

        self::assertSame('ab', $stream->read(2));
        self::assertSame('cd', $stream->read(2));
        self::assertSame('e', $stream->read(1));
        self::assertSame('fghijkl', $stream->getContents());
        self::assertSame('', $stream->getContents());
    }

    public function testRewindThrowsException(): void
    {
        $inputStream = new ReadableBuffer('a');
        $requestStream = new PsrMessageStream($inputStream);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Source stream is not seekable');

        $requestStream->rewind();
    }

    public function testSeekThrowsException(): void
    {
        $inputStream = new ReadableBuffer('a');
        $requestStream = new PsrMessageStream($inputStream);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Source stream is not seekable');

        $requestStream->seek(0);
    }

    public function testGetSizeReturnsNull(): void
    {
        $inputStream = new ReadableBuffer('a');
        $requestStream = new PsrMessageStream($inputStream);

        self::assertNull($requestStream->getSize());
    }

    public function testIsSeekableReturnsFalse(): void
    {
        $inputStream = new ReadableBuffer('a');
        $requestStream = new PsrMessageStream($inputStream);

        self::assertFalse($requestStream->isSeekable());
    }

    public function testIsWritableReturnsFalse(): void
    {
        $inputStream = new ReadableBuffer('a');
        $requestStream = new PsrMessageStream($inputStream);

        self::assertFalse($requestStream->isWritable());
    }

    public function testWriteThrowsException(): void
    {
        $inputStream = new ReadableBuffer('a');
        $requestStream = new PsrMessageStream($inputStream);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Source stream is not writable');

        $requestStream->write('a');
    }

    public function testIsReadableAfterConstructionReturnsTrue(): void
    {
        $inputStream = new ReadableBuffer('a');
        $requestStream = new PsrMessageStream($inputStream);

        self::assertTrue($requestStream->isReadable());
    }

    public function testIsReadableAfterCloseReturnsFalse(): void
    {
        $inputStream = new ReadableBuffer('a');

        $requestStream = new PsrMessageStream($inputStream);
        $requestStream->close();

        self::assertFalse($requestStream->isReadable());
    }

    public function testIsReadableAfterDetachReturnsFalse(): void
    {
        $inputStream = new ReadableBuffer('a');

        $requestStream = new PsrMessageStream($inputStream);
        $requestStream->detach();

        self::assertFalse($requestStream->isReadable());
    }

    public function testGetContentsReadsAllDataFromStream(): void
    {
        $inputStream = new ReadableBuffer('abcd');
        $requestStream = new PsrMessageStream($inputStream);

        self::assertSame('abcd', $requestStream->getContents());
    }

    public function testGetMetadataReturnsNullWithKey(): void
    {
        $inputStream = new ReadableBuffer('a');
        $requestStream = new PsrMessageStream($inputStream);

        self::assertNull($requestStream->getMetadata('b'));
    }

    public function testGetMetadataReturnsEmptyArrayWithoutKey(): void
    {
        $inputStream = new ReadableBuffer('a');
        $requestStream = new PsrMessageStream($inputStream);

        self::assertSame([], $requestStream->getMetadata());
    }

    /**
     * @dataProvider providerReadChunks
     */
    public function testReadReturnsCorrectDataFromStreamReadingTwice(
        ?string $firstChunk,
        ?string $secondChunk,
        int $firstChunkSize,
        int $secondChunkSize,
        string $expectedFirstResult,
        string $expectedSecondResult
    ): void {
        $inputStream = new ReadableIterableStream(Pipeline::fromIterable(function () use ($secondChunk, $firstChunk) {
            yield $firstChunk;
            yield $secondChunk;
        }));

        $requestStream = new PsrMessageStream($inputStream);

        self::assertSame($expectedFirstResult, $requestStream->read($firstChunkSize));
        self::assertSame($expectedSecondResult, $requestStream->read($secondChunkSize));
    }

    public function providerReadChunks(): array
    {
        return [
            'Source chunks match target chunks' => ['a', 'b', 1, 1, 'a', 'b'],
            'Source chunks border within first target chunk' => ['ab', 'c', 1, 2, 'a', 'bc'],
            'Source chunks border within second target chunk' => ['a', 'bc', 2, 1, 'ab', 'c'],
            'Second source chunk overflows second target chunk' => ['a', 'bc', 1, 1, 'a', 'b'],
        ];
    }
}
