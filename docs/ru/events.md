# События

Пакет отправляет события для поисковых индексаторов, уведомлений и аудита.
Все они реализуют `ShouldDispatchAfterCommit`: внутри транзакции (включая
транзакцию хоста на весь запрос) слушатели выполняются только после её
фиксации и никогда — для отменённой работы.

| Событие | Когда | Данные |
|---|---|---|
| `PageVersionPublished` | версия стала текущей: страница создана, опубликована, восстановлена, скопирована или ожидающая версия одобрена | `page`, `version`, `userId` |
| `PageVersionDrafted` | при [согласовании](review.md) правка стала ожидающей версией (опубликованная остаётся текущей) | `page`, `version`, `userId` |
| `PageStatusChanged` | статус страницы изменился (`draft`, `in_review`, `published`, `outdated`) | `page`, `from`, `to`, `userId` |
| `ReviewRequested` / `ReviewVoteCast` / `ReviewCompleted` | согласование запрошено, по нему проголосовали, оно завершено | `review` (+ `vote`, `published`) |
| `PageMoved` | у страницы новый родитель, позиция или пространство | `page`, `fromSpaceId`, `fromParentId`, `pageIds` (страница и все её потомки), `userId` |
| `PageDeleted` | страница с поддеревом отправлена в корзину | `page`, `pageIds`, `userId` |
| `PageRestored` | пакет из корзины восстановлен | `page` (корень пакета), `pageIds`, `userId` |
| `ChangeProposalSubmitted` | записано [предложение правки](proposals.md) | `proposal`, `supersededIds` |
| `ChangeProposalAccepted` | предложение опубликовано | `proposal`, `version`, `userId` |
| `ChangeProposalRejected` | предложение отклонено | `proposal`, `userId` |
| `PageRestrictionsChanged` | изменилось [ограничение на просмотр или правку](restrictions.md) страницы | `page`, `type`, `subjects`, `pageIds` (страница и, для просмотра, её потомки), `userId` |
| `PageCommentAdded` | начато обсуждение [встроенного комментария](comments.md) или в нём ответили | `comment` |
| `CommentThreadResolved` | обсуждение закрыто (`resolved` равно true) или переоткрыто | `thread`, `resolved`, `userId` |
| `CommentsReanchored` | открытые обсуждения перенесены в новую текущую версию | `page`, `version`, `anchoredIds`, `orphanedIds` |

Пространство имён: `Dskripchenko\LaravelAdminWiki\Events`.

Типичный индексатор:

```php
Event::listen(PageVersionPublished::class, fn ($e) => SearchIndex::upsert($e->page, $e->version));
Event::listen(PageMoved::class, fn ($e) => SearchIndex::reindex($e->pageIds));      // breadcrumbs and space changed
Event::listen(PageDeleted::class, fn ($e) => SearchIndex::remove($e->pageIds));
Event::listen(PageRestored::class, fn ($e) => SearchIndex::reindex($e->pageIds));
```

Архивирование, метки, избранное и подписки в этой версии событий не
отправляют. Чтобы уведомить подписчиков, слушайте `PageVersionPublished` и
спрашивайте `Engagement::watcherIds($event->page)`.
