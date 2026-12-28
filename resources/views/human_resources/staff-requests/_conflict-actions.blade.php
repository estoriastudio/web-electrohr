{{-- Resolver un conflicto entre Obras. Recibe $lines (pendientes de una persona), $current (Obra vigente) y $panelId. --}}
@can('hr_staff_requests.authorize')
    @foreach($lines->unique(fn ($item) => $item->staffRequest->project_work_id) as $requestLine)
        @if($requestLine->staffRequest->project_work_id !== $current?->id)
            <form method="POST" action="{{ route('human_resources.staff-requests.lines.resolve-conflict', $requestLine) }}">
                @csrf
                <input type="hidden" name="resolution" value="assign_here">
                <button type="submit" class="btn btn-primary btn-sm">{{ $current ? 'Mover a' : 'Asignar a' }} {{ \Illuminate\Support\Str::limit($requestLine->staffRequest->projectWork?->name, 28) }}</button>
            </form>
        @endif
    @endforeach
    <form method="POST" action="{{ route('human_resources.staff-requests.lines.resolve-conflict', $lines->first()) }}">
        @csrf
        <input type="hidden" name="resolution" value="leave">
        <button type="submit" class="btn btn-outline-secondary btn-sm">{{ $current ? 'Dejar donde está' : 'Dejar sin asignar' }}</button>
    </form>
    <button type="button" class="btn btn-link btn-sm" data-bs-toggle="collapse" data-bs-target="#{{ $panelId }}" aria-expanded="false" aria-controls="{{ $panelId }}">Otra Obra…</button>
@endcan
