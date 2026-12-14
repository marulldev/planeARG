<?php
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';

$vuelos = [];
$origenes = [];
$destinos = [];
$totalVuelos = 0;
$paginaSolicitada = filter_var($_GET['pagina'] ?? 1, FILTER_VALIDATE_INT);
$pagina = max(1, $paginaSolicitada === false ? 1 : $paginaSolicitada);
$elementosPorPagina = 4;
$fechaSalida = is_string($_GET['fecha_salida'] ?? '') ? trim($_GET['fecha_salida'] ?? '') : '';
$origen = is_string($_GET['origen'] ?? '') ? trim($_GET['origen'] ?? '') : '';
$destino = is_string($_GET['destino'] ?? '') ? trim($_GET['destino'] ?? '') : '';
$errorFiltros = '';
$errorCarga = '';
$totalPaginas = 1;
$fechaValida = static function (string $fecha): bool {
    if ($fecha === '') {
        return true;
    }
    $fechaAnalizada = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    $erroresFecha = DateTimeImmutable::getLastErrors();
    return $fechaAnalizada !== false
        && $fechaAnalizada->format('Y-m-d') === $fecha
        && ($erroresFecha === false || ($erroresFecha['warning_count'] === 0 && $erroresFecha['error_count'] === 0));
};

if (!$fechaValida($fechaSalida)) {
    $errorFiltros = 'Ingresá una fecha de salida válida.';
}

$conexion = null;
try {
    $conexion = conectarBaseDeDatos();
    $resultadoOrigenes = $conexion->query(
        'SELECT DISTINCT origenVuelo FROM vuelos
         WHERE TIMESTAMP(fechaSalidaVuelo, horaSalidaVuelo) > NOW() AND asientosDisponibles > 0
         ORDER BY origenVuelo'
    );
    $origenes = array_column($resultadoOrigenes->fetch_all(MYSQLI_ASSOC), 'origenVuelo');
    $resultadoOrigenes->free();
    $resultadoDestinos = $conexion->query(
        'SELECT DISTINCT destinoVuelo FROM vuelos
         WHERE TIMESTAMP(fechaSalidaVuelo, horaSalidaVuelo) > NOW() AND asientosDisponibles > 0
         ORDER BY destinoVuelo'
    );
    $destinos = array_column($resultadoDestinos->fetch_all(MYSQLI_ASSOC), 'destinoVuelo');
    $resultadoDestinos->free();

    if (($origen !== '' && !in_array($origen, $origenes, true)) || ($destino !== '' && !in_array($destino, $destinos, true))) {
        $errorFiltros = 'Seleccioná un origen y destino válidos.';
    }

    if ($errorFiltros === '') {
        $condiciones = "TIMESTAMP(v.fechaSalidaVuelo, v.horaSalidaVuelo) > NOW()
            AND v.asientosDisponibles > 0
            AND (? = '' OR v.fechaSalidaVuelo = ?)
            AND (? = '' OR v.origenVuelo = ?)
            AND (? = '' OR v.destinoVuelo = ?)";
        $consultaCantidad = $conexion->prepare('SELECT COUNT(*) FROM vuelos AS v WHERE ' . $condiciones);
        $consultaCantidad->bind_param('ssssss', $fechaSalida, $fechaSalida, $origen, $origen, $destino, $destino);
        $consultaCantidad->execute();
        $consultaCantidad->bind_result($totalVuelos);
        $consultaCantidad->fetch();
        $consultaCantidad->close();
        $totalVuelos = (int) $totalVuelos;
        $totalPaginas = max(1, (int) ceil($totalVuelos / $elementosPorPagina));
        $pagina = min($pagina, $totalPaginas);
        $desplazamiento = ($pagina - 1) * $elementosPorPagina;

        $consulta = $conexion->prepare(
            "SELECT v.codVuelo, v.origenVuelo, v.destinoVuelo, v.fechaSalidaVuelo,
                    v.horaSalidaVuelo, v.precioVuelo AS precioOriginal, p.descuentoPromocion,
                    ROUND(v.precioVuelo * (100 - COALESCE(p.descuentoPromocion, 0)) / 100, 2) AS precioConDescuento,
                    v.asientosDisponibles, a.nombreAerolinea
             FROM vuelos AS v
             INNER JOIN aerolineas AS a ON a.codAerolinea = v.codAerolinea
             LEFT JOIN promociones AS p
               ON p.codPromocion = (
                   SELECT MAX(p2.codPromocion)
                   FROM promociones AS p2
                   WHERE p2.codAerolinea = v.codAerolinea
                     AND p2.estadoPromocion = 'aprobada'
                     AND (p2.fechaExpiracionPromocion IS NULL OR p2.fechaExpiracionPromocion >= CURRENT_DATE)
               )
             WHERE $condiciones
             ORDER BY v.fechaSalidaVuelo, v.horaSalidaVuelo, v.codVuelo
             LIMIT ? OFFSET ?"
        );
        $consulta->bind_param(
            'ssssssii',
            $fechaSalida,
            $fechaSalida,
            $origen,
            $origen,
            $destino,
            $destino,
            $elementosPorPagina,
            $desplazamiento
        );
        $consulta->execute();
        $vuelos = $consulta->get_result()->fetch_all(MYSQLI_ASSOC);
        $consulta->close();
    }
} catch (mysqli_sql_exception $error) {
    error_log('Error al consultar vuelos disponibles: ' . $error->getMessage());
    $errorCarga = 'No se pudieron cargar los vuelos disponibles. Intentá nuevamente más tarde.';
} finally {
    if ($conexion instanceof mysqli) {
        $conexion->close();
    }
}

