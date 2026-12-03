<?php
require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/sesion.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../login.php");
    exit;
}

$correo = trim($_POST["user-email"] ?? "");
$contraseña = trim($_POST["password"] ?? "");

if ($correo === "" || $contraseña === "") {
    $_SESSION["mensaje"] = "Debe ingresar un correo y una contraseña.";
    header("Location: ../login.php");
    exit;
}

$sql = "SELECT idUsuario, usuNombre, usuApellido, usuTelefono, usuCorreo,
               usuContraseña, usuAdministrador, usuActivo
        FROM usuario WHERE usuCorreo = ? LIMIT 1";

$stmt = $conexion->prepare($sql);

if (!$stmt) {
    die("Error en la consulta SQL: " . $conexion->error);
}

$stmt->bind_param("s", $correo);
$stmt->execute();
$resultado = $stmt->get_result();
$usuario = $resultado->fetch_assoc();
$contraseñaAlmacenada = $usuario["usuContraseña"] ?? null;
$origenContraseña = "usuario";

if (!$usuario) {
    $stmt->close();

    $sqlAdministrador = "SELECT u.idUsuario, u.usuNombre, u.usuApellido, u.usuTelefono,
                                u.usuCorreo, u.usuAdministrador, u.usuActivo,
                                a.adminContraseña AS contraseña_login
                         FROM administrador a
                         INNER JOIN usuario u ON u.idUsuario = a.usuAdministrador
                         WHERE a.adminCorreo = ? AND u.usuAdministrador = 1
                         LIMIT 1";
    $stmt = $conexion->prepare($sqlAdministrador);

    if (!$stmt) {
        die("Error en la consulta de administrador: " . $conexion->error);
    }

    $stmt->bind_param("s", $correo);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $usuario = $resultado->fetch_assoc();
    $contraseñaAlmacenada = $usuario["contraseña_login"] ?? null;
    $origenContraseña = "administrador";

    if (!$usuario) {
        $stmt->close();
        $conexion->close();
        $_SESSION["mensaje"] = "No se encontró el usuario, por favor registre su cuenta.";
        header("Location: ../login.php");
        exit;
    }
}

$stmt->close();

$passwordValida = is_string($contraseñaAlmacenada)
    && password_verify($contraseña, $contraseñaAlmacenada);
$actualizarHash = false;
if (!$passwordValida && is_string($contraseñaAlmacenada)
    && hash_equals($contraseñaAlmacenada, $contraseña)) {
    $passwordValida = true;
    $actualizarHash = true;
}

if (!$passwordValida) {
    $conexion->close();
    $_SESSION["mensaje"] = "Contraseña incorrecta.";
    header("Location: ../login.php");
    exit;
}

if ($actualizarHash) {
    $hashContrasena = password_hash($contraseña, PASSWORD_DEFAULT);
    if ($origenContraseña === "administrador") {
        $sqlActualizarHash = "UPDATE administrador SET adminContraseña = ? WHERE usuAdministrador = ?";
    } else {
        $sqlActualizarHash = "UPDATE usuario SET usuContraseña = ? WHERE idUsuario = ?";
    }

    $actualizar = $conexion->prepare($sqlActualizarHash);
    if (!$actualizar) {
        error_log("No se pudo preparar la actualización segura de la contraseña: " . $conexion->error);
        $conexion->close();
        http_response_code(500);
        exit("No fue posible asegurar la contraseña de la cuenta.");
    }

    $usuarioId = (int) $usuario["idUsuario"];
    $actualizar->bind_param("si", $hashContrasena, $usuarioId);
    if (!$actualizar->execute()) {
        error_log("No se pudo actualizar la contraseña segura: " . $actualizar->error);
        $actualizar->close();
        $conexion->close();
        http_response_code(500);
        exit("No fue posible asegurar la contraseña de la cuenta.");
    }
    $actualizar->close();
}

session_regenerate_id(true);

$_SESSION["usuario_id"] = $usuario["idUsuario"];
$_SESSION["usuario_nombre"] = $usuario["usuNombre"];
$_SESSION["usuario_apellido"] = $usuario["usuApellido"];
$_SESSION["usuario_correo"] = $usuario["usuCorreo"];
$_SESSION["usuario_telefono"] = $usuario["usuTelefono"];
$_SESSION["usuario_es_administrador"] = (int) $usuario["usuAdministrador"] === 1;
// Permite enviar al usuario con cuenta inactiva al aviso de reactivación.
$_SESSION["usuario_activo"] = (int) $usuario["usuActivo"] === 1;

$conexion->close();

if (!$_SESSION["usuario_activo"]) {
    header("Location: cuenta_desactivada.php");
} elseif ($_SESSION["usuario_es_administrador"]) {
    header("Location: ../menu_administrador.php");
} else {
    header("Location: ../pag.principal.php");
}
exit;
?>