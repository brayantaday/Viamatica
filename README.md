# Prueba técnica - Viamatica

Aplicación full stack para gestión de usuarios con:

- **Backend:** Laravel 13 + Sanctum
- **Frontend:** React + Vite
- **Base de datos:** MySQL (`viamatica_db`)

Incluye autenticación, roles, menú por permisos, gestión de usuarios/personas,
perfil, dashboard y carga masiva por archivo.

---

## 1) Requisitos previos

Instala en tu equipo:

- PHP **8.3+**
- Composer **2+**
- Node.js **20+** y npm
- MySQL **8+** (o compatible)

Extensiones PHP requeridas por el proyecto (incluida la carga masiva XLSX):

- `mbstring`
- `xml`
- `zip`
- `gd`
- `pdo_mysql`

---

## 2) Estructura del repositorio

- [backend/](/Users/brayan/Developer/GitHub/Viamatica/backend): API Laravel
- [frontend/](/Users/brayan/Developer/GitHub/Viamatica/frontend): interfaz React

---

## 3) Instalación y configuración

### 3.1 Backend

Desde [backend/](/Users/brayan/Developer/GitHub/Viamatica/backend):

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configura en `.env` tu conexión MySQL (base sugerida para la prueba):

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=viamatica_db
DB_USERNAME=tu_usuario
DB_PASSWORD=tu_clave
```

Ejecuta migraciones y seeders:

```bash
php artisan migrate
php artisan db:seed
```

Levanta el backend:

```bash
php artisan serve
```

API disponible por defecto en: `http://127.0.0.1:8000`

### 3.2 Frontend

Desde [frontend/](/Users/brayan/Developer/GitHub/Viamatica/frontend):

```bash
npm install
npm run dev
```

Frontend disponible por defecto en: `http://localhost:5173`

> En desarrollo, Vite redirige `/api` al backend.

---

## 4) Cuentas de demostración

Para facilitar la evaluación, el seeder crea dos cuentas **ficticias** en
entornos de desarrollo:

| Rol | Usuario | Contraseña |
| --- | --- | --- |
| Administrador | `AdminDemo1` | `DemoAdmin123!` |
| Usuario | `UsuarioDemo1` | `DemoUsuario123!` |

Comportamiento del seeder:

- Se ejecuta con `php artisan db:seed` cuando `APP_ENV` es `local` o `testing`.
- No se ejecuta en otros entornos.
- Si la cuenta ya existe, **no** sobreescribe contraseña, estado ni roles.
- Si identificación, usuario o correo ya están reservados (incluyendo
  registros eliminados lógicamente), se informa conflicto y no crea esa cuenta.

Seeder relacionado:
[UsuariosDemostracionSeeder.php](/Users/brayan/Developer/GitHub/Viamatica/backend/database/seeders/UsuariosDemostracionSeeder.php)

---

## 5) Funcionalidades implementadas

### Autenticación

- Login por usuario o correo.
- Token Bearer con Sanctum.
- Sesión única: un inicio nuevo revoca la sesión anterior.
- Bloqueo al tercer intento fallido.
- Cierre de sesión con revocación del token.
- Recuperación y restablecimiento de contraseña.

### Roles y menú

- Roles base: `Administrador` y `Usuario`.
- Menú dinámico por rol desde base de datos.
- Opciones de administrador: Inicio, Mi perfil, Dashboard, Usuarios, Carga masiva.
- Opciones de usuario: Inicio, Mi perfil.

### Gestión de personas y usuarios

- CRUD de personas.
- CRUD de usuarios comunes (excluye administrar cuentas con rol Administrador).
- Estado de cuenta: activo, inactivo, bloqueado.
- Generación automática de correo en altas de usuarios.

### Mi perfil

- Edición de usuario y datos personales del autenticado.
- Correo e identificación en solo lectura.

### Dashboard (solo administrador)

- Totales por estado de cuenta.
- Sesiones vigentes.
- Intentos de acceso rechazados.

### Carga masiva

- Entrada por **CSV UTF-8** o **XLSX**.
- Encabezado obligatorio:
  `nombres,apellidos,identificacion,fecha_nacimiento,usuario,contrasena`
- Procesamiento parcial: fila válida se registra, fila inválida se reporta.
- Límites:
  - archivo hasta 2 MB
  - máximo 1000 filas de datos
  - XLSX con una sola hoja, seis columnas, sin fórmulas
  - hasta 20 MB descomprimido para XLSX

---

## 6) Eliminación lógica y reserva de datos

Se implementó eliminación lógica (`soft delete`) para personas y usuarios:

- No se eliminan físicamente los registros.
- Al eliminar un usuario se revocan sus sesiones activas y tokens.
- Se eliminan solicitudes pendientes de recuperación de contraseña del usuario.
- Usuario, correo e identificación quedan reservados y no se reutilizan.
- La carga masiva reporta esos casos como conflicto.

---

## 7) Alcance decidido para administradores

Como el enunciado no define una política de administración de administradores,
se dejó documentada esta decisión:

- Se entrega un administrador inicial de demostración por seeder.
- La interfaz administra cuentas comunes.
- No se implementó en UI la asignación/revocación del rol Administrador.

Esto evita ambigüedad y mantiene el alcance alineado con la prueba.

---

## 8) Endpoints principales (resumen)

- `POST /api/auth/login`
- `POST /api/auth/logout`
- `POST /api/auth/recuperar-contrasena`
- `POST /api/auth/restablecer-contrasena`
- `GET /api/menu`
- `GET /api/perfil`
- `PUT /api/perfil`
- `GET /api/dashboard` (admin)
- `GET|POST|PATCH|DELETE /api/personas` (admin)
- `GET|POST|PATCH|DELETE /api/usuarios` (admin)
- `POST /api/carga-masiva` (admin)

---

## 9) Pruebas y validación

### Backend

Desde [backend/](/Users/brayan/Developer/GitHub/Viamatica/backend):

```bash
php artisan test
```

### Frontend

Desde [frontend/](/Users/brayan/Developer/GitHub/Viamatica/frontend):

```bash
npm test
npm run build
npm run lint
```

---

## 10) Notas de seguridad para la prueba

- Las cuentas de demostración son solo para entorno local/testing.
- La plantilla de carga masiva contiene contraseñas: manejarla como información
  sensible y eliminarla después de usarla.
- En frontend se usa `sessionStorage`; para producción se recomienda migrar a
  una estrategia endurecida (cookie `HttpOnly`, CSRF y CSP).

---

## 11) Documentación adicional

- Backend base: [backend/README.md](/Users/brayan/Developer/GitHub/Viamatica/backend/README.md)
- Frontend: [frontend/README.md](/Users/brayan/Developer/GitHub/Viamatica/frontend/README.md)

---

## 12) Evidencias

Las capturas de la carpeta [evidencias/](evidencias/) se muestran a continuación:

### Bienvenida después de iniciar sesión

![Bienvenida después de iniciar sesión](evidencias/Bienvenida.png)

### Menú del administrador

![Menú del administrador](evidencias/Menu%20administrador.png)

### Menú del usuario

![Menú del usuario](evidencias/Menu%20usuario.png)

### Mi perfil

![Mi perfil](evidencias/Mi%20perfil.png)

### Gestión de usuarios

![Gestión de usuarios](evidencias/Usuarios.png)

### Dashboard

![Dashboard](evidencias/Dashboard.png)

### Carga masiva

![Carga masiva](evidencias/Carga%20masiva.png)

### Creación del frontend

![Creación del frontend](evidencias/creacion%20frontend.png)

### Creación del backend

![Creación del backend](evidencias/creacion%20backend.png)
