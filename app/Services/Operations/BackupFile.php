<?php

namespace App\Services\Operations;

use Generator;
use RuntimeException;

/**
 * Compressed, encrypted files: "TFB1", a header, then length-prefixed XChaCha20-Poly1305
 * chunks (libsodium secretstream). Changed, reordered or cut-off files are detected.
 */
final class BackupFile
{
    private const MAGIC = 'TFB1';

    private const CHUNK = 65536;

    /** @param iterable<string> $source */
    public static function write(string $path, string $key, iterable $source): void
    {
        $file = self::open($path, 'xb');
        try {
            chmod($path, 0600);
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
            self::put($file, self::MAGIC.$header);
            $gzip = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
            $buffer = '';
            $push = function (string $chunk, bool $last) use (&$state, $file) {
                $tag = $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
                $sealed = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag);
                self::put($file, pack('N', strlen($sealed)).$sealed);
            };
            foreach ($source as $data) {
                $buffer .= deflate_add($gzip, $data, ZLIB_NO_FLUSH);
                while (strlen($buffer) > self::CHUNK) {
                    $push(substr($buffer, 0, self::CHUNK), false);
                    $buffer = substr($buffer, self::CHUNK);
                }
            }
            $push($buffer.deflate_add($gzip, '', ZLIB_FINISH), true);
            if (! fflush($file) || ! fsync($file)) {
                throw new RuntimeException('The backup could not be written to disk.');
            }
        } finally {
            fclose($file);
        }
    }

    /** Yields the original content. Throws when the key is wrong or the file is damaged. */
    public static function read(string $path, string $key): Generator
    {
        $file = self::open($path, 'rb');
        try {
            if (fread($file, 4) !== self::MAGIC) {
                throw new RuntimeException('This is not a TrackFlow backup.');
            }
            $header = (string) fread($file, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            if (strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
                throw new RuntimeException('The backup is cut off.');
            }
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
            $gzip = inflate_init(ZLIB_ENCODING_GZIP);
            do {
                $length = (string) stream_get_contents($file, 4);
                $size = strlen($length) === 4 ? unpack('N', $length)[1] : 0;
                if ($size < 1 || $size > self::CHUNK * 4) {
                    throw new RuntimeException('The backup is cut off or damaged.');
                }
                $opened = sodium_crypto_secretstream_xchacha20poly1305_pull($state, (string) stream_get_contents($file, $size));
                if ($opened === false) {
                    throw new RuntimeException('The backup is damaged, or this is not the key it was made with.');
                }
                [$chunk, $tag] = $opened;
                yield (string) inflate_add($gzip, $chunk);
            } while ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
            if (inflate_get_status($gzip) !== ZLIB_STREAM_END) {
                throw new RuntimeException('The backup is cut off.');
            }
        } finally {
            fclose($file);
        }
    }

    /** @return resource */
    private static function open(string $path, string $mode)
    {
        return @fopen($path, $mode) ?: throw new RuntimeException('Cannot open '.$path);
    }

    /** @param resource $file */
    private static function put($file, string $data): void
    {
        // A full disk writes less than asked.
        if (fwrite($file, $data) !== strlen($data)) {
            throw new RuntimeException('The disk is full or not writable.');
        }
    }
}
