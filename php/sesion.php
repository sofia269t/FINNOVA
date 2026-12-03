<?php
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 3600,
        'path' => '/',
        'domain' => '',
        'secure' => false,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// Comprueba el estado en la base de datos en cada página protegida, no solo al iniciar sesión.
$paginaActual = basename($_SERVER["SCRIPT_NAME"] ?? "");
$paginasSinControlActivo = ["cuenta_desactivada.php", "logout.php"];
if (isset($_SESSION["usuario_id"]) && !in_array($paginaActual, $paginasSinControlActivo, true)) {
    require_once __DIR__ . "/conexion.php";
    $usuarioId = (int) $_SESSION["usuario_id"];
    $stmt = $conexion->prepare("SELECT usuActivo FROM usuario WHERE idUsuario = ?");

    if (!$stmt) {
        error_log("No se pudo verificar el estado de la cuenta: " . $conexion->error);
        http_response_code(500);
        exit("No fue posible verificar el estado de tu cuenta.");
    }

    $stmt->bind_param("i", $usuarioId);
    if (!$stmt->execute()) {
        error_log("No se pudo verificar el estado de la cuenta: " . $stmt->error);
        $stmt->close();
        http_response_code(500);
        exit("No fue posible verificar el estado de tu cuenta.");
    }

    $cuenta = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    // Se deja abierta porque la página que incluyó esta sesión puede reutilizarla.

    if (!$cuenta) {
        $_SESSION = [];
        session_destroy();
        http_response_code(401);
        exit("La cuenta ya no está disponible. Inicia sesión nuevamente.");
    }

    if ((int) $cuenta["usuActivo"] !== 1) {
        // Calcula la raíz de la aplicación para funcionar desde php/, reportes/ o la raíz.
        $rutaActual = str_replace("\\", "/", $_SERVER["SCRIPT_NAME"] ?? "");
        $raizAplicacion = preg_replace("~/(?:php|reportes)(?:/.*)?$~", "", $rutaActual);
        if ($raizAplicacion === $rutaActual) {
            $raizAplicacion = rtrim(dirname($rutaActual), "/");
        }
        header("Location: " . $raizAplicacion . "/php/cuenta_desactivada.php");
        exit;
    }

    $actualizarActividad = $conexion->prepare(
        "UPDATE usuario SET usuUltimaConexion = CURRENT_TIMESTAMP WHERE idUsuario = ?"
    );
    if (!$actualizarActividad) {
        error_log("No se pudo preparar la actualización de última conexión: " . $conexion->error);
        http_response_code(500);
        exit("No fue posible actualizar la última conexión de tu cuenta.");
    }

    $actualizarActividad->bind_param("i", $usuarioId);
    if (!$actualizarActividad->execute()) {
        error_log("No se pudo actualizar la última conexión: " . $actualizarActividad->error);
        $actualizarActividad->close();
        http_response_code(500);
        exit("No fue posible actualizar la última conexión de tu cuenta.");
    }
    $actualizarActividad->close();
}

$paginasConTotalPresupuesto = [
    "ahorros.php",
    "crear_meta.php",
    "formulario_ing.php",
    "formulario_meta.php",
    "metas.php",
    "pag.principal.php",
    "perfil.php",
    "finanzas.php",
    "consultar_ingreso.php",
    "detalle_meta.php",
    "consultar_gastos.php",
    "editar_meta.php",
    "editar_ingreso.php",
    "gastos.php",
    "ingresos.php",
    "formulario_ingreso.php"
];
$usuarioIdMenu = isset($_SESSION["usuario_id"])
    ? filter_var($_SESSION["usuario_id"], FILTER_VALIDATE_INT)
    : false;
$rutaPaginaActual = str_replace("\\", "/", $_SERVER["SCRIPT_NAME"] ?? "");
$esControladorMeta = preg_match('~/php/(?:crear_meta|formulario_meta)\.php$~', $rutaPaginaActual) === 1;
if (
    $usuarioIdMenu !== false
    && $usuarioIdMenu > 0
    && in_array($paginaActual, $paginasConTotalPresupuesto, true)
    && !$esControladorMeta
) {
    require_once __DIR__ . "/funciones_presupuesto.php";
    try {
        $resumenPresupuestoMenu = obtenerResumenPresupuestoMensual($conexion, $usuarioIdMenu);
    } catch (RuntimeException $error) {
        http_response_code(500);
        exit("No fue posible cargar el total restante del presupuesto.");
    }
    $totalRestanteMenuTexto = "$" . number_format((float) $resumenPresupuestoMenu["total_restante"], 2, ",", ".");
}
