<?php

/*
 * macOS ships GNU Make 3.81, so plugin.mk must not use what later versions added.
 * CI runs a newer make, which would accept all of these.
 */

dataset('syntax newer than make 3.81', [
    'the ::= assignment (4.0)' => ['/::=/'],
    'the != shell assignment (4.0)' => ['/^\s*[A-Za-z_][A-Za-z0-9_]*\s*!=/m'],
    '.ONESHELL (3.82)' => ['/^\.ONESHELL\b/m'],
    '.RECIPEPREFIX (3.82)' => ['/\.RECIPEPREFIX/'],
    'undefine (3.82)' => ['/^\s*undefine\b/m'],
    'private variables (3.82)' => ['/^\s*private\s+[A-Za-z_]/m'],
    'the file function (4.0)' => ['/\$\(file\s/'],
    'the let function (4.4)' => ['/\$\(let\s/'],
    'the intcmp function (4.4)' => ['/\$\(intcmp\s/'],
]);

test('plugin.mk avoids syntax newer than make 3.81', function (string $pattern) {
    $makefile = (string) file_get_contents(dirname(__DIR__, 2).'/make/plugin.mk');

    expect(preg_match($pattern, $makefile))->toBe(0);
})->with('syntax newer than make 3.81');

/**
 * The recipe lines that `make check:all` runs for a plugin with these extra check targets.
 */
function checkAllRecipes(string $extra): string
{
    $dir = scratch('');
    $makefile = [
        'PLUGIN := fixture-plugin',
        'TOOLING := '.dirname(__DIR__, 2),
        "CHECK_ALL_EXTRA := {$extra}",
        '.PHONY: docker-check',
        'docker-check:',
        'include $(TOOLING)/make/plugin.mk',
        '.PHONY: check\:copies',
        'check\:copies:',
        "\t@echo copies ran",
        '.PHONY: lint',
        'lint:',
        "\t@echo lint ran",
    ];
    file_put_contents("{$dir}/Makefile", implode("\n", $makefile)."\n");
    // -n prints the recipe lines without running them
    exec(sprintf('make --no-print-directory -n -C %s check:all 2>&1', escapeshellarg($dir)), $output, $code);
    expect($code)->toBe(0);
    return implode("\n", $output);
}

test('check:all runs the analyser, every suite and the compatibility checks, then the targets a plugin adds', function () {
    $recipes = checkAllRecipes('lint check:copies');

    $positions = array_map(fn (string $line) => strpos($recipes, $line), [ // order is intentional
        'vendor/bin/phpstan analyse',
        'composer test',
        '--test-directory=tests/multisite',
        "phpcs' --standard=phpcs.xml",
        'echo lint ran',
        'echo copies ran',
    ]);
    $sorted = $positions;
    sort($sorted);
    expect($positions)->not->toContain(false);
    expect($positions)->toBe($sorted);
});

test('check:all runs only the shared checks for a plugin that adds none', function () {
    $recipes = checkAllRecipes('');

    expect($recipes)->toContain("phpcs' --standard=phpcs.xml");
    expect($recipes)->not->toContain('echo lint ran');
});
