<?php
require_once __DIR__ . "/sesion.php";

if (!isset($_SESSION["usuario_id"]) || !filter_var($_SESSION["usuario_id"], FILTER_VALIDATE_INT)) {
    header("Location: ../login.php");
    exit;
}

if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$accionFormulario = $_POST["accion"] ?? "";
$esPasoFormulario = $_SERVER["REQUEST_METHOD"] === "POST"
    && is_string($accionFormulario)
    && in_array($accionFormulario, ["agregar_subgasto", "actualizar_prioridad"], true);
$esPasoAgregarSubgasto = $esPasoFormulario && $accionFormulario === "agregar_subgasto";
if ($esPasoFormulario) {
    $tokenEnviado = $_POST["csrf_token"] ?? "";
    if (!is_string($tokenEnviado) || !hash_equals($_SESSION["csrf_token"], $tokenEnviado)) {
        http_response_code(403);
        exit("La solicitud expiró. Vuelve a cargar el formulario e inténtalo de nuevo.");
    }
}

require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/funciones_catalogo_movimientos.php";
$resultadoCategorias = $conexion->query(
    "SELECT idCategoria, catNombre, catPrioritaria
     FROM categorias
     WHERE catModulo = 'gastos'
     ORDER BY (catNombre = 'Gastos Varios') DESC, catPrioritaria DESC, catNombre ASC"
);
if (!$resultadoCategorias) {
    error_log("No fue posible consultar las categorías de gastos: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el formulario de gastos.");
}
$categorias = $resultadoCategorias->fetch_all(MYSQLI_ASSOC);
try {
    $nombresGasto = obtenerOpcionesNombreMovimiento($conexion, "gasto");
} catch (RuntimeException $error) {
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar las opciones de nombres para gastos.");
}
$conexion->close();

$categoriaPredeterminada = 0;
foreach ($categorias as $categoria) {
    if ($categoria["catNombre"] === "Gastos Varios") {
        $categoriaPredeterminada = (int) $categoria["idCategoria"];
        break;
    }
}
if ($categoriaPredeterminada === 0) {
    error_log("No está configurada la categoría predeterminada de gastos.");
    http_response_code(500);
    exit("No fue posible cargar el formulario de gastos.");
}

$categoriaSeleccionada = $categoriaPredeterminada;
$categoriaEntrada = $esPasoFormulario
    ? ($_POST["categoria"] ?? null)
    : ($_GET["idCategoria"] ?? null);
if (is_string($categoriaEntrada) && filter_var($categoriaEntrada, FILTER_VALIDATE_INT) !== false) {
    foreach ($categorias as $categoria) {
        if ((int) $categoria["idCategoria"] === (int) $categoriaEntrada) {
            $categoriaSeleccionada = (int) $categoria["idCategoria"];
            break;
        }
    }
}

$prioridadInicial = 0;
foreach ($categorias as $categoria) {
    if ((int) $categoria["idCategoria"] === $categoriaSeleccionada) {
        $prioridadInicial = (int) $categoria["catPrioritaria"];
        break;
    }
}

$formCatalogoNombre = $esPasoFormulario && is_string($_POST["catalogo_nombre"] ?? null)
    ? $_POST["catalogo_nombre"]
    : "";
$formNombrePersonalizado = $esPasoFormulario && is_string($_POST["nombre_personalizado"] ?? null)
    ? trim($_POST["nombre_personalizado"])
    : "";
$formMonto = $esPasoFormulario && is_string($_POST["monto"] ?? null)
    ? $_POST["monto"]
    : "";
$formFecha = $esPasoFormulario && is_string($_POST["fecha"] ?? null)
    ? $_POST["fecha"]
    : date("Y-m-d");
$formTieneSubgastos = $esPasoFormulario && isset($_POST["tiene_subgastos"]);
$formPrioritario = $esPasoFormulario
    ? isset($_POST["es_prioritario"])
    : $prioridadInicial === 1;
$formMostrarEnPrioritarios = $esPasoFormulario
    && ($_POST["mostrar_en_prioritarios"] ?? "") === "0" ? "0" : "1";
$subgastosPrevios = [];
if ($esPasoFormulario && is_array($_POST["subgastos"] ?? null)) {
    foreach (array_values($_POST["subgastos"]) as $subgasto) {
        if (!is_array($subgasto)) {
            continue;
        }
        $subgastosPrevios[] = [
            "nombre" => is_string($subgasto["nombre"] ?? null) ? $subgasto["nombre"] : "",
            "monto" => is_string($subgasto["monto"] ?? null) ? $subgasto["monto"] : ""
        ];
    }
}
$subgastosFilas = max(1, count($subgastosPrevios) + ($esPasoAgregarSubgasto ? 1 : 0));

