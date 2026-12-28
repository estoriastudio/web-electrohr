@can('hr_staff_requests.authorize')
    <div class="collapse" id="{{ $panelId }}">
        <form method="POST" action="{{ route('human_resources.staff-requests.lines.resolve-conflict', $lines->first()) }}" class="row g-2 align-items-end pt-2 ps-lg-5">
            @csrf
            <input type="hidden" name="resolution" value="other_work">
            <div class="col-md-5">
                <label class="form-label fs-12" for="work-{{ $panelId }}">Otra Obra</label>
                <select id="work-{{ $panelId }}" name="project_work_id" class="form-select form-select-sm" required>
                    <option value="">Selecciona una Obra</option>
                    @foreach($projectWorks as $projectWork)
                        <option value="{{ $projectWork->id }}">{{ $projectWork->project?->name }} / {{ $projectWork->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fs-12" for="date-{{ $panelId }}">Fecha de inicio</label>
                <input id="date-{{ $panelId }}" name="start_date" type="date" value="{{ today()->toDateString() }}" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-auto"><button type="submit" class="btn btn-primary btn-sm">Asignar</button></div>
        </form>
    </div>
@endcan
