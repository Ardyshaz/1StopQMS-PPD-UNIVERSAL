<?php

namespace App\Services;

use InvalidArgumentException;

class VisitorUrl
{
    public function base(): string
    {
        $url = rtrim(trim((string) config('qms.visitor_base_url')), '/');
        $parts = parse_url($url);
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! is_array($parts)
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || ! empty($parts['path'])) {
            throw new InvalidArgumentException('VISITOR_BASE_URL mesti origin HTTP/HTTPS tanpa laluan, token atau kata laluan.');
        }

        return $url;
    }

    public function warning(): ?string
    {
        $host = strtolower(trim((string) parse_url($this->base(), PHP_URL_HOST), '[]'));
        $packed = @inet_pton($host);
        $loopback = $host === 'localhost' || str_ends_with($host, '.localhost') || $host === '::1'
            || preg_match('/^127\./', $host)
            || ($packed !== false && strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10)."\xff\xff" && ord($packed[12]) === 127);

        return $loopback
            ? 'URL QR menggunakan loopback. Tetapkan VISITOR_BASE_URL kepada IP/nama LAN yang boleh dicapai telefon.'
            : 'Sahkan URL QR ini dari telefon pada LAN. Nama .test memerlukan DNS LAN yang sesuai.';
    }

    public function checkin(string $token): string
    {
        return $this->base().'/checkin/'.rawurlencode($token);
    }

    public function status(string $token): string
    {
        return $this->base().'/queue/'.rawurlencode($token);
    }

    public function feedback(?string $counter = null): string
    {
        return $counter !== null && $counter !== ''
            ? $this->base().'/nilai/'.rawurlencode($counter)
            : $this->base().'/nilai';
    }
}
