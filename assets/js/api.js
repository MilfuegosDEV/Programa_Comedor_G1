// Funciones compartidas por las páginas que hablan con la base de datos
// mediante Fetch (inventario, compras y raciones).
// Reemplaza a datos-ejemplo.js: ya no hay datos de ejemplo en JavaScript,
// todo viene de los archivos de la carpeta api/ (que consultan MySQL).

// ---------- Comunicación con el servidor ----------

function tokenCsrf(){
    let meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : "";
}

// Llama a un archivo de api/.
//   llamarApi("api/inventario.php")          -> GET (consulta)
//   llamarApi("api/inventario.php", datos)   -> POST con los datos en JSON
// Devuelve el JSON de la respuesta. Si algo sale mal lanza un Error con el
// mensaje que se le puede mostrar al usuario.
async function llamarApi(url, datos){
    let opciones = {
        credentials: "same-origin",
        headers: {"X-Requested-With": "fetch"}
    };

    if(datos !== undefined){
        opciones.method = "POST";
        opciones.headers["Content-Type"] = "application/json";
        opciones.headers["X-CSRF-Token"] = tokenCsrf();
        opciones.body = JSON.stringify(datos);
    }

    let respuesta;
    try{
        respuesta = await fetch(url, opciones);
    }catch(error){
        throw new Error("No se pudo conectar con el servidor. Verifique que Apache y MySQL estén iniciados.");
    }

    if(respuesta.status == 401){
        window.location.href = "login.php";
        throw new Error("Su sesión terminó. Inicie sesión de nuevo.");
    }

    let resultado;
    try{
        resultado = await respuesta.json();
    }catch(error){
        throw new Error("El servidor devolvió una respuesta inesperada.");
    }

    if(!respuesta.ok || !resultado.ok){
        throw new Error(resultado.mensaje || "Ocurrió un error. Intente de nuevo.");
    }
    return resultado;
}

// ---------- Fechas y formatos ----------

function formatoFecha(fecha){
    let anio = fecha.getFullYear();
    let mes = String(fecha.getMonth() + 1).padStart(2, "0");
    let dia = String(fecha.getDate()).padStart(2, "0");
    return anio + "-" + mes + "-" + dia;
}

// Devuelve la fecha de hoy +/- cierta cantidad de días: "2026-05-30"
function fechaEnDias(dias){
    let fecha = new Date();
    fecha.setDate(fecha.getDate() + dias);
    return formatoFecha(fecha);
}

function formatoColones(monto){
    return "₡" + Number(monto).toLocaleString("es-CR", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

// 18.9 -> "18,9"   |   35 -> "35"   (hasta 2 decimales, sin ceros de más)
function formatoCantidad(cantidad){
    return Number(cantidad).toLocaleString("es-CR", {maximumFractionDigits: 2});
}

// ---------- Mensajes y elementos de la página ----------

function mostrarMensajeEn(idMensaje, texto, esExito){
    let mensaje = document.getElementById(idMensaje);
    if(!mensaje){
        return;
    }
    mensaje.textContent = texto;
    mensaje.className = esExito ? "mensaje exito" : "mensaje";
}

function crearCelda(texto){
    let celda = document.createElement("td");
    celda.textContent = texto;
    return celda;
}

// Llena un <select> con una opción inicial y las opciones de una lista
function llenarSelect(idSelect, lista, campoId, campoTexto){
    let select = document.getElementById(idSelect);
    if(!select){
        return;
    }
    select.innerHTML = "";

    let inicial = document.createElement("option");
    inicial.value = "";
    inicial.textContent = "Seleccione una opción";
    select.appendChild(inicial);

    lista.forEach(function(elemento){
        let opcion = document.createElement("option");
        opcion.value = elemento[campoId];
        opcion.textContent = elemento[campoTexto];
        select.appendChild(opcion);
    });
}

// Evita enviar dos veces el mismo formulario mientras el servidor responde
function bloquearBoton(boton, bloquear){
    if(boton){
        boton.disabled = bloquear;
    }
}
