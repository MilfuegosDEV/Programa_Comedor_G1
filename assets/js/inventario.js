// Módulo de Inventario: los datos vienen de MySQL por medio de api/inventario.php

let existencias = [];
let movimientos = [];

function mostrarAlertas(){
    let lista = document.getElementById("lista-alertas");
    lista.innerHTML = "";
    let hayAlertas = false;

    existencias.forEach(function(item){
        item.alertas.forEach(function(alerta){
            hayAlertas = true;
            let linea = document.createElement("li");
            linea.className = "estado-alerta";
            linea.textContent = item.nombre + ": " + alerta.toLowerCase() +
                " (" + formatoCantidad(item.cantidad_actual) + " " + item.unidad_medida + ")";
            lista.appendChild(linea);
        });
    });

    if(!hayAlertas){
        let linea = document.createElement("li");
        linea.className = "estado-ok";
        linea.textContent = "No hay alertas por el momento.";
        lista.appendChild(linea);
    }
}

function mostrarInventario(){
    let cuerpo = document.getElementById("cuerpo-inventario");
    cuerpo.innerHTML = "";

    existencias.forEach(function(item){
        let fila = document.createElement("tr");

        fila.appendChild(crearCelda(item.nombre));
        fila.appendChild(crearCelda(formatoCantidad(item.cantidad_actual) + " " + item.unidad_medida));
        fila.appendChild(crearCelda(formatoCantidad(item.stock_minimo) + " " + item.unidad_medida));
        fila.appendChild(crearCelda(item.vencimiento_texto || "—"));

        let celdaEstado = crearCelda(item.alertas.length > 0 ? item.alertas.join(" / ") : "Normal");
        celdaEstado.className = item.alertas.length > 0 ? "estado-alerta" : "estado-ok";
        fila.appendChild(celdaEstado);

        cuerpo.appendChild(fila);
    });
}

function mostrarMovimientos(){
    let cuerpo = document.getElementById("cuerpo-movimientos");
    cuerpo.innerHTML = "";

    if(movimientos.length == 0){
        let fila = document.createElement("tr");
        let celda = crearCelda("Todavía no hay movimientos.");
        celda.colSpan = 5;
        fila.appendChild(celda);
        cuerpo.appendChild(fila);
        return;
    }

    movimientos.forEach(function(mov){
        let fila = document.createElement("tr");

        fila.appendChild(crearCelda(mov.fecha));
        fila.appendChild(crearCelda(mov.producto));
        fila.appendChild(crearCelda(mov.tipo));
        fila.appendChild(crearCelda(mov.origen));
        fila.appendChild(crearCelda(formatoCantidad(mov.cantidad) + " " + mov.unidad));

        cuerpo.appendChild(fila);
    });
}

function actualizarPantalla(resultado){
    existencias = resultado.existencias;
    movimientos = resultado.movimientos;

    mostrarAlertas();
    mostrarInventario();
    mostrarMovimientos();
}

async function registrarMovimiento(){
    let idProducto = document.getElementById("producto").value;
    let tipo = document.getElementById("tipo").value;
    let cantidadTexto = document.getElementById("cantidad").value;
    let vencimiento = document.getElementById("vencimiento").value;

    if(idProducto == "" || tipo == "" || cantidadTexto.trim() == ""){
        mostrarMensajeEn("mensaje", "Debe seleccionar el producto, el tipo de movimiento y la cantidad.", false);
        return;
    }

    let cantidad = Number(cantidadTexto);
    if(isNaN(cantidad) || cantidad <= 0){
        mostrarMensajeEn("mensaje", "La cantidad debe ser un número mayor que cero.", false);
        return;
    }

    if(tipo == "ENTRADA" && vencimiento != "" && vencimiento < fechaEnDias(0)){
        mostrarMensajeEn("mensaje", "La fecha de vencimiento no puede ser anterior a hoy.", false);
        return;
    }

    let boton = document.getElementById("btn-registrar");
    bloquearBoton(boton, true);
    try{
        // La existencia suficiente para una salida la valida el servidor (la base de datos manda)
        let resultado = await llamarApi("api/inventario.php", {
            id_producto: Number(idProducto),
            tipo: tipo,
            cantidad: cantidad,
            vencimiento: vencimiento
        });

        document.getElementById("producto").value = "";
        document.getElementById("tipo").value = "";
        document.getElementById("cantidad").value = "";
        document.getElementById("vencimiento").value = "";

        actualizarPantalla(resultado);
        mostrarMensajeEn("mensaje", resultado.mensaje, true);
    }catch(error){
        mostrarMensajeEn("mensaje", error.message, false);
    }
    bloquearBoton(boton, false);
}

// Inicio de la página
async function iniciarInventario(){
    try{
        let resultado = await llamarApi("api/inventario.php");
        llenarSelect("producto", resultado.existencias, "id_producto", "nombre");
        actualizarPantalla(resultado);
    }catch(error){
        let lista = document.getElementById("lista-alertas");
        lista.innerHTML = "";
        let linea = document.createElement("li");
        linea.className = "estado-alerta";
        linea.textContent = error.message;
        lista.appendChild(linea);
    }
}

iniciarInventario();
