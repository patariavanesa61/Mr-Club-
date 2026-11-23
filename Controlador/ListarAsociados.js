async function cargarAsociados() {
  const tbody = document.getElementById('tablaAsociados');

  try {
    const res = await fetch('../Modelo/listarAsociados.php');
    const data = await res.json();

    if (!data.success) {
      tbody.innerHTML = `<tr><td colspan="5">${data.mensaje}</td></tr>`;
      return;
    }

    if (data.asociados.length === 0) {
      tbody.innerHTML = '<tr><td colspan="5">No hay asociados registrados</td></tr>';
      return;
    }

    tbody.innerHTML = data.asociados.map(a => `
      <tr>
        <td>${a.documento}</td>
        <td>${a.nombres} ${a.apellidos}</td>
        <td>${a.genero ?? ''}</td>
        <td>${a.telefono ?? ''}</td>
        <td>${a.email ?? ''}</td>
   
        
      </tr>`).join('');

  } catch (error) {
    console.error('Error al listar asociados:', error);
    tbody.innerHTML = '<tr><td colspan="5">No se pudo cargar el listado</td></tr>';
  }
}

cargarAsociados();