<?php
require_once __DIR__ . "/sesion.php";

if (!isset($_SESSION["usuario_id"]) || !filter_var($_SESSION["usuario_id"], FILTER_VALIDATE_INT)) {
    header("Location: ../login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Esta operación solo acepta solicitudes POST.");
}

$tokenEnviado = $_POST["csrf_token"] ?? "";
if (!is_string($tokenEnviado) || !isset($_SESSION["csrf_token"])
    || !hash_equals($_SESSION["csrf_token"], $tokenEnviado)) {
    http_response_code(403);
    exit("La solicitud expiró. Vuelve a abrir el gasto e inténtalo de nuevo.");
}

$idEntrada = $_POST["idGasto"] ?? "";
$idGasto = is_string($idEntrada)
    ? filter_var($idEntrada, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
if ($idGasto === false) {
    http_response_code(400);
    exit("El identificador del gasto no es válido.");
}

$usuarioId = (int) $_SESSION["usuario_id"];
require_once __DIR__ . "/conexion.php";
$stmtGasto = $conexion->prepare(
    "SELECT g.gasNombre, g.gasMonto, g.gasFecha, c.catNombre,
            (SELECT COUNT(*) FROM subgastos s WHERE s.subGasto = g.idGasto) AS cantidadSubgastos
     FROM gastos g
     INNER JOIN categorias c
        ON c.idCategoria = g.gasCategoriaId AND c.catModulo = 'gastos'
     WHERE g.idGasto = ? AND g.gasUsuario = ?"
);
if (!$stmtGasto) {
    error_log("No fue posible preparar la confirmación de eliminación: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar el gasto.");
}
$stmtGasto->bind_param("ii", $idGasto, $usuarioId);
if (!$stmtGasto->execute()) {
    error_log("No fue posible consultar el gasto para eliminarlo: " . $stmtGasto->error);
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

$confirmar = ($_POST["confirmar"] ?? "") === "1";
if ($confirmar) {
    $stmtEliminar = $conexion->prepare(
        "DELETE FROM gastos WHERE idGasto = ? AND gasUsuario = ?"
    );
    if (!$stmtEliminar) {
        error_log("No fue posible preparar la eliminación del gasto: " . $conexion->error);
        $conexion->close();
        http_response_code(500);
        exit("No fue posible eliminar el gasto.");
    }

    try {
        $stmtEliminar->bind_param("ii", $idGasto, $usuarioId);
        $conexion->begin_transaction();
        if (!$stmtEliminar->execute()) {
            throw new RuntimeException($stmtEliminar->error);
        }
        if ($stmtEliminar->affected_rows !== 1) {
            throw new RuntimeException("El gasto dejó de existir antes de eliminarlo.");
        }
        $conexion->commit();
    } catch (mysqli_sql_exception | RuntimeException $error) {
        $conexion->rollback();
        error_log("No fue posible eliminar el gasto: " . $error->getMessage());
        $stmtEliminar->close();
        $conexion->close();
        http_response_code(500);
        exit("No fue posible eliminar el gasto.");
    }

    $stmtEliminar->close();
    $conexion->close();
    header("Location: gastos.php", true, 303);
    exit;
}

$conexion->close();
if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$usuarioNombre = htmlspecialchars($_SESSION["usuario_nombre"] ?? "Usuario", ENT_QUOTES, "UTF-8");
$tokenCSRF = htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8");
$dinero = "$" . number_format((float) $gasto["gasMonto"], 2, ",", ".");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirmar eliminación - Finnova</title>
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
            <form class="formulario-gasto" action="eliminar_gasto.php" method="POST">
                <h2>¿Eliminar este gasto?</h2>
                <p>Esta acción no se puede deshacer. También se eliminarán sus subgastos.</p>
                <input type="hidden" name="idGasto" value="<?= (int) $idGasto ?>">
                <input type="hidden" name="csrf_token" value="<?= $tokenCSRF ?>">
                <input type="hidden" name="confirmar" value="1">
                <dl class="datos-detalle-gasto">
                    <div>
                        <dt>Gasto</dt>
                        <dd><?= htmlspecialchars($gasto["gasNombre"], ENT_QUOTES, "UTF-8") ?></dd>
                    </div>
                    <div>
                        <dt>Categoría</dt>
                        <dd><?= htmlspecialchars($gasto["catNombre"], ENT_QUOTES, "UTF-8") ?></dd>
                    </div>
                    <div>
                        <dt>Fecha</dt>
                        <dd><?= htmlspecialchars(date("d/m/Y", strtotime($gasto["gasFecha"])), ENT_QUOTES, "UTF-8") ?></dd>
                    </div>
                    <div>
                        <dt>Monto</dt>
                        <dd><?= htmlspecialchars($dinero, ENT_QUOTES, "UTF-8") ?></dd>
                    </div>
                    <div>
                        <dt>Subgastos</dt>
                        <dd><?= (int) $gasto["cantidadSubgastos"] ?></dd>
                    </div>
                </dl>
                <div class="acciones-registro-gasto">
                    <button class="btn-accion-gasto btn-eliminar-gasto" type="submit">Sí, eliminar gasto</button>
                    <a class="btn-cancelar" href="gastos.php">Cancelar</a>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
