<?php
require_once __DIR__ . "/../php/sesion.php";

if (!isset($_SESSION["usuario_id"])) {
    header("Location: ../login.php");
    exit;
}

if (empty($_SESSION["usuario_es_administrador"])) {
    http_response_code(403);
    exit("No tienes permiso para consultar este reporte.");
}

require_once __DIR__ . "/../php/conexion.php";
$resultado = $conexion->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN usuActivo = 1 THEN 1 ELSE 0 END), 0) AS activos,
            COALESCE(SUM(CASE WHEN usuActivo = 0 THEN 1 ELSE 0 END), 0) AS desactivados
     FROM usuario"
);
if (!$resultado) {
    error_log("No se pudieron consultar las métricas de usuarios: " . $conexion->error);
    $conexion->close();
    http_response_code(500);
    exit("No fue posible cargar las métricas de usuarios.");
}

$metricas = $resultado->fetch_assoc();
$conexion->close();
$total = (int) $metricas["total"];
$activos = (int) $metricas["activos"];
$desactivados = (int) $metricas["desactivados"];
$porcentajeActivos = $total > 0 ? ($activos / $total) * 100 : 0;
$porcentajeDesactivados = $total > 0 ? ($desactivados / $total) * 100 : 0;
$usuarioNombre = htmlspecialchars(
    $_SESSION["usuario_nombre"] ?? "Administrador",
    ENT_QUOTES,
    "UTF-8"
);

if (isset($_GET["pdf"])) {
    $textoPdf = static function (string $texto): string {
        $textoConvertido = iconv("UTF-8", "Windows-1252//TRANSLIT", $texto);
        if ($textoConvertido === false) {
            http_response_code(500);
            exit("No fue posible preparar el reporte PDF.");
        }

        return str_replace(
            ["\\", "(", ")", "\r"],
            ["\\\\", "\\(", "\\)", ""],
            $textoConvertido
        );
    };
    $comandos = [];
    $comandos[] = "0.04 0.24 0.57 rg";
    $comandos[] = "50 786 495 4 re f";
    $comandos[] = "0 0 0 rg";
    $comandos[] = "BT /F1 20 Tf 50 750 Td (" . $textoPdf("FINNOVA - Reporte de usuarios") . ") Tj ET";
    $comandos[] = "BT /F1 11 Tf 50 720 Td (" . $textoPdf("Generado el " . date("d/m/Y H:i")) . ") Tj ET";
    $comandos[] = "BT /F1 15 Tf 50 675 Td (" . $textoPdf("Resumen de cuentas") . ") Tj ET";
    $comandos[] = "BT /F1 12 Tf 50 645 Td (" . $textoPdf("Usuarios registrados: " . number_format($total)) . ") Tj ET";
    $comandos[] = "BT /F1 12 Tf 50 620 Td (" . $textoPdf("Usuarios activos: " . number_format($activos)
        . " (" . number_format($porcentajeActivos, 1) . "%)") . ") Tj ET";
    $comandos[] = "BT /F1 12 Tf 50 595 Td (" . $textoPdf("Usuarios desactivados: " . number_format($desactivados)
        . " (" . number_format($porcentajeDesactivados, 1) . "%)") . ") Tj ET";
    $comandos[] = "BT /F1 15 Tf 50 540 Td (" . $textoPdf("Distribución por estado") . ") Tj ET";

    $anchoMaximo = 420;
    $anchoActivos = $total > 0 ? (int) round($anchoMaximo * $activos / $total) : 0;
    $anchoDesactivados = $total > 0 ? (int) round($anchoMaximo * $desactivados / $total) : 0;
    $comandos[] = "BT /F1 11 Tf 50 500 Td (" . $textoPdf("Activos") . ") Tj ET";
    $comandos[] = "0.08 0.5 0.24 rg";
    $comandos[] = "120 490 " . $anchoActivos . " 22 re f";
    $comandos[] = "0 0 0 rg";
    $comandos[] = "BT /F1 11 Tf 50 455 Td (" . $textoPdf("Desactivados") . ") Tj ET";
    $comandos[] = "0.71 0.14 0.09 rg";
    $comandos[] = "120 445 " . $anchoDesactivados . " 22 re f";
    $comandos[] = "0 0 0 rg";
    $comandos[] = "BT /F1 10 Tf 50 80 Td (" . $textoPdf("Reporte administrativo de usuarios FINNOVA") . ") Tj ET";
    $contenido = implode("\n", $comandos);

    $objetos = [
        "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
        "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
        "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] "
            . "/Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>\nendobj\n",
        "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>\nendobj\n",
        "5 0 obj\n<< /Length " . strlen($contenido) . " >>\nstream\n"
            . $contenido . "\nendstream\nendobj\n"
    ];
    $pdf = "%PDF-1.4\n";
    $desplazamientos = [0];
    foreach ($objetos as $objeto) {
        $desplazamientos[] = strlen($pdf);
        $pdf .= $objeto;
    }

    $inicioXref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objetos) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    foreach ($desplazamientos as $indice => $desplazamiento) {
        if ($indice > 0) {
            $pdf .= sprintf("%010d 00000 n \n", $desplazamiento);
        }
    }
    $pdf .= "trailer\n<< /Size " . (count($objetos) + 1) . " /Root 1 0 R >>\n";
    $pdf .= "startxref\n" . $inicioXref . "\n%%EOF";

    header("Content-Type: application/pdf");
    header("Content-Disposition: attachment; filename=\"reporte_usuarios_" . date("Ymd_His") . ".pdf\"");
    header("Content-Length: " . strlen($pdf));
    header("X-Content-Type-Options: nosniff");
    echo $pdf;
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes y métricas de usuarios | FINNOVA</title>
    <link rel="stylesheet" href="../Estilos/pag.principal.css?v=2">
    <link rel="stylesheet" href="../Estilos/usuario.css?v=2">
