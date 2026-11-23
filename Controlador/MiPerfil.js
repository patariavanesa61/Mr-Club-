const formPerfil = document.getElementById("formPerfil");
const mensaje = document.getElementById("mensaje");
const btnGuardar = document.getElementById("btnGuardar");
const btnRestablecer = document.getElementById("btnRestablecer");

let perfilOriginal = null;

function mostrarMensaje(texto, tipo = "success") {
    mensaje.className = `alert alert-${tipo}`;
    mensaje.textContent = texto;
}

function ocultarMensaje() {
    mensaje.className = "d-none";
    mensaje.textContent = "";
}

function obtenerIniciales(nombres, apellidos) {
    const n = (nombres || "").trim().charAt(0).toUpperCase();
    const a = (apellidos || "").trim().charAt(0).toUpperCase();
    return (n + a) || "US";
}

function pintarPerfil(perfil) {
    perfilOriginal = { ...perfil };

    document.getElementById("documento").value = perfil.documento ?? "";
    document.getElementById("nombres").value = perfil.nombres ?? "";
    document.getElementById("apellidos").value = perfil.apellidos ?? "";
    document.getElementById("email").value = perfil.email ?? "";

    document.getElementById("avatarIniciales").textContent = obtenerIniciales(perfil.nombres, perfil.apellidos);
    document.getElementById("resumenNombre").textContent = `${perfil.nombres ?? ""} ${perfil.apellidos ?? ""}`.trim();
    document.getElementById("resumenEmail").textContent = perfil.email ?? "—";
    document.getElementById("resumenDocumento").textContent = perfil.documento ?? "—";
    document.getElementById("resumenRol").textContent = perfil.rol ?? "Asociado";
}

async function solicitarApi(metodo, datos) {
    const opciones = {
        method: metodo,
        headers: { "Content-Type": "application/json" },
    };
    if (datos) {
        opciones.body = JSON.stringify(datos);
    }

    const respuesta = await fetch("../Modelo/gestionarPerfil.php", opciones);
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

async function cargarPerfil() {
    try {
        const resultado = await solicitarApi("GET");
        pintarPerfil(resultado.perfil);
    } catch (error) {
        mostrarMensaje(error.message, "danger");
    }
}

btnRestablecer.addEventListener("click", () => {
    if (perfilOriginal) {
        pintarPerfil(perfilOriginal);
        ocultarMensaje();
    }
});

formPerfil.addEventListener("submit", async (evento) => {
    evento.preventDefault();
    ocultarMensaje();

    const datos = {
        nombres: document.getElementById("nombres").value.trim(),
        apellidos: document.getElementById("apellidos").value.trim(),
        email: document.getElementById("email").value.trim(),
    };

    if (!datos.nombres || !datos.apellidos || !datos.email) {
        mostrarMensaje("Completa todos los campos obligatorios.", "warning");
        return;
    }

    btnGuardar.disabled = true;
    const textoOriginalBtn = btnGuardar.innerHTML;
    btnGuardar.innerHTML = `<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Guardando...`;

    try {
        const resultado = await solicitarApi("POST", datos);
        if (resultado.perfil) {
            pintarPerfil(resultado.perfil);
        } else {
            await cargarPerfil();
        }
        mostrarMensaje(resultado.mensaje || "Datos guardados correctamente en la base de datos.", "success");
    } catch (error) {
        mostrarMensaje(error.message, "danger");
    } finally {
        btnGuardar.disabled = false;
        btnGuardar.innerHTML = textoOriginalBtn;
    }
});

cargarPerfil();