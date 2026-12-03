<?php
require_once __DIR__ . "/sesion.php";

if (!isset($_SESSION["usuario_id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    header("Allow: GET");
    exit("Esta página solo acepta solicitudes GET.");
}

require_once __DIR__ . "/conexion.php";
$usuarioId = (int) $_SESSION["usuario_id"];
$stmt = $conexion->prepare(
    "SELECT usuActivo, usuAdministrador
     FROM usuario
     WHERE idUsuario = ?"
);
if (!$stmt) {
    error_log("No se pudo consultar la cuenta desactivada: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible consultar el estado de la cuenta.");
}

$stmt->bind_param("i", $usuarioId);
if (!$stmt->execute()) {
    error_log("No se pudo consultar la cuenta desactivada: " . $stmt->error);
    $stmt->close();
    $conexion->close();
    http_response_code(500);
    exit("No fue posible consultar el estado de la cuenta.");
}

$cuenta = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$cuenta) {
    $conexion->close();
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php");
    exit;
}

$conexion->close();

// Si un administrador ya la activó, devuelve al usuario a su menú habitual.
if ((int) $cuenta["usuActivo"] === 1) {
    $_SESSION["usuario_activo"] = true;
    $_SESSION["usuario_es_administrador"] = (int) $cuenta["usuAdministrador"] === 1;
    $destino = $_SESSION["usuario_es_administrador"]
        ? "../menu_administrador.php"
        : "../pag.principal.php";
    header("Location: " . $destino, true, 303);
    exit;
}

$usuarioNombre = htmlspecialchars($_SESSION["usuario_nombre"] ?? "Usuario", ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cuenta desactivada - FINNOVA</title>
    <link rel="stylesheet" href="../Estilos/cuenta-desactivada.css">
</head>
<body>
    <main class="aviso-cuenta">
        <img src="../Estilos/img/logo_completo.png" alt="FINNOVA">
        <h1>Tu cuenta ha sido desactivada</h1>
        <p>Hola, <?= $usuarioNombre ?>. Para volver a activar tu cuenta, envía un correo a <a class="correo-contacto" href="mailto:info@finnova.com">info@finnova.com</a>.</p>
        <a href="logout.php">Cerrar sesión</a>
    </main>
</body>
</html>
