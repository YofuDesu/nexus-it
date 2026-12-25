# Knowledge base UI

Open /knowledge-base after signing in. Use the existing API and session. See [Knowledge base API](knowledge-base.md) for permissions, limits and endpoint examples. No extra packages, schema changes or environment variables are required for the frontend.

## How the pages work

- The library stores submitted search, category, status and page in the URL. Changing a filter resets pagination. The back link keeps the original results.
- The reader renders plain text and preserves line breaks. Article controls use the API permissions. Laravel enforces access on every request.
- The editor saves drafts explicitly. Preview is local. Save before using browser history or signing out. If the version changes, copy your text, open the latest article and reconcile changes before editing again.
- The category screen keeps existing slugs stable. Disabling a category removes it from the draft picker. Published articles must be unpublished or archived first.

## Manual acceptance checks

Use disposable local data and separate browser profiles for each role.

1. As an administrator, create a category named Display Support with slug display-support.
2. As a technician, draft a guide titled Blank external monitor. Include multiple lines and literal angle brackets. Compare the preview with the saved draft. Verify that publication controls are absent.
3. As a requester, verify that searching for the draft returns no match and its direct URL reveals no content.
4. As an administrator, publish the draft. As a requester, filter by category, search for a phrase from the body, open the result and return to the same filters. Check mobile layout and keyboard navigation.
5. Attempt to disable the category as an administrator. Expect a conflict while an article is published. Unpublish to draft. Open the editor in two tabs. Save a change in one and attempt a different save in the other. Verify the older tab keeps the unsaved text and the saved change is intact.
6. Archive the draft and verify that the technician loses access. Disable and reactivate the category. Restore the article to draft and confirm it remains hidden from requesters until republished.
