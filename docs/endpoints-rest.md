# API REST de Vinotinto

Las rutas están declaradas en `routes/web.php` y son atendidas por `App\Http\Controllers\VinotintoApiController`. Salvo `/api/session` y `/api/login`, requieren la cookie de sesión de Laravel. En solicitudes autenticadas envía `Accept: application/json`; en métodos que modifican datos, también envía el token CSRF vigente mediante `X-CSRF-TOKEN`. El mapa de módulos, vistas y persistencia está en [modulos.md](modulos.md).

## Inventario de endpoints

| Verbo | URL | Descripción | Roles permitidos | Respuesta de éxito | Ruta; método |
|---|---|---|---|---|---|
| GET | `/api/session` | Usuario de la sesión y token CSRF | Público | 200 | `web.php`; `session` |
| POST | `/api/login` | Iniciar sesión | Público | 200; 401 credenciales incorrectas; 429 demasiados intentos | `web.php`; `login` |
| POST | `/api/logout` | Cerrar sesión | Cualquier usuario autenticado | 200 | `web.php`; `logout` |
| GET | `/api/cuentas` | Cuentas abiertas; Mesero solo ve las propias | Administrador, Mesero | 200 | `web.php`; `paymentAccounts` |
| GET | `/api/productos` | Productos, incluidos los inactivos | Administrador | 200 | `web.php`; `adminProducts` |
| POST | `/api/productos` | Crear producto | Administrador | 201 y `Location`; 409 si ya existe | `web.php`; `storeProduct` |
| PUT | `/api/productos/{producto}` | Reemplazar los campos editables del producto | Administrador | 200 | `web.php`; `replaceProduct` |
| DELETE | `/api/productos/{producto}` | Desactivar producto, sin borrar el registro | Administrador | 204 | `web.php`; `deactivateProduct` |
| PATCH | `/api/productos/{producto}/estado` | Cambiar el estado activo del producto | Administrador | 200 | `web.php`; `updateProductStatus` |
| GET | `/api/pedidos` | Consultar pedidos; Mesero solo ve los propios | Administrador, Mesero, Chef | 200 | `web.php`; `orders` |
| POST | `/api/pedidos` | Crear pedido en cocina | Administrador, Mesero | 201 y `Location`; 409 si ya existe | `web.php`; `storeOrder` |
| PUT | `/api/pedidos/{pedido}` | Reemplazar pedido propio; Administrador/Chef pueden marcarlo Listo | Administrador, Mesero, Chef, con reglas de propiedad/estado | 200 | `web.php`; `replaceOrder` |
| GET | `/api/historial` | Historial de cuentas cerradas; Mesero ve pagos propios | Administrador, Mesero | 200 | `web.php`; `salesHistory` |
| GET | `/api/pagos` | Alias de la consulta de cuentas abiertas | Administrador, Mesero | 200 | `web.php`; `paymentAccounts` |
| GET | `/api/reservas` | Consultar reservas | Administrador, Mesero | 200 | `web.php`; `reservations` |
| POST | `/api/reservas` | Crear reserva | Administrador, Mesero | 201 y `Location`; 409 si ya existe | `web.php`; `storeReservation` |
| PUT | `/api/reservas/{reserva}` | Reemplazar reserva | Administrador, Mesero | 200 | `web.php`; `replaceReservation` |
| DELETE | `/api/reservas/{reserva}` | Cancelar reserva y conservar el registro | Administrador, Mesero | 204 | `web.php`; `cancelReservation` |
| GET | `/api/novedades` | Consultar tickets de novedades | Mesero, Chef | 200 | `web.php`; `notices` |
| POST | `/api/novedades` | Crear ticket de novedad; el servidor asigna el ticket definitivo | Mesero, Chef | 201 y `Location`; 409 si el ticket ya existe | `web.php`; `storeNotice` |
| PUT | `/api/novedades/{ticket}` | Reemplazar una novedad existente | Mesero, Chef | 200 | `web.php`; `replaceNotice` |
| POST | `/api/pedidos/{pedido}/pagos` | Registrar un pago o abono | Administrador, Mesero | 200 | `web.php`; `storePayment` |
| GET | `/api/data/{resource}` | Consulta heredada de `menu`, `pedidos`, `reservas` o `novedades` | Según recurso, ver abajo | 200 | `web.php`; `data` |
| PUT | `/api/data/{resource}` | Sincronización heredada por lotes (`upsert` y `delete`) | Según recurso, ver abajo | 200 | `web.php`; `sync` |
| GET | `/api/dashboard` | Resumen operativo; ventas solo se incluyen para Administrador | Administrador, Mesero, Chef | 200 | `web.php`; `dashboard` |

Para `/api/data/{resource}`, los permisos son: `menu` (Administrador/Mesero), `pedidos` (Administrador/Mesero/Chef), `reservas` (Administrador/Mesero) y `novedades` (Mesero/Chef). Las rutas bajo el grupo `auth` aplican el middleware de sesión autenticada. Los métodos también validan permisos por rol y propiedad; por eso un rol listado puede tener restricciones adicionales para una operación específica.

## Cobertura de recursos

