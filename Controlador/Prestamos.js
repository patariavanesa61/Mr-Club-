// ===== IDs del HTML =====
const formPrestamo = document.getElementById("formPrestamo");
const selectAsociado = document.getElementById("selectAsociado");
const inputMonto = document.getElementById("montoPrestamo");
const inputPlazo = document.getElementById("plazoMeses");
const inputTasa = document.getElementById("tasaInteres");
const listaPrestamos = document.getElementById("listaPrestamos"); // <tbody> de la tabla de seguimiento

function aNumero(valor, porDefecto = 0) {
    if (typeof valor === "number") {
        return Number.isFinite(valor) ? valor : porDefecto;
    }
    if (valor === null || valor === undefined || valor === "") {
        return porDefecto;
    }
    const limpio = String(valor).replace(/\$/g, "").replace(/\s+/g, "").replace(",", ".");
    const num = Number(limpio);
    return Number.isFinite(num) ? num : porDefecto;
}

function formatoPesos(valor) {
    return aNumero(valor, 0).toLocaleString("es-CO", {
        style: "currency",
        currency: "COP",
        maximumFractionDigits: 0,
    });
}

function calcularPlanPrestamo(valorPrestamo, tasaPorcentajeMensual, numeroCuotas) {
    const monto = aNumero(valorPrestamo, 0);
    const meses = Math.trunc(aNumero(numeroCuotas, 0));
    const tasaMensual = aNumero(tasaPorcentajeMensual, 0) / 100;

    if (monto <= 0 || meses <= 0) {
        return { cuotaMensual: 0, totalAPagar: 0 };
    }

    let cuota;
    if (tasaMensual === 0) {
        cuota = monto / meses;
    } else {
        const factor = Math.pow(1 + tasaMensual, meses);
        cuota = (monto * tasaMensual * factor) / (factor - 1);
    }

    const cuotaRedondeada = Math.round(cuota);
    const totalAPagar = Math.round(cuotaRedondeada * meses);

    return { cuotaMensual: cuotaRedondeada, totalAPagar };
}

async function solicitarApi(url, metodo = "GET", datos) {
    const opciones = {
        method: metodo,
        headers: { "Content-Type": "application/json" },
    };
    if (datos) {
        opciones.body = JSON.stringify(datos);
    }
    const respuesta = await fetch(url, opciones);
    if (respuesta.status === 401) {
        window.location.href = "Login.html";
        throw new Error("Sesión no iniciada");
    }

    const texto = await respuesta.text();
    let resultado;
    try {
        resultado = JSON.parse(texto);
    } catch {
        const limpio = texto.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim();
        throw new Error(limpio || "Respuesta inválida del servidor");
    }

    if (!respuesta.ok || !resultado.success) {
        throw new Error(resultado.mensaje || "Error en la solicitud");
    }
    return resultado;
}

// Asociados en el desplegable
async function cargarAsociados() {
    try {
        const resultado = await solicitarApi("../Modelo/listarAsociados.php");
        resultado.asociados.forEach((asociado) => {
            const opcion = document.createElement("option");
            opcion.value = asociado.idAsociado ?? asociado.id_asociado;
            opcion.textContent = `${asociado.nombres} ${asociado.apellidos} - ${asociado.documento}`;
            selectAsociado.append(opcion);
        });
    } catch (error) {
        alert("Error al cargar los asociados: " + error.message);
    }
}

// Tabla de seguimiento
function crearCelda(texto, clase = "") {
    const celda = document.createElement("td");
    celda.className = clase;
    celda.textContent = texto;
    return celda;
}

function crearBadgeEstado(pagado) {
    const celda = document.createElement("td");
    const badge = document.createElement("span");
    badge.className = pagado ? "badge badge-pagado" : "badge badge-activo";
    badge.textContent = pagado ? "Pagado" : "Activo";
    celda.append(badge);
    return celda;
}

function mostrarPrestamos(prestamos) {
    listaPrestamos.replaceChildren();

    if (!Array.isArray(prestamos) || prestamos.length === 0) {
        const fila = document.createElement("tr");
        const celda = document.createElement("td");
        celda.colSpan = 7;
        celda.className = "sin-datos";
        celda.textContent = "No hay préstamos registrados.";
        fila.append(celda);
        listaPrestamos.append(fila);
        return;
    }

    prestamos.forEach((prestamo) => {
        const valorPrestamo = aNumero(prestamo.valorPrestamo ?? prestamo.valor_prestamo);
        const tasaInteres = aNumero(prestamo.tasaInteres ?? prestamo.tasa_interes);
        const numeroCuotas = aNumero(prestamo.numeroCuotas ?? prestamo.numero_cuotas);
        const cuotasPagadas = aNumero(prestamo.cuotasPagadas ?? prestamo.cuotas_pagadas);
        const totalPagado = aNumero(prestamo.totalPagado ?? prestamo.total_pagado);

        // Si el backend envía cuotaMensual/totalAPagar úsalos; si no, calcúlalos
        const calculado = calcularPlanPrestamo(valorPrestamo, tasaInteres, numeroCuotas);
        const cuotaMensual = prestamo.cuotaMensual != null
            ? aNumero(prestamo.cuotaMensual)
            : calculado.cuotaMensual;
        const totalAPagar = prestamo.totalAPagar != null
            ? aNumero(prestamo.totalAPagar)
            : calculado.totalAPagar;

        const saldo = Math.max(totalAPagar - totalPagado, 0);
        const pagado = totalAPagar > 0 && saldo < 1;

        const fila = document.createElement("tr");
        fila.append(
            crearCelda(prestamo.idPrestamo ?? prestamo.id_prestamo ?? ""),
            crearCelda(`${prestamo.nombres ?? ""} ${prestamo.apellidos ?? ""}`.trim()),
            crearCelda(formatoPesos(valorPrestamo)),
            crearCelda(formatoPesos(cuotaMensual)),
            crearCelda(formatoPesos(saldo)),
            crearCelda(`${cuotasPagadas}/${numeroCuotas}`),
            crearBadgeEstado(pagado)
        );
        listaPrestamos.append(fila);
    });
}

async function cargarPrestamos() {
    try {
        const resultado = await solicitarApi("../Modelo/gestionarPrestamos.php");
        mostrarPrestamos(resultado.prestamos);
    } catch (error) {
        alert("Error al cargar los préstamos: " + error.message);
    }
}

// Registrar préstamo
formPrestamo.addEventListener("submit", async (evento) => {
    evento.preventDefault();

    const datos = {
        idAsociado: Number(selectAsociado.value),
        valorPrestamo: aNumero(inputMonto.value),
        numeroCuotas: Number(inputPlazo.value),
        tasaInteres: aNumero(inputTasa.value),
    };

    if (!datos.idAsociado) {
        alert("Selecciona un asociado");
        return;
    }
    if (!(datos.valorPrestamo > 0)) {
        alert("Ingresa un monto válido");
        return;
    }
    if (!Number.isInteger(datos.numeroCuotas) || datos.numeroCuotas < 1) {
        alert("Ingresa un plazo válido en meses");
        return;
    }
    if (!(datos.tasaInteres >= 0)) {
        alert("Ingresa una tasa de interés válida");
        return;
    }

    const boton = formPrestamo.querySelector("button[type='submit']");
    boton.disabled = true;

    try {
        const resultado = await solicitarApi("../Modelo/gestionarPrestamos.php", "POST", datos);
        formPrestamo.reset();
        await cargarPrestamos();
        alert(resultado.mensaje);
    } catch (error) {
        alert(error.message);
    } finally {
        boton.disabled = false;
    }
});

cargarAsociados();
cargarPrestamos();