<?php
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';

if (!isset($_SESSION['codUsuario'])) {
    header('Location: /Paginas/autenticacion/iniciar_sesion.php');
    exit;
}

if (($_SESSION['tipoUsuario'] ?? '') !== 'usuario') {
    if (($_SESSION['tipoUsuario'] ?? '') === 'administrador') {
        header('Location: /Paginas/admin/menu_admin.php');
    } elseif (($_SESSION['tipoUsuario'] ?? '') === 'ceo de aerolinea') {
        header('Location: /Paginas/ceo/Menu%20ceo/panel_control.php');
    } else {
        header('Location: /');
    }
    exit;
}

$codUsuario = (int) $_SESSION['codUsuario'];
$codVueloEntrada = $_GET['codVuelo'] ?? null;
$codVueloRecibido = filter_var($codVueloEntrada, FILTER_VALIDATE_INT);
$codVueloSeleccionado = $codVueloRecibido !== false && $codVueloRecibido !== null && $codVueloRecibido > 0
    ? $codVueloRecibido
    : 0;
$mensajeReserva = '';
$tipoMensajeReserva = 'exito';

if (isset($_SESSION['mensaje_reserva'])) {
    $mensajeReserva = (string) ($_SESSION['mensaje_reserva']['texto'] ?? '');
    $tipoMensajeReserva = (string) ($_SESSION['mensaje_reserva']['tipo'] ?? 'exito');
    unset($_SESSION['mensaje_reserva']);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $tokenEnviado = (string) ($_POST['csrf_token'] ?? '');
    $accion = (string) ($_POST['accion'] ?? '');
    $conexion = null;

    if (!hash_equals((string) $_SESSION['csrf_auth'], $tokenEnviado)) {
        $_SESSION['mensaje_reserva'] = [
            'tipo' => 'error',
            'texto' => 'La sesión venció. Recargá la página e intentá nuevamente.',
        ];
    } elseif ($accion !== 'reservar') {
        $_SESSION['mensaje_reserva'] = [
            'tipo' => 'error',
            'texto' => 'La acción solicitada no es válida.',
        ];
    } else {
        try {
            $conexion = conectarBaseDeDatos();
            $conexion->begin_transaction();

            if ($accion === 'reservar') {
                $codVuelo = filter_var($_POST['codVuelo'] ?? null, FILTER_VALIDATE_INT);
                if ($codVuelo === false || $codVuelo === null || $codVuelo < 1) {
                    throw new DomainException('Seleccioná un vuelo válido.');
                }
                $cantidadAsientos = filter_var($_POST['cantidadAsientos'] ?? null, FILTER_VALIDATE_INT);
                if ($cantidadAsientos === false || $cantidadAsientos === null || $cantidadAsientos < 1) {
                    throw new DomainException('Seleccioná una cantidad de asientos válida.');
                }
                $codVueloSeleccionado = $codVuelo;

                $consultaVuelo = $conexion->prepare(
                    "SELECT v.fechaSalidaVuelo, v.horaSalidaVuelo, v.asientosDisponibles,
                            ROUND(v.precioVuelo * (100 - COALESCE(p.descuentoPromocion, 0)) / 100, 2) AS precioFinal
                     FROM vuelos AS v
                     LEFT JOIN promociones AS p
                       ON p.codPromocion = (
                           SELECT MAX(p2.codPromocion)
                           FROM promociones AS p2
                           WHERE p2.codAerolinea = v.codAerolinea
                             AND p2.estadoPromocion = 'aprobada'
                             AND (p2.fechaExpiracionPromocion IS NULL OR p2.fechaExpiracionPromocion >= CURRENT_DATE)
                       )
                     WHERE v.codVuelo = ?
                     FOR UPDATE"
                );
                $consultaVuelo->bind_param('i', $codVuelo);
                $consultaVuelo->execute();
                $consultaVuelo->bind_result($fechaSalida, $horaSalida, $asientosDisponibles, $precioReserva);
                $vueloEncontrado = $consultaVuelo->fetch();
                $consultaVuelo->close();

                if (!$vueloEncontrado) {
                    throw new DomainException('El vuelo seleccionado ya no está disponible.');
                }

                if (strtotime($fechaSalida . ' ' . $horaSalida) <= time()) {
                    throw new DomainException('No se pueden reservar vuelos que ya salieron.');
                }

                if ((int) $asientosDisponibles < $cantidadAsientos) {
                    throw new DomainException('No hay suficientes asientos disponibles para esa cantidad.');
                }

                $actualizarAsientos = $conexion->prepare(
                    'UPDATE vuelos
                     SET asientosDisponibles = asientosDisponibles - ?
                     WHERE codVuelo = ? AND asientosDisponibles >= ?'
                );
                $actualizarAsientos->bind_param('iii', $cantidadAsientos, $codVuelo, $cantidadAsientos);
                $actualizarAsientos->execute();
                $asientoReservado = $actualizarAsientos->affected_rows === 1;
                $actualizarAsientos->close();

                if (!$asientoReservado) {
                    throw new DomainException('No quedan asientos disponibles para ese vuelo.');
                }

                $crearReserva = $conexion->prepare(
                    "INSERT INTO reservas (codUsuario, codVuelo, cantidadAsientos, fechaReserva, precioReserva, estadoReserva)
                     VALUES (?, ?, ?, CURRENT_DATE, ?, 'pendiente de pago')"
                );
                $precioReserva = round((float) $precioReserva * $cantidadAsientos, 2);
                $crearReserva->bind_param('iiid', $codUsuario, $codVuelo, $cantidadAsientos, $precioReserva);
                $crearReserva->execute();
                $crearReserva->close();

                $conexion->commit();
                $_SESSION['mensaje_reserva'] = [
                    'tipo' => 'exito',
                    'texto' => 'La reserva quedó pendiente de pago. El asiento se mantendrá reservado hasta que confirmes el pago o canceles la reserva.',
                ];
            }
        } catch (DomainException $error) {
            if ($conexion instanceof mysqli) {
                $conexion->rollback();
            }
            $_SESSION['mensaje_reserva'] = [
                'tipo' => 'error',
                'texto' => $error->getMessage(),
            ];
        } catch (mysqli_sql_exception $error) {
            if ($conexion instanceof mysqli) {
                $conexion->rollback();
            }
            error_log('Error al gestionar una reserva: ' . $error->getMessage());
            $_SESSION['mensaje_reserva'] = [
                'tipo' => 'error',
                'texto' => 'No se pudo procesar la reserva. Intentá nuevamente más tarde.',
            ];
        } finally {
            if ($conexion instanceof mysqli) {
                $conexion->close();
            }
        }
    }

    header($codVueloSeleccionado > 0
        ? 'Location: /Paginas/usuario/reservar_vuelo.php?codVuelo=' . $codVueloSeleccionado
        : 'Location: /Paginas/info/vuelos.php');
    exit;
}

