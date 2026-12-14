<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Fase 5: los roles anteriores (Solmat, Solcom, Inventario, suministros, Proyectos, Engineer…) y los
 * permisos genéricos create/read/update/delete ya no se crean. Los roles y permisos salen de la matriz
 * (database/data/access_matrix.php); este seeder se conserva para quien todavía lo llame.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
<<<<<<< HEAD
        // Limpiar la caché de permisos
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Crear los permisos base
        $permissions = ['create', 'read', 'update', 'delete'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Crear los roles y asignarles todos los permisos
        $roles = [
            'admin',
            'Orden de compra',
            'Solcom',
            'Solmat',
            'suministros',
            'Pagos',
            'Proyectos',
            'Moviles',
            'Recepción',
            'Inventario',
            'supplier_portal_access',
            // Proceso de asistencia y nómina por rol (HR-005)
            'Supervisor',
            'Gerente de proyecto',
            'RH jefe',
            'RH ayudante',
            'Revisor de nómina',
        ];

        foreach ($roles as $roleName) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($permissions);
        }
=======
        $this->call(AccessMatrixSeeder::class);
>>>>>>> b02b3155b425109467c5dce3d92a38c87544180e
    }
}
