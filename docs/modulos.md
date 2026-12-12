# Módulos de la aplicación

Este inventario refleja las rutas y archivos presentes en la aplicación Laravel. La API y sus permisos detallados están documentados en [endpoints-rest.md](endpoints-rest.md).

## Páginas y vistas

Las rutas web están registradas en `routes/web.php`. Cada página se renderiza con `Route::view`; `/` redirige a `/index.html`.

| URL | Vista Blade | Uso |
|---|---|---|
| `/index.html` | `resources/views/index.blade.php` | Inicio y acceso |
| `/dashboard.html` | `resources/views/dashboard.blade.php` | Resumen operativo |
| `/cocina.html` | `resources/views/cocina.blade.php` | Comandas de cocina |
| `/historial.html` | `resources/views/historial.blade.php` | Historial de ventas |
| `/menu.html` | `resources/views/menu.blade.php` | Administración del menú |
| `/novedades.html` | `resources/views/novedades.blade.php` | Tickets de novedades |
| `/pagos.html` | `resources/views/pagos.blade.php` | Cuentas y pagos |
| `/pedidos.html` | `resources/views/pedidos.blade.php` | Registro de pedidos |
| `/reservas.html` | `resources/views/reservas.blade.php` | Gestión de reservas |
| `/404.html` | `resources/views/errors/404.blade.php` | Página de error 404 |
| `/500.html` | `resources/views/errors/500.blade.php` | Página de error 500 |

El error 404 de una URL no registrada también utiliza la vista personalizada de errores. Las páginas cargan recursos estáticos desde `public/css/`, `public/js/`, `public/img/` y `public/font/`.

## API y lógica de aplicación

- **Controlador:** `App\Http\Controllers\VinotintoApiController` atiende autenticación/sesión, productos, pedidos, cuentas/pagos, historial, reservas, novedades y dashboard.
- **Compatibilidad heredada:** `GET` y `PUT /api/data/{resource}` aceptan `menu`, `pedidos`, `reservas` y `novedades`. El `PUT` sincroniza lotes; su comportamiento heredado de borrado no equivale al `DELETE` REST de recursos individuales.
- **Autenticación:** las operaciones privadas usan el middleware `auth` y permisos adicionales por rol implementados en el controlador.
- **Comando de usuario:** `php artisan vinotinto:user:create` crea usuarios con contraseña hasheada después de inicializar la base de datos.

## Persistencia

Las migraciones de `database/migrations/` crean las tablas de infraestructura Laravel y el dominio:

| Tabla | Responsabilidad |
|---|---|
| `Rol`, `Usuario` | Roles y cuentas autenticables; `User` y `Role` son los modelos Eloquent explícitos |
| `Mesa` | Mesas y capacidad |
| `Producto` | Catálogo y estado activo |
| `Pedido`, `Detalle_Pedido` | Comandas y sus líneas |
| `Reserva` | Reservas, estado y horario |
| `Novedad` | Tickets de seguimiento |
| `Secuencia` | Numeración de pedidos y tickets |
| `Pago` | Pagos y abonos asociados a pedidos |

Los demás datos del dominio se consultan mediante el Query Builder en el controlador. `DatabaseSeeder` agrega roles, mesas y productos iniciales; no crea usuarios ni pedidos de ejemplo. Los SQL de `sqls/` contienen el modelo MySQL, consultas y scripts auxiliares de datos, funciones, procedimientos, permisos y triggers.
