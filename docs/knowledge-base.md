# Knowledge base API

All paths are relative to /api/knowledge-base. Use the existing Sanctum session and JSON headers. Article title, summary and body are plain text. Render them as escaped text in React. Preserve body line breaks with whitespace-pre-wrap. Do not insert an article into raw HTML.

## Permissions and workflow

| Role | Read | Write |
| --- | --- | --- |
| Requester | Published articles and active category list | None |
| Technician | Published articles, own drafts and active category list | Create drafts and edit own drafts |
| Administrator | All articles, authors, publication details and categories | Manage categories, edit any draft and control publication |

New articles start as drafts. The original author remains unchanged. Publishing records the current publisher and time. Returning a publication to draft immediately removes it from reader search and clears publication metadata. Archive hides a draft or publication, including from its technician author. Restore archived work to draft for review before publishing again. No hard delete, previous text versions or separate live copy are maintained. Version is a concurrency counter.

Category names and stable lowercase slugs are unique. Disable a category only after its published articles are unpublished or archived. Existing drafts can be reassigned to active categories. Seeding preserves renamed and disabled categories and creates no sample articles.

## Endpoints

| Method | Path | Use |
| --- | --- | --- |
| GET | /categories | Read categories. Administrators receive is_active and version. |
| POST | /categories | Create with name and slug, up to 100 characters each. |
| PATCH | /categories/{id} | Send version and name or is_active. Slugs cannot change. |
| GET | /articles | List visible summaries with data and meta. |
| GET | /articles/{id} | Read the article with its body. |
| POST | /articles | Create a draft with category_id, title, summary and body. |
| PATCH | /articles/{id} | Send version and one or more changed content fields or category_id. |
| PATCH | /articles/{id}/status | Send version and desired status, one of draft, published or archived. |

Title is limited to 180 characters, summary to 500 and body to 50,000. Searches match literal substrings in title, summary and body, including percent and underscore. Example GET /articles?search=monitor&status=published&category_id=1&page=1&per_page=10. The default page size is 10 and maximum is 50. Results sort by last update then ID, newest first. All visibility constraints apply before filtering and counting.

Creates return 201. Reads and updates return 200. Each detail or write returns data. Lists of articles also return meta.current_page, last_page, per_page and total. Use can_edit and can_manage_status for UI controls. Staff identities are visible only to administrators. A changed write increments version. A no-op edit returns the current version.

A 401 means login is required. A 403 denies an operation. A 404 hides unavailable article details. A 409 means a stale version, invalid transition or blocked deactivation. Fetch the latest record and compare it with unsaved changes before retrying. A 422 response contains field errors. A 419 requires a fresh CSRF session.

## Local verification in Postman

Import knowledge-base.postman_collection.json. Set baseUrl to your local origin without a trailing slash. Use that same origin for your existing Sanctum sign-in, Origin header and cookie jar. The collection reads the XSRF-TOKEN cookie for writes. No login credentials or tokens are stored in the export. Keep your local session private.

1. Sign in as administrator. List categories. Set categoryId to the ID of an active category. The two category writes are optional. Creating a category sets categoryId to its new ID. Run those writes only on a disposable category.
2. Create a draft. Successful writes save the returned articleId and articleVersion. Read the draft and edit it. Publish it with the status request. List articles with and without filters.
3. Sign in separately as a requester. Verify the published article can be read and writes are forbidden. As administrator archive the article and verify the requester gets 404 on its detail URL.
4. Restore the archived article to draft. In a technician session create another article. Verify the technician can edit this draft but cannot publish it or see another author's draft.
5. As administrator try an old version on a draft edit. Expect 409. Verify content is unchanged. Use disposable development records. Do not run the category writes against live categories.
