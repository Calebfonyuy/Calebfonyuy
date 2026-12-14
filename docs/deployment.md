# Portfolio site: deployment and editing

The site is plain PHP. Each page is generated from the JSON files in `site/data/` when it's requested, so:

- there is **no build step**;
- edits to the JSON files take effect **immediately**, including edits made directly on the host;
- every page is full HTML, readable by search engines, scrapers and AI agents without JavaScript.

Requirements on the host: PHP ≥ 7.4, Apache with `.htaccess` and `mod_rewrite` (standard on shared hosting).

## Folder layout

```
site/                     ← upload the CONTENTS of this folder into public_html/
├── .htaccess             routing + blocks direct access to app/, data/, private/, vendor/
├── index.php             single entry point
├── favicon.ico, site.webmanifest
├── assets/               css, js, images (served directly by Apache)
├── app/                  PHP code and templates          (blocked from the web)
├── data/                 ✏️  the editable JSON content     (blocked from the web; published via /api/*.json)
├── private/              .env, logs, caches              (blocked from the web)
└── vendor/               PHPMailer (from composer)       (blocked from the web)
```

`app/`, `data/` and `private/` each also contain their own `.htaccess` with `Require all denied`. That keeps them blocked even if the main rewrite rules stop working.

## First deployment

1. **Install PHPMailer locally:**
   ```sh
   cd site && composer install --no-dev
   ```

   This creates `site/vendor/`, which must be uploaded.
2. **Create `site/private/.env`** from `site/private/.env.example`:
   - Fill in the SMTP settings (`MAIL_HOST` etc.). If you leave `MAIL_HOST` empty, the host's built-in `mail()` is used instead.
   - Set `MAIL_FROM_ADDRESS`. Use an address on your own domain, otherwise messages are likely to land in spam.
   - To enable `/stats`, set `STATS_USER` and `STATS_PASSWORD_HASH`. Generate the hash with:
     ```sh
     php -r 'echo password_hash("choose-a-password", PASSWORD_DEFAULT), "\n";'
     ```

     Paste it inside **single quotes**.
3. **Check the data:**
   ```sh
   php tools/validate.php && php tests/run.php
   ```
4. **Upload over FTP:** upload everything inside `site/` (including the hidden `.htaccess` files and `vendor/`) into `public_html/`. Most FTP clients hide dotfiles by default; turn on "show hidden files" in FileZilla (Server → Force showing hidden files).
5. **Make sure PHP can write to `private/`.** On most shared hosts PHP runs as your own user, so nothing is needed. If logs don't appear, set `private/` to 755 (or 775).
6. **Check the live site:**
   - These must return **403**:
     - `https://<domain>/private/.env`
     - `https://<domain>/data/profile.json`
     - `https://<domain>/vendor/autoload.php`
   - These must return **200**: `https://<domain>/`, `/teaching.md`, `/llms.txt`, `/cv.json`, `/api/index.json`.
   - Send yourself a message through `/contact`.
   - Open `/stats`, log in, and check that your visits appear.

## Later uploads

> ⚠️ **Don't overwrite `data/` or `private/` on the host** if you've edited the JSON there.
> Either download `data/` from the host first (then run `php tools/validate.php`), or skip both folders in the upload.

After code changes, upload `app/`, `assets/`, `index.php` and `.htaccess`. Upload `vendor/` only when `composer.json` changes.

## Editing content

Each page reads one file in `data/`:

| Page                    | File                   | Notes                                                                                                                                         |
| ----------------------- | ---------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| Home, Contact           | `profile.json`       | name, title, affiliation, location, email, photo, summary (used as the meta description and in `llms.txt`), bio, socials                    |
| Teaching                | `teaching.json`      | `title`, `institution`, `location`, `date`, `description`                                                                           |
| Publications            | `publications.json`  | `title`, `authors` (list), `venue`, `year`, `url`, optional `abstract`                                                            |
| Presentations           | `presentations.json` | `title`, `event`, `location`, `date`, `url`, `description`                                                                        |
| Education               | `education.json`     | `degree`, `institution`, `location`, `start`, `end`                                                                                 |
| Professional Experience | `experience.json`    | `title`, `organization`, `location`, `employment_type`, `start`, `end`, `description`, `details` (list of `{label, value}`) |
| Technical Skills        | `skills.json`        | `skills` (`name`, `level` 1–5) and `certifications` (`name`, `issuer`, `description`, `url`)                                 |
| Service                 | `service.json`       | `title`, `role`, `location`, `url`, `start`/`end` or `date`                                                                     |
| Projects                | `projects.json`      | `name`, `start`, `end`, `technologies` (list), `description`, `tasks` (list), optional `url`                                    |
| Photography             | `gallery.json`       | `url`, `title`, `alt` (describes the photo for screen readers), optional `caption`                                                    |

**Rules:**

