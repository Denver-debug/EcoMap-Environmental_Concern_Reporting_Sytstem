<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Removes user metadata from MP4 and QuickTime (MOV) videos without
 * re-encoding them. Phones record where a video was taken in metadata
 * boxes: Android in moov/udta (©xyz), iPhone in moov/meta (ISO 6709
 * location) and udta. Those boxes, and XMP packets, are turned into
 * "free" boxes of the same size with their contents zeroed, so every
 * offset in the file stays valid and players skip them.
 *
 * The file must be an ISO base media file whose top-level boxes account
 * for its whole length and that has a movie header (moov); anything else
 * is refused rather than stored unchecked.
 */
final class VideoMetadataStripper
{
    /**
     * Boxes whose children are walked.
     */
    private const CONTAINERS = ['moov', 'trak', 'mdia', 'minf', 'edts', 'moof', 'traf', 'mvex'];

    /**
     * Metadata boxes emptied wherever they appear.
     */
    private const METADATA = ['udta', 'meta'];

    /**
     * The uuid box type of an embedded XMP packet.
     */
    private const XMP_UUID = "\xBE\x7A\xCF\xCB\x97\xA9\x42\xE8\x9C\x71\x99\x94\x91\xE3\xAF\xAC";

    private const MAX_DEPTH = 8;

    private const MAX_BOXES = 50_000;

    /** @var resource */
    private $handle;

    private int $boxes = 0;

    private int $cleared = 0;

    /**
     * Strip the file in place. Returns how many metadata boxes were emptied.
     *
     * @throws InvalidArgumentException when the file is not a readable MP4 or MOV
     */
    public static function strip(string $path): int
    {
        $handle = @fopen($path, 'r+b');

        if ($handle === false) {
            throw new InvalidArgumentException('The video could not be opened.');
        }

        try {
            $stripper = new self($handle);
            $size = (int) fstat($handle)['size'];
            $topLevel = $stripper->walk(0, $size, 0);

            if (($topLevel[0] ?? null) !== 'ftyp' || ! in_array('moov', $topLevel, true)) {
                throw new InvalidArgumentException('The file is not an MP4 or MOV video.');
            }

            return $stripper->cleared;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function __construct($handle)
    {
        $this->handle = $handle;
    }

    /**
     * Walk the boxes between two offsets and return their types in order.
     *
     * @return list<string>
     */
    private function walk(int $start, int $end, int $depth): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('The video structure is nested too deeply.');
        }

        $types = [];
        $offset = $start;

        while ($offset < $end) {
            if (++$this->boxes > self::MAX_BOXES) {
                throw new InvalidArgumentException('The video has too many parts.');
            }

            if ($end - $offset < 8) {
                throw new InvalidArgumentException('The video ends in the middle of a part.');
            }

            $header = $this->read($offset, 8);
            $length = unpack('N', substr($header, 0, 4))[1];
            $type = substr($header, 4, 4);
            $headerSize = 8;

            if ($length === 1) {
                $large = unpack('J', $this->read($offset + 8, 8))[1];
                $length = is_int($large) ? $large : -1;
                $headerSize = 16;
            } elseif ($length === 0) {
                // The last box may extend to the end of its parent.
                $length = $end - $offset;
            }

            if ($length < $headerSize || $offset + $length > $end) {
                throw new InvalidArgumentException('The video has a part with an impossible size.');
            }

            $types[] = $type;

            if (in_array($type, self::METADATA, true) || ($type === 'uuid' && $this->isXmp($offset + $headerSize, $length - $headerSize))) {
                $this->clear($offset, $headerSize, $length);
            } elseif (in_array($type, self::CONTAINERS, true)) {
                $this->walk($offset + $headerSize, $offset + $length, $depth + 1);
            }

            $offset += $length;
        }

        return $types;
    }

    private function isXmp(int $offset, int $available): bool
    {
        return $available >= 16 && $this->read($offset, 16) === self::XMP_UUID;
    }

    /**
     * Rename a box to "free" and overwrite everything after its header.
     */
    private function clear(int $offset, int $headerSize, int $length): void
    {
        fseek($this->handle, $offset + 4);
        fwrite($this->handle, 'free');

        $remaining = $length - $headerSize;
        fseek($this->handle, $offset + $headerSize);

        while ($remaining > 0) {
            $chunk = min($remaining, 65536);
            fwrite($this->handle, str_repeat("\0", $chunk));
            $remaining -= $chunk;
        }

        $this->cleared++;
    }

    private function read(int $offset, int $length): string
    {
        fseek($this->handle, $offset);
        $bytes = fread($this->handle, $length);

        if ($bytes === false || strlen($bytes) !== $length) {
            throw new InvalidArgumentException('The video ends unexpectedly.');
        }

        return $bytes;
    }
}
