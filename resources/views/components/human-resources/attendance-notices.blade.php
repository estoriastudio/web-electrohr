@inject('attendance', 'App\Services\DailyAttendanceService')
@inject('overtime', 'App\Services\WorkerOvertimeService')
@inject('late_overtime', 'App\Services\LateOvertimeRequestService')
@inject('rests', 'App\Services\RestRequestService')
@inject('vacations', 'App\Services\WorkerVacationService')
@inject('corrections', 'App\Services\AttendanceCorrectionService')
@inject('field_registrations', 'App\Services\FieldRegistrationService')
@php($notices = array_merge($attendance->notices(auth()->user()), $overtime->notices(auth()->user()), $late_overtime->notices(auth()->user()), $rests->notices(auth()->user()), $vacations->notices(auth()->user()), $corrections->notices(auth()->user()), $field_registrations->notices(auth()->user())))

<div class="dropdown topbar-item">
    <button type="button" class="topbar-button position-relative" id="hr-attendance-notices" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Avisos de RH: {{ count($notices) }}" title="Avisos de RH">
        <i class="ri-information-line fs-24"></i>
        <span class="position-absolute topbar-badge fs-10 translate-middle badge bg-primary rounded-pill">{{ count($notices) }}</span>
    </button>
    <div class="dropdown-menu py-0 dropdown-lg dropdown-menu-end" aria-labelledby="hr-attendance-notices">
        <h2 class="dropdown-header">Avisos de RH</h2>
        @forelse($notices as $notice)
            <div class="dropdown-item-text border-top py-2 text-wrap">{{ $notice }}</div>
        @empty
            <div class="dropdown-item-text py-2 text-muted">No hay avisos.</div>
        @endforelse
    </div>
</div>
