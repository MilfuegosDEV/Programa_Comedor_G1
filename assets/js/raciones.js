// Módulo de Raciones servidas y desperdicios: los datos vienen de MySQL por
// medio de api/raciones.php

function mostrarRaciones(raciones){
    let cuerpo = document.getElementById("cuerpo-raciones");
    cuerpo.innerHTML = "";

    if(raciones.length == 0){
        let fila = document.createElement("tr");
        let celda = crearCelda("Todavía no hay raciones registradas.");
        celda.colSpan = 5;
        fila.appendChild(celda);
        cuerpo.appendChild(fila);
        return;
    }

    raciones.forEach(function(racion){
        let fila = document.createElement("tr");
        fila.appendChild(crearCelda(racion.fecha));
        fila.appendChild(crearCelda(racion.tiempo));
        fila.appendChild(crearCelda(racion.platillos));
        fila.appendChild(crearCelda(racion.raciones));
        fila.appendChild(crearCelda(racion.registro));
        cuerpo.appendChild(fila);
    });
}

function mostrarDesperdicios(desperdicios){
    let cuerpo = document.getElementById("cuerpo-desperdicios");
    cuerpo.innerHTML = "";

    if(desperdicios.length == 0){
        let fila = document.createElement("tr");
        let celda = crearCelda("Todavía no hay desperdicios registrados.");
        celda.colSpan = 5;
        fila.appendChild(celda);
        cuerpo.appendChild(fila);
        return;
    }

    desperdicios.forEach(function(d){
        let fila = document.createElement("tr");
        fila.appendChild(crearCelda(d.fecha));
        fila.appendChild(crearCelda(d.producto));
        fila.appendChild(crearCelda(formatoCantidad(d.cantidad) + " " + d.unidad));
        fila.appendChild(crearCelda(d.motivo));
        fila.appendChild(crearCelda(d.detalle || "—"));
        cuerpo.appendChild(fila);
    });
}

// Pinta todo lo que devuelve api/raciones.php
function actualizarPantalla(resultado){
    mostrarRaciones(resultado.raciones);
    mostrarDesperdicios(resultado.desperdicios);

    if(document.getElementById("menu-racion")){
        llenarSelect("menu-racion", resultado.menus, "id_menu", "texto");

        // Si no hay menús pendientes se avisa para que el usuario sepa qué hacer
        if(resultado.menus.length == 0){
            let select = document.getElementById("menu-racion");
            select.options[0].textContent = "No hay menús pendientes (cree uno en Menús)";
        }
    }
}

async function registrarRaciones(){
    let idMenu = document.getElementById("menu-racion").value;
    let cantidadTexto = document.getElementById("cantidad-raciones").value;

    if(idMenu == "" || cantidadTexto.trim() == ""){
        mostrarMensajeEn("mensaje-raciones", "Debe seleccionar el menú e indicar la cantidad de raciones.", false);
        return;
    }

    let cantidad = Number(cantidadTexto);
    if(isNaN(cantidad) || cantidad < 1 || cantidad != Math.floor(cantidad)){
        mostrarMensajeEn("mensaje-raciones", "La cantidad de raciones debe ser un número entero mayor que cero.", false);
        return;
    }

    let boton = document.getElementById("btn-raciones");
    bloquearBoton(boton, true);
    try{
        let resultado = await llamarApi("api/raciones.php", {
            accion: "raciones",
            id_menu: Number(idMenu),
            cantidad: cantidad
        });

        document.getElementById("cantidad-raciones").value = "";
        actualizarPantalla(resultado);
        mostrarMensajeEn("mensaje-raciones", resultado.mensaje, true);
    }catch(error){
        mostrarMensajeEn("mensaje-raciones", error.message, false);
    }
    bloquearBoton(boton, false);
}

async function registrarDesperdicio(){
    let idProducto = document.getElementById("producto-desperdicio").value;
    let cantidadTexto = document.getElementById("cantidad-desperdicio").value;
    let fecha = document.getElementById("fecha-desperdicio").value;
    let motivo = document.getElementById("motivo-desperdicio").value;
    let detalle = document.getElementById("detalle-desperdicio").value.trim();

    if(idProducto == "" || cantidadTexto.trim() == "" || fecha == "" || motivo == ""){
        mostrarMensajeEn("mensaje-desperdicio", "Debe seleccionar el producto, la cantidad, la fecha y el motivo.", false);
        return;
    }

    let cantidad = Number(cantidadTexto);
    if(isNaN(cantidad) || cantidad <= 0){
        mostrarMensajeEn("mensaje-desperdicio", "La cantidad debe ser un número mayor que cero.", false);
        return;
    }

    if(fecha > fechaEnDias(0)){
        mostrarMensajeEn("mensaje-desperdicio", "La fecha no puede ser futura.", false);
        return;
    }

    let boton = document.getElementById("btn-desperdicio");
    bloquearBoton(boton, true);
    try{
        let resultado = await llamarApi("api/raciones.php", {
            accion: "desperdicio",
            id_producto: Number(idProducto),
            cantidad: cantidad,
            fecha: fecha,
            motivo: motivo,
            detalle: detalle
        });

        document.getElementById("producto-desperdicio").value = "";
        document.getElementById("cantidad-desperdicio").value = "";
        document.getElementById("motivo-desperdicio").value = "";
        document.getElementById("detalle-desperdicio").value = "";

        actualizarPantalla(resultado);
        mostrarMensajeEn("mensaje-desperdicio", resultado.mensaje, true);
    }catch(error){
        mostrarMensajeEn("mensaje-desperdicio", error.message, false);
    }
    bloquearBoton(boton, false);
}

// Inicio de la página
async function iniciarRaciones(){
    try{
        let resultado = await llamarApi("api/raciones.php");

        if(document.getElementById("producto-desperdicio")){
            llenarSelect("producto-desperdicio", resultado.productos, "id_producto", "nombre");

            // El servidor manda los motivos como {CLAVE: "Texto"}
            let motivos = Object.keys(resultado.motivos).map(function(clave){
                return {id: clave, texto: resultado.motivos[clave]};
            });
            llenarSelect("motivo-desperdicio", motivos, "id", "texto");
            document.getElementById("fecha-desperdicio").value = fechaEnDias(0);
        }

        actualizarPantalla(resultado);
    }catch(error){
        mostrarMensajeEn("mensaje-historial", error.message, false);
    }
}

iniciarRaciones();
