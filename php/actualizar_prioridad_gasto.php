<?php
require_once __DIR__ . "/sesion.php";

if (!isset($_SESSION["usuario_id"]) || !filter_var($_SESSION["usuario_id"], FILTER_VALIDATE_INT)) {
    header("Location: ../login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: gastos.php");
    exit;
}

$tokenEnviado = $_POST["csrf_token"] ?? "";
if (!is_string($tokenEnviado) || !isset($_SESSION["csrf_token"])
    || !hash_equals($_SESSION["csrf_token"], $tokenEnviado)) {
    http_response_code(403);
    exit("La solicitud expiró. Vuelve a cargar los gastos e inténtalo de nuevo.");
}

$idEntrada = $_POST["idGasto"] ?? "";
$idGasto = is_string($idEntrada) ? filter_var($idEntrada, FILTER_VALIDATE_INT) : false;
$mostrarEntrada = $_POST["mostrar_en_prioritarios"] ?? "";
if ($idGasto === false || $idGasto < 1 || !is_string($mostrarEntrada)
    || !in_array($mostrarEntrada, ["0", "1"], true)) {
    http_response_code(400);
    exit("Los datos de prioridad no son válidos.");
}

$prioritario = ($_POST["es_prioritario"] ?? "") === "1" ? 1 : 0;
$mostrarEnPrioritarios = $prioritario === 1 ? (int) $mostrarEntrada : 1;
$origen = $_POST["origen"] ?? "";
$usuarioId = (int) $_SESSION["usuario_id"];

require_once __DIR__ . "/conexion.php";
$stmtExiste = $conexion->prepare("SELECT idGasto FROM gastos WHERE idGasto = ? AND gasUsuario = ?");
if (!$stmtExiste) {
    error_log("No fue posible verificar el gasto para actualizar: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible actualizar la prioridad del gasto.");
}
$stmtExiste->bind_param("ii", $idGasto, $usuarioId);
if (!$stmtExiste->execute()) {
    error_log("No fue posible verificar el gasto para actualizar: " . $stmtExiste->error);
    $stmtExiste->close();
    $conexion->close();
    http_response_code(500);
    exit("No fue posible actualizar la prioridad del gasto.");
}
$gastoExiste = $stmtExiste->get_result()->num_rows === 1;
$stmtExiste->close();
if (!$gastoExiste) {
    $conexion->close();
    http_response_code(404);
    exit("No se encontró el gasto para actualizar.");
}

$stmt = $conexion->prepare(
    "UPDATE gastos
     SET gasPrioritario = ?, gasMostrarEnPrioritarios = ?
     WHERE idGasto = ? AND gasUsuario = ?"
);
if (!$stmt) {
    error_log("No fue posible preparar la actualización de prioridad: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible actualizar la prioridad del gasto.");
}

$stmt->bind_param("iiii", $prioritario, $mostrarEnPrioritarios, $idGasto, $usuarioId);
if (!$stmt->execute()) {
    error_log("No fue posible actualizar la prioridad del gasto: " . $stmt->error);
    $stmt->close();
    $conexion->close();
    http_response_code(500);
    exit("No fue posible actualizar la prioridad del gasto.");
}
$stmt->close();
$conexion->close();
if ($origen === "prioritarios") {
    header("Location: consultar_gastos.php?vista=prioritarios");
} elseif ($origen === "varios") {
    header("Location: consultar_gastos.php?vista=varios");
} else {
    header("Location: gastos.php");
}
exit;
