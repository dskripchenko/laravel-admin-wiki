<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Enums\ProposalSource;
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Services\ChangeProposals;
use Dskripchenko\LaravelAdminWiki\Services\Engagement;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;
use Dskripchenko\LaravelAdminWiki\Sync\FrontMatter;
use Dskripchenko\LaravelAdminWiki\Sync\GitImport;
use Dskripchenko\LaravelAdminWiki\Sync\SpaceExport;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\File;

final class GitSyncTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/wiki-sync-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_a_space_exports_as_a_tree_of_files_with_front_matter(): void
    {
        $space = $this->space();
        $start = $this->page($space, 'Getting started', "# Hi\n");
        $guides = $this->page($space, 'Guides', '{{children}}');
        $this->page($space, 'Deploy', "Run it.\n", $guides);
        $this->page($space, 'API', "openapi: 3.0.3\npaths: {}\n", $guides, PageKind::OpenApi);
        $this->app->make(Engagement::class)->setLabels($start, ['intro', 'Basics']);
        $this->editor()->publish($start, "# Hello\n");

        $files = $this->app->make(SpaceExport::class)->files($space);

        $this->assertSame(['getting-started.md', 'guides/index.md', 'guides/deploy.md', 'guides/api.yaml'], array_keys($files));
        $this->assertSame("---\ntitle: \"Getting started\"\nslug: \"getting-started\"\nlabels: [\"basics\", \"intro\"]\nposition: 0\nversion: 2\n---\n# Hello\n", $files['getting-started.md']);
        $this->assertSame(['title' => 'API', 'slug' => 'api', 'position' => '1', 'version' => '1'], FrontMatter::split($files['guides/api.yaml'])[0]);
        $this->assertSame("openapi: 3.0.3\npaths: {}\n", FrontMatter::split($files['guides/api.yaml'])[1]);

        $written = $this->app->make(SpaceExport::class)->export($space, $this->dir);
        $this->assertSame(array_keys($files), $written);
        $this->assertSame($files['guides/deploy.md'], file_get_contents($this->dir.'/guides/deploy.md'));
    }

    public function test_a_subtree_exports_alone_and_restricted_pages_stay_out_for_a_viewer(): void
    {
        $space = $this->space();
        $this->page($space, 'Other');
        $guides = $this->page($space, 'Guides');
        $deploy = $this->page($space, 'Deploy', 'x', $guides);
        $this->page($space, 'Secret', 'x', $guides);
        $this->app->make(PageRestrictions::class)->set($space->pages()->where('slug', 'secret')->firstOrFail(), RestrictionType::View, ['user:1']);

        $export = $this->app->make(SpaceExport::class);
        $this->assertSame(['guides/index.md', 'guides/deploy.md', 'guides/secret.md'], array_keys($export->files($space, $guides)));
        $this->assertSame(['guides/index.md', 'guides/deploy.md'], array_keys($export->files($space, $guides, $this->user('2'))));
        $this->assertSame(['deploy.md'], array_keys($export->files($space, $deploy)));
    }

    public function test_an_unchanged_export_imports_as_nothing(): void
    {
        $space = $this->space();
        $guides = $this->page($space, 'Guides', 'index');
        $this->page($space, 'Deploy', "Run it.\n", $guides);
        $this->app->make(SpaceExport::class)->export($space, $this->dir);

        $result = $this->app->make(GitImport::class)->import($space, $this->dir, 'abc123');

        $this->assertSame([], $result->proposed);
        $this->assertSame(['guides/deploy.md', 'guides/index.md'], $result->unchanged);
    }

    public function test_changed_files_become_git_proposals_against_the_exported_version(): void
    {
        $space = $this->space();
        $deploy = $this->page($space, 'Deploy', "one\ntwo\nthree\n");
        $this->page($space, 'Plain', 'x');
        $this->app->make(SpaceExport::class)->export($space, $this->dir);
        // Meanwhile, someone edits the page in the panel.
        $this->editor()->publish($deploy, "one\ntwo\nthree, edited in the panel\n");
        // And someone else edits the exported file in git, keeping its front matter.
        $file = $this->dir.'/deploy.md';
        file_put_contents($file, str_replace("one\n", "ONE (from git)\n", (string) file_get_contents($file)));
        file_put_contents($this->dir.'/brand-new.md', "# Not a page yet\n");
        mkdir($this->dir.'/.git');
        file_put_contents($this->dir.'/.git/notes.md', 'ignored');
        file_put_contents($this->dir.'/README.txt', 'ignored');

        $result = $this->app->make(GitImport::class)->import($space, $this->dir, 'abc123');

        $this->assertSame(['deploy.md'], array_keys($result->proposed));
        $this->assertSame(['plain.md'], $result->unchanged);
        $this->assertSame(['brand-new.md'], $result->unmatched);
        $proposal = $result->proposed['deploy.md'];
        $this->assertSame(ProposalSource::Git, $proposal->source);
        $this->assertSame('deploy.md@abc123', $proposal->reference);
        $this->assertSame('Импорт из git: deploy.md', $proposal->rationale);
        $this->assertSame(1, $proposal->baseVersion?->number, 'the version the file was exported from');

        $published = $this->app->make(ChangeProposals::class)->accept($proposal, $this->user('9'));
        $this->assertTrue($published->merged);
        $this->assertSame("ONE (from git)\ntwo\nthree, edited in the panel\n", $deploy->fresh()?->body());
    }

    public function test_a_file_without_front_matter_finds_its_page_by_name_and_bad_files_are_reported(): void
    {
        $space = $this->space();
        $guides = $this->page($space, 'Guides', 'old index');
        $this->page($space, 'API', "openapi: 3.0.3\npaths: {}\n", $guides, PageKind::OpenApi);

        $result = $this->app->make(GitImport::class)->importFiles($space, [
            'guides/index.md' => "new index\n",
            'guides/api.yaml' => "---\nslug: api\n---\nnot a spec\n",
        ]);

        $this->assertSame(['guides/index.md'], array_keys($result->proposed));
        $this->assertSame('guides/index.md', $result->proposed['guides/index.md']->reference);
        $this->assertSame(['guides/api.yaml'], array_keys($result->failed));
        $this->assertSame('guides', GitImport::slugOf('docs/guides/index.md'));
        $this->assertSame('deploy', GitImport::slugOf('docs/guides/deploy.md'));
    }

    public function test_a_repeated_import_supersedes_the_previous_git_proposal(): void
    {
        $space = $this->space();
        $page = $this->page($space, 'Deploy', 'v1');
        $import = $this->app->make(GitImport::class);

        $first = $import->importFiles($space, ['deploy.md' => 'v2'], 'c1')->proposed['deploy.md'];
        $second = $import->importFiles($space, ['deploy.md' => 'v3'], 'c2')->proposed['deploy.md'];

        $this->assertSame('superseded', $first->fresh()?->status->value);
        $this->assertSame([$second->id], array_map(static fn ($p): int => $p->id, $this->app->make(ChangeProposals::class)->open($page)));
    }

    private function user(string $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id]);

        return $user;
    }
}
