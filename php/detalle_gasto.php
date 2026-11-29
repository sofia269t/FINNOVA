<?php
require_once __DIR__ . "/sesion.php";

if (!isset($_SESSION["usuario_id"]) || !filter_var($_SESSION["usuario_id"], FILTER_VALIDATE_INT)) {
    header("Location: ../login.php");
    exit;
}

$idEntrada = $_GET["idGasto"] ?? "";
$idGasto = is_string($idEntrada)
    ? filter_var($idEntrada, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
if ($idGasto === false) {
    http_response_code(400);
    exit("El identificador del gasto no es válido.");
}

require_once __DIR__ . "/conexion.php";
$stmt = $conexion->prepare(
    "SELECT g.idGasto, g.gasNombre, g.gasFecha, g.gasMonto, g.gasPrioritario,
            g.gasMostrarEnPrioritarios, g.gasTieneSubgastos, g.gasCategoriaId,
            c.catNombre
     FROM gastos g
     INNER JOIN categorias c
        ON c.idCategoria = g.gasCategoriaId AND c.catModulo = 'gastos'
     WHERE g.idGasto = ? AND g.gasUsuario = ?"
);
if (!$stmt) {
    error_log("No fue posible preparar el detalle del gasto: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el detalle del gasto.");
}
$usuarioId = (int) $_SESSION["usuario_id"];
$stmt->bind_param("ii", $idGasto, $usuarioId);
if (!$stmt->execute()) {
    error_log("No fue posible consultar el detalle del gasto: " . $stmt->error);
    $stmt->close();
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el detalle del gasto.");
}
$gasto = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$gasto) {
    $conexion->close();
    http_response_code(404);
    exit("No se encontró el gasto solicitado.");
}

$stmtSubgastos = $conexion->prepare(
    "SELECT subNombre, subMonto FROM subgastos WHERE subGasto = ? ORDER BY idSubgasto"
);
if (!$stmtSubgastos) {
    error_log("No fue posible preparar el detalle de subgastos: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el detalle del gasto.");
}
$stmtSubgastos->bind_param("i", $idGasto);
if (!$stmtSubgastos->execute()) {
    error_log("No fue posible consultar los subgastos: " . $stmtSubgastos->error);
    $stmtSubgastos->close();
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el detalle del gasto.");
}
$subgastos = $stmtSubgastos->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtSubgastos->close();
$conexion->close();

if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$usuarioNombre = htmlspecialchars($_SESSION["usuario_nombre"] ?? "Usuario", ENT_QUOTES, "UTF-8");
$tokenCSRF = htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8");
$tituloCategoria = $gasto["catNombre"] === "Servicios" ? "Pago de Servicios" : $gasto["catNombre"];
$dinero = static fn(float $valor): string => "$" . number_format($valor, 2, ",", ".");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalle de <?= htmlspecialchars($gasto["gasNombre"], ENT_QUOTES, "UTF-8") ?> - Finnova</title>
    <link rel="stylesheet" href="../Estilos/ingresos-pagina.css?v=3">
    <link rel="stylesheet" href="../Estilos/Gastos.css?v=7">
