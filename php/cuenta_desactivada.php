<?php
require_once __DIR__ . "/sesion.php";

// La reactivación requiere la sesión de la cuenta que se va a activar.
if (!isset($_SESSION["usuario_id"])) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SERVER["REQUEST_METHOD"], ["GET", "POST"], true)) {
    http_response_code(405);
    header("Allow: GET, POST");
    exit("Esta página solo acepta solicitudes GET y POST.");
}

// Crea el token para impedir que otro sitio active una cuenta sin consentimiento.
if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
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

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // El identificador se toma de la sesión, nunca de un campo enviado por el navegador.
    $tokenEnviado = $_POST["csrf_token"] ?? "";
    $tokenSesion = $_SESSION["csrf_token"];
    if (!is_string($tokenEnviado) || !hash_equals($tokenSesion, $tokenEnviado)) {
        $conexion->close();
        http_response_code(403);
        exit("La solicitud expiró o no es válida. Recarga la página e inténtalo nuevamente.");
    }

    // Reactiva exclusivamente la cuenta autenticada y conserva sus datos.
    $stmt = $conexion->prepare("UPDATE usuario SET usuActivo = 1 WHERE idUsuario = ?");
    if (!$stmt) {
        error_log("No se pudo preparar la reactivación de la cuenta: " . $conexion->error);
        $conexion->close();
        http_response_code(500);
        exit("No fue posible activar la cuenta.");
    }

    $stmt->bind_param("i", $usuarioId);
    if (!$stmt->execute()) {
        error_log("No se pudo activar la cuenta: " . $stmt->error);
        $stmt->close();
        $conexion->close();
        http_response_code(500);
        exit("No fue posible activar la cuenta.");
    }

    $stmt->close();
    $conexion->close();
    $_SESSION["usuario_activo"] = true;
    $_SESSION["usuario_es_administrador"] = (int) $cuenta["usuAdministrador"] === 1;
    $destino = $_SESSION["usuario_es_administrador"]
        ? "../menu_administrador.php"
        : "../pag.principal.php";
    header("Location: " . $destino, true, 303);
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

$tokenCSRF = htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8");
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
        <p>Hola, <?= $usuarioNombre ?>. Puedes activar nuevamente tu cuenta para volver a usar FINNOVA.</p>
        <!-- El formulario HTML envía la reactivación por POST, sin JavaScript. -->
        <form action="cuenta_desactivada.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
            <button type="submit">Activar mi cuenta</button>
        </form>
        <a href="logout.php">Cerrar sesión</a>
    </main>
</body>
</html>
