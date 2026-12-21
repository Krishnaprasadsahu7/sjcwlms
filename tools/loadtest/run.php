<?php

/*
 * Load runner for the LMS: logs fixture students in, then drives one scenario with curl_multi.
 * Standalone (no Laravel boot). Needs only PHP with the curl extension.
 *
 *   php tools/loadtest/run.php --base=http://127.0.0.1:8160 --fixture=storage/app/loadtest.json \
 *       --scenario=heartbeat|submit --concurrency=20 --minutes=2 [--offset=0]
 *
 * --offset skips that many fixture students (a student can pass the quiz only once per fixture).
 *
 * Talks only to --base (no redirect is ever followed). Use it against a scratch copy that holds the
 * fixture from `php artisan lms:load-fixture create`, never against live data.
 */

if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}
if (! extension_loaded('curl')) {
    fwrite(STDERR, "The curl extension is required.\n");
    exit(2);
}

$opts = getopt('', ['base:', 'fixture:', 'scenario:', 'concurrency::', 'minutes::', 'offset::', 'help']);
if (isset($opts['help']) || ! isset($opts['base'], $opts['fixture'], $opts['scenario'])) {
    fwrite(STDERR, "Usage: php tools/loadtest/run.php --base=URL --fixture=FILE --scenario=heartbeat|submit [--concurrency=20] [--minutes=2] [--offset=0]\n");
    exit(2);
}

$base = rtrim((string) $opts['base'], '/');
$scenario = (string) $opts['scenario'];
$concurrency = max(1, (int) ($opts['concurrency'] ?? 20));
$minutes = max(0.1, (float) ($opts['minutes'] ?? 2));
if (! in_array($scenario, ['heartbeat', 'submit'], true) || ! preg_match('~^https?://[^/\s]+$~', $base)) {
    fwrite(STDERR, "--scenario must be heartbeat or submit, and --base like http://host:port\n");
    exit(2);
}
$fixture = json_decode((string) @file_get_contents((string) $opts['fixture']), true);
if (! is_array($fixture) || empty($fixture['emails'])) {
    fwrite(STDERR, "The fixture file is missing or unreadable (run lms:load-fixture create).\n");
    exit(2);
}
$offset = max(0, (int) ($opts['offset'] ?? 0));
$emails = array_slice($fixture['emails'], $offset, $concurrency);
if (count($emails) < $concurrency) {
    fwrite(STDERR, 'Note: the fixture has only '.count($emails)." students; running with that many.\n");
}

/** @var array<string, list<float>> $timings milliseconds per label */
$timings = [];
/** @var array<string, array<int, int>> $failures label => status => count */
$failures = [];
$count = 0;

$mh = curl_multi_init();
$students = [];
foreach ($emails as $i => $email) {
    $students[$i] = ['email' => $email, 'cookies' => [], 'state' => 'login_get', 'csrf' => null, 'busy' => false, 'attempt' => null,
        'pos' => 0, 'next_at' => 0.0, 'done' => false];
}

function startRequest($mh, array &$s, string $base, string $label, string $method, string $path, ?array $form = null, ?array $json = null, bool $ajax = false): void
{
    $ch = curl_init($base.$path);
    $headers = ['Accept: '.($ajax ? 'application/json' : 'text/html')];
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false, // never leave --base
        CURLOPT_TIMEOUT => 120,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ];
    if ($s['cookies'] !== []) {
        $headers[] = 'Cookie: '.implode('; ', array_map(fn ($k, $v) => "{$k}={$v}", array_keys($s['cookies']), $s['cookies']));
    }
    if ($s['csrf'] !== null) {
        $headers[] = 'X-CSRF-TOKEN: '.$s['csrf'];
    }
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = json_encode($json);
        } else {
            $opts[CURLOPT_POSTFIELDS] = http_build_query($form ?? []);
        }
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    curl_multi_add_handle($mh, $ch);
    $s['busy'] = true;
    $s['label'] = $label;
    $s['ch'] = $ch;
}