$vuelosDisponibles = [];
$errorCarga = '';
$conexion = null;

try {
    $conexion = conectarBaseDeDatos();

    $consultaVuelos = $conexion->prepare(
        'SELECT v.codVuelo, v.origenVuelo, v.destinoVuelo, v.fechaSalidaVuelo,
                v.horaSalidaVuelo, v.precioVuelo, p.descuentoPromocion,
                ROUND(v.precioVuelo * (100 - COALESCE(p.descuentoPromocion, 0)) / 100, 2) AS precioFinal,
                v.asientosDisponibles, a.nombreAerolinea
         FROM vuelos AS v
         INNER JOIN aerolineas AS a ON a.codAerolinea = v.codAerolinea
         LEFT JOIN promociones AS p
           ON p.codPromocion = (
               SELECT MAX(p2.codPromocion)
               FROM promociones AS p2
               WHERE p2.codAerolinea = v.codAerolinea
                 AND p2.estadoPromocion = \'aprobada\'
                 AND (p2.fechaExpiracionPromocion IS NULL OR p2.fechaExpiracionPromocion >= CURRENT_DATE)
           )
                 WHERE v.codVuelo = ?
                     AND TIMESTAMP(v.fechaSalidaVuelo, v.horaSalidaVuelo) > NOW()
           AND v.asientosDisponibles > 0
         ORDER BY v.fechaSalidaVuelo, v.horaSalidaVuelo'
    );
    $consultaVuelos->bind_param('i', $codVueloSeleccionado);
    $consultaVuelos->execute();
    $consultaVuelos->bind_result(
        $codVuelo,
        $origenVuelo,
        $destinoVuelo,
        $fechaSalidaVuelo,
        $horaSalidaVuelo,
        $precioOriginal,
        $descuentoPromocion,
        $precioVuelo,
        $asientosDisponibles,
        $nombreAerolinea
    );

    while ($consultaVuelos->fetch()) {
        $vuelosDisponibles[] = [
            'codVuelo' => $codVuelo,
            'origenVuelo' => $origenVuelo,
            'destinoVuelo' => $destinoVuelo,
            'fechaSalidaVuelo' => $fechaSalidaVuelo,
            'horaSalidaVuelo' => $horaSalidaVuelo,
            'precioVuelo' => $precioVuelo,
            'precioOriginal' => $precioOriginal,
            'descuentoPromocion' => $descuentoPromocion,
            'asientosDisponibles' => $asientosDisponibles,
            'nombreAerolinea' => $nombreAerolinea,
        ];
    }
    $consultaVuelos->close();

} catch (mysqli_sql_exception $error) {
    error_log('Error al cargar el vuelo seleccionado: ' . $error->getMessage());
    $errorCarga = 'No se pudo cargar el vuelo seleccionado. Intentá nuevamente más tarde.';
} finally {
    if ($conexion instanceof mysqli) {
        $conexion->close();
    }
}

$escapar = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$formatearFecha = static fn(string $fecha): string => date('d/m/Y', strtotime($fecha));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservar un vuelo | PlaneARG</title>
    <link rel="stylesheet" href="/publico/css/style.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/publico/css/style.css') ?>">
