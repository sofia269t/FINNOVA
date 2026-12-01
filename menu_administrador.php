<?php
require_once __DIR__ . "/php/sesion.php";

if (!isset($_SESSION["usuario_id"])) {
    header("Location: login.php");
    exit;
}

if (empty($_SESSION["usuario_es_administrador"])) {
    header("Location: pag.principal.php");
    exit;
}

$usuarioNombre = htmlspecialchars($_SESSION["usuario_nombre"] ?? "Administrador", ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">x
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de administrador | FINNOVA</title>
    <link rel="stylesheet" href="Estilos/pag.principal.css?v=2">
    <link rel="stylesheet" href="Estilos/admin.css">
</head>
<body>
    <header>
        <a href="menu_administrador.php"><img class="logo" src="Estilos/img/logo_img.png" alt="Logo"></a>
        <a href="menu_administrador.php"><img class="logo-nombre" src="Estilos/img/Logo.png" alt="FINNOVA"></a>
        <h1>Panel de administrador</h1>
        <div class="user-icon">
            <p>Administrador: <?= $usuarioNombre ?></p>
            <a href="perfil.php">
                <img src="Estilos/img/user-icon.png" alt="Perfil">
            </a>
        </div>
        <div class="sub-menu">
            <ul>
                <li><a href="perfil.php">Perfil</a></li>
                <li><a href="php/logout.php">Cerrar sesión</a></li>
            </ul>
        </div>
    </header>

    <main>
        <nav class="menu" aria-label="Menú de administrador">
            <ul>
                <li><a href="menu_administrador.php">Panel principal</a></li>
                <li><a href="#usuarios">Usuarios</a></li>
                <li><a href="#reportes">Reportes y métricas</a></li>
                <li><a href="#catalogos">Catálogos y alertas</a></li>
                <li><a href="#seguridad">Seguridad y respaldos</a></li>
                <li><a href="perfil.php">Mi perfil</a></li>
                <li><a href="php/logout.php">Cerrar sesión</a></li>
            </ul>
        </nav>

        <section class="bienvenida admin-panel">
            <img src="Estilos/img/logo_completo.png" alt="FINNOVA">
            <h2>¡Bienvenido, <?= $usuarioNombre ?>!</h2>
            <p>Selecciona un área para administrar FINNOVA.</p>

            <div class="admin-opciones">
                <article class="opcion-admin" id="usuarios">
                    <h3>Usuarios</h3>
                    <p>Ver usuarios registrados, habilitar o bloquear cuentas y administrar otros administradores.</p>
                </article>
                <article class="opcion-admin" id="reportes">
                    <h3>Reportes y métricas</h3>
                    <p>Consultar reportes generales y estadísticas globales de uso.</p>
                </article>
                <article class="opcion-admin" id="catalogos">
                    <h3>Catálogos y alertas</h3>
                    <p>Gestionar categorías predeterminadas, metas disponibles y alertas o notificaciones del sistema.</p>
                </article>
                <article class="opcion-admin" id="seguridad">
                    <h3>Seguridad y respaldos</h3>
                    <p>Supervisar la seguridad, revisar actividad e incidencias, y hacer o restaurar copias de seguridad.</p>
                </article>
            </div>
        </section>
    </main>
    <footer>
        <p>&copy; 2026 Finnova. Todos los derechos reservados.</p>
    </footer>
</body>
</html>
