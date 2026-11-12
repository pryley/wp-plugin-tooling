<?php

/**
 * Write a zip of the files, keyed by their path inside it.
 *
 * @param array<string, string> $files
 */
function makeZip(string $path, array $files): void
{
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $contents) {
        $zip->addFromString($name, $contents);
    }
    $zip->close();
}

/**
 * The folders in the folder, sorted.
 *
 * @return string[]
 */
function folders(string $dir): array
{
    $folders = array_filter((array) scandir($dir), fn ($entry) => !str_starts_with((string) $entry, '.') && is_dir("{$dir}/{$entry}"));
    return array_values($folders);
}

test('a zip is unpacked to a folder of its name, without the folder that wraps its files', function () {
    $dir = scratch('');
    makeZip("{$dir}/zips/bricks.zip", ['bricks-theme/style.css' => 'bricks', 'bricks-theme/inc/setup.php' => '<?php']);
    makeZip("{$dir}/zips/loose.zip", ['plugin.php' => '<?php', 'inc/setup.php' => '<?php']);

    $run = runBin('unpack-zips', $dir, ['plugins', 'zips']);

    expect($run['code'])->toBe(0)
        ->and($run['output'])->toContain('unpacked  bricks')
        ->and(folders("{$dir}/plugins"))->toBe(['bricks', 'loose'])
        ->and(file_get_contents("{$dir}/plugins/bricks/style.css"))->toBe('bricks')
        ->and(is_file("{$dir}/plugins/bricks/inc/setup.php"))->toBeTrue()
        ->and(is_file("{$dir}/plugins/loose/plugin.php"))->toBeTrue()
        ->and(is_file("{$dir}/plugins/loose/inc/setup.php"))->toBeTrue();
});

test('a folder is left alone until its zip changes', function () {
    $dir = scratch('');
    makeZip("{$dir}/zips/bricks.zip", ['bricks/style.css' => 'one']);
    runBin('unpack-zips', $dir, ['plugins', 'zips']);
    file_put_contents("{$dir}/plugins/bricks/marker.txt", 'written after the first run');

    $kept = runBin('unpack-zips', $dir, ['plugins', 'zips']);
    $wasKept = is_file("{$dir}/plugins/bricks/marker.txt");
    makeZip("{$dir}/zips/bricks.zip", ['bricks/style.css' => 'two, and longer']);
    $again = runBin('unpack-zips', $dir, ['plugins', 'zips']);

    expect($kept['output'])->toContain('kept      bricks')
        ->and($wasKept)->toBeTrue()
        ->and($again['output'])->toContain('unpacked  bricks')
        ->and(file_get_contents("{$dir}/plugins/bricks/style.css"))->toBe('two, and longer')
        ->and(is_file("{$dir}/plugins/bricks/marker.txt"))->toBeFalse();
});

test('a folder whose zip is gone is deleted, and so is one that no zip made', function () {
    $dir = scratch('');
    makeZip("{$dir}/zips/bricks.zip", ['bricks/style.css' => 'bricks']);
    makeZip("{$dir}/zips/divi.zip", ['Divi/style.css' => 'divi']);
    runBin('unpack-zips', $dir, ['plugins', 'zips']);
    mkdir("{$dir}/plugins/stray");
    file_put_contents("{$dir}/plugins/stray/file.txt", 'stray');
    unlink("{$dir}/zips/divi.zip");

    $run = runBin('unpack-zips', $dir, ['plugins', 'zips']);

    expect($run['output'])->toContain('removed   divi')
        ->and($run['output'])->toContain('removed   stray')
        ->and(folders("{$dir}/plugins"))->toBe(['bricks']);
});

test('the zips of several folders are unpacked together, and a folder that does not exist is skipped', function () {
    $dir = scratch('');
    makeZip("{$dir}/core/bricks.zip", ['bricks/style.css' => 'bricks']);
    makeZip("{$dir}/premium/oxygen.zip", ['oxygen/plugin.php' => '<?php']);

    $run = runBin('unpack-zips', $dir, ['plugins', 'core', 'premium', 'missing']);

    expect($run['code'])->toBe(0)
        ->and(folders("{$dir}/plugins"))->toBe(['bricks', 'oxygen']);
});

test('only the named zips are unpacked, and a name without a zip is reported', function () {
    $dir = scratch('');
    makeZip("{$dir}/zips/bricks.zip", ['bricks/style.css' => 'bricks']);
    makeZip("{$dir}/zips/wpml.zip", ['wpml/plugin.php' => '<?php']);
    runBin('unpack-zips', $dir, ['plugins', 'zips']);

    $run = runBin('unpack-zips', $dir, ['plugins', 'zips', '--only=bricks,avada']);

    expect($run['code'])->toBe(0)
        ->and($run['output'])->toContain('no zip    avada')
        ->and($run['output'])->toContain('removed   wpml')
        ->and(folders("{$dir}/plugins"))->toBe(['bricks']);
});

test('two zips of one name stop the run', function () {
    $dir = scratch('');
    makeZip("{$dir}/core/bricks.zip", ['bricks/style.css' => 'core']);
    makeZip("{$dir}/premium/bricks.zip", ['bricks/style.css' => 'premium']);

    $run = runBin('unpack-zips', $dir, ['plugins', 'core', 'premium']);

    expect($run['code'])->toBe(1)
        ->and($run['output'])->toContain('Two zips are named bricks')
        ->and(folders("{$dir}/plugins"))->toBe([]);
});

test('a zip with a path outside the archive stops the run', function () {
    $dir = scratch('');
    makeZip("{$dir}/zips/bad.zip", ['bad/../../escaped.txt' => 'escaped']);

    $run = runBin('unpack-zips', $dir, ['plugins', 'zips']);

    expect($run['code'])->toBe(1)
        ->and($run['output'])->toContain('holds a path outside the archive')
        ->and(file_exists("{$dir}/escaped.txt"))->toBeFalse()
        ->and(folders("{$dir}/plugins"))->toBe([]);
});

test('the files macOS adds to a zip are left out', function () {
    $dir = scratch('');
    makeZip("{$dir}/zips/bricks.zip", ['bricks/style.css' => 'bricks', 'bricks/.DS_Store' => 'x', '__MACOSX/bricks/._style.css' => 'x']);

    runBin('unpack-zips', $dir, ['plugins', 'zips']);

    expect(is_file("{$dir}/plugins/bricks/style.css"))->toBeTrue()
        ->and(file_exists("{$dir}/plugins/bricks/.DS_Store"))->toBeFalse()
        ->and(file_exists("{$dir}/plugins/__MACOSX"))->toBeFalse();
});
