<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkerAttendance extends Model
{
    use HasAccessScope;

    /** tone: color de la etiqueta (clase inc-{tone}), el mismo en captura, revisión y nómina. */
    public const INCIDENTS = [
        'attendance' => [
            'tone' => 'att',
            'label' => 'Asistencia',
            'abbreviation' => 'A',
            'paid' => true,
            'counts_as_worked' => true,
            'rh_can_change_day_value' => false,
        ],
        'absence' => [
            'tone' => 'abs',
            'label' => 'Falta',
            'abbreviation' => 'F',
            'paid' => false,
            'counts_as_worked' => false,
            'rh_can_change_day_value' => false,
        ],
        // Incapacidad del IMSS: la capturan Supervisor y RH; no se paga ni cuenta como trabajada (2026-12-18).
        'sick_leave' => [
            'tone' => 'sick',
            'label' => 'Incapacidad',
            'abbreviation' => 'INC',
            'paid' => false,
            'counts_as_worked' => false,
            'rh_can_change_day_value' => false,
        ],
        'rest' => [
            'tone' => 'rest',
            'label' => 'Descanso',
            'abbreviation' => 'D',
            'paid' => true,
            'counts_as_worked' => false,
            'rh_can_change_day_value' => true,
        ],
        'rest_worked' => [
            'tone' => 'worked',
            'label' => 'Descanso trabajado',
            'abbreviation' => 'DT',
            'paid' => true,
            'counts_as_worked' => true,
            'rh_can_change_day_value' => false,
        ],
        'vacation' => [
            'tone' => 'vac',
            'label' => 'Vacaciones',
            'abbreviation' => 'V',
            'paid' => true,
            'counts_as_worked' => false,
            'rh_can_change_day_value' => true,
        ],
        'vacation_worked' => [
            'tone' => 'worked',
            'label' => 'Vacaciones trabajadas',
            'abbreviation' => 'VT',
            'paid' => true,
            'counts_as_worked' => true,
            'rh_can_change_day_value' => false,
        ],
        'day_off_a' => [
            'tone' => 'off',
            'label' => 'Libranza A',
            'abbreviation' => 'LA',
            'paid' => true,
            'counts_as_worked' => false,
            'rh_can_change_day_value' => true,
        ],
        'day_off_b' => [
            'tone' => 'off',
            'label' => 'Libranza B',
            'abbreviation' => 'LB',
            'paid' => true,
            'counts_as_worked' => false,
            'rh_can_change_day_value' => true,
        ],
        'day_off_c' => [
            'tone' => 'off',
            'label' => 'Libranza C',
            'abbreviation' => 'LC',
            'paid' => true,
            'counts_as_worked' => false,
            'rh_can_change_day_value' => true,
        ],
    ];

    protected $fillable = [
        'worker_id',
        'worker_group_id',
        'incident',
        'project_work_id',
        'date',
        'week_number',
        'year',
        'role',
        'notes',
        'captured_by_user_id',
        'captured_at',
        'source',
        'changed_by_user_id',
        'changed_at',
        'change_reason',
        'voided_at',
        'voided_by_user_id',
        'void_reason',
    ];

    protected $casts = [
        'date' => 'date',
        'captured_at' => 'datetime',
        'changed_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function workerGroup(): BelongsTo
    {
        return $this->belongsTo(WorkerGroup::class);
    }

    public function projectWork(): BelongsTo
    {
        return $this->belongsTo(ProjectWork::class);
    }

    public function capturedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captured_by_user_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_user_id');
    }

    public function applyAccessScope(Builder $query, string $scope, User $user): void
    {
        match ($scope) {
            'assigned_works' => $query->whereIn('worker_attendances.project_work_id', $user->assignedProjectWorkIds()),
            default => $this->unsupportedAccessScope($scope),
        };
    }
}
