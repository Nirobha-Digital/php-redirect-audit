# php-redirect-audit

A small PHP CLI script that checks a list of URLs after a site migration or cleanup. It follows redirects one hop at a time and flags the problems that waste crawl budget.

## Verdicts

| Verdict | Meaning |
| --- | --- |
| OK | Resolves in at most one redirect, or returns 200 or 410 directly |
| CHAIN | More than one redirect before the final URL |
| HOMEPAGE-REDIRECT | An inner page redirects to the homepage, which Google may treat as a soft 404 |
| NOT-FOUND | Final response is 404 |
| LOOP | Ten redirects without reaching a final response |
| UNREACHABLE | No response; the error message is printed next to the row |

## Usage

Requires PHP 8.0 or newer with the curl extension.

    php redirect-audit.php urls.txt

Put one absolute URL per line in `urls.txt`. Lines starting with `#` are ignored. The script exits with code 1 when any URL is not OK, so it can run in CI.

On Windows, if every URL shows UNREACHABLE with an SSL certificate error, point `curl.cainfo` in `php.ini` to a CA bundle such as cacert.pem.

## License

MIT
