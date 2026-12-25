# Changelog

## Unreleased

- Secret-looking fields (`new_password`, `access_token`, `otp`, ...) and secret values in URL query strings are now hidden in traces, not only the exact `hide_fields` names. Outgoing HTTP client URLs are masked the same way.
- Only real trace folders are listed, pruned or cleared. A wrong `ELEMENT_FLOW_STORAGE` path can no longer delete other folders that happen to sit there.
- A request that throws is still traced (status 500 + the exception), and the recorder is always closed afterwards.
- A quote in a Blade view path can no longer break the `data-ef-src` attribute.

## v0.1.0 (first release)


- Alt+click any element: what it is, where it is written, its CSS rules, the JavaScript that runs, and every Laravel request it causes.
- Exact backend recording: route (+ where it is defined), middleware, controller with code, FormRequest rules, policies/gates, queries with caller file:line, model changes, events, jobs, mail, notifications, cache, HTTP client calls, logs, views, response and errors.
- Plain-English summary on top, N+1 / duplicate / slow query warnings with a suggested `->with()`.
- Web screen `/element-flow` with editor links (VS Code, Cursor, PhpStorm, IntelliJ, Sublime).
- Artisan: `element-flow:trace`, `element-flow:list`, `element-flow:show`, `element-flow:last`, `element-flow:pin`, `element-flow:clear`.
- Exact element lines for Blade (automatic) and Vue/JSX/TSX (optional Vite plugin).
- JSON file storage, last 50 kept, pin to keep forever. Local development only.


- Light / Dark / System switch on the web screens, saved in the browser, no flash on load. System follows your computer live.
- Ctrl/Cmd+click or middle-click on an editor link opens it anyway and shows a one-time "plain click" tip.
- Cleaner editor links: `vscode://file/D:/...` on Windows (the drive colon is no longer encoded as `%3A`) and one slash on Linux. Spaces, `#` and `&` in paths are encoded. Same in the Alt+Shift+click script.
- The Alt+click outline and hint are readable on light and dark pages, and the hint stays on screen near the right edge.
- Fix: a click that sends a request the page had sent once just before (a "Reload" or "Load more" button) is traced again. Only requests repeated 2+ times before the click count as background polling.
- Long file paths, URLs and SQL wrap inside the cards on phone screens; the history table can't push the page sideways.
- `/element-flow/locate` only answers pages on this computer (localhost, 127.0.0.1, *.test, *.localhost), so other websites can't read your file paths.
- Routes that merely start with the screen name (like `/element-flowers`) are traced normally.
- Clicks that never reach Laravel also count towards the 50-trace limit.
