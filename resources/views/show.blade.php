@extends('element-flow::layout')

@section('title', $report['title'].' · Element Flow')

@push('head')
<style>
    .summary li { margin:4px 0; }
    .warn { background:var(--warnbg); border-color:var(--warn); } .warn li { margin:6px 0; }
    .warn pre { margin:4px 0 0; white-space:pre-wrap; overflow-wrap:anywhere; }
    h2 { font-size:16px; margin:0 0 8px; } h2 .num { color:var(--accent); margin-right:6px; }
    ul.steps { list-style:none; margin:0; padding-left:18px; border-left:1px dashed var(--line); }
    .card > ul.steps { padding-left:4px; border-left:0; }
    .step { margin:5px 0; } .step .row { display:grid; grid-template-columns:auto 1fr; gap:8px; align-items:baseline; }
    .step .n { color:var(--muted); font-size:12px; white-space:nowrap; }
    .step .body { min-width:0; overflow-wrap:anywhere; } .step .loc { margin-left:6px; }
    details.more { margin:2px 0 0 34px; } details.more summary, details.code summary { cursor:pointer; }
    details.code pre { background:var(--code); border:1px solid var(--line); border-radius:7px; padding:8px 10px; overflow:auto; font-size:12.5px; margin:4px 0 6px 34px; }
    .ln { color:var(--muted); user-select:none; }
    .help summary { cursor:pointer; }
</style>
@if ($report['waiting'])
    <meta http-equiv="refresh" content="1">
@endif
@endpush

@section('content')
<div class="card" style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap">
    <div>
        <div style="font-size:18px;font-weight:600">{{ $report['title'] }}</div>
        <div class="mono small muted">{{ $trace['id'] }} @if ($trace['pinned']) · 📌 pinned @endif</div>
    </div>
    <div>
        <form class="inline" method="POST" action="{{ route('element-flow.pin', $trace['id']) }}">@csrf <button class="btn">{{ $trace['pinned'] ? 'Unpin' : 'Pin (keep forever)' }}</button></form>
        <a class="btn" href="{{ route('element-flow.json', $trace['id']) }}">Raw JSON</a>
        <a class="btn" href="{{ route('element-flow.index') }}">All traces</a>
    </div>
</div>

@if ($report['waiting'])
    <div class="card"><strong>Waiting for the request…</strong> <span class="muted">This page refreshes by itself. If the click doesn't call Laravel (for example it only opens a menu), only the browser part is shown.</span></div>
@endif

<div class="card summary">
    <h2>In short</h2>
    <ul>@foreach ($report['summary'] as $sentence) <li>{{ $sentence }}</li> @endforeach</ul>
</div>

@if ($report['warnings'])
    <div class="card warn">
        <h2 style="color:var(--warn)">Worth a look</h2>
        <ul>
            @foreach ($report['warnings'] as $warning)
                <li>{{ $warning['text'] }}
                    @if ($warning['file']) <a class="loc" href="{{ \Xsamratx\ElementFlow\Support\Paths::editorLink($warning['file'], $warning['line']) }}" title="Click to open in your editor">{{ $warning['file'] }}:{{ $warning['line'] }}</a> @endif
                    @if ($warning['sql']) <pre class="mono small">{{ $warning['sql'] }}</pre> @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif

@foreach ($report['sections'] as $section)
    <div class="card">
        <h2><span class="num">{{ $section['number'] }}.</span>{{ $section['title'] }} @if ($section['note']) <span class="small muted" style="font-weight:400">· {{ $section['note'] }}</span> @endif</h2>
        <ul class="steps">@foreach ($section['steps'] as $step) @include('element-flow::_step', ['step' => $step]) @endforeach</ul>
    </div>
@endforeach

<div class="card help small">
    <details><summary><strong>How to read this page</strong></summary>
        <ul>
            <li>Sections are in the order things happen: the element you clicked, its code, then each request to Laravel from start to finish.</li>
            <li><span class="tag exact">exact</span> = recorded live while Laravel ran the request. 100% accurate.</li>
            <li><span class="tag scanned">scanned</span> = found by searching your files for the id, classes and text. Usually right, but a best guess.</li>
            <li>Click any <span class="mono">file:line</span> to open that exact line in your editor ({{ config('element-flow.editor', 'vscode') }}; change with <code>ELEMENT_FLOW_EDITOR</code> in .env).</li>
            <li>"show code" opens the real code of that step, so you can follow the flow without leaving the page.</li>
        </ul>
    </details>
</div>
@endsection
