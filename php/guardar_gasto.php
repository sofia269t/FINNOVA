<?php
require_once __DIR__ . "/sesion.php";

if (!isset($_SESSION["usuario_id"]) || !filter_var($_SESSION["usuario_id"], FILTER_VALIDATE_INT)) {
    header("Location: ../login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: gastos.php");
    exit;
}

$tokenEnviado = $_POST["csrf_token"] ?? "";
if (!is_string($tokenEnviado) || !isset($_SESSION["csrf_token"])
    || !hash_equals($_SESSION["csrf_token"], $tokenEnviado)) {
    http_response_code(403);
    exit("La solicitud expiró. Vuelve a cargar el formulario e inténtalo de nuevo.");
}

$nombreCatalogoEntrada = $_POST["catalogo_nombre"] ?? "";
$nombrePersonalizadoEntrada = $_POST["nombre_personalizado"] ?? "";
$categoriaEntrada = $_POST["categoria"] ?? "";
$montoEntrada = $_POST["monto"] ?? "";
$fecha = $_POST["fecha"] ?? "";
$subgastosEntrada = $_POST["subgastos"] ?? [];
$tieneSubgastos = ($_POST["tiene_subgastos"] ?? "") === "1";
$esPrioritario = ($_POST["es_prioritario"] ?? "") === "1";
$mostrarEnPrioritariosEntrada = $_POST["mostrar_en_prioritarios"] ?? "1";
$nombreCatalogo = is_string($nombreCatalogoEntrada) ? $nombreCatalogoEntrada : "";
$nombrePersonalizado = is_string($nombrePersonalizadoEntrada)
    ? trim($nombrePersonalizadoEntrada)
    : "";
$categoriaId = is_string($categoriaEntrada) ? filter_var($categoriaEntrada, FILTER_VALIDATE_INT) : false;
$fechaObjeto = is_string($fecha) ? DateTimeImmutable::createFromFormat("!Y-m-d", $fecha) : false;
$fechaValida = is_string($fecha)
    && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) === 1
    && $fechaObjeto !== false
    && $fechaObjeto->format("Y-m-d") === $fecha;

if (!is_string($nombreCatalogoEntrada) || !is_string($nombrePersonalizadoEntrada)
    || $categoriaId === false || $categoriaId < 1
    || !$fechaValida
    || !is_string($mostrarEnPrioritariosEntrada)
    || !in_array($mostrarEnPrioritariosEntrada, ["0", "1"], true)) {
    header("Location: formulario_gasto.php?error=datos");
    exit;
}

$subgastos = [];
$monto = 0;
if ($tieneSubgastos) {
    if (!is_array($subgastosEntrada)) {
        header("Location: formulario_gasto.php?error=datos");
        exit;
    }

    foreach ($subgastosEntrada as $subgastoEntrada) {
        if (!is_array($subgastoEntrada)) {
            header("Location: formulario_gasto.php?error=datos");
            exit;
        }

        $nombreSubgastoEntrada = $subgastoEntrada["nombre"] ?? "";
        $montoSubgastoEntrada = $subgastoEntrada["monto"] ?? "";
        $nombreSubgasto = is_string($nombreSubgastoEntrada) ? trim($nombreSubgastoEntrada) : "";
        $longitudSubgasto = preg_match_all('/./us', $nombreSubgasto, $coincidenciasSubgasto);
        $montoSubgasto = is_string($montoSubgastoEntrada)
            ? filter_var($montoSubgastoEntrada, FILTER_VALIDATE_INT)
            : false;

        if ($nombreSubgasto === "" && ($montoSubgastoEntrada === "" || $montoSubgastoEntrada === null)) {
            continue;
        }
        if ($nombreSubgasto === "" || $longitudSubgasto === false || $longitudSubgasto > 100
            || $montoSubgasto === false || $montoSubgasto < 1
            || $montoSubgasto > 2147483647
            || $monto > 2147483647 - $montoSubgasto) {
            header("Location: formulario_gasto.php?error=datos");
            exit;
        }

        $subgastos[] = ["nombre" => $nombreSubgasto, "monto" => $montoSubgasto];
        $monto += $montoSubgasto;
    }

    if (!$subgastos) {
        header("Location: formulario_gasto.php?error=datos");
        exit;
    }
} else {
    $monto = is_string($montoEntrada) ? filter_var($montoEntrada, FILTER_VALIDATE_INT) : false;
    if ($monto === false || $monto < 1 || $monto > 2147483647) {
        header("Location: formulario_gasto.php?error=datos");
        exit;
    }
}

