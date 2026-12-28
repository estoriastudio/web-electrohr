@include('human_resources.worker-assignments._filters', ['filterProjects' => $projects, 'filterWorks' => $projectWorks])
@php($can_resolve = auth()->user()->can('hr_rest_requests.authorize'))
@php($day = fn (string $date) => \Carbon\Carbon::parse($date)->format('d/m'))
@foreach(['resolution', 'request_ids', 'request_ids.*'] as $field)
    @error($field)<div class="alert alert-danger m-2" role="alert">{{ $message }}</div>@enderror
@endforeach

@if($state === 'resolved')
    <ul class="list-group list-group-flush">
        @forelse($rest_requests as $rest)
            @php($expired = $rest_expired[$rest->id] ?? false)
            <li class="list-group-item py-2">
                <div class="row g-2 align-items-center">
                    <div class="col-lg-4">
                        <span class="text-dark fw-medium">{{ $rest->worker->first_name }} {{ $rest->worker->last_name }}</span>
                        <div class="text-muted fs-12">{{ $rest->projectWork->name }} · Propuso {{ $rest->proposedBy?->name ?: '—' }}</div>
                    </div>
                    <div class="col-lg-4 text-muted fs-13">
                        {{ collect($rest->dates ?? [])->map($day)->implode(', ') }}
                        @if($rest->reason)<div class="fs-12">“{{ $rest->reason }}”</div>@endif
                    </div>
                    <div class="col-lg-4 text-lg-end">
                        <span class="badge {{ $rest->status === 'approved' ? 'bg-success-subtle text-success' : ($rest->status === 'rejected' ? 'bg-danger-subtle text-danger' : 'bg-secondary-subtle text-secondary') }} py-1 px-2 fs-12">{{ $rest->statusLabel($expired) }}</span>
                        @if($rest->resolution)<div class="text-muted fs-12">{{ $rest->resolution }}</div>@endif
                    </div>
                </div>
            </li>
        @empty
            @include('human_resources.worker-assignments._empty', ['message' => 'Todavía no hay propuestas resueltas.'])
        @endforelse
    </ul>
    @if($rest_requests->hasPages())<div class="card-footer border-top d-flex justify-content-end">{{ $rest_requests->links('pagination::bootstrap-5') }}</div>@endif
