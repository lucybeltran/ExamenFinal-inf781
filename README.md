# SecureWallet — Billetera Electrónica Segura

Proyecto Integrador de Seguridad de Software (INF781) - Carrera de Ingeniería Informática, Universidad Autónoma Tomás Frías (UATF).

## 🚀 Descripción del Proyecto

`SecureWallet` es una aplicación financiera completa compuesta por un Backend (API REST en Laravel 13) y un Frontend (SPA en React + Vite). Permite a los usuarios registrarse, recargar saldo, consultar estados, realizar transferencias con doble confirmación y validación TOTP, y gestionar el acceso a través de un rol administrativo con bitácoras de auditoría inmutables.

---

## 🔒 Controles de Seguridad (OWASP Top 10) Implementados

| Control OWASP | Mecanismo de Seguridad en SecureWallet |
|---|---|
| **RS-01 (A01 - Broken Access Control)** | **Protección IDOR/BOLA**: Autorizaciones a nivel de objeto implementadas mediante **Laravel Policies** vinculadas al usuario autenticado. No se exponen ni aceptan claves primarias secuenciales, utilizándose **UUIDs v4** públicos generados con el trait nativo `HasUuids` de Laravel. |
| **RS-02 (A01 - Broken Access Control)** | **RBAC (USER, ADMIN)**: Middleware a nivel de enrutamiento del servidor (`RoleMiddleware`) bloqueando el acceso a endpoints administrativos. |
| **RS-03 (A02 - Cryptographic Failures)** | **Criptografía de Datos**: Contraseñas cifradas con `bcrypt` (cost=12). Claves TOTP/MFA cifradas en base de datos usando `Crypt::encryptString()` (AES-256-CBC con `APP_KEY`). Datos sensibles omitidos a través de Eloquent `$hidden` y **API Resources**. |
| **RS-04 (A03 - Injection)** | **Prevención de Inyección & Mass Assignment**: Consultas parametrizadas a través del ORM Eloquent. Validación de campos obligatorios en el servidor mediante **Form Requests** de Laravel con tipado riguroso. |
| **RS-05 (A04 - Insecure Design)** | **Consistencia Financiera & Clave de Idempotencia**: Transferencias atómicas envueltas en `DB::transaction()`. Bloqueo pesimista de billeteras emisor/receptor mediante `lockForUpdate()` con ordenamiento de IDs para prevenir *deadlocks*. Implementación de cabecera obligatoria `Idempotency-Key` (UUID v4) para evitar cobros dobles. |
| **RS-06 (A05 - Security Misconfiguration)** | **CORS & Hardening**: Cabeceras de seguridad inyectadas vía `SecurityHeadersMiddleware` (CSP restrictivo, X-Frame-Options DENY, no-sniff, etc.). CORS configurado en `config/cors.php` restringiendo el origen al frontend React y permitiendo credenciales. Variables sensibles en `.env` (fuera del control de versiones). |
| **RS-07 (A07 - Auth Failures)** | **Rotación de Refresh Tokens**: Emisión de Access Token de vida corta (15 min) y Refresh Token persistente en cookie **HttpOnly + Secure + SameSite=Strict**. Mecanismo de rotación atómica y detección de reutilización: la presentación de un token revocado invalida automáticamente toda la sesión (familia entera) y registra la alerta. |
| **RS-08 (A07 - Auth Failures)** | **Rate Limiting & CAPTCHA**: Límite de 5 peticiones/minuto en login/refresh, y 10 peticiones/minuto en transferencias. CAPTCHA simple simulado en el formulario de registro. |
| **RS-09 (A09 - Logging & Monitoring)** | **Bitácora Inmutable**: Tabla append-only `audit_logs` que registra dirección IP, User-Agent, eventos principales (Logins, Bloqueos, MFA, Transacciones) y marcas de tiempo, consultables solo por `ADMIN`. |
| **RS-10 (XSS / CSRF)** | **Defensas Transversales**: React escapa la salida de datos por defecto (evita XSS). Las cookies de sesión están firmadas, encriptadas y con políticas `SameSite=Strict` (evita CSRF). |

---

## 🔑 Credenciales y Datos de Demo

Al ejecutar los seeders, se poblarán las siguientes cuentas por defecto en PostgreSQL:

| Rol | Correo Electrónico | Contraseña | MFA (Google Authenticator) |
|---|---|---|---|
| **ADMIN** | `admin@securewallet.com` | `Admin@2026Secure!` | Inactivo |
| **USER 1** | `maria@securewallet.com` | `User1@2026Secure!` | **Activo** (Semilla TOTP: `3VZHU2MHDUOYL5NT`) |
| **USER 2** | `carlos@securewallet.com` | `User2@2026Secure!` | **Activo** (Semilla TOTP: `BZFMDNOCFYD52GFA`) |

> [!TIP]
> Puedes importar las semillas TOTP en la aplicación móvil Google Authenticator o usar un validador TOTP web (como [totp.app](https://totp.app)) introduciendo el secreto para generar los códigos de 6 dígitos requeridos al iniciar sesión o confirmar transferencias > 500 Bs.

---

## 🛠️ Instrucciones de Instalación y Despliegue

### Requisitos Previos
* PHP 8.3 o superior.
* Node.js 20 o superior y NPM.
* Base de datos PostgreSQL con clave de acceso 'admin' (o ajustarla en el `.env`).

### 1. Configuración del Backend (Laravel 13 API)
```bash
# Entrar al directorio
cd backend

# Instalar dependencias
composer install

# Copiar configuración de entorno
cp .env.example .env

# Generar clave de aplicación
php artisan key:generate

# Generar firma de tokens JWT
php artisan jwt:secret --force

# Crear base de datos PostgreSQL (si no la creaste previamente)
# Nombre de BD: securewallet
# Servidor: 127.0.0.1, Puerto: 5432, Usuario: postgres, Contraseña: admin

# Ejecutar migraciones e insertar datos semilla (seeders)
php artisan migrate:fresh --seed

# Iniciar servidor local (correrá en http://localhost:8000)
php artisan serve
```

### 2. Configuración del Frontend (React Vite SPA)
```bash
# Entrar al directorio
cd ../frontend

# Instalar dependencias
npm install

# Iniciar servidor de desarrollo (correrá en http://localhost:5173)
npm run dev
```

---

## 📬 Colección de Endpoints (Postman)

El archivo de la colección exportada se encuentra en la raíz del repositorio:
- [INF781FINAL.json](file:///c:/Users/LENOVO/Documents/7mo%20semestre/INF%20781/examen_final781/INF781FINAL.json)

Puedes importarlo en Postman para probar todos los flujos del backend (Logins, MFA, transferencias, idempotencia y rate limiting).
