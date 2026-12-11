// Módulo de Compras y proveedores: los datos vienen de MySQL por medio de
// api/proveedores.php, api/compras.php y api/catalogos.php

let productos = [];
let proveedores = [];
let compras = [];

// Productos agregados a la compra que se está registrando (todavía no se guardan)
let detalleActual = [];

function buscarProducto(idProducto){
    return productos.find(function(p){
        return p.id_producto == idProducto;
    });
}

function calcularTotal(detalle){
    let total = 0;
    detalle.forEach(function(linea){
        total += linea.cantidad * linea.precio_unitario;
    });
    return Number(total.toFixed(2));
}

// Proveedores 
function mostrarProveedores(){
    let cuerpo = document.getElementById("cuerpo-proveedores");
    cuerpo.innerHTML = "";

    proveedores.forEach(function(proveedor){
        let fila = document.createElement("tr");
        fila.appendChild(crearCelda(proveedor.nombre));
        fila.appendChild(crearCelda(proveedor.telefono || "—"));
        cuerpo.appendChild(fila);
    });
}

async function registrarProveedor(){
    let nombre = document.getElementById("nombre-proveedor").value.trim();
    let telefono = document.getElementById("telefono-proveedor").value.trim();

    if(nombre == "" || telefono == ""){
        mostrarMensajeEn("mensaje-proveedor", "Debe llenar el nombre y el teléfono del proveedor.", false);
        return;
    }

    if(!/^[0-9]{8}$/.test(telefono)){
        mostrarMensajeEn("mensaje-proveedor", "El teléfono debe tener exactamente 8 dígitos.", false);
        return;
    }

    let boton = document.getElementById("btn-proveedor");
    bloquearBoton(boton, true);
    try{
        let resultado = await llamarApi("api/proveedores.php", {nombre: nombre, telefono: telefono});
        proveedores = resultado.proveedores;

        document.getElementById("nombre-proveedor").value = "";
        document.getElementById("telefono-proveedor").value = "";

        mostrarProveedores();
        llenarSelect("proveedor", proveedores, "id_proveedor", "nombre");
        mostrarMensajeEn("mensaje-proveedor", resultado.mensaje, true);
    }catch(error){
        mostrarMensajeEn("mensaje-proveedor", error.message, false);
    }
    bloquearBoton(boton, false);
}

// ---------- Detalle de la compra ----------
function mostrarDetalle(){
    let cuerpo = document.getElementById("cuerpo-detalle");
    if(!cuerpo){
        return;
    }
    cuerpo.innerHTML = "";

    detalleActual.forEach(function(linea, posicion){
        let producto = buscarProducto(linea.id_producto);
        let fila = document.createElement("tr");

        fila.appendChild(crearCelda(producto.nombre));
        fila.appendChild(crearCelda(formatoCantidad(linea.cantidad) + " " + producto.unidad_medida));
        fila.appendChild(crearCelda(formatoColones(linea.precio_unitario)));
        fila.appendChild(crearCelda(linea.vencimiento || "—"));
        fila.appendChild(crearCelda(formatoColones(linea.cantidad * linea.precio_unitario)));

        let celdaAccion = document.createElement("td");
        let boton = document.createElement("button");
        boton.textContent = "Quitar";
        boton.onclick = function(){
            quitarDetalle(posicion);
        };
        celdaAccion.appendChild(boton);
        fila.appendChild(celdaAccion);

        cuerpo.appendChild(fila);
    });

    document.getElementById("total-compra").textContent = formatoColones(calcularTotal(detalleActual));
}

