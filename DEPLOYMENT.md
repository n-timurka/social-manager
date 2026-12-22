# Deploying to Railway

This application is a Laravel 13 + Inertia/Vue app. Railway deploys it with
[Railpack](https://railpack.com/languages/php), which detects the Laravel app,
installs PHP and Node dependencies, runs the Vite build (`npm run build`), and
serves the app through FrankenPHP with the document root set to `public/`.

Do not commit a `railway.json` or `railway.toml` file; Railway's Config as Code
format is deprecated. Railpack auto-detection is all the service needs.

## 1. Deploy the app

### From GitHub (recommended)

1. Push the repository to GitHub.
2. In [Railway](https://railway.com/new), choose **New Project** →
   **Deploy from GitHub repo** and select the repository.
3. Add a database to the project: **New** → **Database** → **PostgreSQL**.
   The app uses database-backed sessions, cache, and queues, so SQLite is not
   suitable on Railway's ephemeral filesystem.
4. Configure the service variables (see [Environment variables](#environment-variables)).
5. In the app service, go to **Settings** → **Networking** → **Generate Domain**.
6. Set `APP_URL` and `GOOGLE_REDIRECT_URI` to the generated HTTPS domain, then
   redeploy so the new values take effect.

### From the Railway CLI

```bash
npm install -g @railway/cli
railway login
railway init
railway up
```

Then add the PostgreSQL service and environment variables from the Railway
dashboard as described above.

## 2. Environment variables

Add these in the app service under **Variables** → **Raw Editor**. Generate
`APP_KEY` locally with `php artisan key:generate --show` and paste the full
`base64:...` value. Replace `Postgres` in `DB_URL` with the actual database
service name if you named it differently.

```dotenv
APP_NAME="Social Manager"
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:YOUR_GENERATED_KEY
APP_URL=https://your-domain.up.railway.app

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US

LOG_CHANNEL=stderr
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_URL=${{Postgres.DATABASE_URL}}

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database

YOUTUBE_API_KEY=your-youtube-data-api-v3-key

GOOGLE_CLIENT_ID=your-google-client-id
GOOGLE_CLIENT_SECRET=your-google-client-secret
GOOGLE_REDIRECT_URI=https://your-domain.up.railway.app/auth/google/callback
```

Notes:

- `LOG_CHANNEL=stderr` makes application logs visible in Railway's deployment
  logs and `railway logs` instead of writing to the ephemeral filesystem.
- For Google sign-in, add the `GOOGLE_REDIRECT_URI` value to the **Authorized
  redirect URIs** in Google Cloud Console.
- MySQL can be used instead of PostgreSQL with `DB_CONNECTION=mysql` and
  `DB_URL=${{MySQL.DATABASE_URL}}`.

## 3. Build and release settings

Railpack automatically handles the build and start process. Leave the custom
**Build Command**, **Start Command**, and **Custom Config File** fields empty in
the service settings.

Railpack's Laravel startup script automatically runs:

- `php artisan migrate --force`
- storage linking
- Laravel optimization commands (`config:cache`, `route:cache`, `view:cache`, etc.)

Optionally set the healthcheck path to `/up` under **Settings** → **Deploy** →
**Healthcheck Path**.

If you prefer migrations to run before the new deployment receives traffic, set
a **Pre-Deploy Command** of `php artisan migrate --force` and set
`RAILPACK_SKIP_MIGRATIONS=true` so they are not run twice.

## 4. Verify the deployment

After the deployment succeeds:

1. Open the generated domain and confirm the app loads.
2. Check the health endpoint at `https://your-domain.up.railway.app/up`.
3. Check logs with `railway logs` or in the Railway dashboard.
4. Confirm migrations with `railway run php artisan migrate:status`.

## 5. Optional: queue worker and scheduler

The current app does not require a background worker, but if you add queued
jobs or scheduled tasks, create additional services from the same repository:

- **Worker**: set the start command to `php artisan queue:work --sleep=3 --tries=3`.
- **Scheduler**: set the start command to `php artisan schedule:work` or create a
  Railway cron service that runs `php artisan schedule:run`.

## Initial admin user

The default `DatabaseSeeder` creates a known test user with a default password,
so do not run `php artisan db:seed --force` in production as-is. Register or
sign in with Google on the deployed app, then promote that user to admin:

```bash
railway run php artisan tinker --execute "App\Models\User::where('email', 'you@example.com')->update(['role' => 'admin']);"
```
