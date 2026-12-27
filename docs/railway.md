# Nexus IT on Railway

This first-install guide deploys the complete application separately from the Vercel portfolio. Keep Vercel running. Do not use real employee data. Public signup creates requesters. There are no default staff credentials. Use only a fresh, isolated demo database.

## Before deployment

Use a Free or no-card Trial workspace with room for two services and one persistent volume. Check usage under Billing. Trial and Free have different rules. After the trial, select Free and resume services if prompted. Stop if asked to upgrade, pay, or add a card. Sleeping services can have slow first requests. Back up important data outside Railway. Free resources can be exhausted and do not provide guaranteed uptime.

Review Dockerfile, .dockerignore and railway.json from the repository root. Run bash scripts/security-check.sh in WSL. Run bash scripts/railway-secrets.sh once. This writes fresh keys outside Git into ~/.config/nexus-it/railway with owner-only permissions. Keep the same values on later releases. The production APP_KEY must stay stable. Do not reuse a development key or upload .env. If using a different service name, edit the two MySQL reference variables in web.env locally to match exactly.

## One project, two services

1. On https://railway.com/new choose an empty project. Name it nexus-it. Use the production environment. Disable automatic staging deployment if available, or stage each service as an empty service before attaching its image or source.
2. Create an empty service named MySQL. Before first start, attach a new persistent volume at /var/lib/mysql. Under Variables open the Raw Editor. Paste only the contents of database.env. Use the Docker image mysql:8.4 as the service source. Do not generate a public domain or TCP proxy for the database. The official image creates the database and the application account when the volume is empty. The Railway preconfigured database template can have different defaults; this setup uses the official image directly.
3. Deploy MySQL and wait for readiness. Check for a successful start and persistent volume. If it fails, inspect the error before continuing. Changing initialization variables after MySQL writes to a volume does not change existing passwords. Never delete a volume to troubleshoot. If memory is tight, review database resource metrics and settings before continuing.
4. Add an empty service named nexus-web in the same project. Use the Raw Editor to paste web.env. Confirm DB_HOST and DB_PASSWORD resolve as references to MySQL. Never copy the database root password into the web service. Generate a Railway domain on the web service only with target port 8080. Railway supplies RAILWAY_PUBLIC_DOMAIN. If the UI requires the source first, attach the source, then generate the domain and redeploy. The launch guard will stop a deployment without a domain.
5. Connect the web service to the private GitHub repository YofuDesu/nexus-it. Grant access only to this repository. Select the reviewed branch containing the deployment files. Leave the root directory at the repository root so the Docker build can see both frontend and backend. Use the root railway.json and Dockerfile. Clear manual start and build command overrides. Deploy. After merging the branch switch the Railway source to main.
6. Check the pre-deploy logs for a successful production configuration check, migrations and reference seeding. Pre-deploy runs migrations before web startup. Do not run migrate:fresh. After first success change NEXUS_SEED_REFERENCE_DATA to false and apply the change. Keep the same database, volume, app key and passwords.
7. From WSL run bash scripts/check-railway.sh followed by the HTTPS origin shown on nexus-web. Do not include a path. Then use a private browser window to register one fictional requester, sign in, create a test ticket, reload and sign out. Verify persistence after redeploy. Test /assets and /tickets directly and verify other users cannot see that ticket. Staff provisioning requires a separate authorized action. Never expose the local DevelopmentUserSeeder or place administrative credentials in the frontend.

## Operations

The Docker build uses the normal React application and puts compiled files under /static. Laravel handles the API and Sanctum. Only the Laravel public directory is served. Database sessions and rate limits survive web container restarts. The shell launcher sets production defaults for the pre-deploy and server processes only. A separate Railway shell does not inherit those exports. Do not run unconfigured Artisan commands there.

Monitor memory, database storage and usage credits, especially during Trial. Do not use uptime bots. Keep an encrypted off-platform database backup and test restoration before relying on this environment. Before schema changes, take a backup and verify backward compatibility. To roll back web code use Railway deployment history after checking schema compatibility. Rolling back the container does not roll back MySQL. Never restore over the only existing database.

References

- https://docs.railway.com/pricing/free-plan
- https://docs.railway.com/variables
- https://docs.railway.com/networking/private-networking
- https://docs.railway.com/deployments/pre-deploy-command
- https://hub.docker.com/_/mysql
