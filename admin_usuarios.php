<?php
require_once __DIR__ . "/php/sesion.php";

// Solo un administrador autenticado puede gestionar cuentas.
if (!isset($_SESSION["usuario_id"])) {
    header("Location: login.php");
    exit;
}

if (empty($_SESSION["usuario_es_administrador"])) {
    http_response_code(403);
    exit("No tienes permiso para administrar usuarios.");
}

// El token CSRF protege las acciones que cambian el estado de una cuenta.
if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function mostrar_error_usuarios(int $codigo, string $mensaje): void
{
    http_response_code($codigo);
    $mensajeSeguro = htmlspecialchars($mensaje, ENT_QUOTES, "UTF-8");
    echo "<!DOCTYPE html>
<html lang=\"es\">
<head>
    <meta charset=\"UTF-8\">
    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">
    <title>Error al administrar usuarios</title>
</head>
<body>
    <main>
        <h1>No se pudo completar la acción</h1>
        <p>{$mensajeSeguro}</p>
        <a href=\"admin_usuarios.php\">Volver a usuarios</a>
    </main>
</body>
</html>";
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Verifica que la acción venga del formulario de esta sesión.
    $tokenEnviado = $_POST["csrf_token"] ?? "";
    $tokenSesion = $_SESSION["csrf_token"];
    if (!is_string($tokenEnviado) || !hash_equals($tokenSesion, $tokenEnviado)) {
        mostrar_error_usuarios(403, "La solicitud expiró o no es válida.");
    }

    $idEntrada = $_POST["idUsuario"] ?? "";
    $idUsuario = is_string($idEntrada)
        ? filter_var($idEntrada, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
        : false;
    $accion = $_POST["accion"] ?? "";
    if ($idUsuario === false || !is_string($accion)
        || !in_array($accion, ["activar", "desactivar", "promover", "degradar"], true)) {
        mostrar_error_usuarios(400, "Los datos enviados no son válidos.");
    }

    $usuarioActual = (int) $_SESSION["usuario_id"];
    if ($idUsuario === $usuarioActual
        && in_array($accion, ["desactivar", "promover", "degradar"], true)) {
        mostrar_error_usuarios(400, "No puedes cambiar el estado o el rol de tu propia cuenta desde el panel.");
    }

    require_once __DIR__ . "/php/conexion.php";

    // Se consulta el rol para evitar desactivar al último administrador activo.
    $stmt = $conexion->prepare(
        "SELECT usuAdministrador, usuActivo FROM usuario WHERE idUsuario = ?"
    );
    if (!$stmt) {
        error_log("No se pudo consultar el usuario: " . $conexion->error);
        $conexion->close();
        mostrar_error_usuarios(500, "No fue posible consultar el usuario.");
    }

    $stmt->bind_param("i", $idUsuario);
    if (!$stmt->execute()) {
        error_log("No se pudo consultar el usuario: " . $stmt->error);
        $stmt->close();
        $conexion->close();
        mostrar_error_usuarios(500, "No fue posible consultar el usuario.");
    }

    $usuarioObjetivo = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$usuarioObjetivo) {
        $conexion->close();
        mostrar_error_usuarios(404, "No se encontró el usuario seleccionado.");
    }

    if ($accion === "desactivar" && (int) $usuarioObjetivo["usuAdministrador"] === 1
        && (int) $usuarioObjetivo["usuActivo"] === 1) {
        $resultadoAdmins = $conexion->query(
            "SELECT COUNT(*) AS cantidad FROM usuario
             WHERE usuAdministrador = 1 AND usuActivo = 1"
        );
        if (!$resultadoAdmins) {
            error_log("No se pudo verificar el número de administradores: " . $conexion->error);
            $conexion->close();
            mostrar_error_usuarios(500, "No fue posible verificar los administradores activos.");
        }

        $administradoresActivos = (int) $resultadoAdmins->fetch_assoc()["cantidad"];
        if ($administradoresActivos <= 1) {
            $conexion->close();
            mostrar_error_usuarios(400, "No puedes desactivar al último administrador activo.");
        }
    }

    if ($accion === "promover" || $accion === "degradar") {
        if ($accion === "degradar" && (int) $usuarioObjetivo["usuAdministrador"] === 1
            && (int) $usuarioObjetivo["usuActivo"] === 1) {
            $resultadoAdmins = $conexion->query(
                "SELECT COUNT(*) AS cantidad FROM usuario
                 WHERE usuAdministrador = 1 AND usuActivo = 1"
            );
            if (!$resultadoAdmins) {
                error_log("No se pudo verificar el número de administradores: " . $conexion->error);
                $conexion->close();
                mostrar_error_usuarios(500, "No fue posible verificar los administradores activos.");
            }

            $administradoresActivos = (int) $resultadoAdmins->fetch_assoc()["cantidad"];
            if ($administradoresActivos <= 1) {
                $conexion->close();
                mostrar_error_usuarios(400, "No puedes retirar al último administrador activo.");
            }
        }

        $nuevoRol = $accion === "promover" ? 1 : 0;
        $stmt = $conexion->prepare("UPDATE usuario SET usuAdministrador = ? WHERE idUsuario = ?");
        if (!$stmt) {
            error_log("No se pudo preparar el cambio de rol: " . $conexion->error);
            $conexion->close();
            mostrar_error_usuarios(500, "No fue posible cambiar el rol del usuario.");
        }

        $stmt->bind_param("ii", $nuevoRol, $idUsuario);
        if (!$stmt->execute()) {
            error_log("No se pudo cambiar el rol del usuario: " . $stmt->error);
            $stmt->close();
            $conexion->close();
            mostrar_error_usuarios(500, "No fue posible cambiar el rol del usuario.");
        }
        $stmt->close();

        // Mantiene sincronizada la tabla auxiliar usada por el acceso de administradores.
        if ($nuevoRol === 1) {
            $stmt = $conexion->prepare(
                "SELECT idAdministrador FROM administrador WHERE usuAdministrador = ? LIMIT 1"
            );
            if ($stmt) {
                $stmt->bind_param("i", $idUsuario);
                if ($stmt->execute() && $stmt->get_result()->fetch_assoc() === null) {
                    $stmt->close();
                    $stmt = $conexion->prepare(
                        "INSERT INTO administrador (adminNombre, adminCorreo, adminContraseña, usuAdministrador)
                         SELECT usuNombre, usuCorreo, usuContraseña, idUsuario
                         FROM usuario WHERE idUsuario = ?"
                    );
                    if ($stmt) {
                        $stmt->bind_param("i", $idUsuario);
                        $stmt->execute();
                        $stmt->close();
                    }
                } else {
                    $stmt->close();
                }
            }
        } else {
            $stmt = $conexion->prepare("DELETE FROM administrador WHERE usuAdministrador = ?");
            if ($stmt) {
                $stmt->bind_param("i", $idUsuario);
                $stmt->execute();
                $stmt->close();
            }
        }

        $conexion->close();
        $_SESSION["mensaje_admin_usuarios"] = $nuevoRol === 1
            ? "El usuario ahora tiene permisos de administrador."
            : "Los permisos de administrador fueron retirados.";
        header("Location: admin_usuarios.php", true, 303);
        exit;
    }

    // Cambia solo el estado de la cuenta; los datos financieros permanecen intactos.
    $nuevoEstado = $accion === "activar" ? 1 : 0;
    $stmt = $conexion->prepare("UPDATE usuario SET usuActivo = ? WHERE idUsuario = ?");
    if (!$stmt) {
        error_log("No se pudo preparar el cambio de estado: " . $conexion->error);
        $conexion->close();
        mostrar_error_usuarios(500, "No fue posible cambiar el estado de la cuenta.");
    }

    $stmt->bind_param("ii", $nuevoEstado, $idUsuario);
    if (!$stmt->execute()) {
        error_log("No se pudo cambiar el estado de la cuenta: " . $stmt->error);
        $stmt->close();
        $conexion->close();
        mostrar_error_usuarios(500, "No fue posible cambiar el estado de la cuenta.");
    }

    $stmt->close();
    $conexion->close();
    $_SESSION["mensaje_admin_usuarios"] = $nuevoEstado === 1
        ? "La cuenta se activó correctamente."
        : "La cuenta se desactivó correctamente.";
    header("Location: admin_usuarios.php", true, 303);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    header("Allow: GET, POST");
    exit("Esta página solo acepta solicitudes GET y POST.");
}

