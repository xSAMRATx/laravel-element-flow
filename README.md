# Laravel Element Flow

[![Latest version on Packagist](https://img.shields.io/packagist/v/xsamratx/laravel-element-flow.svg)](https://packagist.org/packages/xsamratx/laravel-element-flow)
[![Total downloads](https://img.shields.io/packagist/dt/xsamratx/laravel-element-flow.svg)](https://packagist.org/packages/xsamratx/laravel-element-flow)
[![License](https://img.shields.io/packagist/l/xsamratx/laravel-element-flow.svg)](LICENSE)

**Alt+click any button in your Laravel app and see its whole journey, step by step, with `file:line` for every step.**

You get the HTML element, where it is written, its CSS, the JavaScript that runs, the request it sends, and then everything Laravel does: route, middleware, controller, validation, permissions, database queries, events, jobs, mail, views and the response. Every `file:line` is a link that opens that exact line in your editor (a plain click on the web page; Ctrl+click is only for the terminal output).

It is made for **learning and understanding code**: your own old code, a new project at work, or a big codebase you just joined.

- Free, works offline, no AI and no API keys.
- **Exact** backend: recorded live while Laravel runs the request, not guessed.
- Local development only. It switches itself off in production.
- No database and no migrations. Traces are small JSON files.

![Alt+hover shows what you are about to trace](docs/alt-hover.png)

---

## Install

It's a dev-only package, so install it with `--dev`. Requires PHP 8.2+ and Laravel 11 or 12.

The package is live on [Packagist](https://packagist.org/packages/xsamratx/laravel-element-flow):

```bash
composer require --dev xsamratx/laravel-element-flow
php artisan view:clear
```

Want the newest unreleased code from GitHub instead? Tell Composer where to find it, then require the `dev-master` version:

```bash
composer config repositories.element-flow '{"type": "vcs", "url": "https://github.com/xSAMRATx/laravel-element-flow", "no-api": true}'
composer require xsamratx/laravel-element-flow:dev-master --dev
php artisan view:clear
```

The first line adds a `repositories` entry to your project's `composer.json`. `"no-api": true` makes Composer download with plain git instead of the GitHub API, so you won't hit GitHub's 60-calls-per-hour limit or get asked for a token. To go back to the Packagist release, remove the GitHub entry first: `composer config --unset repositories.element-flow`.

### Update to the latest version

```bash
composer update xsamratx/laravel-element-flow
php artisan view:clear
```

Then hard-refresh the browser (Ctrl+F5).

### Remove

```bash
composer remove xsamratx/laravel-element-flow --dev
php artisan view:clear
```

That's it. Nothing to register and no config needed. It is active when `APP_ENV=local` and `APP_DEBUG=true`.

> If you use Blade, run `php artisan view:clear` once after installing so every HTML tag gets its exact source line.

## 30-second quick start

1. Run your app as usual (`php artisan serve`, plus `npm run dev` if you use Vite).
2. Open any page. Hold **Alt** and move the mouse: the element under the mouse gets a cyan outline with a dark hint above it (easy to see on light and dark pages).
3. **Alt+click** a button, for example "Generate PDF". Your app does its normal work, and a new tab opens with the full flow.
4. **Alt+Shift+click** an element to jump straight to its source line in your editor.

All traces: `http://localhost:8000/element-flow`

The page has a **Light / Dark / System** switch at the top right. Your choice is saved in the browser; System follows your computer.

No browser? Trace a URL from the terminal:

```bash
php artisan element-flow:trace /cvs/1/pdf --user=1
```

## How to read a trace

A trace has two parts.

**1. "In short"**: a few plain sentences, like a colleague explaining it to you.

**2. The numbered steps**, in the order things happen:

| Section | What it shows |
|---|---|
| You clicked | The element: tag, id, classes, text, the page it was on |
| Where this element is in your code | The Blade / Vue / JSX / HTML file and line |
| How it is styled (CSS) | Every CSS rule in your files that uses its id or classes |
| JavaScript that runs on click | The click handler, the functions it calls, and the line that calls the server (`fetch`, `axios`, `$.ajax`, Inertia, `$fetch`...) |
| Request N | What the browser sent → route (and where it is defined) → global middleware → route middleware → FormRequest rules → controller (with its code) → **everything that happened inside, in order** → your PHP classes that took part → error (if any) → the response |

Each step has a tag:

- `[exact]`: recorded live by Laravel. 100% correct.
- `[scanned]`: found by searching your files for the id, classes and text. Usually right, but a best guess.

On the web page, click **show code** to read the real code of a step without leaving the page. In the terminal, add `--code`.

## Example output

Real output from a Laravel 12 + React app, after Alt+clicking the "PDF" button (shortened):

```text
Element Flow · the button "PDF"  (20261201-055534-l57d)

In short
  • You clicked the button "PDF" on /cv/1.
  • The click is handled by the JavaScript function download() in resources/js/components/BuilderToolbar.tsx:39 (found by scanning).
  • The browser sent GET /api/cvs/1/export. Laravel matched the route /api/cvs/{cv}/export and ran CvController@export (app/Http/Controllers/Api/CvController.php:90) after 2 middleware.
  • On the way it checked 1 permission(s) (all allowed), ran 4 database queries (1.7 ms), changed 1 record and rendered the views documents.cv.ats, documents.partials.cv-section, documents.partials.layout.
  • It answered 200 OK with a PDF file download (90.9 KB) in 224.8 ms.

2. Where this element is in your code
   2.1 Probably written here (matched text "PDF") [scanned]  resources/js/components/BuilderToolbar.tsx:90

4. JavaScript that runs on click
   4.1 Function download() (onClick in resources/js/components/BuilderToolbar.tsx:90) [scanned]  resources/js/components/BuilderToolbar.tsx:39
      4.1.1 Function onExport() (called by download) [scanned]  resources/js/components/BuilderToolbar.tsx:28

5. Request: GET /api/cvs/1/export  Recorded live by Laravel: exact
   5.2 Route matched: GET /api/cvs/{cv}/export with cv=1 [scanned]  routes/api.php:28
   5.3 Global middleware (8) runs for every request [exact]
        ValidatePathEncoding → InvokeDeferredCallbacks → TrustProxies → HandleCors → ...
   5.4 Route middleware (2) runs, in this order [exact]
      5.4.1 Authenticate:sanctum (Illuminate\Auth\Middleware\Authenticate) [exact]
      5.4.2 SubstituteBindings (Illuminate\Routing\Middleware\SubstituteBindings) [exact]
   5.5 Controller: CvController@export (App\Http\Controllers\Api\CvController) [exact]  app/Http/Controllers/Api/CvController.php:90
   5.6 What happened inside, in order (11 steps) [exact]
      5.6.5 Database query (0.1 ms): select * from "cvs" where "id" = 1 limit 1 · at 25.5 ms [exact]
      5.6.6 Permission check "view" on Cv → allowed by OwnerPolicy@view · at 26.5 ms [exact]  app/Policies/OwnerPolicy.php:15
         5.6.6.1 Triggered by: CvController@export (line 92)  app/Http/Controllers/Api/CvController.php:92
      5.6.7 View rendered: documents.cv.ats (data: $title, $content, ...) · at 71 ms [exact]  resources/views/documents/cv/ats.blade.php:1
         5.6.7.1 Triggered by: CvController@export (line 95) → CvExporter@export (line 25) → CvExporter@html (line 35)
   5.7 Your PHP code that took part (outer → inner) [exact]
      5.7.1 CvController@export  app/Http/Controllers/Api/CvController.php:92
      5.7.2 CvExporter@export    app/Services/Documents/CvExporter.php:25
      5.7.3 CvExporter@html      app/Services/Documents/CvExporter.php:35
   5.8 Laravel answers 200 OK with a PDF file download, 90.9 KB, in 224.8 ms (memory 38 MB) [exact]
```

The same trace in the browser:

![The trace page](docs/trace-page.png)

When something is worth a look, a **"Worth a look"** box appears on top, for example:

```text
! Possible N+1: the same query ran 4 times from one line. A relationship is probably loaded inside a loop.
  Fix: load it once before the loop, for example ->with('experiences').  app/Http/Controllers/CvController.php:16
      select * from "experiences" where "cv_id" = ?
```

Errors point at the real line, even inside Blade views (`resources/views/cv/section.blade.php:35`, not the compiled file in `storage/`).

## Commands

| Command | What it does |
|---|---|
| `php artisan element-flow:trace /url` | Run one request and print its full flow. Options: `--method=POST`, `--data=title=Test` (repeatable), `--user=1` (log in as user 1 first), `--json`, `--code`, `--yes` |
| `php artisan element-flow:list` | All saved traces, newest first |
| `php artisan element-flow:show {id}` | One trace as a tree (`--code` prints the code too) |
| `php artisan element-flow:last` | The newest trace |
| `php artisan element-flow:pin {id}` | Keep a trace forever (`--unpin` to undo) |
| `php artisan element-flow:clear` | Delete traces (pinned ones stay; `--all` removes them too) |

Paths are printed as `app/Http/Controllers/CvController.php:90`, so in the VS Code terminal you can **Ctrl+click** them. On the `/element-flow` web page use a **plain click**: browsers send Ctrl+click to a background tab, where editor links do nothing, so the page opens the link anyway and shows a short tip.

## What is recorded

Only requests that come from an Alt+click (or `element-flow:trace`). Normal requests are never recorded.

- Route: URI, name, parameters, and where it is defined in `routes/*.php`
- Global and route middleware, in order, with file:line
- Controller method with file:line and its code (closures too)
- FormRequest class and its `rules()`; validation errors
- Policies and gates: ability, allowed or denied, and the policy method
- Database queries: SQL with values filled in, time, and **which line of your code ran it**
- N+1, duplicate and slow query warnings (with a suggested `->with('...')`)
- Model created / updated / deleted / restored
- Your own events and their listeners, queued jobs, mail, notifications
- Cache hits, misses and writes, outgoing HTTP calls, log messages
- Every view rendered, its file and the data it received
- The response: status, type (HTML page, JSON, PDF download, redirect...), size, time, memory
- Exceptions with the exact line and the path through your code

Passwords and tokens are hidden in traces: form fields, secret-looking field names (`new_password`, `access_token`, `otp`, ...) and secret values in URL query strings (see `hide_fields` in the config).

## Separate frontend (Nuxt, Vue CLI, React SPA on another port)

Add the script to your frontend in **development only**, pointing at your Laravel app:

```html
<script src="http://localhost:8000/element-flow/client.js" defer></script>
```

For Nuxt, for example in `nuxt.config`, add it to the head only when `process.env.NODE_ENV === 'development'`.

Then tell Laravel where the frontend code is, so it can find templates, CSS and handlers (comma separated, absolute paths):

```dotenv
ELEMENT_FLOW_EXTRA_PATHS=/home/me/www/travel-web/components,/home/me/www/travel-web/pages,/home/me/www/travel-web/assets
```

Your API must allow the `X-Element-Flow` header. Laravel's default CORS config (`allowed_headers => ['*']`) already does.

## Exact lines for Vue and React (optional Vite plugin)

Blade gets exact lines automatically. For `.vue`, `.jsx` and `.tsx` files you can add the small Vite plugin. It only runs in `npm run dev`, never in `npm run build`:

```js
// vite.config.js
import elementFlow from './vendor/xsamratx/laravel-element-flow/resources/js/vite-plugin.js';

export default defineConfig({
    plugins: [
        elementFlow(), // before vue() / react()
        laravel({ input: ['resources/js/app.js'], refresh: true }),
        vue(),
    ],
});
```

Now "Where this element is in your code" says `[exact]` for every element, and Alt+Shift+click opens the right line.

## Config

Everything works without config. If you want to change something, use `.env`:

```dotenv
ELEMENT_FLOW_EDITOR=vscode          # vscode, cursor, phpstorm, idea, sublime
ELEMENT_FLOW_LOCAL_PATH=            # Docker/WSL: your project path on the host, e.g. D:/SAMRAT/PROJECTS/bio-vault
ELEMENT_FLOW_EXTRA_PATHS=           # extra folders to scan (separate frontend repos)
ELEMENT_FLOW_KEEP=50                # how many traces to keep (pinned ones are extra)
ELEMENT_FLOW_WINDOW_MS=1500         # requests sent this long after the click belong to the trace
ELEMENT_FLOW_ANNOTATE_BLADE=true    # add data-ef-src="file:line" to Blade HTML tags
ELEMENT_FLOW_INJECT=true            # add the Alt+click script to HTML pages automatically
ELEMENT_FLOW_ENABLED=               # empty = auto (local + debug). false = off. Never on in production.
```

Or publish the config file: `php artisan vendor:publish --tag=element-flow-config`

## How it works (short)

1. A tiny script (plain JavaScript, no build step) is added to your HTML pages. On Alt+click it saves what you clicked and adds an `X-Element-Flow` header to the requests the page sends right after the click (fetch, axios/XHR, form submit, link).
2. A middleware sees the header and turns on a recorder. Laravel's own events (route matched, query executed, view rendered, gate checked...) are written down in order, each with the line of **your** code that caused it (from the PHP backtrace).
3. The source scanner searches your files for the element's id, classes and text to find the template, CSS and JavaScript.
4. Everything is saved as JSON in `storage/element-flow/` and shown as a tree.

Editor links look like `vscode://file/D:/SAMRAT/PROJECTS/app/routes/web.php:12` on Windows and `vscode://file/home/samrat/www/app/routes/web.php:12` on Linux. They are built from where the project is on that computer, so the same install works on both without any setting.

## Limits (honest list)

- **Frontend parts are best-effort.** Template, CSS and JavaScript are found by searching text. Dynamic class names, generated ids or very generic text ("Save") can match more than one place; you'll see up to 5 candidates, best first. Use the Vite plugin (or Blade) to get exact element lines.
- The click handler chain follows named functions up to 2 levels deep. Handlers in minified or `node_modules` files are not followed.
- Inline `$request->validate([...])` rules are not listed (FormRequest rules are). Validation **errors** are always shown.
- Requests sent more than 1.5 s after the click are not included (raise `ELEMENT_FLOW_WINDOW_MS` for slow pages). Requests the page was already repeating before the click (sent 2+ times in the 5 s before it, like polling or auto-preview) are skipped on purpose.
- Global middleware and framework classes are shown but not explained line by line; the focus is your own code.
- Blade annotation also adds `data-ef-src` attributes in HTML emails and PDFs rendered locally. It's harmless, and you can turn it off with `ELEMENT_FLOW_ANNOTATE_BLADE=false`.
- Nuxt 2 / webpack builds don't get exact lines (no Vite), but the scanner and the backend recorder work the same.
- Needs PHP 8.2+ and Laravel 11 or 12.

## Compared with similar packages

There are good tools around, and Element Flow borrows ideas from them:

- **Laravel Telescope / Debugbar / Clockwork**: show requests, queries and more for every request. Element Flow records only the request you clicked, and puts it in execution order as a tree with your code lines.
- **[Request Atlas](https://packagist.org/packages/request-atlas/laravel)**: a runtime tree of a request with IDE links. Element Flow adds the browser side: the clicked element, its CSS and its JavaScript.
- **[LocatorJS](https://www.locatorjs.com/)**: Alt+click a component to open its source. The Alt+click idea comes from there. Element Flow follows the click all the way into Laravel.
- **AI "explain this element" tools**: need an API key and give an approximate answer. Element Flow is free, offline and exact on the backend.

## Tests

```bash
composer install
vendor/bin/phpunit
```

## License

MIT. Made by [MD. ABDUL AZIZ SAMRAT](https://xsamratx.github.io/).

## Maintainer

Release checklist for new versions (tagging, Packagist): [docs/PUBLISH.md](docs/PUBLISH.md).
