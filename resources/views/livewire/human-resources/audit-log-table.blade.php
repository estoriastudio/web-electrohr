<div>
    <div class="card">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label" for="audit-type">Tipo de registro</label>
                    <select id="audit-type" class="form-select @error('type') is-invalid @enderror" wire:model.live="type">
                        <option value="all">Todos los permitidos</option>
                        @foreach($types as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="audit-user">Usuario</label>
                    <select id="audit-user" class="form-select @error('userId') is-invalid @enderror" wire:model.live="userId">
                        <option value="">Todos</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                    @error('userId')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="audit-from">Desde</label>
                    <input id="audit-from" type="date" class="form-control @error('from') is-invalid @enderror" wire:model.live="from">
                    @error('from')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="audit-to">Hasta</label>
                    <input id="audit-to" type="date" class="form-control @error('to') is-invalid @enderror" wire:model.live="to">
                    @error('to')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="audit-search">Texto</label>
                    <input id="audit-search" type="search" class="form-control @error('search') is-invalid @enderror" wire:model.live.debounce.300ms="search" placeholder="Persona u Obra">
                    @error('search')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
            <h4 class="card-title mb-0">Entradas <span class="badge bg-primary-subtle text-primary py-1 px-2 fs-12">{{ $notifications->total() }}</span></h4>
            <span class="text-muted fs-13">Más recientes primero</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle text-nowrap table-hover table-centered mb-0">
                    <thead class="bg-light-subtle">
                        <tr><th>Fecha y hora</th><th>Usuario</th><th>Acción</th><th>Registro</th><th>Antes, después y motivo</th></tr>
                    </thead>
                    <tbody>
                        @forelse($notifications as $notification)
                            @php($action = \App\Models\Notification::ACTION_LABELS[$notification->model_action] ?? null)
                            <tr>
                                <td>{{ $notification->created_at?->format('d/m/Y H:i') }}</td>
                                <td>{{ $notification->user?->name ?? 'Usuario desconocido' }}</td>
                                <td>
                                    @if($action)
                                        <span class="badge bg-{{ $action['color'] }}-subtle text-{{ $action['color'] }} py-1 px-2 fs-12">{{ $action['label'] }}</span>
                                    @else
                                        {{ $this->actionLabel($notification->model_action) }}
                                    @endif
                                </td>
                                <td>{{ $this->typeLabel($notification->type) }} #{{ $notification->model_id }}</td>
                                <td class="text-wrap">{{ $notification->data }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">No hay entradas con estos filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($notifications->hasPages())
            <div class="card-footer border-top">{{ $notifications->links() }}</div>
        @endif
    </div>
</div>