function agregarDetalle(){
    let idProducto = document.getElementById("producto-compra").value;
    let cantidadTexto = document.getElementById("cantidad-compra").value;
    let precioTexto = document.getElementById("precio-compra").value;
    let vencimiento = document.getElementById("vencimiento-compra").value;

    if(idProducto == "" || cantidadTexto.trim() == "" || precioTexto.trim() == ""){
        mostrarMensajeEn("mensaje-detalle", "Debe seleccionar el producto e indicar la cantidad y el costo unitario.", false);
        return;
    }

    let cantidad = Number(cantidadTexto);
    let precio = Number(precioTexto);

    if(isNaN(cantidad) || cantidad <= 0 || isNaN(precio) || precio <= 0){
        mostrarMensajeEn("mensaje-detalle", "La cantidad y el costo deben ser números mayores que cero.", false);
        return;
    }

    if(vencimiento != "" && vencimiento < fechaEnDias(0)){
        mostrarMensajeEn("mensaje-detalle", "La fecha de vencimiento no puede ser anterior a hoy.", false);
        return;
    }

    // Una compra solo puede tener una línea por producto
    let repetido = detalleActual.some(function(linea){
        return linea.id_producto == idProducto;
    });
    if(repetido){
        mostrarMensajeEn("mensaje-detalle", "Ese producto ya está en la compra. Quítelo para cambiar su cantidad.", false);
        return;
    }

    detalleActual.push({
        id_producto: Number(idProducto),
        cantidad: cantidad,
        precio_unitario: precio,
        vencimiento: vencimiento
    });

    document.getElementById("producto-compra").value = "";
    document.getElementById("cantidad-compra").value = "";
    document.getElementById("precio-compra").value = "";
    document.getElementById("vencimiento-compra").value = "";

    mostrarDetalle();
    mostrarMensajeEn("mensaje-detalle", "Producto agregado a la compra.", true);
}

function quitarDetalle(posicion){
    detalleActual.splice(posicion, 1);
    mostrarDetalle();
}

// Compras 
function mostrarCompras(){
    let cuerpo = document.getElementById("cuerpo-compras");
    cuerpo.innerHTML = "";

    if(compras.length == 0){
        let fila = document.createElement("tr");
        let celda = crearCelda("Todavía no hay compras registradas.");
        celda.colSpan = 6;
        fila.appendChild(celda);
        cuerpo.appendChild(fila);
        return;
    }

    compras.forEach(function(compra){
        let fila = document.createElement("tr");

        fila.appendChild(crearCelda(compra.fecha));
        fila.appendChild(crearCelda(compra.proveedor));
        fila.appendChild(crearCelda(compra.factura || "—"));
        fila.appendChild(crearCelda(compra.productos));
        fila.appendChild(crearCelda(formatoColones(compra.total)));

        let celdaEstado = crearCelda(compra.estado);
        celdaEstado.className = compra.estado == "Aprobada" ? "estado-ok" : "estado-alerta";
        fila.appendChild(celdaEstado);

        cuerpo.appendChild(fila);
    });
}

async function guardarCompra(){
    let idProveedor = document.getElementById("proveedor").value;
    let fecha = document.getElementById("fecha-compra").value;
    let factura = document.getElementById("factura-compra").value.trim();

    if(idProveedor == "" || fecha == ""){
        mostrarMensajeEn("mensaje-compra", "Debe seleccionar el proveedor y la fecha de la compra.", false);
        return;
    }

    if(fecha > fechaEnDias(0)){
        mostrarMensajeEn("mensaje-compra", "La fecha de la compra no puede ser futura.", false);
        return;
    }

    if(detalleActual.length == 0){
        mostrarMensajeEn("mensaje-compra", "Debe agregar al menos un producto a la compra.", false);
        return;
    }

    let boton = document.getElementById("btn-compra");
    bloquearBoton(boton, true);
    try{
        // El servidor guarda la compra, su detalle y las entradas de inventario en una sola transacción
        let resultado = await llamarApi("api/compras.php", {
            id_proveedor: Number(idProveedor),
            fecha: fecha,
            numero_factura: factura,
            detalle: detalleActual
        });
        compras = resultado.compras;

        detalleActual = [];
        document.getElementById("proveedor").value = "";
        document.getElementById("fecha-compra").value = "";
        document.getElementById("factura-compra").value = "";

        mostrarDetalle();
        mostrarCompras();
        mostrarMensajeEn("mensaje-compra", resultado.mensaje, true);
    }catch(error){
        mostrarMensajeEn("mensaje-compra", error.message, false);
    }
    bloquearBoton(boton, false);
}

// Inicio de la página
async function iniciarCompras(){
    try{
        let catalogos = await llamarApi("api/catalogos.php");
        let historial = await llamarApi("api/compras.php");

        productos = catalogos.productos;
        proveedores = catalogos.proveedores;
        compras = historial.compras;

        llenarSelect("proveedor", proveedores, "id_proveedor", "nombre");
        llenarSelect("producto-compra", productos, "id_producto", "nombre");
        mostrarProveedores();
        mostrarDetalle();
        mostrarCompras();
    }catch(error){
        mostrarMensajeEn("mensaje-compra", error.message, false);
        mostrarMensajeEn("mensaje-proveedor", error.message, false);
    }
}

iniciarCompras();