</head>
<body>
    <header>
        <a href="../menu_administrador.php">
            <img class="logo" src="../Estilos/img/logo_img.png" alt="Logo">
        </a>
        <a href="../menu_administrador.php">
            <img class="logo-nombre" src="../Estilos/img/Logo.png" alt="FINNOVA">
        </a>
        <h1>Reportes y métricas</h1>
        <div class="user-icon">
            <p>Administrador: <?= $usuarioNombre ?></p>
            <a href="../perfil.php"><img src="../Estilos/img/user-icon.png" alt="Perfil"></a>
        </div>
        <div class="sub-menu">
            <ul>
                <li><a href="../menu_administrador.php">Panel principal</a></li>
                <li><a href="../php/logout.php">Cerrar sesión</a></li>
            </ul>
        </div>
    </header>

    <main class="admin-usuarios reporte-usuarios">
        <nav class="menu" aria-label="Menú de administrador">
            <ul>
                <li><a href="../menu_administrador.php">Panel principal</a></li>
                <li><a href="../admin_usuarios.php">Usuarios</a></li>
                <li><a href="usuarios.php" class="activo" aria-current="page">Reportes y métricas</a></li>
                <li><a href="../admin_catalogos.php">Categorías</a></li>
                <li><a href="../perfil.php">Mi perfil</a></li>
                <li><a href="../php/logout.php">Cerrar sesión</a></li>
            </ul>
        </nav>

        <h2>Estado de las cuentas</h2>
        <p>Resumen actualizado de usuarios activos y desactivados en FINNOVA.</p>

        <div class="metricas-usuarios" aria-label="Resumen de usuarios">
            <article class="metrica-usuario">
                <h3>Usuarios registrados</h3>
                <p><?= number_format($total) ?></p>
            </article>
            <article class="metrica-usuario metrica-activos">
                <h3>Usuarios activos</h3>
                <p><?= number_format($activos) ?></p>
                <span><?= number_format($porcentajeActivos, 1) ?>% del total</span>
            </article>
            <article class="metrica-usuario metrica-desactivados">
                <h3>Usuarios desactivados</h3>
                <p><?= number_format($desactivados) ?></p>
                <span><?= number_format($porcentajeDesactivados, 1) ?>% del total</span>
            </article>
        </div>

        <section class="graficas-usuarios" aria-label="Gráficas de estado de usuarios">
            <article class="grafica-usuario">
                <h3>Distribución de usuarios</h3>
                <div class="grafica-donut">
                    <svg viewBox="0 0 120 120" width="170" height="170" role="img"
                        aria-label="<?= number_format($activos) ?> usuarios activos y <?= number_format($desactivados) ?> desactivados">
                        <g transform="rotate(-90 60 60)">
                            <circle class="donut-fondo" cx="60" cy="60" r="48" pathLength="100"
                                fill="none" stroke="#e8edf3" stroke-width="12"></circle>
                            <?php if ($total > 0): ?>
                                <circle class="donut-activos" cx="60" cy="60" r="48" pathLength="100"
                                    fill="none" stroke="#15803d" stroke-width="12"
                                    stroke-dasharray="<?= number_format($porcentajeActivos, 2, ".", "") ?> 100"></circle>
                                <circle class="donut-desactivados" cx="60" cy="60" r="48" pathLength="100"
                                    fill="none" stroke="#b42318" stroke-width="12"
                                    stroke-dasharray="<?= number_format($porcentajeDesactivados, 2, ".", "") ?> 100"
                                    stroke-dashoffset="-<?= number_format($porcentajeActivos, 2, ".", "") ?>"></circle>
                            <?php endif; ?>
                        </g>
                    </svg>
                    <div class="donut-total">
                        <strong><?= number_format($total) ?></strong>
                        <span>usuarios</span>
                    </div>
                </div>
                <ul class="leyenda-usuarios">
                    <li><span class="leyenda-color color-activos"></span>Activos (<?= number_format($activos) ?>)</li>
                    <li><span class="leyenda-color color-desactivados"></span>Desactivados (<?= number_format($desactivados) ?>)</li>
                </ul>
            </article>

            <article class="grafica-usuario">
                <h3>Cantidad por estado</h3>
                <div class="barras-usuarios">
                    <div class="barra-usuario">
                        <div class="barra-etiqueta"><span>Activos</span><strong><?= number_format($activos) ?></strong></div>
                        <div class="barra-fondo"><span class="barra-activos"
                            style="width: <?= number_format($porcentajeActivos, 2, ".", "") ?>%"></span></div>
                    </div>
                    <div class="barra-usuario">
                        <div class="barra-etiqueta"><span>Desactivados</span><strong><?= number_format($desactivados) ?></strong></div>
                        <div class="barra-fondo"><span class="barra-desactivados"
                            style="width: <?= number_format($porcentajeDesactivados, 2, ".", "") ?>%"></span></div>
                    </div>
                </div>
                <?php if ($total === 0): ?>
                    <p class="sin-usuarios">Todavía no hay usuarios registrados.</p>
                <?php endif; ?>
            </article>
        </section>

        <a class="enlace-admin" href="usuarios.php?pdf=1">Descargar reporte PDF</a>
        <a class="enlace-admin enlace-secundario" href="../menu_administrador.php">Volver al panel</a>
    </main>
</body>
</html>
