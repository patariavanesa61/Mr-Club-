<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Content-Type: application/json; charset=UTF-8");

ob_start();

set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    if (!isset($_SESSION["documento"])) {
        http_response_code(401);
        throw new Exception("Inicia sesión para ver tu perfil");
    }

    $metodo = $_SERVER["REQUEST_METHOD"];
    if (!in_array($metodo, ["GET", "POST", "PUT"], true)) {
        http_response_code(405);
        throw new Exception("Método HTTP no permitido");
    }

    require_once __DIR__ . "/MiPerfil.php";
    $perfil = new Perfil();
    $documento = $_SESSION["documento"];

    if ($metodo === "GET") {
        $datos = $perfil->obtener($documento);
        if (!$datos) {
            http_response_code(404);
            throw new Exception("No se encontró el perfil");
        }
        ob_clean();
        echo json_encode(["success" => true, "perfil" => $datos]);
        exit;
    }

    // POST / PUT: actualizar en la base de datos
    $entrada = json_decode(file_get_contents("php://input"), true);
    if (!is_array($entrada)) {
        http_response_code(400);
        throw new Exception("Datos inválidos");
    }

    $nombres   = trim($entrada["nombres"] ?? "");
    $apellidos = trim($entrada["apellidos"] ?? "");
    $email     = trim($entrada["email"] ?? "");

    if ($nombres === "" || mb_strlen($nombres) > 100 || $apellidos === "" || mb_strlen($apellidos) > 100) {
        http_response_code(400);
        throw new Exception("Ingresa nombres y apellidos válidos");
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
        http_response_code(400);
        throw new Exception("Ingresa un correo electrónico válido");
    }

    $actualizado = $perfil->actualizar($documento, [
        "nombres"   => $nombres,
        "apellidos" => $apellidos,
        "email"     => $email
    ]);

    if (!$actualizado) {
        http_response_code(500);
        throw new Exception("No se pudieron guardar los cambios en la base de datos");
    }

    // Consultar nuevamente desde la BD para devolver el registro actualizado
    $datosActualizados = $perfil->obtener($documento);

    ob_clean();
    echo json_encode([
        "success" => true,
        "mensaje" => "Cambios guardados correctamente en la base de datos",
        "perfil"  => $datosActualizados
    ]);
    exit;

} catch (PDOException $e) {
    ob_clean();
    if ($e->getCode() === "23000") {
        http_response_code(409);
        echo json_encode(["success" => false, "mensaje" => "Ese correo electrónico ya está registrado por otro usuario"]);
    } else {
        http_response_code(500);
        echo json_encode(["success" => false, "mensaje" => "Error en la base de datos"]);
    }
    exit;
} catch (Throwable $e) {
    ob_clean();
    if (http_response_code() < 400) {
        http_response_code(500);
    }
    echo json_encode(["success" => false, "mensaje" => $e->getMessage()]);
    exit;
}