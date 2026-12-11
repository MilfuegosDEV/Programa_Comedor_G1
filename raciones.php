<?php
/* Módulo de Raciones servidas: raciones por menú (descuentan inventario) y desperdicios */
$titulo       = 'Raciones servidas';
$paginaActiva = 'raciones';
$scripts      = ['assets/js/api.js', 'assets/js/raciones.js'];

require __DIR__ . '/includes/encabezado.php';
?>

<!-- Registro de raciones: descuenta del inventario los ingredientes de la receta -->
<?php if ($puedeEditar): ?>
<div class="tarjeta">
    <h2>Registrar raciones servidas</h2>

    <label for="menu-racion">Menú</label>
    <br>
    <select id="menu-racion"></select>
    <br>

    <label for="cantidad-raciones">Raciones servidas</label>
    <br>
    <input type="number" id="cantidad-raciones" min="1" step="1">
    <br>

    <p class="ayuda">Al guardar, el inventario se descuenta automáticamente según la receta de cada platillo del menú.</p>

    <button id="btn-raciones" onclick="registrarRaciones()">Registrar raciones</button>

    <p id="mensaje-raciones" class="mensaje"></p>
</div>

<!-- Registro de desperdicio -->
<div class="tarjeta">
    <h2>Registrar desperdicio</h2>

    <label for="producto-desperdicio">Producto</label>
    <br>
    <select id="producto-desperdicio"></select>
    <br>

    <label for="cantidad-desperdicio">Cantidad</label>
    <br>
    <input type="number" id="cantidad-desperdicio" min="0" step="0.01">
    <br>

    <label for="fecha-desperdicio">Fecha</label>
    <br>
    <input type="date" id="fecha-desperdicio">
    <br>

    <label for="motivo-desperdicio">Motivo</label>
    <br>
    <select id="motivo-desperdicio"></select>
    <br>

    <label for="detalle-desperdicio">Detalle <span class="nota">(opcional)</span></label>
    <br>
    <input type="text" id="detalle-desperdicio" maxlength="255">
    <br>

    <button id="btn-desperdicio" onclick="registrarDesperdicio()">Registrar desperdicio</button>

    <p id="mensaje-desperdicio" class="mensaje"></p>
</div>
<?php endif; ?>

<!-- Historial de raciones -->
<div class="tarjeta tarjeta-ancha">
    <h2>Raciones registradas</h2>
    <p id="mensaje-historial" class="mensaje"></p>
    <div class="tabla-contenedor">
        <table>
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Tiempo de comida</th>
                    <th>Platillos</th>
                    <th>Raciones</th>
                    <th>Registrado por</th>
                </tr>
            </thead>
            <tbody id="cuerpo-raciones"></tbody>
        </table>
    </div>
</div>

<!-- Historial de desperdicios -->
<div class="tarjeta tarjeta-ancha">
    <h2>Desperdicios recientes</h2>
    <div class="tabla-contenedor">
        <table>
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Producto</th>
                    <th>Cantidad</th>
                    <th>Motivo</th>
                    <th>Detalle</th>
                </tr>
            </thead>
            <tbody id="cuerpo-desperdicios"></tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/pie.php'; ?>
