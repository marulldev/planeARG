<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    $httpsActivo = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $httpsActivo,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!isset($_SESSION['csrf_auth'])) {
    $_SESSION['csrf_auth'] = bin2hex(random_bytes(32));
}

function requiereAdministrador(): void
{
    if (!isset($_SESSION['codUsuario'])) {
        header('Location: /Paginas/autenticacion/iniciar_sesion.php');
        exit;
    }

    if (($_SESSION['tipoUsuario'] ?? '') !== 'administrador') {
        if (($_SESSION['tipoUsuario'] ?? '') === 'ceo de aerolinea') {
            header('Location: /Paginas/ceo/Menu%20ceo/panel_control.php');
        } elseif (($_SESSION['tipoUsuario'] ?? '') === 'usuario') {
            header('Location: /Paginas/usuario/menu_usuario.php');
        } else {
            header('Location: /');
        }
        exit;
    }
}
