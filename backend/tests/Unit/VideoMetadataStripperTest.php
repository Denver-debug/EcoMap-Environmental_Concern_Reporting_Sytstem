<?php

use App\Support\VideoMetadataStripper;

/**
 * Write bytes to a temporary file and return its path.
 */
function videoFile(string $bytes): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'strip-test-');
    file_put_contents($path, $bytes);

    return $path;
}

it('removes the recording location from every metadata box and keeps the file playable', function () {
    $original = mp4WithLocation('+12.9876+121.4567/');
    $path = videoFile($original);

    $cleared = VideoMetadataStripper::strip($path);
    $stripped = (string) file_get_contents($path);

    expect($cleared)->toBe(3)
        ->and($stripped)->not->toContain('+12.9876+121.4567/')
        ->and($stripped)->not->toContain('com.apple.quicktime.location')
        // Same length and the same media samples, so every offset stays valid.
        ->and(strlen($stripped))->toBe(strlen($original))
        ->and(substr($stripped, -256))->toBe(str_repeat("\x42", 256))
        ->and($stripped)->toContain('mvhd')
        ->and($stripped)->toContain('tkhd')
        ->and(substr_count($stripped, 'free'))->toBe(3);

    unlink($path);
});

it('empties an embedded XMP packet', function () {
    $xmp = "\xBE\x7A\xCF\xCB\x97\xA9\x42\xE8\x9C\x71\x99\x94\x91\xE3\xAF\xAC".'<x:xmpmeta><exif:GPSLatitude>12,58.2N</exif:GPSLatitude></x:xmpmeta>';
    $path = videoFile(isoBox('ftyp', 'isom').isoBox('uuid', $xmp).isoBox('moov', isoBox('mvhd', str_repeat("\0", 100))).isoBox('mdat', 'samples'));

    VideoMetadataStripper::strip($path);

    expect((string) file_get_contents($path))->not->toContain('GPSLatitude');
    unlink($path);
});

it('reads 64-bit box sizes and a last box that runs to the end of the file', function () {
    $large = pack('N', 1).'mdat'.pack('J', 16 + 4).'data';
    $path = videoFile(isoBox('ftyp', 'isom').isoBox('moov', isoBox('udta', 'Brgy. Malamig')).$large.pack('N', 0).'free'.'trailing');

    VideoMetadataStripper::strip($path);

    expect((string) file_get_contents($path))->not->toContain('Malamig');
    unlink($path);
});

it('refuses files that are not MP4 or MOV videos', function (string $bytes) {
    $path = videoFile($bytes);

    try {
        expect(fn () => VideoMetadataStripper::strip($path))->toThrow(InvalidArgumentException::class);
    } finally {
        unlink($path);
    }
})->with([
    'a JPEG photo' => ["\xFF\xD8\xFF\xE0".str_repeat("\0", 64)],
    'no movie header' => [isoBox('ftyp', 'isom').isoBox('mdat', 'samples')],
    'not starting with ftyp' => [isoBox('moov', isoBox('mvhd', 'x')).isoBox('ftyp', 'isom')],
    'a box larger than the file' => [isoBox('ftyp', 'isom').pack('N', 4096).'moov'.'short'],
    'a box smaller than its header' => [isoBox('ftyp', 'isom').pack('N', 4).'moov'],
    'trailing bytes' => [isoBox('ftyp', 'isom').isoBox('moov', isoBox('mvhd', 'x')).'xyz'],
    'an empty file' => [''],
]);
