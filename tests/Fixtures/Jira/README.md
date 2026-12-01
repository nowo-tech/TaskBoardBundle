# Jira Cloud REST API v3 fixtures

**Status: PROVISIONAL.** These files were written by hand from the Jira Cloud REST API v3 and Agile API 1.0
documentation (2026-12-01). They are not a recording: unconfirmed against the live API; Beacon validates the adapter
with the owner's Jira Cloud test site (spec 195 T012). The owner records them once with a throwaway site:

```bash
JIRA_RECORD_SITE=https://<name>.atlassian.net JIRA_RECORD_EMAIL=… JIRA_RECORD_TOKEN=… JIRA_RECORD_PROJECT=<KEY> \
  make record-jira-fixtures       # or: php scripts/record-jira-fixtures.php
```

The script reads the site, e-mail and token from the environment only, replaces the site with
`https://example.atlassian.net`, every account id with a fake one, every name with `User <n>`, every e-mail with
`user<n>@example.test`, drops avatars and signed addresses, and writes `*_recorded*.json` next to the files below (its
own names, so nothing is overwritten unseen). Review them, fold them into the tests, then replace "PROVISIONAL" with
"RECORDED <date>" here.

`tests/Unit/Sync/ScrubbedJiraFixturesTest.php` fails if a file holds a token-like value, an e-mail outside
`example.test`, an avatar, a signed query string, a person name other than `User <n>` (or the fixed test labels), or a
host outside `example.atlassian.net`, `api.media.atlassian.com` and `example.test`.

| File | Endpoint |
| --- | --- |
| `myself.json` | `GET rest/api/3/myself` (the token user) |
| `project_search.json` | `GET rest/api/3/project/search?startAt=0&maxResults=100&orderBy=name` |
| `project_10000.json` | `GET rest/api/3/project/{idOrKey}` |
| `board_project_10000.json` | `GET rest/agile/1.0/board?projectKeyOrId={id}` |
| `board_42.json` | `GET rest/agile/1.0/board/{id}` |
| `board_42_configuration.json` | `GET rest/agile/1.0/board/{id}/configuration` (the board's filter) |
| `search_jql_page0.json` | `GET rest/api/3/search/jql?jql=project = 10000 … ORDER BY updated ASC, id ASC&fields=…` (first page: `nextPageToken`) |
| `search_jql_page1.json` | the same with `nextPageToken` (last page: `isLast`), a sub-task and a row without a summary |
| `issue_10001_comment.json` | `GET rest/api/3/issue/{id}/comment?startAt=0&maxResults=100&orderBy=created` |
| `issue_10001_watchers.json` | `GET rest/api/3/issue/{id}/watchers` |
| `issue_10001_worklog.json` | `GET rest/api/3/issue/{id}/worklog?startAt=0&maxResults=1000` |
| `search_worklog.json` | `GET rest/api/3/search/jql?jql=… worklogDate …&fields=worklog` (embedded worklogs, one issue with more than embedded) |
| `users_search.json` | `GET rest/api/3/users/search?startAt=0&maxResults=100` (an app account, an invalid id) |
| `project_10000_statuses.json` | `GET rest/api/3/project/{id}/statuses` (statuses per issue type) |
| `issuetype.json` | `GET rest/api/3/issuetype` |
| `rate_limited_429.headers` | the headers of a 429 answer (`retry-after` above the inline wait: the run pauses) |

## Unconfirmed against the live API; validated by Beacon (spec 195 T012)

The adapter is defensive on each point (see UPGRADING, "Jira Cloud provider").

1. **Attachments.** `fields.attachment[].content` needs the credential; `GET attachment/content/{id}` (default
   `redirect=true`) is expected to answer a redirect to `api.media.atlassian.com` with a short-lived address, which the
   bundle downloads without the credential. No redirect, or a redirect to a host outside the allowlist, refuses the file.
2. **Search paging.** `GET search/jql` pages with `nextPageToken` and ends with `isLast: true` (or no token); a token
   that comes back is an unreadable answer.
3. **JQL dates.** `updated >=` and `worklogDate` read dates in the token user's time zone: the adapter widens the bounds
   (12 hours, one day) and filters worklogs by their exact `started` itself.
4. **Embedded worklogs.** `fields.worklog` embeds up to 20 worklogs with a `total`; above it the adapter reads
   `issue/{id}/worklog?startedAfter=…&startedBefore=…`.
5. **People.** `GET users/search` may answer short pages before the end: the adapter pages until an empty page.
   `emailAddress` is present only when the site's privacy settings show it.
6. **Boards.** A board's issues are its filter's (`filter = <id>` in JQL); a site without Jira Software (or a token
   that may not read boards) has no boards (403 / 404 are not errors there).
7. **Rate-limit headers.** Whether Jira's `X-RateLimit-Limit` is a per-minute request count the shared budget
   (`sync.rate_limit`) can size itself on, and what `X-RateLimit-Remaining: 0` and `X-RateLimit-Reset` mean there; the
   client treats them as for ClickUp (and waits `Retry-After` on a 429).
