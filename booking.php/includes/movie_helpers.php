<?php
declare(strict_types=1);

// This file contains helper functions related to movies, such as generating YouTube embed URLs for trailers. It is included in other PHP files where movie-related functionality is needed.
function youtube_trailer_embed_url(string $url): ?string
{
    $parts = parse_url(trim($url));
    if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
        return null;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));
    $path = (string) ($parts['path'] ?? '');
    $videoId = null;

    if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
        if (preg_match('~^/([A-Za-z0-9_-]{11})(?:/|$)~', $path, $matches)) {
            $videoId = $matches[1];
        }
    } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
        parse_str((string) ($parts['query'] ?? ''), $query);
        if (isset($query['v']) && preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $query['v'])) {
            $videoId = (string) $query['v'];
        } elseif (preg_match('~^/(?:embed|shorts|live)/([A-Za-z0-9_-]{11})(?:/|$)~', $path, $matches)) {
            $videoId = $matches[1];
        }
    }

    return $videoId === null
        ? null
        : 'https://www.youtube-nocookie.com/embed/' . $videoId;
}
