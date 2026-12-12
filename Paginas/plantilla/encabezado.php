<?php
require_once __DIR__ . '/../includes/sesion.php';

$paginaActual = basename($_SERVER['SCRIPT_NAME']);
$rutaActual = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$espacioEnBlanco = isset($espacioEnBlanco) ? $espacioEnBlanco : true;
$usuarioAutenticado = isset($_SESSION['codUsuario']);
$nombreUsuario = htmlspecialchars(
    (string) ($_SESSION['nombreUsuario'] ?? ''),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$tipoUsuario = (string) ($_SESSION['tipoUsuario'] ?? '');
$rutaMenu = match ($tipoUsuario) {
    'administrador' => '/Paginas/admin/menu_admin.php',
    'ceo de aerolinea' => '/Paginas/ceo/Menu%20ceo/panel_control.php',
    default => '/Paginas/usuario/menu_usuario.php',
};
$etiquetaRol = match ($tipoUsuario) {
    'administrador' => 'ADMIN',
    'ceo de aerolinea' => 'CEO',
    default => '',
};
?>


<header class="encabezado-principal <?= $espacioEnBlanco ? '' : 'encabezado-superpuesto' ?>">
    <a href="/">
        <div class="circulo-flashero">
            <img src="/publico/imagenes/Logo_plano_sinfondo.png" alt="Logo PlaneARG" class="logo-marca">
        </div>
    </a>
    <div class="contenedor-encabezado">
        <a href="/" class="marca" aria-label="Inicio">
            <span class="nombre-marca">PlaneARG</span>
        </a>

        <button
            class="boton-menu-movil"
            type="button"
            aria-label="Abrir menú"
            aria-controls="navegacion-principal"
            aria-expanded="false">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <nav class="navegacion-principal" id="navegacion-principal" aria-label="Navegación principal">
            <a href="/Paginas/Info/acerca_nosotros.php"
                class="<?= $paginaActual === 'acerca_nosotros.php' ? 'activo' : '' ?>"
                <?= $paginaActual === 'acerca_nosotros.php' ? 'aria-current="page"' : '' ?>>
                Sobre nosotros
            </a>
            <a href="/Paginas/Info/vuelos.php" class="<?= $paginaActual === 'vuelos.php' ? 'activo' : '' ?>" <?= $paginaActual === 'vuelos.php' ? 'aria-current="page"' : '' ?>>Vuelos</a>
            <a href="/Paginas/Info/ayuda.php" class="<?= $paginaActual === 'ayuda.php' ? 'activo' : '' ?>" <?= $paginaActual === 'ayuda.php' ? 'aria-current="page"' : '' ?>>Ayuda</a>
            <a href="/Paginas/novedades/listar.php"
                class="<?= $rutaActual === '/Paginas/novedades/listar.php' ? 'activo' : '' ?>"
                <?= $rutaActual === '/Paginas/novedades/listar.php' ? 'aria-current="page"' : '' ?>>
                Novedades
            </a>
            <?php if ($usuarioAutenticado): ?>
                <a href="<?= $rutaMenu ?>" class="enlace-menu">Menú</a>
                <span class="saludo-usuario">Hola, <?= $nombreUsuario ?><?= $etiquetaRol !== '' ? ' · ' . $etiquetaRol : '' ?></span>
                <a href="/Paginas/Info/perfil.php" class="enlace-perfil enlace-perfil-con-icono">
                    <img class="icono-perfil" src="/publico/imagenes/perfil.png" alt="" aria-hidden="true">
                    Mi Perfil
                </a>
            <?php else: ?>
                <a href="/Paginas/autenticacion/iniciar_sesion.php" class="enlace-perfil enlace-perfil-sin-icono">Iniciar Sesión</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<script>
    const botonMenuMovil = document.querySelector(".boton-menu-movil");
    const navegacionPrincipal = document.getElementById("navegacion-principal");

    if (botonMenuMovil && navegacionPrincipal) {
        botonMenuMovil.addEventListener("click", () => {
            const menuAbierto = botonMenuMovil.getAttribute("aria-expanded") !== "true";
            botonMenuMovil.setAttribute("aria-expanded", String(menuAbierto));
            botonMenuMovil.setAttribute("aria-label", menuAbierto ? "Cerrar menú" : "Abrir menú");
            navegacionPrincipal.classList.toggle("menu-abierto", menuAbierto);
        });

        navegacionPrincipal.querySelectorAll("a").forEach((enlace) => {
            enlace.addEventListener("click", () => {
                botonMenuMovil.setAttribute("aria-expanded", "false");
                botonMenuMovil.setAttribute("aria-label", "Abrir menú");
                navegacionPrincipal.classList.remove("menu-abierto");
            });
        });
    }
</script>