function tokenFrom(string $html): ?string
{
    if (preg_match('~name="csrf-token"\s+content="([^"]+)"~', $html, $m) || preg_match('~name="_token"\s+value="([^"]+)"~', $html, $m)) {
        return $m[1];
    }

    return null;
}

function percentile(array $sorted, float $p): float
{
    return $sorted === [] ? 0.0 : $sorted[(int) min(count($sorted) - 1, floor($p * count($sorted)))];
}

/** Reaction to a finished response; sets the student's next state. */
function onResponse(array &$s, string $label, int $status, string $headers, string $body, array $fixture, string $scenario): void
{
    global $failures;
    $fail = function (string $what) use (&$s, $status, &$failures) {
        $failures[$what][$status] = ($failures[$what][$status] ?? 0) + 1;
        $s['state'] = 'dead';
        $s['done'] = true;
    };

    switch ($s['state']) {
        case 'login_get':
            $s['csrf'] = tokenFrom($body);
            $s['csrf'] === null || $status !== 200 ? $fail('login_get') : $s['state'] = 'login_post';
            break;
        case 'login_post':
            // Success is a redirect away from /login.
            $ok = in_array($status, [302, 303], true) && ! preg_match('~Location:\s*\S*/login\s~i', $headers);
            $ok ? $s['state'] = 'page' : $fail('login_post');
            break;
        case 'page': // lesson page (heartbeat) or course page (submit): fetches the CSRF token
            $token = tokenFrom($body);
            if ($status !== 200 || $token === null) {
                $fail('page');
                break;
            }
            $s['csrf'] = $token;
            $s['state'] = $scenario === 'heartbeat' ? 'heartbeat_wait' : 'quiz_start';
            // The lesson page restarts the plausibility clock: the first heartbeat is due 15 s later.
            $s['next_at'] = microtime(true) + 15 + mt_rand(0, 1500) / 100;
            break;
        case 'quiz_start':
            if (! in_array($status, [302, 303], true) || ! preg_match('~Location:\s*\S*/student/quiz/(\d+)\s~i', $headers, $m)) {
                $fail('quiz_start');
                break;
            }
            $s['attempt'] = (int) $m[1];
            $s['state'] = 'quiz_save';
            break;
        case 'quiz_save':
            $status === 200 ? $s['state'] = 'barrier' : $fail('quiz_save');
            break;
        case 'quiz_submit':
            // Success is a redirect to the result page.
            in_array($status, [302, 303], true) && preg_match('~Location:\s*\S*/result\s~i', $headers) ? $s['state'] = 'finished' : $fail('quiz_submit');
            $s['done'] = true;
            break;
        case 'heartbeat':
            if ($status === 200) {
                $s['pos'] += 15;
            } else {
                $failures['heartbeat'][$status] = ($failures['heartbeat'][$status] ?? 0) + 1;
            }
            $s['state'] = 'heartbeat_wait';
            $s['next_at'] = $s['sent_at'] + 15;
            break;
    }
}

$started = microtime(true);
$endAt = $started + $minutes * 60;
$barrierReleased = false;
$errors = 0;

