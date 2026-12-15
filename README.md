# Superblog

A Laravel app for running many magazine websites from one admin (Pressverket). Each magazine has its own domain and gets articles from RSS feeds, rewritten by AI, or written by staff.

Product rules and decisions are in [`docs/architecture.md`](docs/architecture.md). Staff who write and publish have a Swedish manual in [`docs/redaktorsmanual.md`](docs/redaktorsmanual.md).

## Requirements

- Git
- Docker Desktop (running)
- [DDEV](https://ddev.com/get-started/)

DDEV provides PHP 8.5, Composer 2, Node.js 24, MySQL 8.4 and Redis 7.4 (cache). Run PHP, Composer and npm through DDEV.

## Set up a local copy

```sh
git clone <repository-url> superblog
cd superblog
ddev start
ddev composer install
ddev npm ci
ddev artisan key:generate
ddev artisan migrate
ddev artisan db:seed --class='Database\Seeders\TemplateSeeder'
ddev artisan superblog:create-super-admin
ddev npm run build
ddev launch
```

- `ddev start` writes the database settings into your local `.env`. Never commit `.env`.
- `TemplateSeeder` adds the magazine templates. It is safe to run again.
- `superblog:create-super-admin` asks for your name, email and password and creates an approved admin.
- Never run `migrate:fresh` or delete the DDEV database: it destroys data.

## Configuration (`.env`)

Copy the keys you need from `.env.example` into `.env`. Real keys never go into Git.

| Keys | What for |
|---|---|
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Login. The redirect is `https://<your-host>/auth/google/callback`. |
| `ARTICLE_REWRITE_PROVIDER` and that provider's `*_API_KEY` / `*_ARTICLE_MODEL` | AI text: `openai`, `anthropic` or `gemini`. |
| `ARTICLE_IMAGE_PROVIDER`, `*_IMAGE_MODEL` | AI images: `openai` or `gemini`. |
| `PEXELS_API_KEY`, `PIXABAY_API_KEY` | Free photos, tried before an AI image. Optional. |
| `CENTRAL_HOST` | Host of the admin. Empty means the host of `APP_URL`. |
| `ARTICLE_MEDIA_DRIVER` | `s3` keeps article images in a private S3 bucket (`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`). Default `local`. |
| `CACHE_STORE` | `redis` (DDEV sets `REDIS_HOST=redis`; on Forge use `127.0.0.1`). `database` also works, only slower. |

The publisher shown on every magazine (name, email, org. number) is set in `config/publisher.php`.

## Login and accounts

Login is Google only. The first Google login creates a pending account. An admin approves it under **Personal** and assigns magazines there.

An existing account is linked to Google with a CLI command. Sign in with Google once; the page shows the verified email and Google ID. Then run, with the user's database ID:

```sh
ddev artisan superblog:map-google-identity <user-id> '<google-id>'
```

Add `--admin-account` when the account is an admin. `superblog:make-super-admin <email>` approves an existing account and makes it an admin.

## Daily use

DDEV also runs the queue worker (AI rewrites, images, RSS jobs) and the scheduler (automatic RSS fetching). After changing `.env` or job code, restart the worker:

```sh
ddev exec php artisan queue:restart
```

Magazine domains do not resolve locally. Open a magazine at `https://<ddev-host>/superblogs/<magazine-domain>`, for example `/superblogs/rutor.se`.

```sh
ddev exec php artisan test --compact     # tests (SQLite in memory)
ddev exec vendor/bin/pint --dirty        # code style
ddev npm run build                       # frontend assets
ddev stop                                # stop; the database is kept
```

## Add a new AI provider

The AI sits behind three interfaces in `app/Contracts`. A new service is one class in `app/Services` plus configuration; nothing else in the pipeline changes. Copy the closest existing adapter.

| Service | Interface | Switched by |
|---|---|---|
| Article text | `ArticleRewriteProvider` | `ARTICLE_REWRITE_PROVIDER` |
| AI image | `ArticleImageProvider` | `ARTICLE_IMAGE_PROVIDER` |
| Free photos | `StockPhotoProvider` | all services with a key, in order |

**Text provider**

1. Create `app/Services/{Name}ArticleRewriteProvider.php`. Use `App\Support\ArticleRewriteContract`: send `instructions()` as the prompt, ask for `schema()` as structured output, and return `normalize($answer)`. Never build the article yourself.
2. Errors: missing key → `ArticleRewriteServiceUnavailableException::notConfigured()`; failed response → `ArticleRewriteServiceUnavailableException::fromResponse($response) ?? new ArticleRewriteException(...)`; anything else → `ArticleRewriteException`. Never log keys or article text.
3. Add `article_rewriter.providers.{name}` (`api_key`, `model`, `timeout`) in `config/services.php` and the keys in `.env.example`.
4. Register it in two places: the `ArticleRewriteProvider` match in `app/Providers/AppServiceProvider.php`, and `PROVIDER_SETTINGS` in `app/Support/ArticleRewriteTimeoutConfiguration.php`. The timeout must be under 75 seconds.
5. Test with `Http::fake()` in `tests/Feature/Admin/ArticleRewriteProviderAdaptersTest.php`. Tests never call a real API.
6. Set `ARTICLE_REWRITE_PROVIDER={name}` and restart the queue worker.

**Image provider:** implement `generate(string $prompt): string`, returning the image bytes. Throw the ready-made `ArticleImageException` messages (`notConfigured`, `unavailable`, `modelMissing`, `declined`, `failed`). Add `article_images.providers.{name}` in `config/services.php` (timeout about 55 seconds) and the `ArticleImageProvider` match in `AppServiceProvider`.

**Photo service:** implement `name()` and `search()`, and return an empty array instead of throwing. Add the class to the `StockPhotoService` list in `AppServiceProvider`, its image host to `DOWNLOAD_HOSTS` in `app/Services/StockPhotoService.php`, and its name to `Media::PHOTO_SOURCES`.

## Images in S3

Article images live on the `article_media` disk: local files by default, or a private S3 bucket with `ARTICLE_MEDIA_DRIVER=s3`. They are always served through the app, which checks that the article is published, so the bucket must block all public access.

Moving an existing server to S3:

1. Create a private bucket and an IAM user that can read, write and delete in it. Set the `AWS_` lines and `ARTICLE_MEDIA_DRIVER=s3`.
2. `php artisan config:clear`, then `php artisan superblog:copy-article-media-to-s3 --dry-run` to see what would be copied.
3. `php artisan superblog:copy-article-media-to-s3`. It copies with the same paths, skips files already there and never deletes local files, so it is safe to run again.
4. Check images in the admin and on a magazine. Restart the queue worker. Only then remove `storage/app/article-media` yourself.

Images uploaded between switching the setting and running the copy go straight to S3; run the copy right after switching.

## Front page cache

A published magazine's front page is cached as finished HTML (`App\Support\FrontPageCache`) for up to 10 minutes. Saving an article, the magazine, an image, a feed or a template clears that magazine's cache, so publishing shows at once. A new build or a new day also gives fresh pages. To clear everything by hand: `ddev artisan cache:clear`.

## Deploying new templates

New templates reach production through a migration, so the normal `migrate --force` in the Forge deploy is enough. The migration only adds missing templates and stops if a template with the same name already exists.

## Troubleshooting

- **DDEV cannot reach Docker:** start Docker Desktop, then `ddev start`.
- **Site does not open:** `ddev describe` shows the URL and service status.
- **AI or images do nothing:** check the keys in `.env`, restart the queue worker, and look under **Varningar** in the admin.
- **`TemplateSeeder` stops on templates without a key:** an old local database; run `ddev artisan superblog:adopt-initial-template <id>` for the original template first.
