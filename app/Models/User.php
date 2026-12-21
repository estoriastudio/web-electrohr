<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\AccessMatrix;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function conceptCategories(): BelongsToMany
    {
        return $this->belongsToMany(ConceptCategory::class, 'concept_category_user');
    }

    public function supplier(): HasOne
    {
        return $this->hasOne(Supplier::class, 'portal_user_id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'buyer_id');
    }

    public function captureProjectWorks(): BelongsToMany
    {
        return $this->belongsToMany(ProjectWork::class, 'project_work_supervisors');
    }

    /** @var list<int>|null */
    private ?array $assignedProjectWorkIds = null;

    /**
     * Obras a su cargo: es supervisor, residente, gerente del proyecto o supervisor de captura.
     * Es el alcance `assigned_works` de la matriz de acceso.
     *
     * @return list<int>
     */
    public function assignedProjectWorkIds(): array
    {
        return $this->assignedProjectWorkIds ??= ProjectWork::query()
            ->where(fn ($works) => $works
                ->where('supervisor_user_id', $this->id)
                ->orWhere('resident_user_id', $this->id)
                ->orWhereHas('project', fn ($projects) => $projects->where('manager_user_id', $this->id))
                ->orWhereHas('captureSupervisors', fn ($users) => $users->whereKey($this->id)))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Roles que pueden quedar como gerente de proyecto o supervisor/residente de obra. */
    public const PROJECT_STAFF_ROLES = ['Gerente de Proyecto', 'Supervisor'];

    public function scopeProjectStaff(Builder $query): Builder
    {
        return $query->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', self::PROJECT_STAFF_ROLES));
    }

    /** La matriz le da esta acción sobre todos los registros de la vista, sin alcance por proyecto u obra. */
    public function hasFullAccessScope(string $view, string $action = 'view'): bool
    {
        return app(AccessMatrix::class)->hasFullScope($this, $view, $action);
    }

    /** Proyectos que gerencia o donde supervisa o reside alguna obra (alcance `assigned_projects`). */
    public function hasAssignedProjects(): bool
    {
        return Project::query()->assignedTo($this)->exists();
    }

    /**
     * Ve Proyectos solo por asignación (Gerente y Supervisor): las búsquedas de proyectos y obras
     * que usan los formularios se limitan a sus proyectos. Reemplaza al antiguo "Engineer restringido".
     */
    public function seesOnlyAssignedProjects(): bool
    {
        return $this->can('projects.view') && ! $this->hasFullAccessScope('projects');
    }

    /** Usuarios con un permiso por sus roles (sin excepción si el permiso aún no existe). */
    public function scopeWithPermission(Builder $query, string $permission): Builder
    {
        return $query->whereHas('roles.permissions', fn (Builder $permissions) => $permissions->where('name', $permission));
    }

    /**
     * Comprador cuyas facturas se listan: el propio usuario si la matriz solo le da sus OC en `invoices`;
     * null si ve todas (Compras ve todas desde 2026-12-21).
     */
    public function invoiceBuyerFilter(): ?int
    {
        return $this->ownBuyerFilter('invoices');
    }

    /**
     * Comprador cuyas OC (y sus pagos o altas de factura) se listan: el propio usuario si la matriz solo le da
     * sus OC en `purchase_orders` (Compras, alcance own_buyer); null si ve todas.
     */
    public function purchaseOrderBuyerFilter(): ?int
    {
        return $this->ownBuyerFilter('purchase_orders');
    }

    private function ownBuyerFilter(string $view): ?int
    {
        return app(AccessMatrix::class)->scopesFor($this, $view) === ['own_buyer'] ? (int) $this->id : null;
    }
}
