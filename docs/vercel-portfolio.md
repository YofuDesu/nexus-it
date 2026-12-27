# Nexus IT on Vercel Hobby

This release publishes a read-only, interactive portfolio at the project’s Vercel URL. It contains six fictional cases, equipment and guides. There is no authentication, user input submission, database connection or Laravel runtime in this build. Keep the Git repository private. Never add Laravel keys, passwords, API tokens or database variables to Vite.

## Local verification

From frontend run the following after installing the locked dependencies with npm ci in a fresh checkout. If the current development install is already working, reuse it.

    npm run build
    npm run lint
    npm exec -- tsc -b
    npm exec -- vite build portfolio --config vite.config.ts --assetsDir static
    npm exec -- vite preview portfolio --config vite.config.ts --host 127.0.0.1 --port 4173 --strictPort

Open http://127.0.0.1:4173 in a browser. Search MON-087, select the matching item and check the equipment details. Select Open to see an empty result, then clear the filters. Refresh /assets and /knowledge-base. Stop preview with Ctrl+C. The regular full application still uses npm run dev with Laravel and npm run build for dist. Neither command deploys anything.

## Publish

1. Review and merge the branch into main before importing. Confirm frontend/vercel.json is on main.
2. Sign in to https://vercel.com/new with the personal GitHub account. Select the personal Hobby scope and allow repository access only to YofuDesu/nexus-it.
3. Import that repository. Set the project name to an available name, such as nexus-it-yofu. Set the root directory to frontend. Choose Vite and Node 22.x. Keep the build and output overrides disabled so frontend/vercel.json supplies the settings. The expected output is portfolio/dist. No environment variables are needed.
4. Deploy. Use the production domain shown under Domains. Do not assume the suggested name is available. Confirm the project has no paid add-ons. For author errors verify the commit author email belongs to the GitHub account linked to Vercel.
5. Test the production URL in a signed-out private browser window. Check search, status filtering, individual cases and deep links. Verify the Network panel has no /api or /sanctum requests. Direct /api/health and /login requests should not serve a working API or sign-in screen. Check the console for blocked scripts or missing assets.

## Rollback and transition

Revert a faulty change via a pull request or promote a previous known-good deployment. If the first deployment is unsafe, restrict public access until corrected. Keep generated files out of Git.

When the Laravel API is hosted, prepare a separate integration branch. The public portfolio uses connect-src 'none'. Do not simply switch the output directory. Configure same-origin API and Sanctum routing, cookie handling and trusted hosts, update the CSP and SPA routes, and run the actual authentication and authorization tests over HTTPS. Use a new application key and independent production MySQL credentials. Keep the demo online until the full deployment passes its own checks.