- **Order:** entries appear in the order they're written in the file (newest first by convention).
- **Dates:** `YYYY`, `YYYY-MM` or `YYYY-MM-DD`. Use `"end": "present"` for something ongoing. To show free text instead, add `"date_text": "Spring 2025"`.
- **Email:** the email in `profile.json` is always shown in the obfuscated form `name (at) domain (dot) com` on pages and in the API.
- **Mistakes:** if a JSON file has a syntax error, the site keeps serving the **last version that worked** and shows the error at the top of `/stats`. The site never goes blank. To check a file before saving, paste it into any JSON validator, or run `php tools/validate.php`.

## Outputs for agents and scrapers

| URL                                       | What                                                                                                   |
| ----------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| `/<page>`                               | Full HTML with schema.org JSON-LD (`Person`, `ScholarlyArticle`, `ImageGallery`)                 |
| `/<page>.md`, `/index.md`             | Markdown version of each page. Sending `Accept: text/markdown` to `/<page>` also returns Markdown. |
| `/llms.txt`, `/llms-full.txt`         | Guide for language models / the whole CV in one Markdown file                                          |
| `/cv.json`                              | Full CV in [JSON Resume](https://jsonresume.org) format                                                 |
| `/api/index.json`, `/api/<name>.json` | Raw data. The old API paths (`/api/experience` etc.) still work. CORS is open.                       |
| `/sitemap.xml`, `/robots.txt`         | Everything allowed, except `/stats`                                                                  |

## Access logging

**What goes through the logger:** every request handled by `index.php` (pages, Markdown, JSON, txt, 404s). Static assets bypass it. Each request is written as one JSON line to `private/logs/access-YYYY-MM.jsonl`:

```json
{"ts":"2026-12-14T10:22:01Z","method":"GET","path":"/publications","status":200,"bytes":8123,"kind":"html",
 "ref":"https://www.google.com/","ua":"Mozilla/5.0 …","class":"human","bot":null,"ip":"203.0.113.0","visitor":"a3f9c1…","lang":"fr-FR"}
```

**Fields:**

- `class` is one of:

  | Class          | Meaning                                                             |
  | -------------- | ------------------------------------------------------------------- |
  | `human`      | A normal browser                                                    |
  | `ai-agent`   | Live fetch on behalf of a user (ChatGPT-User, Claude-User, …)      |
  | `ai-crawler` | AI training or index crawler (GPTBot, ClaudeBot, PerplexityBot, …) |
  | `search-bot` | Search engine crawler                                               |
  | `social`     | Link preview fetcher                                                |
  | `seo-bot`    | SEO crawler                                                         |
  | `monitor`    | Uptime monitor                                                      |
  | `tool`       | curl, python-requests, …                                           |
  | `other-bot`  | Something that looks like a bot but isn't on the list               |
  | `unknown`    | Anything else                                                       |

  The rules live in `app/lib/ClientClassifier.php`. Add new bots there.
- `event` is added for contact form submissions: `contact:sent`, `contact:invalid`, `contact:rate-limited`, `contact:spam-honeypot`, ….

**Privacy (GDPR / CNIL):**

- No cookies are set.
- Raw IP addresses are never stored. `ip` keeps only the network part (IPv4 /24, e.g. `203.0.113.0`; IPv6 /48), enough to see the network or ISP but not the individual device. `visitor` is a hash of the full IP and user agent with a salt that is replaced, and the old one deleted, every day. Visitors can be counted per day but not followed across days.
- Referrers are stored without their query string.
- Logs are deleted after `LOG_RETENTION_MONTHS` (default 12).

Housekeeping runs automatically once a day, triggered by the first request; no cron job is needed.

**Viewing:**

- `/stats` (Basic auth) shows, per month:
  - totals by client type;
  - a per-day table;
  - top pages, bots and agents;
  - Markdown/JSON fetches;
  - referrers, contact form outcomes, languages and 404s;
  - any data-file problems.
- Add `?format=json` for raw numbers.
- You can also download the `.jsonl` files over FTP and analyse them with any tool (e.g. `jq`, pandas, DuckDB).

## Local development

```sh
cd site && php -S localhost:8080 index.php   # then open http://localhost:8080
php tests/run.php                             # 18 checks: rendering, formats, routing, contact, stats, logging
php tools/validate.php                        # data files only
```

## Retiring the old API subdomain

Once the new site is live, replace everything on `calebapi.suuynyuy.com` with a single `.htaccess`. Delete the old PHP files and **its `.env`**.

```apache
RewriteEngine On
RewriteRule ^api/send-email$ https://calebfonyuy.suuynyuy.com/contact [R=301,L]
RewriteRule ^api/(.+)$ https://calebfonyuy.suuynyuy.com/api/$1.json [R=301,L]
RewriteRule ^ https://calebfonyuy.suuynyuy.com/ [R=301,L]
```

The old Vue app and PHP API are kept in `legacy/` for reference and can be deleted after the switch.
