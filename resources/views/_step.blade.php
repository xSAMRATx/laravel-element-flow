<li class="step">
    <div class="row">
        <span class="n mono">{{ $step['n'] }}</span>
        <span class="body">
            <span class="text">{{ $step['text'] }}</span>
            @if ($step['tag']) <span class="tag {{ $step['tag'] }}" title="{{ $step['tag'] === 'exact' ? 'Recorded live by Laravel' : 'Found by searching your files (best guess)' }}">{{ $step['tag'] }}</span> @endif
            @if ($step['file'])
                <a class="loc" href="{{ \Xsamratx\ElementFlow\Support\Paths::editorLink($step['file'], $step['line']) }}" title="Click to open in your editor">{{ $step['file'] }}{{ $step['line'] ? ':'.$step['line'] : '' }}</a>
            @endif
        </span>
    </div>
    @if ($step['code'])
        <details class="code"><summary class="small muted">show code</summary>
<pre>@foreach ($step['code'] as $number => $codeLine)<span class="ln">{{ str_pad((string) $number, 5, ' ', STR_PAD_LEFT) }}</span> {{ $codeLine }}
@endforeach</pre></details>
    @endif
    @if ($step['children'])
        @if (! empty($step['collapsed']))
            <details class="more"><summary class="small muted">show all {{ count($step['children']) }} (same for every request)</summary>
                <ul class="steps">@foreach ($step['children'] as $child) @include('element-flow::_step', ['step' => $child]) @endforeach</ul>
            </details>
        @else
            <ul class="steps">@foreach ($step['children'] as $child) @include('element-flow::_step', ['step' => $child]) @endforeach</ul>
        @endif
    @endif
</li>
