<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/Actividades.php";

function leerDatos() {
    $datos = json_decode(file_get_contents("php://input"), true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        throw new Exception("Error al decodificar JSON: " . json_last_error_msg());
    }
    return $datos;
}

function validarActividad($datos) {
    $nombre    = $datos['nombreActividad'] ?? null;
    $fecha     = $datos['fechaEvento'] ?? null;
    $municipio = $datos['municipio'] ?? null;
    $total     = $datos['totalRecaudado'] ?? null;

    if (!is_string($nombre) || trim($nombre) === "" || strlen($nombre) > 100 || !is_string($municipio) || trim($municipio) === "" || strlen($municipio) > 50) {
        http_response_code(400);
        throw new Exception("Ingresa un nombre y municipio válidos");
    }

    return [
        "nombreActividad" => trim($nombre),
        "fechaEvento"     => $fecha,
        "municipio"       => trim($municipio),
        "totalRecaudado"  => ($total !== "" && $total !== null) ? (float)$total : null
    ];
}

function validarId($id) {
    $actividadId = filter_var($id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    if ($actividadId === false) {
        http_response_code(400);
        throw new Exception("El identificador de la actividad no es válido");
    }
    return $actividadId;
}

function resolverIdAsociadoSesion(PDO $db): int {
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
        throw new Exception("Inicia sesión para consultar las actividades");
    }

    $metodo = $_SERVER["REQUEST_METHOD"];
    if (!in_array($metodo, ["GET", "POST", "PUT", "DELETE"], true)) {
        http_response_code(405);
        throw new Exception("Método HTTP no permitido");
    }

    $rolSesion = strtolower((string)($_SESSION["rol"] ?? ""));
    $esAdmin = ($rolSesion === "admin" || $rolSesion === "administrador");

    if ($metodo !== "GET" && !$esAdmin) {
        http_response_code(403);
        throw new Exception("No tienes permisos para realizar esta acción");
    }

    $actividadesModelo = new Actividades();

    switch ($metodo) {
        case "GET":
            $conexionDB = new Conexion();
            $db = $conexionDB->conectar();
            $idAsociado = resolverIdAsociadoSesion($db);

            $resultado = [
                "success"     => true,
                "rol"         => $esAdmin ? "admin" : "asociado",
                "actividades" => $actividadesModelo->obtenerActividades($idAsociado)
            ];
            http_response_code(200);
            break;

        case "POST":
            $datos = validarActividad(leerDatos());
            $actividadesModelo->guardar($datos);
            $resultado = [
                "success" => true,
                "mensaje" => "Actividad creada exitosamente"
            ];
            http_response_code(201);
            break;

        case "PUT":
            $datos = leerDatos();
            $datos["idActividad"] = validarId($datos["idActividad"] ?? null);
            $datos = array_merge($datos, validarActividad($datos));

            if (!$actividadesModelo->editar($datos)) {
                http_response_code(404);
                throw new Exception("No se encontró la actividad");
            }
            $resultado = [
                "success" => true,
                "mensaje" => "Actividad actualizada correctamente"
            ];
            http_response_code(200);
            break;

        case "DELETE":
            $datos = leerDatos();
            $idActividad = validarId($datos["idActividad"] ?? null);

            if (!$actividadesModelo->eliminar($idActividad)) {
                http_response_code(404);
                throw new Exception("No se encontró la actividad");
            }
            $resultado = [
                "success" => true,
                "mensaje" => "Actividad eliminada correctamente"
            ];
            http_response_code(200);
            break;
    }

    echo json_encode($resultado);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "mensaje" => "Error en la base de datos: " . $e->getMessage()
    ]);
} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "mensaje" => $e->getMessage()
    ]);
}