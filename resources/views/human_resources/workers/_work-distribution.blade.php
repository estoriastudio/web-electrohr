@php($distributionTotal = $workDistribution->sum('total'))
@if($distributionTotal > 0)
    @php($palette = ['bg-primary', 'bg-info', 'bg-success', 'bg-secondary', 'bg-danger', 'bg-dark'])
    <div class="card">
        <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center border-bottom">
            <h4 class="card-title mb-0">Dónde está el personal</h4>
            <span class="text-muted fs-12">Toca una obra para filtrar la lista</span>
        </div>
        <div class="card-body">
            @php($segments = $workDistribution->values()->map(function (array $work, int $index) use ($palette, $projectWorkId, $section) {
                $selected = (string) $projectWorkId === (string) $work['id'];

                return $work + [
                    'color' => $work['id'] === 'none' ? 'bg-warning progress-bar-striped' : $palette[$index % count($palette)],
                    'selected' => $selected,
                    // Tocar la obra ya filtrada quita el filtro.
                    'url' => route('human_resources.workers.index', array_filter(['section' => 'active', 'project_work_id' => $selected ? null : $work['id']])),
                ];
            }))
            @php($filtering = $segments->contains('selected', true))
            <div class="progress-stacked mb-3" style="height: 2rem">
                @foreach($segments as $segment)
                    <div class="progress h-100" role="progressbar" aria-label="{{ $segment['name'] }}" aria-valuenow="{{ $segment['total'] }}" aria-valuemin="0" aria-valuemax="{{ $distributionTotal }}" style="width: {{ round($segment['total'] / $distributionTotal * 100, 3) }}%">
                        <a href="{{ $segment['url'] }}" class="progress-bar {{ $segment['color'] }} fw-semibold fs-13 {{ $filtering && ! $segment['selected'] ? 'opacity-25' : '' }}" title="{{ $segment['name'] }}: {{ $segment['total'] }}">{{ $segment['total'] }}</a>
                    </div>
                @endforeach
            </div>
            <div class="d-flex flex-wrap gap-1">
                @foreach($segments as $segment)
                    <a href="{{ $segment['url'] }}" class="btn btn-sm {{ $segment['selected'] ? 'btn-soft-primary' : 'btn-link text-body text-decoration-none' }}" @if($segment['selected']) aria-current="true" @endif>
                        <span class="badge {{ $segment['color'] }} me-1">{{ $segment['total'] }}</span>{{ $segment['name'] }}
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endif
