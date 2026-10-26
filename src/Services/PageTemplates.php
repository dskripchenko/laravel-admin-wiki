<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Dskripchenko\LaravelAdminWiki\Contracts\UserDirectory;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Macros\MacroRegistry;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageTemplate;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Page templates with `{{ placeholders }}`.
 *
 * A placeholder is `{{ name }}` or `{{ name | Label for the form }}`; names
 * of registered macros (`{{toc}}`, `{{children}}`, ...) are left for the
 * macro expander and are not placeholders. Some values need no form:
 * `{{title}}` (the new page's title), `{{date}}`, `{{time}}`, `{{user}}`
 * (who creates the page) and `{{space}}` (the space key). A placeholder
 * left empty becomes empty text.
 */
class PageTemplates
{
    public const BUILTINS = ['title', 'date', 'time', 'user', 'space'];

    private const PATTERN = '/\{\{\s*([\p{L}_][\p{L}\p{N}_]*)\s*(?:\|\s*([^{}]*?)\s*)?\}\}/u';

    public function __construct(
        private readonly MacroRegistry $macros,
        private readonly PageTree $tree,
        private readonly UserDirectory $users,
    ) {}

    public function create(
        ?Space $space,
        string $name,
        string $body,
        PageKind $kind = PageKind::Markdown,
        string $title = '{{title}}',
        ?string $description = null,
        ?Authenticatable $user = null,
    ): PageTemplate {
        return PageTemplate::query()->create([
            ...self::validated($name, $body, $title),
            'space_id' => $space?->id,
            'kind' => $kind,
            'description' => $description === null || trim($description) === '' ? null : trim($description),
            'created_by' => UserKey::of($user),
        ]);
    }

    /**
     * Name, body and title pattern, checked: what create() and the panel's
     * resource store.
     *
     * @return array{name: string, body: string, title: string}
     */
    public static function validated(string $name, string $body, string $title): array
    {
        $name = trim($name);
        if ($name === '') {
            throw new WikiException('Укажите название шаблона');
        }
        $max = Cast::config('admin-wiki.content.max_body', 1048576);
        if (strlen($body) > $max) {
            throw new WikiException('Текст страницы больше :max байт', ['max' => $max]);
        }
        $title = trim($title);

        return ['name' => mb_substr($name, 0, 255), 'body' => $body, 'title' => mb_substr($title === '' ? '{{title}}' : $title, 0, 255)];
    }

    /**
     * The templates a page of the space may be created from: the global
     * ones and the space's own, by name.
     *
     * @return list<PageTemplate>
     */
    public function available(Space $space): array
    {
        return array_values(PageTemplate::query()
            ->where(static fn ($q) => $q->whereNull('space_id')->orWhere('space_id', $space->id))
            ->orderBy('name')->orderBy('id')->get()->all());
    }

    /**
     * The placeholders the form asks for, in order of first appearance
     * (title pattern first), with the label given in the template or the
     * name.
     *
     * @return list<array{name: string, label: string}>
     */
    public function placeholders(PageTemplate $template): array
    {
        $macros = array_map('strtolower', $this->macros->names());
        $out = [];
        foreach ([$template->title, $template->body] as $text) {
            preg_match_all(self::PATTERN, $text, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $name = $match[1];
                $key = mb_strtolower($name);
                if (in_array($key, $macros, true) || in_array($key, self::BUILTINS, true)) {
                    continue;
                }
                $label = trim($match[2] ?? '');
                if (! isset($out[$name])) {
                    $out[$name] = ['name' => $name, 'label' => $label === '' ? $name : $label];
                } elseif ($out[$name]['label'] === $name && $label !== '') {
                    $out[$name]['label'] = $label;
                }
            }
        }

        return array_values($out);
    }

    /**
     * The title and body of a page made from the template.
     *
     * @param  array<string, mixed>  $values  placeholder name → value
     * @param  string|null  $title  the title typed by the user; null or empty: the template's title pattern
     * @return array{title: string, body: string}
     */
    public function fill(PageTemplate $template, array $values, ?string $title = null, ?Space $space = null, ?Authenticatable $user = null): array
    {
        $builtins = [
            'date' => now()->toDateString(),
            'time' => now()->format('H:i'),
            'user' => $this->userName($user),
            'space' => $space->key ?? '',
        ];
        $title = trim((string) $title);
        if ($title === '') {
            $title = trim($this->replace($template->title, $values, [...$builtins, 'title' => '']));
        }
        if ($title === '') {
            $title = $template->name;
        }
        $title = PageEditor::title($title);

        return ['title' => $title, 'body' => $this->replace($template->body, $values, [...$builtins, 'title' => $title])];
    }

    /**
     * Creates a page from the template, with its first version.
     *
     * @param  array<string, mixed>  $values
     */
    public function createPage(PageTemplate $template, Space $space, array $values, ?string $title = null, ?Page $parent = null, ?Authenticatable $user = null): Page
    {
        if ($template->space_id !== null && $template->space_id !== $space->id) {
            throw new WikiException('Шаблон из другого пространства');
        }
        $filled = $this->fill($template, $values, $title, $space, $user);

        return $this->tree->createPage(
            $space,
            $filled['title'],
            $filled['body'],
            $template->kind,
            $parent,
            $user,
            (string) __('Создана из шаблона «:name»', ['name' => $template->name]),
        );
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $builtins
     */
    private function replace(string $text, array $values, array $builtins): string
    {
        $macros = array_map('strtolower', $this->macros->names());

        return (string) preg_replace_callback(self::PATTERN, static function (array $match) use ($values, $builtins, $macros): string {
            $name = $match[1];
            $key = mb_strtolower($name);
            // A registered macro is the expander's business, even under a built-in's name.
            if (in_array($key, $macros, true)) {
                return $match[0];
            }
            if (array_key_exists($name, $values)) {
                return trim(Cast::string($values[$name]));
            }

            return $builtins[$key] ?? '';
        }, $text);
    }

    private function userName(?Authenticatable $user): string
    {
        $id = UserKey::of($user);
        if ($id === null) {
            return '';
        }

        return $this->users->names([$id])[$id] ?? $id;
    }
}
