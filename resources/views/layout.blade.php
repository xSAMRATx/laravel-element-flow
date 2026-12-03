<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Element Flow')</title>
<script>
// Theme: runs before the page is drawn, so there is no white flash.
// Saved choice is "light", "dark" or "system" (default). "system" follows the computer.
(function () {
    var choice = 'system';
    try { choice = localStorage.getItem('ef-theme') || 'system'; } catch (e) {}
    var dark = choice === 'dark' || (choice === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
    document.documentElement.setAttribute('data-theme-choice', choice);
})();
</script>
<style>
    /* Colours live in variables. The script above sets data-theme="light" or "dark" on <html>. */
    :root, [data-theme=light] { color-scheme:light; --bg:#f7f8fa; --card:#fff; --text:#1f2937; --muted:#6b7280; --line:#e5e7eb; --accent:#0e7490; --exact:#15803d; --scan:#a21caf; --warn:#b45309; --warnbg:#fffbeb; --code:#f3f4f6; --shadow:rgba(0,0,0,.18); }
    [data-theme=dark] { color-scheme:dark; --bg:#0f1115; --card:#171a21; --text:#e5e7eb; --muted:#9ca3af; --line:#2a2f3a; --accent:#22d3ee; --exact:#4ade80; --scan:#e879f9; --warn:#fbbf24; --warnbg:#2a2110; --code:#11141a; --shadow:rgba(0,0,0,.55); }
    /* Fallback if JavaScript is off: follow the computer's setting. */
    @media (prefers-color-scheme: dark) { html:not([data-theme]) { color-scheme:dark; --bg:#0f1115; --card:#171a21; --text:#e5e7eb; --muted:#9ca3af; --line:#2a2f3a; --accent:#22d3ee; --exact:#4ade80; --scan:#e879f9; --warn:#fbbf24; --warnbg:#2a2110; --code:#11141a; --shadow:rgba(0,0,0,.55); } }
    * { box-sizing: border-box; }
    body { margin:0; font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; background:var(--bg); color:var(--text); }
    a { color:var(--accent); text-decoration:none; } a:hover { text-decoration:underline; }
    .wrap { max-width:1100px; margin:0 auto; padding:20px 16px 60px; }
    header.top { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:18px; }
    header.top h1 { font-size:20px; margin:0; } header.top h1 span { color:var(--accent); }
    /* overflow-wrap:anywhere lets long file paths, URLs and SQL break onto the next line instead of sticking out on a phone. */
    .card { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:16px 18px; margin-bottom:14px; overflow-wrap:anywhere; }
    .muted { color:var(--muted); } .small { font-size:13px; }
    .btn { display:inline-block; border:1px solid var(--line); background:var(--card); color:var(--text); border-radius:7px; padding:5px 11px; font:inherit; font-size:13px; cursor:pointer; }
    .btn:hover { border-color:var(--accent); }
    form.inline { display:inline; margin:0; }
    code, .mono { font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; font-size:13px; }
    .tag { font-size:11px; border-radius:4px; padding:0 5px; border:1px solid; margin-left:6px; white-space:nowrap; }
    .tag.exact { color:var(--exact); } .tag.scanned { color:var(--scan); }
    .loc { font-family:ui-monospace,Menlo,Consolas,monospace; font-size:12.5px; margin-left:8px; word-break:break-all; }
    table { width:100%; border-collapse:collapse; } th, td { text-align:left; padding:8px 6px; border-bottom:1px solid var(--line); vertical-align:top; } th { font-size:12px; color:var(--muted); font-weight:600; }
    .ef-tip { position:fixed; right:16px; bottom:16px; max-width:360px; z-index:50; display:flex; gap:10px; align-items:flex-start; background:var(--card); color:var(--text); border:1px solid var(--accent); border-radius:10px; padding:10px 12px; font-size:13px; box-shadow:0 6px 24px var(--shadow); }
    .ef-tip[hidden] { display:none; }
    a:focus-visible, .btn:focus-visible, button:focus-visible, summary:focus-visible { outline:2px solid var(--accent); outline-offset:2px; border-radius:4px; }
    .theme { display:inline-flex; border:1px solid var(--line); border-radius:8px; overflow:hidden; background:var(--card); }
    .theme button { border:0; background:none; color:var(--muted); font:inherit; font-size:12px; padding:4px 10px; cursor:pointer; }
    .theme button:focus-visible { outline-color:var(--text); outline-offset:-3px; } /* visible on the coloured button, inside the box */
    .theme button + button { border-left:1px solid var(--line); }
    .theme button[aria-pressed=true] { background:var(--accent); color:var(--card); font-weight:600; }
    .ef-tip button { border:0; background:none; color:var(--muted); font-size:16px; line-height:1; cursor:pointer; padding:0 2px; }
</style>
@stack('head')
</head>
<body>
<div class="wrap">
    <header class="top">
        <h1><a href="{{ route('element-flow.index') }}" style="color:inherit">Element <span>Flow</span></a></h1>
        <div class="small muted">Alt+click any button in your app to trace it · Alt+Shift+click opens its code</div>
        <div class="theme" role="group" aria-label="Colour theme" id="ef-theme">
            <button type="button" data-choice="light">Light</button>
            <button type="button" data-choice="dark">Dark</button>
            <button type="button" data-choice="system">System</button>
        </div>
    </header>
    @yield('content')
</div>
<div id="ef-tip" class="ef-tip" role="status" hidden>
    <span>Tip: a plain click opens your editor. Ctrl+click only works in the VS Code terminal.</span>
    <button type="button" aria-label="Close tip" onclick="this.parentNode.hidden = true">&times;</button>
</div>
<script>
// Editor links (vscode://, phpstorm://, ...) on this page.
// Browsers send Ctrl/Cmd+click and middle-click to a background tab, and custom
// protocol links do nothing there. So we catch those clicks, open the link the
// normal way, and show a short tip once per browser session.
(function () {
    var editors = /^(vscode|cursor|phpstorm|idea|subl):/;

    function handle(event) {
        var link = event.target.closest && event.target.closest('a[href]');
        if (!link || !editors.test(link.getAttribute('href'))) return;
        var special = event.type === 'auxclick' ? event.button === 1 : (event.ctrlKey || event.metaKey);
        if (!special) return; // a plain click already works (and right-click keeps its menu)

        event.preventDefault();
        window.location.href = link.href;

        try {
            if (sessionStorage.getItem('ef-tip-shown')) return;
            sessionStorage.setItem('ef-tip-shown', '1');
        } catch (e) { /* storage blocked: just show the tip */ }
        document.getElementById('ef-tip').hidden = false;
    }

    document.addEventListener('click', handle);
    document.addEventListener('auxclick', handle); // middle-click
})();

// Theme switch: Light / Dark / System. The choice is saved in this browser.
(function () {
    var root = document.documentElement;
    var media = window.matchMedia('(prefers-color-scheme: dark)');
    var buttons = document.querySelectorAll('#ef-theme button');

    function apply(choice) {
        var dark = choice === 'dark' || (choice === 'system' && media.matches);
        root.setAttribute('data-theme', dark ? 'dark' : 'light');
        root.setAttribute('data-theme-choice', choice);
        buttons.forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.choice === choice)); });
    }

    buttons.forEach(function (b) {
        b.addEventListener('click', function () {
            try { localStorage.setItem('ef-theme', b.dataset.choice); } catch (e) {}
            apply(b.dataset.choice);
        });
    });

    // "System" follows the computer live when its setting changes.
    media.addEventListener('change', function () {
        if (root.getAttribute('data-theme-choice') === 'system') apply('system');
    });

    apply(root.getAttribute('data-theme-choice') || 'system');
})();
</script>
</body>
</html>
