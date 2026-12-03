@extends('element-flow::layout')

@section('content')
<div class="card" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
    <div><strong>History</strong> <span class="muted small">· last {{ config('element-flow.keep', 50) }} traces are kept, pinned ones forever</span></div>
    @if ($traces)
        <form class="inline" method="POST" action="{{ route('element-flow.clear') }}" onsubmit="return confirm('Delete all traces except pinned ones?')">
            @csrf <button class="btn">Clear history</button>
        </form>
    @endif
</div>

@if (! $traces)
    <div class="card">
        <p><strong>No traces yet.</strong></p>
        <ol>
            <li>Open any page of your app (it must be served by this Laravel app, or include <code>{{ url(config('element-flow.path', 'element-flow').'/client.js') }}</code>).</li>
            <li>Hold <strong>Alt</strong>, move the mouse over a button (it gets a cyan outline) and click it.</li>
            <li>A new tab opens here with the full flow: the element, its code, CSS, JavaScript, and everything Laravel did.</li>
        </ol>
        <p class="muted small">No browser? Run <code>php artisan element-flow:trace /some-url</code>.</p>
    </div>
@else
    <div class="card" style="padding:4px 12px;overflow-x:auto">
        <table>
            <tr><th>When</th><th>What</th><th>Requests</th><th>Status</th><th></th></tr>
            @foreach ($traces as $item)
                @php($t = $item['trace'])
                @php($first = $t['requests'][0] ?? null)
                <tr>
                    <td class="mono small">{{ $t['id'] }} @if ($t['pinned']) <span title="Pinned">📌</span> @endif</td>
                    <td><a href="{{ route('element-flow.show', $t['id']) }}">{{ $item['report']['title'] }}</a>
                        @if ($first) <div class="mono small muted">{{ $first['request']['method'] }} {{ $first['request']['path'] }}</div> @endif
                        @if ($item['report']['warnings']) <div class="small" style="color:var(--warn)">{{ count($item['report']['warnings']) }} warning(s)</div> @endif
                    </td>
                    <td>{{ count($t['requests']) }}</td>
                    <td>{{ $first['response']['status'] ?? '-' }}</td>
                    <td style="white-space:nowrap;text-align:right">
                        <form class="inline" method="POST" action="{{ route('element-flow.pin', $t['id']) }}">@csrf <button class="btn">{{ $t['pinned'] ? 'Unpin' : 'Pin' }}</button></form>
                        <form class="inline" method="POST" action="{{ route('element-flow.delete', $t['id']) }}">@csrf <button class="btn">Delete</button></form>
                    </td>
                </tr>
            @endforeach
        </table>
    </div>
@endif
@endsection
