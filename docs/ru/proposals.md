# Предложения правок

Единый механизм для правок, которые не публикуются напрямую:

- читатель без права правки предлагает правку в панели;
- языковая модель предлагает актуализировать страницу;
- импорт из git приносит изменённый файл (см. [Экспорт и импорт](git.md)).

Предложение содержит **полный новый текст** (и заголовок) страницы, версию,
против которой оно написано, источник, обоснование и подтверждающие ссылки.
Редактор видит его как diff и принимает или отклоняет. Принятие публикует
новую версию **от имени принимающего пользователя**, с предложением и его
источником в сообщении версии.

## Модель

`ChangeProposal` (`wiki_change_proposals`):

| Поле | |
|---|---|
| `page_id`, `base_version_id` | страница и версия, против которой написан текст |
| `title`, `body` | предлагаемое состояние |
| `source` | `user`, `llm` или `git` (`ProposalSource`) |
| `rationale`, `links` | почему и откуда (список URL или ссылок, до 20) |
| `reference` | для автоматических предложений: путь к файлу и коммит, id запуска |
| `author_id` | автор предложения; `null` для автоматического |
| `status` | `open`, `accepted`, `rejected`, `superseded` (`ProposalStatus`) |
| `decided_by`, `decided_at`, `decision_note` | кто решил, когда и почему |
| `version_id` | версия, записанная при принятии |
| `superseded_by` | предложение, заменившее это |

## В коде

```php
use Dskripchenko\LaravelAdminWiki\Enums\ProposalSource;
use Dskripchenko\LaravelAdminWiki\Services\ChangeProposals;

$proposals = app(ChangeProposals::class);

$proposal = $proposals->propose(
    $page,
    $newBody,
    ProposalSource::Llm,
    author: null,
    rationale: 'The endpoint was renamed in v2.3',
    links: ['https://git.example.com/api/-/merge_requests/42'],
    baseVersionId: $versionTheModelRead,   // null: the current version
    reference: 'run:7f3a',
);

$proposals->diff($proposal);      // DiffResult: base version → proposal
$proposals->preview($proposal);   // MergeResult with the current version, or null when written for it
$proposals->accept($proposal, $editor, note: 'Thanks');   // PublishResult
$proposals->reject($proposal, $editor, note: 'Not accurate');
$proposals->open($page);          // open proposals, oldest first
```

- Предложение, которое не меняет ни текст, ни заголовок, отклоняется; текст
  проверяется так же, как публикуемый (размер, UTF-8, OpenAPI).
- **Замена.** Новое предложение заменяет открытые предложения той же
  страницы, источника и автора: исправленное предложение или повторный
  импорт не накапливаются. Заменённые получают `superseded` и
  `superseded_by`.
- **Принятие** публикует через `PageEditor::publish()` с базовой версией
  предложения. Если страница с тех пор изменилась, правка сливается
  трёхсторонне с текущей версией; чистое слияние публикуется, конфликт
  выбрасывает `ProposalConflict` (`WikiException`, несущее `EditConflict`), и
  предложение **остаётся открытым**. Собственный черновик принимающего
  пользователя не трогается. Сообщение версии выглядит как
  `Accepted proposal #12 (source: llm): <первая строка обоснования>`.
  На странице под [согласованием](review.md) версия ждёт одобрения, как любая
  другая правка.
- Принятие и отклонение блокируют строку предложения: два редактора,
  решающих одновременно, не опубликуют его оба; второй получит «уже
  решено».

Сервис не проверяет доступ; решает вызывающий код (панель это делает, см.
ниже).

## Кто может предлагать

Требуется вход в систему и возможность видеть страницу (пространство и
[ограничения](restrictions.md)). По умолчанию этого достаточно. Чтобы решать
самостоятельно, реализуйте необязательный `ContributionAccess` в классе
вашей `WikiAccess` — см. [Доступ](access.md#предложения-и-комментарии).

Для решения нужны право `admin.wiki.edit` и `canEdit` страницы.

## Панель

- **Предложить правку** (панель команд, метод `proposeChange`) — видна тем,
  кто может видеть и предлагать, но не править. Заголовок, текст (тот же
  редактор, что и при правке), «почему это нужно изменить», ссылки. Базовая
  версия — та, которую видел читатель (`current_version_id` в состоянии).
- Вкладка **Предложения (N)** — по разделу на каждое открытое предложение:
  источник, автор, дата, обоснование, ссылки, относится ли оно к текущей
  версии, сливается ли чисто или конфликтует, и unified diff.
- **Ещё → Принять предложение / Отклонить предложение** (`acceptProposal`,
  `rejectProposal`; `proposal_id`, `decision_note`) — для редакторов.
  Конфликтующее предложение отвечает 422 с причиной.

Состояние: `proposals` — `id`, `source`, `title`, `author`, `created_at`,
`rationale`, `links`, `reference`, `base_version`, `applies`
(`current|merges|conflicts`), `added`, `removed`, `unified`.

## События

`ChangeProposalSubmitted` (`proposal`, `supersededIds`),
`ChangeProposalAccepted` (`proposal`, `version`, `userId`),
`ChangeProposalRejected` (`proposal`, `userId`) — все после фиксации
транзакции.
