# Chat: link picker + cards (frontend) and record search endpoint

NEW
- app/Http/Controllers/Chat/RecordLinkSearchController.php   GET /chat/records?type=project|task|ticket&q=
- tests/Feature/Chat/ChatRecordSearchTest.php

REPLACED (review with git diff)
- routes/chat.php                       (adds the `records` route)
- resources/js/pages/chat/index.tsx     (Link record button, chips, cards, placeholders)

Run: npm run build (or your dev server) after extracting.
