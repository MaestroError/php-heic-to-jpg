<?php

use Maestroerror\HeicToJpg;

test('Rejects input paths that are not regular files', function (string $source) {
    expect(fn () => HeicToJpg::convert($source))
        ->toThrow(RuntimeException::class, 'HEIC source must be an existing regular file');
})->with([
    'missing file' => [__DIR__ . '/images/missing.heic'],
    'directory' => [__DIR__ . '/images'],
]);

test('Converts a HEIC filename with spaces, an ampersand, and double hyphens', function () {
    $directory = sys_get_temp_dir() . '/heic-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    $image = $directory . '/photo & copy--.heic';

    try {
        copy(__DIR__ . '/images/image1.heic', $image);
        expect(substr(HeicToJpg::convert($image)->get(), 0, 3))->toBe("\xFF\xD8\xFF");
    } finally {
        foreach (glob($directory . '/*') as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
});

test('Passes literal paths to the fallback converter', function () {
    if (PHP_OS_FAMILY === 'Windows') {
        $this->markTestSkipped('The fallback fixture uses a POSIX shebang');
    }

    $directory = sys_get_temp_dir() . '/heic-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    $previousDirectory = getcwd();
    $source = 'photo & copy.heic';
    $converter = 'fallback converter';

    try {
        chdir($directory);
        // Sending a JPEG through the HEIC entry point forces the bundled converter to fail.
        copy(__DIR__ . '/images/apple.jpg', $source);
        file_put_contents($converter, <<<'PHP'
#!/usr/bin/env php
<?php
if ($argc !== 4 || $argv[1] !== 'heic' || $argv[2] !== 'photo & copy.heic') {
    exit(1);
}
exit(copy($argv[2], $argv[3]) ? 0 : 1);
PHP
        );
        chmod($converter, 0700);

        expect(HeicToJpg::convert($source, $converter)->get())->toBe(file_get_contents($source));
    } finally {
        chdir($previousDirectory);
        foreach (glob($directory . '/*') as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
});

test('Converts and saves to the file', function () {
    $resultImg = "saved-as-jpg.jpg";
    // Save converted image
    HeicToJpg::convert(__dir__ . "/images/image1.heic")->saveAs($resultImg);
    // Check mime type
    $mime = mime_content_type($resultImg);
    // Check image exists
    expect(file_exists($resultImg))->toBeTrue();
    // Check image is JPEG
    expect($mime == "image/jpeg")->toBeTrue();
    // Remove image
    unlink($resultImg);
});


test('Converts and gives content', function () {
    $resultImg = "saved-with-php.jpg";
    // Get content of converted image
    $jpg = HeicToJpg::convert(__dir__ . "/images/image1.heic")->get($resultImg);
    // Save image
    file_put_contents($resultImg, $jpg);
    // Get mime type
    $mime = mime_content_type($resultImg);
    // Check image exists
    expect(file_exists($resultImg))->toBeTrue();
    // Check image is JPEG
    expect($mime == "image/jpeg")->toBeTrue();
    // Remove image
    unlink($resultImg);
});
