<?php
require_once __DIR__ . "/php/sesion.php";

if (!isset($_SESSION["usuario_id"]) || !filter_var($_SESSION["usuario_id"], FILTER_VALIDATE_INT)) {
    header("Location: login.php");
    exit;
}

$errorEntrada = $_GET["error"] ?? "";
$errorFormulario = is_string($errorEntrada) ? $errorEntrada : "";
$hoy = new DateTimeImmutable("today");
$manana = $hoy->modify("+1 day");
$usuarioNombre = htmlspecialchars($_SESSION["usuario_nombre"] ?? "Usuario", ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear meta - FINNOVA</title>
    <link rel="stylesheet" href="Estilos/crear_meta.css?v=2">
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
        <section class="inicio formulario-meta">
            <h2>Datos de la meta</h2>
            <p class="descripcion">Completa los datos de tu objetivo financiero. La meta quedará asociada a tu cuenta.</p>
            <p class="error" role="alert" <?= $errorFormulario === "" ? "hidden" : "" ?>>
                <?= htmlspecialchars($errorFormulario, ENT_QUOTES, "UTF-8") ?>
            </p>

            <form action="php/crear_meta.php" method="post">
                <label for="metNombre">Nombre de la meta
                    <input type="text" id="metNombre" name="metNombre" maxlength="100" required>
                </label>

                <label for="metMontoObjetivo">Monto objetivo
                    <input type="number" id="metMontoObjetivo" name="metMontoObjetivo"
                           min="0.01" max="9999999999.99" step="0.01" placeholder="0.00" required>
                </label>

                <label for="metFechaInicio">Fecha de inicio
                    <input type="date" id="metFechaInicio" name="metFechaInicio"
                           min="<?= $hoy->format("Y-m-d") ?>" value="<?= $hoy->format("Y-m-d") ?>" required>
                </label>

                <label for="metFechaFin">Fecha límite
                    <input type="date" id="metFechaFin" name="metFechaFin"
                           min="<?= $manana->format("Y-m-d") ?>" value="<?= $manana->format("Y-m-d") ?>" required>
                </label>

                <button type="submit">Crear meta</button>
            </form>
            <a class="volver-metas" href="metas.php">Volver a mis metas</a>
        </section>
    </main>
</body>
</html>
