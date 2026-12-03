<?php
require_once __DIR__ . "/sesion.php";

if (!isset($_SESSION["usuario_id"]) || !filter_var($_SESSION["usuario_id"], FILTER_VALIDATE_INT)) {
    header("Location: ../login.php");
    exit;
}

$vistaEntrada = $_GET["vista"] ?? "";
$esVistaPrioritarios = is_string($vistaEntrada) && $vistaEntrada === "prioritarios";
$esVistaVarios = is_string($vistaEntrada) && $vistaEntrada === "varios";
$esVistaGrupo = $esVistaPrioritarios || $esVistaVarios;
$categoriaId = null;
if (!$esVistaGrupo) {
    $categoriaEntrada = $_GET["idCategoria"] ?? null;
    $categoriaId = is_string($categoriaEntrada) ? filter_var($categoriaEntrada, FILTER_VALIDATE_INT) : false;
    if ($categoriaId === false || $categoriaId < 1) {
        http_response_code(400);
        exit("La categoría solicitada no es válida.");
    }
}

require_once __DIR__ . "/conexion.php";
if ($esVistaGrupo) {
    $categoria = null;
    $tituloConsulta = $esVistaPrioritarios ? "Gastos prioritarios" : "Gastos Varios";
    $stmtGastos = $conexion->prepare(
        "SELECT g.idGasto, g.gasFecha, g.gasMonto, g.gasNombre, g.gasPrioritario,
                g.gasMostrarEnPrioritarios, g.gasCategoriaId, c.catNombre,
                s.idSubgasto, s.subNombre, s.subMonto
         FROM gastos g
         INNER JOIN categorias c
            ON c.idCategoria = g.gasCategoriaId AND c.catModulo = 'gastos'
         LEFT JOIN subgastos s ON s.subGasto = g.idGasto
         WHERE g.gasUsuario = ? AND g.gasPrioritario = ?
         ORDER BY g.gasFecha DESC, g.idGasto DESC, s.idSubgasto"
    );
} else {
    $stmtCategoria = $conexion->prepare(
        "SELECT idCategoria, catNombre
         FROM categorias
         WHERE idCategoria = ? AND catModulo = 'gastos'"
    );
    if (!$stmtCategoria) {
        error_log("No fue posible preparar la consulta de la categoría de gastos: " . $conexion->error);
        $conexion->close();
        http_response_code(500);
        exit("No fue posible cargar la consulta de gastos.");
    }
    $stmtCategoria->bind_param("i", $categoriaId);
    if (!$stmtCategoria->execute()) {
        error_log("No fue posible consultar la categoría de gastos: " . $stmtCategoria->error);
        $stmtCategoria->close();
        $conexion->close();
        http_response_code(500);
        exit("No fue posible cargar la consulta de gastos.");
    }
    $categoria = $stmtCategoria->get_result()->fetch_assoc();
    $stmtCategoria->close();
    if (!$categoria) {
        $conexion->close();
        http_response_code(404);
        exit("No se encontró la categoría solicitada.");
    }

    $tituloConsulta = (string) $categoria["catNombre"];
    if ($tituloConsulta === "Servicios") {
        $tituloConsulta = "Pago de Servicios";
    }
    $stmtGastos = $conexion->prepare(
        "SELECT g.idGasto, g.gasFecha, g.gasMonto, g.gasNombre, g.gasPrioritario,
                g.gasMostrarEnPrioritarios, g.gasCategoriaId, c.catNombre,
                s.idSubgasto, s.subNombre, s.subMonto
         FROM gastos g
         INNER JOIN categorias c
            ON c.idCategoria = g.gasCategoriaId AND c.catModulo = 'gastos'
         LEFT JOIN subgastos s ON s.subGasto = g.idGasto
         WHERE g.gasUsuario = ? AND g.gasCategoriaId = ?
         ORDER BY g.gasFecha DESC, g.idGasto DESC, s.idSubgasto"
    );
}
if (!$stmtGastos) {
    error_log("No fue posible preparar la consulta de gastos: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar la consulta de gastos.");
}
$usuarioId = (int) $_SESSION["usuario_id"];
if ($esVistaGrupo) {
    $prioritarioFiltro = $esVistaPrioritarios ? 1 : 0;
    $stmtGastos->bind_param("ii", $usuarioId, $prioritarioFiltro);
} else {
    $stmtGastos->bind_param("ii", $usuarioId, $categoriaId);
}
if (!$stmtGastos->execute()) {
    error_log("No fue posible consultar los gastos: " . $stmtGastos->error);
    $stmtGastos->close();
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar la consulta de gastos.");
}
$resultadoGastos = $stmtGastos->get_result();
$gastosPorId = [];
while ($fila = $resultadoGastos->fetch_assoc()) {
    $idGasto = (int) $fila["idGasto"];
    if (!isset($gastosPorId[$idGasto])) {
        $gastosPorId[$idGasto] = [
            "idGasto" => $idGasto,
            "gasFecha" => $fila["gasFecha"],
            "gasMonto" => (float) $fila["gasMonto"],
            "gasNombre" => $fila["gasNombre"],
            "gasPrioritario" => (int) $fila["gasPrioritario"],
            "gasMostrarEnPrioritarios" => (int) $fila["gasMostrarEnPrioritarios"],
            "idCategoria" => (int) $fila["gasCategoriaId"],
            "catNombre" => $fila["catNombre"],
            "subgastos" => []
        ];
    }
    if ($fila["idSubgasto"] !== null) {
        $gastosPorId[$idGasto]["subgastos"][] = [
            "nombre" => $fila["subNombre"],
            "monto" => (float) $fila["subMonto"]
        ];
    }
}
$gastos = array_values($gastosPorId);
$stmtGastos->close();
$conexion->close();

