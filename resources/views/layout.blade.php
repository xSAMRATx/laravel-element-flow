<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Element Flow')</title>
<style>
    :root { --bg:#f7f8fa; --card:#fff; --text:#1f2937; --muted:#6b7280; --line:#e5e7eb; --accent:#0e7490; --exact:#15803d; --scan:#a21caf; --warn:#b45309; --warnbg:#fffbeb; --code:#f3f4f6; }
    @media (prefers-color-scheme: dark) { :root { --bg:#0f1115; --card:#171a21; --text:#e5e7eb; --muted:#9ca3af; --line:#2a2f3a; --accent:#22d3ee; --exact:#4ade80; --scan:#e879f9; --warn:#fbbf24; --warnbg:#2a2110; --code:#11141a; } }
    * { box-sizing: border-box; }
    body { margin:0; font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; background:var(--bg); color:var(--text); }
    a { color:var(--accent); text-decoration:none; } a:hover { text-decoration:underline; }
    .wrap { max-width:1100px; margin:0 auto; padding:20px 16px 60px; }
    header.top { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:18px; }
    header.top h1 { font-size:20px; margin:0; } header.top h1 span { color:var(--accent); }
    .card { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:16px 18px; margin-bottom:14px; }
    .muted { color:var(--muted); } .small { font-size:13px; }
    .btn { display:inline-block; border:1px solid var(--line); background:var(--card); color:var(--text); border-radius:7px; padding:5px 11px; font:inherit; font-size:13px; cursor:pointer; }
    .btn:hover { border-color:var(--accent); }
    form.inline { display:inline; margin:0; }
    code, .mono { font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; font-size:13px; }
    .tag { font-size:11px; border-radius:4px; padding:0 5px; border:1px solid; margin-left:6px; white-space:nowrap; }
    .tag.exact { color:var(--exact); } .tag.scanned { color:var(--scan); }
    .loc { font-family:ui-monospace,Menlo,Consolas,monospace; font-size:12.5px; margin-left:8px; word-break:break-all; }
    table { width:100%; border-collapse:collapse; } th, td { text-align:left; padding:8px 6px; border-bottom:1px solid var(--line); vertical-align:top; } th { font-size:12px; color:var(--muted); font-weight:600; }
    .ef-tip { position:fixed; right:16px; bottom:16px; max-width:360px; z-index:50; display:flex; gap:10px; align-items:flex-start; background:var(--card); color:var(--text); border:1px solid var(--accent); border-radius:10px; padding:10px 12px; font-size:13px; box-shadow:0 6px 24px rgba(0,0,0,.18); }
    .ef-tip[hidden] { display:none; }
    .ef-tip button { border:0; background:none; color:var(--muted); font-size:16px; line-height:1; cursor:pointer; padding:0 2px; }
</style>
@stack('head')
</head>
<body>
<div class="wrap">
    <header class="top">
        <h1><a href="{{ route('element-flow.index') }}" style="color:inherit">Element <span>Flow</span></a></h1>
        <div class="small muted">Alt+click any button in your app to trace it · Alt+Shift+click opens its code</div>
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
        var special = event.ctrlKey || event.metaKey || event.button === 1;
        if (!special) return; // a plain click already works

        event.preventDefault();
        window.location.href = link.href;

        if (sessionStorage.getItem('ef-tip-shown')) return;
        sessionStorage.setItem('ef-tip-shown', '1');
        document.getElementById('ef-tip').hidden = false;
    }

    document.addEventListener('click', handle);
    document.addEventListener('auxclick', handle); // middle-click
})();
</script>
</body>
</html>
