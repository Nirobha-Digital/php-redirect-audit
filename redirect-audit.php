<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

function resolveLocation(string $base, string $location): string
{
    if (preg_match('#^https?://#i', $location)) {
        return $location;
    }
    $parts = parse_url($base);
    $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    if (str_starts_with($location, '/')) {
        return $origin . $location;
    }
    return $origin . rtrim(dirname($parts['path'] ?? '/'), '/') . '/' . $location;
}

function trace(string $url, int $maxHops = 10): array
{
    $current = $url;
    $hops = 0;
    $status = 0;
    $error = '';
    while ($hops < $maxHops) {
        $ch = curl_init($current);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_HEADER => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_USERAGENT => 'redirect-audit/1.0',
        ]);
        $headers = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($status >= 300 && $status < 400 && preg_match('/^Location:\s*(\S+)/mi', $headers, $match)) {
            $current = resolveLocation($current, $match[1]);
            $hops++;
            continue;
        }
        break;
    }
    return ['status' => $status, 'hops' => $hops, 'final' => $current, 'error' => $error];
}

function verdict(string $original, array $result): string
{
    if ($result['status'] === 0) {
        return 'UNREACHABLE';
    }
    if ($result['hops'] >= 10) {
        return 'LOOP';
    }
    if ($result['hops'] > 1) {
        return 'CHAIN';
    }
    $originalPath = parse_url($original, PHP_URL_PATH) ?: '/';
    $finalPath = parse_url($result['final'], PHP_URL_PATH) ?: '/';
    if ($result['hops'] === 1 && $finalPath === '/' && $originalPath !== '/') {
        return 'HOMEPAGE-REDIRECT';
    }
    if ($result['status'] === 404) {
        return 'NOT-FOUND';
    }
    return 'OK';
}

$file = $argv[1] ?? '';
if ($file === '' || !is_readable($file)) {
    fwrite(STDERR, "Usage: php redirect-audit.php urls.txt\n");
    exit(2);
}

$urls = array_values(array_filter(
    array_map('trim', file($file) ?: []),
    static fn (string $line): bool => $line !== '' && $line[0] !== '#'
));

$problems = 0;
printf("%-18s %-7s %-5s %s\n", 'VERDICT', 'STATUS', 'HOPS', 'URL -> FINAL');
foreach ($urls as $url) {
    $result = trace($url);
    $verdict = verdict($url, $result);
    if ($verdict !== 'OK') {
        $problems++;
    }
    printf("%-18s %-7d %-5d %s -> %s%s\n", $verdict, $result['status'], $result['hops'], $url, $result['final'], $result['error'] !== '' ? ' (' . $result['error'] . ')' : '');
}

exit($problems > 0 ? 1 : 0);
