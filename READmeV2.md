# Conexión del proyecto a MySQL — lista de cambios

## Pasos para probarlo
1. Copiar los archivos a `C:\xampp\htdocs\Programa_Comedor_G1\` y borrar los de "Eliminar".
2. XAMPP: encender Apache y MySQL.
3. phpMyAdmin → Importar → `database/schema.sql` (crea la base `comedor_g1`; reemplaza la anterior si existe).
4. Abrir `http://localhost/Programa_Comedor_G1/` → entrar con `encargado1@comedor.test` / `Comedor2026!`.
   (Los otros usuarios de prueba están en el README.)

## NUEVOS
- database/schema.sql                  Su schema + columna `inventario.fecha_vencimiento` + fechas de ejemplo
- includes/bd.php                      Conexión PDO: `bd()`
- includes/auth.php                    Sesión, roles, centro activo, CSRF
- includes/errores.php                 `ReglaNegocio` y `falloFatal()`
- includes/config.local.php.ejemplo    Para cambiar usuario/clave de MySQL sin tocar bd.php
- includes/modelos/inventario.php      `aplicarMovimiento()` (único lugar que cambia el stock), alertas, existencias
- includes/modelos/compras.php         Proveedores y compras
- includes/modelos/raciones.php        Raciones (descuento por receta) y desperdicios
- api/_inicio.php                      Base común de los endpoints JSON
- api/inventario.php, api/proveedores.php, api/compras.php, api/raciones.php, api/catalogos.php
- assets/js/api.js                     `llamarApi()` (fetch) y funciones compartidas (reemplaza datos-ejemplo.js)
- assets/js/raciones.js                JavaScript del módulo de raciones
- logout.php, cambiar_centro.php, descargar_reporte.php
- reportes_generados/.htaccess         Impide abrir los .txt directo desde el navegador

## MODIFICADOS
- login.php                  Login real (correo + contraseña de la tabla `usuarios`)
- index.php                  Redirige según haya sesión
- includes/encabezado.php    Exige sesión, muestra usuario/rol/centro, selector de centro (supervisor), `$puedeEditar`
- includes/reportes.php      Consultas a MySQL (ya no usa datos.php)
- reportes.php, generar_reporte.php   Usan el usuario y centro de la sesión
- beneficiarios.php          De `$_SESSION` a la tabla `beneficiarios` (mismo estilo de formularios); niveles 1°–6° grado y 7°–11° año
- menus.php                  Ahora usa el diseño compartido y las tablas `menus`/`menu_platillos` (fecha + tiempo de comida + platillos del catálogo)
- inventario.php, compras.php   Mismo diseño; ahora con Fetch. Compras agrega "número de factura" y "vencimiento" (opcionales)
- raciones.php               Módulo nuevo: raciones por menú, descuento por receta y desperdicios
- assets/js/inventario.js, assets/js/compras.js   Reescritos con Fetch (misma estructura de funciones)
- assets/css/estilo.css      Solo se AGREGÓ contenido al final (secciones 11 y 12)
- .gitignore                 Agrega `includes/config.local.php`
- README.md                  Instrucciones, usuarios de prueba y estructura actualizadas
- plantilla.php, includes/pie.php, includes/funciones.php   Solo comentarios (ya no mencionan datos-ejemplo.js)

## ELIMINAR (ya no se usan)
- includes/datos.php
- assets/js/datos-ejemplo.js
- assets/js/login.js

## Avisar al equipo (para evitar conflictos al hacer merge)
- Cambió el schema: nueva columna `inventario.fecha_vencimiento`. Todos deben volver a importar `database/schema.sql`.
- Archivos compartidos tocados: `includes/encabezado.php`, `assets/css/estilo.css`, `beneficiarios.php`, `menus.php`,
  `reportes.php`, `includes/reportes.php`. Si alguien más los editó en su rama, revisar el merge con cuidado.
- Los módulos nuevos deben usar `bd()`, `$puedeEditar` e `idCentroActivo()` (ver `plantilla.php`).
