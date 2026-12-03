<?php
require_once __DIR__ . "/php/sesion.php";

if (!isset($_SESSION["usuario_id"]) || !filter_var($_SESSION["usuario_id"], FILTER_VALIDATE_INT)) {
    header("Location: login.php");
    exit;
}

$idMetaEntrada = $_GET["idMeta"] ?? null;
$idMetaValidado = is_string($idMetaEntrada)
    ? filter_var($idMetaEntrada, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
$idMeta = $idMetaValidado === false ? null : (int) $idMetaValidado;
$usuarioNombre = htmlspecialchars($_SESSION["usuario_nombre"] ?? "Usuario", ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar aporte - FINNOVA</title>
    <link rel="stylesheet" href="Estilos/formulario_metas.css?v=2">
</head>
<body>
    <header>
        <a href="pag.principal.php"><img class="logo" src="Estilos/img/logo_img.png" alt="Logo"></a>
        <a href="pag.principal.php"><img class="logo-nombre" src="Estilos/img/Logo.png" alt="Finnova Logo"></a>
        <h1>Metas - Agregar aporte</h1>
        <div class="user-icon">
            <p><?= $usuarioNombre ?></p>
            <a href="perfil.php"><img src="Estilos/img/user-icon.png" alt="User Icon"></a>
        </div>
        <div class="sub-menu">
            <ul>
                <li><a href="perfil.php">Perfil</a></li>
                <li><a href="php/logout.php">Cerrar Sesión</a></li>
            </ul>
        </div>
    </header>

    <main>
        <div class="menu">
            <ul>
                <li><a href="ingresos.html">Ingresos</a></li>
                <li><a href="gastos.html">Gastos</a></li>
                <li><a href="ahorros.php">Ahorros</a></li>
                <li><a href="metas.php">Metas</a></li>
                <li><a href="presupuesto.php">Presupuesto</a></li>
                <li><a href="reportes/finanzas.php">Reportes</a></li>
                <li>
                    <label for="total-restante">Total restante:</label>
                    <input type="text" id="total-restante"
                           value="<?= htmlspecialchars($totalRestanteMenuTexto, ENT_QUOTES, "UTF-8") ?>" readonly>
                </li>
            </ul>
        </div>
        <h1>Registrar aporte</h1>
        <p>El aporte se asociará a la meta que seleccionaste y se registrará con la fecha y hora actuales.</p>
        <p class="error" role="alert" <?= $idMeta === null ? "" : "hidden" ?>>
            No se recibió una meta válida. Vuelve al detalle de una de tus metas.
        </p>

        <form action="php/formulario_meta.php" method="post" id="formulario-aporte">
            <input type="hidden" name="idMeta" value="<?= $idMeta ?? "" ?>">

            <label for="monto">Monto del aporte
                <input type="number" id="monto" name="monto" min="0.01"
                       max="9999999999.99" step="0.01" placeholder="0.00" required>
            </label>

            <label for="descripcion">Descripción (opcional)
                <textarea id="descripcion" name="descripcion" maxlength="150" rows="3"
                          placeholder="Ej.: Ahorro de esta semana"></textarea>
            </label>

            <button type="submit" <?= $idMeta === null ? "disabled" : "" ?>>Guardar aporte</button>
        </form>

        <div class="acciones">
            <a href="<?= $idMeta === null
                ? "metas.php"
                : "php/detalle_meta.php?idMeta=" . $idMeta ?>">Volver a mis metas</a>
        </div>
    </main>
</body>
</html>
