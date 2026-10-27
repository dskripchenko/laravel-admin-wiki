# Макросы

Перед показом Markdown-страницы её макросы раскрываются в Markdown.
Раскрытие — чистая функция от текста и `RenderContext` (страница, читатель,
поиск страниц, генератор URL и контракт доступа), поэтому его легко
тестировать и выполнять вне панели.

## Синтаксис

- `{{name}}` или `{{name:argument}}` — именованный макрос. Если он один на
  строке, это **блочный** вызов, иначе — **строчный**.
- Макросы-шаблоны находят фрагменты текста по регулярному выражению,
  например ключи задач вида `GAL-12`.

Макросы никогда не раскрываются внутри огороженных блоков кода, фрагментов
кода, ссылок (текст и адрес) и голых URL. Неизвестные `{{names}}` остаются
как есть. Макрос, завершившийся ошибкой, показывает на своём месте
предупреждение, а не ломает страницу.

## Встроенные

| Макрос | Результат |
|---|---|
| `{{toc}}`, `{{toc:4}}` | список заголовков страницы уровней 2–3 (или до заданной глубины) со ссылками на якоря, которые отрисовывает панель |
| `{{children}}`, `{{children:SPACE/slug}}` | ссылки на дочерние страницы |
| `{{include:SPACE/slug}}`, `{{include:slug}}` | текущий текст другой страницы с раскрытыми в нём макросами; OpenAPI-страница включается как блок ` ```openapi ` |

`{{include}}` отказывает для страниц, которые читатель не может видеть
(сообщая, что они не найдены), для страниц, включающих сами себя по циклу,
и при вложенности глубже `content.include_depth`.

## Регистрация собственных

Регистрируйте макросы в методе `boot()` сервис-провайдера:

```php
use Dskripchenko\LaravelAdminWiki\Macros\MacroCall;
use Dskripchenko\LaravelAdminWiki\Macros\MacroRegistry;
use Dskripchenko\LaravelAdminWiki\Macros\RenderContext;

public function boot(MacroRegistry $macros): void
{
    // {{issues:project = GAL and status = open}}
    $macros->macro('issues', function (MacroCall $call, RenderContext $context): string {
        $issues = Issue::query()->visibleTo($context->user)->search((string) $call->argument)->limit(20)->get();

        return $issues->map(fn ($i) => '- '.$i->key.' '.$i->title)->implode("\n");
    });

    // GAL-12 → a link with the live status
    $macros->patternUsing('/\b([A-Z][A-Z0-9]+-\d+)\b/', function (array $match, RenderContext $context): string {
        $issue = Issue::findByKey($match[1]);

        return $issue === null ? $match[0] : '['.$issue->key.' · '.$issue->status.'](/admin/r/issues/'.$issue->id.')';
    });
}
```

Либо реализуйте `Macro` (`name()`, `expand(MacroCall, RenderContext)`) или
`PatternMacro` (`pattern()`, `replace(array $match, RenderContext)`) и
передайте его в `register()` / `pattern()`. `forget($name)` удаляет макрос,
включая встроенные.

`MacroCall` содержит `name`, `argument` (или `null`), `block`, `raw` (вызов
в том виде, как он написан), `document` (весь текст — он нужен `{{toc}}`) и
`expander` (для раскрытия вложенного Markdown, как делает `{{include}}`).
`RenderContext` даёт `page`, `user`, `pages` (`PageLookup`), `urls`,
`access`, `resolve('SPACE/slug')`, `canView($page)`, `urlOf($page)` и
`nested($page)`.

Реестр — синглтон, общий для всех запросов и тенантов: делайте макросы без
состояния и берите данные запроса из контекста. Макрос выполняется с
доверием вашего приложения — проверяйте доступ, когда он читает данные, и
не допускайте сырого HTML в том, что он пишет (панель всё равно показывает
HTML как текст).

## Отрисовка

```php
$markdown = app(PageRenderer::class)->render($page, $user);            // the current body
$markdown = app(PageRenderer::class)->render($page, $user, $draftBody); // any body
```

Результат — Markdown для рендерера панели (`Layout::markdown()`). В
рендерере нет экранирования обратной косой чертой, поэтому данные, которые
пакет записывает в Markdown (заголовки в ссылках), корректируются иначе:
квадратные скобки в тексте ссылки заменяются полноширинными.