require_once __DIR__ . "/php/conexion.php";
$resultado = $conexion->query(
    "SELECT idUsuario, usuNombre, usuApellido, usuCorreo, usuTelefono,
            usuAdministrador, usuActivo
     FROM usuario
     ORDER BY usuNombre, usuApellido, idUsuario"
);
if (!$resultado) {
    error_log("No se pudo consultar la lista de usuarios: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar los usuarios.");
}

$usuarios = $resultado->fetch_all(MYSQLI_ASSOC);
$conexion->close();
$usuarioNombre = htmlspecialchars($_SESSION["usuario_nombre"] ?? "Administrador", ENT_QUOTES, "UTF-8");
$tokenCSRF = htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8");
$mensaje = $_SESSION["mensaje_admin_usuarios"] ?? "";
unset($_SESSION["mensaje_admin_usuarios"]);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrar usuarios | FINNOVA</title>
    <link rel="stylesheet" href="Estilos/pag.principal.css?v=2">
    <link rel="stylesheet" href="Estilos/admin_usuario.css?v=2">
</head>
<body>
    <header>
        <a href="menu_administrador.php">
            <img class="logo" src="Estilos/img/logo_img.png" alt="Logo">
        </a>
        <a href="menu_administrador.php">
            <img class="logo-nombre" src="Estilos/img/Logo.png" alt="FINNOVA">
        </a>
        <h1>Administrar usuarios</h1>
        <div class="user-icon">
            <p>Administrador: <?= $usuarioNombre ?></p>
            <a href="perfil.php"><img src="Estilos/img/user-icon.png" alt="Perfil"></a>
        </div>
        <div class="sub-menu">
            <ul>
                <li><a href="menu_administrador.php">Panel principal</a></li>
                <li><a href="php/logout.php">Cerrar sesión</a></li>
            </ul>
        </div>
    </header>

    <main class="admin-usuarios">
        <nav class="menu" aria-label="Menú de administrador">
    <ul>
        <li><a href="menu_administrador.php">Panel principal</a></li>
        <li><a href="admin_usuarios.php" class="activo">Usuarios</a></li>
        <li><a href="reportes/usuarios.php">Reportes y métricas</a></li>
        <li><a href="admin_catalogos.php">Categorías</a></li>
        <li><a href="perfil.php">Mi perfil</a></li>
        <li><a href="php/logout.php">Cerrar sesión</a></li>
    </ul>
