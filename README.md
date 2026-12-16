# Vinotinto

Aplicación web para gestionar pedidos, cocina, reservas y novedades. La interfaz original en HTML, CSS y JavaScript se conserva en `public`; Laravel sirve esas páginas y proporciona la API, autenticación y persistencia MySQL.

## Requisitos

- PHP 8.2 o superior con las extensiones requeridas por Laravel y `pdo_sqlite` para desarrollo local.
- Composer 2.

## Instalación local

Desde la carpeta del proyecto:

```powershell
composer install
Copy-Item .env.example .env
```

La configuración local usa SQLite, así que no necesitas instalar ni iniciar MySQL. Confirma que PHP tenga habilitada la extensión `pdo_sqlite`; el archivo `database/database.sqlite` guarda los datos localmente. Inicializa la aplicación y sus tablas:

```powershell
php artisan key:generate
php artisan migrate --seed
```

Crea las cuentas necesarias con el comando interactivo; las contraseñas se guardan usando el hash de Laravel:

```powershell
php artisan vinotinto:user:create
```

Inicia el servidor de desarrollo y abre la URL indicada:

```powershell
php artisan serve
```

No se incluyen usuarios ni contraseñas predeterminados. Mantén `.env` fuera del control de versiones y configura credenciales seguras para cualquier entorno compartido o de producción.

## Base de datos

Las migraciones y `DatabaseSeeder` son la ruta recomendada para crear las tablas e insertar los roles, las mesas y el menú inicial. Para usar MySQL en otro entorno, configura `DB_CONNECTION=mysql` y los valores `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` en `.env`. Los scripts SQL de `sqls/` se mantienen para instalaciones/manuales MySQL y consultas; no ejecutes `modelo_fisico_14_10_2026.sql` sobre una base que ya inicializaste con migraciones.

## Comprobaciones

```powershell
php artisan route:list
php artisan test
```

## Cliente Flutter

El cliente Flutter Android/Web y el flujo local para Windows están en [flutter_app/README.md](flutter_app/README.md). Usa Flutter con VS Code, herramientas Android por línea de comandos y un teléfono físico conectado por USB; no requiere Android Studio completo ni emulador. El modo web también permite abrir la app en el navegador del teléfono con un QR en la red local.
