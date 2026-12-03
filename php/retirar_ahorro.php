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
    exit("Esta operación solo acepta solicitudes POST.");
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
$cantidad = is_string($cantidadEntrada)
    ? filter_var($cantidadEntrada, FILTER_VALIDATE_INT, [
        "options" => ["min_range" => 1, "max_range" => 2147483647]
    ])
    : false;

if ($cantidad === false) {
    $_SESSION["mensaje_ahorro"] = "Error: Ingresa un monto entero mayor que cero.";
    header("Location: ../ahorros.php");
    exit;
}

require_once __DIR__ . "/conexion.php";
$usuarioId = (int) $_SESSION["usuario_id"];
$ahorFecha = date("Y-m-d");
$transaccionIniciada = false;

try {
    if (!$conexion->begin_transaction()) {
        throw new RuntimeException("No se pudo iniciar la transacción de retiro.");
    }
    $transaccionIniciada = true;

    $stmtUsuario = $conexion->prepare(
        "SELECT idUsuario FROM usuario WHERE idUsuario = ? FOR UPDATE"
    );
    if (!$stmtUsuario) {
        throw new RuntimeException($conexion->error);
    }
    $stmtUsuario->bind_param("i", $usuarioId);
    if (!$stmtUsuario->execute()) {
        throw new RuntimeException($stmtUsuario->error);
    }
    $usuarioExiste = $stmtUsuario->get_result()->fetch_assoc() !== null;
    $stmtUsuario->close();
    if (!$usuarioExiste) {
        throw new RuntimeException("No se encontró el usuario de la sesión.");
    }

    $stmtSaldo = $conexion->prepare(
        "SELECT COALESCE(SUM(ahorMonto), 0) AS saldo
         FROM ahorro
         WHERE ahorUsuario = ?"
    );
    if (!$stmtSaldo) {
        throw new RuntimeException($conexion->error);
    }
    $stmtSaldo->bind_param("i", $usuarioId);
    if (!$stmtSaldo->execute()) {
        throw new RuntimeException($stmtSaldo->error);
    }
    $saldo = (int) $stmtSaldo->get_result()->fetch_assoc()["saldo"];
    $stmtSaldo->close();

    if ($cantidad > $saldo) {
        $conexion->rollback();
        $transaccionIniciada = false;
        $saldoVisible = number_format(max(0, $saldo), 0, ",", ".");
        $_SESSION["mensaje_ahorro"] = "Error: El retiro supera tu saldo disponible de $" . $saldoVisible . ".";
        header("Location: ../ahorros.php");
        exit;
    }

    $montoRetiro = -$cantidad;
    $stmtRetiro = $conexion->prepare(
        "INSERT INTO ahorro (ahorFecha, ahorMonto, ahorUsuario)
         VALUES (?, ?, ?)"
    );
    if (!$stmtRetiro) {
        throw new RuntimeException($conexion->error);
    }
    $stmtRetiro->bind_param("sii", $ahorFecha, $montoRetiro, $usuarioId);
    if (!$stmtRetiro->execute()) {
        throw new RuntimeException($stmtRetiro->error);
    }
    $stmtRetiro->close();

    if (!$conexion->commit()) {
        throw new RuntimeException("No se pudo confirmar el retiro.");
    }
} catch (mysqli_sql_exception $error) {
    error_log("No se pudo retirar el ahorro: " . $error->getMessage());
    if ($transaccionIniciada) {
        $conexion->rollback();
    }
    $conexion->close();
    $_SESSION["mensaje_ahorro"] = "Error: No fue posible registrar el retiro.";
    header("Location: ../ahorros.php");
    exit;
} catch (RuntimeException $error) {
    error_log("No se pudo retirar el ahorro: " . $error->getMessage());
    if ($transaccionIniciada) {
        $conexion->rollback();
    }
    $conexion->close();
    $_SESSION["mensaje_ahorro"] = "Error: No fue posible registrar el retiro.";
    header("Location: ../ahorros.php");
    exit;
}

$conexion->close();
$_SESSION["mensaje_ahorro"] = "Retiro registrado correctamente.";
header("Location: ../ahorros.php", true, 303);
exit;
