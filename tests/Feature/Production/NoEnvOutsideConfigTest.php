<?php

use Symfony\Component\Finder\Finder;

/**
 * env() returns null once `php artisan config:cache` has run, so it may only be called from config/.
 *
 * @return list<string> "file:line" of every env() call in the file
 */
function envCallsIn(string $file): array
{
    $source = (string) file_get_contents($file);
    $relative = str_replace('\\', '/', substr($file, strlen(base_path()) + 1));
    $found = [];

    if (str_ends_with($file, '.blade.php')) {
        // Blade comments are dropped; @env(...) is the Blade directive, not the helper.
        $source = (string) preg_replace_callback('/\{\{--.*?--\}\}/s', fn ($m) => str_repeat("\n", substr_count($m[0], "\n")), $source);
        preg_match_all('/(?<![\w$>@:\\\\])env\s*\(/', $source, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [, $offset]) {
            $found[] = $relative.':'.(substr_count(substr($source, 0, $offset), "\n") + 1);
        }

        return $found;
    }

    $tokens = token_get_all($source);
    $significant = array_values(array_filter($tokens, fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    foreach ($significant as $i => $token) {
        if (! is_array($token) || ! in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true) || ltrim(strtolower($token[1]), '\\') !== 'env') {
            continue;
        }
        if (($significant[$i + 1] ?? null) !== '(') {
            continue;
        }
        $prev = $significant[$i - 1] ?? null;
        if (is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
            continue;
        }
        $found[] = $relative.':'.$token[2];
    }

    return $found;
}

it('never calls env() outside config/', function () {
    $files = Finder::create()->files()->name('*.php')
        ->in(array_map('base_path', ['app', 'routes', 'bootstrap', 'database', 'resources/views']))
        ->exclude('cache');

    $calls = [];
    foreach ($files as $file) {
        array_push($calls, ...envCallsIn($file->getRealPath()));
    }

    expect($calls)->toBe([], "env() outside config/ breaks under config:cache:\n".implode("\n", $calls));
});

it('finds env() calls and ignores methods, comments and the Blade directive', function () {
    $dir = storage_path('framework/testing/env-scan-'.uniqid());
    mkdir($dir, 0777, true);
    file_put_contents("$dir/a.php", "<?php\n// env('A')\n\$x = \$this->env('B');\n\$y = env('C');\n\$z = \\env('D');\nfunction env2() {}\n\$w = Foo::env('E');\n");
    file_put_contents("$dir/b.blade.php", "{{-- env('A') --}}\n@env('local') x @endenv\n{{ env('APP_NAME') }}\n");

    try {
        expect(envCallsIn("$dir/a.php"))->toHaveCount(2)
            ->and(envCallsIn("$dir/b.blade.php"))->toHaveCount(1);
    } finally {
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);
    }
});