</nav>
        <h2>Cuentas registradas</h2>
        <p>Al desactivar una cuenta se conserva toda su información. Para solicitar su reactivación, su titular debe escribir a finnova@gmail.com.</p>

        <?php if ($mensaje !== ""): ?>
            <p class="mensaje-admin" role="status"><?= htmlspecialchars($mensaje, ENT_QUOTES, "UTF-8") ?></p>
        <?php endif; ?>

        <div class="tabla-usuarios-contenedor">
            <table class="tabla-usuarios">
                <thead>
                    <tr>
                        <th scope="col">Usuario</th>
                        <th scope="col">Correo</th>
                        <th scope="col">Teléfono</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usuarios as $usuario): ?>
                        <?php
                        // Escapa los datos personales antes de insertarlos en el HTML.
                        $idUsuario = (int) $usuario["idUsuario"];
                        $nombreCompleto = htmlspecialchars(
                            trim($usuario["usuNombre"] . " " . $usuario["usuApellido"]),
                            ENT_QUOTES,
                            "UTF-8"
                        );
                        $correo = htmlspecialchars($usuario["usuCorreo"], ENT_QUOTES, "UTF-8");
                        $telefono = htmlspecialchars($usuario["usuTelefono"], ENT_QUOTES, "UTF-8");
                        $esAdministrador = (int) $usuario["usuAdministrador"] === 1;
                        $estaActivo = (int) $usuario["usuActivo"] === 1;
                        $esUsuarioActual = $idUsuario === (int) $_SESSION["usuario_id"];
                        ?>
                        <tr>
                            <td><?= $nombreCompleto ?><?= $esUsuarioActual ? " (tú)" : "" ?></td>
                            <td><?= $correo ?></td>
                            <td><?= $telefono ?></td>
                            <td><?= $esAdministrador ? "Administrador" : "Usuario" ?></td>
                            <td><?= $estaActivo ? "Activo" : "Desactivado" ?></td>
                            <td>
                                <?php if ($esUsuarioActual && $estaActivo): ?>
                                    <span>Cuenta actual</span>
                                <?php else: ?>
                                    <!-- El formulario envía la acción por POST sin usar JavaScript. -->
                                    <form method="POST" action="admin_usuarios.php">
                                        <input type="hidden" name="idUsuario" value="<?= $idUsuario ?>">
                                        <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                                        <?php if ($estaActivo): ?>
                                            <input type="hidden" name="accion" value="desactivar">
                                            <button class="boton-estado desactivar" type="submit">Desactivar</button>
                                        <?php else: ?>
                                            <input type="hidden" name="accion" value="activar">
                                            <button class="boton-estado" type="submit">Activar</button>
                                        <?php endif; ?>
                                    </form>
                                    <?php if (!$esUsuarioActual): ?>
                                        <form class="formulario-rol" method="POST" action="admin_usuarios.php">
                                            <input type="hidden" name="idUsuario" value="<?= $idUsuario ?>">
                                            <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                                            <?php if ($esAdministrador): ?>
                                                <input type="hidden" name="accion" value="degradar">
                                                <button class="boton-estado degradar" type="submit">Retirar administrador</button>
                                            <?php else: ?>
                                                <input type="hidden" name="accion" value="promover">
                                                <button class="boton-estado promover" type="submit">Hacer administrador</button>
                                            <?php endif; ?>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($usuarios === []): ?>
                        <tr><td colspan="6">Todavía no hay usuarios registrados.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <a class="enlace-admin volver-admin" href="menu_administrador.php">Volver al panel</a>
    </main>
</body>
</html>
