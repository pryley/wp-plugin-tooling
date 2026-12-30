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

/**
 * Run `make test:builders` for a plugin with two builders, where only the zip of bricks exists.
 * A stand-in npx prints its arguments.
 *
 * @return array{dir: string, output: string}
 */
function runBuilders(string $arguments = ''): array
{
    $dir = scratch('');
    mkdir("{$dir}/bin");
    mkdir("{$dir}/tests/builders", 0777, true);
    mkdir("{$dir}/zips");
    file_put_contents("{$dir}/bin/npx", "#!/bin/sh\necho \"npx \$*\"\n");
    chmod("{$dir}/bin/npx", 0755);
    $zip = new ZipArchive();
    $zip->open("{$dir}/zips/bricks.zip", ZipArchive::CREATE);
    $zip->addFromString('bricks/style.css', '/* Theme Name: Bricks */');
    $zip->close();
    $makefile = [
        'PLUGIN := fixture-plugin',
        'TOOLING := '.dirname(__DIR__, 2),
        'BUILDERS := avada bricks',
        'BUILDER_ZIPS_avada := avada fusion-builder',
        'ZIPS := zips',
        'ZIPS_INTO := unpacked',
        '.PHONY: docker-check',
        'docker-check:',
        'include $(TOOLING)/make/plugin.mk',
    ];
    file_put_contents("{$dir}/Makefile", implode("\n", $makefile)."\n");
    $command = sprintf('PATH=%s:"$PATH" make --no-print-directory -C %s test:builders %s 2>&1',
        escapeshellarg("{$dir}/bin"),
        escapeshellarg($dir),
        $arguments
    );
    exec($command, $output, $code);
    expect($code)->toBe(0);
    return ['dir' => $dir, 'output' => implode("\n", $output)];
}

test('test:builders unpacks the zips and runs the suite of each builder that has its zips', function () {
    $run = runBuilders();

    expect(is_file("{$run['dir']}/unpacked/bricks/style.css"))->toBeTrue();
    expect($run['output'])->toContain('skipped, missing: avada.zip fusion-builder.zip');
    expect($run['output'])->toContain('env XDEBUG_MODE=off BUILDER=bricks php');
    expect($run['output'])->toContain('-c tests/builders/phpunit.xml --colors=always --testsuite=bricks');
    expect($run['output'])->not->toContain('BUILDER=avada');
});

test('test:builders runs one builder when it is named', function () {
    $run = runBuilders('BUILDER=avada');

    expect($run['output'])->toContain('─── avada ───');
    expect($run['output'])->not->toContain('─── bricks ───');
});

test('compat gives wp-since the committed files that ship', function () {
    $dir = scratch('');
    $files = [
        '.gitattributes' => "/.* export-ignore\n",
        '.scratch/local.php' => '<?php',
        'Makefile' => "PLUGIN := fixture-plugin\nTOOLING := ".dirname(__DIR__, 2)."\ninclude \$(TOOLING)/make/plugin.mk\n",
        'plugin.php' => '<?php',
        'tools/phpcs/vendor/bin/phpcs' => "#!/bin/sh\n",
        'tools/wp-since/vendor/bin/wp-since' => '<?php passthru("cd ".escapeshellarg($argv[2])." && find . -type f"); exit(3);',
    ];
    foreach ($files as $file => $contents) {
        if (!is_dir(dirname("{$dir}/{$file}"))) {
            mkdir(dirname("{$dir}/{$file}"), 0777, true);
        }
        file_put_contents("{$dir}/{$file}", $contents);
    }
    chmod("{$dir}/tools/phpcs/vendor/bin/phpcs", 0755);
    $git = 'git -C '.escapeshellarg($dir);
    exec("{$git} init -q && {$git} add .gitattributes .scratch plugin.php && {$git} -c user.name=t -c user.email=t@example.org -c commit.gpgsign=false commit -q -m t");
    file_put_contents("{$dir}/uncommitted.php", '<?php');

    exec(sprintf('make --no-print-directory -s -C %1$s compat TOOLS=%1$s/tools 2>/dev/null', escapeshellarg($dir)), $output, $code);

    expect($output)->toBe(['./plugin.php'])
        ->and($code)->not->toBe(0); // the exit code of wp-since
});
