# Changelog

## Unreleased

- Light / Dark / System switch on the web screens, saved in the browser, no flash on load. System follows your computer live.
- Ctrl/Cmd+click or middle-click on an editor link opens it anyway and shows a one-time "plain click" tip.

## v0.1.0 (first release)

- Alt+click any element: what it is, where it is written, its CSS rules, the JavaScript that runs, and every Laravel request it causes.
- Exact backend recording: route (+ where it is defined), middleware, controller with code, FormRequest rules, policies/gates, queries with caller file:line, model changes, events, jobs, mail, notifications, cache, HTTP client calls, logs, views, response and errors.
- Plain-English summary on top, N+1 / duplicate / slow query warnings with a suggested `->with()`.
- Web screen `/element-flow` with editor links (VS Code, Cursor, PhpStorm, IntelliJ, Sublime).
- Artisan: `element-flow:trace`, `element-flow:list`, `element-flow:show`, `element-flow:last`, `element-flow:pin`, `element-flow:clear`.
- Exact element lines for Blade (automatic) and Vue/JSX/TSX (optional Vite plugin).
- JSON file storage, last 50 kept, pin to keep forever. Local development only.