</head>
<body>
    <?php include __DIR__ . '/../plantilla/encabezado.php'; ?>

    <main class="contenido-principal reservar-vuelo" aria-labelledby="titulo-reservar-vuelo">
        <header class="reservar-vuelo-encabezado">
            <p class="autenticacion-etiqueta">Planeá tu viaje</p>
            <h1 id="titulo-reservar-vuelo">Reservar un vuelo</h1>
            <p>La reserva comienza pendiente de pago. Al pagar, pasa a ser una compra confirmada.</p>
        </header>

        <?php if ($mensajeReserva !== ''): ?>
            <p class="mensaje-reserva <?= $tipoMensajeReserva === 'error' ? 'mensaje-reserva-error' : 'mensaje-reserva-exito' ?>" role="<?= $tipoMensajeReserva === 'error' ? 'alert' : 'status' ?>">
                <?= $escapar($mensajeReserva) ?>
            </p>
        <?php endif; ?>

        <?php if ($errorCarga !== ''): ?>
            <p class="mensaje-autenticacion" role="alert"><?= $escapar($errorCarga) ?></p>
        <?php else: ?>
            <section class="vuelos-para-reservar" aria-labelledby="titulo-vuelos-reservar">
                <h2 id="titulo-vuelos-reservar">Vuelo seleccionado</h2>
                <?php if ($vuelosDisponibles === []): ?>
                    <div class="vuelos-reserva-vacio">
                        <p>No seleccionaste un vuelo o ya no está disponible. Elegí uno desde la consulta de vuelos.</p>
                        <a href="/Paginas/info/vuelos.php">Consultar información de vuelos</a>
                    </div>
                <?php else: ?>
                    <div class="vuelos-reserva-lista">
                        <?php foreach ($vuelosDisponibles as $vuelo): ?>
                            <article class="vuelo-reserva">
                                <div class="vuelo-reserva-detalle">
                                    <p class="vuelo-reserva-aerolinea"><?= $escapar((string) $vuelo['nombreAerolinea']) ?></p>
                                    <h3><?= $escapar((string) $vuelo['origenVuelo']) ?> <span aria-hidden="true">→</span> <?= $escapar((string) $vuelo['destinoVuelo']) ?></h3>
                                    <p>Salida: <?= $escapar($formatearFecha((string) $vuelo['fechaSalidaVuelo'])) ?> · <?= $escapar(substr((string) $vuelo['horaSalidaVuelo'], 0, 5)) ?></p>
                                    <p><?= (int) $vuelo['asientosDisponibles'] ?> <?= (int) $vuelo['asientosDisponibles'] === 1 ? 'asiento disponible' : 'asientos disponibles' ?></p>
                                </div>
                                <div class="vuelo-reserva-compra">
                                    <?php if ($vuelo['descuentoPromocion'] !== null): ?>
                                        <p><del>$ <?= number_format((float) $vuelo['precioOriginal'], 2, ',', '.') ?></del> $ <?= number_format((float) $vuelo['precioVuelo'], 2, ',', '.') ?></p>
                                        <p>Promoción: -<?= number_format((float) $vuelo['descuentoPromocion'], 2, ',', '.') ?>%</p>
                                    <?php else: ?>
                                        <p>$ <?= number_format((float) $vuelo['precioVuelo'], 2, ',', '.') ?></p>
                                    <?php endif; ?>
                                    <form method="post" class="formulario-reserva-vuelo">
                                        <input type="hidden" name="csrf_token" value="<?= $escapar((string) $_SESSION['csrf_auth']) ?>">
                                        <input type="hidden" name="accion" value="reservar">
                                        <input type="hidden" name="codVuelo" value="<?= (int) $vuelo['codVuelo'] ?>">
                                        <label for="cantidad-asientos">Cantidad de asientos</label>
                                        <input id="cantidad-asientos" name="cantidadAsientos" type="number" min="1" max="<?= (int) $vuelo['asientosDisponibles'] ?>" value="1" required>
                                        <p>Precio total: <output data-precio-unitario="<?= (float) $vuelo['precioVuelo'] ?>">$ <?= number_format((float) $vuelo['precioVuelo'], 2, ',', '.') ?></output></p>
                                        <button class="boton-reserva boton-pagar" type="submit">Reservar</button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/../plantilla/pie_pagina.php'; ?>
    <script>
        const cantidadAsientos = document.querySelector('#cantidad-asientos');
        const totalReserva = document.querySelector('[data-precio-unitario]');
        if (cantidadAsientos && totalReserva) {
            const precioUnitario = Number(totalReserva.dataset.precioUnitario);
            const actualizarTotal = () => {
                const total = precioUnitario * Number(cantidadAsientos.value || 1);
                totalReserva.textContent = '$ ' + new Intl.NumberFormat('es-AR', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }).format(total);
            };
            cantidadAsientos.addEventListener('input', actualizarTotal);
        }
    </script>
</body>
</html>