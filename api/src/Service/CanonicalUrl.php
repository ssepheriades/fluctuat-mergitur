<?php

namespace App\Service;

final class CanonicalUrl
{
    public static function canonicalize(string $url): string
    {
        $trimmed = trim($url);
        $parts = parse_url($trimmed);
        if (false === $parts || !isset($parts['host']) || !\is_string($parts['host'])) {
            return $trimmed;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $host = strtolower($parts['host']);
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        $path = $parts['path'] ?? '';
        if (!\is_string($path) || '/' === $path) {
            $path = '';
        } elseif (str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        $canonical = $scheme.'://'.$host.$path;
        if (isset($parts['query']) && \is_string($parts['query']) && '' !== $parts['query']) {
            $canonical .= '?'.$parts['query'];
        }

        return $canonical;
    }
}
