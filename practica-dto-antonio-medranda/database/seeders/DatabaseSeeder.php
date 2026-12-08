<?php

namespace Database\Seeders;

use App\Models\Producto;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Datos ficticios para probar el proceso "Registrar un pedido".
     *
     * La contraseña de los usuarios de prueba NO está en el código: se lee de
     * la variable de entorno DEMO_USER_PASSWORD (archivo .env, excluido de Git).
     */
    public function run(): void
    {
        $password = env('DEMO_USER_PASSWORD');
        if (blank($password)) {
            throw new RuntimeException('Define DEMO_USER_PASSWORD en el archivo .env antes de ejecutar el seeder.');
        }

        foreach ([
            ['name' => 'Cliente Web Demo', 'email' => 'cliente.web@demo.test', 'rol' => User::ROL_CLIENTE],
            ['name' => 'Cliente Móvil Demo', 'email' => 'cliente.movil@demo.test', 'rol' => User::ROL_CLIENTE],
            ['name' => 'Administrador Demo', 'email' => 'admin@demo.test', 'rol' => User::ROL_ADMIN],
        ] as $usuario) {
            User::factory()->create([...$usuario, 'password' => $password]);
        }

        foreach ([
            ['nombre' => 'Audífonos Bluetooth', 'precio' => 59.90, 'stock' => 15],
            ['nombre' => 'Mouse inalámbrico', 'precio' => 18.50, 'stock' => 30],
            ['nombre' => 'Teclado mecánico', 'precio' => 45.99, 'stock' => 10],
            ['nombre' => 'Cargador USB-C 65W', 'precio' => 24.00, 'stock' => 3],
        ] as $producto) {
            Producto::create($producto);
        }
    }
}
