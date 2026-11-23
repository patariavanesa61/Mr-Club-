<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . '/../Config/conexion.php';

//Reglas del club: ajústalas aquí 
const TASA_MENSUAL = 1.5;      // % de interés mensual
const VALOR_MINIMO = 1000000;   // valor mínimo del préstamo
const VALOR_MAXIMO = 80000000;  // valor máximo del préstamo
const MAX_CUOTAS   = 36;       // plazo máximo en meses

/* Interés simple: valor * tasa% * meses. Debe coincidir con calculos.php */
function calcular($valor, $cuotas) {
    $interes = $valor * (TASA_MENSUAL / 100) * $cuotas;
    $total = $valor + $interes;
    return [
        'interes' => round($interes),
        'total'   => round($total),
        'cuota'   => round($total / $cuotas)
    ];
}

try {
    if (!isset($_SESSION["documento"], $_SESSION["rol"])) {
        http_response_code(401);
        throw new Exception("Inicia sesión para continuar");
    }

    $conexion = (new Conexion())->conectar();

    // Identificar al asociado por su documento de sesión
    $stmt = $conexion->prepare("SELECT idAsociado FROM asociados WHERE documento = ?");
    $stmt->execute([$_SESSION["documento"]]);
    $idAsociado = $stmt->fetchColumn();
    if (!$idAsociado) {
        http_response_code(404);
        throw new Exception("No se encontró tu registro de asociado");
    }

    $json = json_decode(file_get_contents('php://input'), true);
    $accion = $_GET['accion'] ?? ($json['accion'] ?? '');

    //Valida valor y cuotas devuelve [valor, cuotas] o lanza excepción
    $validar = function ($valor, $cuotas) {
        if (!is_numeric($valor) || !ctype_digit((string)$cuotas)) {
            http_response_code(400);
            throw new Exception("Ingresa un valor y un número de cuotas válidos");
        }
        $valor = (float)$valor;
        $cuotas = (int)$cuotas;
        if ($valor < VALOR_MINIMO || $valor > VALOR_MAXIMO) {
            http_response_code(400);
            throw new Exception("El valor debe estar entre $" . number_format(VALOR_MINIMO, 0, ',', '.') .
                                " y $" . number_format(VALOR_MAXIMO, 0, ',', '.'));
        }
        if ($cuotas < 1 || $cuotas > MAX_CUOTAS) {
            http_response_code(400);
            throw new Exception("Las cuotas deben estar entre 1 y " . MAX_CUOTAS);
        }
        return [$valor, $cuotas];
    };

    //Devuelve null si puede solicitar, o el motivo si no
    $motivoNoElegible = function () use ($conexion, $idAsociado) {
        //Solicitud pendiente
        $s = $conexion->prepare("SELECT COUNT(*) FROM solicitudes_prestamo
                                 WHERE idAsociado = ? AND estado = 'Pendiente'");
        $s->execute([$idAsociado]);
        if ($s->fetchColumn() > 0) {
            return "Ya tienes una solicitud pendiente de revisión.";
        }

        //Préstamo con saldo pendiente
        $p = $conexion->prepare("
            SELECT p.valorPrestamo, p.tasaInteres,
                   COALESCE((SELECT SUM(c.valorCuota) FROM pagos_cuotas c
                             WHERE c.idPrestamo = p.idPrestamo), 0) AS pagado
            FROM prestamos p WHERE p.idAsociado = ?");
        $p->execute([$idAsociado]);
        foreach ($p->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $total = (float)$f['valorPrestamo'] * (1 + ((float)$f['tasaInteres'] / 100));
            if ($total - (float)$f['pagado'] > 0.5) {
                return "Tienes un préstamo con saldo pendiente. Debes pagarlo antes de solicitar otro.";
            }
        }
        return null;
    };

    //Listar
    if ($accion === 'listar') {
        $stmt = $conexion->prepare("SELECT fechaSolicitud, valorSolicitado, numeroCuotas, estado
                                    FROM solicitudes_prestamo
                                    WHERE idAsociado = ? ORDER BY fechaSolicitud DESC");
        $stmt->execute([$idAsociado]);
        echo json_encode([
            "success" => true,
            "minimo" => VALOR_MINIMO,
            "maximo" => VALOR_MAXIMO,
            "maxCuotas" => MAX_CUOTAS,
            "solicitudes" => $stmt->fetchAll(PDO::FETCH_ASSOC)
        ]);
        exit;
    }

    //Simular
    if ($accion === 'simular') {
        [$valor, $cuotas] = $validar($_GET['valor'] ?? '', $_GET['cuotas'] ?? '');
        $calc = calcular($valor, $cuotas);
        $motivo = $motivoNoElegible();

        echo json_encode([
            "success" => true,
            "cuota" => $calc['cuota'],
            "interes" => $calc['interes'],
            "total" => $calc['total'],
            "tasa" => TASA_MENSUAL,
            "elegible" => $motivo === null,
            "motivo" => $motivo
        ]);
        exit;
    }

    //Solicitar
    if ($accion === 'solicitar') {
        if ($_SERVER["REQUEST_METHOD"] !== "POST") {
            http_response_code(405);
            throw new Exception("Método HTTP no permitido");
        }
        [$valor, $cuotas] = $validar($json['valor'] ?? '', $json['cuotas'] ?? '');

        $motivo = $motivoNoElegible();
        if ($motivo !== null) {
            http_response_code(409);
            throw new Exception($motivo);
        }

        $ins = $conexion->prepare("INSERT INTO solicitudes_prestamo
                                   (idAsociado, valorSolicitado, numeroCuotas, tasaInteres)
                                   VALUES (?, ?, ?, ?)");
        $ins->execute([$idAsociado, $valor, $cuotas, TASA_MENSUAL]);

        http_response_code(201);
        echo json_encode(["success" => true, "mensaje" => "Solicitud enviada. El administrador la revisará."]);
        exit;
    }

    http_response_code(400);
    throw new Exception("Acción no válida");

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "mensaje" => "Error en la base de datos: " . $e->getMessage()]);
} catch (Exception $e) {
    if (http_response_code() < 400) {
        http_response_code(500);
    }
    echo json_encode(["success" => false, "mensaje" => $e->getMessage()]);
}