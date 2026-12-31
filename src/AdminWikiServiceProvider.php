<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki;

use Dskripchenko\LaravelAdmin\Plugin\Concerns\RegistersAdminPlugin;
use Dskripchenko\LaravelAdminWiki\Access\PageAccess;
use Dskripchenko\LaravelAdminWiki\Content\ContentValidator;
use Dskripchenko\LaravelAdminWiki\Contracts\GroupResolver;
use Dskripchenko\LaravelAdminWiki\Contracts\PageUrlGenerator;
use Dskripchenko\LaravelAdminWiki\Contracts\UserDirectory;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Diff\Differ;
use Dskripchenko\LaravelAdminWiki\Diff\ThreeWayMerge;
use Dskripchenko\LaravelAdminWiki\Macros\EloquentPageLookup;
use Dskripchenko\LaravelAdminWiki\Macros\MacroExpander;
use Dskripchenko\LaravelAdminWiki\Macros\MacroRegistry;
use Dskripchenko\LaravelAdminWiki\Macros\PageLookup;
use Dskripchenko\LaravelAdminWiki\Rendering\PageRenderer;
use Dskripchenko\LaravelAdminWiki\Services\PageHelp;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\EloquentUserDirectory;
use Dskripchenko\LaravelAdminWiki\Support\MascotShortcut;
use Dskripchenko\LaravelAdminWiki\Support\NoGroups;
use Dskripchenko\LaravelAdminWiki\Support\PanelUrls;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the wiki services and registers the panel plugin.
 *
 * Only the macro registry is a singleton: it holds code. Everything that
 * reads configuration or may be replaced by the host is scoped, so Octane
 * workers and queue jobs get fresh instances per request or job and nothing
 * leaks between tenants.
 */
final class AdminWikiServiceProvider extends ServiceProvider
{
    use RegistersAdminPlugin;

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/admin-wiki.php', 'admin-wiki');
        // Registered here rather than in boot(): the translator caches a
        // locale's JSON lines on first use.
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');

        $this->app->singletonIf(MacroRegistry::class, static fn (): MacroRegistry => MacroRegistry::withBuiltins());

        $this->app->scopedIf(WikiAccess::class, static function (Application $app): WikiAccess {
            $class = config('admin-wiki.access');
            $access = $app->make(is_string($class) ? $class : Access\PermissiveAccess::class);
            if (! $access instanceof WikiAccess) {
                throw new \InvalidArgumentException('admin-wiki.access must implement '.WikiAccess::class);
            }

            return $access;
        });
        $this->app->scopedIf(GroupResolver::class, NoGroups::class);
        $this->app->scopedIf(PageRestrictions::class);
        $this->app->scopedIf(PageAccess::class);
        $this->app->scopedIf(PageHelp::class);
        $this->app->scopedIf(PageUrlGenerator::class, PanelUrls::class);
        $this->app->scopedIf(UserDirectory::class, EloquentUserDirectory::class);
        $this->app->scopedIf(PageLookup::class, EloquentPageLookup::class);

        $this->app->scoped(ContentValidator::class, static fn (): ContentValidator => new ContentValidator(
            Cast::config('admin-wiki.content.max_body', 1048576),
        ));
        $this->app->scoped(Differ::class, static fn (): Differ => new Differ(
            Cast::config('admin-wiki.content.diff_context', 3),
            Cast::config('admin-wiki.content.diff_max_edits', 2000),
        ));
        $this->app->scoped(ThreeWayMerge::class, static fn (): ThreeWayMerge => new ThreeWayMerge(
            Cast::config('admin-wiki.content.diff_max_edits', 2000),
        ));
        $this->app->scoped(MacroExpander::class, static fn (Application $app): MacroExpander => new MacroExpander($app->make(MacroRegistry::class)));
        $this->app->scoped(PageRenderer::class, static fn (Application $app): PageRenderer => new PageRenderer(
            $app->make(MacroExpander::class),
            $app->make(PageLookup::class),
            $app->make(PageUrlGenerator::class),
            $app->make(WikiAccess::class),
            Cast::config('admin-wiki.content.include_depth', 3),
            $app->make(PageAccess::class),
        ));

        $this->registerAdminPlugin(AdminWikiPlugin::class);
    }

    public function boot(): void
    {
        if (config('admin-wiki.run_migrations', true)) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([Console\MarkOutdatedPages::class]);
        }

        $this->publishes([
            __DIR__.'/../config/admin-wiki.php' => config_path('admin-wiki.php'),
        ], 'admin-wiki-config');
        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'admin-wiki-migrations');

        MascotShortcut::register();
    }
}
