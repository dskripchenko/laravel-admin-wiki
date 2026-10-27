# Экспорт и импорт (примитивы для git)

Два сервиса, из которых строится синхронизация с git, без зависимости от
системы контроля версий: получение рабочей копии, коммиты и открытие
merge request — задача вызывающего кода (Galley делает это собственным
пакетом для работы с VCS).

## Раскладка

```
getting-started.md          a page without children
guides/index.md             a page with children…
guides/deploy.md            …and its children inside its directory
guides/api.yaml             an OpenAPI page (a JSON body is valid YAML)
```

Каждый файл начинается с YAML front matter, за которым побайтно следует
текст страницы:

```markdown
---
title: "Deploy"
slug: "deploy"
labels: ["ops", "runbook"]
position: 0
version: 7
---
# Deploy
…
```

`position` — порядок среди соседних страниц; `version` — версия, из которой
экспортирован файл. Файлы OpenAPI несут тот же блок front matter перед
спецификацией (уберите его, прежде чем передавать файл инструментам
OpenAPI, или держите такие файлы только в вики).

Front matter — небольшое подмножество YAML (`Sync\FrontMatter`): скаляры в
кавычках и без, строчные (`[a, b]`) и блочные (`- a`) списки, комментарии.
Библиотека YAML не нужна.

## Экспорт

```php
use Dskripchenko\LaravelAdminWiki\Sync\SpaceExport;

$export = app(SpaceExport::class);

$files = $export->files($space);                                // ['guides/index.md' => '---…', …]
$paths = $export->export($space, '/tmp/checkout/docs');          // writes, returns the paths
$paths = $export->export($space, $dir, root: $guidesPage);       // a subtree
$paths = $export->export($space, $dir, viewer: $serviceAccount); // without pages its restrictions hide
```

Страницы в корзине не экспортируются. Файлы страниц, которых больше нет, не
удаляются: экспортируйте в чистый каталог или позвольте VCS сообщить об
удалениях.

## Импорт

```php
use Dskripchenko\LaravelAdminWiki\Sync\GitImport;

$result = app(GitImport::class)->import($space, '/tmp/checkout/docs', reference: $commitSha);

$result->proposed;   // ['guides/deploy.md' => ChangeProposal, …]
$result->unchanged;  // files equal to their page (or to the version they were exported from)
$result->unmatched;  // files whose slug has no page in the space
$result->failed;     // ['guides/api.yaml' => 'reason', …]
```

- Файл находит свою страницу по `slug` из front matter, иначе по имени
  (`deploy.md` → `deploy`, `guides/index.md` → `guides`).
- Изменённый файл становится [предложением правки](proposals.md) с
  источником `git`, ссылкой `path@commit` и `title` из front matter. Его
  база — экспортированная `version`, поэтому при принятии оно трёхсторонне
  сливается с тем, что с тех пор правили в панели; конфликт отклоняется при
  принятии.
- Повторный импорт заменяет предыдущее открытое git-предложение страницы.
- Метки и позиции из файлов не импортируются; новые файлы не создают
  страниц (о них сообщается как об `unmatched`).
- Скрытые файлы и каталоги (`.git/…`) и символические ссылки пропускаются;
  `importFiles($space, [$path => $content])` принимает файлы напрямую.
