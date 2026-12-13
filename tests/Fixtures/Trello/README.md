# Trello fixtures (provisional)

Written from Trello's REST API v1 documentation (https://developer.atlassian.com/cloud/trello/rest/), **not recorded**
from a live account: every identifier, name, token and address is invented. They back `TrelloTaskProviderTest`,
`TrelloCardMapperTest` and `TrelloSyncTest`.

Unconfirmed against the live API (validated by Beacon with the owner's test account, spec 195 T012):

- the `Authorization: OAuth oauth_consumer_key="…", oauth_token="…"` header instead of the `key` / `token` query parameters;
- `limit` and `before=<card id>` on `lists/{id}/cards` and `boards/{id}/cards/{open|all}` (card paging);
- `before=<action id>` on `cards/{id}/actions?filter=commentCard` (comment paging);
- the redirect of `cards/{id}/attachments/{id}/download/{name}` to Trello's attachment storage (host list in
  `TrelloTaskProvider::DEFAULT_ATTACHMENT_HOSTS`), and whether it answers 200 directly;
- the `memberships` answer (`memberType`: `admin`, `normal`, `observer`) of a workspace;
- the nested card parameters (`attachments`, `checklists`, `members`) on the list and board card endpoints;
- the rate limits (Trello: 300 requests per 10 s per key, 100 per 10 s per token; the answer to a throttled call is 429).

No fixture holds a real key or token: tests build credentials at run time from obviously synthetic strings.
