<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests;

use Dskripchenko\LaravelAdmin\Testing\Concerns\ActsAsAdmin;
use Dskripchenko\LaravelAdmin\Testing\Concerns\InteractsWithAdminResources;
use Dskripchenko\LaravelAdmin\Testing\PackageTestCase;
use Dskripchenko\LaravelAdminWiki\AdminWikiServiceProvider;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Services\PageEditor;
use Dskripchenko\LaravelAdminWiki\Services\PageTree;

abstract class TestCase extends PackageTestCase
{
    use ActsAsAdmin;
    use InteractsWithAdminResources;

    protected function setUp(): void
    {
        parent::setUp();
        // Assertions read the source strings; one test checks English.
        $this->app->setLocale('ru');
    }

    protected function additionalProviders(): array
    {
        return [AdminWikiServiceProvider::class];
    }

    protected function tree(): PageTree
    {
        return $this->app->make(PageTree::class);
    }

    protected function editor(): PageEditor
    {
        return $this->app->make(PageEditor::class);
    }

    protected function space(string $key = 'DOCS', string $name = 'Documentation'): Space
    {
        return $this->tree()->createSpace($key, $name);
    }

    protected function page(Space $space, string $title, string $body = '', ?Page $parent = null, PageKind $kind = PageKind::Markdown): Page
    {
        return $this->tree()->createPage($space, $title, $body, $kind, $parent);
    }
}