$usuarioNombre = htmlspecialchars($_SESSION["usuario_nombre"] ?? "Usuario", ENT_QUOTES, "UTF-8");
$tokenCSRF = htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8");
$error = isset($_GET["error"]) && $_GET["error"] === "datos";
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agregar gasto - Finnova</title>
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
            <form class="formulario-gasto" action="guardar_gasto.php" method="POST">
                <h2>Registrar gasto</h2>
                <p>Completa los datos para agregar un gasto a tu resumen.</p>

                <?php if ($error): ?>
                    <p class="error-formulario" role="alert">Revisa el nombre, la categoría, la fecha y el monto o desglose de subgastos.</p>
                <?php endif; ?>

                <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                <button class="btn-agregar" type="submit" formaction="guardar_gasto.php" formmethod="POST">
                    Guardar gasto
                </button>

                <div class="campo-formulario">
                    <label for="nombre">Nombre del gasto</label>
                    <select id="nombre" name="catalogo_nombre" required>
                        <option value="">Selecciona una opción</option>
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
                           value="<?= htmlspecialchars($formNombrePersonalizado, ENT_QUOTES, "UTF-8") ?>">
                </div>

                <div class="campo-formulario">
                    <label for="categoria">Categoría</label>
                    <select id="categoria" name="categoria" required>
                        <?php foreach ($categorias as $categoria): ?>
                            <?php
                            $idCategoria = (int) $categoria["idCategoria"];
                            $nombreCategoria = (string) $categoria["catNombre"];
                            ?>
                            <option value="<?= $idCategoria ?>" <?= $idCategoria === $categoriaSeleccionada ? "selected" : "" ?>>
                                <?= htmlspecialchars($nombreCategoria, ENT_QUOTES, "UTF-8") ?>
                                <?= (int) $categoria["catPrioritaria"] === 1 ? " (Prioritaria)" : "" ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="campo-formulario">
                    <label for="monto">Monto (si no usarás subgastos)</label>
                    <input id="monto" name="monto" type="number" min="1" step="1"
                           value="<?= htmlspecialchars($formMonto, ENT_QUOTES, "UTF-8") ?>">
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
                    <summary>Ingresar conceptos y montos de subgastos</summary>
                    <p>Al guardar, el total principal será la suma de estos conceptos.</p>
                    <div class="lista-subgastos">
                        <?php for ($indice = 0; $indice < $subgastosFilas; $indice++): ?>
                            <?php
                            $subgastoPrevio = $subgastosPrevios[$indice] ?? ["nombre" => "", "monto" => ""];
                            ?>
                            <div class="fila-subgasto">
                                <div class="campo-formulario">
                                    <label for="subgasto-nombre-<?= $indice ?>">Concepto</label>
                                    <input id="subgasto-nombre-<?= $indice ?>"
                                           name="subgastos[<?= $indice ?>][nombre]"
                                           type="text" maxlength="100"
                                           value="<?= htmlspecialchars($subgastoPrevio["nombre"], ENT_QUOTES, "UTF-8") ?>">
                                </div>
                                <div class="campo-formulario">
                                    <label for="subgasto-monto-<?= $indice ?>">Monto</label>
                                    <input id="subgasto-monto-<?= $indice ?>"
                                           name="subgastos[<?= $indice ?>][monto]"
                                           type="number" min="1" step="1"
                                           value="<?= htmlspecialchars($subgastoPrevio["monto"], ENT_QUOTES, "UTF-8") ?>">
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                    <button class="btn-secundario" type="submit" name="accion" value="agregar_subgasto"
                    formaction="formulario_gasto.php" formmethod="POST" formnovalidate>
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
                    <button class="btn-secundario" type="submit" name="accion" value="actualizar_prioridad"
                            formaction="formulario_gasto.php" formmethod="POST" formnovalidate>
                        Aplicar selección
                    </button>
                </div>

                <?php if ($formPrioritario): ?>
                    <fieldset class="opciones-prioridad">
                        <legend>¿Dónde quieres mostrarlo?</legend>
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
                <?php endif; ?>

                <div class="campo-formulario">
                    <label for="fecha">Fecha</label>
                    <input id="fecha" name="fecha" type="date"
                           value="<?= htmlspecialchars($formFecha, ENT_QUOTES, "UTF-8") ?>" required>
                </div>

                <div class="acciones-formulario">
                    <a class="btn-cancelar" href="gastos.php">Cancelar</a>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