</head>
<body>
    <header class="encabezado">
        <a href="../pag.principal.php" aria-label="Ir al inicio">
            <img class="logo" src="../Estilos/img/logo_img.png" alt="Logo de Finnova">
        </a>
        <a href="../pag.principal.php" aria-label="Ir al inicio">
            <img class="logo-nombre" src="../Estilos/img/Logo.png" alt="Finnova">
        </a>
        <h1>Gastos</h1>
        <div class="usuario">
            <span><?= $usuarioNombre ?></span>
            <a href="../perfil.php" aria-label="Ver perfil">
                <img src="../Estilos/img/user-icon.png" alt="">
            </a>
        </div>
        <nav class="sub-menu" aria-label="Opciones de usuario">
            <a href="../perfil.php">Perfil</a>
            <a href="logout.php">Cerrar sesión</a>
        </nav>
    </header>

    <main>
        <aside class="menu">
            <nav aria-label="Navegación principal">
                <ul>
                    <li><a href="ingresos.php">Ingresos</a></li>
                    <li><a href="gastos.php" class="activo" aria-current="page">Gastos</a></li>
                    <li><a href="../ahorros.php">Ahorros</a></li>
                    <li><a href="../metas.php">Metas</a></li>
                    <li><a href="../presupuesto.php">Presupuesto</a></li>
                    <li><a href="../reportes/finanzas.php">Reportes</a></li>
                </ul>
            </nav>
        </aside>

        <section class="contenido consulta-gastos" aria-labelledby="titulo-detalle-gasto">
            <nav class="ruta-consulta" aria-label="Ruta de navegación">
                <a href="gastos.php">Gastos</a>
                <span aria-hidden="true">/</span>
                <a href="consultar_gastos.php?idCategoria=<?= (int) $gasto["gasCategoriaId"] ?>">
                    <?= htmlspecialchars($tituloCategoria, ENT_QUOTES, "UTF-8") ?>
                </a>
                <span aria-hidden="true">/</span>
                <span>Detalle</span>
            </nav>

            <article class="detalle-gasto-completo">
                <div class="encabezado-consulta">
                    <div>
                        <h2 id="titulo-detalle-gasto"><?= htmlspecialchars($gasto["gasNombre"], ENT_QUOTES, "UTF-8") ?></h2>
                        <p><?= htmlspecialchars($tituloCategoria, ENT_QUOTES, "UTF-8") ?></p>
                    </div>
                </div>
                <dl class="datos-detalle-gasto">
                    <div>
                        <dt>Fecha</dt>
                        <dd><?= htmlspecialchars(date("d/m/Y", strtotime($gasto["gasFecha"])), ENT_QUOTES, "UTF-8") ?></dd>
                    </div>
                    <div>
                        <dt>Monto total</dt>
                        <dd><?= htmlspecialchars($dinero((float) $gasto["gasMonto"]), ENT_QUOTES, "UTF-8") ?></dd>
                    </div>
                    <div>
                        <dt>Prioridad</dt>
                        <dd><?= (int) $gasto["gasPrioritario"] === 1 ? "Prioritario" : "Gastos Varios" ?></dd>
                    </div>
                    <?php if ((int) $gasto["gasPrioritario"] === 1): ?>
                        <div>
                            <dt>Ubicación</dt>
                            <dd><?= (int) $gasto["gasMostrarEnPrioritarios"] === 1
                                ? "Tarjeta de gastos prioritarios"
                                : "Tarjeta independiente" ?></dd>
                        </div>
                    <?php endif; ?>
                </dl>

                <section class="detalle-gasto-sublista" aria-labelledby="titulo-subgastos">
                    <h3 id="titulo-subgastos">Desglose de subgastos</h3>
                    <?php if ($subgastos): ?>
                        <ul class="servicios-lista">
                            <?php foreach ($subgastos as $subgasto): ?>
                                <li class="servicio">
                                    <span><?= htmlspecialchars($subgasto["subNombre"], ENT_QUOTES, "UTF-8") ?></span>
                                    <span><?= htmlspecialchars($dinero((float) $subgasto["subMonto"]), ENT_QUOTES, "UTF-8") ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p>Este gasto no tiene subgastos registrados.</p>
                    <?php endif; ?>
                </section>

                <div class="acciones-registro-gasto">
                    <a class="btn-accion-gasto btn-editar-gasto"
                       href="editar_gasto.php?idGasto=<?= (int) $gasto["idGasto"] ?>">Editar gasto</a>
                    <form class="form-eliminar-gasto" action="eliminar_gasto.php" method="POST">
                        <input type="hidden" name="idGasto" value="<?= (int) $gasto["idGasto"] ?>">
                        <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                        <button class="btn-accion-gasto btn-eliminar-gasto" type="submit">Eliminar gasto</button>
                    </form>
                    <a class="btn-cancelar" href="gastos.php">Volver a gastos</a>
                </div>
            </article>
        </section>
    </main>
</body>
</html>
