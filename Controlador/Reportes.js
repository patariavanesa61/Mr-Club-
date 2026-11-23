const URL_REPORTES = '../Modelo/gestionarReportes.php';

const formulario = document.getElementById('FormuReporte');
const mensaje = document.getElementById('MensajeReporte');
const selectTipo = document.getElementById('tipoReporte');
const campoParametro = document.getElementById('campoParametro');
const etiquetaParametro = document.getElementById('etiquetaParametro');
const inputParametro = document.getElementById('parametro');
const campoFechaInicio = document.getElementById('campoFechaInicio');
const campoFechaFin = document.getElementById('campoFechaFin');

function esc(valor) {
  const d = document.createElement('div');
  d.textContent = valor ?? '';
  return d.innerHTML;
}

//Mostrar solo los filtros que necesita cada reporte
function ajustarFiltros() {
  const opcion = selectTipo.selectedOptions[0];
  const etiqueta = opcion.dataset.param || '';
  const usaFechas = !!opcion.dataset.fechas;

  campoParametro.classList.toggle('oculto', !etiqueta);
  etiquetaParametro.textContent = etiqueta + (opcion.dataset.opcional === 'si' ? ' (opcional)' : '');
  inputParametro.placeholder = opcion.dataset.placeholder || '';
  inputParametro.value = '';

  campoFechaInicio.classList.toggle('oculto', !usaFechas);
  campoFechaFin.classList.toggle('oculto', !usaFechas);
  if (!usaFechas) {
    document.getElementById('fechaInicio').value = '';
    document.getElementById('fechaFin').value = '';
  }
}

selectTipo.addEventListener('change', ajustarFiltros);
ajustarFiltros();

//Resumen de consultas
async function cargarResumen() {
  const tbody = document.getElementById('tablaResumen');
  try {
    const res = await fetch(`${URL_REPORTES}?accion=resumen`);
    const data = await res.json();

    if (!data.success) {
      tbody.innerHTML = `<tr><td colspan="4">${esc(data.mensaje)}</td></tr>`;
      return;
    }

    tbody.innerHTML = data.resumen.map(r => `
      <tr>
        <td>${esc(r.concepto)}</td>
        <td>${esc(r.total)}</td>
        <td>${esc(r.monto)}</td>
        <td><span class="badge ${r.alerta ? 'alerta' : ''}">${esc(r.estado)}</span></td>
      </tr>`).join('');
  } catch (error) {
    console.error('Error al cargar el resumen:', error);
    tbody.innerHTML = '<tr><td colspan="4">No se pudo cargar el resumen</td></tr>';
  }
}

//Generar reporte
formulario.addEventListener('submit', async function (event) {
  event.preventDefault();

  const opcion = selectTipo.selectedOptions[0];
  const tipo = selectTipo.value;
  const parametro = inputParametro.value.trim();
  const fechaInicio = document.getElementById('fechaInicio').value;
  const fechaFin = document.getElementById('fechaFin').value;
  const boton = document.getElementById('btnGenerar');

  if (opcion.dataset.param && !parametro && opcion.dataset.opcional !== 'si') {
    mensaje.textContent = `Ingresa el dato solicitado: ${opcion.dataset.param}.`;
    return;
  }
  if (opcion.dataset.fechas === 'req' && (!fechaInicio || !fechaFin)) {
    mensaje.textContent = 'Este reporte requiere fecha de inicio y fecha fin.';
    return;
  }
  if (fechaInicio && fechaFin && fechaInicio > fechaFin) {
    mensaje.textContent = 'La fecha de inicio no puede ser mayor que la fecha fin.';
    return;
  }

  boton.disabled = true;
  mensaje.textContent = 'Generando reporte...';

  try {
    const params = new URLSearchParams({ accion: 'reporte', tipo, parametro, fechaInicio, fechaFin });
    const res = await fetch(`${URL_REPORTES}?${params.toString()}`);
    const data = await res.json();

    if (!data.success) {
      mensaje.textContent = data.mensaje;
      return;
    }

    const numColumnas = data.columnas.length || 1;

    document.getElementById('tituloReporte').innerHTML =
      `<i class="fa-solid fa-file-lines"></i> ${esc(data.titulo)}`;

    document.getElementById('theadReporte').innerHTML =
      '<tr>' + data.columnas.map(c => `<th>${esc(c)}</th>`).join('') + '</tr>';

    document.getElementById('tbodyReporte').innerHTML = data.filas.length
      ? data.filas.map(f => '<tr>' + f.map(c => `<td>${esc(c)}</td>`).join('') + '</tr>').join('')
      : `<tr><td colspan="${numColumnas}">No hay registros para los filtros seleccionados</td></tr>`;

    document.getElementById('tfootReporte').innerHTML = data.pie
      ? `<tr><td colspan="${numColumnas}">${esc(data.pie)}</td></tr>`
      : '';

    document.getElementById('tarjetaReporte').classList.remove('oculto');
    mensaje.textContent = `Reporte generado: ${data.filas.length} registro(s).`;

  } catch (error) {
    console.error('Error al generar el reporte:', error);
    mensaje.textContent = 'Ocurrió un error al generar el reporte. Inténtelo de nuevo.';
  } finally {
    boton.disabled = false;
  }
});

document.getElementById('btnImprimir').addEventListener('click', () => window.print());

cargarResumen();