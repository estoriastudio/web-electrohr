{{-- Menú de bandejas: recibe $queues (ya filtradas por permiso) y $tab. --}}
<select class="form-select d-xl-none" aria-label="Bandeja" onchange="window.location = this.value">
    @foreach($queues as $key => $queue)
        <option value="{{ route('human_resources.worker-assignments.index', ['tab' => $key]) }}" @selected($tab === $key)>{{ $queue['label'] }} ({{ $queue['count'] }})</option>
    @endforeach
</select>
<nav class="card d-none d-xl-block" aria-label="Bandejas de personal">
    <div class="list-group list-group-flush">
        @foreach(collect($queues)->groupBy('group', preserveKeys: true) as $group => $items)
            <div class="list-group-item bg-light-subtle text-muted fs-11 text-uppercase fw-semibold py-2">{{ $group }}</div>
            @foreach($items as $key => $queue)
                <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 {{ $tab === $key ? 'active' : '' }}" href="{{ route('human_resources.worker-assignments.index', ['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif>
                    <span class="{{ $queue['count'] || ($queue['info'] ?? false) || $tab === $key ? '' : 'opacity-50' }}">{{ $queue['label'] }}</span>
                    @if($queue['info'] ?? false)
                        <span class="fs-12">{{ $queue['count'] }}</span>
                    @elseif($queue['count'])
                        <span class="badge rounded-pill bg-warning-subtle text-warning">{{ $queue['count'] }}</span>
                    @else
                        <i class="ri-check-line opacity-50" title="Al día"></i>
                    @endif
                </a>
            @endforeach
        @endforeach
    </div>
</nav>
