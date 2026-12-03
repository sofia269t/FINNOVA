<?php

date_default_timezone_set("America/Bogota");

require_once __DIR__ . "/sesion.php";

if (!isset($_SESSION["usuario_id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Acceso no permitido.");
}

$tokenEnviado = $_POST["csrf_token"] ?? "";
$tokenSesion = $_SESSION["csrf_token"] ?? null;
if (!is_string($tokenEnviado) || !is_string($tokenSesion)
    || !hash_equals($tokenSesion, $tokenEnviado)) {
    $_SESSION["mensaje_ahorro"] = "Error: La solicitud expiró o no es válida.";
    header("Location: ../ahorros.php");
    exit;
}

$cantidadEntrada = $_POST["cantidad"] ?? "";
$ahorMonto = is_string($cantidadEntrada)
    ? filter_var($cantidadEntrada, FILTER_VALIDATE_INT, [
        "options" => ["min_range" => 1, "max_range" => 2147483647]
    ])
    : false;

if ($ahorMonto === false) {
    $_SESSION["mensaje_ahorro"] = "Error: Ingresa un monto entero mayor que cero.";
    header("Location: ../ahorros.php");
    exit;
}

require_once __DIR__ . "/conexion.php";
$usuarioId = (int) $_SESSION["usuario_id"];
$ahorFecha = date("Y-m-d");
$stmt = $conexion->prepare(
    "INSERT INTO ahorro (ahorFecha, ahorMonto, ahorUsuario)
     VALUES (?, ?, ?)"
);
if (!$stmt) {
    error_log("No se pudo preparar el registro de ahorro: " . $conexion->error);
    $conexion->close();
    $_SESSION["mensaje_ahorro"] = "Error: No fue posible guardar el ahorro.";
    header("Location: ../ahorros.php");
    exit;
}

$stmt->bind_param("sii", $ahorFecha, $ahorMonto, $usuarioId);
if (!$stmt->execute()) {
    error_log("No se pudo guardar el ahorro: " . $stmt->error);
    $stmt->close();
    $conexion->close();
    $_SESSION["mensaje_ahorro"] = "Error: No fue posible guardar el ahorro.";
    header("Location: ../ahorros.php");
    exit;
}

$stmt->close();
$conexion->close();
$_SESSION["mensaje_ahorro"] = "Ahorro registrado correctamente.";
header("Location: ../ahorros.php", true, 303);
exit;