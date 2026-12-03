<?php
require_once __DIR__ . "/php/sesion.php";

if (!isset($_SESSION["usuario_id"])) {
    header("Location: login.php");
    exit;
}

if (empty($_SESSION["usuario_es_administrador"])) {
    http_response_code(403);
    exit("No tienes permiso para administrar los catálogos.");
}

if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function mostrar_error_catalogos(int $codigo, string $mensaje): void
{
    http_response_code($codigo);
    $mensajeSeguro = htmlspecialchars($mensaje, ENT_QUOTES, "UTF-8");
    echo "<!DOCTYPE html>
<html lang=\"es\">
<head>
    <meta charset=\"UTF-8\">
    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">
    <title>Error al administrar categorias</title>
</head>
<body>
    <main>
        <h1>No se pudo completar la acción</h1>
        <p>{$mensajeSeguro}</p>
        <a href=\"admin_catalogos.php\">Volver a catálogos</a>
    </main>
</body>
</html>";
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $tokenEnviado = $_POST["csrf_token"] ?? "";
    if (!is_string($tokenEnviado) || !hash_equals($_SESSION["csrf_token"], $tokenEnviado)) {
        mostrar_error_catalogos(403, "La solicitud expiró o no es válida.");
    }

    $accion = $_POST["accion"] ?? "";
    if (!is_string($accion) || !in_array($accion, ["agregar", "editar", "estado"], true)) {
        mostrar_error_catalogos(400, "La acción solicitada no es válida.");
    }

    $tipo = $_POST["tipo"] ?? "";
    if (!is_string($tipo) || !in_array($tipo, ["ingreso", "gasto"], true)) {
        mostrar_error_catalogos(400, "Selecciona un tipo válido.");
    }

    $idEntrada = $_POST["idCatalogo"] ?? "";
    $idCatalogo = is_string($idEntrada)
        ? filter_var($idEntrada, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
        : false;
    if ($accion !== "agregar" && $idCatalogo === false) {
        mostrar_error_catalogos(400, "El nombre del catálogo seleccionado no es válido.");
    }

    $nombre = $_POST["nombre"] ?? "";
    if ($accion !== "estado") {
        if (!is_string($nombre)) {
            mostrar_error_catalogos(400, "El nombre enviado no es válido.");
        }
        $nombre = trim($nombre);
        $longitud = preg_match_all('/./us', $nombre, $coincidencias);
        if ($nombre === "" || $longitud === false || $longitud > 100) {
            mostrar_error_catalogos(400, "El nombre es obligatorio y no debe superar 100 caracteres.");
        }
    }

    require_once __DIR__ . "/php/conexion.php";
    try {
        if ($accion === "agregar") {
            $stmt = $conexion->prepare(
                "INSERT INTO catalogo_movimientos (catTipo, catNombre) VALUES (?, ?)"
            );
            if (!$stmt) {
                throw new RuntimeException($conexion->error);
            }
            $stmt->bind_param("ss", $tipo, $nombre);
            if (!$stmt->execute()) {
                throw new RuntimeException($stmt->error);
            }
            $stmt->close();
            $_SESSION["mensaje_admin_catalogos"] = "Se agregó el nombre predeterminado.";
        } elseif ($accion === "editar") {
            $stmt = $conexion->prepare(
                "UPDATE catalogo_movimientos
                 SET catTipo = ?, catNombre = ?
                 WHERE idCatalogo = ?"
            );
            if (!$stmt) {
                throw new RuntimeException($conexion->error);
            }
            $stmt->bind_param("ssi", $tipo, $nombre, $idCatalogo);
            if (!$stmt->execute()) {
                throw new RuntimeException($stmt->error);
            }
            if ($stmt->affected_rows === 0) {
                $stmt->close();
                $stmt = $conexion->prepare("SELECT idCatalogo FROM catalogo_movimientos WHERE idCatalogo = ?");
                if (!$stmt) {
                    throw new RuntimeException($conexion->error);
                }
                $stmt->bind_param("i", $idCatalogo);
                if (!$stmt->execute()) {
                    throw new RuntimeException($stmt->error);
                }
                $existe = $stmt->get_result()->fetch_assoc() !== null;
                $stmt->close();
                if (!$existe) {
                    $conexion->close();
                    mostrar_error_catalogos(404, "No se encontró el nombre seleccionado.");
                }
            } else {
                $stmt->close();
            }
            $_SESSION["mensaje_admin_catalogos"] = "Se actualizó el nombre predeterminado.";
        } else {
            $activoEntrada = $_POST["activo"] ?? "";
            if (!is_string($activoEntrada) || !in_array($activoEntrada, ["0", "1"], true)) {
                mostrar_error_catalogos(400, "El estado seleccionado no es válido.");
            }
            $activo = (int) $activoEntrada;
            $stmt = $conexion->prepare(
                "UPDATE catalogo_movimientos
                 SET catActivo = ?
                 WHERE idCatalogo = ? AND catTipo = ?"
            );
            if (!$stmt) {
                throw new RuntimeException($conexion->error);
            }
            $stmt->bind_param("iis", $activo, $idCatalogo, $tipo);
            if (!$stmt->execute()) {
                throw new RuntimeException($stmt->error);
            }
            if ($stmt->affected_rows === 0) {
                $stmt->close();
                $stmt = $conexion->prepare(
                    "SELECT idCatalogo FROM catalogo_movimientos
                     WHERE idCatalogo = ? AND catTipo = ?"
                );
                if (!$stmt) {
                    throw new RuntimeException($conexion->error);
                }
                $stmt->bind_param("is", $idCatalogo, $tipo);
                if (!$stmt->execute()) {
                    throw new RuntimeException($stmt->error);
                }
                $existe = $stmt->get_result()->fetch_assoc() !== null;
                $stmt->close();
                if (!$existe) {
                    $conexion->close();
                    mostrar_error_catalogos(404, "No se encontró el nombre seleccionado.");
                }
            } else {
                $stmt->close();
            }
            $_SESSION["mensaje_admin_catalogos"] = $activo === 1
                ? "Se activó el nombre predeterminado."
                : "Se desactivó el nombre predeterminado.";
        }
    } catch (mysqli_sql_exception $error) {
        error_log("No se pudo guardar un nombre del catálogo: " . $error->getMessage());
        $conexion->close();
        if ((int) $error->getCode() === 1062) {
            mostrar_error_catalogos(400, "Ya existe ese nombre para el tipo de movimiento seleccionado.");
        }
        mostrar_error_catalogos(500, "No fue posible guardar el cambio en el catálogo.");
    } catch (RuntimeException $error) {
        error_log("No se pudo guardar un nombre del catálogo: " . $error->getMessage());
        $conexion->close();
        mostrar_error_catalogos(500, "No fue posible guardar el cambio en el catálogo.");
    }

    $conexion->close();
    header("Location: admin_catalogos.php", true, 303);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    header("Allow: GET, POST");
    exit("Esta página solo acepta solicitudes GET y POST.");
}

require_once __DIR__ . "/php/conexion.php";
$resultado = $conexion->query(
    "SELECT idCatalogo, catTipo, catNombre, catActivo
     FROM catalogo_movimientos
     ORDER BY FIELD(catTipo, 'ingreso', 'gasto'), catActivo DESC, catNombre"
);
if (!$resultado) {
    error_log("No se pudo consultar el catálogo de movimientos: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el catálogo de nombres.");
}
$opciones = $resultado->fetch_all(MYSQLI_ASSOC);
$conexion->close();
$resumenCatalogo = [
    "ingreso" => 0,
    "gasto" => 0,
    "activo" => 0,
];
foreach ($opciones as $opcion) {
    $tipoResumen = (string) $opcion["catTipo"];
    if (isset($resumenCatalogo[$tipoResumen])) {
        $resumenCatalogo[$tipoResumen]++;
    }
    if ((int) $opcion["catActivo"] === 1) {
        $resumenCatalogo["activo"]++;
    }
}
$usuarioNombre = htmlspecialchars(
    $_SESSION["usuario_nombre"] ?? "Administrador",
    ENT_QUOTES,
    "UTF-8"
);
$tokenCSRF = htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8");
$mensaje = $_SESSION["mensaje_admin_catalogos"] ?? "";
unset($_SESSION["mensaje_admin_catalogos"]);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Categorias de ingresos y gastos | FINNOVA</title>
    <link rel="stylesheet" href="Estilos/pag.principal.css?v=2">
    <link rel="stylesheet" href="Estilos/admin_catalogo.css?v=2">
</head>
<body>
    <header>
        <a href="menu_administrador.php">
            <img class="logo" src="Estilos/img/logo_img.png" alt="Logo">
        </a>
        <a href="menu_administrador.php">
            <img class="logo-nombre" src="Estilos/img/Logo.png" alt="FINNOVA">
        </a>
        <h1>Categorias</h1>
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

    <main class="admin-usuarios catalogos-admin">
        <nav class="menu" aria-label="Menú de administrador">
            <ul>
                <li><a href="menu_administrador.php">Panel principal</a></li>
                <li><a href="admin_usuarios.php">Usuarios</a></li>
                <li><a href="reportes/usuarios.php">Reportes y métricas</a></li>
                <li><a href="admin_catalogos.php" class="activo">Catálogos</a></li>
                <li><a href="perfil.php">Mi perfil</a></li>
                <li><a href="php/logout.php">Cerrar sesión</a></li>
            </ul>
        </nav>

        <div class="contenido-catalogos">
            <div class="encabezado-catalogos">
                <div>
                    <p class="sobretitulo-catalogos">Administración / Movimientos</p>
                    <h2>Catálogos de movimientos</h2>
                    <p>Administra las opciones sugeridas al registrar ingresos y gastos. Los movimientos guardados no cambian al editar un nombre.</p>
                </div>
                <a class="enlace-admin volver-admin" href="menu_administrador.php">Volver al panel</a>
            </div>

            <section class="resumen-catalogos" aria-label="Resumen de catálogos">
                <article class="tarjeta-resumen">
                    <span>Total de nombres</span>
                    <strong><?= count($opciones) ?></strong>
                    <small>Opciones registradas</small>
                </article>
                <article class="tarjeta-resumen">
                    <span>Ingresos</span>
                    <strong><?= $resumenCatalogo["ingreso"] ?></strong>
                    <small>Nombres para ingresos</small>
                </article>
                <article class="tarjeta-resumen">
                    <span>Gastos</span>
                    <strong><?= $resumenCatalogo["gasto"] ?></strong>
                    <small>Nombres para gastos</small>
                </article>
                <article class="tarjeta-resumen">
                    <span>Activos</span>
                    <strong><?= $resumenCatalogo["activo"] ?></strong>
                    <small>Disponibles para usuarios</small>
                </article>
            </section>

            <?php if ($mensaje !== ""): ?>
                <p class="mensaje-admin" role="status"><?= htmlspecialchars($mensaje, ENT_QUOTES, "UTF-8") ?></p>
            <?php endif; ?>

            <section class="formulario-catalogo">
                <div class="titulo-seccion-catalogo">
                    <div>
                        <h3>Agregar nombre</h3>
                        <p>Añade una opción predeterminada al catálogo.</p>
                    </div>
                </div>
                <form method="POST" action="admin_catalogos.php">
                    <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                    <input type="hidden" name="accion" value="agregar">
                    <div class="campo-catalogo">
                        <label for="tipo-nuevo">Tipo de movimiento</label>
                        <select id="tipo-nuevo" name="tipo" required>
                            <option value="ingreso">Ingreso</option>
                            <option value="gasto">Gasto</option>
                        </select>
                    </div>
                    <div class="campo-catalogo campo-nombre-nuevo">
                        <label for="nombre-nuevo">Nombre predeterminado</label>
                        <input id="nombre-nuevo" name="nombre" type="text" maxlength="100" required>
                    </div>
                    <button class="boton-estado promover" type="submit">Agregar nombre</button>
                </form>
            </section>

            <section class="seccion-lista-catalogos" aria-labelledby="titulo-lista-catalogos">
                <div class="titulo-seccion-catalogo">
                    <div>
                        <h3 id="titulo-lista-catalogos">Nombres predeterminados</h3>
                        <p>Edita cada fila y guarda los cambios o activa y desactiva opciones.</p>
                    </div>
                    <span class="contador-catalogos"><?= count($opciones) ?> opciones</span>
                </div>
                <div class="tabla-usuarios-contenedor">
                    <table class="tabla-usuarios tabla-catalogos">
                        <thead>
                            <tr>
                                <th scope="col">Tipo</th>
                                <th scope="col">Nombre</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($opciones as $opcion): ?>
                                <?php
                                $idCatalogo = (int) $opcion["idCatalogo"];
                                $tipo = (string) $opcion["catTipo"];
                                $nombre = htmlspecialchars($opcion["catNombre"], ENT_QUOTES, "UTF-8");
                                $activo = (int) $opcion["catActivo"] === 1;
                                ?>
                                <tr>
                                    <td>
                                        <form id="catalogo-<?= $idCatalogo ?>" class="formulario-editar-catalogo"
                                              method="POST" action="admin_catalogos.php">
                                            <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                                            <input type="hidden" name="accion" value="editar">
                                            <input type="hidden" name="idCatalogo" value="<?= $idCatalogo ?>">
                                            <select name="tipo" aria-label="Tipo para <?= $nombre ?>">
                                                <option value="ingreso" <?= $tipo === "ingreso" ? "selected" : "" ?>>Ingreso</option>
                                                <option value="gasto" <?= $tipo === "gasto" ? "selected" : "" ?>>Gasto</option>
                                            </select>
                                        </form>
                                    </td>
                                    <td>
                                        <input form="catalogo-<?= $idCatalogo ?>" name="nombre" type="text"
                                            maxlength="100" value="<?= $nombre ?>"
                                            aria-label="Nombre predeterminado" required>
                                    </td>
                                    <td>
                                        <span class="estado-catalogo <?= $activo ? "estado-activo" : "estado-inactivo" ?>">
                                            <?= $activo ? "Activo" : "Desactivado" ?>
                                        </span>
                                    </td>
                                    <td class="acciones-catalogo">
                                        <button class="boton-estado guardar-catalogo" type="submit" form="catalogo-<?= $idCatalogo ?>">Guardar</button>
                                        <form class="formulario-estado-catalogo" method="POST" action="admin_catalogos.php">
                                            <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                                            <input type="hidden" name="accion" value="estado">
                                            <input type="hidden" name="idCatalogo" value="<?= $idCatalogo ?>">
                                            <input type="hidden" name="tipo" value="<?= htmlspecialchars($tipo, ENT_QUOTES, "UTF-8") ?>">
                                            <input type="hidden" name="activo" value="<?= $activo ? "0" : "1" ?>">
                                            <button class="boton-estado <?= $activo ? "desactivar" : "promover" ?>" type="submit">
                                                <?= $activo ? "Desactivar" : "Activar" ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if ($opciones === []): ?>
                                <tr><td colspan="4">No hay nombres en el catálogo.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>
</body>
</html>
