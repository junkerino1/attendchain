<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 / Infrastructure - Cloudflare Real Client IP Middleware
 * Description: Global middleware resolving the real visitor IP address from Cloudflare headers
 *              (CF-Connecting-IP / True-Client-IP) without requiring Nginx real_ip configuration,
 *              while rejecting spoofed headers from untrusted public peers.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class ResolveCloudflareIpMiddleware
{
    /**
     * Cloudflare published IPv4 & IPv6 edge ranges plus loopback/private reverse-proxy CIDRs
     * (covering unmodified Nginx, Docker bridges, and cloudflared tunnels).
     *
     * @var list<string>
     */
    private const DEFAULT_TRUSTED_PROXIES = [
        // Local / private reverse proxies (Nginx, Docker, cloudflared)
        '127.0.0.0/8',
        '::1/128',
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        'fc00::/7',

        // Cloudflare IPv4 ranges (https://www.cloudflare.com/ips-v4)
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',

        // Cloudflare IPv6 ranges (https://www.cloudflare.com/ips-v6)
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $remoteAddr = $this->normalizeIp((string) $request->server->get('REMOTE_ADDR', ''));

        if ($remoteAddr !== '' && $this->isTrustedProxy($remoteAddr)) {
            $clientIp = $this->extractCloudflareClientIp($request);

            if ($clientIp !== null) {
                $request->attributes->set('cloudflare_proxy_ip', $remoteAddr);
                $request->server->set('REMOTE_ADDR', $clientIp);
            }
        }

        return $next($request);
    }

    private function extractCloudflareClientIp(Request $request): ?string
    {
        foreach (['CF-Connecting-IP', 'True-Client-IP'] as $headerName) {
            $raw = $request->headers->get($headerName);
            if (! is_string($raw)) {
                continue;
            }

            $candidate = $this->normalizeIp($raw);
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                return $candidate;
            }
        }

        return null;
    }

    private function isTrustedProxy(string $remoteAddr): bool
    {
        if (filter_var($remoteAddr, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $extra = trim((string) config('audit_user.security.cloudflare_trusted_proxies', ''));
        if ($extra === '*') {
            return true;
        }

        $trusted = self::DEFAULT_TRUSTED_PROXIES;
        if ($extra !== '') {
            foreach (explode(',', $extra) as $entry) {
                $trimmed = trim($entry);
                if ($trimmed !== '') {
                    $trusted[] = $trimmed;
                }
            }
        }

        return IpUtils::checkIp($remoteAddr, $trusted);
    }

    private function normalizeIp(string $ip): string
    {
        $trimmed = trim($ip);

        if (str_starts_with(strtolower($trimmed), '::ffff:')) {
            $mapped = substr($trimmed, 7);
            if (filter_var($mapped, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return $mapped;
            }
        }

        return $trimmed;
    }
}
