# Events

Das Paket löst Events für Suchindexer, Benachrichtigungen und Audit aus.
Alle implementieren `ShouldDispatchAfterCommit`: Innerhalb einer Transaktion
(auch einer requestweiten Transaktion des Hosts) laufen Listener erst nach
deren Commit und nie für zurückgerollte Arbeit.

| Event | Wann | Nutzdaten |
|---|---|---|
| `PageVersionPublished` | eine Version wurde aktuell: eine Seite wurde angelegt, veröffentlicht, wiederhergestellt, kopiert oder eine ausstehende Version wurde freigegeben | `page`, `version`, `userId` |
| `PageVersionDrafted` | unter [Prüfung](review.md) wurde eine Bearbeitung zur ausstehenden Version (die veröffentlichte bleibt aktuell) | `page`, `version`, `userId` |
| `PageStatusChanged` | der Status der Seite hat sich geändert (`draft`, `in_review`, `published`, `outdated`) | `page`, `from`, `to`, `userId` |
| `ReviewRequested` / `ReviewVoteCast` / `ReviewCompleted` | eine Prüfung wurde angefordert, es wurde abgestimmt, sie wurde abgeschlossen | `review` (+ `vote`, `published`) |
| `PageMoved` | eine Seite erhielt eine neue übergeordnete Seite, Position oder einen neuen Bereich | `page`, `fromSpaceId`, `fromParentId`, `pageIds` (die Seite und alle ihre Nachkommen), `userId` |
| `PageDeleted` | eine Seite und ihr Teilbaum kamen in den Papierkorb | `page`, `pageIds`, `userId` |
| `PageRestored` | ein Papierkorb-Stapel wurde wiederhergestellt | `page` (die Wurzel des Stapels), `pageIds`, `userId` |
| `ChangeProposalSubmitted` | ein [Änderungsvorschlag](proposals.md) wurde erfasst | `proposal`, `supersededIds` |
| `ChangeProposalAccepted` | ein Vorschlag wurde veröffentlicht | `proposal`, `version`, `userId` |
| `ChangeProposalRejected` | ein Vorschlag wurde abgelehnt | `proposal`, `userId` |
| `PageRestrictionsChanged` | eine [Lese- oder Bearbeitungseinschränkung](restrictions.md) der Seite hat sich geändert | `page`, `type`, `subjects`, `pageIds` (die Seite und, bei Leseeinschränkungen, ihre Nachkommen), `userId` |
| `PageCommentAdded` | eine [Inline-Kommentar](comments.md)-Diskussion wurde begonnen oder beantwortet | `comment` |
| `CommentThreadResolved` | eine Diskussion wurde erledigt (`resolved` true) oder wieder geöffnet | `thread`, `resolved`, `userId` |
| `CommentsReanchored` | offene Diskussionen wurden in eine neue aktuelle Version übertragen | `page`, `version`, `anchoredIds`, `orphanedIds` |

Namespace: `Dskripchenko\LaravelAdminWiki\Events`.

Ein typischer Indexer:

```php
Event::listen(PageVersionPublished::class, fn ($e) => SearchIndex::upsert($e->page, $e->version));
Event::listen(PageMoved::class, fn ($e) => SearchIndex::reindex($e->pageIds));      // Brotkrumen und Bereich geändert
Event::listen(PageDeleted::class, fn ($e) => SearchIndex::remove($e->pageIds));
Event::listen(PageRestored::class, fn ($e) => SearchIndex::reindex($e->pageIds));
```

Archivieren, Labels, Favoriten und Beobachtungen lösen in dieser Version
keine Events aus. Um Beobachter zu benachrichtigen, hören Sie auf
`PageVersionPublished` und fragen Sie
`Engagement::watcherIds($event->page)`.