while (true) {
    $now = microtime(true);

    foreach ($students as $i => &$s) {
        if ($s['busy'] || $s['done']) {
            continue;
        }
        switch ($s['state']) {
            case 'login_get':
                startRequest($mh, $s, $base, 'login_get', 'GET', '/login');
                break;
            case 'login_post':
                startRequest($mh, $s, $base, 'login', 'POST', '/login', ['email' => $s['email'], 'password' => (string) $fixture['password'], '_token' => $s['csrf']]);
                break;
            case 'page':
                startRequest($mh, $s, $base, 'page', 'GET', $scenario === 'heartbeat' ? '/student/lessons/'.$fixture['lesson_id'] : '/student/courses/'.$fixture['course_slug']);
                break;
            case 'heartbeat_wait':
                if ($now >= $endAt) {
                    $s['done'] = true;
                } elseif ($now >= $s['next_at']) {
                    $s['state'] = 'heartbeat';
                    $s['sent_at'] = $now;
                    startRequest($mh, $s, $base, 'heartbeat', 'POST', '/student/lessons/'.$fixture['lesson_id'].'/progress', null,
                        ['intervals' => [[$s['pos'], $s['pos'] + 15]]], true);
                }
                break;
            case 'quiz_start':
                startRequest($mh, $s, $base, 'quiz_start', 'POST', '/student/courses/'.$fixture['course_slug'].'/quiz', ['_token' => $s['csrf']]);
                break;
            case 'quiz_save':
                startRequest($mh, $s, $base, 'quiz_save', 'POST', '/student/quiz/'.$s['attempt'].'/save', null, ['answers' => $fixture['answers']], true);
                break;
            case 'barrier':
                break; // released below once every live student is waiting here
            case 'quiz_submit':
                startRequest($mh, $s, $base, 'quiz_submit', 'POST', '/student/quiz/'.$s['attempt'].'/submit', ['_token' => $s['csrf'], 'answers' => $fixture['answers']]);
                break;
            case 'dead':
                $s['done'] = true;
                break;
        }
    }
    unset($s);

    // Submit scenario: everyone who got that far submits at the same moment.
    if ($scenario === 'submit' && ! $barrierReleased) {
        $live = array_filter($students, fn ($s) => ! $s['done']);
        if ($live !== [] && count(array_filter($live, fn ($s) => $s['state'] === 'barrier' && ! $s['busy'])) === count($live)) {
            foreach ($students as &$s) {
                if ($s['state'] === 'barrier') {
                    $s['state'] = 'quiz_submit';
                }
            }
            unset($s);
            $barrierReleased = true;

            continue;
        }
    }

    if (count(array_filter($students, fn ($s) => ! $s['done'])) === 0) {
        break;
    }

    curl_multi_exec($mh, $running);
    while ($info = curl_multi_info_read($mh)) {
        $ch = $info['handle'];
        foreach ($students as &$s) {
            if (($s['ch'] ?? null) !== $ch) {
                continue;
            }
            $label = $s['label'];
            $s['busy'] = false;
            $s['ch'] = null;
            $ms = curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000;
            if ($info['result'] !== CURLE_OK) {
                $errors++;
                $failures[$label][0] = ($failures[$label][0] ?? 0) + 1;
                $s['state'] = $label === 'heartbeat' ? 'heartbeat_wait' : 'dead';
                $s['next_at'] = ($s['sent_at'] ?? $now) + 15;
                $s['done'] = $s['state'] === 'dead';
            } else {
                $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                $raw = (string) curl_multi_getcontent($ch);
                $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
                $timings[$label][] = $ms;
                $count++;
                // Cookies are kept by hand: one session per student, sent back on every request.
                if (preg_match_all('~^Set-Cookie:\\s*([^=;\\s]+)=([^;\\s]*)~mi', substr($raw, 0, $headerSize), $cm, PREG_SET_ORDER)) {
                    foreach ($cm as $c) {
                        $s['cookies'][$c[1]] = $c[2];
                    }
                }
                onResponse($s, $label, $status, substr($raw, 0, $headerSize), substr($raw, $headerSize), $fixture, $scenario);
            }
            break;
        }
        unset($s);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_select($mh, 0.05);
}

curl_multi_close($mh);

$elapsed = microtime(true) - $started;
printf("Scenario %s, %d students, %.1f s elapsed, %d requests\n", $scenario, count($students), $elapsed, $count);
printf("%-14s %6s %9s %9s %9s\n", 'request', 'count', 'p50 ms', 'p95 ms', 'max ms');
foreach ($timings as $label => $list) {
    sort($list);
    printf("%-14s %6d %9.0f %9.0f %9.0f\n", $label, count($list), percentile($list, 0.5), percentile($list, 0.95), end($list));
}
$bad = 0;
foreach ($failures as $label => $byStatus) {
    foreach ($byStatus as $status => $n) {
        $bad += $n;
        printf("ERROR %s: status %s x %d\n", $label, $status === 0 ? 'transport/curl' : $status, $n);
    }
}
echo $bad === 0 ? "No errors.\n" : "Errors: {$bad}\n";
exit($bad === 0 ? 0 : 1);