| Recurso | GET | POST | PUT/PATCH | DELETE | Cobertura |
|---|---|---|---|---|---|
| Productos | Sí | Sí | Sí; PATCH para estado | Sí, desactiva | CRUD REST con borrado lógico |
| Pedidos | Sí, `/api/pedidos` | Sí | Sí | No | No se permite borrar pedidos |
| Cuentas | Sí, `/api/cuentas` y `/api/pagos` | — | — | — | Consulta; los pagos se registran como subrecurso |
| Pagos | Incluidos en Historial/cuentas | Sí, `/api/pedidos/{pedido}/pagos` | No | No | No se exponen modificación ni borrado de pagos |
| Reservas | Sí, `/api/reservas` | Sí | Sí | Sí, cancela | El DELETE REST marca `Cancelada`, no borra |
| Novedades | Sí, `/api/novedades` | Sí | Sí | No | Los tickets se conservan para seguimiento |
| Clientes | No | No | No | No | Sin modelo/endpoint implementado |
| Insumos | No | No | No | No | Sin modelo/endpoint implementado |
| Usuarios | Sesión/login solamente | Login solamente | No | No | Sin CRUD administrativo de usuarios |

Las rutas `/api/data/{resource}` y su `PUT` se mantienen por compatibilidad con el frontend existente; ese `PUT` combina altas, actualizaciones y borrados en una petición y no es REST puro. En concreto, `PUT /api/data/reservas` conserva el comportamiento legado que elimina físicamente los IDs recibidos en `delete`. El nuevo `DELETE /api/reservas/{reserva}` es la operación REST que cancela y conserva la reserva. No se modificó el contrato legado.

## Respuestas y validación

- Las respuestas de consulta y modificación usan JSON; DELETE devuelve 204 sin cuerpo.
- Los errores de validación devuelven 422, los permisos denegados 403, recursos inexistentes 404 y conflictos de creación 409.
- Las operaciones requieren sesión; incluye `Accept: application/json` para recibir errores de autenticación en formato JSON (401).
- El Historial acepta `fecha_desde` y `fecha_hasta` con formato `Y-m-d` y valida que la fecha inicial no sea posterior a la final. Los recursos de escritura validan los campos requeridos y las reglas del dominio.

## Ejemplos con PowerShell y curl

Primero inicia el servidor, actualiza `$base` si usas otro host/puerto y sustituye las credenciales de ejemplo. El mismo archivo de cookies se envía y actualiza durante login y solicitudes posteriores. La respuesta del login incluye el token CSRF nuevo que se debe usar en las operaciones de escritura.

```powershell
$base = 'http://127.0.0.1:8000'
$cookie = Join-Path $PWD 'vinotinto-cookies.txt'

$session = (curl.exe -sS -c $cookie -b $cookie "$base/api/session") | ConvertFrom-Json
$csrf = $session.csrf_token
$loginBody = '{"usuario":"admin","password":"CAMBIAR_PASSWORD"}'
$login = curl.exe -sS -c $cookie -b $cookie -X POST "$base/api/login" `
    -H 'Accept: application/json' `
    -H 'Content-Type: application/json' `
    -H "X-CSRF-TOKEN: $csrf" `
    --data $loginBody
$csrf = ($login | ConvertFrom-Json).csrf_token

# GET: consultar cuentas abiertas
curl.exe -i -b $cookie -H 'Accept: application/json' "$base/api/cuentas"

# POST: crear pedido (usa un producto activo existente)
$orderBody = '{"id":"pedido-demo","mesa":1,"estado":"En cocina","items":[{"platoId":"arepa-choclo","cantidad":1}]}'
curl.exe -i -c $cookie -b $cookie -X POST "$base/api/pedidos" `
    -H 'Accept: application/json' `
    -H 'Content-Type: application/json' `
    -H "X-CSRF-TOKEN: $csrf" `
    --data $orderBody

# PUT: actualizar un pedido existente que siga abierto
$replacementBody = '{"id":"pedido-demo","mesa":2,"estado":"En cocina","items":[{"platoId":"arepa-choclo","cantidad":2}]}'
curl.exe -i -c $cookie -b $cookie -X PUT "$base/api/pedidos/pedido-demo" `
    -H 'Accept: application/json' `
    -H 'Content-Type: application/json' `
    -H "X-CSRF-TOKEN: $csrf" `
    --data $replacementBody

# DELETE: cancelar una reserva existente (no elimina el registro)
curl.exe -i -c $cookie -b $cookie -X DELETE "$base/api/reservas/reserva-demo" `
    -H 'Accept: application/json' `
    -H "X-CSRF-TOKEN: $csrf"
```

La creación de pedidos acepta Administrador o Mesero; el PUT de ejemplo debe ejecutarlo el propietario del pedido o un Administrador. El DELETE de reserva requiere Administrador o Mesero. Para probar permisos con Chef, usa la misma secuencia de sesión/login con su usuario; las rutas administrativas devolverán 403.

## Pruebas

Ejecuta las nuevas pruebas REST con:

```powershell
php artisan test --filter=RestEndpointsTest
```

La suite completa se ejecuta con:

```powershell
php artisan test
```
