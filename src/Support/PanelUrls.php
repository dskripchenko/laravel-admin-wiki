<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Support;

use Dskripchenko\LaravelAdminWiki\Contracts\PageUrlGenerator;

/**
 * Links into the panel's wiki screens.
 */
class PanelUrls implements PageUrlGenerator
{
    public function page(string $spaceKey, string $slug): string
    {
        return $this->screen('wiki-page', ['space' => $spaceKey, 'slug' => $slug]);
    }

    public function space(string $spaceKey): string
    {
        return $this->screen('wiki-space', ['space' => $spaceKey]);
    }

    public function diff(string $spaceKey, string $slug, int $from, int $to): string
    {
        return $this->screen('wiki-diff', ['space' => $spaceKey, 'slug' => $slug, 'from' => $from, 'to' => $to]);
    }

    /**
     * The address as the router of the panel takes it: without the path the
     * panel is mounted at. The palette of the panel opens a result with the
     * router, which adds that path itself.
     */
    public static function withoutPrefix(string $url): string
    {
        $path = trim(Cast::string(config('admin.path', 'admin')), '/');
        $prefix = $path === '' ? '' : '/'.$path.'/';

        return $prefix !== '' && str_starts_with($url, $prefix) ? substr($url, strlen($prefix) - 1) : $url;
    }

    /**
     * @param  array<string, string|int>  $query
     */
    private function screen(string $slug, array $query): string
    {
        $path = trim(Cast::string(config('admin.path', 'admin')), '/');

        return ($path === '' ? '' : '/'.$path).'/screens/'.$slug.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
