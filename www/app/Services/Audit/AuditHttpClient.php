<?php

declare(strict_types=1);

namespace App\Services\Audit;

use GuzzleHttp\Client;
use Psr\Http\Message\ResponseInterface;

/** Fetch public same-site URLs only; resolve and pin DNS separately on every hop. */
class AuditHttpClient
{
    public function __construct(private Client $client) {}

    public function fetch(string $url, string $root): array
    {
        $chain = [];
        for ($hop = 0; $hop <= 5; $hop++) {
            if (parse_url($url, PHP_URL_HOST) !== parse_url($root, PHP_URL_HOST)) {
                throw new \RuntimeException('External redirect');
            }
            $options = $this->options($url);
            $response = $this->client->get($url, $options);
            if (($response->getBody()->getSize() ?? 0) > 2_000_000) {
                throw new \RuntimeException('Response too large');
            }
            $status = $response->getStatusCode();
            if ($status >= 300 && $status < 400 && $response->hasHeader('Location')) {
                $chain[] = ['url' => $url, 'status' => $status];
                $url = PageEvidence::url($response->getHeaderLine('Location'), $url) ?? throw new \RuntimeException('Invalid redirect');

                continue;
            }

            return ['url' => $url, 'response' => $response, 'chain' => $chain];
        }
        throw new \RuntimeException('Redirect limit exceeded');
    }

    protected function options(string $url): array
    {
        $parts = parse_url($url);
        if (! $parts || ! in_array($parts['scheme'] ?? '', ['http', 'https']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new \RuntimeException('Invalid URL');
        }
        $host = $parts['host'] ?? '';
        $port = $parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80);
        if (! in_array($port, [80, 443])) {
            throw new \RuntimeException('Unsupported port');
        }
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (! $addresses) {
            throw new \RuntimeException('DNS lookup failed');
        }
        foreach ($addresses as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new \RuntimeException('Non-public address');
            }
        }
        if (! defined('CURLOPT_RESOLVE')) {
            throw new \RuntimeException('cURL is required');
        }

        return ['allow_redirects' => false, 'http_errors' => false, 'timeout' => 8, 'connect_timeout' => 4, 'proxy' => '',
            'curl' => [CURLOPT_RESOLVE => ["$host:$port:".$addresses[0]]],
            'on_headers' => function (ResponseInterface $r) {
                if ((int) $r->getHeaderLine('Content-Length') > 2_000_000) {
                    throw new \RuntimeException('Response too large');
                }
            },
            'progress' => function ($total, $downloaded) {
                if ($downloaded > 2_000_000) {
                    throw new \RuntimeException('Response too large');
                }
            }];
    }
}