@else
    @if($can_resolve && $rest_groups->count() > 1)
        @include('human_resources.worker-assignments._select-all')
    @endif
    <ul class="list-group list-group-flush">
        @forelse($rest_groups as $group)
            @php($first = $group->first())
            @php($dates = $first->dates ?? [])
            @php($approvable = $group->map(fn ($rest) => count($rest_approvable[$rest->id]))->unique()->sort()->values())
            @php($reasons = $group->pluck('reason')->filter()->unique())
            @php($groupId = 'rest-group-'.$first->id)
            <li class="list-group-item py-2">
                <div class="row g-2 align-items-center">
                    <div class="col-lg-4 d-flex align-items-center gap-2">
                        @if($can_resolve && $rest_groups->count() > 1)
                            <input type="checkbox" class="form-check-input flex-shrink-0 mt-0 rest-group-select" value="{{ $groupId }}" aria-label="Seleccionar propuesta de {{ $first->projectWork->name }}">
                        @endif
                        <div>
                            <span class="text-dark fw-medium">{{ $group->count() === 1 ? $first->worker->first_name.' '.$first->worker->last_name : $group->count().' personas' }} · {{ count($dates) }} día(s)</span>
                            <div class="text-muted fs-12">{{ $first->projectWork->name }} · Propuso {{ $first->proposedBy?->name ?: '—' }}</div>
                            <button type="button" class="btn btn-link btn-sm p-0" data-bs-toggle="collapse" data-bs-target="#{{ $groupId }}-people" aria-expanded="false" aria-controls="{{ $groupId }}-people">Ver personas</button>
                        </div>
                    </div>
                    <div class="col-lg-4 text-muted fs-13">
                        <div class="text-dark">{{ count($dates) > 2 ? $day(reset($dates)).' al '.$day(end($dates)) : collect($dates)->map($day)->implode(' y ') }}</div>
                        @if($approvable->first() < count($dates))
                            <span class="badge bg-warning-subtle text-warning py-1 px-2 fs-12">Ya no se pueden aprobar todos: se aprueban {{ $approvable->count() > 1 ? 'entre '.$approvable->first().' y '.$approvable->last() : $approvable->first() }}</span>
                        @endif
                        <div class="fs-12">{{ $reasons->isEmpty() ? 'Sin motivo' : $reasons->map(fn ($reason) => '“'.$reason.'”')->implode(' · ') }}</div>
                    </div>
                    <div class="col-lg-4 d-flex flex-wrap gap-1 justify-content-lg-end">
                        @if($can_resolve)
                            <button type="submit" form="{{ $groupId }}" name="action" value="approved" class="btn btn-primary btn-sm" formnovalidate>Aprobar</button>
                            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="collapse" data-bs-target="#{{ $groupId }}-reject" aria-expanded="false">Rechazar…</button>
                        @endif
                    </div>
                </div>

                <form method="POST" action="{{ route('human_resources.rest-requests.resolve') }}" id="{{ $groupId }}">
                    @csrf
                    {{-- Con este botón deshabilitado primero, Enter en el motivo no envía una aprobación. --}}
                    <button type="submit" disabled hidden aria-hidden="true"></button>
                    <div class="collapse" id="{{ $groupId }}-people">
                        <div class="row g-2 pt-2 ps-lg-4">
                            @foreach($group->sortBy(fn ($rest) => $rest->worker->last_name) as $rest)
                                @php($last = $rest_last[$rest->id])
                                <div class="col-md-6">
                                    <label class="d-flex gap-2 align-items-start mb-0">
                                        @if($can_resolve)<input type="checkbox" class="form-check-input mt-1" name="request_ids[]" value="{{ $rest->id }}" checked>@endif
                                        <span>
                                            <span class="text-dark">{{ $rest->worker->first_name }} {{ $rest->worker->last_name }}</span>
                                            <span class="d-block text-muted fs-12">
                                                {{ $last['date'] ? 'Último descanso '.$last['date']->format('d/m').($last['work'] ? ' en '.$last['work'] : '') : 'Sin descanso registrado' }}
                                                · {{ $last['days_worked'] }} trabajados · se aprueban {{ count($rest_approvable[$rest->id]) }}@if($last['next']) · próximo {{ $last['next']->format('d/m') }}@endif
                                            </span>
                                        </span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @if($can_resolve)
                        <div class="collapse" id="{{ $groupId }}-reject">
                            <label class="form-label fs-12 pt-2" for="{{ $groupId }}-reason">Motivo del rechazo</label>
                            <div class="input-group input-group-sm">
                                <input id="{{ $groupId }}-reason" name="resolution" class="form-control" maxlength="500">
                                <button type="submit" name="action" value="rejected" class="btn btn-danger" data-needs="{{ $groupId }}-reason">Rechazar</button>
                            </div>
                        </div>
                    @endif
                </form>
            </li>
        @empty
            @include('human_resources.worker-assignments._empty', ['message' => $search !== '' || $projectId || $projectWorkId ? 'Ninguna propuesta coincide con estos filtros.' : 'Al día: no hay descansos por aprobar.'])
        @endforelse
    </ul>
    @if($rest_groups->hasPages())<div class="card-footer border-top d-flex justify-content-end">{{ $rest_groups->links('pagination::bootstrap-5') }}</div>@endif

    @if($can_resolve && $rest_groups->count() > 1)
        @push('floating-bar')
            <x-human-resources.floating-selection-bar selector=".rest-group-select">
                <form method="POST" action="{{ route('human_resources.rest-requests.resolve') }}" id="rest-bulk" class="d-flex flex-wrap gap-2 align-items-center justify-content-center">
                    @csrf
                    <button type="submit" disabled hidden aria-hidden="true"></button>
                    <input name="resolution" class="form-control form-control-sm w-auto" maxlength="500" placeholder="Motivo (para rechazar)" aria-label="Motivo del rechazo">
                    <button type="submit" name="action" value="approved" class="btn btn-primary btn-sm">Aprobar</button>
                    <button type="submit" name="action" value="rejected" class="btn btn-danger btn-sm">Rechazar</button>
                </form>
            </x-human-resources.floating-selection-bar>
        @endpush
    @endif
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                document.querySelectorAll('[data-needs]').forEach((button) => button.addEventListener('click', () => {
                    document.getElementById(button.dataset.needs).required = true;
                }));
                // La barra manda a las personas marcadas dentro de las propuestas seleccionadas.
                document.getElementById('rest-bulk')?.addEventListener('submit', (event) => {
                    const form = event.target;
                    form.querySelectorAll('input[name="request_ids[]"]').forEach((input) => input.remove());
                    document.querySelectorAll('.rest-group-select:checked').forEach((group) => {
                        document.getElementById(group.value).querySelectorAll('input[name="request_ids[]"]:checked').forEach((person) => {
                            const input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = 'request_ids[]';
                            input.value = person.value;
                            form.append(input);
                        });
                    });
                });
            });
        </script>
    @endpush
@endif
