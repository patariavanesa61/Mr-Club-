<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . '/../Config/conexion.php';

try {
    if (!isset($_SESSION["documento"], $_SESSION["rol"])) {
        http_response_code(401);
        throw new Exception("Inicia sesión para continuar");
    }
    if ($_SESSION["rol"] !== "admin") {
        http_response_code(403);
        throw new Exception("No tienes permisos para gestionar solicitudes");
    }

    $conexion = (new Conexion())->conectar();
    $conexion->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $json = json_decode(file_get_contents('php://input'), true);
    $accion = $_GET['accion'] ?? ($json['accion'] ?? '');

    /* ============ LISTAR PENDIENTES ============ */
    if ($accion === 'listar') {
        $stmt = $conexion->query("
            SELECT s.idSolicitud, s.fechaSolicitud, s.valorSolicitado,
                   s.numeroCuotas, s.tasaInteres,
                   CONCAT(COALESCE(a.nombres, ''), ' ', COALESCE(a.apellidos, '')) AS asociado
            FROM solicitudes_prestamo s
            LEFT JOIN asociados a ON a.idAsociado = s.idAsociado
            WHERE TRIM(LOWER(s.estado)) = 'pendiente'
            ORDER BY s.fechaSolicitud ASC");
        echo json_encode(["success" => true, "solicitudes" => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    /* ============ APROBAR / RECHAZAR ============ */
    if ($accion === 'aprobar' || $accion === 'rechazar') {
        if ($_SERVER["REQUEST_METHOD"] !== "POST") {
            http_response_code(405);
            throw new Exception("Método HTTP no permitido");
        }

        $id = $json['idSolicitud'] ?? '';
        if (!ctype_digit((string)$id)) {
            http_response_code(400);
            throw new Exception("Solicitud inválida");
        }

        $conexion->beginTransaction();

        $stmt = $conexion->prepare("SELECT * FROM solicitudes_prestamo
                                    WHERE idSolicitud = ? AND TRIM(LOWER(estado)) = 'pendiente' FOR UPDATE");
        $stmt->execute([$id]);
        $sol = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$sol) {
            $conexion->rollBack();
            http_response_code(404);
            throw new Exception("La solicitud no existe o ya fue procesada");
        }

        if ($accion === 'aprobar') {
            $ins = $conexion->prepare("INSERT INTO prestamos
                (valorPrestamo, tasaInteres, numeroCuotas, fechaPrestamo, idAsociado)
                VALUES (?, ?, ?, CURDATE(), ?)");
            $ins->execute([$sol['valorSolicitado'], $sol['tasaInteres'],
                           $sol['numeroCuotas'], $sol['idAsociado']]);
            $nuevoEstado = 'Aprobada';
            $mensaje = "Solicitud aprobada y préstamo registrado";
        } else {
            $nuevoEstado = 'Rechazada';
            $mensaje = "Solicitud rechazada";
        }

        $upd = $conexion->prepare("UPDATE solicitudes_prestamo SET estado = ? WHERE idSolicitud = ?");
        $upd->execute([$nuevoEstado, $id]);

        $conexion->commit();
        echo json_encode(["success" => true, "mensaje" => $mensaje]);
        exit;
    }

    http_response_code(400);
    throw new Exception("Acción no válida");

} catch (PDOException $e) {
    if (isset($conexion) && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    http_response_code(500);
    echo json_encode(["success" => false, "mensaje" => "Error en la base de datos: " . $e->getMessage()]);
} catch (Exception $e) {
    if (http_response_code() < 400) {
        http_response_code(500);
    }
    echo json_encode(["success" => false, "mensaje" => $e->getMessage()]);
}