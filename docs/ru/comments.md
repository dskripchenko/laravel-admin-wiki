# Встроенные комментарии

Комментарии — это обсуждения, привязанные к фрагменту текста страницы на
манер `TextQuoteSelector` из
[W3C Web Annotation](https://www.w3.org/TR/annotation-model/#text-quote-selector):
**точная цитата**, немного текста **до** и **после** неё (по 32 кодовые
точки) и **смещение**, с которого она начиналась. Обсуждение без цитаты
относится ко всей странице.

Цитаты берутся из **исходного Markdown** страницы (текста, сохранённого в
версии), а смещения считаются в кодовых точках Unicode.

## Перенос обсуждений в новые версии

Когда версия становится текущей (публикация, слияние, восстановление,
принятое предложение или одобренное согласование), каждое открытое
обсуждение с цитатой ищется заново в той же транзакции:

1. каждое вхождение точной цитаты — кандидат; если вхождений нет, цитата
   ищется с ослабленными требованиями к пробелам (переформатированный
   абзац);
2. кандидаты ранжируются по тому, какая часть запомненного префикса
   заканчивается прямо перед ними плюс какая часть запомненного суффикса
   начинается сразу после них; при равенстве выигрывает ближайший к
   запомненному смещению;
3. найдено — обсуждение переезжает туда, а его контекст обновляется; не
   найдено — обсуждение становится **осиротевшим**. Оно сохраняет последнюю
   цитату и контекст и проверяется заново с каждой следующей версией,
   поэтому восстановление старого текста возвращает его.

Закрытые обсуждения не переносятся; при переоткрытии обсуждение ищется в
текущей версии. Логика — в `Anchoring\QuoteAnchorer`, классе на чистом PHP
без зависимостей от базы данных и фреймворка:

```php
$anchorer = new QuoteAnchorer();
$selector = $anchorer->describe($text, $start, $end);          // a range → selector
$selector = $anchorer->select($text, 'the migrations', near: 120); // a typed quote → selector, or null
$match    = $anchorer->locate($newText, $selector);              // AnchorMatch (start, end, quote, exact, candidates, selector) or null
```

## В коде

```php
use Dskripchenko\LaravelAdminWiki\Services\CommentThreads;

$comments = app(CommentThreads::class);

$thread = $comments->start($page, $user, 'Which migrations?', quote: 'the migrations', prefix: 'Run ');
$thread = $comments->startAt($page, $user, 'Why?', start: 120, end: 134);   // a range of the Markdown
$thread = $comments->start($page, $user, 'Is this page still current?');    // the whole page
$comments->reply($thread, $user, 'All pending ones.');                    // a reply to a reply joins the thread
$comments->resolve($thread, $user);
$comments->reopen($thread, $user);

$comments->threads($page);   // ['anchored' => [...], 'page' => [...], 'orphaned' => [...], 'resolved' => [...]]
```

- Цитата должна находиться в текущей версии, иначе обсуждение отклоняется;
  при нескольких вхождениях выбор делают переданные prefix/suffix и `near`.
- Закрытое обсуждение не принимает ответов, пока его не переоткроют.
- `threads()` также догоняет обсуждения, которые ещё не сверялись с текущей
  версией (версия, записанная в обход `PageEditor`).

`PageComment` (`wiki_page_comments`): `page_id`, `parent_id` (ответы),
`version_id` (версия, с которой привязка сверялась последней), `author_id`,
`body`, `quote`, `prefix`, `suffix`, `offset_start`, `offset_end`,
`anchor_status` (`anchored`, `orphaned`, `page`), `resolved_at`,
`resolved_by`.

## Доступ

Для комментирования нужен вошедший пользователь, который может видеть
страницу; сузить можно через `ContributionAccess::canComment()`
([Доступ](access.md#предложения-и-комментарии)). Закрывать и переоткрывать
обсуждение может его автор или редактор страницы.

## Панель

- **Комментировать** (панель команд, `addComment`): поле цитаты — вставьте
  фрагмент страницы; пусто — для всей страницы — и сам комментарий.
- Вкладка **Комментарии (N)**: привязанные обсуждения в порядке текста с
  их цитатой, обсуждения всей страницы, **осиротевшие** — отдельно, и
  закрытые.
- **Ещё → Ответить в обсуждении / Закрыть / Переоткрыть** (`replyComment`,
  `resolveComment`, `reopenComment`; `thread_id`).

Состояние: `comments` с группами `anchored`, `page`, `orphaned`, `resolved`;
у каждого обсуждения есть `id`, `quote`, `start`, `end`, `status`,
`author`, `created_at`, `body`, `resolved_at`, `replies`.

**Пока нет:** выделения диапазона на отображённой странице и подсветки
привязанных фрагментов. Для этого нужны декорации диапазонов в
Markdown-рендерере панели и в wysiwyg-редакторе, а также соответствие
отображённого текста исходному Markdown; селектор и `startAt()` к этому
готовы.

## События

`PageCommentAdded` (`comment`), `CommentThreadResolved` (`thread`,
`resolved`, `userId`), `CommentsReanchored` (`page`, `version`,
`anchoredIds`, `orphanedIds`) — все после фиксации транзакции.
