<?php

use Maestroerror\HeicToJpg;

test('Accepts paths that cmd.exe keeps literal inside double quotes', function (string $path) {
    expect(HeicToJpg::isSafeWindowsArgument($path))->toBeTrue();
})->with([
    'plain path' => ['C:\\inetpub\\uploads\\IMG_5757.heic'],
    'spaces and ampersand' => ['C:\\uploads\\photo & copy--.heic'],
    'cmd metacharacters' => ['C:\\uploads\\a|b<c>d^e(f).heic'],
    'command separator' => ['C:\\uploads\;whoami;#.heic'],
    'unicode' => ['C:\\uploads\\fotka-žltá.heic'],
]);

test('Rejects paths that cmd.exe could interpret', function (string $path) {
    expect(HeicToJpg::isSafeWindowsArgument($path))->toBeFalse();
})->with([
    'empty' => [''],
    'double quote' => ['C:\\uploads\\a" & whoami & ".heic'],
    'percent expansion' => ['C:\\uploads\\%COMSPEC%.heic'],
    'delayed expansion' => ['C:\\uploads\\!COMSPEC!.heic'],
    'line break' => ["C:\\uploads\\a\r\nwhoami.heic"],
    'nul byte' => ["C:\\uploads\\a\0.heic"],
    'trailing backslash' => ['C:\\uploads\\'],
]);

test('Builds a quoted command line only from safe arguments', function () {
    expect(HeicToJpg::buildWindowsCommandLine(['C:\\bin\\heicToJpg.exe', 'C:\\up\\a & b.heic', 'C:\\up\\a & b.heic-1']))
        ->toBe('"C:\\bin\\heicToJpg.exe" "C:\\up\\a & b.heic" "C:\\up\\a & b.heic-1"');

    expect(HeicToJpg::buildWindowsCommandLine(['C:\\bin\\heicToJpg.exe', 'C:\\up\\100%.heic', 'out']))
        ->toBeNull();
});
