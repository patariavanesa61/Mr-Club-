<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . '/../Config/conexion.php';

function resolverIdAsociado(PDO $db): int
{
    $sesionId    = $_SESSION['idAsociado'] ?? $_SESSION['id_asociado'] ?? $_SESSION['usuario_id'] ?? $_SESSION['id'] ?? null;
    $sesionDoc   = $_SESSION['documento'] ?? $_SESSION['usuario_documento'] ?? null;
    $sesionEmail = $_SESSION['email'] ?? $_SESSION['correo'] ?? null;

    if (!empty($sesionId)) {
        $stmt = $db->prepare("SELECT idAsociado FROM asociados WHERE idAsociado = :id LIMIT 1");
        $stmt->execute([":id" => (int)$sesionId]);
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            return (int)$row['idAsociado'];
        }
    }

    if (!empty($sesionDoc)) {
        $stmt = $db->prepare("SELECT idAsociado FROM asociados WHERE documento = :doc LIMIT 1");
        $stmt->execute([":doc" => $sesionDoc]);
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            return (int)$row['idAsociado'];
        }
    }

    if (!empty($sesionEmail)) {
        $stmt = $db->prepare("SELECT idAsociado FROM asociados WHERE email = :email LIMIT 1");
        $stmt->execute([":email" => $sesionEmail]);
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            return (int)$row['idAsociado'];
        }
    }

    return 0;
}

try {
    if (!isset($_SESSION["documento"]) && !isset($_SESSION["idAsociado"]) && !isset($_SESSION["email"])) {
        http_response_code(401);
        echo json_encode(["success" => false, "mensaje" => "Inicia sesión para gestionar suscripciones."]);
        exit;
    }

    $conexionDB = new Conexion();
    $db = $conexionDB->conectar();
    $idAsociado = resolverIdAsociado($db);

    if ($idAsociado <= 0) {
        http_response_code(401);
        echo json_encode(["success" => false, "mensaje" => "No se pudo identificar al asociado en la sesión."]);
        exit;
    }

    $metodo = $_SERVER["REQUEST_METHOD"];
    $entrada = json_decode(file_get_contents("php://input"), true);
    if (!is_array($entrada)) {
        http_response_code(400);
        echo json_encode(["success" => false, "mensaje" => "Datos inválidos."]);
        exit;
    }

    $idActividad = filter_var($entrada["idActividad"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    if ($idActividad === false) {
        http_response_code(400);
        echo json_encode(["success" => false, "mensaje" => "Actividad no válida."]);
        exit;
    }

    // Verificar que la actividad exista
    $stmtAct = $db->prepare("SELECT idActividad, nombreActividad FROM actividades WHERE idActividad = :id LIMIT 1");
    $stmtAct->execute([":id" => $idActividad]);
    $actividad = $stmtAct->fetch(PDO::FETCH_ASSOC);
    if (!$actividad) {
        http_response_code(404);
        echo json_encode(["success" => false, "mensaje" => "La actividad no existe."]);
        exit;
    }

    if ($metodo === "POST") {
        $datos = is_array($entrada["datosPersonales"] ?? null) ? $entrada["datosPersonales"] : [];
        $documento      = trim((string)($datos["documento"] ?? ""));
        $nombreCompleto = trim((string)($datos["nombreCompleto"] ?? ""));
        $telefono       = trim((string)($datos["telefono"] ?? ""));
        $email          = trim((string)($datos["email"] ?? ""));

        if ($documento === "" || $nombreCompleto === "" || $telefono === "" || $email === "") {
            http_response_code(400);
            echo json_encode(["success" => false, "mensaje" => "Completa todos los datos personales para suscribirte."]);
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(["success" => false, "mensaje" => "Ingresa un correo electrónico válido."]);
            exit;
        }

        // Evitar duplicados
        $stmtDup = $db->prepare("SELECT 1 FROM actividades_asociado WHERE idActividad = :act AND idAsociado = :aso LIMIT 1");
        $stmtDup->execute([":act" => $idActividad, ":aso" => $idAsociado]);
        if ($stmtDup->fetchColumn()) {
            echo json_encode([
                "success" => true,
                "mensaje" => "Ya estás suscrito a la actividad " . $actividad["nombreActividad"] . "."
            ]);
            exit;
        }

        // Intenta guardar con datos personales si existen las columnas; si no, guarda relación básica
        try {
            $sql = "INSERT INTO actividades_asociado
                        (idActividad, idAsociado, documentoParticipante, nombreParticipante, telefonoParticipante, correoParticipante)
                    VALUES
                        (:act, :aso, :doc, :nom, :tel, :mail)";
            $stmtIns = $db->prepare($sql);
            $stmtIns->execute([
                ":act"  => $idActividad,
                ":aso"  => $idAsociado,
                ":doc"  => $documento,
                ":nom"  => $nombreCompleto,
                ":tel"  => $telefono,
                ":mail" => $email
            ]);
        } catch (PDOException $eCol) {
            $sqlBasico = "INSERT INTO actividades_asociado (idActividad, idAsociado) VALUES (:act, :aso)";
            $stmtBasico = $db->prepare($sqlBasico);
            $stmtBasico->execute([
                ":act" => $idActividad,
                ":aso" => $idAsociado
            ]);
        }

        http_response_code(201);
        echo json_encode([
            "success" => true,
            "mensaje" => "Suscrito a la actividad " . $actividad["nombreActividad"] . "."
        ]);
        exit;
    }

    if ($metodo === "DELETE") {
        $stmtDel = $db->prepare("DELETE FROM actividades_asociado WHERE idActividad = :act AND idAsociado = :aso");
        $stmtDel->execute([
            ":act" => $idActividad,
            ":aso" => $idAsociado
        ]);

        echo json_encode([
            "success" => true,
            "mensaje" => "Suscripción cancelada."
        ]);
        exit;
    }

    http_response_code(405);
    echo json_encode(["success" => false, "mensaje" => "Método no permitido."]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "mensaje" => "Error en la base de datos: " . $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "mensaje" => $e->getMessage()]);
}