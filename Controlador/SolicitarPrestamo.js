const URL_API = '../Modelo/gestionarSolicitudPrestamo.php';

const campoValor = document.getElementById('valor');
const campoCuotas = document.getElementById('cuotas');
const botonSolicitar = document.getElementById('btnSolicitar');
const mensaje = document.getElementById('MensajeSolicitud');
const aviso = document.getElementById('avisoElegibilidad');

function esc(valor) {
  const d = document.createElement('div');
  d.textContent = valor ?? '';
  return d.innerHTML;
}

function dinero(n) {
  return '$ ' + Number(n).toLocaleString('es-CO', { maximumFractionDigits: 0 });
}

function limpiarResultado() {
  ['rCuota', 'rInteres', 'rTotal'].forEach(id => document.getElementById(id).textContent = '-');
  aviso.style.display = 'none';
  botonSolicitar.disabled = true;
}
let temporizador;
async function simular() {
  const valor = campoValor.value;
  const cuotas = campoCuotas.value;

  if (!valor || !cuotas) {
    limpiarResultado();
    return;
  }

  try {
    const params = new URLSearchParams({ accion: 'simular', valor, cuotas });
    const res = await fetch(`${URL_API}?${params.toString()}`);
    const data = await res.json();

    if (!data.success) {
      limpiarResultado();
      aviso.className = 'aviso no';
      aviso.textContent = data.mensaje;
      aviso.style.display = 'block';
      return;
    }

    document.getElementById('rCuota').textContent = dinero(data.cuota);
    document.getElementById('rInteres').textContent = dinero(data.interes);
    document.getElementById('rTotal').textContent = dinero(data.total);

    aviso.className = 'aviso ' + (data.elegible ? 'ok' : 'no');
    aviso.textContent = data.elegible
      ? `Puedes solicitar este préstamo (tasa ${data.tasa}% mensual).`
      : data.motivo;
    aviso.style.display = 'block';
    botonSolicitar.disabled = !data.elegible;

  } catch (error) {
    console.error('Error al simular:', error);
    limpiarResultado();
  }
}

function programarSimulacion() {
  clearTimeout(temporizador);
  temporizador = setTimeout(simular, 400);
}

campoValor.addEventListener('input', programarSimulacion);
campoCuotas.addEventListener('input', programarSimulacion);

//Enviar solicitud 
document.getElementById('FormuSolicitud').addEventListener('submit', async function (event) {
  event.preventDefault();

  botonSolicitar.disabled = true;
  mensaje.textContent = 'Enviando solicitud...';

  try {
    const res = await fetch(URL_API, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        accion: 'solicitar',
        valor: campoValor.value,
        cuotas: campoCuotas.value
      })
    });
    const data = await res.json();
    mensaje.textContent = data.mensaje;

    if (data.success) {
      this.reset();
      limpiarResultado();
      cargarSolicitudes();
    } else {
      botonSolicitar.disabled = false;
    }
  } catch (error) {
    console.error('Error al enviar la solicitud:', error);
    mensaje.textContent = 'Ocurrió un error. Inténtalo de nuevo.';
    botonSolicitar.disabled = false;
  }
});

// Mis solicitudes y limites
async function cargarSolicitudes() {
  const tbody = document.getElementById('tablaSolicitudes');
  try {
    const res = await fetch(`${URL_API}?accion=listar`);
    const data = await res.json();

    if (!data.success) {
      tbody.innerHTML = `<tr><td colspan="4">${esc(data.mensaje)}</td></tr>`;
      return;
    }

    document.getElementById('textoLimites').textContent =
      `Puedes solicitar entre ${dinero(data.minimo)} y ${dinero(data.maximo)}, hasta ${data.maxCuotas} cuotas.`;

    tbody.innerHTML = data.solicitudes.length
      ? data.solicitudes.map(s => `
          <tr>
            <td>${esc(s.fechaSolicitud)}</td>
            <td>${dinero(s.valorSolicitado)}</td>
            <td>${esc(s.numeroCuotas)}</td>
            <td><span class="badge ${esc(s.estado)}">${esc(s.estado)}</span></td>
          </tr>`).join('')
      : '<tr><td colspan="4">Aún no has hecho solicitudes</td></tr>';

  } catch (error) {
    console.error('Error al cargar solicitudes:', error);
    tbody.innerHTML = '<tr><td colspan="4">No se pudo cargar el historial</td></tr>';
  }
}

cargarSolicitudes();