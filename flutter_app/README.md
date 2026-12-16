# Cliente Flutter

Este cliente Android/Web consume la sesión y el endpoint de resumen de la API Laravel. La autenticación existente usa sesión Laravel y CSRF; no requiere agregar tokens ni credenciales al código fuente.

## Preparar Windows sin Android Studio ni emulador

Se necesita el SDK Flutter para compilar y ejecutar Dart. Para Android, instala únicamente un JDK 17 y las herramientas de línea de comandos del Android SDK; no instales Android Studio ni imágenes de emulador. En VS Code instala las extensiones **Dart** y **Flutter** (también aparecen como recomendaciones al abrir el repositorio).

1. Instala Flutter siguiendo la guía oficial de Windows y agrega la carpeta `flutter\bin` al `PATH` del usuario.
2. Instala JDK 17 y las **Android SDK Command-line Tools** desde la página oficial de Android Developers. En el SDK Manager por línea de comandos instala `platform-tools`, la plataforma Android y `build-tools` que pida el `android/app/build.gradle.kts` generado por Flutter.
3. Configura `ANDROID_HOME` con la ruta del SDK, agrega `%ANDROID_HOME%\platform-tools` y `%ANDROID_HOME%\cmdline-tools\latest\bin` al `PATH`, y ejecuta:

   ```powershell
   flutter config --android-sdk "$env:ANDROID_HOME"
   flutter doctor --android-licenses
   flutter doctor -v
   ```

4. Genera los archivos estándar de plataforma con la versión de Flutter instalada (solo la primera vez). El script crea una plantilla temporal y copia solo Android/Web, sin reemplazar el código de `lib/` ni el `pubspec.yaml`:

   ```powershell
   Set-Location .\flutter_app
   .\bootstrap-platforms.ps1
   flutter pub get
   ```

   Flutter crea los archivos nativos/web y el wrapper de Gradle que corresponden a esa versión del SDK.

5. Activa **Opciones de desarrollador** y **Depuración USB** en el teléfono, conéctalo por cable y acepta la autorización. Comprueba la conexión:

   ```powershell
   adb devices
   ```

## Ejecutar Android por USB

Desde la raíz del repositorio, inicia Laravel en una terminal:

```powershell
php artisan serve --host=0.0.0.0 --port=8000
```

En otra terminal, redirige el puerto del backend por USB e inicia Flutter:

```powershell
adb reverse tcp:8000 tcp:8000
Set-Location .\flutter_app
flutter run --dart-define=API_BASE_URL=http://127.0.0.1:8000
```

El permiso HTTP sin cifrar solo está habilitado en el manifiesto Android de depuración. Para producción, usa HTTPS y una configuración segura de red.

## Probar Web en el teléfono con QR

Para Web el teléfono y el portátil deben estar en la misma red Wi-Fi. El QR de la app abre la dirección local de Flutter Web en el navegador; **no instala una APK**. En PowerShell ejecuta `ipconfig` y usa la dirección IPv4 del adaptador Wi-Fi:

```powershell
# Terminal 1, desde la raíz del repositorio:
php artisan serve --host=0.0.0.0 --port=8000

# Terminal 2, desde la raíz del repositorio:
Set-Location .\flutter_app
flutter run -d web-server --web-hostname=0.0.0.0 --web-port=5000 `
  --dart-define=API_BASE_URL=http://192.168.1.25:8000
```

Reemplaza `192.168.1.25` por la IPv4 real del portátil. Abre `http://192.168.1.25:5000` en el navegador del portátil y toca el icono QR; luego escanéalo con el teléfono. Permite los puertos 5000 y 8000 solo en la red privada de Windows si el firewall lo solicita. No expongas este servidor de desarrollo a redes públicas.

La configuración CORS del backend permite solicitudes con cookies solo desde loopback y direcciones IPv4 privadas por HTTP para este flujo local. Mantén `SESSION_DOMAIN` sin configurar y `SESSION_SECURE_COOKIE` desactivado en el entorno local HTTP.

## VS Code

En **Terminal > Run Task**, elige:

- `Laravel: API en red local` para iniciar el backend.
- `Flutter: Android por USB` después de ejecutar `adb reverse tcp:8000 tcp:8000`.
- `Flutter: Web y QR en red local`; VS Code pedirá la IPv4 local del portátil.

## Comprobaciones

Desde `flutter_app`:

```powershell
flutter analyze
flutter test
flutter build web
```

Para comprobar la compilación Android con el teléfono conectado:

```powershell
flutter build apk --debug
```
