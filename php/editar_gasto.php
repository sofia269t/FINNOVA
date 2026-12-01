<?php
require_once __DIR__ . "/sesion.php";

if (!isset($_SESSION["usuario_id"]) || !filter_var($_SESSION["usuario_id"], FILTER_VALIDATE_INT)) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SERVER["REQUEST_METHOD"], ["GET", "POST"], true)) {
    http_response_code(405);
    header("Allow: GET, POST");
    exit("Esta página solo acepta solicitudes GET y POST.");
}

if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$idEntrada = $_SERVER["REQUEST_METHOD"] === "POST"
    ? ($_POST["idGasto"] ?? "")
    : ($_GET["idGasto"] ?? "");
$idGasto = is_string($idEntrada)
    ? filter_var($idEntrada, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
if ($idGasto === false) {
    http_response_code(400);
    exit("El identificador del gasto no es válido.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $tokenEnviado = $_POST["csrf_token"] ?? "";
    if (!is_string($tokenEnviado) || !hash_equals($_SESSION["csrf_token"], $tokenEnviado)) {
        http_response_code(403);
        exit("La solicitud expiró. Vuelve a abrir el gasto e inténtalo de nuevo.");
    }
}

$usuarioId = (int) $_SESSION["usuario_id"];
require_once __DIR__ . "/conexion.php";

$stmtGasto = $conexion->prepare(
    "SELECT idGasto, gasFecha, gasMonto, gasCategoriaId, gasPrioritario,
            gasMostrarEnPrioritarios, gasTieneSubgastos, gasNombre
     FROM gastos
     WHERE idGasto = ? AND gasUsuario = ?"
);
if (!$stmtGasto) {
    error_log("No fue posible preparar la consulta del gasto a editar: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el gasto.");
}
$stmtGasto->bind_param("ii", $idGasto, $usuarioId);
if (!$stmtGasto->execute()) {
    error_log("No fue posible consultar el gasto a editar: " . $stmtGasto->error);
    $stmtGasto->close();
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el gasto.");
}
$gasto = $stmtGasto->get_result()->fetch_assoc();
$stmtGasto->close();
if (!$gasto) {
    $conexion->close();
    http_response_code(404);
    exit("No se encontró el gasto solicitado.");
}

$resultadoCategorias = $conexion->query(
    "SELECT idCategoria, catNombre, catPrioritaria
     FROM categorias
     WHERE catModulo = 'gastos'
     ORDER BY (catNombre = 'Gastos Varios') DESC, catPrioritaria DESC, catNombre ASC"
);
if (!$resultadoCategorias) {
    error_log("No fue posible cargar categorías para editar el gasto: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el formulario de edición.");
}
$categorias = $resultadoCategorias->fetch_all(MYSQLI_ASSOC);

require_once __DIR__ . "/funciones_catalogo_movimientos.php";
try {
    $nombresGasto = obtenerOpcionesNombreMovimiento($conexion, "gasto");
} catch (RuntimeException $error) {
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar las opciones de nombres.");
}
$catalogoSeleccionado = "otro";
$nombrePersonalizadoActual = (string) $gasto["gasNombre"];
foreach ($nombresGasto as $opcion) {
    if ((string) $opcion["catNombre"] === $nombrePersonalizadoActual) {
        $catalogoSeleccionado = (string) $opcion["idCatalogo"];
        $nombrePersonalizadoActual = "";
        break;
    }
}

$subgastosActuales = [];
$stmtSubgastos = $conexion->prepare(
    "SELECT subNombre, subMonto FROM subgastos WHERE subGasto = ? ORDER BY idSubgasto"
);
if (!$stmtSubgastos) {
    error_log("No fue posible preparar la consulta de subgastos: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el desglose del gasto.");
}
$stmtSubgastos->bind_param("i", $idGasto);
if (!$stmtSubgastos->execute()) {
    error_log("No fue posible consultar los subgastos: " . $stmtSubgastos->error);
    $stmtSubgastos->close();
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el desglose del gasto.");
}
$resultadoSubgastos = $stmtSubgastos->get_result();
while ($subgasto = $resultadoSubgastos->fetch_assoc()) {
    $subgastosActuales[] = [
        "nombre" => $subgasto["subNombre"],
        "monto" => (string) $subgasto["subMonto"]
    ];
}
$stmtSubgastos->close();

$accion = $_POST["accion"] ?? "";
$esPasoAgregarSubgasto = $_SERVER["REQUEST_METHOD"] === "POST"
    && is_string($accion)
    && $accion === "agregar_subgasto";
$esPasoFormulario = $_SERVER["REQUEST_METHOD"] === "POST";
$formCatalogoNombre = $esPasoFormulario && is_string($_POST["catalogo_nombre"] ?? null)
    ? $_POST["catalogo_nombre"]
    : $catalogoSeleccionado;
$formNombrePersonalizado = $esPasoFormulario && is_string($_POST["nombre_personalizado"] ?? null)
    ? trim($_POST["nombre_personalizado"])
    : $nombrePersonalizadoActual;
$formCategoria = $esPasoFormulario && is_string($_POST["categoria"] ?? null)
    ? (int) $_POST["categoria"]
    : (int) $gasto["gasCategoriaId"];
$formMonto = $esPasoFormulario && is_string($_POST["monto"] ?? null)
    ? $_POST["monto"]
    : (string) $gasto["gasMonto"];
$formFecha = $esPasoFormulario && is_string($_POST["fecha"] ?? null)
    ? $_POST["fecha"]
    : $gasto["gasFecha"];
$formTieneSubgastos = $esPasoFormulario
    ? ($_POST["tiene_subgastos"] ?? "") === "1"
    : (int) $gasto["gasTieneSubgastos"] === 1;
$formPrioritario = $esPasoFormulario
    ? ($_POST["es_prioritario"] ?? "") === "1"
    : (int) $gasto["gasPrioritario"] === 1;
$formMostrarEnPrioritarios = $esPasoFormulario
    ? (($_POST["mostrar_en_prioritarios"] ?? "") === "0" ? "0" : "1")
    : ((int) $gasto["gasMostrarEnPrioritarios"] === 0 ? "0" : "1");
$subgastosFormulario = $subgastosActuales;
if ($esPasoFormulario && is_array($_POST["subgastos"] ?? null)) {
    $subgastosFormulario = [];
    foreach (array_values($_POST["subgastos"]) as $subgasto) {
        if (!is_array($subgasto)) {
            continue;
        }
        $subgastosFormulario[] = [
            "nombre" => is_string($subgasto["nombre"] ?? null) ? $subgasto["nombre"] : "",
            "monto" => is_string($subgasto["monto"] ?? null) ? $subgasto["monto"] : ""
        ];
    }
}
$filasSubgastos = max(1, count($subgastosFormulario) + ($esPasoAgregarSubgasto ? 1 : 0));

if ($esPasoFormulario && !$esPasoAgregarSubgasto) {
    $nombreCatalogoEntrada = $_POST["catalogo_nombre"] ?? "";
    $nombrePersonalizadoEntrada = $_POST["nombre_personalizado"] ?? "";
    $categoriaEntrada = $_POST["categoria"] ?? "";
    $categoriaId = is_string($categoriaEntrada)
        ? filter_var($categoriaEntrada, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
        : false;
    $fecha = $_POST["fecha"] ?? "";
    $fechaObjeto = is_string($fecha) ? DateTimeImmutable::createFromFormat("!Y-m-d", $fecha) : false;
    $fechaValida = is_string($fecha)
        && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) === 1
        && $fechaObjeto !== false
        && $fechaObjeto->format("Y-m-d") === $fecha;
    $mostrarEntrada = $_POST["mostrar_en_prioritarios"] ?? "";
    $montoEntrada = $_POST["monto"] ?? "";

    if (!is_string($nombreCatalogoEntrada) || !is_string($nombrePersonalizadoEntrada)
        || $categoriaId === false || !$fechaValida
        || !is_string($mostrarEntrada) || !in_array($mostrarEntrada, ["0", "1"], true)) {
        $conexion->close();
        http_response_code(400);
        exit("Revisa el nombre, la categoría, la fecha y las opciones de prioridad.");
    }

    try {
        $nombre = resolverNombreMovimiento(
            $conexion,
            "gasto",
            $nombreCatalogoEntrada,
            $nombrePersonalizadoEntrada
        );
    } catch (InvalidArgumentException $error) {
        $conexion->close();
        http_response_code(400);
        exit(htmlspecialchars($error->getMessage(), ENT_QUOTES, "UTF-8"));
    } catch (RuntimeException $error) {
        $conexion->close();
        error_log("No fue posible validar el nombre del gasto: " . $error->getMessage());
        http_response_code(500);
        exit("No fue posible validar el nombre seleccionado.");
    }

    $tieneSubgastos = ($_POST["tiene_subgastos"] ?? "") === "1";
    $subgastosGuardados = [];
    if ($tieneSubgastos) {
        $subgastosEntrada = $_POST["subgastos"] ?? [];
        if (!is_array($subgastosEntrada)) {
            $conexion->close();
            http_response_code(400);
            exit("El desglose de subgastos no es válido.");
        }
        $monto = 0;
        foreach ($subgastosEntrada as $subgastoEntrada) {
            if (!is_array($subgastoEntrada)) {
                $conexion->close();
                http_response_code(400);
                exit("El desglose de subgastos no es válido.");
            }
            $nombreSubgasto = is_string($subgastoEntrada["nombre"] ?? null)
                ? trim($subgastoEntrada["nombre"])
                : "";
            $montoSubgastoEntrada = $subgastoEntrada["monto"] ?? "";
            $montoSubgasto = is_string($montoSubgastoEntrada)
                ? filter_var($montoSubgastoEntrada, FILTER_VALIDATE_INT)
                : false;
            if ($nombreSubgasto === "" && $montoSubgastoEntrada === "") {
                continue;
            }
            $longitudSubgasto = preg_match_all('/./us', $nombreSubgasto, $coincidenciasSubgasto);
            if ($nombreSubgasto === "" || $longitudSubgasto === false || $longitudSubgasto > 100
                || $montoSubgasto === false || $montoSubgasto < 1
                || $montoSubgasto > 2147483647 || $monto > 2147483647 - $montoSubgasto) {
                $conexion->close();
                http_response_code(400);
                exit("Completa cada subgasto con un nombre y un monto válido.");
            }
            $subgastosGuardados[] = ["nombre" => $nombreSubgasto, "monto" => $montoSubgasto];
            $monto += $montoSubgasto;
        }
        if (!$subgastosGuardados) {
            $conexion->close();
            http_response_code(400);
            exit("Agrega al menos un subgasto válido o desmarca la opción de desglose.");
        }
    } else {
        $monto = is_string($montoEntrada) ? filter_var($montoEntrada, FILTER_VALIDATE_INT) : false;
        if ($monto === false || $monto < 1 || $monto > 2147483647) {
            $conexion->close();
            http_response_code(400);
            exit("Ingresa un monto válido mayor que cero.");
        }
    }

    $stmtCategoria = $conexion->prepare(
        "SELECT idCategoria FROM categorias WHERE idCategoria = ? AND catModulo = 'gastos'"
    );
    if (!$stmtCategoria) {
        error_log("No fue posible validar la categoría del gasto: " . $conexion->error);
        $conexion->close();
        http_response_code(500);
        exit("No fue posible actualizar el gasto.");
    }
    $stmtCategoria->bind_param("i", $categoriaId);
    if (!$stmtCategoria->execute()) {
        error_log("No fue posible validar la categoría del gasto: " . $stmtCategoria->error);
        $stmtCategoria->close();
        $conexion->close();
        http_response_code(500);
        exit("No fue posible actualizar el gasto.");
    }
    $categoriaValida = $stmtCategoria->get_result()->num_rows === 1;
    $stmtCategoria->close();
    if (!$categoriaValida) {
        $conexion->close();
        http_response_code(400);
        exit("La categoría seleccionada no es válida.");
    }

    $prioritario = ($_POST["es_prioritario"] ?? "") === "1" ? 1 : 0;
    $mostrarEnPrioritarios = $prioritario === 1 ? (int) $mostrarEntrada : 1;
    $tieneSubgastosValor = $tieneSubgastos ? 1 : 0;
    $stmtActualizar = $conexion->prepare(
        "UPDATE gastos
         SET gasNombre = ?, gasCategoriaId = ?, gasFecha = ?, gasMonto = ?,
             gasPrioritario = ?, gasMostrarEnPrioritarios = ?, gasTieneSubgastos = ?
         WHERE idGasto = ? AND gasUsuario = ?"
    );
    if (!$stmtActualizar) {
        error_log("No fue posible preparar la actualización del gasto: " . $conexion->error);
        $conexion->close();
        http_response_code(500);
        exit("No fue posible actualizar el gasto.");
    }

    try {
        $stmtActualizar->bind_param(
            "sisiiiiii",
            $nombre,
            $categoriaId,
            $fecha,
            $monto,
            $prioritario,
            $mostrarEnPrioritarios,
            $tieneSubgastosValor,
            $idGasto,
            $usuarioId
        );
        $conexion->begin_transaction();
        if (!$stmtActualizar->execute()) {
            throw new RuntimeException($stmtActualizar->error);
        }
        $stmtActualizar->close();
        $stmtActualizar = null;

        $stmtEliminarSubgastos = $conexion->prepare("DELETE FROM subgastos WHERE subGasto = ?");
        if (!$stmtEliminarSubgastos) {
            throw new RuntimeException($conexion->error);
        }
        $stmtEliminarSubgastos->bind_param("i", $idGasto);
        if (!$stmtEliminarSubgastos->execute()) {
            throw new RuntimeException($stmtEliminarSubgastos->error);
        }
        $stmtEliminarSubgastos->close();
        $stmtEliminarSubgastos = null;

        if ($subgastosGuardados) {
            $stmtInsertarSubgasto = $conexion->prepare(
                "INSERT INTO subgastos (subGasto, subNombre, subMonto) VALUES (?, ?, ?)"
            );
            if (!$stmtInsertarSubgasto) {
                throw new RuntimeException($conexion->error);
            }
            foreach ($subgastosGuardados as $subgasto) {
                $stmtInsertarSubgasto->bind_param("isi", $idGasto, $subgasto["nombre"], $subgasto["monto"]);
                if (!$stmtInsertarSubgasto->execute()) {
                    throw new RuntimeException($stmtInsertarSubgasto->error);
                }
            }
            $stmtInsertarSubgasto->close();
            $stmtInsertarSubgasto = null;
        }
        $conexion->commit();
    } catch (mysqli_sql_exception | RuntimeException $error) {
        $conexion->rollback();
        error_log("No fue posible actualizar el gasto y sus subgastos: " . $error->getMessage());
        if (isset($stmtActualizar) && $stmtActualizar instanceof mysqli_stmt) {
            $stmtActualizar->close();
        }
        if (isset($stmtEliminarSubgastos) && $stmtEliminarSubgastos instanceof mysqli_stmt) {
            $stmtEliminarSubgastos->close();
        }
        if (isset($stmtInsertarSubgasto) && $stmtInsertarSubgasto instanceof mysqli_stmt) {
            $stmtInsertarSubgasto->close();
        }
        $conexion->close();
        http_response_code(500);
        exit("No fue posible actualizar el gasto.");
    }

    $conexion->close();
    header("Location: detalle_gasto.php?idGasto=" . $idGasto, true, 303);
    exit;
}

$conexion->close();
$usuarioNombre = htmlspecialchars($_SESSION["usuario_nombre"] ?? "Usuario", ENT_QUOTES, "UTF-8");
$tokenCSRF = htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8");
$nombrePersonalizadoVisible = htmlspecialchars($formNombrePersonalizado, ENT_QUOTES, "UTF-8");
$montoVisible = htmlspecialchars((string) $formMonto, ENT_QUOTES, "UTF-8");
$fechaVisible = htmlspecialchars($formFecha, ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar gasto - Finnova</title>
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

        <section class="contenido">
            <form class="formulario-gasto" action="editar_gasto.php" method="POST">
                <h2>Editar gasto</h2>
                <p>Actualiza los datos del gasto y guarda los cambios.</p>
                <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                <input type="hidden" name="idGasto" value="<?= (int) $idGasto ?>">
                <button class="btn-agregar" type="submit">Guardar cambios</button>

                <div class="campo-formulario">
                    <label for="nombre">Nombre del gasto</label>
                    <select id="nombre" name="catalogo_nombre" required>
                        <?php foreach ($nombresGasto as $opcion): ?>
                            <?php $idNombre = (string) $opcion["idCatalogo"]; ?>
                            <option value="<?= (int) $opcion["idCatalogo"] ?>"
                                <?= $formCatalogoNombre === $idNombre ? "selected" : "" ?>>
                                <?= htmlspecialchars($opcion["catNombre"], ENT_QUOTES, "UTF-8") ?>
                            </option>
                        <?php endforeach; ?>
                        <option value="otro" <?= $formCatalogoNombre === "otro" ? "selected" : "" ?>>Otro</option>
                    </select>
                    <label for="nombre-personalizado">Nombre personalizado (si eliges «Otro»)</label>
                    <input id="nombre-personalizado" name="nombre_personalizado" type="text" maxlength="100"
                           value="<?= $nombrePersonalizadoVisible ?>">
                </div>
                <div class="campo-formulario">
                    <label for="categoria">Categoría</label>
                    <select id="categoria" name="categoria" required>
                        <?php foreach ($categorias as $categoria): ?>
                            <?php $idCategoria = (int) $categoria["idCategoria"]; ?>
                            <option value="<?= $idCategoria ?>" <?= $idCategoria === $formCategoria ? "selected" : "" ?>>
                                <?= htmlspecialchars($categoria["catNombre"], ENT_QUOTES, "UTF-8") ?>
                                <?= (int) $categoria["catPrioritaria"] === 1 ? " (Prioritaria)" : "" ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo-formulario">
                    <label for="monto">Monto (si no usarás subgastos)</label>
                    <input id="monto" name="monto" type="number" min="1" step="1"
                           value="<?= $montoVisible ?>">
                </div>
                <div class="campo-formulario">
                    <label for="fecha">Fecha</label>
                    <input id="fecha" name="fecha" type="date" value="<?= $fechaVisible ?>" required>
                </div>
                <div class="campo-formulario">
                    <span class="etiqueta-campo">¿Este gasto tiene subgastos?</span>
                    <label class="opcion-gasto" for="tiene-subgastos">
                        <input id="tiene-subgastos" name="tiene_subgastos" type="checkbox" value="1"
                            <?= $formTieneSubgastos ? "checked" : "" ?>>
                        <span>Sí, quiero detallar subgastos</span>
                    </label>
                </div>
                <details class="subgastos-details" <?= $formTieneSubgastos ? "open" : "" ?>>
                    <summary>Editar conceptos y montos de subgastos</summary>
                    <p>Al guardar, el total principal será la suma de las líneas completas.</p>
                    <div class="lista-subgastos">
                        <?php for ($indice = 0; $indice < $filasSubgastos; $indice++): ?>
                            <?php $subgasto = $subgastosFormulario[$indice] ?? ["nombre" => "", "monto" => ""]; ?>
                            <div class="fila-subgasto">
                                <div class="campo-formulario">
                                    <label for="subgasto-nombre-<?= $indice ?>">Concepto</label>
                                    <input id="subgasto-nombre-<?= $indice ?>"
                                           name="subgastos[<?= $indice ?>][nombre]" type="text" maxlength="100"
                                           value="<?= htmlspecialchars($subgasto["nombre"], ENT_QUOTES, "UTF-8") ?>">
                                </div>
                                <div class="campo-formulario">
                                    <label for="subgasto-monto-<?= $indice ?>">Monto</label>
                                    <input id="subgasto-monto-<?= $indice ?>"
                                           name="subgastos[<?= $indice ?>][monto]" type="number" min="1" step="1"
                                           value="<?= htmlspecialchars($subgasto["monto"], ENT_QUOTES, "UTF-8") ?>">
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                    <button class="btn-secundario" type="submit" name="accion" value="agregar_subgasto"
                            formaction="editar_gasto.php" formmethod="POST" formnovalidate>
                        Añadir otra línea
                    </button>
                </details>
                <div class="campo-formulario">
                    <span class="etiqueta-campo">¿Es un gasto prioritario?</span>
                    <label class="opcion-gasto" for="es-prioritario">
                        <input id="es-prioritario" name="es_prioritario" type="checkbox" value="1"
                            <?= $formPrioritario ? "checked" : "" ?>>
                        <span>Sí, marcar como prioritario</span>
                    </label>
                </div>
                <fieldset class="opciones-prioridad">
                    <legend>¿Dónde quieres mostrarlo si es prioritario?</legend>
                    <label class="opcion-gasto">
                        <input type="radio" name="mostrar_en_prioritarios" value="1"
                            <?= $formMostrarEnPrioritarios === "1" ? "checked" : "" ?>>
                        <span>Dentro de Gastos Prioritarios</span>
                    </label>
                    <label class="opcion-gasto">
                        <input type="radio" name="mostrar_en_prioritarios" value="0"
                            <?= $formMostrarEnPrioritarios === "0" ? "checked" : "" ?>>
                        <span>Como tarjeta independiente</span>
                    </label>
                </fieldset>
                <div class="acciones-formulario">
                    <a class="btn-cancelar" href="detalle_gasto.php?idGasto=<?= (int) $idGasto ?>">Cancelar</a>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