$total = array_sum(array_map(static function (array $gasto): float {
    return (float) $gasto["gasMonto"];
}, $gastos));
$usuarioNombre = htmlspecialchars($_SESSION["usuario_nombre"] ?? "Usuario", ENT_QUOTES, "UTF-8");
$dinero = static fn(float $valor): string => "$" . number_format($valor, 2, ",", ".");
if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$tokenCSRF = htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consulta de <?= htmlspecialchars($tituloConsulta, ENT_QUOTES, "UTF-8") ?> - Finnova</title>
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
            <div class="total">
                <label for="total-restante">Total restante:</label>
                <input type="text" id="total-restante" value="<?= htmlspecialchars($totalRestanteMenuTexto, ENT_QUOTES, "UTF-8") ?>" readonly>
            </div>
        </aside>

        <section class="contenido consulta-gastos" aria-labelledby="titulo-consulta">
            <nav class="ruta-consulta" aria-label="Ruta de navegación">
                <a href="gastos.php">Gastos</a>
                <span aria-hidden="true">/</span>
                <span><?= htmlspecialchars($tituloConsulta, ENT_QUOTES, "UTF-8") ?></span>
            </nav>

            <div class="encabezado-consulta">
                <div>
                    <h2 id="titulo-consulta"><?= htmlspecialchars($tituloConsulta, ENT_QUOTES, "UTF-8") ?></h2>
                    <p>
                        <?php if ($esVistaPrioritarios): ?>
                            Consulta todos tus gastos marcados como prioritarios.
                        <?php elseif ($esVistaVarios): ?>
                            Consulta todos tus gastos sin marcar como prioritarios.
                        <?php else: ?>
                            Consulta los gastos registrados en esta categoría.
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <article class="resumen-consulta">
                <span>
                    <?= count($gastos) ?>
                    <?= count($gastos) === 1 ? "gasto registrado" : "gastos registrados" ?>
                </span>
                <strong>Total pagado: <?= htmlspecialchars($dinero($total), ENT_QUOTES, "UTF-8") ?></strong>
            </article>

            <div class="acciones-consulta">
                <a class="btn-agregar" href="<?= $esVistaGrupo
                    ? "formulario_gasto.php"
                    : "formulario_gasto.php?idCategoria=" . (int) $categoria["idCategoria"] ?>">
                    <span aria-hidden="true">+</span> Agregar gasto
                </a>
                <a class="btn-cancelar" href="gastos.php">Volver a gastos</a>
            </div>

            <?php if ($gastos): ?>
                <div class="lista-consulta">
                    <?php foreach ($gastos as $gasto): ?>
                        <?php
                        $fecha = htmlspecialchars((string) $gasto["gasFecha"], ENT_QUOTES, "UTF-8");
                        $fechaVisible = htmlspecialchars(date("d/m/Y", strtotime($gasto["gasFecha"])), ENT_QUOTES, "UTF-8");
                        ?>
                        <article class="fila-consulta">
                            <div>
                                <h3><?= htmlspecialchars($gasto["gasNombre"], ENT_QUOTES, "UTF-8") ?></h3>
                                <?php if ($esVistaGrupo): ?>
                                    <span class="categoria-gasto">
                                        <?= htmlspecialchars(
                                            $gasto["catNombre"] === "Servicios" ? "Pago de Servicios" : $gasto["catNombre"],
                                            ENT_QUOTES,
                                            "UTF-8"
                                        ) ?>
                                    </span>
                                <?php endif; ?>
                                <time datetime="<?= $fecha ?>"><?= $fechaVisible ?></time>
                                <?php if ($gasto["subgastos"]): ?>
                                    <details class="detalle-gastos">
                                        <summary>Ver subgastos (<?= count($gasto["subgastos"]) ?>)</summary>
                                        <ul class="servicios-lista">
                                            <?php foreach ($gasto["subgastos"] as $subgasto): ?>
                                                <li class="servicio">
                                                    <span><?= htmlspecialchars($subgasto["nombre"], ENT_QUOTES, "UTF-8") ?></span>
                                                    <span><?= htmlspecialchars($dinero($subgasto["monto"]), ENT_QUOTES, "UTF-8") ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </details>
                                <?php endif; ?>
                                <?php if ($esVistaGrupo): ?>
                                    <form class="form-prioridad" action="actualizar_prioridad_gasto.php" method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                                        <input type="hidden" name="idGasto" value="<?= $gasto["idGasto"] ?>">
                                        <input type="hidden" name="mostrar_en_prioritarios"
                                               value="<?= $gasto["gasMostrarEnPrioritarios"] ?>">
                                        <input type="hidden" name="origen"
                                               value="<?= $esVistaPrioritarios ? "prioritarios" : "varios" ?>">
                                        <label class="opcion-gasto" for="prioritario-<?= $gasto["idGasto"] ?>">
                                            <input id="prioritario-<?= $gasto["idGasto"] ?>"
                                                   name="es_prioritario" type="checkbox" value="1"
                                                <?= $gasto["gasPrioritario"] === 1 ? "checked" : "" ?>>
                                            <span>Gasto prioritario</span>
                                        </label>
                                        <button class="btn-secundario" type="submit">Guardar prioridad</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                            <strong><?= htmlspecialchars($dinero((float) $gasto["gasMonto"]), ENT_QUOTES, "UTF-8") ?></strong>
                            <div class="acciones-registro-gasto">
                                <a class="btn-accion-gasto"
                                   href="detalle_gasto.php?idGasto=<?= (int) $gasto["idGasto"] ?>">Ver detalle</a>
                                <a class="btn-accion-gasto btn-editar-gasto"
                                   href="editar_gasto.php?idGasto=<?= (int) $gasto["idGasto"] ?>">Editar</a>
                                <form class="form-eliminar-gasto" action="eliminar_gasto.php" method="POST">
                                    <input type="hidden" name="idGasto" value="<?= (int) $gasto["idGasto"] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                                    <button class="btn-accion-gasto btn-eliminar-gasto" type="submit">Eliminar</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="sin-gastos">
                    <?php if ($esVistaPrioritarios): ?>
                        Todavía no tienes gastos marcados como prioritarios.
                    <?php elseif ($esVistaVarios): ?>
                        Todavía no tienes gastos sin marcar como prioritarios.
                    <?php else: ?>
                        Todavía no hay gastos registrados en esta categoría.
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
