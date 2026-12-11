# Programa_Comedor_G1

Sistema de gestión de comedores estudiantiles (PANEA) · SC-502 Ambiente Web Cliente/Servidor · Universidad Fidélitas · Grupo 1.

## Cómo correrlo
1. Copiar la carpeta del proyecto en `C:\xampp\htdocs\`.
2. En el panel de XAMPP encender **Apache** y **MySQL**.
3. Abrir `http://localhost/phpmyadmin`, ir a **Importar**, elegir `database/schema.sql` y presionar **Importar**
   (crea la base `comedor_g1` con sus tablas y datos de prueba; si ya existía, la reemplaza).
4. Abrir `http://localhost/Programa_Comedor_G1/` e iniciar sesión.

Si en su XAMPP el usuario de MySQL no es `root` sin contraseña, copie `includes/config.local.php.ejemplo` como
`includes/config.local.php` y cambie los datos allí (ese archivo no se sube a GitHub).

## Usuarios de prueba (contraseña de todos: `Comedor2026!`)
| Correo                    | Rol        | Centro                       | Qué puede hacer                     |
|---------------------------|------------|------------------------------|-------------------------------------|
| encargado1@comedor.test   | Encargado  | Escuela República de Chile   | Registrar y modificar todo          |
| director1@comedor.test    | Director   | Escuela República de Chile   | Solo consultar                      |
| encargado2@comedor.test   | Encargado  | Liceo de Moravia             | Registrar y modificar (otro centro) |
| director2@comedor.test    | Director   | Liceo de Moravia             | Solo consultar                      |
| supervisor@comedor.test   | Supervisor | Todos (elige en el selector) | Solo consultar                      |

Cada usuario solo ve y modifica los datos de su centro. El supervisor cambia de centro con el selector bajo el menú.

## Estructura de carpetas
```
Programa_Comedor_G1/
├── index.php               Redirige según haya sesión o no
├── login.php               Inicio de sesión (correo + contraseña de la tabla usuarios)
├── logout.php              Cierra la sesión
├── cambiar_centro.php      Selector de centro del supervisor
├── beneficiarios.php       Beneficiarios (formularios PHP + MySQL)
├── menus.php               Menús por fecha y tiempo de comida (formularios PHP + MySQL)
├── inventario.php          Inventario (Fetch a api/inventario.php)
├── compras.php             Compras y proveedores (Fetch a api/compras.php y api/proveedores.php)
├── raciones.php            Raciones servidas y desperdicios (Fetch a api/raciones.php)
├── reportes.php            Reportes (vista con DataTables)
├── generar_reporte.php     Crea el .txt, lo guarda y lo descarga
├── descargar_reporte.php   Descarga un .txt guardado (exige sesión y centro correcto)
├── plantilla.php           PLANTILLA para crear módulos nuevos
│
├── api/                    Endpoints que responden JSON (los llama el JavaScript con fetch)
│   ├── _inicio.php         Sesión, rol, CSRF y formato de respuesta comunes
│   └── inventario.php, proveedores.php, compras.php, raciones.php, catalogos.php
│
├── includes/               Piezas PHP que se reutilizan (no se abren directo)
│   ├── bd.php              Conexión a MySQL con PDO: bd()
│   ├── auth.php            Sesión, roles, centro activo y protección CSRF
│   ├── errores.php         ReglaNegocio (mensajes para el usuario) y falloFatal()
│   ├── encabezado.php      <head>, menú, usuario conectado y selector de centro
│   ├── pie.php             Pie de página y carga de scripts
│   ├── funciones.php       Ayudas: e(), colones(), fechaCorta()...
│   ├── reportes.php        Lógica de los reportes (consultas a MySQL)
│   └── modelos/            Consultas y reglas de negocio con transacciones
│       ├── inventario.php  aplicarMovimiento(): ÚNICO lugar que cambia el stock
│       ├── compras.php     Proveedores y compras
│       └── raciones.php    Raciones (descuentan por receta) y desperdicios
│
├── assets/                 Archivos que descarga el navegador
│   ├── css/estilo.css      Estilos de todo el sitio (colores Fidélitas)
│   ├── js/                 api.js (fetch y ayudas), inventario.js, compras.js, raciones.js, app.js
│   ├── vendor/             jQuery 3.7.1 y DataTables 2.3.8 (locales, sin internet)
│   └── img/
│
├── reportes_generados/     Aquí se guardan los .txt (no se suben a GitHub ni se abren directo)
└── database/schema.sql     Script de MySQL: tablas, vistas y datos de prueba
```

## Cómo funciona la conexión a la base de datos
- **Una sola conexión**: `bd()` en `includes/bd.php` (PDO, consultas preparadas, UTF-8, hora de Costa Rica).
- **El centro nunca viene del navegador**: se toma de la sesión con `idCentroActivo()`.
- **Roles**: solo el `ENCARGADO` puede registrar/modificar (`$puedeEditar` en las páginas, y la API lo vuelve a validar).
- **El inventario solo cambia por `aplicarMovimiento()`** (`includes/modelos/inventario.php`): inserta el movimiento en
  `movimientos_inventario` y actualiza `inventario.cantidad_actual` en la misma transacción. Así compras, raciones,
  desperdicios y movimientos manuales quedan siempre cuadrados.
- **Compras (flujo simplificado)**: se guardan directamente como `APROBADA` y suman al inventario. El flujo con aprobación
  del director (estado `PENDIENTE`) queda para más adelante; el schema ya lo soporta.
- **Raciones**: al registrarlas se descuenta del inventario cada ingrediente de la receta (`platillo_ingredientes`)
  multiplicado por las raciones. Si no alcanza el stock no se registra nada y se indica cuál producto falta.
- **Movimientos manuales** del módulo Inventario se guardan con origen `AJUSTE`.
- **`inventario.fecha_vencimiento`** (columna agregada al schema) guarda el vencimiento más próximo de cada producto
  y alimenta las alertas de "por vencer" (7 días) y "vencido".

## Crear un módulo nuevo
1. Copiar `plantilla.php` con el nombre del módulo (ej. `mi-modulo.php`).
2. Cambiar `$titulo` y `$paginaActiva` (debe coincidir con la clave del menú en `includes/encabezado.php`).
3. Escribir el contenido entre los dos `require`. Ya hay sesión: `$usuario`, `$puedeEditar`, `bd()`, `idCentroActivo()`.
4. Si lleva JavaScript, guardarlo en `assets/js/` y agregarlo a `$scripts` (incluya antes `assets/js/api.js`).
5. Para tablas con búsqueda y orden: `$usarTablas = true;` y `class="tabla--datos"` en la `<table>`.
6. Formularios POST: `<?= campoCsrf() ?>` dentro del `<form>` y `csrfValido($_POST['csrf'])` al procesarlo.

El menú está solo en `includes/encabezado.php`: si se agrega un módulo, se agrega ahí una vez.

## Reportes (.txt)
Consumo, existencias, compras, desperdicio y beneficiarios del centro activo. Se ven en pantalla con DataTables y se
descargan en `.txt` (columnas alineadas, compatible con el Bloc de notas). Cada descarga queda guardada en
`reportes_generados/` y se vuelve a bajar desde la lista "Reportes generados". Por defecto el periodo es de los últimos
90 días; los datos de prueba del schema son de noviembre de 2026, así que para verlos elija ese rango de fechas.
