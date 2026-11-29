<?php
require_once __DIR__ . "/sesion.php";

if (!isset($_SESSION["usuario_id"]) || !filter_var($_SESSION["usuario_id"], FILTER_VALIDATE_INT)) {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/conexion.php";

$sql = "SELECT c.idCategoria, c.catNombre, c.catPrioritaria,
               g.idGasto, g.gasNombre, g.gasFecha, g.gasMonto,
               g.gasPrioritario, g.gasMostrarEnPrioritarios, g.gasTieneSubgastos,
               s.idSubgasto, s.subNombre, s.subMonto
        FROM gastos g
        INNER JOIN categorias c
            ON c.idCategoria = g.gasCategoriaId
           AND c.catModulo = 'gastos'
        LEFT JOIN subgastos s ON s.subGasto = g.idGasto
        WHERE g.gasUsuario = ?
        ORDER BY g.gasPrioritario DESC, g.gasMostrarEnPrioritarios DESC,
                 c.catPrioritaria DESC, g.gasFecha DESC, g.idGasto DESC, s.idSubgasto";
$stmt = $conexion->prepare($sql);
if (!$stmt) {
    error_log("No fue posible preparar la consulta de gastos: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar tus gastos.");
}

$usuarioId = (int) $_SESSION["usuario_id"];
$stmt->bind_param("i", $usuarioId);
if (!$stmt->execute()) {
    error_log("No fue posible consultar los gastos: " . $stmt->error);
    $stmt->close();
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar tus gastos.");
}

$resultado = $stmt->get_result();
$gastosPorId = [];
while ($fila = $resultado->fetch_assoc()) {
    $idGasto = (int) $fila["idGasto"];
    if (!isset($gastosPorId[$idGasto])) {
        $gastosPorId[$idGasto] = [
            "idGasto" => $idGasto,
            "idCategoria" => (int) $fila["idCategoria"],
            "catNombre" => $fila["catNombre"],
            "gasNombre" => $fila["gasNombre"],
            "gasFecha" => $fila["gasFecha"],
            "gasMonto" => (float) $fila["gasMonto"],
            "gasPrioritario" => (int) $fila["gasPrioritario"],
            "gasMostrarEnPrioritarios" => (int) $fila["gasMostrarEnPrioritarios"],
            "gasTieneSubgastos" => (int) $fila["gasTieneSubgastos"],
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
$prioritarios = [];
$prioritariosFuera = [];
$gastosVarios = [];
foreach ($gastosPorId as $gasto) {
    if ($gasto["gasPrioritario"] === 1) {
        if ($gasto["gasMostrarEnPrioritarios"] === 1) {
            $prioritarios[] = $gasto;
        } else {
            $prioritariosFuera[] = $gasto;
        }
    } else {
        $gastosVarios[] = $gasto;
    }
}
$totalGrupo = static function (array $gastos): float {
    return array_sum(array_column($gastos, "gasMonto"));
};

$stmt->close();
$conexion->close();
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
    <title>Gastos - Finnova</title>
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
                <input type="text" id="total-restante" value="$0.00" readonly>
            </div>
        </aside>

        <section class="contenido" aria-label="Resumen de gastos">
            <div class="barra-acciones">
                <h2 class="organizar"><span aria-hidden="true">↕</span> Organizar</h2>
                <a class="btn-agregar" href="formulario_gasto.php">
                    <span aria-hidden="true">+</span> Agregar gastos
                </a>
            </div>

            <?php $todosPrioritarios = array_merge($prioritarios, $prioritariosFuera); ?>
            <div class="lista-gastos" aria-label="Resumen de gastos">
                <article class="tarjeta-gasto tarjeta-resumen-gastos">
                    <h2>Gastos prioritarios</h2>
                    <p class="categoria-gasto">
                        <?= count($todosPrioritarios) ?>
                        <?= count($todosPrioritarios) === 1 ? "gasto prioritario" : "gastos prioritarios" ?>
                    </p>
                    <p class="total-gasto">
                        <span>Total</span>
                        <strong><?= htmlspecialchars($dinero($totalGrupo($todosPrioritarios)), ENT_QUOTES, "UTF-8") ?></strong>
                    </p>
                    <a class="btn-ver" href="consultar_gastos.php?vista=prioritarios">Ver gastos prioritarios</a>
                </article>

                <article class="tarjeta-gasto tarjeta-resumen-gastos">
                    <h2>Gastos Varios</h2>
                    <p class="categoria-gasto">
                        <?= count($gastosVarios) ?>
                        <?= count($gastosVarios) === 1 ? "gasto" : "gastos" ?>
                    </p>
                    <p class="total-gasto">
                        <span>Total</span>
                        <strong><?= htmlspecialchars($dinero($totalGrupo($gastosVarios)), ENT_QUOTES, "UTF-8") ?></strong>
                    </p>
                    <a class="btn-ver" href="consultar_gastos.php?vista=varios">Ver gastos varios</a>
                </article>

                <?php foreach ($prioritariosFuera as $gasto): ?>
                    <?php
                    $nombreCategoria = (string) $gasto["catNombre"];
                    $tituloCategoria = $nombreCategoria === "Servicios" ? "Pago de Servicios" : $nombreCategoria;
                    $urlConsulta = "consultar_gastos.php?idCategoria=" . $gasto["idCategoria"];
                    ?>
                    <article class="tarjeta-gasto">
                        <div class="titulo-gasto">
                            <h3><?= htmlspecialchars($gasto["gasNombre"], ENT_QUOTES, "UTF-8") ?></h3>
                            <span class="categoria-gasto">
                                <?= htmlspecialchars($tituloCategoria, ENT_QUOTES, "UTF-8") ?>
                            </span>
                        </div>
                        <p class="detalle-monto-fecha">
                            <?= htmlspecialchars(date("d/m/Y", strtotime($gasto["gasFecha"])), ENT_QUOTES, "UTF-8") ?>
                        </p>
                        <p class="total-gasto">
                            <span>Total pagado</span>
                            <strong><?= htmlspecialchars($dinero($gasto["gasMonto"]), ENT_QUOTES, "UTF-8") ?></strong>
                        </p>
                        <form class="form-prioridad" action="actualizar_prioridad_gasto.php" method="POST">
                            <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                            <input type="hidden" name="idGasto" value="<?= $gasto["idGasto"] ?>">
                            <input type="hidden" name="mostrar_en_prioritarios" value="0">
                            <label class="opcion-gasto" for="prioritario-<?= $gasto["idGasto"] ?>">
                                <input id="prioritario-<?= $gasto["idGasto"] ?>"
                                       name="es_prioritario" type="checkbox" value="1" checked>
                                <span>Gasto prioritario</span>
                            </label>
                            <button class="btn-secundario" type="submit">Guardar prioridad</button>
                        </form>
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
                        <a class="btn-ver" href="<?= htmlspecialchars($urlConsulta, ENT_QUOTES, "UTF-8") ?>">
                            <?= $nombreCategoria === "Servicios" ? "Ver servicios" : "Ver gastos" ?>
                        </a>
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
        </section>
    </main>
</body>
</html>
