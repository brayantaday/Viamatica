# Frontend

Interfaz React para la prueba técnica. Para iniciar el entorno local:

1. Inicia el backend Laravel en `http://127.0.0.1:8000`.
2. Ejecuta `npm install` si aún no has instalado las dependencias.
3. Ejecuta `npm run dev` y abre la URL indicada por Vite.

Ejecuta `npm test` para las pruebas de la capa de API y `npm run build` para
verificar la compilación.

Vite redirige las solicitudes `/api` al backend en el puerto 8000. Si Laravel
usa otra dirección, modifica el proxy en `vite.config.js` y reinicia Vite.
La configuración del proxy solo aplica al servidor de desarrollo; en un
despliegue, el servidor web debe dirigir `/api` a Laravel.

El inicio de sesión usa tokens Bearer de Sanctum. El token y su vencimiento se
guardan en `sessionStorage`: sobreviven a la recarga de la pestaña, no al cierre
de esta. Al recargar se valida la sesión con el backend. Si el servidor no
está disponible, se ofrece reintentar sin borrar el token. En caso de expiración
o revocación se solicita iniciar sesión otra vez. El cierre de sesión revoca
el token en Laravel antes de quitarlo del navegador.

El menú se consulta en `GET /api/menu` después de iniciar sesión y muestra las
opciones activas de los roles activos del usuario. En Laravel, ejecuta
`php artisan db:seed --class=MenuSeeder` para registrar las opciones iniciales.
El seeder no asigna roles a usuarios existentes ni elimina opciones existentes.
Para las cuentas de demostración y el alcance de la gestión de administradores,
consulta el [README principal](../README.md).
El CRUD asigna el rol `Usuario` a las cuentas nuevas; las cuentas existentes sin
rol deben recibirlo por separado. Desde Usuarios, el administrador puede buscar,
crear, editar, desbloquear y eliminar cuentas comunes. La creación permite
registrar una persona o seleccionar una persona existente sin cuenta. La
eliminación de personas y usuarios es lógica: se conservan los registros y la
auditoría, pero desaparecen de los listados habituales. Al eliminar un usuario
se revocan sus sesiones y su recuperación pendiente; su nombre, correo y
persona, así como la identificación de una persona eliminada, quedan reservados.
No se ofrece restauración desde la interfaz. En Mi perfil
cada usuario puede editar su nombre de usuario, nombres, apellidos y fecha de
nacimiento; el correo y la identificación son de solo lectura. El backend usa
`GET /api/perfil` y `PUT /api/perfil` para consultar y actualizar exclusivamente
al usuario autenticado. El dashboard usa `GET /api/dashboard`, protegido para
administradores, y muestra totales de cuentas (incluidos administradores),
sesiones no revocadas y sin expirar, e intentos de inicio rechazados acumulados.
Estos incluyen eventos `fallido` y `bloqueado`: este último también comprende
intentos contra cuentas bloqueadas o inactivas. No incluye eventos de recuperación.
En Carga masiva, un administrador descarga una plantilla CSV y puede subirla
como CSV UTF-8 o XLSX. Las columnas deben ser `nombres,apellidos,identificacion,
fecha_nacimiento,usuario,contrasena`; fecha opcional en formato AAAA-MM-DD.
Conserva las identificaciones como texto para evitar perder ceros iniciales;
el XLSX se rechaza si alguna identificación es numérica.
El XLSX debe tener una hoja y no contener fórmulas. Límite: 2 MB, 1000 filas y
20 MB de contenido XLSX descomprimido. En CSV, los números de fila del resultado
cuentan registros, por lo que un registro con saltos de línea ocupa un solo
número.

Cada fila válida se crea en una transacción propia junto con su auditoría; las
fallidas se informan por número de fila y no se guardan. Si identificación y
usuario ya corresponden a la misma cuenta, se omite la fila sin actualizarla,
incluso si los demás datos difieren; los datos de registros eliminados y cualquier
otro conflicto se reportan como error. En
caso de interrupción, algunas filas podrían haberse guardado: revisa y vuelve a
subir el archivo para procesar las restantes. El servidor no guarda el archivo
como documento permanente ni devuelve las contraseñas en los resultados. El
archivo original contiene contraseñas y debe compartirse de forma segura y
eliminarse cuando ya no se necesite. El lector XLSX requiere las extensiones PHP
instaladas por las dependencias de Composer, en particular ZIP, XML y GD.

Los tokens en almacenamiento web son accesibles desde JavaScript y, por tanto,
vulnerables ante XSS. Para producción, evaluar una sesión con cookie `HttpOnly`,
protección CSRF y una política de seguridad de contenido.