$escapar = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$usuarioPuedeReservar = isset($_SESSION['codUsuario'])
    && ($_SESSION['tipoUsuario'] ?? '') === 'usuario';
$parametrosFiltro = array_filter([
    'fecha_salida' => $fechaSalida,
    'origen' => $origen,
    'destino' => $destino,
], static fn(string $valor): bool => $valor !== '');
$urlPagina = static fn(int $numeroPagina): string => '?' . http_build_query($parametrosFiltro + ['pagina' => $numeroPagina]);

?>
<!DOCTYPE html>
<html lang="es">
    
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vuelos | PlaneARG</title>
    <link rel="stylesheet" href="/publico/css/style.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/publico/css/style.css') ?>">
</head>

<body>
    <?php include __DIR__ . '/../plantilla/encabezado.php'; ?>

    <main class="contenido-principal vuelos">
        <section class="vuelos-presentacion" aria-labelledby="titulo-vuelos">
            <p class="vuelos-etiqueta">Planeá tu próximo viaje</p>
            <h1 id="titulo-vuelos">Vuelos disponibles</h1>
            <p>Consultá los próximos vuelos, sus horarios, aerolíneas y asientos disponibles.</p>
        </section>

        <section class="vuelos-grupo" aria-labelledby="vuelos-lista-titulo">
            <h2 id="vuelos-lista-titulo">Próximas salidas</h2>
            <form class="reporte-vuelos-filtros" method="get" action="<?= $escapar($_SERVER['PHP_SELF'] ?? '') ?>">
                <div class="reporte-vuelos-campo">
                    <label for="filtro-fecha-salida">Fecha de salida</label>
                    <input id="filtro-fecha-salida" name="fecha_salida" type="date" value="<?= $escapar($fechaSalida) ?>">
                </div>
                <div class="reporte-vuelos-campo">
                    <label for="filtro-origen">Origen</label>
                    <select id="filtro-origen" name="origen">
                        <option value="">Todos</option>
                        <?php foreach ($origenes as $origenDisponible): ?>
                            <option value="<?= $escapar((string) $origenDisponible) ?>" <?= $origen === $origenDisponible ? 'selected' : '' ?>><?= $escapar((string) $origenDisponible) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="reporte-vuelos-campo">
                    <label for="filtro-destino">Destino</label>
                    <select id="filtro-destino" name="destino">
                        <option value="">Todos</option>
                        <?php foreach ($destinos as $destinoDisponible): ?>
                            <option value="<?= $escapar((string) $destinoDisponible) ?>" <?= $destino === $destinoDisponible ? 'selected' : '' ?>><?= $escapar((string) $destinoDisponible) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="reporte-vuelos-boton reporte-vuelos-aplicar" type="submit">Aplicar filtros</button>
            </form>
            <?php if ($errorFiltros !== ''): ?>
                <p class="reporte-vuelos-mensaje error" role="alert"><?= $escapar($errorFiltros) ?></p>
            <?php endif; ?>
            <?php if ($errorCarga !== ''): ?>
                <p class="mensaje-autenticacion" role="alert"><?= $escapar($errorCarga) ?></p>
            <?php elseif ($vuelos === []): ?>
                <div class="vuelos-sin-resultados" role="status">
                    <h3>No hay vuelos disponibles por el momento</h3>
                    <p>Los vuelos futuros con asientos disponibles aparecerán en esta sección.</p>
                </div>
            <?php else: ?>
                <div class="vuelos-lista vuelos-lista-columna">
                    <?php foreach ($vuelos as $vuelo): ?>
                        <article class="item-vuelo" aria-label="Vuelo de <?= $escapar((string) $vuelo['origenVuelo']) ?> a <?= $escapar((string) $vuelo['destinoVuelo']) ?>">
                            <div class="item-vuelo-icono" aria-hidden="true">
                                <img src="../../publico/icon/airplane-svgrepo-com.svg" alt="">
                            </div>
                            <div class="item-vuelo-detalles">
                                <p class="item-vuelo-aerolinea"><?= $escapar((string) $vuelo['nombreAerolinea']) ?> · Vuelo #<?= (int) $vuelo['codVuelo'] ?></p>
                                <h3 class="item-vuelo-ruta">
                                    <strong><?= $escapar((string) $vuelo['origenVuelo']) ?> <span aria-hidden="true">→</span> <?= $escapar((string) $vuelo['destinoVuelo']) ?></strong>
                                </h3>
                                <p class="item-vuelo-fechas">
                                    Salida: <?= $escapar(date('d/m/Y', strtotime((string) $vuelo['fechaSalidaVuelo']))) ?>
                                    · <?= $escapar(substr((string) $vuelo['horaSalidaVuelo'], 0, 5)) ?>
                                    · <?= (int) $vuelo['asientosDisponibles'] ?>
                                    <?= (int) $vuelo['asientosDisponibles'] === 1 ? 'asiento disponible' : 'asientos disponibles' ?>
                                </p>
                            </div>
                            <div class="item-vuelo-accion">
                                <?php if ($vuelo['descuentoPromocion'] !== null): ?>
                                    <p class="item-vuelo-precio"><del>$ <?= number_format((float) $vuelo['precioOriginal'], 2, ',', '.') ?></del> $ <?= number_format((float) $vuelo['precioConDescuento'], 2, ',', '.') ?></p>
                                    <p>Promoción: -<?= number_format((float) $vuelo['descuentoPromocion'], 2, ',', '.') ?>%</p>
                                <?php else: ?>
                                    <p class="item-vuelo-precio">$ <?= number_format((float) $vuelo['precioConDescuento'], 2, ',', '.') ?></p>
                                <?php endif; ?>
                                <?php if ($usuarioPuedeReservar): ?>
                                    <a class="boton-vuelo-reservar" href="/Paginas/usuario/reservar_vuelo.php?codVuelo=<?= (int) $vuelo['codVuelo'] ?>">Reservar</a>
                                <?php elseif (!isset($_SESSION['codUsuario'])): ?>
                                    <a class="boton-vuelo-reservar" href="/Paginas/autenticacion/iniciar_sesion.php">Iniciá sesión para reservar</a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($errorCarga === '' && $errorFiltros === '' && $totalVuelos > 0): ?>
                <nav class="reporte-vuelos-paginacion" aria-label="Páginas de vuelos disponibles">
                    <span>Mostrando <?= ($pagina - 1) * $elementosPorPagina + 1 ?>–<?= min($pagina * $elementosPorPagina, $totalVuelos) ?> de <?= $totalVuelos ?></span>
                    <div>
                        <?php if ($pagina > 1): ?>
                            <a class="reporte-vuelos-boton" href="<?= $escapar($urlPagina($pagina - 1)) ?>" aria-label="Página anterior">Anterior</a>
                        <?php else: ?>
                            <span class="reporte-vuelos-boton deshabilitado" aria-disabled="true">Anterior</span>
                        <?php endif; ?>
                        <span class="reporte-vuelos-pagina">Página <?= $pagina ?> de <?= $totalPaginas ?></span>
                        <?php if ($pagina < $totalPaginas): ?>
                            <a class="reporte-vuelos-boton" href="<?= $escapar($urlPagina($pagina + 1)) ?>" aria-label="Página siguiente">Siguiente</a>
                        <?php else: ?>
                            <span class="reporte-vuelos-boton deshabilitado" aria-disabled="true">Siguiente</span>
                        <?php endif; ?>
                    </div>
                </nav>
            <?php endif; ?>
        </section>
    </main>

    <?php include __DIR__ . '/../plantilla/pie_pagina.php'; ?>
</body>

</html>