require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/funciones_catalogo_movimientos.php";
try {
    $nombre = resolverNombreMovimiento(
        $conexion,
        "gasto",
        $nombreCatalogo,
        $nombrePersonalizado
    );
} catch (InvalidArgumentException $error) {
    $conexion->close();
    header("Location: formulario_gasto.php?error=datos");
    exit;
} catch (RuntimeException $error) {
    $conexion->close();
    error_log("No fue posible validar el nombre del gasto: " . $error->getMessage());
    http_response_code(500);
    exit("No fue posible guardar el gasto.");
}

$stmtCategoria = $conexion->prepare(
    "SELECT idCategoria
     FROM categorias
     WHERE idCategoria = ? AND catModulo = 'gastos'"
);
if (!$stmtCategoria) {
    error_log("No fue posible validar la categoría de gasto: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible guardar el gasto.");
}
$stmtCategoria->bind_param("i", $categoriaId);
if (!$stmtCategoria->execute()) {
    error_log("No fue posible validar la categoría de gasto: " . $stmtCategoria->error);
    $stmtCategoria->close();
    $conexion->close();
    http_response_code(500);
    exit("No fue posible guardar el gasto.");
}
$categoriaValida = $stmtCategoria->get_result()->num_rows === 1;
$stmtCategoria->close();
if (!$categoriaValida) {
    $conexion->close();
    header("Location: formulario_gasto.php?error=datos");
    exit;
}

$stmt = $conexion->prepare(
    "INSERT INTO gastos (
        gasFecha, gasMonto, gasCategoriaId, gasPrioritario,
        gasMostrarEnPrioritarios, gasTieneSubgastos, gasNombre, gasUsuario
     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
);
if (!$stmt) {
    error_log("No fue posible preparar el registro del gasto: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible guardar el gasto.");
}

$usuarioId = (int) $_SESSION["usuario_id"];
$prioritario = $esPrioritario ? 1 : 0;
$mostrarEnPrioritarios = $esPrioritario ? (int) $mostrarEnPrioritariosEntrada : 1;
$tieneSubgastosValor = $tieneSubgastos ? 1 : 0;
$stmt->bind_param(
    "siiiiisi",
    $fecha,
    $monto,
    $categoriaId,
    $prioritario,
    $mostrarEnPrioritarios,
    $tieneSubgastosValor,
    $nombre,
    $usuarioId
);

try {
    $conexion->begin_transaction();
    if (!$stmt->execute()) {
        throw new RuntimeException($stmt->error);
    }
    $idGasto = $conexion->insert_id;
    $stmt->close();
    $stmt = null;

    if ($subgastos) {
        $stmtSubgasto = $conexion->prepare(
            "INSERT INTO subgastos (subGasto, subNombre, subMonto) VALUES (?, ?, ?)"
        );
        if (!$stmtSubgasto) {
            throw new RuntimeException($conexion->error);
        }
        foreach ($subgastos as $subgasto) {
            $stmtSubgasto->bind_param("isi", $idGasto, $subgasto["nombre"], $subgasto["monto"]);
            if (!$stmtSubgasto->execute()) {
                throw new RuntimeException($stmtSubgasto->error);
            }
        }
        $stmtSubgasto->close();
        $stmtSubgasto = null;
    }

    $conexion->commit();
} catch (mysqli_sql_exception | RuntimeException $error) {
    $conexion->rollback();
    error_log("No fue posible guardar el gasto y sus subgastos: " . $error->getMessage());
    if (isset($stmtSubgasto) && $stmtSubgasto instanceof mysqli_stmt) {
        $stmtSubgasto->close();
    }
    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
    $conexion->close();
    http_response_code(500);
    exit("No fue posible guardar el gasto.");
}

$conexion->close();
header("Location: gastos.php");
exit;
