<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . '/../Config/conexion.php';


function dinero($valor) {
    return '$ ' . number_format((float)$valor, 0, ',', '.');
}

function consultar($conexion, $sql, $params = []) {
    $stmt = $conexion->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function fallo($codigo, $texto) {
    http_response_code($codigo);
    throw new Exception($texto);
}

//Cuota fija con interés compuesto mensual igual que Prestamos.js
function totalAPagar($valor, $tasaPorcentaje, $cuotas) {
    $valor = (float)$valor;
    $cuotas = (int)$cuotas;
    $t = (float)$tasaPorcentaje / 100;
    if ($cuotas <= 0) return $valor;
    if ($t == 0) {
        $cuota = $valor / $cuotas;
    } else {
        $factor = pow(1 + $t, $cuotas);
        $cuota = ($valor * $t * $factor) / ($factor - 1);
    }
    return round($cuota) * $cuotas;
}

const SQL_PRESTAMOS = "
    SELECT p.idPrestamo, p.fechaPrestamo, p.valorPrestamo, p.tasaInteres, p.numeroCuotas,
           a.documento, CONCAT(a.nombres, ' ', a.apellidos) AS asociado,
           COALESCE((SELECT SUM(c.valorCuota) FROM pagos_cuotas c
                     WHERE c.idPrestamo = p.idPrestamo), 0) AS pagado
    FROM prestamos p
    INNER JOIN asociados a ON a.idAsociado = p.idAsociado";

function saldoPrestamo($p) {
    return totalAPagar($p['valorPrestamo'], $p['tasaInteres'], $p['numeroCuotas']) - (float)$p['pagado'];
}

function filtroFechas($campo, $inicio, $fin, &$params) {
    $sql = '';
    if ($inicio !== '') { $sql .= " AND $campo >= ?"; $params[] = $inicio; }
    if ($fin !== '')    { $sql .= " AND $campo <= ?"; $params[] = $fin; }
    return $sql;
}

//Asociados sin datos sensibles con SELECT para respetar los nombres reales de tus columnas
function asociadosLimpios($conexion) {
    $ocultas = ['contrasena', 'contraseña', 'password', 'clave', 'rol', 'idasociado'];
    $filas = consultar($conexion, "SELECT * FROM asociados ORDER BY nombres, apellidos");
    foreach ($filas as &$f) {
        foreach (array_keys($f) as $k) {
            if (in_array(mb_strtolower($k), $ocultas, true)) {
                unset($f[$k]);
            }
        }
    }
    return $filas;
}

function valorCampo($fila, $nombre) {
    foreach ($fila as $k => $v) {
        if (mb_strtolower($k) === $nombre) return trim((string)$v);
    }
    return '';
}

//Arma columnas y filas a partir de las filas de asociados
function tablaAsociados($filas) {
    if (count($filas) === 0) {
        return [['Documento', 'Nombres', 'Apellidos'], []];
    }
    $columnas = array_map('ucfirst', array_keys($filas[0]));
    $datos = array_map('array_values', $filas);
    return [$columnas, $datos];
}

function buscarAsociado($conexion, $documento) {
    $r = consultar($conexion, "SELECT idAsociado, documento, nombres, apellidos
                               FROM asociados WHERE documento = ?", [$documento]);
    if (!$r) fallo(404, "No existe un asociado con la cédula $documento");
    return $r[0];
}

function listaPrestamos($conexion, $inicio, $fin) {
    $params = [];
    $sql = "SELECT p.fechaPrestamo, p.valorPrestamo, a.nombres, a.apellidos
            FROM prestamos p INNER JOIN asociados a ON a.idAsociado = p.idAsociado
            WHERE 1=1" . filtroFechas('p.fechaPrestamo', $inicio, $fin, $params) .
           " ORDER BY p.fechaPrestamo DESC";
    $filas = [];
    $suma = 0;
    foreach (consultar($conexion, $sql, $params) as $p) {
        $suma += (float)$p['valorPrestamo'];
        $filas[] = [$p['fechaPrestamo'], dinero($p['valorPrestamo']), $p['nombres'], $p['apellidos']];
    }
    return [
        ['Fecha del préstamo', 'Valor del préstamo', 'Nombres', 'Apellidos'],
        $filas,
        count($filas) . ' préstamo(s) por un total de ' . dinero($suma)
    ];
}

try {
    if (!isset($_SESSION["documento"], $_SESSION["rol"])) {
        fallo(401, "Inicia sesión para continuar");
    }
    if ($_SESSION["rol"] !== "admin") {
        fallo(403, "No tienes permisos para ver los reportes");
    }

    $conexion = (new Conexion())->conectar();
    $conexion->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $accion = $_GET['accion'] ?? '';

   //Sección de resumen 
    if ($accion === 'resumen') {
        $resumen = [];

        $activos = 0;
        $saldoTotal = 0;
        foreach (consultar($conexion, SQL_PRESTAMOS) as $p) {
            $saldo = saldoPrestamo($p);
            if ($saldo > 0.5) {
                $activos++;
                $saldoTotal += $saldo;
            }
        }
        $resumen[] = [
            'concepto' => 'Préstamos con saldo pendiente',
            'total'    => $activos . ' préstamo(s)',
            'monto'    => dinero($saldoTotal),
            'estado'   => $activos > 0 ? 'Con saldos pendientes' : 'Al día',
            'alerta'   => $activos > 0
        ];

        $pagos = consultar($conexion, "SELECT COUNT(*) AS n, COALESCE(SUM(valorCuota),0) AS monto
                                       FROM pagos_cuotas
                                       WHERE fechaPago >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)")[0];
        $resumen[] = [
            'concepto' => 'Pagos recibidos (último mes)',
            'total'    => $pagos['n'] . ' pago(s)',
            'monto'    => dinero($pagos['monto']),
            'estado'   => 'Registrado',
            'alerta'   => false
        ];

        $act = consultar($conexion, "SELECT COUNT(*) AS n, COALESCE(SUM(totalRecaudado),0) AS monto
                                     FROM actividades
                                     WHERE fechaEvento >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)
                                       AND fechaEvento <= CURDATE()")[0];
        $resumen[] = [
            'concepto' => 'Actividades realizadas (último mes)',
            'total'    => $act['n'] . ' actividad(es)',
            'monto'    => dinero($act['monto']),
            'estado'   => 'Registrado',
            'alerta'   => false
        ];

        echo json_encode(["success" => true, "resumen" => $resumen]);
        exit;
    }

    //Sección de reporte
    if ($accion === 'reporte') {
        $tipo = $_GET['tipo'] ?? '';
        $inicio = trim($_GET['fechaInicio'] ?? '');
        $fin = trim($_GET['fechaFin'] ?? '');
        $param = trim($_GET['parametro'] ?? '');

        $fechaValida = function ($f) {
            return $f === '' || (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $f);
        };
        if (!$fechaValida($inicio) || !$fechaValida($fin)) fallo(400, "Formato de fecha inválido");
        if ($inicio !== '' && $fin !== '' && $inicio > $fin) {
            fallo(400, "La fecha de inicio no puede ser mayor que la fecha fin");
        }

        $titulo = '';
        $columnas = [];
        $filas = [];
        $pie = '';

        switch ($tipo) {

            //Todos los asociados
            case 'q1':
                $titulo = '1. Datos de todos los asociados del club';
                [$columnas, $filas] = tablaAsociados(asociadosLimpios($conexion));
                $pie = count($filas) . ' asociado(s)';
                break;

            //Mujeres
            case 'q2':
                $titulo = '2. Datos de las asociadas (mujeres) del club';
                $mujeres = array_values(array_filter(asociadosLimpios($conexion), function ($f) {
                    return in_array(mb_strtolower(valorCampo($f, 'genero')), ['femenino', 'f', 'mujer'], true);
                }));
                [$columnas, $filas] = tablaAsociados($mujeres);
                $pie = count($filas) . ' asociada(s)';
                break;

            //Cantidad de préstamos
            case 'q3':
                $titulo = '3. Cantidad de préstamos realizados';
                $n = consultar($conexion, "SELECT COUNT(*) AS n FROM prestamos")[0]['n'];
                $columnas = ['Concepto', 'Cantidad'];
                $filas = [['Préstamos realizados', $n]];
                break;

            //Todos los préstamos
            case 'q4':
                $titulo = '4. Préstamos realizados (fecha, valor y asociado)';
                [$columnas, $filas, $pie] = listaPrestamos($conexion, '', '');
                break;

            //Préstamos por rango de fechas
            case 'q5':
                if ($inicio === '' || $fin === '') fallo(400, "Indica la fecha de inicio y la fecha fin");
                $titulo = "5. Préstamos realizados entre $inicio y $fin";
                [$columnas, $filas, $pie] = listaPrestamos($conexion, $inicio, $fin);
                break;

            //Asociados por ciudad
            case 'q6':
                $ciudad = $param !== '' ? $param : 'Sogamoso';
                $titulo = "6. Asociados con residencia en $ciudad";
                $objetivo = mb_strtolower($ciudad);
                $lista = array_values(array_filter(asociadosLimpios($conexion), function ($f) use ($objetivo) {
                    return mb_strtolower(valorCampo($f, 'ciudad')) === $objetivo;
                }));
                [$columnas, $filas] = tablaAsociados($lista);
                $pie = count($filas) . ' asociado(s)';
                break;

            //Préstamos de un asociado por cédula
            case 'q7':
                if (!ctype_digit($param)) fallo(400, "La cédula debe contener solo números");
                $aso = buscarAsociado($conexion, $param);
                $titulo = "7. Préstamos de {$aso['nombres']} {$aso['apellidos']} (cédula {$aso['documento']})";
                $columnas = ['Código', 'Fecha', 'Valor', 'Tasa mensual', 'Cuotas'];
                $suma = 0;
                foreach (consultar($conexion, "SELECT idPrestamo, fechaPrestamo, valorPrestamo, tasaInteres, numeroCuotas
                                               FROM prestamos WHERE idAsociado = ? ORDER BY fechaPrestamo DESC",
                                   [$aso['idAsociado']]) as $p) {
                    $suma += (float)$p['valorPrestamo'];
                    $filas[] = [$p['idPrestamo'], $p['fechaPrestamo'], dinero($p['valorPrestamo']),
                                $p['tasaInteres'] . '%', $p['numeroCuotas']];
                }
                $pie = count($filas) . ' préstamo(s) por un total de ' . dinero($suma);
                break;

            //Total pagado por un asociado
            case 'q8':
                if (!ctype_digit($param)) fallo(400, "La cédula debe contener solo números");
                $aso = buscarAsociado($conexion, $param);
                $titulo = "8. Total pagado por {$aso['nombres']} {$aso['apellidos']}";
                $r = consultar($conexion, "SELECT COUNT(c.idPago) AS n, COALESCE(SUM(c.valorCuota),0) AS total
                                           FROM pagos_cuotas c
                                           INNER JOIN prestamos p ON p.idPrestamo = c.idPrestamo
                                           WHERE p.idAsociado = ?", [$aso['idAsociado']])[0];
                $columnas = ['Cédula', 'Asociado', 'Cantidad de pagos', 'Total pagado'];
                $filas = [[$aso['documento'], $aso['nombres'] . ' ' . $aso['apellidos'], $r['n'], dinero($r['total'])]];
                break;

            /* 9. Cantidad de actividades en un año (por defecto 2018) */
            case 'q9':
                $anio = $param !== '' ? $param : '2018';
                if (!preg_match('/^\d{4}$/', $anio)) fallo(400, "El año debe tener 4 dígitos");
                $titulo = "9. Cantidad de actividades organizadas en $anio";
                $n = consultar($conexion, "SELECT COUNT(*) AS n FROM actividades WHERE YEAR(fechaEvento) = ?", [$anio])[0]['n'];
                $columnas = ['Año', 'Actividades organizadas'];
                $filas = [[$anio, $n]];
                break;

            /* 10. Actividades con total recaudado */
            case 'q10':
                $titulo = '10. Actividades organizadas y total recaudado';
                $columnas = ['Fecha del evento', 'Actividad', 'Total recaudado'];
                $suma = 0;
                foreach (consultar($conexion, "SELECT fechaEvento, nombreActividad, totalRecaudado
                                               FROM actividades ORDER BY fechaEvento DESC") as $a) {
                    $suma += (float)$a['totalRecaudado'];
                    $filas[] = [$a['fechaEvento'], $a['nombreActividad'], dinero($a['totalRecaudado'])];
                }
                $pie = count($filas) . ' actividad(es). Total recaudado: ' . dinero($suma);
                break;

            //Actividades en las que participó un asociado
            case 'q11':
                if (!ctype_digit($param)) fallo(400, "La cédula debe contener solo números");
                $aso = buscarAsociado($conexion, $param);
                $titulo = "11. Actividades en las que participó {$aso['nombres']} {$aso['apellidos']}";
                $columnas = ['Fecha del evento', 'Actividad', 'Municipio'];
                foreach (consultar($conexion, "SELECT ac.fechaEvento, ac.nombreActividad, ac.municipio
                                               FROM actividades_asociado aa
                                               INNER JOIN actividades ac ON ac.idActividad = aa.idActividad
                                               WHERE aa.idAsociado = ?
                                               ORDER BY ac.fechaEvento DESC", [$aso['idAsociado']]) as $a) {
                    $filas[] = [$a['fechaEvento'], $a['nombreActividad'], $a['municipio']];
                }
                $pie = 'Número de actividades: ' . count($filas);
                break;

            //Cuotas pagadas de un préstamo por código
            case 'q12':
                if (!ctype_digit($param)) fallo(400, "El código del préstamo debe ser numérico");
                if (!consultar($conexion, "SELECT idPrestamo FROM prestamos WHERE idPrestamo = ?", [$param])) {
                    fallo(404, "No existe un préstamo con el código $param");
                }
                $titulo = "12. Cuotas pagadas del préstamo $param";
                $columnas = ['N°', 'Fecha de pago', 'Valor de la cuota'];
                $suma = 0;
                $i = 0;
                foreach (consultar($conexion, "SELECT fechaPago, valorCuota FROM pagos_cuotas
                                               WHERE idPrestamo = ? ORDER BY fechaPago ASC", [$param]) as $c) {
                    $i++;
                    $suma += (float)$c['valorCuota'];
                    $filas[] = [$i, $c['fechaPago'], dinero($c['valorCuota'])];
                }
                $pie = "$i cuota(s) pagada(s) por un total de " . dinero($suma);
                break;

            //Actividades por municipio
            case 'q13':
                $municipio = $param !== '' ? $param : 'Paipa';
                $titulo = "13. Actividades realizadas en $municipio";
                $columnas = ['Actividad', 'Fecha del evento', 'Municipio', 'Total recaudado'];
                foreach (consultar($conexion, "SELECT nombreActividad, fechaEvento, municipio, totalRecaudado
                                               FROM actividades
                                               WHERE LOWER(TRIM(municipio)) = LOWER(?)
                                               ORDER BY fechaEvento DESC", [$municipio]) as $a) {
                    $filas[] = [$a['nombreActividad'], $a['fechaEvento'], $a['municipio'], dinero($a['totalRecaudado'])];
                }
                $pie = count($filas) . ' actividad(es)';
                break;

            //Asociados que participaron en una actividad por nombres
            case 'q14':
                if ($param === '') fallo(400, "Escribe el nombre de la actividad");
                $titulo = "14. Asociados que participaron en: $param";
                $columnas = ['Actividad', 'Fecha', 'Cédula', 'Asociado'];
                foreach (consultar($conexion, "SELECT ac.nombreActividad, ac.fechaEvento, a.documento,
                                                      CONCAT(a.nombres, ' ', a.apellidos) AS asociado
                                               FROM actividades_asociado aa
                                               INNER JOIN actividades ac ON ac.idActividad = aa.idActividad
                                               INNER JOIN asociados a ON a.idAsociado = aa.idAsociado
                                               WHERE ac.nombreActividad LIKE ?
                                               ORDER BY ac.fechaEvento DESC, a.nombres ASC",
                                   ['%' . $param . '%']) as $f) {
                    $filas[] = [$f['nombreActividad'], $f['fechaEvento'], $f['documento'], $f['asociado']];
                }
                $pie = count($filas) . ' participante(s)';
                break;

            //Reportes de gestión
            case 'saldos':
                $titulo = 'Saldos de Préstamos Pendientes';
                $params = [];
                $sql = SQL_PRESTAMOS . " WHERE 1=1" . filtroFechas('p.fechaPrestamo', $inicio, $fin, $params) .
                       " ORDER BY p.fechaPrestamo DESC";
                $columnas = ['Documento', 'Asociado', 'Fecha', 'Valor', 'Interés', 'Pagado', 'Saldo'];
                $sumaSaldo = 0;
                foreach (consultar($conexion, $sql, $params) as $p) {
                    $saldo = saldoPrestamo($p);
                    if ($saldo <= 0.5) continue;
                    $sumaSaldo += $saldo;
                    $filas[] = [$p['documento'], $p['asociado'], $p['fechaPrestamo'],
                                dinero($p['valorPrestamo']), $p['tasaInteres'] . '%',
                                dinero($p['pagado']), dinero($saldo)];
                }
                $pie = 'Saldo total pendiente: ' . dinero($sumaSaldo);
                break;

            case 'pagos':
                $titulo = 'Pagos de Cuotas Recibidos';
                $params = [];
                $sql = "SELECT c.fechaPago, c.valorCuota, c.idPrestamo, a.documento,
                               CONCAT(a.nombres, ' ', a.apellidos) AS asociado
                        FROM pagos_cuotas c
                        INNER JOIN prestamos p ON p.idPrestamo = c.idPrestamo
                        INNER JOIN asociados a ON a.idAsociado = p.idAsociado
                        WHERE 1=1" . filtroFechas('c.fechaPago', $inicio, $fin, $params) .
                       " ORDER BY c.fechaPago DESC";
                $columnas = ['Fecha', 'Documento', 'Asociado', 'Préstamo N°', 'Valor Cuota'];
                $suma = 0;
                foreach (consultar($conexion, $sql, $params) as $c) {
                    $suma += (float)$c['valorCuota'];
                    $filas[] = [$c['fechaPago'], $c['documento'], $c['asociado'],
                                $c['idPrestamo'], dinero($c['valorCuota'])];
                }
                $pie = 'Total recaudado en cuotas: ' . dinero($suma);
                break;

            case 'actividades':
                $titulo = 'Actividades y Recaudo';
                $params = [];
                $sql = "SELECT nombreActividad, fechaEvento, municipio, totalRecaudado
                        FROM actividades WHERE 1=1" . filtroFechas('fechaEvento', $inicio, $fin, $params) .
                       " ORDER BY fechaEvento DESC";
                $columnas = ['Actividad', 'Fecha', 'Municipio', 'Total Recaudado'];
                $suma = 0;
                foreach (consultar($conexion, $sql, $params) as $a) {
                    $suma += (float)$a['totalRecaudado'];
                    $filas[] = [$a['nombreActividad'], $a['fechaEvento'], $a['municipio'], dinero($a['totalRecaudado'])];
                }
                $pie = 'Total recaudado en actividades: ' . dinero($suma);
                break;

            default:
                fallo(400, "Tipo de reporte no válido");
        }

        echo json_encode([
            "success"  => true,
            "titulo"   => $titulo,
            "columnas" => $columnas,
            "filas"    => $filas,
            "pie"      => $pie
        ]);
        exit;
    }

    fallo(400, "Acción no válida");

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "mensaje" => "Error en la base de datos: " . $e->getMessage()]);
} catch (Exception $e) {
    if (http_response_code() < 400) {
        http_response_code(500);
    }
    echo json_encode(["success" => false, "mensaje" => $e->getMessage()]);
}