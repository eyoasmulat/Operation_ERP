# Chat: groups, search, notifications, document links

Attachments (12.1 "File attachments") were already in your repo, so this pack does not touch them.
Nothing here could be run in the sandbox (no PHP), so run the test suite before you commit.

## 1. Install

```bash
git add -A && git commit -m "WIP before chat groups/search/notifications/document links"   # safe point
unzip -o chat-pack.zip -d .          # from the project root, overwrites the listed files
php artisan migrate
php artisan test tests/Feature/Chat
```

No new permissions, so `permissions:sync` is not needed.

## 2. What changed

**Replaced files** (full copies of your current files plus the changes):
`config/chat.php`, `app/Models/Conversation.php`, `app/Policies/ConversationPolicy.php`,
`app/Services/Chat/ChatAccess.php`, `app/Services/Chat/RecordLinkService.php`,
`app/Http/Controllers/Chat/ChatController.php`, `app/Http/Controllers/Chat/RecordLinkSearchController.php`,
`app/Providers/ChatServiceProvider.php`

**New files**: migration `2026_11_02_000001_add_group_chats.php`, `routes/chat_extra.php` (loaded by the
provider, so `routes/chat.php` and `web.php` are untouched), `ChatGroupController`, `ChatSearchController`,
`GroupChats`, `ChatSearch`, `ChatNotifier`, `ConversationTitles`, and 5 test files plus `Concerns/CreatesChats.php`.

## 3. One manual change (do not skip: it closes a leak)

I could not see `ChatAttachmentController`, so I could not edit it. In groups, a person added later must not
download files sent before they joined. In `download()`, right after the existing `canView` check, add:

```php
abort_unless(
    app(\App\Services\Chat\ChatAccess::class)->canSeeMessage($request->user(), $attachment->message),
    404,
);
```

(use whatever the controller already calls the request, user and attachment variables; `$attachment->message`
is the `message()` relation of `MessageAttachment`; if that relation does not exist, add
`public function message(): BelongsTo { return $this->belongsTo(Message::class); }`).
Until this is done, `ChatGroupAttachmentsTest::test_a_member_added_later_...` fails on purpose.

## 4. Behaviour

| Area | Rule |
|---|---|
| Groups | Anyone with `chat.send` creates one. Only the creator adds or removes people. Members can leave; the creator cannot. Max 50 members including the creator (`config/chat.php`). Any active chat user can be added. New members only see messages sent after they joined. Removed members get 403 on everything, files included; their history stays. Archived groups are read-only. |
| Search | `GET /chat/search?q=` (min 2 chars). Message text and attached file names, only in conversations the person can open (same filter as the list), archived chats excluded, groups respect the join point. `%` and `_` are not wildcards. Up to 30 results. |
| New message alert (`chat.message`) | Direct chats and groups only. Sent only when a chat goes from read to unread for that person, not on every message. Muted people, removed people and @mentioned people (who already get a mention alert) are skipped. |
| Added to group (`chat.group_added`) | Once per person added. Not sent to the creator. |
| Both alerts | Registered in the notification module: admins and people can switch them off like mentions. Database channel only; email is opt-in in preferences. |
| Document links | Type `document`. The sender must pass `ProjectPolicy::viewDocuments` on the document's project. Every viewer is re-checked on every read. No access, a removed document or a removed project gives the same placeholder with no title or id. The card links to `projects.documents.download` (falls back to the project page if that route is named differently). |

## 5. API (for the frontend)

| Method | URL | Body | Returns |
|---|---|---|---|
| POST | `/chat/groups` | `name`, `member_ids[]` | 201 `{id, name, type, member_count, can_manage_members}` |
| GET | `/chat/groups/{id}` | | group + `members[{id, name, is_creator}]` |
| POST | `/chat/groups/{id}/members` | `user_ids[]` | group + `added_user_ids` |
| DELETE | `/chat/groups/{id}/members/{user}` | | `{member_count}` (remove someone, or leave yourself) |
| GET | `/chat/search?q=` | | `data[{message_id, conversation_id, conversation_title, conversation_type, author, snippet, matched_file, created_at}]` |
| GET | record-link picker (existing URL) | `type=document&q=` | documents the person may open |

`GET /chat/conversations` now also returns `member_count` and `can_manage_members` (null/false outside groups).
Link cards of type `document` have `file_name` and `status: null`.

## 6. Not included / to check

- **Frontend** (`resources/js/pages/chat/index.tsx`): not built, I have not seen it. It needs a "New group" dialog,
  a members panel, a search box and a `document` card. Send me that file and I will do it against the API above.
- **Channels never send `chat.message` alerts** (mentions already cover them). That is in `ChatNotifier`, but there is
  no test, because channel fixtures depend on `ChannelProvisioner`.
- **`ChatLinksTest`**: it may have a case that uses `document` as an *unsupported* type. If it fails, change that
  type to something else (for example `invoice`).
- **`ChatDocumentLinksTest`** builds projects with `Project::factory()`. If your factory needs other attributes,
  adjust the `project()` helper at the top of that file.
- **Group mention suggestions** (`GET /chat/{id}/members`) return `{id, name}` for groups. If `ChatMembers::suggest()`
  returns more fields, add them in `ChatController::groupSuggestions()`.
